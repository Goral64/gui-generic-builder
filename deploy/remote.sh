#!/usr/bin/env bash
# Uruchamia deploy/deploy.sh na wskazanym serwerze przez SSH.
# Cele wdrożeń (nazwa, host SSH, katalog) są w pliku poza repozytorium, domyślnie ~/.config/ggb-deploy/targets
# (format jak w deploy/targets.example). Ścieżkę można zmienić zmienną GGB_DEPLOY_TARGETS.
#
# Użycie: deploy/remote.sh <cel> [--dry-run] [--force] [--bez-wersji] [--yes]
#   --yes  pomija potwierdzenie dla celów produkcyjnych (nazwa zaczyna się od "prod")
set -euo pipefail

TARGETS="${GGB_DEPLOY_TARGETS:-$HOME/.config/ggb-deploy/targets}"

usage() {
    echo "Użycie: $0 <cel> [--dry-run] [--force] [--bez-wersji] [--yes]" >&2
    [ -f "$TARGETS" ] && { echo "Dostępne cele:" >&2; grep -vE '^\s*(#|$)' "$TARGETS" | awk '{print "  " $1}' >&2; }
    exit 2
}

[ $# -ge 1 ] || usage
NAME=$1
shift

YES=0
OPTS=()
for arg in "$@"; do
    case "$arg" in
        --yes) YES=1 ;;
        --dry-run|--force|--bez-wersji) OPTS+=("$arg") ;;
        *) echo "Nieznana opcja: $arg" >&2; usage ;;
    esac
done

[ -f "$TARGETS" ] || { echo "Brak pliku celów: $TARGETS (wzór: deploy/targets.example)" >&2; exit 1; }

read -r _ HOST DIR < <(awk -v n="$NAME" '$1 == n {print; exit}' "$TARGETS") || true
[ -n "${HOST:-}" ] && [ -n "${DIR:-}" ] || { echo "Nieznany cel: $NAME" >&2; usage; }

if [[ "$NAME" == prod* ]] && [ "$YES" = 0 ] && [[ " ${OPTS[*]} " != *" --dry-run "* ]]; then
    read -r -p "Wdrożenie na PRODUKCJĘ ($NAME: $HOST:$DIR). Wpisz nazwę celu, aby potwierdzić: " answer
    [ "$answer" = "$NAME" ] || { echo "Przerwano."; exit 1; }
fi

TTY=()
[ -t 0 ] && TTY=(-t)
exec ssh "${TTY[@]}" "$HOST" "cd '$DIR' && ./deploy/deploy.sh ${OPTS[*]}"
