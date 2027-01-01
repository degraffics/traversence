# sm-system-key-2 (#524): the System-ticket fold's follow-ups

r2 built on Sync 2027-01-01 10:23 UTC (mirror 3d59b5d; r1 on 09:55, 0ada585), after #952 (sm-system-key, #516). Zip `releases/handover/sm-system-key-2.zip`, sha256 0f6ec78d4281c473db36aeb3789f01b94aaecc8eb4ce2a7a66dfd20265772ad3; one file, `app/lib/SupportIntake.php`.

1. BUSY_SQL inside the lock: the re-check in SupportQueue::merge's transaction selects `BUSY_SQL AS busy` on the member's task rows `FOR UPDATE` (all rows locked, each read by the one rule). The read before the merge used BUSY_SQL since #952 r2.
2. The name: `foldSystemDuplicates` since #952 r2 (a sweep, safe twice). The test now keeps `foldSystemOnce` out of the file and the clock.
3. Back-off: a merge SupportQueue::merge refuses writes one line on the refused ticket ("Not folded into <kept>: <merge's reason> ... The clock won't try again until this ticket or <kept> changes ..."), its evidence the pair's state (`refusalState`: both tickets' status and merge, the ids merged into the member), and one No-go. Each later run compares the state with the last line's and skips the pair (reported as "refused before, nothing changed since") without opening a transaction. A change (for one, the merged-in ticket restored) re-arms it. r2 (R&Q's No-go 3346): only merge's own refusals back off (a plain RuntimeException before the callback); a PDOException (a deadlock) or a throw from the callback keeps its No-go and is tried again next run.

Tests: `tools/support-step5-tests/system_ticket_key.php` 31/31 with the zip, 27/31 on live, 29/31 on r1. session_door 124/124; the rest of support-step5 the same with the zip as on live.

## What the system learned
- Back off only on a refusal you can name: PDOException extends RuntimeException, so "catch the refusal" must check the class exactly and where it was thrown, or a one-off deadlock is treated as a rule (R&Q 3346).
- A refusal that is always the same is state, not an event: keep the state it was refused in beside the refusal and retry only when that state changes, not on a clock (R38).
- The test trees need sync-storage and sync-trvgo PHP too (session_door reads website/ and trvgo/ callers): a sync-app-only sparse mirror gives 122/124 on live and on the zip alike.
- build_job_retry.php varies between runs on live and on a lay-over alike (timing), a flaky test to ticket apart.
