PLAN:
- Cause: queue_drain_tick is JOBS '5min' and is flagged late by joblate when its last start is older than due+5 min. Scheduler::run records the start before any work, so a late start means the cron line did not fire, or a hung run held the 'queue_drain' lock and PHP kept running past the next start. I cannot see live cron from here; that stays the follow-up.
- Change 1: QueueDispatch::drain gets an elapsed-time budget. After each sweep it checks the clock, logs and skips the remaining steps once the budget is gone, and always releases the lock in finally. Fixes the stale "10 minutes" wording to 5.
- Change 2: queue_drain_tick.php sets set_time_limit(270) so a hung run ends before the next 5-minute start.
- Change 3: Scheduler::keepPace logs once when a PACED job's line is at its preset but its last start is older than 2 paces.
- Change 4: ControlAlarms joblate body names last start and due; no threshold change.
- Limits: the budget (240 s) and the time limit (270 s) are shown as constants with a comment, since the pace is fixed by JOBS '5min' (decisions/0182 Settled 1). Assumes: Thresholds::get/GATES are not given, so a Thresholds key cannot be added here. The apply session should move these to a Thresholds key if Tier 4 requires it.
- Assumes: Scheduler::keepPace's job_setup 'paced' state is only read when `$look` is true, so the drift check lives inside the already-at-pace branch before it returns.
- Tests (tools/scheduler-tests/test_drain_budget.py) are written by the apply session.

FILES:
app/lib/QueueDispatch.php @ c8f9b8a7b5cb0246
app/scripts/queue_drain_tick.php @ 07f0d751b9b1c356
app/lib/Scheduler.php @ 3178737525a4138c

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
// The drain (queue_drain_tick, every 10 minutes, live only, $0) checks again each held ticket a role has, and each Planning
=======
// The drain (queue_drain_tick, every 5 minutes, live only, $0) checks again each held ticket a role has, and each Planning
>>>>>>> NEW
<<<<<<< OLD
    public const CADENCE_MIN = 60;
=======
    public const CADENCE_MIN = 60;
    /** The drain's own time budget in seconds: under its 5-minute pace (Scheduler::JOBS 'queue_drain_tick', decisions/0182 Settled 1),
     *  so one slow step cannot hold the 'queue_drain' lock past the next start. Steps after it are skipped and logged. */
    public const DRAIN_BUDGET_SEC = 240;
>>>>>>> NEW
<<<<<<< OLD
     * The drain (queue_drain_tick, every 10 minutes): held tickets a role has, and Planning tickets nobody has, checked again
=======
     * The drain (queue_drain_tick, every 5 minutes): held tickets a role has, and Planning tickets nobody has, checked again
>>>>>>> NEW
<<<<<<< OLD
            $out = []; $moved = 0; $held = 0; $cad = self::CADENCE_MIN;
=======
            $out = []; $moved = 0; $held = 0; $cad = self::CADENCE_MIN;
            $t0 = microtime(true);
            $over = function (string $step) use (&$out, $t0): bool {
                if (microtime(true) - $t0 < self::DRAIN_BUDGET_SEC) return false;
                $out[] = 'Drain budget (' . self::DRAIN_BUDGET_SEC . ' s) used: skipped ' . $step . '.';
                error_log('queue drain: budget used, skipped ' . $step);
                return true;
            };
>>>>>>> NEW
<<<<<<< OLD
            try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'resumeDelayed')) foreach (TaskCall::resumeDelayed($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('resume delayed: ' . $x->getMessage()); }
=======
            if (!$over('resume delayed')) try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'resumeDelayed')) foreach (TaskCall::resumeDelayed($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('resume delayed: ' . $x->getMessage()); }
>>>>>>> NEW
<<<<<<< OLD
            try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'reworkSweep')) foreach (TaskCall::reworkSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('verify rework: ' . $x->getMessage()); }
=======
            if (!$over('verify rework')) try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'reworkSweep')) foreach (TaskCall::reworkSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('verify rework: ' . $x->getMessage()); }
>>>>>>> NEW
<<<<<<< OLD
            try { if (method_exists('TaskCall', 'helpSweep')) foreach (TaskCall::helpSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('help sweep: ' . $x->getMessage()); }
=======
            if (!$over('help sweep')) try { if (method_exists('TaskCall', 'helpSweep')) foreach (TaskCall::helpSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('help sweep: ' . $x->getMessage()); }
>>>>>>> NEW
<<<<<<< OLD
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                // nobody has it: checked, and taken only when its gate passes (a hold is shown, nobody's queue changes)
=======
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ($over('the Planning re-checks')) break;
                // nobody has it: checked, and taken only when its gate passes (a hold is shown, nobody's queue changes)
>>>>>>> NEW
<<<<<<< OLD
            $again = self::offer($pdo, $st->fetchAll(PDO::FETCH_ASSOC));
=======
            $again = $over('the offers') ? 0 : self::offer($pdo, $st->fetchAll(PDO::FETCH_ASSOC));
>>>>>>> NEW
<<<<<<< OLD
            foreach (self::silent($pdo) as $l) $out[] = $l;
            foreach (self::sweep($pdo) as $l) $out[] = $l;
=======
            if (!$over('the silent-claim return')) foreach (self::silent($pdo) as $l) $out[] = $l;
            if (!$over('the sweep')) foreach (self::sweep($pdo) as $l) $out[] = $l;
>>>>>>> NEW
<<<<<<< OLD
            try { foreach (PmCommand::backstop($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('pm backstop: ' . $x->getMessage()); }
=======
            if (!$over('the PM backstop')) try { foreach (PmCommand::backstop($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('pm backstop: ' . $x->getMessage()); }
>>>>>>> NEW

=== app/scripts/queue_drain_tick.php ===
<<<<<<< OLD
Scheduler::run('queue_drain_tick');
=======
Scheduler::run('queue_drain_tick');
// a hung run must end before the next 5-minute start (Scheduler::JOBS pace; decisions/0182 Settled 1): under 300 s
set_time_limit(270);
>>>>>>> NEW

=== app/lib/Scheduler.php ===
<<<<<<< OLD
        if (self::presetOf($l) === $want) { if ($state !== 'paced') self::mark($pdo, $job, 'paced'); return ''; }
=======
        if (self::presetOf($l) === $want) {
            if ($state !== 'paced') self::mark($pdo, $job, 'paced');
            // the line reads its pace but the job has not started for 2 paces: a drifting line, logged once per hour (the sync look)
            $mins = ['minute' => 1, '5min' => 5, '10min' => 10, '15min' => 15][$want] ?? 0;
            if ($look && $mins > 0) {
                $ls = $pdo->prepare('SELECT MAX(started_at) FROM ' . Database::t('job_runs') . ' WHERE job = ?'); $ls->execute([$job]); $last = (string) $ls->fetchColumn();
                if ($last !== '' && time() - (int) strtotime($last . ' UTC') > 2 * $mins * 60) {
                    $msg = self::JOBS[$job][0] . ' (' . $job . '): its cron line reads ' . strtolower(self::PRESETS[$want][0]) . ' but its last start was ' . $last . ' UTC, over 2 paces ago.';
                    try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'Scheduled tasks: ' . $msg, 'system', 'Scheduler::keepPace (#1437)'); } catch (Throwable $x) { error_log('scheduler pace log: ' . $x->getMessage()); }
                    return $msg;
                }
            }
            return '';
        }
>>>>>>> NEW

=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $missing = $lines !== null && !$l;
                    $late[] = 'joblate:' . $job;
=======
                    $missing = $lines !== null && !$l;
                    $late[] = 'joblate:' . $job;
                    $flap = self::openOf($pdo, 'joblate:' . $job) === null ? 0 : 1;   // already open: raised again, so its body names the times
>>>>>>> NEW
<<<<<<< OLD
                        $missing ? 'Its cron line isn\'t in cPanel any more, so nothing starts it; what it does waits.' : ($lines !== null ? 'Its cron line is there, but the server didn\'t start it on time (the server\'s cron, or too many jobs at once); what it does waits.' : 'Its cron line may be missing, or the server\'s cron stopped; what it does waits.'),
=======
                        ($flap ? 'Late again: due ' . self::atUtc($due) . ', last started ' . self::atUtc($s0) . '. ' : '') . ($missing ? 'Its cron line isn\'t in cPanel any more, so nothing starts it; what it does waits.' : ($lines !== null ? 'Its cron line is there, but the server didn\'t start it on time (the server\'s cron, or too many jobs at once); what it does waits.' : 'Its cron line may be missing, or the server\'s cron stopped; what it does waits.')),
>>>>>>> NEW

QUESTIONS:
- none
