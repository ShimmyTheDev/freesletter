#!/usr/bin/env bash
# Collect new texts into languages/freesletter.pot and rebuild the translation files.
set -euo pipefail
cd "$(dirname "$0")/.."
i18n() { docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app --entrypoint php wordpress:cli-php8.1 -d memory_limit=1G /usr/local/bin/wp i18n "$@"; }
i18n make-pot . languages/freesletter.pot --exclude=vendor,tests,dist --slug=freesletter
i18n update-po languages/freesletter.pot
rm -f languages/*.json
i18n make-mo languages
i18n make-json languages --no-purge
