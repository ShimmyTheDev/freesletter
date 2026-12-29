#!/usr/bin/env bash
# Start the local test site and install WordPress, WooCommerce and the plugin.
set -euo pipefail
cd "$(dirname "$0")/.."
wp() { docker compose --profile tools run --rm -T cli wp "$@"; }

[ -d vendor/woocommerce/action-scheduler ] || docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/c -v "$PWD":/app -w /app composer:2 install --no-interaction
docker compose up -d --wait db
docker compose up -d
until docker compose exec -T wordpress test -f /var/www/html/wp-config.php; do sleep 1; done
docker compose exec -T wordpress chown www-data:www-data /var/www/html/wp-content /var/www/html/wp-content/plugins
docker compose exec -T db mariadb -uroot -proot -e 'CREATE DATABASE IF NOT EXISTS wordpress_test'

wp core is-installed 2>/dev/null || wp core install --url=http://localhost:8090 --title="Freesletter test shop" \
	--admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp rewrite structure '/%postname%/'
docker compose exec -T wordpress chown -R www-data:www-data /var/www/html/wp-admin /var/www/html/wp-includes
wp core update && wp core update-db
wp plugin is-installed woocommerce || wp plugin install woocommerce
wp plugin activate woocommerce freesletter
echo "Site: http://localhost:8090/wp-admin (admin / admin)   Mail: http://localhost:8091"
