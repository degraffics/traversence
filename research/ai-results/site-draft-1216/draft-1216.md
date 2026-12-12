PLAN:
- In Scheduler::run, after the start row is recorded and before the work, look for an earlier run of the same job that is still open (finished_at NULL, id lower than this one, started within the last 30 minutes).
- If one exists, mark this run finished (ok=1, note 'Paused: still running; the last run is still going') and exit(0). The 'Paused:' prefix keeps HostUsage::tick's overlap count (a.note NOT LIKE 'Paused:%') from counting the skipped run as the earlier run `a`.
- The guard sits before the shutdown function is registered, so I finish the row directly instead of relying on the shutdown handler.
- A run unfinished for over 30 minutes is treated as dead and does not block, so a crashed run cannot block its job forever.
- The 30 minutes is a fixed bound; I put it in a class constant with a comment rather than inventing a new Thresholds key.
- If the guard query fails, I log it and let the job run (fail open).
- Assumes: Database::t returns the prefixed table name, as the existing code uses it.
- Assumes: Thresholds is not extended here, because adding a GATES key needs a file outside scope. The constant carries the reason, and the apply session can move it to Thresholds if Tier 4 rules so.
- Not changed: HostUsage thresholds and the 2 never-finished runs, which age out by themselves.
- Test (apply session): a tools/ test running Scheduler::run twice for one job; the second call skips while the first is open, runs after 30 minutes, and HostUsage's overlap query does not count the skipped run.

FILES:
app/lib/Scheduler.php @ d1fcd4ccefb6afae

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
    /** Called at the top of a scheduled script: records the run, and at the end whether it finished and what it said. */
=======
    /** A run unfinished this many minutes is treated as dead and no longer blocks its job from starting (a crashed run can't block it for ever). */
    public const OVERLAP_DEAD_MIN = 30;

    /** Called at the top of a scheduled script: records the run, and at the end whether it finished and what it said. */
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        ob_start();
        register_shutdown_function(function () use ($pdo, $id) {
=======
        // no job starts on top of itself: an earlier run of this job still open (started within OVERLAP_DEAD_MIN minutes) means
        // this one stops, recorded as finished with a 'Paused:' note so HostUsage's overlap count (which skips 'Paused:%') ignores it
        try {
            $jr = Database::t('job_runs');
            $ov = $pdo->prepare("SELECT COUNT(*) FROM $jr WHERE job = ? AND id < ? AND finished_at IS NULL AND started_at > NOW() - INTERVAL " . (int) self::OVERLAP_DEAD_MIN . ' MINUTE');
            $ov->execute([$job, $id]);
            if ((int) $ov->fetchColumn() > 0) {
                $pdo->prepare("UPDATE $jr SET finished_at = NOW(), ok = 1, note = ? WHERE id = ?")->execute(['Paused: still running; the last run is still going', $id]);
                echo "Paused: still running; the last run is still going\n";
                exit(0);
            }
        } catch (Throwable $e) { error_log('scheduler overlap guard: ' . $e->getMessage()); }   // the guard failing never stops the job
        ob_start();
        register_shutdown_function(function () use ($pdo, $id) {
>>>>>>> NEW
