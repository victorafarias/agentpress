#!/bin/sh
# Gera build/agentpress-<versão>.zip em contêiner. Uso: tools/empacotar.sh [--versao 0.9.0] [--destino build]
set -e
cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1
# Uma imagem antiga na máquina teria outro Composer, e o ZIP não bateria com o da integração contínua.
docker compose build --quiet preparar
docker compose run --rm --no-deps -T interface >/dev/null
[ -f build/scoper/bin/php-scoper ] || docker compose run --rm --no-deps -T -w /app/tools/pacote preparar composer install --no-interaction --no-progress
docker compose run --rm --no-deps -T preparar php tools/pacote/montar.php "$@"
