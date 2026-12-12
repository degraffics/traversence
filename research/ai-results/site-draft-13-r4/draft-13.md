PLAN:
- Move 13 of the 16 'hourly' (:17) jobs onto new presets hourly3..hourly7 so no preset holds over 3 jobs; sales_tick, work_orders_tick, got_it_tick stay on hourly; daily_report stays on hourly2.
  - hourly3 (:07): qb_orders_tick, services_tick, heritage_tick
  - hourly4 (:27): listing_messages_tick, journeys_tick, page_read_tick
  - hourly5 (:37): vectors_tick, landmark_photos_tick, like_watch_tick
  - hourly6 (:47): moments_tick, vault_digest_tick, audit_clock_tick
  - hourly7 (:52): frontier_tick
- PRESETS: add hourly3..hourly7 after hourly2.
- PACED: add the moved jobs that have cPanel lines, so keepPace() re-times existing :17 lines. page_read_tick and vectors_tick are left out (shipped off, no cPanel line by themselves). Added: qb_orders_tick, services_tick, heritage_tick, listing_messages_tick, journeys_tick, landmark_photos_tick, like_watch_tick, moments_tick, vault_digest_tick, audit_clock_tick, frontier_tick.
- keepPace(): a person's 'changed' or 'removed' mark still stands. sync() PACED loop and offsetStaging are unchanged. Staging copies follow live's new minute via offsetStaging.
- Assumes: Scheduler::keepPace works per job from PACED and JOBS[$job][2] and needs no other change. No other code reads the hourly preset's job list.
- The tools/ test (every job's preset exists, no preset over 3 jobs, PACED jobs are in JOBS, the three stayers are hourly, read as PHP 8.0-safe text) is written by the apply session, not here.

FILES:
app/lib/Scheduler.php @ 7cfaeaa14a05c080

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Writes nothing to QuickBooks.', 'hourly', 180],
=======
Writes nothing to QuickBooks.', 'hourly3', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
The 50/75/95% warnings are Pulse cases.', 'hourly', 180],
=======
The 50/75/95% warnings are Pulse cases.', 'hourly3', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
researches the most asked-for thin topics.', 'hourly', 180],
=======
researches the most asked-for thin topics.', 'hourly3', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
telling their senders (decisions/0172 §3.3).', 'hourly', 120],
=======
telling their senders (decisions/0172 §3.3).', 'hourly4', 120],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly', 180],
=======
asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly4', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Not set up in cPanel by itself.', 'hourly', 300],
        'vectors_tick'
=======
Not set up in cPanel by itself.', 'hourly4', 300],
        'vectors_tick'
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
"vector index" are on. Not set up in cPanel by itself.', 'hourly', 300],
=======
"vector index" are on. Not set up in cPanel by itself.', 'hourly5', 300],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
One with none found is looked at again after 30 days.', 'hourly', 180],
=======
One with none found is looked at again after 30 days.', 'hourly5', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
and deletes like records older than 30 days.', 'hourly', 180],
=======
and deletes like records older than 30 days.', 'hourly5', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly', 180],
=======
releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly6', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Alerts about devices, recovery words and locks always go at once.', 'hourly', 180],
=======
Alerts about devices, recovery words and locks always go at once.', 'hourly6', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Does nothing on staging.', 'hourly', 180],
=======
Does nothing on staging.', 'hourly6', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
so it runs whatever the switches say.', 'hourly', 180],
=======
so it runs whatever the switches say.', 'hourly7', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
    public const PACED = ['team_tick', 'queue_drain_tick'];
=======
    public const PACED = ['team_tick', 'queue_drain_tick', 'qb_orders_tick', 'services_tick', 'heritage_tick', 'listing_messages_tick', 'journeys_tick', 'landmark_photos_tick', 'like_watch_tick', 'moments_tick', 'vault_digest_tick', 'audit_clock_tick', 'frontier_tick'];
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        'hourly2' => ['Every hour (at :02)', '2', '*', '*', '*', '*'],
=======
        'hourly2' => ['Every hour (at :02)', '2', '*', '*', '*', '*'],
        'hourly3' => ['Every hour (at :07)', '7', '*', '*', '*', '*'],
        'hourly4' => ['Every hour (at :27)', '27', '*', '*', '*', '*'],
        'hourly5' => ['Every hour (at :37)', '37', '*', '*', '*', '*'],
        'hourly6' => ['Every hour (at :47)', '47', '*', '*', '*', '*'],
        'hourly7' => ['Every hour (at :52)', '52', '*', '*', '*', '*'],
>>>>>>> NEW
