# #1136 release 13: verify timing and the self-withdrawn rework (2026-12-12)

Built from the live copy (Sync 2026-12-12 05:44 UTC, `1022749`), sent as `chain-r13-1136.zip` (`app/lib/TaskCall.php` only; PR #2282).

## What held the proving tickets, and the fix
- #708 (verify 708-261212054110): release #558 went Live at 05:41:02 and its verify started at once (`onLive` on the Live event). It read
  the mirror before the sync carrying #558 was byte-checked, then failed, and a rework began on a release that was already right.
  Fix: `TaskCall::verifyWait` holds a verify until its release's byte check is recorded on the ticket at or after Live. The byte check's own
  record starts the verify (`onRecord`). R20 says "live" means synced and byte-checked.
- #13 (verify 13-261212053858): its Done when ("every hourly job runs each hour") was read 5 minutes after Live. Fix: a Done when that names
  a recurring run (`recurringWait`: hourly 70 min, daily 24 h 10 min, weekly) waits until that run is due after Live (`verifyat:<id>`).
  The drain starts it then (`waitSweep`, run from `reworkSweep`).
- Both: a failed verify that started before either event is not a failure (`verifyEarly`, `onVerifyEarly`). There is no rework, no
  incident and no help request, and `verifyCalledSince` doesn't count it, so a new verify follows on the event.
- #698 (release #559): it withdrew itself on its staging checks (`Releases::selfWithdraw`) at 05:38. `GaugeTasks::relGone` wrote "Release
  withdrawn: … Withdrawn by itself: its checks on staging failed … Back at Building". No rework read that record and nothing started one.
  Fix: `reworkOf` reads that record as the release's rework, with the zip taken from the record. `onRecord` starts it on the record's
  event. The apply brief says "withdrawn by its own checks on staging, which found: …". #698's current state (only the old record) gets
  the rework on the drain's next apply.
- #373 and #708 weren't on staging. Releases #558 and #560 went live at 05:41 and 05:42. #373's verify passed at 05:48. #708's rework
  found nothing to build, and its evidence path failed ("named no zip").
- e2e: a new step 'chain r13'. The Work path's publish and byte-check steps now expect the verify to start on the byte check.
  `tools/pipeline-repairs-tests/brief-apply.php` gets the byte check that #367's release had. Live 21/23, build 23/23.
- Releases.php wasn't changed. A stale claim from the r11 session (session_01CXLi5irjk5qQxPxg2i72dH, whole file, until 08:23) holds
  it. Releasing another session's claim was refused, so the rework start went into TaskCall instead.

## What the system learned
- A verify is only as good as the moment it reads: a check started on Live reads a mirror one sync behind. The event a verify waits for
  is the one that makes its Done when visible (the byte check, or the recurring run's due time), never the publish itself.
- Every way a release can be withdrawn must lead to its rework. A review's withdrawal did (agentBack), but the staging checks' own did not.
- Suggest a change to decisions/0182: a verify call starts on its release's byte check, and after the next due run for a Done when that
  names a recurring run. A verify that ran before that is not counted.
