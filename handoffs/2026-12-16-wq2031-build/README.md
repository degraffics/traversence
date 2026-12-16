# #2031 one ticket per cause: paused build (2026-12-16, at the CEO's word, move of 15:17 UTC)

Built and tested, not sent. `app/` holds the release's files built on Sync 2026-12-16 15:05 UTC (faq.md on release #602's copy);
`release.json` is its record. The zip in this folder predates two later edits (staging-tables.php's ticket_guard, TicketGuard::say once): rebuild the zip from `app/` + `release.json`.

Left to do: once #2030 (queue-cleanup-2030.zip) is Live, re-claim app/lib/GaugeTasks.php::add and app/lib/QueueReview.php::escalationRuns,
re-apply their small hunks (GaugeTasks::add: TicketGuard::before/opened, 5 lines; QueueReview::escalationRuns: `cause:` runs) on #2030's
live copies, check every other file against the newest sync, run tools/ticket-guard-tests (DB test + spawn_paths.py) and
tools/batch-tests/e2e_chain_test.php (flow r2/r3 fail on live too), then send.py with ticket 2031.

## What the system learned
A system state about a ticket (late, over cost, a check due or stopped) belongs on that ticket; a ticket-making path needs a gate at the one
insert (GaugeTasks::add), not a fix in each path, and a static register (spawn_paths.py) so a new path is reviewed for "one per cause".
