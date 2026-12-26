# Security

Checked against OWASP ASVS level 2, by chapter. "Test" names are in `tests/Feature` unless said otherwise. This is the builder's own check, not an outside audit.

| Chapter | How it is met | Proof |
|---|---|---|
| Design | Three apps, one shared secret, one direction word per call. The tool stores no password and no card | `docs/online-tools.md` in the website's repository |
| Sign-in | Only at geckox.net. A one-time code (60 s) comes back with a random `state`. Apps use the system browser with PKCE S256 and exact redirect addresses | SiteTest, AppAuthTest |
| Sessions | Database sessions; cookies Secure, HttpOnly, SameSite=Lax, only under `/construction-management`. App tokens are stored as hashes, last 60 minutes, and rotate; an old refresh token closes the whole session | AppAuthTest "closes the session when an old one comes back" |
| Devices | Every app call is signed with a key that never leaves the device, with time and a one-time number | AppAuthTest "not signed, old, changed or sent twice" |
| Access control | `company_id` and a global scope on every company table; a stranger's id gives 404, never 403. Roles as in Appendix B of the prompt | TenancyTest walks every route; LogsTest walks the table of roles |
| Input | Every field is validated; ids of another company in a body are ignored; lists have limits | ContractTest checks every answer and field against `docs/openapi.yaml` |
| Output | React and Blade escape everything. The PDF gets its own escaped texts and no outside address | ReportsTest |
| AI | Speech, notes and photos are data in the prompt. Answers must fit a schema; figures nobody said are removed; a person approves | AiTest "takes orders hidden in speech for words", `resources/evals` |
| Files | The type is read from the content, images are drawn again without GPS, size and pixels are limited, names are made here. Served only through a check | UploadTest, TenancyTest "private files only through a check" |
| Cryptography | HMAC-SHA256 and `hash_equals`; ES256 for devices; AES-256-GCM for backups; random numbers from the system | SiteTest, OperationsTest |
| Share links | 256 random bits, an end date, can be taken back; a wrong, ended or revoked link looks the same. The QR page shows no log content | ReportsTest, TenancyTest "guessing" |
| Errors and logs | No stack trace outside; logs hold no transcript, token, key or phone number; what an administrator does is kept with a reason | AdminTest |
| Transport and headers | HTTPS only, HSTS, a Content Security Policy with a nonce, no frames, private pages not cached | PagesTest, `deploy/check.sh` |
| Limits | Per address and per person; quotas are taken with one atomic update; a daily AI budget | PagesTest, AccessTest, `tests/Database/ParallelTest.php` |
| Privacy | Consent before the first AI use; support cannot read a log unless the customer allows it for a limited time; recordings go after 90 days; export and delete everything | AiTest, AdminTest, OperationsTest |
| Phone apps | The device key stays in the secure chip or keystore. Tokens are in the system's secret store, recordings and photos in the app's own folder, and none of it goes into a phone backup. Signing out removes all of it. HTTPS only | `clients/core/test_live`, `clients/mobile/test` |
| Dependencies | `composer audit` and `npm audit` in the test gate; GitHub Actions pinned by commit | `tools/verify.sh audit` |

## Known limits

- The website account decides who gets in. Two-step sign-in would have to be added there.
- The hosting is shared. A stolen hosting password opens everything, so turn on two-step sign-in at Hostinger.
- Recordings and photos lie unencrypted in a private folder on the hosting account.
- Backups are on the same account until `BACKUP_DISK` points somewhere else.
- Google processes the voice and photos. Voice and photos are refused without the paid tier, whose terms say that the data is not used to improve products. Over a free key only the typed note is sent (no names of a report, no words of a recording, no list of site words), after a separate permission that says Google may use and read it. Before changing a paid key to a free one, switch "AI is on" off and wait until nothing is processing.
- No outside penetration test has been made.

Report a problem to support@geckox.net.
