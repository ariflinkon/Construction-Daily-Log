#!/bin/sh
# Looks at the live site from outside the app. Changes nothing.  Usage: sh deploy/check.sh
U=${1:-https://geckox.net/tender}
WEB=$(cd "$(dirname "$0")/../.." && pwd)/public_html/tender
bad=0
expect() { # path, wanted status, wanted type
    got=$(curl -s -m 15 -o /dev/null -w '%{http_code} %{content_type}' "$U$1")
    case "$got" in "$2 "*"$3"*) echo "ok    $1  $got" ;; *) echo "WRONG $1  $got, wanted $2 $3"; bad=1 ;; esac
}
expect / 302
expect /login 302
expect /register 302
expect /up 200 json
expect /dashboard 302
expect /admin 302
expect /no-such-page 404
expect /.env 403
expect /.tender-match-engine 403
expect /ocr/missing.js 404
page=$(curl -s -m 15 "$U/no-such-page")
for file in $(echo "$page" | grep -oE "$U/build/[^\"' ]+" | sort -u); do expect "${file#"$U"}" 200; done
for file in $(cd "$WEB" && find build ocr pdf -type f \( -name '*.mjs' -o -name '*.wasm' -o -name '*.gz' -o -name '*.traineddata' -o -name '*worker*' \) | head -20); do
    case "$file" in *.mjs | *.js) kind=javascript ;; *.wasm) kind=wasm ;; *) kind= ;; esac
    expect "/$file" 200 "$kind"
done
echo '--- headers'
curl -s -m 15 -D - -o /dev/null "$U/no-such-page" | grep -iE '^(HTTP|content-security|x-|strict|referrer|cache|set-cookie)' | sed -E 's/(tme_session|XSRF-TOKEN)=[^;]*/\1=.../' | cut -c1-330
echo '--- parent site'
curl -s -m 15 -o /dev/null -w '%{http_code}\n' "$(echo "$U" | sed 's#/tender$##')/"
echo '--- sign-in goes to the main site, which knows this tool'
to=$(curl -s -m 15 -o /dev/null -w '%{redirect_url}' "$U/login")
case "$to" in "$(echo "$U" | sed 's#/tender$##')"/tools/geckox-tender/open*) echo ok ;; *) echo "WRONG $to"; bad=1 ;; esac
code=$(curl -s -m 15 -o /dev/null -w '%{http_code}' "$to")
echo "$code"; [ "$code" = 302 ] || bad=1
echo '--- the preview data is closed to unsigned calls: wants 401'
code=$(curl -s -m 15 -X POST -d '{}' -o /dev/null -w '%{http_code}' "$U/site/tenders")
echo "$code"; [ "$code" = 401 ] || bad=1
echo '--- a form reaches the app and its database: wants 302'
jar=$(mktemp)
curl -s -m 15 -c "$jar" -o /dev/null "$U/no-such-page"
token=$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | sed 's/%3D/=/g')
code=$(curl -s -m 15 -b "$jar" -H "X-XSRF-TOKEN: $token" -d 'locale=bn' -o /dev/null -w '%{http_code}' "$U/language")
rm -f "$jar"
echo "$code"; [ "$code" = 302 ] || bad=1
echo '--- the app must see each visitor, not the CDN: these two should differ'
for v in 4 6; do
    curl -$v -s -m 15 -o /dev/null "$U/login"
    (cd "$(dirname "$0")/.." && /opt/alt/php84/usr/bin/php artisan app:status | grep 'latest visitor')
    sleep 1
done
[ $bad = 0 ] && echo 'All as expected.'
exit $bad
