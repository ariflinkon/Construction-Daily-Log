# Build state

**Phase 1 (backend, web app, License Panel, geckox.net): built, tested and installed on the server on 22 December 2026.** Voice and photo AI is off for every package; see `docs/DECISIONS.md`, "The owner's choices".

| Milestone | State |
|---|---|
| M0 Recon | done |
| M1 License Panel 2.4.0 | done, installed |
| M2 geckox.net bridge | done, installed |
| M3 to M6 foundation, API, AI, review, PDF, share, web app | done |
| M7 Admin pages on geckox.net | done |
| M8 Hardening | done: test gate, three-app test, deploy rehearsal, documents |
| Works upgrade: 94 features for the whole of a contractor's work | done, see `docs/WORKS.md` |
| Phase 2, phone apps | started, after the owner's yes (STOP A) |
| Phase 3, desktop | not started |

## Where to go on

- The rules of the work are in `docs/MASTER_PROMPT.md`, the reasons in `docs/DECISIONS.md`.
- Tests: `sh tools/verify.sh`. The API for the apps: `docs/openapi.yaml`.
- Build geckox.net from `main` and the panel from `claude/project-thread-pmz26f`. The default branch of geckox.net on GitHub is old.
- How it was put on the server: `docs/GO_LIVE.md`. Still missing: `docs/MISSING_INPUTS.md`.

## Not verified

- The real Gemini and Soniox. There is no key. The drivers are tested against answers in the documented form, and `sitelog:smoke --live` and `sitelog:evals --live` are ready.
- Recording in Safari. WebKit has no pretend microphone, so there the tests cover everything except recording; recording is tested in Chromium.
- Reading real receipts and challans. There is no paid key; the reader is tested against pretend answers.
- The import into a real Tally. The file follows Tally's published format and its vouchers balance.
- Push messages on a real iPhone.
- Real e-mail, and a real phone with a real microphone.
