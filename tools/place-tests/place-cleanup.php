<?php
// Support #326 r2 (place-funnel-0170; decisions/0170 build order 3): re-placing the towns filed in the wrong area (PlaceCleanup) and the
// hub coverage check (PlaceCoverage). SQLite stand-in for the live tables.
// php tools/place-tests/place-cleanup.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceCleanup.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/app/lib/PlaceCleanup.php")) { fwrite(STDERR, "usage: php place-cleanup.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

if (!class_exists('Database')) { final class Database { static function t(string $n): string { return $n; } } }
require_once "$app/lib/CrawlerIngest.php";
require_once "$app/lib/PlaceResolver.php";
require_once "$app/lib/PlaceCleanup.php";
require_once "$app/lib/PlaceCoverage.php";

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
$pdo->exec('CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT)');
$pdo->exec('CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)');
$pdo->exec('CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, status TEXT, sort_order INT)');
$pdo->exec('CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)');
$pdo->exec('CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, primary_zip TEXT, micro_cluster_id INT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, home_cluster_id INT NULL, area_zip TEXT)');
$pdo->exec('CREATE TABLE cluster_overrides (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_id INT, forced_cluster_id INT)');
$pdo->exec('CREATE TABLE user_places (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, level TEXT, scope_slug TEXT)');
$pdo->exec('CREATE TABLE cluster_subgroups (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT, name TEXT, status TEXT)');
$pdo->exec('CREATE TABLE anchors (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, slug TEXT, name TEXT)');
$pdo->exec('CREATE TABLE situation_gaps (id INTEGER PRIMARY KEY AUTOINCREMENT, need_key TEXT, cluster_id INT NULL, status TEXT)');
$pdo->exec('CREATE TABLE crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, group_label TEXT, status TEXT)');
$pdo->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9), (12, 'test-plains', 'Test Plains Hub', 12)");
$pdo->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (12, 'TX', 'Taylor', NULL), (9, 'AZ', 'Mohave', NULL), (9, 'AZ', 'Navajo', 1), (9, 'NM', 'Bernalillo', 4), (9, 'NM', 'DOÑA ANA County', NULL)");
$zones = ['The Ancient Borderlands & Painted Desert' => 'ancient-borderlands', 'Mesa Verde & San Juan Basin' => 'mesa-verde-san-juan', 'Rio Grande & Taos/Santa Fe Corridor' => 'rio-grande-taos-santa-fe',
    'Albuquerque Metropolitan Core' => 'albuquerque-metro', 'Phoenix Metropolitan Core' => 'phoenix-metro', 'Bradshaw, Prescott & Verde Transition' => 'prescott-verde', 'Flagstaff, Grand Canyon & The Colorado Rim' => 'flagstaff-grand-canyon',
    'Gila Country & Copper Corridor' => 'gila-copper', 'Southern Desert & Tucson Basin' => 'tucson-basin', 'Historic Old West & Border Frontier' => 'old-west-border', 'Moab & Canyonlands Red-Rock' => 'moab-canyonlands',
    'High Plateaus & Canyon Gateway' => 'high-plateaus', 'Salt Lake Front Core' => 'salt-lake-front', 'Denver Front Range Core' => 'denver-front-range', 'Wasatch, Pioneer & Dinosaur Heartland' => 'wasatch-dinosaur'];
$i = 0; $ins = $pdo->prepare('INSERT INTO geo_hubs VALUES (?, 9, ?, ?, ?, ?)');
foreach ($zones as $name => $slug) { $i++; $ins->execute([$i, $slug, $name, $i === 1 ? 'active' : 'planned', $i]); }
$z = $pdo->prepare('INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([
    ['85901', 'Show Low', 'AZ', 'Navajo', 34.2542, -110.0298, 11000],
    ['87101', 'Albuquerque', 'NM', 'Bernalillo', 35.1995, -106.6446, 60000], ['87102', 'Albuquerque', 'NM', 'Bernalillo', 35.0820, -106.6480, 60000],
    ['87120', 'Albuquerque', 'NM', 'Bernalillo', 35.1400, -106.7000, 60000],
    ['79601', 'Abilene', 'TX', 'Taylor', 32.4487, -99.7331, 30000], ['86401', 'Kingman', 'AZ', 'Mohave County', 35.1894, -114.0530, 30000],
    ['99501', 'Anchorage', 'AK', 'Anchorage', 61.2181, -149.9003, 20000], ['88001', 'Las Cruces', 'NM', 'Dona Ana', 32.3, -106.77, 40000],
    ['88002', 'Las Cruces', 'NM', 'Doña Ana County', 32.31, -106.78, 100], ['00601', 'Adjuntas', 'PR', '', 18.18, -66.75, 18000],
] as $r) $z->execute($r);
$c = $pdo->prepare("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, center_lat, center_lon, source, confidence_score) VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, ?, 1)");
foreach ([
    [1, 1, 'show-low', 'Greater Show Low', '85901', '["85901"]', 'manual'],
    [2, 1, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87120', '["87120"]', 'automated_seed'],      // mis-filed (Jason's screenshot)
    [3, 1, 'cluster-auto-albuquerque-2', 'Albuquerque (auto-seeded, needs review)', '87101', '["87101"]', 'automated_seed'],    // …and its duplicate
    [4, 4, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87102', '["87102"]', 'automated_seed'],      // r1's, in its zone
    [5, 1, 'cluster-auto-abilene', 'Abilene (auto-seeded, needs review)', '79601', '["79601"]', 'automated_seed'],              // a hub with no zone
    [6, 1, 'kingman', 'Kingman', '86401', '["86401"]', 'manual'],                                                               // a person's: held
    [7, 1, 'cluster-auto-anchorage', 'Anchorage (auto-seeded, needs review)', '99501', '["99501"]', 'automated_seed'],          // an override points here: held
    [8, 1, 'cluster-auto-99999', 'ZIP 99999 (auto-seeded, needs review)', '99999', '["99999"]', 'automated_seed'],              // not in our data: held
] as $r) $c->execute($r);
$e = $pdo->prepare('INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES (?, ?, ?)');
foreach ([['a', '87120', 2], ['b', '87120', 2], ['c', '87120', 2], ['d', '87101', 3], ['e', '87101', 3], ['f', '87102', 4], ['g', '79601', 5], ['h', '79601', 5], ['i', '85901', 1]] as $r) $e->execute($r);
$pdo->exec("INSERT INTO users (home_cluster_id, area_zip) VALUES (3, '87101'), (5, '79601'), (1, '85901')");
$pdo->exec("INSERT INTO cluster_overrides (entity_id, forced_cluster_id) VALUES (9, 7)");
$pdo->exec("INSERT INTO user_places (user_id, level, scope_slug) VALUES (1, 'cluster', 'cluster-auto-albuquerque-2')");
$pdo->exec("INSERT INTO cluster_subgroups (cluster_id, name, status) VALUES (2, 'Nob Hill', 'accepted')");
// the CTO's Tier 4 (move 788): a guide town, a situation gap and a crawl job on a merged town (#3) and on a parked one (#5)
$pdo->exec("INSERT INTO anchors (cluster_id, slug, name) VALUES (3, 'old-town', 'Old Town'), (5, 'abilene', 'Abilene')");
$pdo->exec("INSERT INTO situation_gaps (need_key, cluster_id, status) VALUES ('urgent-care', 3, 'open'), ('urgent-care', 5, 'open')");
$pdo->exec("INSERT INTO crawl_jobs (cluster_id, group_label, status) VALUES (3, 'food', 'queued'), (5, 'food', 'queued')");
(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); $r->setAccessible(true); $r->setValue(null, true); })();   // SQLite has no SHOW COLUMNS

$n = fn (string $sql) => $pdo->query($sql)->fetchColumn();
$snap = fn () => [$pdo->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), $pdo->query('SELECT id, micro_cluster_id FROM entities ORDER BY id')->fetchAll(PDO::FETCH_NUM),
    $pdo->query('SELECT id, home_cluster_id FROM users ORDER BY id')->fetchAll(PDO::FETCH_NUM), $pdo->query('SELECT * FROM user_places')->fetchAll(PDO::FETCH_NUM), $pdo->query('SELECT * FROM cluster_subgroups')->fetchAll(PDO::FETCH_NUM),
    $pdo->query('SELECT * FROM cluster_overrides')->fetchAll(PDO::FETCH_NUM), $pdo->query('SELECT * FROM anchors')->fetchAll(PDO::FETCH_NUM),
    $pdo->query('SELECT * FROM situation_gaps')->fetchAll(PDO::FETCH_NUM), $pdo->query('SELECT * FROM crawl_jobs')->fetchAll(PDO::FETCH_NUM)];

// ---- the preview changes nothing
$before = $snap();
$p = PlaceCleanup::plan($pdo);
$t('the preview writes nothing', $snap() === $before);
$by = []; foreach ($p['moves'] as $m) $by[$m['id']] = $m;
$t('the duplicates mis-filed under the Ancient Borderlands merge into the Albuquerque town already in its zone (#4, one town)', ($by[2]['kind'] ?? '') === 'merge' && ($by[2]['into'] ?? 0) === 4 && ($by[3]['kind'] ?? '') === 'merge' && ($by[3]['into'] ?? 0) === 4 && $by[2]['to'] === 4, $p['moves']);
$t('Abilene (a hub county with no zone) is parked at Test Plains Hub, no town', ($by[5]['kind'] ?? '') === 'park' && str_contains($by[5]['to_label'], 'Test Plains Hub'), $by[5] ?? null);
$t('the town already in its zone and the person\'s Show Low are left alone', !isset($by[4]) && !isset($by[1]));
$held = array_column($p['held'], 'reason', 'id');
$t('held, each with its reason: a person\'s Kingman, Anchorage (an override points at it), ZIP 99999 (not in our data)', isset($held[6], $held[7], $held[8]) && str_contains($held[6], 'a person made') && str_contains($held[7], 'override') && str_contains($held[8], 'locations data') && count($held) === 3, $held);
$t('the counts: 2 merged, 1 parked, 3 held, 7 listings, and where to', $p['counts']['merge'] === 2 && $p['counts']['park'] === 1 && $p['counts']['move'] === 0 && $p['counts']['held'] === 3 && $p['counts']['listings'] === 7
    && ($p['counts']['to']['Albuquerque Metropolitan Core'] ?? 0) === 2, $p['counts']);
$t('the words say how many and where', str_contains(PlaceCleanup::words($p['counts']), '2 merged') && str_contains(PlaceCleanup::words($p['counts']), 'Albuquerque Metropolitan Core 2'), PlaceCleanup::words($p['counts']));

// ---- r2b: a merge whose two towns both have a guide town of the same name is never held: the preview says it folds it
$pdo->exec("INSERT INTO anchors (cluster_id, slug, name) VALUES (4, 'old-town-2', 'Old Town')");
$pc = PlaceCleanup::plan($pdo); $hc = array_column($pc['held'], 'reason', 'id'); $m3 = array_values(array_filter($pc['moves'], fn ($m) => $m['id'] === 3))[0] ?? [];
$t('a guide town both towns have ("Old Town") no longer holds the merge: it merges, and its preview says the guide town folds', !isset($hc[3]) && ($m3['kind'] ?? '') === 'merge'
    && str_contains($m3['why'] ?? '', 'guide town "Old Town"') && $pc['counts']['folds'] === 1 && $pc['hash'] !== $p['hash'], [$hc, $m3]);
$pdo->exec("DELETE FROM anchors WHERE id = 3");

// ---- a town mis-filed alone moves (no duplicate in its zone)
$pdo->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, source, confidence_score) VALUES (9, 1, 'cluster-auto-las-cruces', 'Las Cruces (auto-seeded, needs review)', '88001', '[\"88001\"]', 'automated_seed', 1)");
$p2 = PlaceCleanup::plan($pdo);
$m9 = array_values(array_filter($p2['moves'], fn ($m) => $m['id'] === 9))[0] ?? null;
$t('a lone mis-filed town in Ancient America\'s states but no zone\'s county is parked at Ancient America', $m9 !== null && $m9['kind'] === 'park' && str_contains($m9['to_label'], 'Ancient America'), $m9);
$pdo->exec('DELETE FROM micro_clusters WHERE id = 9');

// ---- apply: only the plan previewed, backed up first, a ledger row per move, never lost
$threw = '';
try { PlaceCleanup::apply($pdo, str_repeat('0', 40), 1, 'Test Admin'); } catch (InvalidArgumentException $x) { $threw = $x->getMessage(); }
$t('apply refuses a plan other than the one previewed, and writes nothing', str_contains($threw, 'changed since this preview') && $snap() === $before, $threw);
$r = PlaceCleanup::apply($pdo, $p['hash'], 1, 'Test Admin');
$t('apply runs and returns its run', $r['run'] === 1 && $r['counts']['merge'] === 2);
$t('the backup: every micro_clusters row as it was, kept with the run', count(json_decode((string) $n('SELECT backup FROM place_cleanup_runs WHERE id = 1'), true)) === 8);
$t('three ledger rows (2 merged, 1 parked), each with the town\'s whole row', (int) $n('SELECT COUNT(*) FROM place_cleanup_moves WHERE run_id = 1') === 3
    && json_decode((string) $n('SELECT before_json FROM place_cleanup_moves WHERE cluster_id = 5'), true)['row']['name'] === 'Abilene (auto-seeded, needs review)');
$t('one Albuquerque town left: #4, with all four ZIPs\' worth (87102, 87120, 87101)', (int) $n("SELECT COUNT(*) FROM micro_clusters WHERE name LIKE 'Albuquerque%'") === 1
    && json_decode((string) $n('SELECT associated_zips FROM micro_clusters WHERE id = 4'), true) == ['87102', '87120', '87101'], $n('SELECT associated_zips FROM micro_clusters WHERE id = 4'));
$t('its listings, the user home, the saved place and the sub-group went with it', (int) $n('SELECT COUNT(*) FROM entities WHERE micro_cluster_id = 4') === 6 && (int) $n('SELECT home_cluster_id FROM users WHERE id = 1') === 4
    && $n('SELECT scope_slug FROM user_places WHERE id = 1') === 'cluster-auto-albuquerque' && (int) $n('SELECT cluster_id FROM cluster_subgroups WHERE id = 1') === 4);
$t('the merged town\'s guide town, situation gap and crawl job now point at the kept town (#4)', (int) $n('SELECT cluster_id FROM anchors WHERE id = 1') === 4 && (int) $n('SELECT cluster_id FROM situation_gaps WHERE id = 1') === 4 && (int) $n('SELECT cluster_id FROM crawl_jobs WHERE id = 1') === 4);
$t('the parked town\'s are cleared (no town to point at)', $n('SELECT cluster_id FROM anchors WHERE id = 2') === null && $n('SELECT cluster_id FROM situation_gaps WHERE id = 2') === null && $n('SELECT cluster_id FROM crawl_jobs WHERE id = 2') === null);
$t('nothing points at a removed town', (int) $n('SELECT COUNT(*) FROM anchors WHERE cluster_id IN (2, 3, 5)') + (int) $n('SELECT COUNT(*) FROM situation_gaps WHERE cluster_id IN (2, 3, 5)') + (int) $n('SELECT COUNT(*) FROM crawl_jobs WHERE cluster_id IN (2, 3, 5)') === 0);
$t('Abilene\'s listings and user home sit at the hub (no town); the Ancient Borderlands no longer lists it', (int) $n('SELECT COUNT(*) FROM entities WHERE id IN (7, 8) AND micro_cluster_id IS NULL') === 2
    && $n('SELECT home_cluster_id FROM users WHERE id = 2') === null && (int) $n("SELECT COUNT(*) FROM micro_clusters WHERE geo_hub_id = 1 AND name LIKE 'Abilene%'") === 0);
$t('held towns and the rest untouched', (int) $n('SELECT COUNT(*) FROM micro_clusters WHERE id IN (1, 6, 7, 8)') === 4 && (int) $n('SELECT micro_cluster_id FROM entities WHERE id = 9') === 1);
$t('a second look finds nothing left to move', PlaceCleanup::plan($pdo)['moves'] === []);
$threw = '';
try { PlaceCleanup::apply($pdo, PlaceCleanup::plan($pdo)['hash'], 1, 'Test Admin'); } catch (InvalidArgumentException $x) { $threw = $x->getMessage(); }
$t('…and Apply says so', str_contains($threw, 'Nothing to re-place'), $threw);
$led = PlaceCleanup::ledger($pdo);
$t('the ledger lists the run with its moves', count($led) === 1 && count($led[0]['moves']) === 3 && $led[0]['by_name'] === 'Test Admin');

// ---- Undo puts everything back as it was, with the towns' own ids
$pdo->exec("INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES ('later', '87101', 4)");   // a person's later filing stands
$pdo->exec("UPDATE user_places SET scope_slug = 'show-low' WHERE id = 1");   // a person moved the saved place after the run
$note = PlaceCleanup::undo($pdo, 1, 'Test Admin');
$t('Undo leaves a saved place a person changed since, and says so', $n('SELECT scope_slug FROM user_places WHERE id = 1') === 'show-low' && str_contains($note, 'saved place #1'), $note);
$pdo->exec("UPDATE user_places SET scope_slug = 'cluster-auto-albuquerque-2' WHERE id = 1");   // back as it was, for the comparison below
$after = $snap();
$noTime = fn (array $s) => [array_map(fn ($r) => array_diff_key($r, ['updated_at' => 1]), $s[0])] + $s;   // Undo is itself a change: updated_at moves
$after[1] = array_values(array_filter($after[1], fn ($row) => (int) $row[0] !== 10));
$t('Undo: every town, listing, home, saved place, sub-group and override back as it was', $noTime($after) === $noTime($before), $note);
$t('…a listing filed after the run stays where it was put', (int) $n('SELECT micro_cluster_id FROM entities WHERE id = 10') === 4);
$t('…the run is marked undone and can\'t be undone twice', $n('SELECT undone_at FROM place_cleanup_runs WHERE id = 1') !== null && (function () use ($pdo) { try { PlaceCleanup::undo($pdo, 1, 'x'); return false; } catch (InvalidArgumentException) { return true; } })());
$t('…the undo says what it did', str_contains($note, '3 of 3 put back'), $note);

// ---- a moved town goes back too
$pdo->exec("UPDATE micro_clusters SET geo_hub_id = 4 WHERE id = 4");
$pdo->exec("DELETE FROM micro_clusters WHERE id IN (2, 3)"); $pdo->exec("UPDATE entities SET micro_cluster_id = 4 WHERE micro_cluster_id IN (2, 3)");
$pdo->exec("UPDATE micro_clusters SET geo_hub_id = 1 WHERE id = 4");   // now only one Albuquerque, mis-filed
$pm = PlaceCleanup::plan($pdo);
$mv = array_values(array_filter($pm['moves'], fn ($m) => $m['id'] === 4))[0] ?? null;
$t('a lone mis-filed Albuquerque moves to its zone (its name, ZIPs and listings stay)', $mv !== null && $mv['kind'] === 'move' && $mv['to'] === 4, $mv);
$r2 = PlaceCleanup::apply($pdo, $pm['hash'], 1, 'Test Admin');
$t('…moved', (int) $n('SELECT geo_hub_id FROM micro_clusters WHERE id = 4') === 4);
PlaceCleanup::undo($pdo, $r2['run'], 'Test Admin');
$t('…and Undo moves it back', (int) $n('SELECT geo_hub_id FROM micro_clusters WHERE id = 4') === 1);

// ---- r2b (Release & QA): a read that fails stops the run before it writes; only a missing table reads as empty
$pf = PlaceCleanup::plan($pdo);
$t('…a run is waiting (a merge or park needs the users read)', array_filter($pf['moves'], fn ($m) => $m['kind'] !== 'move') !== []);
$pdo->exec('ALTER TABLE users RENAME COLUMN home_cluster_id TO hc');   // a forced read error: SELECT … WHERE home_cluster_id fails
$before2 = $pdo->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$threw = '';
try { PlaceCleanup::apply($pdo, $pf['hash'], 1, 'Test Admin'); } catch (InvalidArgumentException $x) { $threw = $x->getMessage(); }
$t('a failed read stops the run with its reason, and nothing changes (no town removed, no ledger row)', str_contains($threw, 'Stopped before changing anything') && $pdo->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $before2
    && (int) $n('SELECT COUNT(*) FROM place_cleanup_runs WHERE undone_at IS NULL') === 0, $threw);
$pdo->exec('ALTER TABLE users RENAME COLUMN hc TO home_cluster_id');
$pdo->exec('DROP TABLE crawl_jobs');
$t('a table this site doesn\'t have still reads as empty (nothing to move)', PlaceCleanup::plan($pdo)['hash'] === $pf['hash']);

require __DIR__ . '/place-cleanup-folds.php';   // r2b: the folds, the content review task, and Undo of each (their own tables)

// ---- the hub coverage check
$cv = PlaceCoverage::count($pdo);
$t('coverage: counts every ZIP and county in our data', $cv['zips'] === 10 && $cv['counties'] === 6, $cv);
$t('…a county matched with or without "County", case and accents aside (Mohave County, DOÑA ANA County / Dona Ana)', ($cv['states']['AZ']['gap_zips'] ?? -1) === 0 && ($cv['states']['NM']['gap_zips'] ?? -1) === 0, $cv['states']);
$t('…the gaps by state: AK (Anchorage) and PR (a ZIP with no county)', ($cv['states']['AK']['gap_counties'] ?? 0) === 1 && ($cv['states']['PR']['gap_zips'] ?? 0) === 1 && $cv['no_county'] === 1 && $cv['gap_zips'] === 2 && $cv['gap_counties'] === 1 && !$cv['ok'], $cv);
$t('…in words', PlaceCoverage::words($cv) === '1 county and 2 ZIPs in our locations data are under no hub (no hub_counties row)', PlaceCoverage::words($cv));
$t('…most first, with examples', array_keys(PlaceCoverage::gaps($cv)) === ['AK', 'PR'] && PlaceCoverage::gaps($cv)['AK']['examples'] === ['Anchorage']);
$pdo->exec("INSERT INTO hub_counties (hub_number, state, county) VALUES (12, 'AK', 'Anchorage')"); $pdo->exec("UPDATE zip_coordinates SET county = 'Adjuntas' WHERE zip = '00601'"); $pdo->exec("INSERT INTO hub_counties (hub_number, state, county) VALUES (12, 'PR', 'Adjuntas')");
$t('…and 0 once every county has its hub', PlaceCoverage::count($pdo)['ok'] === true);

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
