# Build state

**Phase 1 (backend, web app, License Panel, geckox.net): built and tested. Not live. Waiting at STOP A for the owner's reply.**

| Milestone | State |
|---|---|
| M0 Recon | done |
| M1 License Panel 2.4.0 | done, branch `geckox/project-thread-jmur35` there |
| M2 geckox.net bridge | done, same branch name there |
| M3 to M6 foundation, API, AI, review, PDF, share, web app | done |
| M7 Admin pages on geckox.net | done |
| M8 Hardening | done: test gate, three-app test, deploy rehearsal, documents |
| Phase 2, phone apps | not started. Only the owner's own yes in chat starts it |
| Phase 3, desktop | not started |

## Where to go on

- The rules of the work are in `docs/MASTER_PROMPT.md`, the reasons in `docs/DECISIONS.md`.
- Tests: `sh tools/verify.sh`. The API for the apps: `docs/openapi.yaml`.
- Build geckox.net from `main` and the panel from `claude/project-thread-pmz26f`. The default branch of geckox.net on GitHub is old.
- Before going live: `docs/GO_LIVE.md` and `docs/MISSING_INPUTS.md`.

## Not verified

- The real Gemini and Soniox. There is no key. The drivers are tested against answers in the documented form, and `sitelog:smoke --live` and `sitelog:evals --live` are ready.
- The real Hostinger server. The installation was rehearsed on Apache, PHP-FPM with shell functions off, and MariaDB 10.11.
- Recording in Safari. WebKit has no pretend microphone, so there the tests cover everything except recording; recording is tested in Chromium.
- Real e-mail, and a real phone with a real microphone.
