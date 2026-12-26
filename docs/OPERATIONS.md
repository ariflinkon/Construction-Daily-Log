# Operations

The app runs on Hostinger beside geckox.net: code in `~/domains/geckox.net/sitelog-app`, web files in `~/domains/geckox.net/public_html/construction-management`. Nothing private is in the web folder.

## Every day

Admin → Construction Management at geckox.net shows customers, AI cost, failures, waiting work and the newest backup, and lists what needs attention. On the server, from the app folder:

| Command | What it does |
|---|---|
| `php artisan sitelog:status` | One look: cron, waiting and failed jobs, stuck logs, AI state and cost today, storage, last contact with geckox.net, newest backup, empty settings |
| `php artisan sitelog:smoke` | Checks every part a customer needs and makes one backup. `--live` also asks the AI two small paid questions, one with a sound file of the phone apps |
| `sh deploy/check.sh` | Looks at the live addresses from outside. Changes nothing |

Use `/opt/alt/php84/usr/bin/php` for `php` over SSH.

## Cron

One line, every minute:

```
* * * * * cd ~/domains/geckox.net/sitelog-app && /opt/alt/php84/usr/bin/php artisan schedule:run >/dev/null 2>&1
```

There is no permanent worker. Waiting work starts right after an answer is sent, and cron takes what is left. Inside the scheduler: queue every minute, stuck AI work every 5 minutes, licences hourly, alarms every 30 minutes, backup 02:30, cleaning 03:10 (Bangladesh time).

## Update

```
git pull && sh deploy/install.sh && php artisan sitelog:smoke && sh deploy/check.sh
```

The built files are in the repository, so the server needs no Node. The page is closed for a few seconds. Migrations only add.

## Go back to an earlier version

```
git log --oneline -5
git checkout <commit> && sh deploy/install.sh && sh deploy/check.sh
```

The database stays as it is; older code ignores newer columns. Return with `git checkout <branch>`.

## Backup and restore

Every night an encrypted copy of the database goes to `storage/app/private/backups` and is kept 14 days. Photos, recordings and PDFs are not in it: Hostinger's own backup holds them. **Keep a copy of `BACKUP_KEY` outside the server.** Without it no backup opens.

```
php artisan down
php artisan backup:restore backups/sitelog-YYYYMMDD-HHMMSS.bak
php artisan up
```

It checks the whole file first and asks before it replaces anything. People must sign in again.

## When something is wrong

| What you see | What to do |
|---|---|
| "Cron has not run" | hPanel → Advanced → Cron Jobs: the line above must be there |
| AI is OFF (key) | `GEMINI_API_KEY` is empty. With a free key only typed notes become drafts. Voice and photos need a key with billing on and then `GEMINI_PAID_TIER=true`; never write `true` for a free key, because Google may use and read what it gets there. After changing `.env`: `php artisan config:cache` |
| Give a package the voice and photo AI | A paid key as above, then Admin → Construction Management → Settings → "Packages with voice and photo AI". Write it in the package too: Admin → Catalog → Products |
| AI is OFF (price) | Admin → Construction Management → Settings → Model prices: the chosen model has no price |
| Logs wait for the next day | Today's AI money is spent. It starts again at midnight, or raise the budget in Admin → Construction Management → Settings. Nothing is lost |
| A model was retired by Google | Admin → Construction Management → Settings: write the new model name and its price, then "Test the connection" |
| A log failed | Admin → Construction Management → AI log → Try again. The customer is not charged twice |
| geckox.net does not answer | Customers go on with the last known licence until its end date |
| A customer complains about a log | Ask them to allow support access (in their Settings). Without it nobody at GeckoX can read a log |
| The storage is nearly full | Shorten "Keep recordings", or move files to S3: `SITELOG_DISK=s3` with the `AWS_` values |

Errors are in `storage/logs/laravel-DATE.log`. They hold no transcripts, tokens or phone numbers.

## Secrets

| Secret | Where | To change it |
|---|---|---|
| `GECKOX_TOOL_SECRET` = `SITELOG_TOOL_SECRET` | `.env` here and of geckox.net | Change both within a minute, `php artisan config:cache` in both |
| `GEMINI_API_KEY`, `SONIOX_API_KEY` | `.env` here | New key at the provider, then `config:cache`, then delete the old one |
| `BACKUP_KEY` | `.env` here and your own safe | Old backups need the old key |
| `APP_KEY` | `.env` here | Changing it signs everyone out |

## Tests

`sh tools/verify.sh` runs everything; its first lines say what each part needs. `tools/stack-test.sh` runs the real License Panel, website and Construction Management together in a browser.
