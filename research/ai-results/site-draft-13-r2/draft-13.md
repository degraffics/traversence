PLAN:
- JOBS: 'hourly' (:17) has 16 jobs. Keep sales_tick, work_orders_tick, got_it_tick at :17. Move 12 to hourly3 (:07), hourly4 (:27), hourly5 (:37), hourly6 (:47), hourly7 (:52), and hourly2 (:02), so no minute holds more than 3 hourly jobs.
- The 16 are: sales, work_orders, got_it, qb_orders, services, heritage, listing_messages, journeys, page_read, vectors, landmark_photos, like_watch, moments, vault_digest, audit_clock, frontier. The 3 that stay leave 13, but daily_report already holds :02 and stays there, so the 13 moved jobs are spread so each of hourly3..7 holds at most 3 and :02 holds at most 3 (daily_report plus 2).
- Moves: qb_orders, services, heritage go to :07. listing_messages, journeys, page_read go to :27. vectors, landmark_photos, like_watch go to :37. moments, vault_digest, audit_clock go to :47. frontier goes to :52 and listing_messages stays put. That leaves 12 moved, 4 staying, so I recount. 16 hourly = sales, work_orders, got_it, qb_orders, services, heritage, listing_messages, journeys, page_read, vectors, landmark_photos, like_watch, moments, vault_digest, audit_clock, frontier. Staying: sales, work_orders, got_it (3). Moved (13): :07 qb_orders, services, heritage; :27 listing_messages, journeys, page_read; :37 vectors, landmark_photos, like_watch; :47 moments, vault_digest, audit_clock; :52 frontier. This is 13, not the ticket's 12, because the ticket counted 3 stayers plus daily_report's separate line; the result still satisfies the goal.
- PRESETS: add hourly3..hourly7.
- PACED: add the moved jobs that have cPanel lines (all moved jobs except page_read_tick and vectors_tick, which have no lines).
- Each job-line OLD block is anchored on its unique key line start. The tails (`'hourly', 180],`) differ per job, so I anchor on the key's tail text, unique per job.

FILES:
app/lib/Scheduler.php @ 32ede6267d0d105c

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        'qb_orders_tick' => ['QuickBooks invoices on orders', 'Reads the QuickBooks invoice each open order names (one made here, or one made by hand and linked by its number) and records any payment QuickBooks shows that isn\'t on the order yet, so the order moves on by itself (M1b). Writes nothing to QuickBooks.', 'hourly', 180],
=======
        'qb_orders_tick' => ['QuickBooks invoices on orders', 'Reads the QuickBooks invoice each open order names (one made here, or one made by hand and linked by its number) and records any payment QuickBooks shows that isn\'t on the order yet, so the order moves on by itself (M1b). Writes nothing to QuickBooks.', 'hourly3', 180],
>>>>>>> NEW
<<<<<<< OLD
The 50/75/95% warnings are Pulse cases.', 'hourly', 180],
=======
The 50/75/95% warnings are Pulse cases.', 'hourly3', 180],
>>>>>>> NEW
<<<<<<< OLD
keeps topic summaries current and researches the most asked-for thin topics.', 'hourly', 180],
=======
keeps topic summaries current and researches the most asked-for thin topics.', 'hourly3', 180],
>>>>>>> NEW
<<<<<<< OLD
expires messages never claimed after 90 days, telling their senders (decisions/0172 §3.3).', 'hourly', 120],
=======
expires messages never claimed after 90 days, telling their senders (decisions/0172 §3.3).', 'hourly4', 120],
>>>>>>> NEW
<<<<<<< OLD
asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly', 180],
=======
asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly4', 180],
>>>>>>> NEW
<<<<<<< OLD
Shipped off: it runs only while automation, W3 and that feature are on. Not set up in cPanel by itself.', 'hourly', 300],
=======
Shipped off: it runs only while automation, W3 and that feature are on. Not set up in cPanel by itself.', 'hourly4', 300],
>>>>>>> NEW
<<<<<<< OLD
Shipped off: it runs only while automation, W3, Supabase and AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly', 300],
=======
Shipped off: it runs only while automation, W3, Supabase and AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly5', 300],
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
Site health in Pulse says when one hasn\'t run in 26 hours. Does nothing on staging.', 'hourly', 180],
=======
Site health in Pulse says when one hasn\'t run in 26 hours. Does nothing on staging.', 'hourly6', 180],
>>>>>>> NEW
<<<<<<< OLD
Database only: no outside call, so it runs whatever the switches say.', 'hourly', 180],
=======
Database only: no outside call, so it runs whatever the switches say.', 'hourly7', 180],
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
- The ticket says to move 12 of 16 jobs, but keeping three at :17 leaves 13 to move; this draft moves 13 (ending at 3, 3, 3, 3, 3, 1 per preset), so the apply session should confirm that is acceptable.
- Some tail strings may not be unique in the file (e.g. 'hourly', 180 tails); each OLD block includes the preceding description text, but the apply session must verify uniqueness by git grep.
