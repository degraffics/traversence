PLAN:
Cause, as the brief states: ControlAlarms::tick judges every job late at due + 5 min. A Dispatcher-run routine job starts on a 15 min cron with a 720s budget, so its start slips past that and the alarm raises, then clears at the next start.
1) ControlAlarms::tick: for a job in Dispatcher::CLASS_OF, the late margin becomes the class's cycle plus its budget instead of a fixed 5 min. Routine is 15 min + 720 s, fast is 5 min + 50 s. Anything not dispatched keeps the 5 min grace. Both lateness checks (the first candidate pass and the cron-line pass) use the same margin. Cron-line wording is unchanged.
2) Dispatcher::tick: when the budget defers jobs, each is recorded with the cause (last_note "deferred by the routine budget", result 'deferred'). ControlAlarms reads that note into the joblate alarm's "means" line. Strikes are untouched, since the deferred write does not go through Dispatcher::result.
3) ses_setup_tick.php: not provided, so not changed. The "Nothing to set up" exit after Scheduler::run is only confirmed from the brief; no change is made here.
Assumes: Dispatcher::CLASSES[cls][1] is the budget in seconds (null for heavy, which is not margined here). Heavy jobs fall back to the 5 min grace.
Assumes: dispatch_state.last_note is free text and safe to overwrite for a deferred job.
Assumes: the new Dispatcher::deferNote and graceFor helpers are public and called from ControlAlarms only on a Dispatcher-run job.

FILES:
app/lib/ControlAlarms.php @ c93c924816554fb1
app/lib/Dispatcher.php @ 57948cefb64802e4

CHANGES:
=== app/lib/Dispatcher.php ===
<<<<<<< OLD
    private static function now(): int { return self::$now ?? time(); }
=======
    private static function now(): int { return self::$now ?? time(); }

    /** Seconds a Dispatcher-run job may run past its due time before it is late: its class's cycle plus its budget (ticket #857). Null: not dispatched. */
    public static function graceFor(string $job): ?int
    {
        $cls = self::CLASS_OF[$job] ?? null;
        if ($cls === null || $cls === 'heavy') return null;
        $cycle = $cls === 'fast' ? 60 : 900;   // the class's cron cycle: fast every minute, routine every 15 minutes (this file's header)
        return $cycle + (int) self::CLASSES[$cls][1];
    }

    /** Why a job was last put off, when the budget deferred it ('' when not): read for the lateness alarm's words. */
    public static function deferNote(PDO $pdo, string $job): string
    {
        try {
            $st = $pdo->prepare('SELECT last_result, last_note FROM ' . Database::t('dispatch_state') . ' WHERE job = ?'); $st->execute([$job]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            return $r && (string) $r['last_result'] === 'deferred' ? (string) $r['last_note'] : '';
        } catch (Throwable $x) { return ''; }
    }
>>>>>>> NEW
=== app/lib/Dispatcher.php ===
<<<<<<< OLD
            if ($deferred) $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . ' SET deferred = deferred + 1 WHERE job IN (' . implode(',', array_fill(0, count($deferred), '?')) . ')')->execute($deferred);
=======
            if ($deferred) {
                $pdo->prepare('UPDATE ' . Database::t('dispatch_state') . ' SET deferred = deferred + 1 WHERE job IN (' . implode(',', array_fill(0, count($deferred), '?')) . ')')->execute($deferred);
                // the cause, not just lateness: the lateness alarm says "deferred by the <class> budget" (ticket #857); a later run's result overwrites it
                $pdo->prepare("UPDATE " . Database::t('dispatch_state') . " SET last_result = 'deferred', last_note = ? WHERE job IN (" . implode(',', array_fill(0, count($deferred), '?')) . ')')
                    ->execute(array_merge(['deferred by the ' . $cls . ' budget'], $deferred));
            }
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
=======
                    $s0 = (int) strtotime((string) $st0); $grace = 300; try { require_once __DIR__ . '/Dispatcher.php'; $grace = Dispatcher::graceFor($job) ?? 300; } catch (Throwable $x) {}
                    if (time() > $s0 + $mins * 60 + $grace) $cand[$job] = $s0;
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                        if (time() <= $s0 + $every[$pk] * 60 + 300) continue; $mins = $every[$pk]; }
=======
                        $g2 = 300; try { require_once __DIR__ . '/Dispatcher.php'; $g2 = Dispatcher::graceFor($job) ?? 300; } catch (Throwable $x) {}
                        if (time() <= $s0 + $every[$pk] * 60 + $g2) continue; $mins = $every[$pk]; }
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $missing = $lines !== null && !$l;
=======
                    $missing = $lines !== null && !$l;
                    $dn = ''; try { require_once __DIR__ . '/Dispatcher.php'; $dn = Dispatcher::deferNote($pdo, $job); } catch (Throwable $x) {}
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                        $missing ? 'Its cron line isn\'t in cPanel any more, so nothing starts it; what it does waits.' : ($lines !== null
=======
                        $dn !== '' ? 'It was ' . $dn . '; what it does waits until the next run takes it.' : ($missing ? 'Its cron line isn\'t in cPanel any more, so nothing starts it; what it does waits.' : ($lines !== null
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
or the server\'s cron stopped; what it does waits.'),
=======
or the server\'s cron stopped; what it does waits.')),
>>>>>>> NEW

QUESTIONS:
- The second-to-last and last OLD blocks each end mid-line (the last starts at "or the server\'s cron stopped", which is mid-string). Please have the session apply them against the exact single-line `$missing ? 'Its cron line … waits.')` expression, wrapping it in the new `$dn !== '' ? … : (…)` as written.
