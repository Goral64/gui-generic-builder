#!/usr/bin/env bash
# Testy skryptów JavaScript strony (web/app/tests/js/*.test.mjs) w kontenerze node:22 — bez Node na hoście.
#
# Użycie: tools/js-test.sh [plik testu …]
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
if [ "$#" -eq 0 ]; then
    set -- "tests/js/*.test.mjs"
fi

docker run --rm -v "$ROOT/web/app:/app:ro" -w /app node:22 node --test "$@"
