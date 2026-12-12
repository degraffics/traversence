PLAN:
No file change. The brief and scope name app/lib/FlowGuard.php as read-only, and the code already holds the fix, so a patch would only invent a second one.
Cause: #10's $1.68 was measured against the flat $0.20 done-ticket norm (the median of done tickets' totals). #1126 r7 replaced it. ticketOver() now compares a ticket's calls with guard_cost_x (2×) the sum of the calls' kind norms. costNorm() takes each kind's measured median cost per done call once it has NORM_MIN samples, else the kind's own limit in TaskCall::KINDS as its seed. ticketNorm() is kept as a measure only and no trip uses it.
Check: FlowGuard::remeasureOne() lifts a "guard:t:<id>" pause whose why starts "its calls together cost" once ticketOver() is no longer over. sweep() runs it on every call's outcome, on a release's Live event and on the queue drain. pausedWhy() runs it before refusing a start. tools/guard-tests/test_kind_norms.php covers it. This is the same cause as #367 and #372.
Assumes: TaskCall::KINDS[$kind][2] is the kind's dollar limit (as costNorm reads it).
Assumes: #10's pause was recorded with why "its calls together cost …", so remeasureOne() applies. If it was tripped by the other cost rule ("a <kind> call cost … more than 2× its kind's norm"), remeasureOne() leaves it alone, and the pause lifts only when its cause ticket closes.
Apply session steps:
- Read #10's History for "Guard rail lifted on #10: re-measured under each call kind's norm" (also recorded on cause #1211 and on this ticket's id).
- If the pause is lifted, record "Escalation done: #10's $1.68 was measured against the flat $0.20 norm; #1126 r7 replaced it with per-kind norms (ticketOver, remeasureOne), tested by test_kind_norms.php" (0183 §7, §8) and close this ticket.
- If #10 is still over 2× the sum of its kinds' norms, name the kind whose norm is wrong, using FlowGuard::costNorm.
FILES:
CHANGES:
