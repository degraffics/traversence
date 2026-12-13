PLAN:
- The tick was killed at its 300 s kill timer (Routine class). Roads plus a warm loop with a fixed 240 s budget and no per-point guard can overrun it; a single throw also aborts the run.
- guide_live_tick.php: time the roads step; weather budget = TICK_WEATHER_BUDGET minus roads seconds, floor TICK_WEATHER_MIN; wrap the weather step in try/catch Throwable (log, report "not read", exit 0); keep the one-line echo.
- Weather::warm: each point in try/catch Throwable (a throw counts as bad, the loop continues); stop when the budget is spent and skip a point when under MIN_POINT_S remain; at()/build() and the 12 h last-good fallback unchanged.
- Numbers are not Thresholds settings: they are fixed run-safety margins derived from the Routine class's 300 s kill timer (app/lib/Dispatcher.php CLASSES, decisions/0182, per the ticket brief). Each constant's comment cites that source. Thresholds.php stays out of scope.
- Assumes: Roads511::warm returns a count (used only in the echo), unchanged.
- Test (tools/) is written by the apply session; ticket-608 set-aside is cleared after the first clean runs, not here.

FILES:
app/scripts/guide_live_tick.php @ cc1d077d09610bd5
app/lib/Weather.php @ 17576563fc796925

CHANGES:
=== app/scripts/guide_live_tick.php ===
<<<<<<< OLD
$pdo = Database::connection();
try { $n = Roads511::warm($pdo); }   // a feed that can't be read never stops the weather (2026-11-13)
=======
// Run-safety margins, fixed by the Routine class's 300 s kill timer (app/lib/Dispatcher.php CLASSES, decisions/0182): not tunable limits.
const TICK_WEATHER_BUDGET = 150;   // seconds the roads and weather steps may share, well under the 300 s kill (decisions/0182, Dispatcher CLASSES)
const TICK_WEATHER_MIN = 30;       // the least the weather step is given when roads ran long (same source)
$pdo = Database::connection();
$tRoads = time();
try { $n = Roads511::warm($pdo); }   // a feed that can't be read never stops the weather (2026-11-13)
>>>>>>> NEW
<<<<<<< OLD
$pts = [];
foreach (Guides::tree($pdo) as [$key]) {
    if (str_starts_with($key, 'hub:')) continue;   // a region has no point of its own: its towns' do
    $p = Guides::place($pdo, $key);
    if ($p && $p['lat'] !== null) $pts[round((float) $p['lat'], 3) . ',' . round((float) $p['lon'], 3)] = [$p['lat'], $p['lon']];
}
[$ok, $bad] = Weather::warm($pdo, array_values($pts), 1200, 240);
echo 'Roads: ' . $n . ' work zones. Weather: ' . $ok . ' renewed' . ($bad ? ', ' . $bad . ' failed (the last good forecast still shows)' : '') . ' of ' . count($pts) . " places.\n";
=======
$roadsS = time() - $tRoads;
$wxBudget = max(TICK_WEATHER_MIN, TICK_WEATHER_BUDGET - $roadsS);
try {
    $pts = [];
    foreach (Guides::tree($pdo) as [$key]) {
        if (str_starts_with($key, 'hub:')) continue;   // a region has no point of its own: its towns' do
        $p = Guides::place($pdo, $key);
        if ($p && $p['lat'] !== null) $pts[round((float) $p['lat'], 3) . ',' . round((float) $p['lon'], 3)] = [$p['lat'], $p['lon']];
    }
    [$ok, $bad] = Weather::warm($pdo, array_values($pts), 1200, $wxBudget);
    echo 'Roads: ' . $n . ' work zones. Weather: ' . $ok . ' renewed' . ($bad ? ', ' . $bad . ' failed (the last good forecast still shows)' : '') . ' of ' . count($pts) . " places.\n";
} catch (Throwable $e) {
    error_log('guide_live_tick weather: ' . $e->getMessage());
    echo 'Roads: ' . $n . ' work zones. Weather: not read (' . mb_substr($e->getMessage(), 0, 120) . ").\n";
}
exit(0);
>>>>>>> NEW

=== app/lib/Weather.php ===
<<<<<<< OLD
    public static function warm(PDO $pdo, array $points, int $ahead = 1200, int $budget = 240): array
    {
=======
    // Run-safety margin from the Routine class's 300 s kill timer (app/lib/Dispatcher.php CLASSES, decisions/0182): not a tunable limit.
    private const MIN_POINT_S = 15;   // a point is skipped when fewer seconds than this remain (one lookup can take several 6 s requests)

    public static function warm(PDO $pdo, array $points, int $ahead = 1200, int $budget = 240): array
    {
>>>>>>> NEW
<<<<<<< OLD
            if (time() - $t0 > $budget) break;
            if (self::at($pdo, $lat, $lon, true)) $ok++; else $bad++;
=======
            if ($budget - (time() - $t0) < self::MIN_POINT_S) break;
            try {
                if (self::at($pdo, $lat, $lon, true)) $ok++; else $bad++;
            } catch (Throwable $e) {
                error_log('weather warm: ' . $e->getMessage());
                $bad++;
            }
>>>>>>> NEW
