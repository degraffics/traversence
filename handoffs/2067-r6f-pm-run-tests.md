# #2067 r6f: the 4 pm-run tests that failed on main (hand-off, 2026-12-17)

Tests only, in main; `tools/pm-run` 101/101. Causes: (1) r6b made `dw_check` read every clause with `donewhen.verifier_problem` before the staging gate,
live-only or not, so 3 tests in `test_audit_plan_2067.py` still expected the old order and old clause forms (code right, tests stale); (2)
`test_plan_slot_2067.py` ran `queue.py` with `local=True`, reading the repo's live ticket list, where #2067 sits at Confirmation: it reads its own list now.

## What the system learned
- A new gate in front of an old one changes what the old gate's tests can reach; r6b's release left its neighbours' tests red for hours because
  no check ran the whole `tools/pm-run` folder. A test that reads the repo's live ticket list is a test of the queue's state, not of the code.
