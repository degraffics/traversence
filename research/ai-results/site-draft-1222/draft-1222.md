PLAN:
I cannot write a correct change without knowing how a ticket's scope-file count is read, and guessing would break the trip.
Assumes: a ticket's scope is held on its GaugeTasks::task() row, but I was not given the column name or its format, and "scope" does not appear anywhere in the carried FlowGuard.php. (Assumes: GaugeTasks::task)
Intended change once that is known, all in FlowGuard.php:
- Add a scopeFiles(PDO, int $id): int helper, minimum 1 (0 when the scope is empty), counting the files the ticket's scope names.
- Add a per-file norm: for done calls of a kind, the median of cost divided by that call's ticket's scope-file count, which needs NORM_MIN calls with a file count. Otherwise fall back to the flat median.
- onOutcome: norm = per-file norm × this ticket's scope-file count, and the trip text names the files and per-file norm.
- costNorm and ticketOver: the same scaling, so ticketOver agrees.
- A lift in remeasure/remeasureOne for guard:t:* call-cost pauses ("a X call cost ..."), lifting when the call is within 2× the scaled norm and recording 'Guard rail lifted on #N: ...' on the ticket. This lifts #237 and records 'Escalation done: ...' on #1222.
- guard_cost_x stays 2.0.
Tests in tools/guard-tests/test_kind_norms.php are written by the applying session, as is faq.md.

QUESTIONS:
- What does the ticket row from GaugeTasks::task() hold for scope (the column name, and its format: a newline- or comma-separated list of paths, or free text)? The count of files must come from it, and FlowGuard.php never reads it.
