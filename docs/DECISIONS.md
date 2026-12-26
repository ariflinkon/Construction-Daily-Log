# Decisions

All made on 22 December 2026 while building phase 1, by the builder unless it says "owner". Anything that changes cost or behaviour is here.

## The owner's choices, 22 December 2026

- **Cloud software.** GeckoX Site Log is shown under Products (cloud software, GeckoX cloud), not under Tools.
- **AI off for now.** No package has the voice and photo AI, and no package text promises it. The administrator can switch it on for single packages (setting `ai_plans`). Without it nobody is offered a recording.
- **Typed notes may use a free key** (setting `ai_text`). Google's terms for unpaid use allow it to use the text and let people read it, and ask not to send personal data. So a free key gets the typed note and nothing else, translations stay off, and the person agrees to it separately (`ai_consent_free_at`).
- **Written by hand, the note becomes the summary**, until the person writes a better one.

## Money

- **What a log costs.** `php tools/cost.php`: a log with 3 minutes of voice and 6 photos costs about $0.062 = 7.8 taka with Google's prices from 1 January 2027 (about 4.4 taka until then). The prompts, schemas and prices are the real ones; the length of the answers is assumed, because there is no key yet to measure with. Rate: 124.70 taka per dollar (Bangladesh Bank, 17 December 2026). A payment fee of 2.5% is assumed.
- **What is left at full quota, from 1 January 2027:**

  | Plan | AI cost a month | Left, monthly price | Left, yearly price |
  |---|---|---|---|
  | Starter, 30 logs | 234 taka | 253 taka (52%) | 156 taka (40%) |
  | Pro, 150 logs | 1,168 taka | 99 taka (8%) | **−154 taka** |
  | Business, 500 logs | 3,892 taka | **−1,455 taka** | **−1,943 taka** |

  Suggested: Pro 70 logs and 210 minutes, Business 150 logs and 450 minutes, or higher prices. The starting limits of the prompt were kept, because prices and quotas are the owner's to decide. They are changed in License Panel → Plans, the words of the packages in Admin → Products.
- **Models.** `gemini-3.8-flash` hears and writes the log, `gemini-3.5-flash-lite` captions and translates. Prices from ai.google.dev, with the date from which each holds, in the settings. A model without a price is not used, because its cost could not be limited. Soniox `stt-async-v6` is ready but has no confirmed price, so it stays off until one is typed in.
- **Budgets.** $10 a day for everybody and $1 for one customer. Over budget, logs wait for the next day and nothing is charged.
- **Free trial.** Pro for 7 days with 15 AI logs and 45 minutes. The first paid licence ends the trial, so a suspended customer cannot go on with the rest of it.

## Licence and quota

- One company per licence owner. States are computed from the last answer of geckox.net. While it is silent, the last answer counts until its own end date, then the app is read-only.
- A suspended customer can still read and download.
- Extra units an administrator gives count for the current period only. Made PDFs do not count as storage; photos and recordings do.
- Months begin at midnight in Dhaka. A trial has its own period and never starts again.

## Logs

- Approving needs a person. Before that a PDF carries `খসড়া / DRAFT` and no signature. A draft cannot be shared with a link.
- The AI never replaces a row a person changed. Rows carried forward from yesterday are marked for checking until approval.
- Figures nobody said are removed by a check after the AI, also from photo captions. A translation that changes a figure is dropped and the original words are used.
- An approved log that is opened again becomes revision 2. The old PDF stays and its QR page says that a newer one exists.
- Weekly and monthly summaries count approved logs only and use no AI.
- File names carry `-day` or `-night` when the shift is not the full day.

## Files and phones

- The browser makes photos 1,920 px at most, takes the place out and keeps the time. Sound becomes MP3, 16 kHz mono, in pieces of 5 minutes.
- What is recorded goes to the phone's own storage at once and is sent when there is a network. The page for a new log opens without a network after one visit.
- The manifest, the service worker and the health check are served without a session. Safari asks for them without cookies, and a guest's cookie in the answer signed people out at random.
- mPDF draws ya-phala wrong in some words, so an invisible joiner is added. Pictures of 60 conjuncts and 30 sentences are compared with Chrome in every test run.
- App calls are signed: `GXSL-APP-V1`, path, time, one-time number and body hash, with an ES256 key of the device.

## Phone apps

- Flutter 3.50.4. `clients/core` has no screen in it and serves the desktop software too. `clients/device` is a small plugin of our own for the key in the secure chip, sound and photos, because the ready ones did not give a plain ES256 key or AAC pieces.
- API client and texts are generated from `docs/openapi.yaml` and the language files. A test fails when they no longer fit.
- Sound is AAC with ADTS headers, 16 kHz mono, about 32 kbit/s, cut every 5 minutes between two frames. Google documents AAC, so FLAC was not needed. `sitelog:smoke --live` asks with a real file once there is a key.
- The phone gives each thing its id, so sending twice makes nothing double. When two people changed the same log, both versions stay and the person chooses.
- Below the smallest supported version the app starts nothing new but still sends what waits.
- Without the owner's key a build has its own id and the name "Construction TEST". A key is never made on GitHub.
- Deleting an account waits 30 days and takes the owner's company with it. The account at geckox.net itself is removed by support, who gets a mail.
- Managing the team stays on the web. The app neither shows it nor links to it, because the plans are beside it.
- The app is tested on an emulator with Maestro, which taps like a person, against the real backend with the pretend AI.
- The fonts Outfit, Noto Sans Bengali and Anek Bangla are under the SIL Open Font License.
- **The app follows `access.ai`.** `full`: record, photos, note. `text`: no recording, the note comes first and can become a draft. `none`: no AI wording, logs are typed and the note is the summary. The app sends with the permission which text the person read (`ai_consent_free`), because a phone may send it days later, when the service has changed.
- **Sizes to touch** are 48 × 48, except the days of the calendar: seven columns on a 360 wide phone leave 44.

- **The apps have the works pages too** (owner, 23 December 2026): all 63 kinds of records, the reports, attendance, schedule, drawings with pins, marks on photos, timeline, calculator and BOQ import. Forms, lists and reports are drawn from what the server says about them, so a new kind needs no new app.
- **The menu is in front** (owner, the same day): five places at the bottom (Today, three that this person may use most, All menus) and all subjects as tiles on the first page. Same names and order as on the web.
- What the package does not have is shown closed, without a price or a link. Team, rates, report design and devices are changed on the website, because the plans are beside them; the app says so in one sentence.
- A new entry can be written without a network and is sent once. Changes of an old entry, approvals and reports need the network; what was seen before can still be read, with its time.
- The place of the phone is taken only when somebody presses a button for it, after a sentence that says why, and everything works without it. The service for the background that the library brings is taken out.
- Marks on photos are drawn on the phone and packed as JPEG with the Dart package `image`. `geolocator` gives the place and `file_selector` the files of the system.
- The sum of a line is no longer called by the name of the sum of the paper: a line of a running bill said "Net payable" on screen and on the PDF.
- The test that keeps prices out of the app now looks for a written price (৳ and a number, BDT, words for buying). The amounts of the company itself are shown with ৳.

## Hosting

- Hostinger refuses shell commands and has no worker, so everything runs in the scheduler's process, jobs last 40 seconds at most, and queue, cache and sessions are in the database.
- Built files are in the repository, because the server has no Node.
- `install.sh` clears only configuration, routes and views. Clearing everything would also drop limits and running work.

## Changes in the other two apps

- License Panel: one column (`devices.platform`), one product, three plans, two Store API calls, entitlements in the licence object. Nothing existing changed meaning.
- geckox.net: two tables, a hidden product, device and release calls, a push to the tool, five admin pages. New behaviour is switched on per tool in `config/tools.php`, so Tender Match Engine is as before.
- geckox.net, an older fault found by the three-app test: the box with the numbers for manual payment never opened at checkout. Fixed.
- geckox.net admin: a row is written to the audit log before the tool is asked, so an unanswered change is visible too.
- First setup: geckox.net shows the page and asks this app only for the questions (`POST /site/setup`, then `/site/setup/save`), because the owner wants every GeckoX project to open the same way. `/start` leads there, and `/login` back to the page that was asked for. See `docs/online-tools.md` in the Business Hub.

## The works upgrade (23 December 2026)

- The owner approved a list of 94 features and asked for all of them at once. How it is built: `docs/WORKS.md`.
- One generic engine for 63 kinds of records instead of 63 modules. One description gives the API, form, list, PDF and history.
- The record tables are shared by all kinds, with the values in JSON and the columns that are searched or summed beside it. MariaDB on this hosting handles that well for the size of a contractor, and a new kind needs no migration.
- Charts are drawn by a small component of our own (bars, lines, S-curve) and the Gantt chart too. No chart library was added. Colours were checked for colour-blind readers in both themes, and every chart has its numbers below it.
- Drawings are read in the browser with PDF.js, served from our own domain.
- Weather comes from MET Norway (free, CC BY 4.0) and is fetched on the server a few times a day, with the place rounded to about a kilometre.
- Prices of the packages were not changed. The larger packages now do much more, so the owner may want to look at them.
- Reports by e-mail and the AI that reads receipts, challans and added voice notes are built and tested, but stay off until there is a mailbox and a paid key. The product page does not promise them.
- TDS, VDS and VAT rates are not filled in, because they change with the budget and nobody has confirmed them. Each company writes its own.
- A won tender in Tender Match Engine opens the form of a new project here, with the facts of the notice. The contract price is not in a notice, so it is left empty.
- The menu has no "More". Nine subjects, the same everywhere and in one order (`App\Modules\Records\Menu`, `resources/js/lib/menu.ts`): as tiles on Today, in the side of a computer, and on a page of all menus with a search. The bar at the bottom of a phone holds Today, the first three places the person may open, and all menus. The phone app follows the same names and order.
- openspout (Excel files) has a published fault in its reader, and the fixed version needs PHP 8.4 while the live host answers with 8.3. `SafeWorkbook` refuses such files before the reader sees them, and `composer.json` says why the audit passes. Update the library and remove both when the host answers with PHP 8.4.

## Repository

- The owner said the repository will be made private later. Until then it is public, and holds no secret.

## Look

- The look (names, titles, colours, themes, typefaces, pictures) comes from the Branding page of geckox.net: `App\Support\Brand`, table `brand_looks`, starting values in `config/brand.php`. No name, colour or logo is written elsewhere; the title never holds the word GeckoX. The owner changes it without code (2026-12-25).

## Name and address (27 December 2026)

- The owner asked for a professional name without a brand in it, in the address too. The app is "Construction Management" and stands at `geckox.net/construction-management`; the product page is `/construction-management-software`. The product keeps the name that the owner gave it, "Construction Site Management System".
- The inner names stay as they were: product code `geckox-sitelog`, key prefix `GXSL`, app id `net.geckox.sitelog`, folder `sitelog-app`, the `SITELOG_` settings, the cookie, and the databases on phones and in browsers. Licences, orders and unsent logs hang on them.
- `/sitelog` works on without an end (`App\Http\Middleware\OldAddress`): QR codes on printed reports lead there. Pages answer 301; the API and signed calls are answered in place, because installed apps follow no redirect.
