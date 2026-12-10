PLAN:
- JOBS: move 13 of the 16 'hourly' jobs onto new presets; sales_tick, work_orders_tick and got_it_tick stay at 'hourly' (:17); daily_report stays 'hourly2' (:02).
- PRESETS: add hourly3 (:07), hourly4 (:27), hourly5 (:37), hourly6 (:47), hourly7 (:52); keep hourly and hourly2.
- PACED: add the moved jobs that have cPanel lines, so keepPace() re-times their existing :17 lines (page_read_tick and vectors_tick have none and are left out). A person's changed/removed still stands. sync() and offsetStaging are unchanged.
- Each OLD block is one job's key plus its own description tail, so it occurs once. The new tail is the same job's text with only the preset changed.
- The test the brief names (tools/ test: every job's preset exists, no preset over 3 jobs, PACED jobs in JOBS, the three stayers hourly) goes in the apply session; its file is not among the ones given here, so no CHANGES for it.
- Note: moved jobs with a lateness of 180 or 300 minutes are well past their new cadence; unchanged.
- Note: vectors_tick joins hourly5 with landmark_photos and like_watch (3), so no preset holds more than 3. hourly6 holds moments, vault_digest, audit_clock (3). hourly4 holds listing_messages, journeys, page_read (3). hourly3 holds qb_orders, services, heritage (3). hourly7 holds frontier (1).

FILES:
app/lib/Scheduler.php @ 32ede6267d0d105c

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Writes nothing to QuickBooks.', 'hourly', 180],
=======
Writes nothing to QuickBooks.', 'hourly3', 180],
>>>>>>> NEW
<<<<<<< OLD
The 50/75/95% warnings are Pulse cases.', 'hourly', 180],
=======
The 50/75/95% warnings are Pulse cases.', 'hourly3', 180],
>>>>>>> NEW
<<<<<<< OLD
researches the most asked-for thin topics.', 'hourly', 180],
=======
researches the most asked-for thin topics.', 'hourly3', 180],
>>>>>>> NEW
<<<<<<< OLD
telling their senders (decisions/0172 §3.3).', 'hourly', 120],
=======
telling their senders (decisions/0172 §3.3).', 'hourly4', 120],
>>>>>>> NEW
<<<<<<< OLD
asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly', 180],
=======
asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly4', 180],
>>>>>>> NEW
<<<<<<< OLD
Not set up in cPanel by itself.', 'hourly', 300],
        'vectors_tick'
=======
Not set up in cPanel by itself.', 'hourly4', 300],
        'vectors_tick'
>>>>>>> NEW
<<<<<<< OLD
AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly', 300],
=======
AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly5', 300],
>>>>>>> NEW
<<<<<<< OLD
One with none found is looked at again after 30 days.', 'hourly', 180],
=======
One with none found is looked at again after 30 days.', 'hourly5', 180],
>>>>>>> NEW
<<<<<<< OLD
and deletes like records older than 30 days.', 'hourly', 180],
=======
and deletes like records older than 30 days.', 'hourly5', 180],
>>>>>>> NEW
<<<<<<< OLD
and releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly', 180],
=======
and releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly6', 180],
>>>>>>> NEW
<<<<<<< OLD
Alerts about devices, recovery words and locks always go at once.', 'hourly', 180],
=======
Alerts about devices, recovery words and locks always go at once.', 'hourly6', 180],
>>>>>>> NEW
<<<<<<< OLD
Does nothing on staging.', 'hourly', 180],
=======
Does nothing on staging.', 'hourly6', 180],
>>>>>>> NEW
<<<<<<< OLD
so it runs whatever the switches say.', 'hourly', 180],
=======
so it runs whatever the switches say.', 'hourly7', 180],
>>>>>>> NEW
<<<<<<< OLD
    public const PACED = ['team_tick', 'queue_drain_tick'];
=======
    public const PACED = ['team_tick', 'queue_drain_tick', 'qb_orders_tick', 'services_tick', 'heritage_tick', 'listing_messages_tick', 'journeys_tick', 'landmark_photos_tick', 'like_watch_tick', 'moments_tick', 'vault_digest_tick', 'audit_clock_tick', 'frontier_tick'];
>>>>>>> NEW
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

QUESTIONS:
- The tools/ test file and its path are not among the files given; the apply session must add it (it needs the PHP 8.0-safe reading of Scheduler::JOBS/PRESETS/PACED).
- page_read_tick sits at hourly4 with listing_messages and journeys; it is not in PACED because it has no cPanel line. If it is later added to cPanel it will be created at :27 by sync() directly.
