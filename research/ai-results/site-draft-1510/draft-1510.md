PLAN:
- Add 'mail_sync' to Scheduler::PACED, after 'frontier_tick', so keepPace() sets its cron line to the '5min' preset in JOBS.
- Both existing paths then apply it: mail_sync's own run calls keepPace() via run(), and sync() calls it hourly. A line sitting at */18 is re-timed to */5 and marked 'paced'.
- JOBS, AUTO and PRESETS are untouched. A person's Change ('changed') or Remove ('removed') still stands, as keepPace() already leaves those alone.
- Assumes: Scheduler::PACED and Scheduler::keepPace exist on the live mirror as in the file given. That file already carries them, so the "predates PACED" worry in the brief does not apply to the copy I read.
- Assumes: the mail_sync script (app/scripts/mail_sync.php) calls Scheduler::run('mail_sync') at its top, like the other jobs, so its own run triggers keepPace(). If not, the hourly sync() pass still re-times the line.
- The apply session adds the schedpace_test.php case (PACED holds mail_sync, keepPace sets 5min, a person's Change stands) and the faq.md entry.

FILES:
app/lib/Scheduler.php @ 3178737525a4138c

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
'audit_clock_tick', 'frontier_tick'];

    /** Tests only:
=======
'audit_clock_tick', 'frontier_tick', 'mail_sync'];

    /** Tests only:
>>>>>>> NEW
