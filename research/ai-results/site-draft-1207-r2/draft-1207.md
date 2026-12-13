PLAN:
- The ticket says call-lost is already stopped by QueueDispatch::lostCalls + TaskCall::onLost (#1136). The code is in place, so this ticket closes the gap and does not add a rule.
- Checked in the carried code. TaskCall::lostCalls is not a method; QueueDispatch::lostCalls is, and it runs in QueueDispatch::sweep, which QueueDispatch::drain and every QueueDispatch::record (via teamStep/PmCommand events) reach. The sweep calls it first, before the claim rules.
- A call that never started is handled. The `started` column is true only if a record from session "PM task call (<call>)" follows the call record. When it is false and age >= UNSTARTED_MIN, `$never` is true and the call is lost then, not at the kind's limit plus margin.
- TaskCall::onLost keeps one retry (the first lost call of a kind restarts it through again()). A second lost call in a row (lostRuns >= MAX_FAILS) records one escalation help request, guarded by a count of open ones. The claim is returned, the incident is typed call-lost (a MACHINERY type, so never counted), and there is no loop.
- One real gap found in QueueDispatch::lostCalls: `$least = min(self::UNSTARTED_MIN, min(KINDS minutes) + $margin)`. Since UNSTARTED_MIN (20) is below any kind's minutes plus 60, `$least` is always 20, so the SQL only reads calls at least 20 minutes old. That is correct for never-started calls, and the PHP check then defers the others. This is intended, so there is no change.
- The change made here is in Corrections.php, the call-lost entry. It names this ticket (#1207) and its test as the stopping rule, so a later call-lost correction reopens #1207 instead of being re-ticketed.
- Assumes: Corrections::audit's pattern lookup keys on correction_patterns by etype, and an existing row for call-lost with task_id 1207 makes reopenIfReturned apply. I do not seed that row here. The entry's logic text carries the name, and the apply session seeds the pattern and writes the test tools/queue-tests/call_lost_test.php (a call past its limit is marked once and retried once, a second becomes one help request, a never-started call is covered).
- Assumes: GaugeTasks::task returns the row array or null, as shown in the reference.
- Follow-up, not in this release: the cause of runs never starting (Actions dispatch or report-job failures).

FILES:
app/lib/Corrections.php @ a6ef55b5fea3c9a1

CHANGES:
=== app/lib/Corrections.php ===
<<<<<<< OLD
a second in a row goes to a help request'],
=======
a second in a row goes to a help request. Stopping rule: ticket #1207 (a call with no outcome past its limit is marked call-lost once and retried once, a second in a row becomes one help request, a call that never started is lost after QueueDispatch::UNSTARTED_MIN; test tools/queue-tests/call_lost_test.php); a later call-lost correction reopens #1207, it is not re-ticketed'],
>>>>>>> NEW

QUESTIONS:
