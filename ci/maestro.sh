#!/usr/bin/env bash
# Orchestration S149 : les secrets MAESTRO_* sont lus par Maestro dans
# l'environnement. Ne jamais activer set -x ni les passer dans ses arguments.
set -euo pipefail

if [[ -z "${MAESTRO_IDENTIFIANT:-}" || -z "${MAESTRO_MOT_DE_PASSE:-}" ]]; then
  echo '::error::Configuration du compte de recette incomplète pour cette app.' >&2
  exit 1
fi

if [[ "${1:-}" == check ]]; then exit 0; fi
app="${2:-}"
reports="${3:-}"
writing="${4:-false}"
if [[ "${1:-}" != run || ( "$app" != mobile && "$app" != mobile-livreur ) || -z "$reports" || ( "$writing" != true && "$writing" != false ) ]]; then
  echo '::error::Usage : maestro.sh check | run mobile|mobile-livreur dossier [true|false]' >&2
  exit 1
fi

mkdir -p "$reports"
# --test-output-dir écrit directement sous cette destination, sans le dossier
# caché .maestro que --debug-output ajoutait et que upload-artifact ignorait.
maestro test --format junit --output "$reports/lecture.xml" \
  --test-output-dir "$reports/lecture" "$app/.maestro"

# set -e conserve le refus de lecture et empêche toute écriture dans ce cas.
if [[ "$writing" == true ]]; then
  for flow in "$app"/.maestro/flows/*.yaml; do
    if grep -q '^  - ecriture' "$flow"; then
      name="$(basename "$flow" .yaml)"
      maestro test --format junit --output "$reports/$name.xml" \
        --test-output-dir "$reports/$name" "$flow"
    fi
  done
fi
