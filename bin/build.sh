#!/usr/bin/env bash
# Build two zips and dist/notes.md. With a version, check that all places agree on it.
#   dist/freesletter.zip        for GitHub, updates itself from GitHub releases
#   dist/freesletter-wporg.zip  for WordPress.org, which only allows its own updates
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' freesletter.php)
grep -q "define( 'FREESLETTER_VERSION', '$version' );" freesletter.php || { echo "FREESLETTER_VERSION differs from the header ($version)"; exit 1; }
if [ $# -gt 0 ]; then
	[ "$1" = "$version" ] || { echo "The tag says $1, but freesletter.php says $version"; exit 1; }
	grep -q "^## $version" CHANGELOG.md || { echo "CHANGELOG.md has no section \"## $version\""; exit 1; }
fi
rm -rf dist; mkdir -p dist/freesletter
cp -r freesletter.php uninstall.php LICENSE README.md CHANGELOG.md composer.json composer.lock src templates assets blocks languages dist/freesletter/
if command -v composer >/dev/null; then composer="composer"; else composer="docker run --rm -u $(id -u):$(id -g) -e COMPOSER_HOME=/tmp/c -v $PWD:$PWD -w $PWD composer:2"; fi
$composer install --working-dir="$PWD/dist/freesletter" --no-dev --no-interaction --quiet --optimize-autoloader
rm -rf dist/freesletter/composer.* dist/freesletter/vendor/composer dist/freesletter/vendor/autoload.php dist/freesletter/vendor/bin
(cd dist && python3 -c 'import shutil; shutil.make_archive("freesletter", "zip", ".", "freesletter")')

# WordPress.org version: no GitHub updater, and their own readme format.
mkdir -p dist/wporg; cp -r dist/freesletter dist/wporg/
wporg=dist/wporg/freesletter
rm "$wporg/src/Updater.php" "$wporg/README.md"
sed -i '/^ \* Update URI:/d' "$wporg/freesletter.php"
sed -i '/Updater::register();/d' "$wporg/src/Plugin.php"
sed -i "/freesletter_release/d" "$wporg/uninstall.php"
if grep -rnE 'Updater|Update URI|api\.github\.com' "$wporg" --include='*.php' --exclude-dir=vendor; then echo "The WordPress.org version still has updater code"; exit 1; fi
python3 - "$version" "$wporg/readme.txt" <<'P'
import re, sys
log = open("CHANGELOG.md").read().split("\n", 1)[1]
log = re.sub(r"^## Unreleased.*?(?=^## |\Z)", "", log, flags=re.M | re.S)
log = re.sub(r"^- .*GitHub release.*\n?", "", log, flags=re.M)  # Does not apply there.
log = re.sub(r"^- ", "* ", re.sub(r"^## (.+)$", r"= \1 =", log, flags=re.M), flags=re.M).strip()
text = open("readme.txt").read().replace("{{version}}", sys.argv[1]).replace("{{changelog}}", log)
open(sys.argv[2], "w").write(text + "\n")
P
(cd dist/wporg && python3 -c 'import shutil; shutil.make_archive("../freesletter-wporg", "zip", ".", "freesletter")')
awk -v v="## $version" 'index($0, v) == 1 {on=1; next} /^## / {on=0} on' CHANGELOG.md > dist/notes.md
echo "dist/freesletter.zip: version $version, $(du -h dist/freesletter.zip | cut -f1)"
