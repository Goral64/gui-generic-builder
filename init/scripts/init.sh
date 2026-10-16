#!/bin/bash
# Przygotowanie katalogu danych. Repozytoria GUI-Generic synchronizuje app:sources:sync
# (zlecenie poniżej wykonuje automation, gdy kontener web jest gotowy).

for dir in code symlinks metas github; do
  mkdir -p "${DATA_DIR}/${dir}"
done
chmod -R 777 "${DATA_DIR}"

printf '%s' 'start kontenerów' > "${DATA_DIR}/sources-sync.request"
