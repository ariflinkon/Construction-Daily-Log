#!/bin/sh
# The app on an emulator or a simulator, against the real backend with the pretend AI.
#   sh clients/e2e/run.sh <port> <app id>
# WAIT=4 lets every wait be four times as long, for a slow computer. What must appear stays the same.
# Needs Maestro, a started device with the app on it, and: node clients/tool/backend.mjs <port> [address the app uses]
set -eu
cd "$(dirname "$0")/../.."
port=$1; app=$2
shots="$PWD/storage/app-shots"
mkdir -p "$shots"
stage() { node clients/tool/stage.mjs "$port" "$@"; }
flows=$(mktemp -d)
for file in clients/e2e/*.yaml; do
    awk -v times="${WAIT:-1}" 'match($0, /timeout: [0-9]+/) {
        $0 = substr($0, 1, RSTART + 8) substr($0, RSTART + 9, RLENGTH - 9) * times substr($0, RSTART + RLENGTH)
    } 1' "$file" > "$flows/${file##*/}"
done
flow() { echo "=== $1"; maestro test --no-ansi -e APP_ID="$app" --debug-output "$shots/debug-$1" "$flows/$1.yaml"; }

failed=''
# One that fails does not hide what comes after it, and does not leave the phone without a network or with an open question.
go() {
    flow "$1" && return
    failed="$failed $1"
    [ "$(uname)" = Darwin ] || adb shell 'cmd connectivity airplane-mode disable; input keyevent BACK'
}

stage new
flow sign-in
# The Android flow uses the airplane mode of the phone. The iPhone simulator has none, so there the server is cut off.
[ "$(uname)" = Darwin ] && touch "storage/apps-$port.offline"
go capture
rm -f "storage/apps-$port.offline"
go finish
go works
stage same suspended
go suspended
stage same update
go update
stage same
go sign-out
stage same full
go full
[ -z "$failed" ] || { echo "=== Failed:$failed"; exit 1; }
echo '=== The app works from signing in to signing out.'
