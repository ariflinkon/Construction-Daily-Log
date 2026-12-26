#!/bin/sh
# The real License Panel, the real Business Hub and the real Construction Management app together, on SQLite, with the pretend AI.
# A browser goes from the trial order to a suspended license and back.
#   PANEL=/path/GeckoX-License-Panel HUB=/path/GeckoX-Business-Hub sh tools/stack-test.sh
# KEEP=1 leaves the three apps running afterwards, until Ctrl+C.
set -eu
APP=$(cd "$(dirname "$0")/.." && pwd)
PANEL=$(cd "${PANEL:-$APP/../GeckoX-License-Panel}" && pwd)
HUB=$(cd "${HUB:-$APP/../GeckoX-Business-Hub}" && pwd)
export APP PANEL HUB
exec node "$APP/tools/stack.mjs"
