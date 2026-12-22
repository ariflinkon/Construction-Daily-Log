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
flow() { echo "=== $1"; maestro test --no-ansi -e APP_ID="$app" -e SHOTS="$shots" --debug-output "$shots/debug-$1" "clients/e2e/$1.yaml"; }

stage new
flow sign-in
flow capture
flow finish
stage same suspended
flow suspended
stage same update
flow update
stage same
flow sign-out
stage same full
flow full
echo '=== The app works from signing in to signing out.'
