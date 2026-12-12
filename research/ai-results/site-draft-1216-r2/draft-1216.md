PLAN:
- In Scheduler::run, after recording the start (so $id is known) and the sync/pace upkeep, but before ob_start and the shutdown handler, look for an earlier run of the same job with finished_at NULL, started within the last 30 minutes, and id lower than this one.
- If one exists, mark this run finished (finished_at NOW(), ok=1, note 'Paused: still running, the last run is still going') and exit(0). The 'Paused:' prefix is what HostUsage::tick already excludes from its overlap count (a.note NOT LIKE 'Paused:%'), so a skipped run does not inflate the alarm.
- The guard sits before the shutdown handler is registered, so the skipped run is finished directly and the handler does not run a second UPDATE.
- A run unfinished over 30 minutes is treated as dead and does not block, so a crashed run can't block the job forever. A crashed run's row stays finished_at NULL; once older than 30 min it stops blocking and ages out of the 14-day delete.
- The guard sits inside its own try/catch: if the check fails, the job still runs (same stance as the existing recording code).
- The 30 minutes is a limit, so it is carried as a Scheduler constant with the reason in a comment. It matches HostUsage's own 30-minute "never finished" mark ($late, started_at < NOW() - INTERVAL 30 MINUTE).
- Not changed: HostUsage thresholds; the 2 never-finished runs age out of the 1-day window by themselves.
- Assumes: Database::connection returns a PDO and Database::t quotes a table name, as shown in the references.
- Assumes: the dispatcher's own runs (dispatch_fast, scheduler_call) call Scheduler::run per job like the cron scripts; a still-open run of the same job within 30 min makes the next one skip, which is the intended no-overlap rule.
- Tests (tools/) are written by the applying session.

FILES:
app/lib/Scheduler.php @ d1fcd4ccefb6afae

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
    /** Tests only: fn(string $fn, array $args): array stands in for cPanel's Cron module (listcron, add_line, edit_line, remove_line). */
=======
    /** Minutes an unfinished run still counts as running: one job never starts on top of itself inside it; an older unfinished run is
     *  taken as dead and blocks nothing. Matches HostUsage's own 30-minute "never finished" mark (ticket #1216). */
    public const STILL_RUNNING_MIN = 30;

    /** Tests only: fn(string $fn, array $args): array stands in for cPanel's Cron module (listcron, add_line, edit_line, remove_line). */
>>>>>>> NEW
<<<<<<< OLD
        ob_start();
        register_shutdown_function(function () use ($pdo, $id) {
=======
        // no two runs of one job overlap (ticket #1216): an earlier run of this job still open (started within STILL_RUNNING_MIN) means
        // this one skips. 'Paused:' is the note HostUsage's overlap count leaves out, so a skipped run is never counted as an overlap.
        try {
            $busy = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ? AND id < ? AND finished_at IS NULL AND started_at > NOW() - INTERVAL ' . (int) self::STILL_RUNNING_MIN . ' MINUTE');
            $busy->execute([$job, $id]);
            if ((int) $busy->fetchColumn() > 0) {
                $pdo->prepare('UPDATE ' . Database::t('job_runs') . ' SET finished_at = NOW(), ok = 1, note = ? WHERE id = ?')->execute(['Paused: still running, the last run is still going', $id]);
                echo "Paused: still running, the last run is still going\n";
                exit(0);
            }
        } catch (Throwable $e) { error_log('scheduler overlap guard: ' . $e->getMessage()); }   // the guard failing never stops the job
        ob_start();
        register_shutdown_function(function () use ($pdo, $id) {
>>>>>>> NEW
