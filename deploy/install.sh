#!/bin/sh
# Installs or updates the live app. Run it from the app folder, which sits beside public_html:
#   sh deploy/install.sh
# It touches only this folder and public_html/sitelog.
set -eu
PHP=${PHP:-/opt/alt/php84/usr/bin/php}
COMPOSER_BIN=${COMPOSER_BIN:-/usr/local/bin/composer}
APP=$(cd "$(dirname "$0")/.." && pwd)
WEB=$(dirname "$APP")/public_html/sitelog
cd "$APP"

[ -f .env ] || { echo 'No .env yet. Run deploy/configure.php first.'; exit 1; }
if [ -e "$WEB" ] && [ ! -f "$WEB/.geckox-sitelog" ]; then
    echo "$WEB belongs to something else. Stopping."; exit 1
fi

$PHP "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
$PHP artisan down --retry=30 || true
trap '$PHP artisan up' EXIT
$PHP artisan migrate --force
# Not optimize:clear: that would also empty the cache, where limits and running work are kept.
for part in clear-compiled event:clear config:clear route:clear view:clear; do $PHP artisan "$part" -q; done
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache

mkdir -p "$WEB"
touch "$WEB/.geckox-sitelog"
# Old build files stay for a while, for pages that are still open.
cp -R public/build public/brand-fonts "$WEB/"
cp public/*.svg public/*.png "$WEB/"
cp deploy/public/index.php deploy/public/.htaccess "$WEB/"
find "$WEB/build" -type f -mtime +30 -delete
chmod 600 .env
echo "Installed $(git rev-parse --short HEAD)"
