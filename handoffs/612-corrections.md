# #612 · The system learns from corrections (item 9) — release corrections-1.zip

Ticket #612, item 9 of `research/discussions/2026-12-09-batch-stall-and-scheduler.md` (Jason, 2026-12-09). Builder session
session_01CXLi5iChmAwVeBRMwMXrdm, started by the CEO session. PR #2147 (merged into `main`).

## What's in it
- `app/lib/Corrections.php` (new): `TYPES` (the fixed list: label, step, owning role, the logic it points to; add a type
  here and in `tools/page-audit/queue.py` `ETYPES` as it appears, `test_queue_corrections.py` checks they agree), `tag()`,
  `typeExisting()` (the `correct` move), `audit()` (the daily tally into `correction_tallies`; the second correction of a
  type opens one "Make this a check or rule: …" ticket for its lane, kept in `correction_patterns`; a done ticket reopens when
  its type returns; a withdrawn one stays withdrawn), `report()` (the gauge in `GaugeTasks::report` → build-requests.json:
  `corrections`).
- `QueueDispatch::record` takes `etype`/`eby` (checked before the insert); `GaugeTasks::fromGit` passes them and applies
  `{"correct": {"match", "type", "by"}}`.
- `team_audit_tick` never ran: the script exited on live before `Scheduler::run` and the job was in `Scheduler::QUIET`, while
  the queue lives on live. Now it records its run first; on live it runs `Corrections::audit` ($0, no AI); on staging the
  findings audit (0179 Piece 2) as before. Not QUIET: a missed day shows as a late job.
- `staging-tables.php`: both new tables Follows live; `correction_patterns.task_id` linked.
- `queue.py`: `record … --etype --eby` (required on an incident and on "Draft review: returned …"), `correct <id> --match
  --etype --eby`.
- Tests: `tools/corrections-tests/corrections_db.php` (MariaDB; `php corrections_db.php <sync-app>`),
  `tools/corrections-tests/test_queue_corrections.py`; `tools/team-tests/audit.php`'s job assertion updated.

## What the system learned
- A job that exits before `Scheduler::run` and sits in `QUIET` can never be seen as not running: a daily job records its run
  first, and only a job that truly logs only when it works is QUIET.
- This build's own first send was blocked by the zip check's R14 (two new tables with no class in `staging-tables.php`): the
  same error as #22's call 22-261210085151. Recorded on #612 as a `draft-staging-tables` correction, so the daily audit
  counts it with #22's and opens its check-or-rule ticket.
- `typeExisting()` prefers a record that reads as a correction: system lines (e.g. the PM's 0182 incident on a failed call)
  quote the same words afterwards.
