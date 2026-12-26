# Construction Management (called GeckoX Site Log before; the code still says `sitelog`)

Daily construction site reports from voice and photos. Laravel 13, Inertia 3, React 19, Tailwind 4, mPDF. Served at geckox.net/construction-management; the old address /sitelog must keep working. Accounts, payments and administration are in GeckoX-Business-Hub, licences in GeckoX-License-Panel.

Read `docs/BUILD_STATE.md` first, then `docs/DECISIONS.md`. The full rules are in `docs/MASTER_PROMPT.md`.

## Rules

- Deploying, merging, production databases, spending money and DNS need the owner's yes in chat.
- Every table a company owns has `company_id` and the `company` scope. A stranger gets 404.
- What was not said is `null`. Nothing invented, no figure without a source, no official PDF without a person's approval.
- No transcript, token, key or phone number in a log. The repository is public: no secrets, no customer data.
- Migrations only add.
- Every text exists in Bangla and English (`lang/bn`, `lang/en`), short and plain.
- A change of the API changes `docs/openapi.yaml`; the tests compare every answer with it.
- After a change in `resources/`, run `npm run build` and commit `public/build`.
- The host refuses shell commands and has no worker: keep jobs under 40 seconds.

## Commands

- `php artisan test`, `npm test`, `sh tools/verify.sh [part…]`; Playwright with `--trace off`
- `SITELOG_FAKE_AI=true` works without a provider (never in production)
- Phone apps in `clients/` (Flutter 3.50.4): `sh clients/tool/check.sh [code] [live]`; after a change of the API or texts `cd clients/core && dart run tool/generate.dart`
- `php tools/cost.php` for the unit costs
