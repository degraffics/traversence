# #2426: the support queue passes its turn by code (built and live, 2026-12-25)

**Live** as Release #852 (06:29 UTC, byte-checked, sync 241eda1): `support-queue-turn-2426.zip`, sha256 dae24aaa…, PR #2907.
Plan and why: `2426-plan.md`. Rule: decisions/0184 §1, note of 2026-12-25. Code: `SupportRun::advance`, `SupportQueue::passTurn` and `nextInOrder`.

## Read on live (06:35 to 06:45 UTC, by the builder)
- `/admin/dashboard/support/2`, 1280 and 390: "Its turn is over (Resolved). Next: TRV-20261218-00005…", stamped 06:29 UTC.
- The list read about 06:35 UTC still had TRV-20261218-00005 first (Critical IV, Escalated), so the pick matches the order.
- TRV-20261218-00005 (ticket 5): its waiting task, the Decision Brief on the playbooks draft, was sent and its session confirmed. It ended at 06:38 in a
  question for Jason; the ticket reads Evaluating.
- **Not read:** ticket 5's own line "It is this ticket's turn". It is under "Show all" by now, and the live read doesn't open that fold.
- Another role still has to judge Verifying; this is the builder's own read.

## Open
- **The queue now waits on Jason's answer on ticket 5.** An Escalated or asked ticket keeps the turn, by the rule. If it waits too long, the way
  on is a release that edits `app/data/support-paused.json`.
- Ticket 2's page at 1280 with its folds open is 1404 wide (the tasks table, `table.g`; seen in live-read run 51740148982). With folds closed it fits.
  This release changed no markup or CSS on that page.
- The FAQ entries of `180-work-queue` don't show: the folder has no `topic.md` on live (already reported).

## What the system learned
- **Run `rules_check.py` with the zip before the handover.** `map_check.py` Go and a clean `zipcheck.py` don't cover it. release-send refused this release
  at 06:08 because the map's path didn't name the admin section (`dashboard/support`), and no notice of the refusal reached the builder's session.
- **An event and the clock can start the same task twice.** Reading a task as Queued and then sending it needs a lock per task, taken without waiting.
- **`data_reason` must follow the data to its end:** what a re-read ticket can do (send a reply to its requester, start paid jobs), not only the new rows.
- An `INSERT IGNORE` inside the transaction deadlocked two processes; it runs by itself just before.
- `session_door.php` can fail once when two copies run at the same time, because its lock's name is server-wide.
