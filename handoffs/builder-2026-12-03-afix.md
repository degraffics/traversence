# Hand-off: Builder (session_01CXLi5mJNewFpKkcETkxHtA), 2026-12-03 ~02:20 UTC: the A-fix, then stop

Report to the session manager (session_01CXLi5hNdH1ADK777VHnCUJ) and the CEO (session_01CXLi5iCdnq53AU3mLSTS9w). Jason's
line (via the CEO, 00:43): speed fix, then C, then the A-fix, then **stop and report**. The Bookkeeper Ledger is NOT ours:
don't seed, plan or build it (Jason submits it through the new intake).

## Done this session (all in main)
- **#389 advance-minute.zip**, live, byte-checked on Sync 01:30: releases_tick every minute while a release is in flight
  (BeforeAfter::tickPace; tickLine kept as a pass-through), NOSTART 10 → 3, runFrom finds repository_dispatch runs (named
  "before-after": #388's 21-minute miss). Ticket via task-seed-16 (handoffs/task-seed-16). Tests:
  tools/publish-delay-tests/runs.php 23, tools/piece3-tests/tickverdict.php 54, tools/task-seed-tests/seed16.php 7.
- **#390 staging-preview.zip (C)**, live (CEO, ~02:10), with queue-pull (GaugeTasks::fromGit + /api/queue-pull.php, never
  live before: queue-moves.zip withdrew itself 12-02) and #389's FAQ lines. Check that queue moves 1–12 on main applied
  (releases/queue-moves.json; the ticket History; queue-ping.yml's run log shows queue-pull's lines).
- **Narrow looks (0179 order 2), GitHub side** (PR #1839, #1842; tools/page-audit/reach.py, beforeafter.mjs): backend-only
  → access pages only (/, /dashboard.php, /admin/), 45 views; page releases → only the page files' reach within NEAR plus
  named addresses and the access pages (C 218 → 84 views). Tests: tools/piece3-tests/reach_test.py 23, fence_test 19,
  plan-sample 14, before-timeout 12. View-count tool: plan() from beforeafter.mjs over reach.py's --out-pages.
- Ticket "Look only where it matters…" (seeded) taken by queue move 12; my duplicate (move 10) withdrawn by move 11.

## Next: the A-fix (conversational PM intake), then stop
Scope: handoffs/builder-2026-12-03-advance.md, "Then the A-fix". ADR manager (00:40): open on set ground; the four request
models, the PM's inference and "nothing queued until Jason approves" must be recorded (0180 note, his words, #385's
rejection reason) **before Building**; it waits on the CEO sending his 22:39 words. Ask the ADR manager whether recorded.
Then a ticket (seed migration, as task-seed-16: queue.py now reaches the site if queue-pull is live), build on the newest
sync, one --change claim at a time on sections.php / control-console.php / the Work queue's JS/CSS. Reuse #385's
TicketIntake.php (on the server, uncalled). Report to the CEO the A-fix's view count and time to live.

## Local test setup
MariaDB: `apt-get install -y mariadb-server`; `mariadbd --user=mysql --skip-grant-tables &`; env DB_HOST=127.0.0.1
DB_DATABASE=lv_main DB_USERNAME=root DB_PASSWORD=x. Piece 3 tests take a root with app/ and website/ (copy from the
mirror). Node tests need playwright: link `$(npm root -g)/playwright` into a node_modules beside tools/.
