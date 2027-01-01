# Support #407 (sm-diagnosing-backlog): release 2, sq-settle-407b

Builder: the CTO role, session_01CXLi5hEuwLTAunvEnsTgQa (start move 1714, plan move 1715), under the CTO's Tier IV Go with seven conditions (move 1699).
Built on release 1 (sq-settle-407, PR #3108, zip ca14578e) over the mirror at Sync 2026-12-31 23:18 UTC (b163f90).

## Status
**Handed over** by session_01CXLi5jqa5UsF1RGKVtPs2f (the CTO role, start move 1827) as `releases/handover/sq-settle-407b.zip`, rebased on release 1 as live
(#939, sq-settle-407 r2) over the mirror at Sync 2027-01-01 00:43 UTC (fafb766). The earlier builder's patch applied to every file but
SupportSettle.php, whose rule 4 was redone by hand on release 1's helpers: its own copies of `stillFree`, `undoLineIn`, `ensureBackup` and a
one-argument `cursor()` are gone; `settleWork` goes through release 1's `close()` (which gains a `$during` step for the task withdrawals and the
Undo data, and keeps one()'s `$inside` step for the Diagnostic event path); rule 4's catch-up keeps its own cursor run `work`; its reads and its
re-check use BUSY_SQL (a task sent and not yet started is busy); `reopenOne` never runs inside a caller's transaction (the catch-up reopens it).
Claims: whole-file `--change` on the six libraries, `--add` on the FAQ, all under this session.

## What it does (the patch)
- `SupportSettle` rule 4 (`workDone`, `settleWork`): a Work-queue import in Diagnosing whose Work ticket is cleared or withdrawn closes by the
  code-only event `closed_work` ("Closed: Work done"); `closed_reason` = "Work done: Work #N: <done_how>: … cleared/withdrawn at <t> UTC".
  Conditions 1–3: the work_queue door's own import line (`Imported from Work-queue ticket #N as received`), a staff channel only, no reply or note,
  nothing a person wrote after the import (`byCode`: code, intake, the ticket's task agents and session/call records are not persons; unknown = person).
  Consolidated into an open root: Pending · Other ticket on the root's support ticket (resumes by `resumeWaiters`); no root ticket: left alone.
- One transaction per move: tasks locked and re-read (none Running), the engine's move, its tasks withdrawn, its Undo line (move 1717's findings).
- Backed up first (`support_settle_backup`); a one-time `backlog()` sweep (marker row `sq-settle-407b-backlog`), then the event
  (`SupportRun::onWork('closed')` settles before waking followers) and the catch-up (`sweep`, with a cursor so stayers never block: move 1706's finding).
- Undo (`settle_close` rule work, `settle_wait`) puts back status, status_at, due_at, capacity_wait and each task. Reopen: `workReopened` from
  `TaskCall::reopenSweep`, `Corrections::reopenIfReturned`, `QueueReview::unconsolidate`/`unretire`; `TaskCall::undoReopen` fires the close again;
  the catch-up reopens any with no event.
- Measures: `closedKind()` = work_done, `workDoneCount()`; the tick reports `work_done`. Only Resolved counts as a fix.
- FAQ `app/ui/faq/180-work-queue/0175-support-closed-work-done.md`.

## Tests
`tools/support-step5-tests/settle_work.php` (50 checks: the earlier 45 plus a task sent and not yet started, one sent between the read and the move, and the event path's in-transaction step and its rollback; condition 7: cleared, withdrawn, consolidated-open-root, person-written, Running-task,
rerun, Undo, reopen), plus release 1's settle_by_code (48), queue_turn (62), run_cap (22), sweep_starve (10), no_dead_ends (40), task_contract (31):
all pass on the build. queue_review_db and e2e_chain give the same result with and without the patch.

## What the system learned
- Release 1's two No-gos (a sweep that rereads the same 60, a move whose Undo line is written after its commit) apply to every settle rule; rule 4
  was built with both fixed. Release 1's rework should take the same shape (`stillFree`, `undoLineIn`, a cursor).
- `QueueReview::consolidate` writes the Work row directly and fires no support event; only the catch-up sees it.
- A test elsewhere in support-step5-tests leaves `app/data/support-paused.json` overwritten in the site copy: copy it back before running
  `support-allow-list-test.php`.
- A patch kept for a later release goes stale as soon as the release before it is reworked: here release 1's rework added the same helpers the patch
  carried. The hand-off should name which helpers it expects from the release before, so the rebase is "drop the copies, call release 1's".
- `close()` with a `$during` step is how any later settle rule adds work inside the move's transaction without another transaction of its own.
