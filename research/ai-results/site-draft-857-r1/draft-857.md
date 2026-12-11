PLAN:
Cause: ControlAlarms::tick judges every job late at due+300s. A routine job like ses_setup_tick starts on a 15 min cron with a 720s budget, so it slips past due+5min, raises joblate, and clears at its next start.
1) Dispatcher.php: add `graceFor(string $job): ?int` (class cycle + budget; null for heavy or undispatched jobs) and `deferNote(PDO $pdo, string $job): string`, placed beside `now()`. `tick()` records a budget-deferred job (last_result 'deferred', last_note 'deferred by the routine budget') without touching strikes.
2) ControlAlarms.php::tick: both lateness checks (candidate pass and cron-line pass) use `Dispatcher::graceFor($job) ?? 300` instead of the fixed 300. The cron-line wording is unchanged and the raise 'means' line gets the deferred note appended.
Assumes: Dispatcher::CLASSES[cls][1] is the budget in seconds (fast 50, routine 720, heavy null) and [3] is the lock lifetime, so cycle = 60 for fast and 900 for routine. graceFor returns cycle+budget: routine 900+720, fast 60+50.
Assumes: Dispatcher::deferNote is safe to call from ControlAlarms (the file already requires Scheduler; Dispatcher loads Database, AdminTables and Scheduler, none of which require ControlAlarms at load).
Assumes: the dispatch_state table may not exist yet, so deferNote catches Throwable and returns ''.
Assumes: the ControlAlarms raise line contains the exact whole-line text quoted below; the OLD blocks are the two single lines containing `time() > $s0 + $mins * 60 + 300` and `time() <= $s0 + $every[$pk] * 60 + 300`, copied in full, plus the whole `self::raise($pdo, 'joblate:'` block lines.
Heavy and undispatched jobs keep 300. A job never starts earlier.

FILES:
app/lib/Dispatcher.php @ 57948cefb64802e4
app/lib/ControlAlarms.php @ c93c924816554fb1

CHANGES:
=== app/lib/Dispatcher.php ===
<<<<<<< OLD
    private static function now(): int { return self::$now ?? time(); }
=======
    private static function now(): int { return self::$now ?? time(); }

    /** How long past its due moment a job may start before it is truly late: its class's cycle plus its run budget
     *  (a routine job waits behind a 720 s budget on a 15 min cron; a fast one 60 + 50 s). Null for heavy or undispatched jobs. */
    public static function graceFor(string $job): ?int
    {
        $cls = self::CLASS_OF[$job] ?? '';
        if ($cls === '' || $cls === 'heavy' || !isset(self::CLASSES[$cls])) return null;
        return ($cls === 'fast' ? 60 : 900) + (int) self::CLASSES[$cls][1];
    }

    /** A job's last note when the dispatcher put it off for the budget, else ''. Never throws. */
    public static function deferNote(PDO $pdo, string $job): string
    {
        try {
            $st = $pdo->prepare('SELECT last_result, last_note FROM ' . Database::t('dispatch_state') . ' WHERE job = ?'); $st->execute([$job]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            return $r && (string) $r['last_result'] === 'deferred' ? (string) $r['last_note'] : '';
        } catch (Throwable $x) { return ''; }
    }
>>>>>>> NEW
<<<<<<< OLD
            if ($deferred) $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . ' SET deferred = deferred + 1 WHERE job IN (' . implode(',', array_fill(0, count($deferred), '?')) . ')')->execute($deferred);
=======
            if ($deferred) $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . " SET deferred = deferred + 1, last_result = 'deferred', last_note = 'deferred by the routine budget' WHERE job IN (" . implode(',', array_fill(0, count($deferred), '?')) . ')')->execute($deferred);
>>>>>>> NEW

=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
=======
                    require_once __DIR__ . '/Dispatcher.php'; $gr = Dispatcher::graceFor((string) $job) ?? 300;
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + $gr) $cand[$job] = $s0;
>>>>>>> NEW
<<<<<<< OLD
                        if (time() <= $s0 + $every[$pk] * 60 + 300) continue; $mins = $every[$pk]; }
=======
                        if (time() <= $s0 + $every[$pk] * 60 + (Dispatcher::graceFor((string) $job) ?? 300)) continue; $mins = $every[$pk]; }
>>>>>>> NEW

QUESTIONS:
