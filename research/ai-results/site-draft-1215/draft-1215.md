PLAN:
- The brief says the cause is already fixed and recorded (#1126 r7, f65d91a32), the check test_kind_norms.php fails on the old code (0183 §8), and guard:t:367 is lifted (move 10574). This ticket asks only for a confirmation and no new code.
- I checked the live FlowGuard.php I was given. `ticketOver` is as the brief describes: it gathers the ticket's calls from `outcomes()`, takes each kind's norm from `costNorm()` (the measured median once there are NORM_MIN samples, else the kind's seed in `TaskCall::KINDS`), and compares the total with `guard_cost_x` (2×) the sum of those norms via `ticketCost()`. The flat done-ticket norm is not used by any trip: `ticketNorm` is kept as a measure only, and `onOutcome`, `remeasureOne` and `pausedWhy` all go through `ticketOver`.
- Assumes: the copy of FlowGuard::ticketOver in handoffs/1126-flow-r8 is the same text. I was not given that handoff, so the line-for-line match is the apply session's to confirm; nothing here contradicts it.
- Assumes: guard:t:367 is already lifted, as FlowGuard::sweep's move 10574 shows. This site cannot read the live key, so the ticket closes on that record.
- No change to FlowGuard.php. The apply session adds no test, and the PM closes on the existing evidence.

FILES:

CHANGES:
