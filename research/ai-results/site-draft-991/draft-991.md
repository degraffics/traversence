PLAN:
- In ControlAlarms::tick's late block, replace the fixed 300 s grace with a share of the job's period: max(300, period × control_late_grace_pct / 100), read once from Thresholds, applied in both the first $cand test and the cron-line test.
- Add the control_late_grace_pct gate to Thresholds::GATES beside control_fix_minutes (number, default 50, 10-200, %, meaning stated in words).
- No other alarm changes. A 15 min job now goes late only after 15 + 7.5 = 22.5 min; a 5 min job keeps the 300 s floor.
- Assumes: Thresholds::get($pdo, 'control_late_grace_pct') returns an int from GATES, or the default 50 when unset. Thresholds.php is already required earlier in tick (require_once of Thresholds in the slow block).
- Assumes: $grace is computed inside the foreach loops since it depends on the job's period; the pct is read once before them. The `$job` loops below the first one already have Thresholds required, but I add a require_once so the late block does not depend on that ordering.
- The tests (tools/control-tests/test_job_late_grace.py) are written by the apply session, not here.
- Follow-up outside this release: if it still flaps, move booking_remind off cPanel cron to the Dispatcher routine lane.

FILES:
app/lib/ControlAlarms.php @ c93c924816554fb1
app/lib/Thresholds.php @ dac68d48bc199544

CHANGES:
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                $late = []; $cand = [];
=======
                require_once __DIR__ . '/Thresholds.php';
                $gpct = (int) (Thresholds::get($pdo, 'control_late_grace_pct') ?? 50);
                $late = []; $cand = [];
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + 300) $cand[$job] = $s0;
=======
                    $s0 = (int) strtotime((string) $st0); if (time() > $s0 + $mins * 60 + max(300, (int) round($mins * 60 * $gpct / 100))) $cand[$job] = $s0;
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                        if (time() <= $s0 + $every[$pk] * 60 + 300) continue; $mins = $every[$pk]; }
=======
                        if (time() <= $s0 + $every[$pk] * 60 + max(300, (int) round($every[$pk] * 60 * $gpct / 100))) continue; $mins = $every[$pk]; }
>>>>>>> NEW
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'irs_floor_pct' =>
=======
        'control_late_grace_pct' => ['Control Board: a job is late once it misses its time by this share of its period', 'number', 50, 10, 200, 5, '% of its period', 'ControlAlarms::tick (late block): a scheduled job is late when it hasn\'t started within its period plus this share of the period, and never less than 5 minutes. Shared-host cron slips by minutes, so a 15-minute job is late after 22 minutes at 50%; a 5-minute job keeps the 5-minute floor.'],
        'irs_floor_pct' =>
>>>>>>> NEW
