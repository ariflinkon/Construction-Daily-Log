#!/bin/sh
# Installs or updates the live app. Run it from the app folder, which sits beside public_html:
#   sh deploy/install.sh
# It touches only this folder, public_html/<SITELOG_BASE_PATH of .env> and the folder of the old address, public_html/sitelog.
set -eu
PHP=${PHP:-/opt/alt/php84/usr/bin/php}
COMPOSER_BIN=${COMPOSER_BIN:-/usr/local/bin/composer}
APP=$(cd "$(dirname "$0")/.." && pwd)
OLD=$(dirname "$APP")/public_html/sitelog
cd "$APP"

[ -f .env ] || { echo 'No .env yet. Run deploy/configure.php first.'; exit 1; }
BASE=$(sed -n 's/^SITELOG_BASE_PATH=//p' .env | tr -d '"')
echo "$BASE" | grep -qE '^[a-z0-9-]+$' || { echo 'SITELOG_BASE_PATH in .env is not a folder name.'; exit 1; }
WEB=$(dirname "$APP")/public_html/$BASE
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
door() { # folder
    cp deploy/public/index.php "$1/"
    sed "s#^    RewriteBase .*#    RewriteBase /$(basename "$1")/#" deploy/public/.htaccess > "$1/.htaccess"
}
door "$WEB"
# The app sends visitors of the old address on (App\Http\Middleware\OldAddress), so its folder keeps an entrance.
if [ -f "$OLD/.geckox-sitelog" ]; then door "$OLD"; fi
find "$WEB/build" -type f -mtime +30 -delete
chmod 600 .env
echo "Installed $(git rev-parse --short HEAD)"
