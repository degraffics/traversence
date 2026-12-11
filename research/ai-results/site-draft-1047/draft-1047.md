PLAN:
Cause is not provable from the files given. I cannot see why the block failed to render on staging. The fix makes the section independent of the meter's state, so it renders whatever UsageMeter does.
- sections.php::tv_admin_mod_thresholds: the Claude block is already inside the function. The POST handler (addReading) is wrapped, but `UsageMeter::report` and the markup built from it are not. Move them into try/catch. On error show "Not measured yet", the seeded 38% reading, the reading form and the calibration line, so the section always appears.
- UsageMeter.php: it reads and writes `search_index_state` through `SearchIndex::state` and `setState`. `readings()` already falls back to the seed when nothing is stored, and `SearchIndex::state` is already in a try, so a missing row yields SEED in memory. `addReading` creates the row on first save via `setState`. The only extra needed is that `report()` records the seed when none is stored, so the page shows it without a stored row. I do this by persisting SEED in `readings()` once, in a try, safe twice (only when `state` is empty).
- The other five files (Thresholds, TeamRunner, DraftCheck, TaskCall, health.php) are shown already containing the build's changes (caps removed, `claude_week`, stop in `TaskCall::start`), so I resend nothing there.
- Assumes: `SearchIndex::state(PDO, string)` returns '' when the key is missing, and `SearchIndex::setState(PDO, string, string)` upserts.
- Assumes: `Thresholds::get` for `claude_week_stop_pct` falls back to its default 75.
- Tests (the tools test described in the brief, a -2 build name, release.json "replaces") are done by the apply session.

FILES:
app/admin/sections.php @ d7db1d81cf225e10
app/lib/UsageMeter.php @ 6bf71605e6e88858

CHANGES:
=== app/lib/UsageMeter.php ===
<<<<<<< OLD
        try { require_once __DIR__ . '/SearchIndex.php'; $r = json_decode(SearchIndex::state($pdo, self::READINGS), true); } catch (Throwable $x) {}
        return is_array($r) && $r ? array_values($r) : [self::SEED];
=======
        try {
            require_once __DIR__ . '/SearchIndex.php';
            $raw = (string) SearchIndex::state($pdo, self::READINGS);
            $r = json_decode($raw, true);
            if ($raw === '') SearchIndex::setState($pdo, self::READINGS, json_encode([self::SEED]));   // first use: record the seed (no migration)
        } catch (Throwable $x) {}
        return is_array($r) && $r ? array_values($r) : [self::SEED];
>>>>>>> NEW
=== app/admin/sections.php ===
<<<<<<< OLD
    $u = UsageMeter::report($pdo); $pct = $u['pct']; $stop = (float) $u['stop_pct'];
=======
    try { $u = UsageMeter::report($pdo); }
    catch (Throwable $x) { $u = ['pct' => null, 'spent_usd' => 0.0, 'usd_per_pct' => null, 'stop_pct' => 75, 'paused' => false, 'why' => '', 'signal' => null, 'readings' => [UsageMeter::SEED + ['usd' => 0.0, 'usd_per_pct' => null]]]; error_log('thresholds usage: ' . $x->getMessage()); }
    $pct = $u['pct']; $stop = (float) ($u['stop_pct'] ?? 75);
>>>>>>> NEW
