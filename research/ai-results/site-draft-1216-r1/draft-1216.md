PLAN:
- Cause: nothing stops a job from starting on top of its own earlier run, so HostUsage::tick's overlap count (93) keeps limit:bluehost up.
- In Scheduler::run, right after the shutdown handler (which finishes this run's row) and before the Automation check, look for an earlier run of the same job with finished_at NULL, started within 30 minutes, and a lower id. If one exists, echo "Paused: still running" and exit(0).
- The shutdown handler then marks the run finished with ok=1 and that note, since the last output line becomes the note. This reuses the existing 'Paused:' pattern; HostUsage's overlap query excludes a.note 'Paused:%', so skipped runs are not counted.
- The 30-minute dead-run window is a fixed fact (not a tunable limit): it matches the "never finished" cut-off in HostUsage::tick ($late uses 30 MINUTE). Noted in a comment on its line.
- The guard sits inside try/catch: a failed lookup logs and lets the job run, as the other guards do.
- Assumes: Database::t(string) returns a quoted, possibly cross-database table name, and Database::connection() returns the PDO already used in run().
- Assumes: HostUsage::tick counts a row as overlapping only when a.note NOT LIKE 'Paused:%' (shown in the given reference), so the skipped run's 'Paused:' note keeps it out of the count.
- Tests under tools/ are written by the applying session.

FILES:
app/lib/Scheduler.php @ d1fcd4ccefb6afae

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        // a job that gathers or creates content skips while automation is paused, or all its workflows are (System
=======
        // no two runs of one job overlap: an earlier run of it still open (finished_at NULL, started in the last 30 min,
        // lower id) means this one stops at once, noted 'Paused:' so HostUsage's overlap count leaves it out. A run open
        // over 30 min is taken as dead and never blocks (30 min is HostUsage::tick's own "never finished" cut-off).
        try {
            $q = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ? AND id < ? AND finished_at IS NULL AND started_at > NOW() - INTERVAL 30 MINUTE');
            $q->execute([$job, $id]);
            if ((int) $q->fetchColumn() > 0) { echo "Paused: still running\n"; exit(0); }
        } catch (Throwable $e) { error_log('scheduler overlap guard: ' . $e->getMessage()); }
        // a job that gathers or creates content skips while automation is paused, or all its workflows are (System
>>>>>>> NEW
