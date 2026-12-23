#!/bin/sh
# Todas as verificações do PHP, em contêiner. Uso: tools/verificar.sh [mysql|mariadb]
set -e
cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1
banco="${1:-mysql}"
docker compose up -d --wait "$banco" >/dev/null
php() { docker compose run --rm --no-deps -T -e AP_TEST_DB="$banco:3306" preparar "$@"; }
php vendor/bin/php-cs-fixer fix --dry-run --diff
php php -d memory_limit=2G vendor/bin/phpstan analyse --no-progress
php php -d memory_limit=2G vendor/bin/phpstan analyse --no-progress -c phpstan-tests.neon
php php tools/licencas.php
php php -d memory_limit=512M vendor/bin/phpunit --no-progress
