# Construction Management

Speak for a few minutes on the building site, add photos, check the draft, and send a daily report as a PDF in Bangla or English.

An online tool of [geckox.net](https://geckox.net), served at `/construction-management`.

- Start here: `CLAUDE.md` and `docs/BUILD_STATE.md`
- Running it: `docs/OPERATIONS.md`, `docs/GO_LIVE.md`
- API: `docs/openapi.yaml`
- Phone apps: `clients/`, `docs/STORES.md`

```
composer install && npm ci && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
sh tools/verify.sh
```
