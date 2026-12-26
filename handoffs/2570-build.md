# #2570: one order for the support queue's lists

**Live** as Release #882 (byte-checked by the site, sync 910ee6b): `support-list-order-2570.zip`, sha256 f315947b0f6a96e2862506cf2489abc9302444e01a864674aebaba139f4b04b9, handed over on PR #3003, built on Sync 2026-12-26 12:41 UTC (f685c3d). Gates: planning Go (ADR manager), build Go (Release & QA), Tier 4 Go (CTO, privacy, move 23188), design (PM). Claims returned.
The code is in `2570-release/zip/` (with `release.json`); map `2570-map.json`.

## Built
- `SupportQueue::listOrder($key, $dir, $hid)` (add): the one order. With a login's `hiddenSql`, a private row runs last whichever way a column sorts (move 22386), and among themselves by ticket number alone (the CTO, `2526-build.md`); then SORTS' key, by default the badge (0184 §1: priority, tier highest first, due, id). With no login (`nextInOrder`), the badge alone.
- `listByStatus`, `listPage`, `nextInOrder` order by it alone (#2526's ADR condition 5; ADR 22985 (c); Done-when move 22990). The page's order is unchanged; `listPage` now orders private rows by number too.
- FAQ `0145-support-list-by-status.md`: one sentence on private rows and the next ticket.
- Tests: `tools/support-step5-tests/list_order.php` (13; on the old live code 8 fail: listPage gave Resolving's private rows 52,51,50 where listByStatus gave 50,51,52) and `support-list-order-test.php` (the Done-when: list_order, list_status, page).

## Open for later
- `listPage` has no caller on the live mirror since #2526's switch (R11: dead code). Kept, as the Done-when named it; deleting it (and moving page.php's and list_order.php's uses) is a ticket of its own.

## What the system learned
- **Two orders drift silently.** An add built beside an old function (#2526) left two ORDER BYs; one fix (#2536) reached only one of them. The test that the two lists agree, status by status, every sort both ways, caught it in one run. When a release builds beside, its test should compare the two.
- **A claim names the session that holds it.** A claim made with another session's id (copied from the queue's history) was accepted; check `get_session` before claiming, and pass your own id.
- **The DSN has a semicolon.** Sourcing test-db-start.sh's output unquoted cuts `MYSQL_TEST_DSN` at `;dbname=` ("No database selected"). Quote the values before `set -a; .`.
- **due_at is NOT NULL** in support_tickets, so a "NULL sorts first" concern on the badge doesn't arise (ADR manager's note, answered).
