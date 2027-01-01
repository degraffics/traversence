# sm-system-key-2 (#524): the System-ticket fold's follow-ups

Built on Sync 2027-01-01 09:55 UTC (mirror 0ada585), after #952 (sm-system-key, #516). Zip `releases/handover/sm-system-key-2.zip`, sha256 2390ad28c0570cefc2b4b3f4e1d8b64e2d10fbd77fdce51e23a6752444b9e013; one file, `app/lib/SupportIntake.php`.

1. BUSY_SQL inside the lock: the re-check in SupportQueue::merge's transaction selects `BUSY_SQL AS busy` on the member's task rows `FOR UPDATE` (all rows locked, each read by the one rule). The read before the merge used BUSY_SQL since #952 r2.
2. The name: `foldSystemDuplicates` since #952 r2 (a sweep, safe twice). The test now keeps `foldSystemOnce` out of the file and the clock.
3. Back-off: a merge SupportQueue::merge refuses writes one line on the refused ticket ("Not folded into <kept>: <merge's reason> ... The clock won't try again until this ticket or <kept> changes ..."), its evidence the pair's state (`refusalState`: both tickets' status and merge, the ids merged into the member), and one No-go. Each later run compares the state with the last line's and skips the pair (reported as "refused before, nothing changed since") without opening a transaction. A change (for one, the merged-in ticket restored) re-arms it.

Tests: `tools/support-step5-tests/system_ticket_key.php` 29/29 with the zip, 25/29 on live. session_door 124/124; the rest of support-step5 the same with the zip as on live.

## What the system learned
- A refusal that is always the same is state, not an event: keep the state it was refused in beside the refusal and retry only when that state changes, not on a clock (R38).
- The test trees need sync-storage and sync-trvgo PHP too (session_door reads website/ and trvgo/ callers): a sync-app-only sparse mirror gives 122/124 on live and on the zip alike.
- build_job_retry.php varies between runs on live and on a lay-over alike (timing), a flaky test to ticket apart.
