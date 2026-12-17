# #2067 r6e: blueprint stages build in order (hand-off, 2026-12-17)

Tools-only, in main (no zip): `tools/page-audit/ticket.py` (`STAGE_OF`, `stage_blocker`), `queue.py` (take and record start refuse a later stage while an
earlier stage's ticket is open), `tools/pm-run/triage.py` (`do_groups` skips it as "stage order"; `until_hold`: an answer "hold until #N closes" is a
hold while #N is open). Test: `tools/pm-run/test_stage_order_2067.py` 5/5 on the build, 3 fail on main (#2126 delivered with #2125 open). The 4 other
failures in `tools/pm-run` fail on main too. Site-side (DecidingPm/TaskCall) not changed: pm-run's delivery is the PM's only delivery path to builders.

## What the system learned
- A stage order written in a decision note isn't a rule until one function reads it; both the PM's delivery and a builder's start now call `ticket.stage_blocker`.
- A "hold until X closes" said in an answer is a fact the queue must hold; `until_hold` lifts it itself when X leaves the open list.
