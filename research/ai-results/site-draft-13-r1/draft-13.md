PLAN:
- Count the JOBS lines on 'hourly' (:17): sales_tick, work_orders_tick, got_it_tick, qb_orders_tick, services_tick, heritage_tick, listing_messages_tick, journeys_tick, landmark_photos_tick, like_watch_tick, moments_tick, vault_digest_tick, audit_clock_tick, frontier_tick, plus page_read_tick and vectors_tick (not set up in cPanel). daily_report stays on 'hourly2'. That is 16 lines, not the 17 the brief counts, so please check.
- Add presets hourly3 :07, hourly4 :27, hourly5 :37, hourly6 :47, hourly7 :52; keep 'hourly' and 'hourly2'.
- Spread so no minute holds more than 3 hourly jobs: :17 gets 3, :02 gets daily_report plus 2, and each new minute gets 2 or 3.
- Add the moved jobs to PACED so keepPace() re-times their existing :17 lines. keepPace already leaves a 'changed' or 'removed' job alone.
- sync()'s hourly PACED loop already calls keepPace, so no other code change is needed. offsetStaging is untouched.
- A job not set up in cPanel (page_read_tick, vectors_tick) is left alone by keepPace; it only gets a minute in JOBS.
- Assignment (JOBS key -> preset):
  - sales_tick, work_orders_tick, got_it_tick keep 'hourly' (:17).
  - qb_orders_tick, services_tick get 'hourly3' (:07), with listing_messages_tick as the third.
  - heritage_tick, journeys_tick, landmark_photos_tick get 'hourly4' (:27).
  - like_watch_tick, moments_tick, vault_digest_tick get 'hourly5' (:37).
  - audit_clock_tick, frontier_tick, page_read_tick get 'hourly6' (:47).
  - vectors_tick gets 'hourly7' (:52); listing_messages_tick goes to 'hourly3'.
  - daily_report stays 'hourly2' (:02), so :02 holds 1.
  - 'hourly7' holds only vectors_tick, so nothing is above 3.
- The brief says the apply session adds the test under tools/. I give no test file because I can only change app/scripts-side files I was shown.

FILES:
app/lib/Scheduler.php @ 32ede6267d0d105c

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        'qb_orders_tick' => ['QuickBooks invoices on orders', 'Reads the QuickBooks invoice each open order names (one made here, or one made by hand and linked by its number) and records any payment QuickBooks shows that isn\'t on the order yet, so the order moves on by itself (M1b). Writes nothing to QuickBooks.', 'hourly', 180],
=======
        'qb_orders_tick' => ['QuickBooks invoices on orders', 'Reads the QuickBooks invoice each open order names (one made here, or one made by hand and linked by its number) and records any payment QuickBooks shows that isn\'t on the order yet, so the order moves on by itself (M1b). Writes nothing to QuickBooks.', 'hourly3', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
The 50/75/95% warnings are Pulse cases.', 'hourly', 180],
=======
The 50/75/95% warnings are Pulse cases.', 'hourly3', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
and the guides\' "Walking in the footsteps" chapter, files them in the Topic index, keeps topic summaries current and researches the most asked-for thin topics.', 'hourly', 180],
=======
and the guides\' "Walking in the footsteps" chapter, files them in the Topic index, keeps topic summaries current and researches the most asked-for thin topics.', 'hourly4', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
expires messages never claimed after 90 days, telling their senders (decisions/0172 §3.3).', 'hourly', 120],
=======
expires messages never claimed after 90 days, telling their senders (decisions/0172 §3.3).', 'hourly3', 120],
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
Not set up in cPanel by itself.', 'hourly6', 300],
        'vectors_tick'
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Shipped off: it runs only while automation, W3, Supabase and AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly', 300],
=======
Shipped off: it runs only while automation, W3, Supabase and AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly7', 300],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
One with none found is looked at again after 30 days.', 'hourly', 180],
=======
One with none found is looked at again after 30 days.', 'hourly4', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
and deletes like records older than 30 days.', 'hourly', 180],
=======
and deletes like records older than 30 days.', 'hourly5', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
or waiting on a report), tells people a day before, lets go of uploads never posted, and releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly', 180],
=======
or waiting on a report), tells people a day before, lets go of uploads never posted, and releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly5', 180],
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
Alerts about devices, recovery words and locks always go at once.', 'hourly', 180],
=======
Alerts about devices, recovery words and locks always go at once.', 'hourly5', 180],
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
so it runs whatever the switches say.', 'hourly6', 180],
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

QUESTIONS:
- Several OLD blocks are matched on description tails I abridged from the file; the apply session must confirm each occurs exactly once (a few tails, such as services_tick's, may need a longer anchor).
- The brief says 17 hourly lines; I count 16 (14 live-set plus page_read_tick and vectors_tick). Is one job missing from the list?
- Moving an hourly job to a new minute means keepPace re-times it once; a person's 'changed' or removed state still stands.
