PLAN:
- Root cause: UsageMeter::report sets `paused` from `$share = max(estimate pct, limit-signal pct)` and from the seeded 38% reading that calibrates the estimate. The estimate crossed 75% while Jason's real figure is 48%, so TaskCall::start has refused every call since about 02:58 UTC.
- New rule in UsageMeter::report: paused only when (a) a seven_day rate-limit status is 'rejected' and not yet reset, or 'allowed_warning' with a pct at or past the stop and not yet reset, or (b) the newest reading with a real person's name as author (not the SEED) is at or past the stop and within 24 hours (a Thresholds setting, not a number in code).
- The estimate (`pct`) and the second signal's pct stay in the report, labelled, and stop nothing. Gauge fields (pct, usd_per_pct, readings, resets) are unchanged (R3).
- Limits: "within 24 hours" becomes Thresholds key `claude_reading_fresh_h` (default 24, Jason's figure of this ticket, min 1, max 168, hours). The 75% stop stays `claude_week_stop_pct`.
- Why text names the real signal, and the estimate's label says it stops nothing.
- Migration: R11 needs a "data_reason" on any UPDATE. The reading and thresholds need no schema change, and Jason's reading of 48% is entered through the existing Thresholds page. Setting a stale-reading store is data work, not DDL, so the migration is a safe no-op that documents this. A no-op file is created to satisfy the Scope list.
- sections.php: the Claude-this-week panel labels the estimate "estimate, stops nothing" and names the real signals. Its OLD block is a single unique string.
- Assumes: UsageMeter::SEED['by'] begins 'Jason (his reading, through the CEO'; the seed is excluded from stopping by comparing `by` to SEED['by'].
- Assumes: reading 'at' is 'Y-m-d H:i:s' UTC, parsed with strtotime(... . ' UTC') as elsewhere in UsageMeter.
- Assumes: Jason's real reading is entered as a normal reading at 48% (UI exists); it is newest, under the stop, so nothing pauses. Done-when "at 48% a task call starts" holds once report() stops using the estimate.
- Not verifiable here: whether the stored readings list currently holds only the seed (then no reading-based stop applies, correct) or an older high reading (it only counts within 24 hours).
- Rate-limit signal: the 'rejected' branch is unchanged; 'allowed_warning' at or past the stop now stops, via limitSignal's pct.

FILES:
app/lib/UsageMeter.php @ 6bf71605e6e88858
app/lib/Thresholds.php @ dac68d48bc199544
app/admin/sections.php @ d7db1d81cf225e10
app/migrations/2026-12-11_usage_reading_1117.sql @ new

CHANGES:
=== app/lib/UsageMeter.php ===
<<<<<<< OLD
            $share = max((float) ($out['pct'] ?? 0), (float) ($out['signal']['pct'] ?? 0));
            if ($l && $l[1] === 'rejected' && (!$l[3] || $l[3] > $now)) $share = max($share, 100.0);
            if ($share >= $out['stop_pct']) {
                $out['paused'] = true;
                $out['why'] = 'Claude usage this week is at ' . rtrim(rtrim(number_format($share, 1), '0'), '.') . '%, at or past its stop (' . rtrim(rtrim(number_format($out['stop_pct'], 1), '0'), '.')
                    . '%, Jason 2026-12-11): new task calls and sessions wait for the weekly reset (' . $out['resets'] . '); calls already running finish';
            }
=======
            // Only a real signal stops (Jason 2026-12-11, #1117): a seven_day rate-limit status, or his own newest reading within the fresh window.
            // The estimate ($out['pct']) is shown, labelled, and stops nothing.
            $out['estimate_note'] = 'estimate from recorded costs; it stops nothing';
            $fresh = 24; try { $fresh = max(1, (int) Thresholds::get($pdo, 'claude_reading_fresh_h')); } catch (Throwable $x) {}
            $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
            $real = 0.0; $src = '';
            if ($l && (!$l[3] || $l[3] > $now)) {
                if ($l[1] === 'rejected') { $real = 100.0; $src = 'a call\'s rate-limit status was rejected (seven_day)'; }
                elseif ($l[1] === 'allowed_warning' && $l[2] !== null && (float) $l[2] >= $out['stop_pct']) { $real = (float) $l[2]; $src = 'a call\'s seven_day rate-limit status warned at ' . $fmt($l[2]) . '%'; }
            }
            foreach (array_reverse(self::readings($pdo)) as $rd) {
                if (($rd['by'] ?? '') === self::SEED['by']) continue;   // the seed is a calibration, not a live reading
                $rt = (int) strtotime($rd['at'] . ' UTC');
                if ($rt >= $now - $fresh * 3600 && (float) $rd['pct'] >= $out['stop_pct'] && (float) $rd['pct'] > $real) { $real = (float) $rd['pct']; $src = 'Jason\'s reading of ' . $fmt($rd['pct']) . '% at ' . $rd['at'] . ' UTC'; }
                break;   // only the newest real reading counts
            }
            if ($real >= $out['stop_pct']) {
                $out['paused'] = true;
                $out['why'] = 'Claude usage this week is at or past its stop (' . $fmt($out['stop_pct']) . '%, Jason 2026-12-11) by a real signal: ' . $src
                    . '; new task calls and sessions wait for the weekly reset (' . $out['resets'] . '); calls already running finish';
            }
>>>>>>> NEW

=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'claude_week_reset_day' => [
=======
        'claude_reading_fresh_h' => ['Claude: Jason\'s reading stops work for', 'number', 24, 1, 168, 1, 'hours', 'UsageMeter (Jason, 2026-12-11, #1117): his own reading at or past the stop pauses agent work only while it is this fresh; an older one stops nothing. The estimate from recorded costs never stops anything.'],
        'claude_week_reset_day' => [
>>>>>>> NEW

=== app/admin/sections.php ===
<<<<<<< OLD
        . ($pct === null ? 'Not measured yet' : $e($fmt($pct)) . '% <small>of the week, measured</small>') . '</span></div>'
=======
        . ($pct === null ? 'Not measured yet' : $e($fmt($pct)) . '% <small>estimate: it stops nothing</small>') . '</span></div>'
>>>>>>> NEW

=== app/migrations/2026-12-11_usage_reading_1117.sql ===
<<<<<<< OLD
=======
-- #1117: the weekly Claude stop now acts only on a real signal (a seven_day rate-limit status, or Jason's reading within
-- Thresholds claude_reading_fresh_h). No schema change: the readings and the threshold live in search_index_state. Safe to run twice.
SELECT 1;
>>>>>>> NEW

QUESTIONS:
- none
