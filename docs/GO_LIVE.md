# Go live

Steps 1, 2, 3, 5 and 7 and the shared secret of step 4 were done on 22 December 2026. The AI of step 4 and 6 waits for a key. For another installation every step needs the owner's yes. The order matters: the product stays hidden until the last step, so customers see nothing before that.

## Before

- [ ] The owner has read and merged the three pull requests.
- [ ] Prices and quotas are decided (see the unit costs in `docs/DECISIONS.md`: Pro and Business lose money at full quota from 1 January 2027 with the starting limits).
- [ ] The list in `docs/MISSING_INPUTS.md` is complete for phase 1.
- [ ] If `Construction-Daily-Log` has been made private: a read-only deploy key on the server (`ssh-keygen -t ed25519 -f ~/.ssh/sitelog`, the public half in the repository → Settings → Deploy keys), and the clone address in SSH form. The checks on GitHub then need the secret `GECKOX_READ_TOKEN` if the other two are private too.

## 1. License Panel 2.4.0

Back up its database (Admin → Backup). Update the code. Admin → Database updates → apply `2026_12_22_014`. It adds one empty column, one product and three plans.
Check: Admin → Plans shows Construction Management with Starter, Pro and Business.
**Go back:** the earlier code. The column and the rows may stay; nothing old uses them.

## 2. geckox.net

Back up its database. Update the code, then:
```
composer install --no-dev -o && php artisan migrate --force && php artisan optimize
```
It adds two tables and the hidden product. Admin → Settings → License server must be connected, as it is for Tender Match Engine, or orders make no licence.
Check: the site and `/tenders` work as before; Admin → Catalog → Products has "Construction Management", switched off; `geckox.net/construction-management-software` gives 404.
**Go back:** the earlier code. The tables may stay.

## 3. The tool

hPanel → Databases: a new database, with its own user. Then over SSH:
```
cd ~/domains/geckox.net
git clone <repository> sitelog-app && cd sitelog-app
SITELOG_DB=<name> SITELOG_DB_USER=<user> SITELOG_DB_PASS=<password> /opt/alt/php84/usr/bin/php deploy/configure.php
sh deploy/install.sh
```
`configure.php` writes `.env` with new secrets and replaces the database password. `install.sh` refuses a `public_html/construction-management` that belongs to something else.
**Go back:** delete `public_html/construction-management`. Nothing else on the site knows about it.

## 4. Secrets

Put the same new random value (`openssl rand -hex 32`) in `GECKOX_TOOL_SECRET` here and `SITELOG_TOOL_SECRET` of geckox.net. Fill `GEMINI_API_KEY`, `GEMINI_PAID_TIER=true` (only with billing on) and the `MAIL_` values. Copy `BACKUP_KEY` to a safe place outside the server. Then `php artisan config:cache` in both apps.
**Go back:** empty the values and run `config:cache`. Without the shared secret the tool is closed.

## 5. Cron

Add the line from `docs/OPERATIONS.md`, wait two minutes, then `php artisan sitelog:status`.
**Go back:** remove the line.

## 6. The live check

```
php artisan sitelog:smoke --live
php artisan sitelog:evals --live
sh deploy/check.sh
```
The first asks Google one question, the second runs 42 example days; together a few taka to about 200 taka. All must pass. Then sign in at `geckox.net/construction-management` as administrator, record one real voice note on a phone, and open the PDF.
**Go back:** nothing to undo.

## 7. Switch the product on

Admin → Catalog → Products → Construction Management → Active. The page `geckox.net/construction-management-software` and the Products menu (cloud software) show it at once. Order the free trial with a customer account and make one report.
**Go back:** switch it off. Existing customers keep their access.

## The first week

Look at Admin → Construction Management every day. After about 50 real logs compare the real cost per log with the estimate, then correct the quotas in the License Panel.
