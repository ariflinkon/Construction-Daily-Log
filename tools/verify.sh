#!/bin/sh
# The whole test gate. Any part that fails, or cannot run, makes the exit code 1.
#   sh tools/verify.sh                 everything
#   sh tools/verify.sh style php       only these parts
# Parts: style audit unit build php maria chromium webkit stack
#
# maria     needs MARIADB_URLS, one or more addresses of empty test databases, separated by a space. Their content is lost:
#           MARIADB_URLS="mariadb://user:pass@127.0.0.1:3306/sitelog_test mariadb://user:pass@127.0.0.1:3311/sitelog_test"
# stack     needs the License Panel and the Business Hub beside this folder, or PANEL and HUB (see tools/stack-test.sh)
# webkit    needs "npx playwright install webkit"
set -u
cd "$(dirname "$0")/.."
export LARAVEL_BYPASS_ENV_CHECK=1
bad=''
run() { # name, command...
    name=$1; shift
    echo "=== $name"
    if "$@"; then echo "=== $name: ok"; else echo "=== $name: FAILED"; bad="$bad $name"; fi
}
same_build() { # The live server has no Node, so the built files are in the repository and must fit the source.
    npm run build && git diff --exit-code --stat -- public/build && [ -z "$(git status --porcelain -- public/build)" ]
}
for part in ${*:-style audit unit build php maria chromium webkit stack}; do
    case $part in
        style) run 'Pint' vendor/bin/pint --parallel --test; run 'JavaScript linter' npm run check; run 'TypeScript' npm run types:check ;;
        audit) run 'composer audit' composer audit; run 'npm audit' npm audit --audit-level=high ;;
        unit) run 'Vitest' npm test ;;
        build) run 'Build' same_build ;;
        php) run 'PHP on SQLite' php artisan test ;;
        maria)
            [ -n "${MARIADB_URLS:-}" ] || { echo '=== MariaDB: MARIADB_URLS is empty, NOT RUN'; bad="$bad maria"; }
            for url in ${MARIADB_URLS:-}; do
                run "PHP on MariaDB (${url##*@})" env DB_CONNECTION=mariadb DB_URL="$url" php artisan test --testsuite=Unit,Feature,Database
            done ;;
        chromium)
            run 'Browser, phone' npx playwright test --trace off --project=phone
            run 'Browser, desktop' npx playwright test --trace off --project=desktop ;;
        webkit) run 'Browser, WebKit' npx playwright test --trace off --project=webkit ;;
        stack) run 'Three apps together' sh tools/stack-test.sh ;;
        *) echo "Unknown part: $part"; bad="$bad $part" ;;
    esac
done
[ -z "$bad" ] && echo 'The whole gate is green.' || echo "FAILED:$bad"
[ -z "$bad" ]
