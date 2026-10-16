#!/usr/bin/env bash
# Budowanie ESP Web Tools ze źródeł (submoduł esp-web-tools/, fork esphome/esp-web-tools, gałąź ggb)
# i kopiowanie wyniku do web/app/public/esp-web-tools/ — pliki używane przez stronę buildera.
#
# Użycie: tools/esp-web-tools/build.sh [--deps-only]
#   --deps-only  tylko instalacja zależności (node_modules) — podpowiedzi TypeScript w IDE
#
# Budowanie odbywa się w kontenerze node:22 (bez Node na hoście). Wynikowe pliki trafiają do repozytorium,
# więc serwery nie potrzebują submodułu ani Node.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SRC="$ROOT/esp-web-tools"
DEST="$ROOT/web/app/public/esp-web-tools"
IMAGE=node:22
DEPS_ONLY=0
[ "${1:-}" = "--deps-only" ] && DEPS_ONLY=1

if [ ! -f "$SRC/package.json" ]; then
    echo "Brak źródeł w $SRC — uruchom: git submodule update --init esp-web-tools" >&2
    exit 1
fi

echo "==> Źródła: $(git -C "$SRC" log -1 --format='%h %ad %s' --date=short)"

# Tagi wydań z repozytorium esphome (fork ich nie zawiera) — do ustalenia numeru wersji i git describe
git -C "$SRC" fetch --quiet --tags https://github.com/esphome/esp-web-tools.git 2>/dev/null || true

# Od 10.2 upstream trzyma w package.json wersję 0.0.0 i wstawia numer dopiero przy publikacji —
# wtedy numer z najbliższego tagu wydania (trafia do dialogu instalacji i do version.json)
VERSION=$(sed -n 's/.*"version": *"\([^"]*\)".*/\1/p' "$SRC/package.json" | head -1)
if [ "$VERSION" = "0.0.0" ] || [ -z "$VERSION" ]; then
    VERSION=$(git -C "$SRC" describe --tags --abbrev=0 2>/dev/null || echo "$VERSION")
fi
echo "==> Wersja: $VERSION"

STEPS="npm ci --no-audit --no-fund"
if [ "$DEPS_ONLY" = 0 ]; then
    # script/build wymaga jq (brak w obrazie node)
    STEPS="apt-get -qq update > /dev/null && apt-get -qq install -y jq > /dev/null && $STEPS && npm pkg set version=$VERSION && script/build"
fi

echo "==> Budowanie w kontenerze $IMAGE"
docker run --rm -v "$SRC:/src" -w /src "$IMAGE" \
    sh -c "$STEPS; status=\$?; chown -R $(id -u):$(id -g) /src; exit \$status"

# script/build zapisuje numer wersji w src/version.ts, a npm pkg — w package.json; przywrócenie, żeby submoduł pozostał czysty
git -C "$SRC" checkout -- src/version.ts package.json 2>/dev/null || true

if [ "$DEPS_ONLY" = 1 ]; then
    echo "==> Zależności zainstalowane (node_modules)"
    exit 0
fi

if [ ! -f "$SRC/dist/web/install-button.js" ]; then
    echo "Budowanie nie utworzyło dist/web/install-button.js" >&2
    exit 1
fi

echo "==> Kopiowanie do $DEST"
rm -rf "$DEST"
mkdir -p "$DEST"
cp -a "$SRC/dist/web/." "$DEST/"

# Informacja o wersji dla strony i panelu (App\EspWebTools\EspWebToolsVersion)
cat > "$DEST/version.json" <<JSON
{
    "version": "$VERSION",
    "describe": "$(git -C "$SRC" describe --tags --always)",
    "commit": "$(git -C "$SRC" rev-parse --short HEAD)",
    "commit_date": "$(git -C "$SRC" log -1 --format=%cs)"
}
JSON

echo "==> Zmiany w plikach strony:"
git -C "$ROOT" status --short -- web/app/public/esp-web-tools | sed 's/^/  /'
[ -n "$(git -C "$ROOT" status --porcelain -- web/app/public/esp-web-tools)" ] || echo "  brak — zbudowane pliki identyczne z obecnymi"
