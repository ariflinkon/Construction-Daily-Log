# Build state

**Phase 1 is merged and installed at geckox.net, hidden from customers. Phase 2 (phone apps) is built and being tested, pull request 2. Not merged.**

| Milestone | State |
|---|---|
| M0 Recon | done |
| M1 License Panel 2.4.0 | done, branch `geckox/project-thread-jmur35` there |
| M2 geckox.net bridge | done, same branch name there |
| M3 to M6 foundation, API, AI, review, PDF, share, web app | done |
| M7 Admin pages on geckox.net | done |
| M8 Hardening | done: test gate, three-app test, deploy rehearsal, documents |
| Phase 2, phone apps | built in `clients/`; the owner said yes on 22 December 2026 |
| Phase 3, desktop | not started. Only the owner's own yes in chat starts it |

## Where to go on

- The rules of the work are in `docs/MASTER_PROMPT.md`, the reasons in `docs/DECISIONS.md`.
- Tests: `sh tools/verify.sh`. The API for the apps: `docs/openapi.yaml`.
- Build geckox.net from `main` and the panel from `claude/project-thread-pmz26f`. The default branch of geckox.net on GitHub is old.
- Apps: `sh clients/tool/check.sh` for everything without a phone. The workflow `apps` builds the APK, AAB and iPhone app and uses them on an emulator and a simulator. Stores: `docs/STORES.md`.
- Before going live: `docs/GO_LIVE.md` and `docs/MISSING_INPUTS.md`.

## Not verified

- The real Gemini and Soniox. There is no key. The drivers are tested against answers in the documented form, and `sitelog:smoke --live` and `sitelog:evals --live` are ready.
- The real Hostinger server. The installation was rehearsed on Apache, PHP-FPM with shell functions off, and MariaDB 10.11.
- Recording in Safari. WebKit has no pretend microphone, so there the tests cover everything except recording; recording is tested in Chromium.
- Real e-mail, and a real phone with a real microphone.
- The app in the stores, and signed for them. There is no key and no developer account.
