PLAN:
- Cause is not provable from the files given; the block already exists. Make the section resilient: wrap the "Claude this week" block in sections.php::tv_admin_mod_thresholds in try/catch, so a UsageMeter failure renders a fallback (heading, "Not measured yet", the reading form) instead of dropping the block.
- UsageMeter::readings/addReading already use SearchIndex::state/setState (upsert via delete+insert), which create the row on first use; no migration needed. readings() returns SEED (38% at 2026-12-10 23:15 UTC) when nothing is stored, so the seed already applies. Only change: readings() validates the stored shape so a corrupt row falls back to SEED.
- The other five files (Thresholds, TaskCall, TeamRunner, DraftCheck, health.php) are already in the "as built" state in the live mirror (caps removed, usage stop in TaskCall::start, claude_week in health.php); nothing to resend.
- Tests (added by the apply session, not here): render tv_admin_mod_thresholds with empty state and with a failing UsageMeter; assert "Claude this week", calibration text and reading field, plus pausedWhy at 75%.
- Assumes: SearchIndex::state returns '' when the key is absent; SearchIndex::setState upserts via delete+insert (both seen in the references).
- Assumes: UsageMeter::report never throws (it catches internally) but the page also guards.
- Release packaging (-2 name, release.json "replaces" caps-usage-1014.zip) is the apply session's.

FILES:
app/admin/sections.php @ d7db1d81cf225e10
app/lib/UsageMeter.php @ 6bf71605e6e88858

CHANGES:
=== app/admin/sections.php ===
<<<<<<< OLD
    $u = UsageMeter::report($pdo); $pct = $u['pct']; $stop = (float) $u['stop_pct'];
=======
    try { $u = UsageMeter::report($pdo); } catch (Throwable $x) { error_log('usage block: ' . $x->getMessage()); $u = []; }
    $u += ['pct' => null, 'spent_usd' => 0.0, 'usd_per_pct' => null, 'stop_pct' => 75, 'paused' => false, 'why' => '', 'signal' => null, 'readings' => [], 'week_from' => '', 'week_how' => '', 'resets' => ''];
    $pct = $u['pct']; $stop = (float) $u['stop_pct'];
>>>>>>> NEW
=== app/lib/UsageMeter.php ===
<<<<<<< OLD
        return is_array($r) && $r ? array_values($r) : [self::SEED];
=======
        if (is_array($r)) $r = array_values(array_filter($r, fn ($x) => is_array($x) && isset($x['pct'], $x['at']) && is_numeric($x['pct']) && strtotime((string) $x['at'] . ' UTC') !== false));
        return is_array($r) && $r ? $r : [self::SEED];
>>>>>>> NEW
