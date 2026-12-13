PLAN:
- Late rule in ControlAlarms::tick (job-lateness block), changed in both places that use `+ 300`: the grace is max(300, period × control_late_grace_pct / 100), so hourly (60 min) at 25% gives 15 min.
- A new private helper `lateGrace(PDO, int $mins): int` reads the pct with Thresholds::get (the same pattern as `limits()`) and falls back to 25 if the key is missing.
- Two-tick confirmation: the first late sighting is kept in the existing `SearchIndex::state` store (already used in tick for `control:offregion_at`) under `control:late1:<job>`. It holds the last-start value that was late. `joblate` is raised only when the same last-start is seen late on a second tick. A job that starts again has a new last-start, so it is not confirmed and clears through the existing `clearOthers`.
- A sighting that is not yet confirmed is not added to `$late`, so `clearOthers` does not touch an already-open alarm... but it would clear one that is still late, so every late job is added to `$late`; only the raise is gated.
- State keys for jobs no longer late are left alone: a stale key holds an old last-start, which never equals a newer one, so it is harmless.
- Assumes: Thresholds::get($pdo, 'control_late_grace_pct') returns null when the key is not in GATES; the fallback of 25 covers that.
- Assumes: Thresholds GATES needs the key `control_late_grace_pct` (default 25, reason: grace for a late job scales with its period). I am not given Thresholds.php, so I add no entry. This is a real gap: it goes under QUESTIONS only as a note, but the code works with the fallback meanwhile.
- Assumes: SearchIndex::state($pdo, $key) returns '' when unset and SearchIndex::setState($pdo, $key, $val) stores a string, as the existing calls in tick use them.

FILES:
app/lib/ControlAlarms.php @ c01333069a5f61ba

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
                    self::raise($pdo, 'joblate:' . $job,
=======
                    $late[] = 'joblate:' . $job;
                    // late on two ticks running for the same last start, or it isn't raised (one delayed cron start must not open and clear it)
                    $sk = 'control:late1:' . $job;
                    if (SearchIndex::state($pdo, $sk) !== (string) $s0) { SearchIndex::setState($pdo, $sk, (string) $s0); if (!self::openOf($pdo, 'joblate:' . $job)) continue; }
                    self::raise($pdo, 'joblate:' . $job,
>>>>>>> NEW
<<<<<<< OLD
    public static function tick(PDO $pdo): string
    {
=======
    /** Seconds a job may run past its period before it's late: a share of the period (control_late_grace_pct), never under 300. */
    private static function lateGrace(PDO $pdo, int $mins): int
    {
        $pct = 25;
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'control_late_grace_pct'); if ($v !== null) $pct = max(0, (int) $v); } catch (Throwable $x) {}
        return max(300, (int) round($mins * 60 * $pct / 100));
    }

    public static function tick(PDO $pdo): string
    {
>>>>>>> NEW

QUESTIONS:
- Thresholds::GATES has no `control_late_grace_pct` key (default 25, reason: the grace for a late job scales with its period), and Thresholds.php was not given, so the key is not added here. Until it is, the code falls back to 25. It needs adding in a release that carries app/lib/Thresholds.php.
