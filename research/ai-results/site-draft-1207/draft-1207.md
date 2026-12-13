PLAN:
The stopping rule already exists in code: QueueDispatch::lostCalls (run from QueueDispatch::sweep, which the drain and QueueDispatch::record already call) and TaskCall::onLost. What is missing is the call-lost entry in Corrections::TYPES naming this ticket and its test as the stopping rule.
- QueueDispatch::lostCalls: the "never started" path is already there. `$least` is min(UNSTARTED_MIN, shortest kind minutes + margin), a call with no start record has `started` = 0, and `$never` marks it lost at UNSTARTED_MIN. No change is needed.
- TaskCall::onLost: one retry (`again`), a second lost in a row (lostRuns >= MAX_FAILS) opens one help request, the machinery type keeps it out of the ticket's failure counts, and `retry` is false for old calls so there is no loop. No change is needed.
- Corrections.php: the call-lost entry's logic string now names #1207 and its test (tools/ lost-call test), so a later call-lost correction reopens #1207 through the audit's pattern. The type key stays the same. The ticket is looked up by correction_patterns.
Assumes: GaugeTasks::add, Corrections::pattern and Corrections::reopenIfReturned behave as shown (read-only in this file). Assumes: the apply session adds the test under tools/ (e.g. tools/queue-tests/lost_call_test.php); the name here is descriptive only.
Assumes: the correction_patterns row for call-lost points at #1207. If the audit opened a different ticket for this type, the reopen logic follows that row, not this text. Verify on the live table.

FILES:
app/lib/Corrections.php @ a6ef55b5fea3c9a1

CHANGES:
=== app/lib/Corrections.php ===
<<<<<<< OLD
QueueDispatch::lostCalls and TaskCall::onLost (#1136; pipeline map 2026-12-11 S4, order 11): past its kind\'s minutes plus QueueDispatch::CADENCE_MIN the call is marked, not counted against the ticket, and its kind started once more; a second in a row goes to a help request'],
=======
QueueDispatch::lostCalls and TaskCall::onLost (#1136; pipeline map 2026-12-11 S4, order 11): past its kind\'s minutes plus QueueDispatch::CADENCE_MIN (a call that never started: QueueDispatch::UNSTARTED_MIN) the call is marked, not counted against the ticket, and its kind started once more; a second in a row goes to a help request. Stopping rule named on ticket #1207 with its test (tools/, added by the apply session: a call past its limit is marked call-lost once and retried once, a second becomes one help request, a call that never started is covered); a later call-lost correction reopens #1207 and is not re-ticketed'],
>>>>>>> NEW
