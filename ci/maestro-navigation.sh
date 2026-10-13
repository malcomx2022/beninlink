#!/usr/bin/env bash
set -euo pipefail

# L'action émulateur exécute chaque ligne de son entrée script séparément.
# Garder toute la préparation conditionnelle dans ce processus Bash.
case "${1:-}" in
  mobile) ;;
  mobile-livreur) exit 0 ;;
  *) printf '%s\n' 'App de recette inconnue.' >&2; exit 2 ;;
esac

adb shell cmd overlay enable-exclusive --user 0 --category com.android.internal.systemui.navbar.threebutton
navigation_overlays="$(adb shell cmd overlay list --user 0)"
case "$navigation_overlays" in
  *"[x] com.android.internal.systemui.navbar.threebutton"*) printf '%s\n' 'Navigation Android à trois boutons activée.' ;;
  *) printf '%s\n' 'Navigation Android à trois boutons non confirmée.' >&2; exit 1 ;;
esac
