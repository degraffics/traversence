PLAN:
- Move sales_tick off the :17 pile-up: in Scheduler::JOBS change its preset from 'hourly' to 'hourly2' (:02). PRESETS['hourly2'] already exists; the late limit (180) is unchanged.
- Add 'sales_tick' to Scheduler::PACED so keepPace() rewrites its live cron line to :02 once, on its own run and in the hourly sync(). A person's Change on Scheduled tasks still stands ('changed'), and a Remove stays removed.
- sales_tick.php: update the header comment's cron line from 17 to 2.
- No change to ControlAlarms (the 65-minute late rule is right) or Leads. The decisions/0113 table row (:17) is a follow-up for the release note, not in scope.
- Assumes: Scheduler::keepPace is the only thing that re-times an existing line, and sync() already runs it for every PACED job, so no other code change is needed.
- Assumes: nothing else reads JOBS['sales_tick'][2] expecting 'hourly'.
- The test tools/scheduler-tests/test_sales_tick_pace.py is written by the apply session, not here: JOBS preset is hourly2, sales_tick in PACED, presetOf matches PRESETS['hourly2'].

FILES:
app/lib/Scheduler.php @ 3178737525a4138c
app/scripts/sales_tick.php @ 87a54ea415dc2fa2

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        'sales_tick' => ['Lead scores', 'Scores the listings worth a call and gives new listings in a territory to its rep.', 'hourly', 180],
=======
        'sales_tick' => ['Lead scores', 'Scores the listings worth a call and gives new listings in a territory to its rep.', 'hourly2', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
'audit_clock_tick', 'frontier_tick'];

    /** Tests only:
=======
'audit_clock_tick', 'frontier_tick', 'sales_tick'];

    /** Tests only:
>>>>>>> NEW
=== app/scripts/sales_tick.php ===
<<<<<<< OLD
// cPanel → Cron Jobs, hourly:  17 * * * * php
=======
// cPanel → Cron Jobs, hourly:  2 * * * * php
>>>>>>> NEW
