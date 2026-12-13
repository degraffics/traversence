PLAN:
- Add 'got_it_tick' to Scheduler::PACED, beside qb_orders_tick, so run() and the hourly sync() call keepPace('got_it_tick') and put its cron line back to its JOBS preset ('hourly', at :17).
- Nothing else changes: no threshold change, and ControlAlarms::joblate stays as it is.
- Assumes: ControlAlarms::joblate is what raises "Did it arrive? is late" and reads the job's last-run time. It is not touched.
- Assumes: no other caller keys on the content of PACED beyond the `in_array` checks in run(), sync() and change().
- Test (written by the apply session under tools/): got_it_tick is in Scheduler::PACED, and keepPace('got_it_tick') edits a drifted line back to its preset.
- Follow-up, not this change: if it still flaps with the line correct, the cause is server cron or too many connections (Scheduler::missed), which is a separate ticket.

FILES:
app/lib/Scheduler.php @ 3178737525a4138c

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
'queue_drain_tick', 'qb_orders_tick', 'services_tick',
=======
'queue_drain_tick', 'qb_orders_tick', 'got_it_tick', 'services_tick',
>>>>>>> NEW
