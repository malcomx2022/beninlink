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
read_status=0
maestro test --format junit --output "$reports/lecture.xml" \
  --test-output-dir "$reports/lecture" "$app/.maestro" || read_status=$?

if [[ "$read_status" != 0 ]]; then
  # Lire seulement l'état final Android, sans rejouer connexion ni écriture.
  # Le XML reste privé et hors des chemins archivés, puis est détruit.
  umask 077
  private_dir=$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/beninlink-login.XXXXXX") || exit "$read_status"
  remote_xml="/sdcard/beninlink-login-$$.xml"
  if command -v adb >/dev/null 2>&1; then
    if timeout --kill-after=2s 20s adb shell uiautomator dump "$remote_xml" >/dev/null 2>&1; then
      timeout --kill-after=2s 10s adb pull "$remote_xml" "$private_dir/ui.xml" >/dev/null 2>&1 || true
    fi
    timeout --kill-after=2s 5s adb shell rm -f "$remote_xml" >/dev/null 2>&1 || true
  fi
  python3 "$(dirname "$0")/maestro-login-diagnostic.py" "$app" "$private_dir/ui.xml" \
    "$reports/connexion-diagnostic.json" || true
  rm -rf "$private_dir" || true
  # Le diagnostic ne transforme jamais l'échec en succès ni n'autorise l'écriture.
  exit "$read_status"
fi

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
