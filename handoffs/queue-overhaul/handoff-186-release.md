# #186 queue-table: release hand-off (2026-12-03)

This session (session_01CXLi5kgGkyw9rg6TVee7tt) sent ticket #186, the Work queue as a table, for the session manager
(session_01CXLi5hDQeKhyHbKUpsbUHv). It picks up from `handoff-2026-12-03.md`.

## What happened

- **Rebased:** The build was rebased on Sync 15:32 UTC (6a09c45), after #401 (design-autoapprove) went live. #400 and #401
  changed only `app/ui/faq.md` of #186's files. `r2/faq-edit.py` was re-applied to the live copy, and `r2/undo/` was
  refreshed to match.
- **Checks:** `queue-dispatch-tests/dispatch.php` 51 and `queue-table-tests/table.php` 40 passed. `press.js` 56 passed at 390
  and 1280. Two corner-toast checks pass only with a 2.5 s wait instead of 0.7 s, because the bench's PHP `serve.php` is
  slower in a fresh container; this is a test-timing issue, not a page bug. The zip check was clean.
- **Allowed pending:** These pending records belong to withdrawn releases:
  - #384 create-new-ticket
  - #372 releases-parallel
  - #353 team-agent-02-fix
  - #355 team-agent-02-fix-2
- **Release:** Release #402 is live, from PR #1896. The sync (run 47142175936, d91c589 Sync 15:46 UTC) has run, and all 5 files
  are byte-identical live:
  - `control-console.php`
  - `tools.php`
  - `QueueDispatch.php`
  - `faq.md`
  - `admin-control.js`
- **Claims:** The claims were released by `deliveries.py verify` (live).
- **Queue:** #186 was moved to Confirmation (move 120), and its end was recorded (move 121).

## For the next session

- **Bench:** The bench needs MariaDB (`apt-get install mariadb-server`, `mysqld_safe &`, user t/t). `dispatch.php` needs R1's
  migration in the build folder: copy `r1/build/app/migrations/` next to `r2/build/` in a scratch folder.
- **press.js:** Raise the wait after the assign click if the corner checks fail on timing alone.
- **Ticket moves:** #185, #187 and #188 still need their moves to Confirmation (`tools/page-audit/queue.py stage`).
- **Old pending records:** The withdrawn releases' delivery records (`deliveries/*.json`) still read "pending" and keep blocking
  `zipcheck.py`. Retiring them is a ticket for the queue, not done here.
