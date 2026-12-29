#!/bin/sh
# Lint every PHP file and run the SQLite smoke suite. Uses Docker so no host
# PHP is required (same pattern as the reference plugin client CI).
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
docker run --rm -v "$ROOT":/p -w /p composer:2 sh -c 'find . -name "*.php" -not -path "./.git/*" -exec php -l {} \; >/dev/null && php tests/smoke.php'
