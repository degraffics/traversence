PLAN:
- app/scripts/guide_live_tick.php: time the roads step; weather budget = 150 minus roads seconds, min 30; wrap the weather step in try/catch Throwable (log, 'not read'), always exit 0; keep the one-line echo.
- app/lib/Weather.php::warm: catch Throwable per point (counts as bad, loop continues); before each point stop when the budget is spent or under 15 s remain.
- Assumes: Roads511::warm returns an int and may throw (already wrapped); Scheduler::run only records the run and does not itself exit.
- Limits: the 150 s budget, 30 s minimum and 15 s margin are fixed numbers in code, which R-Limits says should be Thresholds settings. I was not given Thresholds::GATES, so I cannot add the keys safely here. The 150/30/15 values are the ticket's own and are kept as written; moving them into Thresholds is for the apply session.
- No tests or faq.md here (the apply session writes them).

FILES:
app/scripts/guide_live_tick.php @ cc1d077d09610bd5
app/lib/Weather.php @ 17576563fc796925

CHANGES:
=== app/scripts/guide_live_tick.php ===
<<<<<<< OLD
$pdo = Database::connection();
try { $n = Roads511::warm($pdo); }
=======
$pdo = Database::connection();
$tRoads = time();
try { $n = Roads511::warm($pdo); }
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
$pts = []; $ok = 0; $bad = 0; $wx = '';
try {
    foreach (Guides::tree($pdo) as [$key]) {
        if (str_starts_with($key, 'hub:')) continue;   // a region has no point of its own: its towns' do
        $p = Guides::place($pdo, $key);
        if ($p && $p['lat'] !== null) $pts[round((float) $p['lat'], 3) . ',' . round((float) $p['lon'], 3)] = [$p['lat'], $p['lon']];
    }
    // the Routine class kills a job at 300 s (Dispatcher::CLASSES): weather gets what the roads left of 150 s, at least 30
    $budget = max(30, 150 - (time() - $tRoads));
    [$ok, $bad] = Weather::warm($pdo, array_values($pts), 1200, $budget);
    $wx = $ok . ' renewed' . ($bad ? ', ' . $bad . ' failed (the last good forecast still shows)' : '');
} catch (Throwable $e) {
    $wx = 'not read (' . mb_substr($e->getMessage(), 0, 120) . ')'; error_log('guide_live_tick weather: ' . $e->getMessage());
}
echo 'Roads: ' . $n . ' work zones. Weather: ' . $wx . ' of ' . count($pts) . " places.\n";
exit(0);
>>>>>>> NEW

=== app/lib/Weather.php ===
<<<<<<< OLD
            if (time() - $t0 > $budget) break;
            if (self::at($pdo, $lat, $lon, true)) $ok++; else $bad++;
=======
            if (time() - $t0 > $budget || $budget - (time() - $t0) < 15) break;   // spent, or too little left for one more point
            try { if (self::at($pdo, $lat, $lon, true)) $ok++; else $bad++; }
            catch (Throwable $e) { $bad++; error_log('weather warm ' . $lat . ',' . $lon . ': ' . $e->getMessage()); }
>>>>>>> NEW
