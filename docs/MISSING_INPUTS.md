# What only the owner can supply

Nothing here stopped the build. Each missing part has a pretend version that is tested.

## For going live with the web app (phase 1)

| # | What | Where to get it | Where it goes |
|---|---|---|---|
| 1 | Gemini API key. A free one makes drafts from typed notes only. Voice and photos need billing on | aistudio.google.com → API keys, and Billing with a monthly limit | `.env` of the tool: `GEMINI_API_KEY`, and `GEMINI_PAID_TIER=true` only with billing on |
| 2 | A database and its user | hPanel → Databases | Given once to `deploy/configure.php` |
| 3 | The shared secret | `openssl rand -hex 32` | `GECKOX_TOOL_SECRET` in the tool, `SITELOG_TOOL_SECRET` in geckox.net |
| 4 | A mailbox that sends | hPanel → Emails, such as support@geckox.net | `.env` of the tool: `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_MAILER=smtp` |
| 5 | Final prices and quotas | Your decision. See the unit costs in `docs/DECISIONS.md` | Prices: geckox.net Admin → Products. Quotas: License Panel → Plans |
| 6 | A lawyer's reading of the privacy text and terms | Your lawyer. Points to raise: voice and photos go to Google for processing, 90 days of recordings, workers seen in photos | geckox.net Admin → Pages |

Optional: a Soniox key (`SONIOX_API_KEY`) as a second speech provider, with its price in Admin → Site Log → Settings. An S3 bucket (`SITELOG_DISK=s3`, `AWS_…`) when photos outgrow the hosting.

## For the phone apps (phase 2)

- Android upload keystore and its passwords, as repository secrets. Google Play developer account ($25 once).
- Apple Developer account ($99 a year).

## For the desktop software (phase 3)

- Windows code signing certificate.
- Apple Developer ID (the same Apple account).
