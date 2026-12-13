PLAN:
- Thresholds.php: add the `control_late_grace_pct` GATES key right after `control_fix_tries`, same row shape (label, 'number', 25, 0, 100, 1, '%', reason: the grace for a late job scales with its period). The previous question is answered: the key is added in this same release.
- ControlAlarms.php: add a private `lateGrace(PDO $pdo, int $mins): int` beside `tick`, returning max(300, period × pct / 100) seconds. The default of 25 applies if the key is unset or null.
- tick, job-lateness block: both `+ 300` places (the candidate pass and the cron-line pass) use `lateGrace`.
- Debounce: `joblate` is raised only when the same last start is already late on the previous tick, remembered in SearchIndex state `control:late1:<job>` (value = the last-start timestamp). The first late tick records it and does not raise. Every late job still goes in `$late`, so `clearOthers` leaves an already-open alarm alone.
- Recovery: after `clearOthers`, state for jobs that are no longer late is reset to '' so a later lateness starts again at the first tick. A late job that already has an open alarm raises directly (it is updating, not newly raising).
- Assumes: `SearchIndex::state($pdo, $key)` returns a string ('' if unset) and `SearchIndex::setState($pdo, $key, $value)` stores it. Both are used in this file already.
- Assumes: `Thresholds::get` returns null for a numeric key with no stored value only if no default exists; here the default is 25, so the fallback of 25 in code is a safety net only.
- Tests (tools/control-board-tests/joblate_grace_test.php) and faq.md are written by the applying session.

FILES:
app/lib/Thresholds.php @ 6e447ec6e3a6e52f
app/lib/ControlAlarms.php @ c01333069a5f61ba

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'w0_block_share' => ['W0: sites blocking us become a warning past this share of the day\'s reads',
=======
        'control_late_grace_pct' => ['Control Board: a job is late after its period plus this share of the period', 'number', 25, 0, 100, 1, '%', 'ControlAlarms::lateGrace: the grace for a late job scales with its period (at least 5 minutes). A job is raised as late only when the same last start is late on two watches in a row. Tier 4 to confirm the default.'],
        'w0_block_share' => ['W0: sites blocking us become a warning past this share of the day\'s reads',
>>>>>>> NEW

=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
    public static function tick(PDO $pdo): string
    {
=======
    /** Seconds a job may run past its period before it is late: its period × control_late_grace_pct %, at least 300 (5 minutes). */
    private static function lateGrace(PDO $pdo, int $mins): int
    {
        $pct = 25;
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'control_late_grace_pct'); if ($v !== null) $pct = max(0, (int) $v); } catch (Throwable $x) {}
        return max(300, (int) round($mins * 60 * $pct / 100));
    }

    public static function tick(PDO $pdo): string
    {
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
=======
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + self::lateGrace($pdo, $mins)) $cand[$job] = $s0;
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                        if (time() <= $s0 + $every[$pk] * 60 + 300) continue; $mins = $every[$pk]; }
=======
                        if (time() <= $s0 + $every[$pk] * 60 + self::lateGrace($pdo, $every[$pk])) continue; $mins = $every[$pk]; }
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $late[] = 'joblate:' . $job;
                    self::raise($pdo, 'joblate:' . $job,
=======
                    $late[] = 'joblate:' . $job;
                    require_once __DIR__ . '/SearchIndex.php';
                    $seen = SearchIndex::state($pdo, 'control:late1:' . $job);
                    if ($seen !== (string) $s0 && !self::openOf($pdo, 'joblate:' . $job)) { SearchIndex::setState($pdo, 'control:late1:' . $job, (string) $s0); continue; }   // late once: wait for a second tick on the same last start
                    self::raise($pdo, 'joblate:' . $job,
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                self::clearOthers($pdo, 'joblate:', $late, 'It started on time (' . gmdate('H:i') . ' UTC).');
=======
                self::clearOthers($pdo, 'joblate:', $late, 'It started on time (' . gmdate('H:i') . ' UTC).');
                foreach (array_keys(Scheduler::JOBS) as $lj) if (!in_array('joblate:' . $lj, $late, true) && SearchIndex::state($pdo, 'control:late1:' . $lj) !== '') SearchIndex::setState($pdo, 'control:late1:' . $lj, '');   // started again: its first-late mark goes
>>>>>>> NEW
