# Support #407 (sm-diagnosing-backlog): release sq-settle-407

Builder: the CTO role, session_01CXLi5hatiQiVPVwuCUaLhF, move 1655 (start move 1664). Built on Sync: 2026-12-31 21:30 UTC (mirror dae4f3a).

## Step 1: what the 339 are (live read verify, 23:10 UTC, numbers only, runs deleted)
Diagnosing 339: Issue 242, Request 70, Alert 27; every other category 0. Subject searches inside Diagnosing: "release" 63, "escalat" 8, Batch 2,
site share 2, identity 2, Time allowed 1, Diagnostic 1, "stuck" 0, "could not" 0. releases/support-moves.json holds 53 session-made tickets in all, so
about 260 of the Issue and Request tickets are Work-queue imports. The list has no area or channel filter in its URL, and a live read's log carries
numbers only, so area and source were not counted directly.

## Step 2: what this release does
See the zip's release.json. A handover PR can't carry decisions/, so the decision note below goes in its own docs PR:

**Note, 2026-12-31 (support #407, key sm-diagnosing-backlog, move 1655; a suggested change from the CTO's builder, decided at its ADR and Tier 4 gates; the table above is kept):** code settles what a rule decides in Diagnosing (`app/lib/SupportSettle.php`, release sq-settle-407). The trigger was 339 tickets in Diagnosing at 23:10 UTC (Issue 242, Request 70, Alert 27; move 1664's thread).
1. *A duplicate machine alert* is merged into the oldest open one (the existing merge, with its Undo): a System ticket whose subject and request match another open System ticket's word for word in the same area, category and visibility, apart from dates and times.
2. *An alert whose condition has cleared* leaves Diagnosing for Closed by a new code-only event, `closed_cleared` ("Closed: the alert's condition has cleared"). Its reason names the record read. For now there is one condition: "A support task is stuck" (system:stuck-task-N) once task N is no longer No-go, is gone, or its ticket is closed or merged.
3. *An already-set question* from System, Agent or Audit, where the Diagnostic's ADR check by code answered "set" with sources, is closed as already set (`closed_set`), citing those sources. A Founder's, staff member's or member's question is never closed this way.
Each move writes "Settled by code" on the thread with an Undo on that line. A close's Undo is the code-only event `settle_undone` (Closed → Diagnosing); a merge's Undo is unmerge. No person or agent can make `closed_cleared` or `settle_undone`, and a ticket with a Running task is never settled. It runs at the Diagnostic task's event and in the clock's catch-up (R38).
Not done, and offered as "Suggest a change to 0184 §5's note (move 21006)": a Work-queue import still in Diagnosing whose Work ticket is cleared or withdrawn would close by code, citing Work #N's done_how. Move 21006 now has those tickets' tasks "run by their norm" once the Work ticket closes.


## What the system learned
- Most of the backlog is Work-queue imports (Issue and Request). The settle rules reach only the machine Alerts. Draining the imports needs the suggested change to 0184 §5's note (move 21006) above, decided at its tier.
- `live_read_words.py <run>` deletes the run's log the first time it reads it. Save its whole output in a single pass (`--keep`, then write it to a file), or the numbers are gone.
- A handover PR can't touch decisions/. A decision note for a release goes in a separate docs PR (release_send.py reviewed).

## Rework after the gates' No-gos (moves 1706, 1717)
Builder: the CTO role, session_01CXLi5k2mmMREVb19shekwF (start move 1738), on mirror b163f90, rebuilt on aacfe3a (Sync 2027-01-01 00:02 UTC; the zipped files byte-equal). New zip sha256 346ea300c892788d423e1fb9ddb21b6b7cd3db7f2df45ff7109411595f7da3b8.
In the shape release 2's rule 4 was built in (`handoffs/407-sq-settle-407b.patch`), copied in place:
- **Sweep (1706):** `SupportSettle::candidates` reads only tickets a rule can reach (channel System, or a staff Question from System, Agent or Audit), newest first, past a kept cursor that wraps (`cursor($pdo, 'settle')`, one row in `support_settle_backup`, made by code and safe twice). Work-queue imports are never read.
- **Atomic moves (1717):** each move is one transaction: the ticket's tasks locked and re-read (`stillFree`, `SELECT … FOR UPDATE`, none Running), the move, and its Undo line (`undoLineIn`, a failed insert throws and rolls the move back). Merges go through `SupportQueue::merge`'s new `$within` callback (run before its commit; false rolls it back); closes run `apply` inside the settle's own transaction, then `after()`. `one()` skips when called inside a caller's transaction (the clock catches up). The old post-commit `undoLine` is gone.
- **staging-tables.php:** support_settle_backup named in OWN (each site's own, never carried; the zip check's R14).
- **Claims (1717):** every zipped file (staging-tables.php::OWN --add too) is claimed under this session (SupportQueue.php::TRANSITIONS, EVENT_WORDS, REASON_REQUIRED, tick, apply, merge --change; CODE_ONLY --add; SupportRun.php::startTask, undo --change; settled --add; SupportSettle.php and the FAQ --add); the handover json names this session.
- **Tests:** settle_by_code.php 44/44 (new: a task Running mid-settle stops the merge and the close; a failed Undo line rolls both back; LIMIT+5 newer alerts that stay ahead of an older duplicate, which merges on the next run, and the read wraps). On release 1's zip it fails 7 of 40.

## What the system learned (the rework)
- Release 2's patch must be re-based on this: `ensureBackup` and `cursor` now exist here, and `cursor()` takes a run name (`cursor($pdo, 'work')` for rule 4). Its sweep hunk and its own `stillFree`/`undoLineIn`/`ensureBackup` copies become duplicates to drop.
- `SupportQueue::merge` always opened its own transaction, so no caller could add a guard or a line to it; the `$within` callback is how a caller's check and line go inside it.
- A MariaDB trigger that SIGNALs on a body pattern is a clean way to test "the line insert failed" without a seam in production code.

## Rework r2 (Release & QA's No-go, move 1770)
New zip sha256 0843c50a197f9a7a71adbe0ffaa5a443f1233f6ad428a89afac4757611788bb8, on aacfe3a.
- A task sent to its session and not yet started (Queued with a call id, `SupportRun::SENT`) is busy: `SupportSettle::BUSY_SQL` in `running()` and `candidates()`, and the same test in `stillFree()` inside the move's transaction.
- The event path's Diagnostic task is marked Done inside the move's transaction (`one()`'s `$inside` callback from `SupportRun::settled`), per the advisory.
- Whole-file change claims on SupportQueue.php and staging-tables.php (`checkout.py claim <file>:: --change`); `zipcheck.py --session session_01CXLi5k2mmMREVb19shekwF` is clean.
- settle_by_code 48/48 (4 new: sweep, one(), event path, in-transaction re-check); 4 of 48 fail on 346ea300. support-step5 before/after: only settle_by_code and the flaky build_job_retry pair differ.
- Learned: "busy" for a support task is Running or Queued with a call_id (the run cap's inFlight), not Running alone; and a claim that names functions doesn't cover a file's top-level lines (`<file>::` does).
