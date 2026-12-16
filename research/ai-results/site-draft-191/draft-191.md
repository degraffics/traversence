PLAN:
I can't give a correct change yet. Three things block it, and each needs a fact from a person or from running the code.

1. Seeding of items: the brief says seeding is out of scope, yet "every executive's items" must show on the board, and tick() runs a named live check (check_key). The set of live checks that can be called, and their return shape, are not in the files given.
2. A new table (launch_items) must be classed in app/lib/staging-tables.php in the same release (R14), but that file is not among the files I may change.
3. The Launch Checklist needs a role list (which V12 executives own items). Only TV_WQ_V12 in control-console.php names them, but the brief says tv_cb_wq_checklist reads items by role from LaunchChecklist.

Assumes: Thresholds::get / GATES exist for any limits; ControlAlarms or Preflight::results supply the live check results (not given).

QUESTIONS:
- What does check_key refer to, and how does tick() run it on live (which class and method, and what does it return for "pass")? Preflight::results() lines, a TaskCall verify, or something else?
- app/lib/staging-tables.php must be edited in this same release for launch_items (R14), but it is outside the files I may change. May it be added to the scope, and which class (records, own, follows) does Jason want for it?
- What does ticking record when its check passes: the Preflight line's result at the moment of ticking (a snapshot kept in ticked_by_check), or only the check key?
