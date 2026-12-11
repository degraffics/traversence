PLAN:
- Cause 1 (Scheduler::sync): a job in `job_setup` as 'removed' is never re-added. team_audit_tick may have been marked 'removed' by health without ever running. New rule in sync(): an AUTO job with state 'removed', no `job_runs` row ever and no `dispatch_state.last_start` is re-added with its preset and marked 'added'. A removed job that has runs is left removed. The check goes in a new `Scheduler::neverRan()`.
- Cause 2 (Dispatcher::dueAt): for a Heavy job outside the 1–5 am window dueAt returns null. In measure mode the job's own cron line is the only thing that runs it. Its JOBS preset is 'daily' (6:13 am), so that line is fine. dispatch_heavy runs only in the window, so team_audit_tick is a job that never runs on the dispatcher in measure mode. This is covered by re-adding the cron line. I add `Dispatcher::heavyStale()`: it returns Heavy jobs with no run in 26h, so a heavy job that does not run is flagged. check() adds these to the 'not ready' list and the note.
- team_audit_tick.php: Corrections::audit already catches errors and returns an error line, but a failed run still looks ok. I make the failure raise an exception in the run so the script exits non-zero. Instead I echo the message first, so the last output line becomes the run note, then exit(1) when the line starts with "Corrections: the tally couldn't". The script exits with code 1 and the shutdown handler writes the note.
- Assumes: Corrections::audit returns a string starting with "Corrections: the tally couldn't be made" on failure (shown in the reference).
- Assumes: Scheduler::run() writes `job_runs` before any early exit (shown in the file).

FILES:
app/lib/Scheduler.php @ c418593d09844cec
app/lib/Dispatcher.php @ 57948cefb64802e4
app/scripts/team_audit_tick.php @ 1518303ef53f2f9a

CHANGES:
=== app/lib/Scheduler.php ===
<<<<<<< OLD
            if (isset($known[$job])) continue;   // removed, or set up before and taken out by hand: left that way
=======
            if (isset($known[$job])) {
                // removed (or set up and taken out) by a mark alone, for a job that never ran once: put back (#829)
                if (!($known[$job] === 'removed' && self::neverRan($pdo, $job))) continue;   // otherwise left that way
            }
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
    private static function mark(PDO $pdo, string $job, string $state): void
=======
    /** True when a job has no job_runs row ever and the dispatcher never started it (#829). */
    public static function neverRan(PDO $pdo, string $job): bool
    {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ?'); $st->execute([$job]);
            if ((int) $st->fetchColumn() > 0) return false;
            try {
                $st = $pdo->prepare('SELECT COALESCE(MAX(last_start), 0) FROM ' . Database::t('dispatch_state') . ' WHERE job = ?'); $st->execute([$job]);
                if ((int) $st->fetchColumn() > 0) return false;
            } catch (Throwable $e) {}   // no dispatch_state table yet: the dispatcher never ran it
            return true;
        } catch (Throwable $e) { return false; }
    }

    private static function mark(PDO $pdo, string $job, string $state): void
>>>>>>> NEW
=== app/lib/Dispatcher.php ===
<<<<<<< OLD
    /** Tonight's window opening (unix), when $now is inside it; else null. */
=======
    /** Heavy jobs with no job_runs start in the last 26 hours (#829): in measure mode only their own cron line runs them. */
    public static function heavyStale(PDO $pdo): array
    {
        $out = []; $jr = Database::t('job_runs');
        $st = $pdo->prepare("SELECT COUNT(*) FROM $jr WHERE job = ? AND started_at > NOW() - INTERVAL 26 HOUR");
        foreach (self::CLASS_OF as $job => $c) {
            if ($c !== 'heavy' || !isset(Scheduler::JOBS[$job])) continue;
            $st->execute([$job]);
            if ((int) $st->fetchColumn() === 0) $out[] = $job;
        }
        return $out;
    }

    /** Tonight's window opening (unix), when $now is inside it; else null. */
>>>>>>> NEW
=== app/lib/Dispatcher.php ===
<<<<<<< OLD
        $note = 'Ready ' . (count($jobs) - count($notReady)) . ' of ' . count($jobs) . ($long ? '; longer than the kill timer: ' . implode(', ', $long) : '')
=======
        $stale = self::heavyStale($pdo);
        $note = 'Ready ' . (count($jobs) - count($notReady)) . ' of ' . count($jobs) . ($stale ? '; heavy job with no run in 26 h: ' . implode(', ', $stale) : '') . ($long ? '; longer than the kill timer: ' . implode(', ', $long) : '')
>>>>>>> NEW
=== app/scripts/team_audit_tick.php ===
<<<<<<< OLD
    echo Corrections::audit($pdo) . "\n";
=======
    $line = Corrections::audit($pdo);
    echo $line . "\n";
    if (str_contains($line, 'the tally couldn\'t be made')) exit(1);   // a failed audit is a failed run, its error in the run note (#829)
>>>>>>> NEW
