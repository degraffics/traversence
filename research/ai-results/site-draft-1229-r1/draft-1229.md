PLAN:
- guide_live_tick.php: time the roads step; weather budget is 150 minus roads seconds (min 30); the weather step is wrapped in try/catch Throwable (log it, report 'not read', still exit 0). The one-line echo stays.
- Weather::warm: each point is wrapped in try/catch Throwable (a throw counts as bad and the loop goes on). Before each point the loop stops when the budget is spent, and skips a point when under 15 s remain.
- at()/build() and the 12-hour last-good fallback are unchanged.
- Assumes: Thresholds::GATES carries no key for these numbers. The 150 s, 30 s and 15 s figures are fixed run-safety margins set by this ticket under the Routine class's 300 s kill timer (Dispatcher::CLASSES), named as constants with that source in a comment, not new Thresholds keys.
- Assumes: Scheduler::run's shutdown handler records ok=1 unless a fatal error occurred, so a caught Throwable plus exit 0 records ok.
- Tests (tools/) are written by the apply session, not here.

FILES:
app/scripts/guide_live_tick.php @ cc1d077d09610bd5
app/lib/Weather.php @ 17576563fc796925

CHANGES:
=== app/scripts/guide_live_tick.php ===
<<<<<<< OLD
$pdo = Database::connection();
try { $n = Roads511::warm($pdo); }   // a feed that can't be read never stops the weather (2026-11-13)
=======
$pdo = Database::connection();
// Routine class kills a job at 300 s (Dispatcher::CLASSES): weather gets 150 s less what the roads took, at least 30 s (ticket #1229)
const TICK_WEATHER_BUDGET = 150;
const TICK_WEATHER_MIN = 30;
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
$budget = max(TICK_WEATHER_MIN, TICK_WEATHER_BUDGET - (time() - $tRoads));
$pts = [];
try {
    foreach (Guides::tree($pdo) as [$key]) {
        if (str_starts_with($key, 'hub:')) continue;   // a region has no point of its own: its towns' do
        $p = Guides::place($pdo, $key);
        if ($p && $p['lat'] !== null) $pts[round((float) $p['lat'], 3) . ',' . round((float) $p['lon'], 3)] = [$p['lat'], $p['lon']];
    }
    [$ok, $bad] = Weather::warm($pdo, array_values($pts), 1200, $budget);
    $wx = $ok . ' renewed' . ($bad ? ', ' . $bad . ' failed (the last good forecast still shows)' : '') . ' of ' . count($pts) . ' places';
} catch (Throwable $e) {
    $wx = 'not read (' . mb_substr($e->getMessage(), 0, 120) . ')';
    error_log('guide_live_tick weather: ' . $e->getMessage());
}
echo 'Roads: ' . $n . ' work zones. Weather: ' . $wx . ".\n";
exit(0);
>>>>>>> NEW

=== app/lib/Weather.php ===
<<<<<<< OLD
        foreach ($due as [, $lat, $lon]) {
            if (time() - $t0 > $budget) break;
            if (self::at($pdo, $lat, $lon, true)) $ok++; else $bad++;
        }
=======
        foreach ($due as [, $lat, $lon]) {
            $left = $budget - (time() - $t0);
            if ($left <= 0 || $left < self::MIN_POINT_S) break;   // not enough time to finish a point's several 6 s fetches (ticket #1229)
            try {
                if (self::at($pdo, $lat, $lon, true)) $ok++; else $bad++;
            } catch (Throwable $e) {
                $bad++; error_log('weather warm: ' . $e->getMessage());
            }
        }
>>>>>>> NEW
<<<<<<< OLD
    /** How long a forecast counts as current; guide_live_tick renews each before it runs out, so visitors never wait. */
=======
    /** Least seconds left in warm()'s budget to start another point: a point is several 6 s curls (ticket #1229, under the Routine 300 s kill timer). */
    private const MIN_POINT_S = 15;

    /** How long a forecast counts as current; guide_live_tick renews each before it runs out, so visitors never wait. */
>>>>>>> NEW
