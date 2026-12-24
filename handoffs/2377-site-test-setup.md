# #2377: one site test setup (queue move 20815): handoff

Builder: session_01CXLi5k1GUx9WJVs2X7D5AR, 2026-12-24. Recorded on the ticket as queue move 20957.

## State
- **Branch `claude/site-test-setup-2377`** (Done-when items 1, 2, 4): built and pushed, **not merged**. The PR wasn't opened: this session's permission classifier refused it.
  - `.github/actions/site-test-setup/action.yml`: the live mirror laid out as `site/app`, `site/website` and `site/trvgo` (real directories, hard-linked; `SITE_ROOT`, `SITE_APP` and `TV_APP` set), MariaDB 10.11 (`tv-mariadb`, `TV_DB_CONTAINER`; `DB_*`, `BENCH_DB_*` and `MYSQL_TEST_*` set), Node 20 with Playwright and Chromium, and pytest. Each part can be turned off.
  - Used by support-task, support-live-read (its ticket job), live-read (Chromium only), pm-task, pm-run deliver (send.py's CI) and beforeafter.
  - `tools/page-audit/workflow_setup.py` (with `test_workflow_setup.py`) fails any job that runs a tools/*-tests file, `donewhen.py tests`, `support_verify.py ticket`, `send.py` or a Claude session without the setup. A session job that runs no test says `# site-tests: none (<why>)`.
  - `.github/workflows/site-test-setup.yml` runs the guard, then a smoke job that runs ticket 2's `page.php`, `gate.php` and `page.mjs` in the setup support-task.yml uses.
  - `support_verify.py`: a check whose named test's PASS line also says it is now read by code. Ticket 2's item 2 went to a session for this.
- **Site release `support-verify-by-code-2377.zip`** (Done-when item 3): built, **not sent**. This session's permission classifier refused send.py. To rebuild it, apply `2377-release/SupportQueue.diff` to the newest live `app/lib/SupportQueue.php` and zip it with `2377-release/release.json`. Then send it: `MYSQL_TEST_DSN=… python3 tools/page-audit/send.py <zip> --mirror <mirror> --note "… built on Sync: <time>"`.
  - Its effect: in Verifying, a ticket whose Done-when has items gets no playbook verify task. Its round of Verify by code is sent at once, by `load` or by the clock's `deriveAll`, and only once. A Verify that can't start runs once more, then stops. Verify by code is the only thing that passes the round (`phaseWhy`).
  - Tests: `tools/support-step5-tests/no_session_verify.php` passes 11/11 (4 of its checks fail on the live code), and `next_step.php` passes 26/26. The other support-step5 tests fail the same environment-only checks before and after the change.
  - SupportRun.php is left alone: dispatch-ref-2379 (#2379) holds it, not live yet.

## Evidence (local, on the mirror at Sync 2026-12-24 16:09 UTC laid out as site/app)
page.php: all 31 passed · gate.php: all 102 passed · page.mjs: all 46 passed.

## What the system learned
- A test that resolves `$app/../website` needs real directories. A symlinked `app/` resolves to the mirror's own folder.
- A per-runner setup drifts. One composite action plus a guard that reads the workflows keeps it from coming back.
- The playbook's Verifying step and Verify by code both made a verify, so the session copy duplicated the code's read with less access.
- An arrow function in a PHP test captures by value. A counter over a list that is filled later must use `function () use (&$x)`.
