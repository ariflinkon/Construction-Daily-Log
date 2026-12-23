#!/bin/sh
# Writes the pictures of a test run into the log, small and as text, for whoever cannot download them.
cd "$(dirname "$0")/../../storage/app-shots" 2>/dev/null || exit 0
find . -name '*.png' | sort > /tmp/pictures
while read -r picture; do
    [ -f "$picture" ] || continue
    if command -v sips > /dev/null; then
        sips -s format jpeg -s formatOptions 45 --resampleHeight 1000 "$picture" --out /tmp/small.jpg > /dev/null 2>&1
    else
        command -v convert > /dev/null || sudo apt-get install -yq imagemagick > /dev/null 2>&1
        convert "$picture" -resize x1000 -quality 45 /tmp/small.jpg
    fi
    echo "PICTURE $(echo "$picture" | tr -cd "a-zA-Z0-9.\n-" | sed "s/^\.//" | tail -c 60)"
    base64 < /tmp/small.jpg | tr -d '\n' | fold -w 3000
    echo
done < /tmp/pictures
echo PICTURES END
