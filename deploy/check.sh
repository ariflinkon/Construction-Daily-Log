#!/bin/sh
# Looks at the live site from outside the app. Changes nothing.  Usage: sh deploy/check.sh
U=${1:-https://geckox.net/construction-management}
WEB=$(cd "$(dirname "$0")/../.." && pwd)/public_html/construction-management
bad=0
expect() { # path, wanted status, wanted type
    got=$(curl -s -m 15 -o /dev/null -w '%{http_code} %{content_type}' "$U$1")
    case "$got" in "$2 "*"$3"*) echo "ok    $1  $got" ;; *) echo "WRONG $1  $got, wanted $2 $3"; bad=1 ;; esac
}
expect / 302
expect /login 302
expect /up 200 json
expect /today 302
expect /api/v1/app/config 200 json
expect /api/v1/me 401 json
expect /worker.js 200 javascript
expect /manifest.webmanifest 200 json
expect /site/admin/overview 404
expect /no-such-page 404
expect /.env 403
expect /.geckox-sitelog 403
expect /build/missing.js 404
expect /storage/logs/laravel.log 404
page=$(curl -s -m 15 "$U/no-such-page")
for file in $(echo "$page" | grep -oE "$U/build/[^\"' ]+" | sort -u); do expect "${file#"$U"}" 200; done
for file in $(cd "$WEB" && find build -type f \( -name 'mp3*' -o -name 'tap*' -o -name 'pdf*' \) | head -24); do
    expect "/$file" 200 javascript
done
echo '--- headers'
curl -s -m 15 -D - -o /dev/null "$U/no-such-page" | grep -iE '^(HTTP|content-security|x-|strict|referrer|cache|set-cookie)' | sed -E 's/(sitelog_session|XSRF-TOKEN)=[^;]*/\1=.../' | cut -c1-330
echo '--- the old address: people are sent on, installed apps are answered'
S=$(echo "$U" | sed 's#/construction-management$##')
to=$(curl -s -m 15 -o /dev/null -w '%{http_code} %{redirect_url}' "$S/sitelog/verify/x?a=1")
[ "$to" = "301 $U/verify/x?a=1" ] && echo ok || { echo "WRONG $to"; bad=1; }
code=$(curl -s -m 15 -o /dev/null -w '%{http_code}' "$S/sitelog/api/v1/app/config")
[ "$code" = 200 ] && echo ok || { echo "WRONG $code"; bad=1; }
code=$(curl -s -m 15 -X POST -d '{}' -o /dev/null -w '%{http_code}' "$S/sitelog/site/admin/overview")
[ "$code" = 401 ] && echo ok || { echo "WRONG $code"; bad=1; }
echo '--- parent site'
curl -s -m 15 -o /dev/null -w '%{http_code}\n' "$(echo "$U" | sed 's#/construction-management$##')/"
echo '--- sign-in goes to the main site, which knows this tool'
to=$(curl -s -m 15 -o /dev/null -w '%{redirect_url}' "$U/login")
case "$to" in "$(echo "$U" | sed 's#/construction-management$##')"/tools/geckox-sitelog/open*) echo ok ;; *) echo "WRONG $to"; bad=1 ;; esac
code=$(curl -s -m 15 -o /dev/null -w '%{http_code}' "$to")
echo "$code"; [ "$code" = 302 ] || bad=1
echo '--- the administration is closed to unsigned calls: wants 401'
code=$(curl -s -m 15 -X POST -d '{}' -o /dev/null -w '%{http_code}' "$U/site/admin/overview")
echo "$code"; [ "$code" = 401 ] || bad=1
echo '--- a form reaches the app and its database: wants 302'
jar=$(mktemp)
curl -s -m 15 -c "$jar" -o /dev/null "$U/no-such-page"
token=$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | sed 's/%3D/=/g')
code=$(curl -s -m 15 -b "$jar" -H "X-XSRF-TOKEN: $token" -d 'locale=bn' -o /dev/null -w '%{http_code}' "$U/language")
rm -f "$jar"
echo "$code"; [ "$code" = 302 ] || bad=1
[ $bad = 0 ] && echo 'All as expected.'
exit $bad
