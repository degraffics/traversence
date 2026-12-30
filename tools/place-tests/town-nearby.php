<?php
// Support #326 r3a (Jason, 2026-12-30, move 741, Option A): "nearby" around a town is computed at view time by drive time, 15, 30 or 60
// minutes by how densely people live there. Density from zip_coordinates.population within 10 miles; the band's lines proposed by code; drive minutes from the openrouteservice legs we hold (TravelLegs), else its straight-line estimate, shown as "about"; never a
// call on a page view; fill() asks a few places a run, under half the day's allowance, each once a month. The picks reach as far as the
// band (Guides::reach), and the town page shows it. SQLite stand-in for the live tables.
// php tools/place-tests/town-nearby.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/TownNearby.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/TownNearby.php")) { fwrite(STDERR, "usage: php town-nearby.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

// the real Database class (TravelLegs needs it; nothing here connects)
final class SupportIntake { public static array $calls = []; public static function receive(string $source, array $payload, ?PDO $pdo = null): array { self::$calls[] = [$source, $payload]; return ['id' => 1]; } }
require_once "$app/lib/TownNearby.php";
require_once "$app/lib/Guides.php";

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT, lat REAL, lon REAL, zips TEXT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL)',
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, description TEXT, hub_number INT, status TEXT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE travel_legs (a_ref TEXT, b_ref TEXT, mode TEXT, minutes REAL, meters INT, source TEXT, a_lat REAL, a_lon REAL, b_lat REAL, b_lon REAL, found_at TEXT, PRIMARY KEY (a_ref, b_ref, mode))',
] as $sql) $db->exec($sql);
$GLOBALS['db'] = $db;
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', '', 9, 'active')");
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'Ancient Borderlands', '', 'active', 1), (4, 9, 'albuquerque-metro', 'Albuquerque Metropolitan Core', '', 'planned', 4)");
// a metro (Albuquerque-like: 400,000 people within 10 miles), a middle town (Show Low-like: 40,000), a rural one (Springerville-like: 3,000)
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES
    ('87102', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.65, 200000), ('87110', 'Albuquerque', 'NM', 'Bernalillo', 35.11, -106.58, 200000), ('87110', 'Albuquerque', 'NM', 'Bernalillo', 35.11, -106.58, 200000),
    ('85901', 'Show Low', 'AZ', 'Navajo', 34.25, -110.03, 40000),
    ('85938', 'Springerville', 'AZ', 'Apache', 34.13, -109.29, 3000), ('85936', 'St. Johns', 'AZ', 'Apache', 34.50, -109.36, 4000),
    ('99999', 'Nowhere', 'AZ', 'Apache', 40.0, -100.0, NULL)");
$db->exec("INSERT INTO micro_clusters VALUES (1, 1, 'cluster-1a-st-johns', 'St. Johns', '85936', '[]', NULL, NULL), (2, 1, 'cluster-auto-round-valley', 'Round Valley', '85938', '[]', NULL, NULL), (3, 4, 'cluster-auto-albuquerque', 'Albuquerque', '87102', '[]', NULL, NULL)");
// towns: Springerville and Eagar (cluster 2), St. Johns (1, ~26 mi straight), Show Low (~42 mi), Alpine (~25 mi), Albuquerque's Nob Hill and Old Town (3)
$db->exec("INSERT INTO anchors VALUES
    (1, 2, 'springerville-az', 'Springerville', 'AZ', 34.13, -109.29, '85938'), (2, 2, 'eagar-az', 'Eagar', 'AZ', 34.11, -109.29, '85925'),
    (3, 1, 'st-johns-az', 'St. Johns', 'AZ', 34.50, -109.36, '85936'), (4, 9, 'show-low-az', 'Show Low', 'AZ', 34.25, -110.03, '85901'),
    (5, 9, 'alpine-az', 'Alpine', 'AZ', 33.85, -109.14, '85920'), (6, 3, 'nob-hill-nm', 'Nob Hill', 'NM', 35.08, -106.60, '87106'),
    (7, 3, 'old-town-nm', 'Old Town', 'NM', 35.10, -106.67, '87104'), (8, 9, 'springerville-2', 'Springerville', 'AZ', 34.14, -109.28, '85938'),
    (9, 9, 'nowhere', 'Nowhere', 'AZ', 40.0, -100.0, '99999')");
$place = fn (string $key) => Guides::place($db, $key);

// ---- the bands and the reach
$t('bands at the register\'s lines (1,000 and 100 a sq mi): dense, middle, rural', TownNearby::band(1500, 1000, 100) === 'dense' && TownNearby::band(500, 1000, 100) === 'middle' && TownNearby::band(50, 1000, 100) === 'rural');
$t('each band\'s drive is Jason\'s: 15, 30 and 60 minutes', TownNearby::BANDS === ['dense' => 15, 'middle' => 30, 'rural' => 60]);
$t('the lines, 1,000 and 100 people a square mile (proposed by code; the CTO adopts them at Tier 4)', TownNearby::lines($db) === [1000, 100], TownNearby::lines($db));
$t('the reach is the straight line TravelLegs\' estimate puts at the drive: 15 → 5.4 mi, 30 → 17.3, 60 → 36.5', [TownNearby::reachMiles(15), TownNearby::reachMiles(30), TownNearby::reachMiles(60)] === [5.4, 17.3, 36.5],
    [TownNearby::reachMiles(15), TownNearby::reachMiles(30), TownNearby::reachMiles(60)]);
$t('…and the estimate of that line is the drive again (within a minute)', abs(TravelLegs::estimate(36.5, 'drive')['minutes'] - 60) < 1 && abs(TravelLegs::estimate(17.3, 'drive')['minutes'] - 30) < 1);

// ---- density
$dA = TownNearby::density($db, 35.08, -106.62);
$t('density counts each ZIP once within 10 miles (Albuquerque: 400,000 people, about 1,273 a sq mi: dense)', $dA !== null && abs($dA - 400000 / (M_PI * 100)) < 1, $dA);
$dS = TownNearby::density($db, 34.13, -109.29);
$t('a rural town (Springerville: 3,000 people within 10 miles, St. Johns\' ZIP 26 miles off not counted): rural', $dS !== null && abs($dS - 3000 / (M_PI * 100)) < 0.5, $dS);
$t('no population known around a point: null (the middle band)', TownNearby::density($db, 40.0, -100.0) === null);

// ---- a rural town's Nearby: 60 minutes, estimated
$sp = $place('town:1');
$n = TownNearby::compute($db, $sp);
$names = array_column($n['towns'], 'name');
$t('Springerville is rural: nearby is a 60-minute drive', $n['band'] === 'rural' && $n['minutes'] === 60, $n);
$t('…its towns within 60 minutes, nearest first: Eagar, Alpine, St. Johns (Show Low, ~42 mi, is past the hour)', $names === ['Eagar', 'Alpine', 'St. Johns'], $n['towns']);
$t('…never itself or another town of its name', !in_array('Springerville', $names, true));
$t('…each estimated from the straight line, so "about"', count(array_filter($n['towns'], fn ($x) => $x['about'])) === 3);
$h = TownNearby::html($n);
$t('the guide\'s line: "Nearby, within a 60-minute drive", the towns as cards with "about N min", and why the drive is an hour', str_contains($h, 'Nearby, within a 60-minute drive') && str_contains($h, 'about ')
    && str_contains($h, 'A rural area, so nearby is 60 minutes by car') && str_contains($h, '"About" times are estimated') && !str_contains($h, 'OpenStreetMap') && substr_count($h, 'class="gd-stop tv-bleed"') === 3, $h);

// ---- an openrouteservice time we hold wins over the estimate, and is shown without "about", with OpenStreetMap's credit
$now = date('Y-m-d H:i:s');
$db->exec("INSERT INTO travel_legs VALUES ('town:1', 'town:3', 'drive', 34.6, 45000, 'ors', 34.13, -109.29, 34.50, -109.36, '$now'), ('town:4', 'town:1', 'drive', 55.2, 80000, 'ors', 34.25, -110.03, 34.13, -109.29, '$now')");
$n2 = TownNearby::compute($db, $sp);
$sj = array_values(array_filter($n2['towns'], fn ($x) => $x['name'] === 'St. Johns'))[0] ?? null; $sl = array_values(array_filter($n2['towns'], fn ($x) => $x['name'] === 'Show Low'))[0] ?? null;
$t('a held openrouteservice leg is used (St. Johns 35 min, not "about")', $sj && $sj['minutes'] === 35 && !$sj['about'], $n2['towns']);
$t('…either way round (Show Low → Springerville held as 55 min: within the hour by road, though the estimate said past it)', $sl && $sl['minutes'] === 55 && !$sl['about'], $n2['towns']);
$h2 = TownNearby::html($n2);
$t('…and the line credits OpenStreetMap where its times show', str_contains($h2, '© OpenStreetMap contributors') && str_contains($h2, '35 min') && !str_contains($h2, 'about 35'), $h2);

// ---- a dense place: 15 minutes; a community leaves out its own towns
$c3 = $place('cluster:3');
$n3 = TownNearby::compute($db, $c3);
$t('Albuquerque (a community) is dense: nearby is 15 minutes', $n3['band'] === 'dense' && $n3['minutes'] === 15, $n3);
$t('…and a community\'s Nearby leaves out its own towns (Nob Hill, Old Town are its Communities already)', !array_intersect(['Nob Hill', 'Old Town'], array_column($n3['towns'], 'name')), $n3['towns']);
$nh = TownNearby::compute($db, $place('town:6'));
$t('Nob Hill (a town) is dense, and Old Town (~4 mi) is within its 15 minutes', $nh['minutes'] === 15 && array_column($nh['towns'], 'name') === ['Old Town'], $nh);
$t('no population known: the middle band, 30 minutes', TownNearby::compute($db, $place('town:9'))['minutes'] === 30);
$t('a zone or hub has no Nearby (only towns and communities)', TownNearby::forPlace($db, ['level' => 'geo_hub', 'key' => 'geo_hub:1', 'lat' => 34.0, 'lon' => -109.0])['towns'] === []);

// ---- cached an hour per place, forgotten when towns move
$f1 = TownNearby::forPlace($db, $sp);
$t('forPlace keeps its answer an hour as page_cache guides:near:<key>', (int) $db->query("SELECT COUNT(*) FROM page_cache WHERE cache_key = 'guides:near:town:1'")->fetchColumn() === 1 && $f1['minutes'] === 60);
$pc = (string) file_get_contents("$app/lib/PlaceCleanup.php");
$t('…and the place cleanup forgets guides:near: after every run and Undo', str_contains($pc, "'guides:near:'"));

// ---- the picks reach as far as the band
$t('a rural town\'s picks reach 36.5 miles (was 10)', Guides::reach($db, $sp) === 36.5, Guides::reach($db, $sp));
$t('a dense community\'s picks reach 5.4 miles (was 25)', Guides::reach($db, $c3) === 5.4, Guides::reach($db, $c3));
$t('a zone keeps its own listings only (0), a sub-group its 6 miles', Guides::reach($db, ['level' => 'geo_hub', 'lat' => 1.0]) === 0.0 && Guides::reach($db, ['level' => 'sub', 'lat' => 1.0]) === 6.0);
$gs = (string) file_get_contents("$app/lib/Guides.php");
$t('the picks try reachSteps, care keeps CARE_REACH, and the essentials never reach less than REACH\'s old miles', str_contains($gs, "? [(float) self::CARE_REACH] : self::reachSteps(\$pdo, \$p)")
    && str_contains($gs, 'max(array_merge([$old], self::reachSteps($pdo, $p)))'));

// ---- r3a (Release & QA's No-go, move 969): a section with too few within the band widens, and the page says so
$t('the steps, nearest first: a dense community 5.4 → 17.3 (the next band) → 25 (the old REACH)', Guides::reachSteps($db, $c3) === [5.4, 17.3, 25.0], Guides::reachSteps($db, $c3));
$t('…a dense town 5.4 → 17.3 (its old 10 miles is inside the next band)', Guides::reachSteps($db, $place('town:6')) === [5.4, 17.3], Guides::reachSteps($db, $place('town:6')));
$t('…a rural town one step, 36.5 (no wider band; its old 10 miles is inside)', Guides::reachSteps($db, $sp) === [36.5], Guides::reachSteps($db, $sp));
$t('…a zone one step, its own listings only (0)', Guides::reachSteps($db, ['level' => 'geo_hub', 'lat' => 1.0]) === [0.0]);
$db->sqliteCreateFunction('REGEXP', fn ($re, $v) => (int) preg_match('/' . $re . '/i', (string) $v), 2);
foreach ([
    'CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INT, name TEXT, slug TEXT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY, entity_type TEXT, is_suppressed INT, status TEXT, name TEXT, category_id INT, trust_score REAL, latitude REAL, longitude REAL, primary_zip TEXT, micro_cluster_id INT)',
    'CREATE TABLE entity_metadata (entity_id INT, meta_key TEXT, meta_value TEXT)',
    'CREATE TABLE guide_picks (place_key TEXT, section TEXT, ref TEXT, mode TEXT, pos INT)',
    'CREATE TABLE content_tags (src TEXT, section TEXT, ref TEXT, status TEXT, id INTEGER PRIMARY KEY)',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO categories VALUES (7, NULL, 'Food & Dining', 'food'), (70, 7, 'Restaurants', 'restaurants')");
// Albuquerque's community (cluster 3, dense: 15 min, 5.4 mi): two restaurants of its own, four more 10–14 miles out (inside 17.3 mi)
$ins = $db->prepare("INSERT INTO entities (entity_type, is_suppressed, status, name, category_id, trust_score, latitude, longitude, primary_zip, micro_cluster_id) VALUES ('merchant', 0, 'verified', ?, 70, 50, ?, ?, ?, ?)");
foreach ([['Own Cafe', 35.08, -106.65, '87102', 3], ['Own Diner', 35.081, -106.651, '87102', 3], ['Far A', 35.22, -106.65, '87113', 0], ['Far B', 35.23, -106.66, '87113', 0], ['Far C', 34.94, -106.66, '87105', 0], ['Far D', 34.93, -106.64, '87105', 0]] as $e) $ins->execute($e);
$c3['sql'] = 'e.micro_cluster_id = 3';
$rows = Guides::picks($db, $c3, 'eat', 6);
$t('a dense community with 2 places of its own widens to the next band (17.3 mi) and finds all 6', count($rows) === 6 && (float) $rows[0]['reach_mi'] === 17.3 && (float) $rows[0]['band_mi'] === 5.4, array_map(fn ($r) => [$r['name'], $r['reach_mi'] ?? null], $rows));
$note = Guides::widerNote($rows, $c3);
$t('…and the page says so, truthfully: "this list reaches about N miles out" (the farthest shown)', str_contains($note, 'within the nearby drive') && preg_match('/reaches about (1[0-9]) miles out/', $note) === 1, $note);
$db->exec('DELETE FROM page_cache');
foreach ([['Near E', 35.09, -106.64, '87102', 3], ['Near F', 35.07, -106.66, '87102', 3], ['Near G', 35.085, -106.655, '87102', 3], ['Near H', 35.075, -106.645, '87102', 3]] as $e) $ins->execute($e);
$rows2 = Guides::picks($db, $c3, 'eat', 6);
$t('with 6 within the band it doesn\'t widen, and says nothing', count($rows2) === 6 && (float) $rows2[0]['reach_mi'] === 5.4 && Guides::widerNote($rows2, $c3) === '', array_map(fn ($r) => [$r['name'], $r['reach_mi'] ?? null], $rows2));
$t('a zone\'s or hub\'s list never carries the note', Guides::widerNote($rows, ['level' => 'geo_hub']) === '');
$t('the page puts the note under Eat & drink, Places to stay and Things to do', substr_count((string) file_get_contents("$root/website/hub/index.php"), '$wider($') === 3);

// ---- fill(): a few places a run, under half the day's allowance, each once a month, never on a page view
$asks = [];
TravelLegs::$fetch = function (string $url, array $body) use (&$asks) {
    $asks[] = count($body['locations']);
    $n = count($body['locations']); $d = []; $m = [];
    for ($i = 0; $i < $n; $i++) for ($j = 0; $j < $n; $j++) { $d[$i][$j] = $i === $j ? 0 : 1800; $m[$i][$j] = $i === $j ? 0 : 30000; }
    return ['durations' => $d, 'distances' => $m];
};
$db->exec('DELETE FROM page_cache');
$a1 = TownNearby::fill($db);
$t('fill asks at most 3 places a run, one matrix each (a place and its candidates)', $a1 === 3 && count($asks) === 3 && min($asks) >= 2, [$a1, $asks]);
$t('…the legs are kept (travel_legs, source ors) and each asked place marked for a month', (int) $db->query("SELECT COUNT(*) FROM travel_legs WHERE source = 'ors'")->fetchColumn() > 2
    && (int) $db->query("SELECT COUNT(*) FROM page_cache WHERE cache_key LIKE 'nearby:asked:%'")->fetchColumn() >= 3);
$a2 = TownNearby::fill($db);
$t('…the next run goes on from where it stopped (no place asked twice)', $a2 >= 1 && count($asks) === 3 + $a2 && (int) $db->query("SELECT COUNT(DISTINCT cache_key) FROM page_cache WHERE cache_key LIKE 'nearby:asked:%'")->fetchColumn() >= 3 + $a2, [$a2, $asks]);
PageCache::put($db, 'ors:matrix:' . date('Y-m-d'), 90000, 200);   // half of the default 400 used today
$before = count($asks);
$t('…and asks nothing once today\'s asks reach half the allowance (the journeys keep the rest)', TownNearby::fill($db) === 0 && count($asks) === $before);
PageCache::put($db, 'ors:matrix:' . date('Y-m-d'), 90000, 0);
$db->exec("DELETE FROM page_cache WHERE cache_key LIKE 'nearby:%'"); $db->exec('DELETE FROM travel_legs');   // places to ask again
TravelLegs::$fetch = function () { throw new RuntimeException('down'); };
$t('a failure is no fault of the run: fill returns 0, never throws, and opens one ticket (town-nearby-fill) through the system door', TownNearby::fill($db) === 0
    && count(SupportIntake::$calls) === 1 && SupportIntake::$calls[0][0] === 'system' && SupportIntake::$calls[0][1]['id'] === 'town-nearby-fill', SupportIntake::$calls);
TravelLegs::$fetch = null;
$src = (string) file_get_contents("$app/lib/TownNearby.php");
$t('a page view never calls out: forPlace/compute read only what is held (no prepare, no fetch outside fill)', substr_count($src, 'TravelLegs::prepare(') === 1 && strpos($src, 'TravelLegs::prepare(') > strpos($src, 'public static function fill('));

// ---- fill()'s cursor (the CTO's notes on a9962935, move 971): batches never reset the window, the stop place isn't skipped, one write a run
$ok = function (string $url, array $body) use (&$asks) { $asks[] = count($body['locations']); $n = count($body['locations']); $d = []; $m = [];
    for ($i = 0; $i < $n; $i++) for ($j = 0; $j < $n; $j++) { $d[$i][$j] = $i === $j ? 0 : 1500; $m[$i][$j] = $i === $j ? 0 : 20000; } return ['durations' => $d, 'distances' => $m]; };
TravelLegs::$fetch = $ok;
$db->exec('DELETE FROM page_cache'); $db->exec('DELETE FROM travel_legs');
$fill = $db->prepare("INSERT INTO anchors VALUES (?, 9, ?, ?, 'AZ', NULL, NULL, '')");
for ($i = 1000; $i < 1450; $i++) $fill->execute([$i, 'nowhere-' . $i, 'No point ' . $i]);   // 450 towns with no point: past two batches of 200
$db->exec("INSERT INTO anchors VALUES (2000, 9, 'nutrioso-az', 'Nutrioso', 'AZ', 33.95, -109.21, '85932')");
for ($k = 0; $k < 4; $k++) foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $id) PageCache::put($db, 'nearby:asked:town:' . $id, 3600, 1);   // the first towns asked already
$asks = [];
$r = TownNearby::fill($db, 1);
$t('past two batches of 200 the run goes on from the last place, never back to the start: Nutrioso (#2000) is asked', $r === 1 && (bool) PageCache::get($db, 'nearby:asked:town:2000'), [$r, PageCache::get($db, 'nearby:cursor')]);
$t('…and the cursor is the place done (#2000), written once at the end', PageCache::get($db, 'nearby:cursor') === 'town:2000', PageCache::get($db, 'nearby:cursor'));
$db->exec('DELETE FROM page_cache'); $db->exec('DELETE FROM travel_legs'); $asks = [];
$r1 = TownNearby::fill($db, 1); $c1 = PageCache::get($db, 'nearby:cursor');
$t('with one ask a run, the run stops at the next place to ask and keeps it for the next run (the cursor is the place asked, town:1)', $r1 === 1 && $c1 === 'town:1' && !PageCache::get($db, 'nearby:asked:town:2'), [$r1, $c1]);
$r2 = TownNearby::fill($db, 1);
$t('…the next run asks that place (#2) first: none skipped', $r2 >= 0 && (bool) PageCache::get($db, 'nearby:asked:town:2') && PageCache::get($db, 'nearby:cursor') !== $c1, [$r2, PageCache::get($db, 'nearby:cursor')]);
$src = (string) file_get_contents("$app/lib/TownNearby.php");
$t('the cursor is written in one place, once a run', substr_count($src, "PageCache::put(\$pdo, 'nearby:cursor'") === 1);
TravelLegs::$fetch = null;

// ---- wired into the guide page and the places job
$hub = (string) file_get_contents("$root/website/hub/index.php");
$job = (string) file_get_contents("$app/scripts/place_coverage_tick.php");
$t('the town and community pages show it under Getting there & around', str_contains($hub, "in_array(\$p['level'], ['town', 'cluster'], true)") && str_contains($hub, 'TownNearby::html(TownNearby::forPlace($pdo, $p))') && str_contains($hub, '.gd-near{'));
$t('the places job (place_coverage_tick: its events and its backstop) fills the legs', str_contains($job, 'TownNearby::fill(Database::connection())'));
$t('the lines are named constants, stated for the CTO (move 741 (a))', TownNearby::DENSE_PER_SQMI === 1000 && TownNearby::RURAL_PER_SQMI === 100 && str_contains($src, 'adopted by the CTO'));
$faq = glob("$app/ui/faq/020-exploring-places/*nearby*") ?: [];
$t('the FAQ says what Nearby means, from a visitor\'s view', $faq && str_contains((string) file_get_contents($faq[0]), '15 minutes') && str_contains((string) file_get_contents($faq[0]), '"about"'), $faq);

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
