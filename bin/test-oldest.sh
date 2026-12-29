#!/usr/bin/env bash
# Run the tests with the oldest supported WordPress and a WooCommerce from the same time.
set -euo pipefail
cd "$(dirname "$0")/.."
wp=6.5 woo=8.9.3 dir=$PWD/dist/oldest
user="$(id -u):$(id -g)"
docker compose up -d --wait db
docker compose exec -T db mariadb -uroot -proot -e 'DROP DATABASE IF EXISTS wordpress_test; CREATE DATABASE wordpress_test'
rm -rf "$dir"; mkdir -p "$dir/plugin"
curl -fsSL "https://wordpress.org/wordpress-$wp.zip" -o "$dir/wp.zip"
curl -fsSL "https://downloads.wordpress.org/plugin/woocommerce.$woo.zip" -o "$dir/woo.zip"
python3 -c 'import sys, zipfile; zipfile.ZipFile(sys.argv[1] + "/wp.zip").extractall(sys.argv[1]); zipfile.ZipFile(sys.argv[1] + "/woo.zip").extractall(sys.argv[1] + "/wordpress/wp-content/plugins")' "$dir"
cp -r freesletter.php src templates assets blocks languages tests phpunit.xml.dist composer.json composer.lock "$dir/plugin/"
docker run --rm -u "$user" -e COMPOSER_HOME=/tmp/c -v "$dir/plugin":/app -w /app composer:2 require --dev --no-interaction --quiet "wp-phpunit/wp-phpunit:$wp.*"
for with_woo in "" 1; do
	echo "== WordPress $wp${with_woo:+ with WooCommerce $woo}"
	docker run --rm --network freesletter_default -u "$user" -e WP_ROOT=/site/ -e FREESLETTER_TEST_WOO=$with_woo \
		-e WORDPRESS_DB_HOST=db -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=root \
		-v "$dir/wordpress":/site -v "$dir/plugin":/site/wp-content/plugins/freesletter -w /site/wp-content/plugins/freesletter \
		--entrypoint php wordpress:cli-php8.1 -d memory_limit=1G vendor/bin/phpunit
done
