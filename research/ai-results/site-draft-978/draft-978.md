PLAN:
I cannot give a correct change from the files provided. The ticket needs a new GoalCheck.php, edits to GaugeTasks::ensure/edit, Scheduler.php and control-console.php. Several facts are missing:

- tools/team-tests/goal-check.php, the existing test, "already expects" GoalCheck's API (method names, signatures, return shapes, stall and at-risk rules). I was not given it and must not guess it.
- Assumes: Thresholds::get / Thresholds::GATES (the 3-day stall and the at-risk window are limits, so they must be Thresholds settings under the Limits rule).
- Assumes: QueueDispatch::pm and the lane managers' identity (tick() opens one ticket per gap kind "for the lane manager").
- Assumes: how the Scheduler's JOBS/AUTO jobs are run, i.e. a script app/scripts/goal_check_tick.php that calls GoalCheck::tick(). That script is not in the allowed files and is not in the ticket's Scope.
- Assumes: what area:goals parents look like, i.e. whether their owner and due_on use the existing `owner` and `due_on` columns, and where `lane` is stored. `lane` already exists, and ensure() must not add it twice.
- The ticket says "Scope: app/lib/GoalCheck.php, Scheduler.php", but a daily job needs its own script, which is not in scope.

QUESTIONS:
- Please supply tools/team-tests/goal-check.php (the expected GoalCheck API and its stall and at-risk rules) and the Thresholds file (app/lib/Thresholds.php GATES), so the 3-day stall can be a setting.
- Is app/scripts/goal_check_tick.php to be added, and is it in scope? The scheduler job cannot run without it.
