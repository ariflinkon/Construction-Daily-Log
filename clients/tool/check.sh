#!/bin/sh
# Everything about the apps that needs no phone. The part "live" needs PHP and Node too.
#   sh clients/tool/check.sh [code] [live]
set -eu
cd "$(dirname "$0")/.."
for part in ${*:-code live}; do
    case $part in
        code)
            dart format --output none --set-exit-if-changed core/lib core/test core/test_live core/tool device/lib device/test mobile/lib mobile/test
            flutter analyze
            (cd core && dart run tool/generate.dart check && flutter test)
            (cd device && flutter test)
            (cd mobile && flutter test) ;;
        live)
            port=${SITELOG_PORT:-8323}
            node tool/backend.mjs "$port" & backend=$!
            trap 'kill $backend 2>/dev/null || true' EXIT
            for _ in $(seq 60); do curl -sf "http://127.0.0.1:$port/construction-management/up" >/dev/null && break; sleep 1; done
            (cd core && SITELOG_PORT=$port flutter test test_live) ;;
        *) echo "Unknown part: $part"; exit 1 ;;
    esac
done
