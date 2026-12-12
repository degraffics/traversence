PLAN:
The brief records the cause as already fixed and verified, with the PM closing on the existing evidence. The task is to confirm that FlowGuard::ticketOver is correct on the live mirror and change nothing.
- FlowGuard::ticketOver collects ticket $id's outcomes with usd > 0 into [kind, usd] pairs.
- For each distinct kind it takes the norm from FlowGuard::costNorm (measured median once NORM_MIN, else the TaskCall::KINDS seed).
- It then calls FlowGuard::ticketCost with the Thresholds setting guard_cost_x (default 2.0). That setting is a gated limit, not a hardcoded number, so it satisfies the limits rule.
- No change to ticketOver, or anywhere else in the file, is needed.
- Assumes: TaskCall::KINDS[$kind][2] is the kind's dollar limit, as FlowGuard::costNorm already relies on.
- Assumes: the 1126 r8 handoff matches the function as shown. I have no copy of handoffs/1126-flow-r8, so I cannot compare against it from here. Confirmation against the mirror is the apply session's check, not something I can verify.
- No test is added. tools/guard-tests/test_kind_norms.php is the existing check (it fails on the old flat-norm code, 0183 §8).
- guard:t:367 was lifted at move 10574 (FlowGuard::sweep and FlowGuard::remeasureOne).
FILES:
(none: no file is changed; the ticket closes on existing evidence)
CHANGES:
(none)
