# Build state

**Phase 1 is live at geckox.net and on sale. Voice and photo AI is off for every package; see `docs/DECISIONS.md`, "The owner's choices". The server part of phase 2 (phone apps) is live since 24 December 2026 (pull request 2 here, pull request 32 of geckox.net). The apps are not in a store. The work waits at STOP B: only the owner's yes in chat starts phase 3.**

| Milestone | State |
|---|---|
| M0 Recon | done |
| M1 License Panel 2.4.0 | done, installed |
| M2 geckox.net bridge | done, installed |
| M3 to M6 foundation, API, AI, review, PDF, share, web app | done |
| M7 Admin pages on geckox.net | done |
| M8 Hardening | done: test gate, three-app test, deploy rehearsal, documents |
| Works upgrade: 94 features for the whole of a contractor's work | done, see `docs/WORKS.md` |
| Phase 2, phone apps | built in `clients/`, with the works pages and the menu in front; the owner said yes on 22 December 2026 (STOP A) |
| Phase 3, desktop | not started. Only the owner's own yes in chat starts it |

## Where to go on

- The rules of the work are in `docs/MASTER_PROMPT.md`, the reasons in `docs/DECISIONS.md`.
- Tests: `sh tools/verify.sh`. The API for the apps: `docs/openapi.yaml`.
- Build geckox.net from `main` and the panel from `claude/project-thread-pmz26f`. The default branch of geckox.net on GitHub is old.
- Apps: `sh clients/tool/check.sh` for everything without a phone. The workflow `apps` builds the APK, AAB and iPhone app and uses them on an emulator and a simulator. Stores: `docs/STORES.md`.
- How the web version was put on the server: `docs/GO_LIVE.md`. Still missing: `docs/MISSING_INPUTS.md`.

## Not verified

- The real Gemini and Soniox. There is no key. The drivers are tested against answers in the documented form, and `sitelog:smoke --live` and `sitelog:evals --live` are ready.
- Recording in Safari. WebKit has no pretend microphone, so there the tests cover everything except recording; recording is tested in Chromium.
- Reading real receipts and challans. There is no paid key; the reader is tested against pretend answers.
- The import into a real Tally. The file follows Tally's published format and its vouchers balance.
- The place of a real phone. The emulator is told where it is.
- Push messages on a real iPhone.
- Real e-mail, and a real phone with a real microphone. The emulator records silence.
- The app signed in to the live geckox.net. The server part is live and its public answers were checked, but nobody has signed in with the app there.
- On the iPhone simulator: expense, cash book, search in the menu and place. GitHub's Macs were too slow or missing. The other flows passed.
- The app in the stores, and signed for them. There is no key and no developer account.
