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

The works upgrade uses the same two inputs: the paid Gemini key (1) also reads receipts and challans, and the mailbox (4) also sends the daily, weekly and monthly reports. Your accountant should confirm the TDS, VDS and VAT rates that your own company writes under "Rates, e-mail and links". The lawyer (6) should also read these: workers' names and wages, the place of staff at check-in, the client's page, and the place of a site sent to MET Norway for the weather.

Optional: a Soniox key (`SONIOX_API_KEY`) as a second speech provider, with its price in Admin → Construction Management → Settings. An S3 bucket (`SITELOG_DISK=s3`, `AWS_…`) when photos outgrow the hosting.

## For the phone apps (phase 2)

`docs/STORES.md` says how, step by step.

| # | What | Cost | Where it goes |
|---|---|---|---|
| 1 | Google Play developer account | 25 USD once | Your own |
| 2 | Android upload key, made on your computer | none | GitHub secrets `ANDROID_KEYSTORE`, `ANDROID_KEY_PROPERTIES` |
| 3 | A test account with a package, for the reviewers of the stores | none | Play Console → App access |
| 4 | Apple Developer account, only for iPhone | 99 USD a year | Your own |

## For the desktop software (phase 3)

- Windows code signing certificate.
- Apple Developer ID (the same Apple account).
