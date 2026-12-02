# pipeline-pause: the release pipeline's one switch (the Builder, session_01CXLi5j43PSRGLytBL5HLWv, 2026-12-02)

Ticket: "Release pipeline paused: one switch on the Releases page stops intake, publish and advance" (handoffs/task-seed-12,
seeded by this release's migration). Jason's ruling of 2026-12-02 through the CEO (T4, CTO review); the CEO's "build" of
18:36 UTC: plan as written, staging only; (a) a Publish staging run already going finishes, new runs refused; (b) Turn off,
Roll back, Withdraw stay allowed; (c) pause and resume stay with releases.publish (no CTO grant).

Built on Sync: 2026-12-02 14:35 UTC (efc666e); the releases published since touch none of these files. Zip: `pipeline-pause.zip`
("review": true: it stops on staging; nothing is published without Jason's approval through the CEO).

| File | What changed |
|---|---|
| `app/lib/Releases.php` | `pipeline()`, `held()`, `setPipeline()`, `resumesPipeline()`; the gate in `fromUpload`, `fromGit` (builds left in git, `git_held`), `act()` (HELD_ACTS; id 0 = the switch), `straightOn`, `autoPublish` (remembered as `autopub:<id>`, carried on by `tick` once resumed), `fromStagingInbox`, `tick`, `barState`; `goLive` turns the pause off for a `"resumes_pipeline": true` release from git; Pulse case `release:0` |
| `app/lib/BeforeAfter.php` | `advance()` holds waiting releases while paused |
| `app/lib/StagingPublish.php` | `start()` refuses a new run while paused (a running one is returned as before) |
| `app/admin/sections.php` | `tv_admin_mod_releases`: the Release pipeline card (#rel-0), held buttons greyed with the reason, upload greyed |
| `website/js/admin-releases.js` | Pause (a reason first) and Resume; the card drawn again by the page's own look |
| `app/scripts/releases_tick.php` | says it's paused each run; counts the releases to carry on after a resume |
| `app/ui/faq.md` | "Can the whole release pipeline be paused?" |
| `app/migrations/2026-12-02_task_seed_12.sql` | the two task-seed-12 tickets (`seed12.py`), rows added only |

Tests: `php tools/pipeline-pause-tests/pause.php <live app/lib> handoffs/pipeline-pause/build` (48 checks, MariaDB, fake
GitHub); `php tools/task-seed-tests/seed12.php <live app/lib>` (7). Piece 3's pipeline, ruling1, onstates, tickwait, closed,
rule2 and release-tests/record pass the same on the build as on the live lib.

On staging: releases_tick never runs there and site_releases lives on live only, so the job's gate is proved in the MariaDB
tests; staging proves the release's own checks, the code loading, and Withdraw as its way back. Left: Jason's approval
through the CEO, then Publish, the live check of the card at 1280 and 390, and Roll back proved on live if asked.
