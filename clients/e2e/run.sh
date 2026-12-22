#!/bin/sh
# The app on an emulator or a simulator, against the real backend with the pretend AI.
#   sh clients/e2e/run.sh <port> <app id>
# Needs Maestro, a started device with the app on it, and: node clients/tool/backend.mjs <port> [address the app uses]
set -eu
cd "$(dirname "$0")/../.."
port=$1; app=$2
shots="$PWD/storage/app-shots"
mkdir -p "$shots"
stage() { node clients/tool/stage.mjs "$port" "$@"; }
flow() { echo "=== $1"; maestro test --no-ansi -e APP_ID="$app" --debug-output "$shots/debug-$1" "clients/e2e/$1.yaml"; }

failed=''
# One that fails does not hide what comes after it.
go() { flow "$1" || failed="$failed $1"; }

stage new
flow sign-in
go capture
go finish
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
