# The works part: everything beside the daily log

Added on 23 December 2026: the owner's list of 94 features, which turns Construction Management from a daily log into software for the whole of a contractor's work.

## Two engines

- **Records** (`app/Modules/Records`): one table for every kind of paper. A kind is a few lines in `kinds/*.php`: its fields, its lines, who sees and writes it, the steps it goes through, its code and the package it is in. The API, the forms, the lists, the PDF, the history and the checks all follow from that description. A new kind needs no migration and no screen: add the description, its words in `lang/{bn,en}/records.php`, and what it does to the books, if anything.
- **Books** (`Books.php`): what an approved record changes in money, stock and dues is written to `postings`, once for each record and written anew when the record changes. Every balance, stock and ledger is a sum of postings, so two reports can never disagree.
- **Figures** (`app/Modules/Figures`): every dashboard and report is a named figure with cards, charts and tables. One description gives the screen, the PDF, Excel and CSV.

Other parts: `Weather` (MET Norway), `System/Remind` and `System/Push` (alerts), `Companies/Portals` (the client's page), `Records/Webhooks`, and API keys.

## Who may do what

`Tenant::RIGHTS` is the only place. Beside the roles of the daily log there are two:

| Role | Sees money | Writes |
|---|---|---|
| Accountant | always | all money and people; reads logs |
| Storekeeper | never | goods in and out of the store of their projects |

The owner decides for each manager and engineer whether they see money. Without it, amounts are taken out on the server, not only hidden on the screen.

## Which package has what

`Plans::PARTS` and the `plan` of each kind. A customer who goes to a smaller package keeps reading what they wrote.

## Steps

`Kinds::FLOWS`. A record counts in the books only in the steps marked as effective. An expense, a payment or an order above the company's limit also needs the owner's approval.

## Rules that are easy to break

- A tax rate is empty until the company writes it. The app never supplies one.
- The weather is what a forecast model says for the place, not a measurement. Every screen and paper says so and names MET Norway.
- A person's place is read once, when they press the check-in button.
- Marks on a photo are kept beside it. The photo itself never changes.
- A photo of a receipt or challan only fills in a form. A person saves it.
- Titles of records are kept with codes (`@cement`, `2026-12-23`) and turned into words by `Records::shown()` in the reader's language.
- Transactions that give out numbers are tried three times, because two people can write at once.

## Tests

`tests/Feature/RecordsTest.php`, `FiguresTest.php`, `LinksTest.php`, and `works()` in `tests/Pest.php`, which makes one record of every kind. `e2e/works.spec.ts` opens every page with the same records and does a day of work by hand.
