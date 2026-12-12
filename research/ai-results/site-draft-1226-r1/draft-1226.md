PLAN:
- app/lib/FlowGuard.php is read-only for this ticket: the fix is already live. Cause: #10's $1.68 of calls was judged against the old flat $0.20 done-ticket norm. #1126 r7/r8 replaced it with per-kind norms (costNorm; ticketOver = 2× the sum of the calls' kind norms, each floored by its seed from TaskCall::KINDS).
- Check: remeasureOne() lifts guard:t:10 once ticketOver is no longer over. sweep() and pausedWhy() both call it, so the pause lifts on the next outcome, Live event, queue drain or start.
- Assumes: #10's pause why starts with "its calls together cost". If its why is "a <kind> call cost more than 2× its kind's norm", remeasureOne returns false for it and leaves it alone. In that case costNorm for that kind needs its own fix, and that is a separate draft.
- No code change is needed, so there are no CHANGES. Any new test case is added by the applying session only if a change is made. The existing tools/guard-tests/test_kind_norms.php already covers remeasureOne.
- The applying session reads #10's History and confirms the pause is lifted. It then records "Escalation done: …" on #1226 (0183 §7–8), naming the cause and the check above.
FILES:
CHANGES:
