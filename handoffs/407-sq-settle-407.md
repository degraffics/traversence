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
