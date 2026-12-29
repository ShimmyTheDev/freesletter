#!/usr/bin/env bash
# Publish dist/wporg/freesletter to the WordPress.org SVN repository: trunk, tag and pictures in one commit.
# Usage: SVN_USERNAME=... SVN_PASSWORD=... bin/deploy-wporg.sh 1.2.0
set -euo pipefail
cd "$(dirname "$0")/.."
version=$1
url=${SVN_URL:-https://plugins.svn.wordpress.org/freesletter}
source=$PWD/dist/wporg/freesletter
images=$PWD/.wordpress-org
grep -q "^Stable tag: $version$" "$source/readme.txt" || { echo "The build is not version $version"; exit 1; }
: "${SVN_USERNAME:?missing}" "${SVN_PASSWORD:?missing}"

work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
svn checkout --quiet --non-interactive --depth immediates "$url" "$work"
cd "$work"
svn update --quiet --non-interactive --set-depth infinity trunk assets
svn update --quiet --non-interactive --set-depth immediates tags
[ ! -e "tags/$version" ] || { echo "Version $version is already on WordPress.org"; exit 1; }
mkdir -p trunk assets tags

find trunk -mindepth 1 -delete
cp -r "$source/." trunk/
# Pictures: only add and replace, never delete.
find "$images" -maxdepth 1 -type f \( -name '*.png' -o -name '*.jpg' -o -name '*.gif' -o -name '*.svg' \) -exec cp {} assets/ \;

svn add --quiet --force --no-ignore trunk assets tags
svn status | sed -n 's/^! *//p' | while IFS= read -r gone; do svn delete --quiet --force "$gone@"; done
# Without a type, browsers download pictures instead of showing them.
find assets -name '*.png' -exec svn propset --quiet svn:mime-type image/png {} +
find assets -name '*.jpg' -exec svn propset --quiet svn:mime-type image/jpeg {} +
svn copy --quiet trunk "tags/$version"
svn status --depth immediates; echo "$(svn status | wc -l) changes"
printf '%s' "$SVN_PASSWORD" | svn commit --non-interactive --no-auth-cache --username "$SVN_USERNAME" --password-from-stdin -m "Release $version"
