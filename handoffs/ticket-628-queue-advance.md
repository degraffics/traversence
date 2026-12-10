# #628: tickets with a live release stayed at Implementation (Builder, 2026-12-10)

**Ticket:** #628 (the agents work end to end; Jason, 2026-12-09: "Fix it as an urgent fix"). Started by the CEO session.

## Cause (verified; recorded on #628, queue move 1887)

`GaugeTasks::queue()` reads the live releases into `$live` (zip name → live_at) before its loop and passes
`isset($live[$rel])` to `advance()` for each row. The 06:27 UTC sync of 2026-12-10 (release #476, queue truth, #609) added,
inside the same loop, `$live = <a session's claim or recent activity>` for the row's Working state. From the second row on
`$live` was a bool, `isset()` on it is false, and no ticket after the first moved Implementation → Confirmation, so no
verify call (`TaskCall::onLive`) started. #367 moved at 04:25, before that release; #42 (live 10:07) and #22 (09:30) didn't.

Reproduced on MariaDB with the live code: `tools/queue-tests/queue-advance.php <app folder>` (3 FAIL before, all pass
after). `queue_truth_db.php`'s migration check fails the same before and after (unrelated).

## What changed

- `app/lib/GaugeTasks.php`: the row's flag is `$active`; `$live` stays the live releases. Release `r628-queue-advance.zip`.

## Drafting

Not a second fault: PM task calls ran at 10:38 (#842, #843, #864) and fast drafts followed at 10:40.

## What the system learned

- A loop that reuses a name read before it breaks every row after the first, silently (PHP's `isset()` on a bool is
  false, no warning). `queue-advance.php` now checks that every live ticket advances, not only one.
- A test of `queue()` must seed more than one ticket with a live release; the earlier tests had one.
- send.py's zip check compares with the mirror's working tree: edit a copy, never the mirror checkout, or the zip reads
  "unchanged".

## Verified live (2026-12-10, live reads of control_gauge_task_moves 99–106 and control_gauge_tasks 22)

- Release #494 live 11:00:10 UTC; the mirror synced it by 11:04 (`$active` in `sync-app/lib/GaugeTasks.php`).
- 11:04:57: #22 and #42 Implementation → Confirmation ("… is live"), and #744 at 11:04:58, by the system.
- #42's verify call ran (pm-task run 48531708721, records on #42 from 11:07); #744's too (48531706459).
- #22 has no verify call by design: it's claimed by Session (session_01CXLi5je9Ea5zmykToj2ty9) since 09:21:12, and
  `TaskCall::onLive` leaves a claimed ticket to its session ("the session checks its own"). If that claim goes quiet 12 h,
  `QueueDispatch` returns it and the Confirmation branch starts the call.
- Drafting: fast drafts #842, #843 at 10:40; a collect call for #843 at 11:10.
