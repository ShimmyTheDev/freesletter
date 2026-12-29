#!/usr/bin/env bash
# Run the tests, with and without WooCommerce. Extra arguments go to PHPUnit.
set -euo pipefail
cd "$(dirname "$0")/.."
run() { docker compose --profile tools run --rm -T -w /var/www/html/wp-content/plugins/freesletter "$@"; }
echo "== Without WooCommerce"; run cli php -d memory_limit=512M vendor/bin/phpunit "${@}"
echo "== With WooCommerce";    run -e FREESLETTER_TEST_WOO=1 cli php -d memory_limit=1G vendor/bin/phpunit "${@}"
