#!/bin/sh
# Installs or updates the live app. Run it from the app folder, which sits beside public_html:
#   sh deploy/install.sh
# It touches only this folder and public_html/tender.
set -eu
PHP=/opt/alt/php84/usr/bin/php
APP=$(cd "$(dirname "$0")/.." && pwd)
WEB=$(dirname "$APP")/public_html/tender
cd "$APP"

[ -f .env ] || { echo 'No .env yet. Run deploy/configure.php first.'; exit 1; }
if [ -e "$WEB" ] && [ ! -f "$WEB/.tender-match-engine" ]; then
    echo "$WEB belongs to something else. Stopping."; exit 1
fi

$PHP /usr/local/bin/composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
$PHP artisan down --retry=30 || true
trap '$PHP artisan up' EXIT
$PHP artisan migrate --force
$PHP artisan db:seed --force
$PHP artisan optimize:clear
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache

mkdir -p "$WEB"
touch "$WEB/.tender-match-engine"
# Old build files stay for a while, for pages that are still open.
for item in build ocr pdf; do cp -R "public/$item" "$WEB/"; done
cp public/favicon.svg public/icon-192.png public/icon-512.png "$WEB/"
cp deploy/public/index.php deploy/public/.htaccess "$WEB/"
find "$WEB/build" -type f -mtime +30 -delete
chmod 600 .env
echo "Installed $(git rev-parse --short HEAD)"
