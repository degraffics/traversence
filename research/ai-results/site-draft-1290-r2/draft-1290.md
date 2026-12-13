PLAN:
- Add `ControlAlarms::lateGrace(PDO $pdo, int $mins): int` (private static, beside `tick`) = max(300, mins*60 × pct/100), where pct = `Thresholds::get('control_late_grace_pct')`, default 25 if unset.
- In `tick`'s job-lateness block, replace both `+ 300` with `+ self::lateGrace($pdo, $mins)` (candidate pass uses the default-period `$mins`; cron-line pass uses `$every[$pk]`).
- Raise `joblate` only when the same last start is late on two consecutive ticks. State key `control:late1:<job>` in SearchIndex holds the last-start epoch seen late. First tick records it and does not raise; a second tick with the same value raises. Every late job still goes in `$late`, so `clearOthers` leaves an already-open alarm alone and clears it once the job starts.
- A raise that never happens leaves no alarm, so a one-tick lateness clears nothing and costs nothing. When the job starts again its last start changes, so the stored mark no longer matches and the count restarts.
- Add the `control_late_grace_pct` GATES key after `control_fix_tries`.
- Assumes: `SearchIndex::state(PDO,string): string` returns '' when unset; `SearchIndex::setState(PDO,string,string): void`. `SearchIndex` is already required in `ControlAlarms::seed` and is loaded by `require_once` here.
- Assumes: `Thresholds::get` returns the stored int or the default 25.
- Assumes: the candidate pass compares `time() > $s0 + $mins*60 + grace` using the job's default period; the cron-line pass uses the line's own period. Each gets its own grace.
- Applying this change adds the test `tools/control-board-tests/joblate_grace_test.php`; it is not drafted here.

FILES:
app/lib/ControlAlarms.php @ c01333069a5f61ba
app/lib/Thresholds.php @ 6e447ec6e3a6e52f

CHANGES:
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
=======
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + self::lateGrace($pdo, $mins)) $cand[$job] = $s0;
>>>>>>> NEW
<<<<<<< OLD
                        if (time() <= $s0 + $every[$pk] * 60 + 300) continue; $mins = $every[$pk]; }
=======
                        if (time() <= $s0 + $every[$pk] * 60 + self::lateGrace($pdo, $every[$pk])) continue; $mins = $every[$pk]; }
>>>>>>> NEW
<<<<<<< OLD
                    $late[] = 'joblate:' . $job;
                    self::raise($pdo, 'joblate:' . $job, 'job:' . $job, 'warning', 'silent', self::jobPlain($job) . ' is late',
=======
                    $late[] = 'joblate:' . $job;
                    // raised only when the same last start is late on two ticks in a row (stops a flapping alarm)
                    require_once __DIR__ . '/SearchIndex.php';
                    $lk = 'control:late1:' . $job;
                    if (SearchIndex::state($pdo, $lk) !== (string) $s0) { SearchIndex::setState($pdo, $lk, (string) $s0); continue; }
                    self::raise($pdo, 'joblate:' . $job, 'job:' . $job, 'warning', 'silent', self::jobPlain($job) . ' is late',
>>>>>>> NEW
<<<<<<< OLD
    public static function tick(PDO $pdo): string
    {
=======
    /** Seconds past its due time before a job counts as late: its period × control_late_grace_pct (default 25%), never under 5 minutes. */
    private static function lateGrace(PDO $pdo, int $mins): int
    {
        $pct = 25;
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'control_late_grace_pct'); if ($v !== null) $pct = (int) $v; } catch (Throwable $x) {}
        return max(300, (int) round($mins * 60 * $pct / 100));
    }

    public static function tick(PDO $pdo): string
    {
>>>>>>> NEW

=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'w0_block_share' =>
=======
        'control_late_grace_pct' => ['Control Board: a job is late when it is overdue by this share of its period', 'number', 25, 0, 100, 1, '%', 'ControlAlarms::lateGrace: the grace for a late job scales with its period (never under 5 minutes); it is raised only when the same last start is late on two ticks in a row.'],
        'w0_block_share' =>
>>>>>>> NEW
