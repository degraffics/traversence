<?php
// Support #326 r3d2a (planning Go with conditions, move 1095): a hub's zone snapshot adopted by code (ZoneSuggester::adopt) after its
// Privacy & 0066 Guard task is done (woken by SupportRun::afterDone → onTaskDone), never on a data gap or a failed look; one geo_hubs row per
// zone (role 'zone', zone_key), PlaceResolver on the snapshot (hub_counties only for the adopted zones, the nearest zone in the hub, never
// another hub), PlaceCleanup re-placing the towns (person-made ones too, by their anchor ZIP; a zone a person set held and flagged on one
// ticket), settle() marking it adopted, a later version with the same zones adopted by itself and one that adds or drops a zone waiting for
// its Guard task, redirects for a dropped zone checked first (chains collapsed, loops and dead targets refused), Undo (Access::can, greyed
// with its reason) undoing the cleanup's runs and the adoption together and holding the hub until Adopt again, a failed re-placing undoing
// both, the zone counts' cache forgotten, and the tables safe twice. r3d2a opens no Guard task, so on live adopt() changes nothing (proved
// first). SQLite stand-in for the live tables.
// php tools/place-tests/zone-adopt.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/ZoneSuggester.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/ZoneSuggester.php")) { fwrite(STDERR, "usage: php zone-adopt.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

final class SupportIntake { public static array $calls = []; public static function receive(string $source, array $payload, ?PDO $pdo = null): array { self::$calls[] = [$source, $payload]; return ['id' => 1]; } }
// r3d2b2 opens the Guard task by code (ZoneSuggester::openGuard, tested in zone-guard.php); here the support queue opens none, so the Guard rows
// below are put in by hand, as r3d2a's own tests did (each try is taken back and is one 'zone-task-failed-9' ticket, never a failed look)
final class SupportQueue { public static function addTask(PDO $pdo, int $id, string $task, string $action, string $agent, string $who, string $tz = ''): int { throw new RuntimeException('no task in this test'); } }
final class Dispatcher { public static array $woke = []; public static function wake(PDO $pdo, string $job): void { self::$woke[] = $job; } }
require_once "$app/lib/ZoneSuggester.php";
require_once "$app/lib/PlaceCleanup.php";
require_once "$app/lib/PlaceResolver.php";
require_once "$app/lib/PlaceScope.php";
(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); $r->setAccessible(true); $r->setValue(null, true); })();   // SQLite has no SHOW COLUMNS

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, description TEXT, hub_number INT, status TEXT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT, role TEXT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, primary_zip TEXT, micro_cluster_id INT NULL)',
    'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, home_cluster_id INT NULL, area_zip TEXT)',
    'CREATE TABLE cluster_overrides (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_id INT, forced_cluster_id INT)',
    'CREATE TABLE user_places (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, level TEXT, scope_slug TEXT)',
    'CREATE TABLE cluster_subgroups (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT, name TEXT, status TEXT)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, slug TEXT, name TEXT)',
    'CREATE TABLE situation_gaps (id INTEGER PRIMARY KEY AUTOINCREMENT, need_key TEXT, cluster_id INT NULL, status TEXT)',
    'CREATE TABLE crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, group_label TEXT, status TEXT)',
    'CREATE TABLE support_tasks (id INTEGER PRIMARY KEY, ticket_id INT, task TEXT, status TEXT)',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', '', 9, 'active'), (10, 'great-plains', 'Great Plains', '', 10, 'planned')");
// today's two drawn rows, themes since r3c (their names match app/data/zone-towns.php)
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', '', 'active', 1, 'theme'), (4, 9, 'albuquerque-metro', 'Albuquerque Metropolitan Core', '', 'planned', 4, 'theme'),
    (20, 10, 'plains', 'Plains', '', 'planned', 1, NULL)");
$db->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (9, 'AZ', 'Navajo', 1), (9, 'NM', 'Bernalillo', 4), (9, 'AZ', 'Apache', 1), (10, 'KS', 'Reno', NULL)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES
    ('85901', 'Show Low', 'AZ', 'Navajo', 34.25, -110.03, 11000), ('86025', 'Holbrook', 'AZ', 'Navajo', 34.90, -110.16, 5000),
    ('87102', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.65, 300000), ('87124', 'Rio Rancho', 'NM', 'Sandoval', 35.25, -106.67, 100000),
    ('87301', 'Gallup', 'NM', 'McKinley', 35.53, -108.74, 22000), ('85924', 'Concho', 'AZ', 'Apache', 34.47, -109.60, 500),
    ('67501', 'Hutchinson', 'KS', 'Reno', 38.06, -97.93, 40000)");
$db->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, source, confidence_score) VALUES
    (1, 1, 'cluster-auto-show-low', 'Show Low', '85901', '[]', 'automated_seed', 1), (2, 1, 'holbrook', 'Holbrook', '86025', '[]', 'manual', 1),
    (3, 4, 'cluster-auto-albuquerque', 'Albuquerque', '87102', '[]', 'automated_seed', 1), (4, 4, 'cluster-auto-rio-rancho', 'Rio Rancho', '87124', '[]', 'automated_seed', 1),
    (5, 1, 'gallup', 'Gallup', '87301', '[]', 'manual', 1)");
$db->exec("INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES ('Diner', '86025', 2), ('Inn', '87124', 4)");
$geo = fn () => $db->query('SELECT id, hub_id, slug, name, status, sort_order, role, zone_key FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$towns = fn () => $db->query('SELECT id, geo_hub_id, slug, name, primary_zip FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$zoneOf = function () use ($db) { $o = []; foreach ($db->query('SELECT id, geo_hub_id FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(int) $r['id']] = (int) $r['geo_hub_id']; return $o; };
$snapStatus = fn (int $v) => (string) $db->query('SELECT status FROM zone_snapshots WHERE hub_id = 9 AND version = ' . $v)->fetchColumn();
$A = 'hub_aa:geo_show_low_az'; $B = 'hub_aa:geo_albuquerque_nm'; $C = 'hub_aa:geo_gallup_nm';
$zone = fn (string $k, string $slug, string $name) => ['key' => $k, 'slug' => $slug, 'name' => $name, 'name_step' => 'curate', 'nations' => []];
$snap = function (int $v, array $zones, array $members, array $unplaced = []) use ($db): int {
    $db->prepare("INSERT INTO zone_snapshots (hub_id, version, status, method, params, zones, counts, seen, made_at, made_by) VALUES (9, ?, 'suggested', 'r3b-1', '{}', ?, '{}', 'x', ?, 'test')")
        ->execute([$v, json_encode(['zones' => $zones, 'unplaced' => $unplaced]), gmdate('Y-m-d H:i:s')]);
    $id = (int) $db->lastInsertId();
    $ins = $db->prepare("INSERT INTO zone_members (snapshot_id, zone_key, cluster_id, cluster_name, why) VALUES (?, ?, ?, '', 'test')");
    foreach ($members as $k => $ids) foreach ($ids as $c) $ins->execute([$id, $k, $c]);
    return $id;
};
$run = function () use ($db) { PlaceResolver::reset(); return PlaceCleanup::auto($db, 'test'); };

// ---- the tables (R34): made by the code, safe twice
ZoneSuggester::ensureAdoption($db); ZoneSuggester::reset(); ZoneSuggester::ensureAdoption($db);
$cols = array_column($db->query('PRAGMA table_info(geo_hubs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$idx = array_column($db->query('PRAGMA index_list(geo_redirects)')->fetchAll(PDO::FETCH_ASSOC), 'unique', 'name');
$t('ensureAdoption() makes the adoption tables and columns, safe twice', $db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('zone_adoptions', 'zone_holds', 'zone_guard', 'geo_redirects')")->fetchColumn() == 4
    && in_array('zone_key', $cols, true) && count(array_keys($cols, 'role', true)) === 1, $cols);
$t('…geo_hubs.zone_key is indexed and geo_redirects.old_path is UNIQUE (move 1095 (10))', ($idx['geo_redirects_old_path'] ?? null) == 1
    && in_array('geo_hubs_zone_key', array_column($db->query('PRAGMA index_list(geo_hubs)')->fetchAll(PDO::FETCH_ASSOC), 'name'), true), $idx);
$lib = (string) file_get_contents("$app/lib/ZoneSuggester.php");
$t('…the MySQL path is guarded by information_schema (COLUMNS and STATISTICS), no IF NOT EXISTS inside ALTER, no DELIMITER', str_contains($lib, 'information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?')
    && !preg_match('/ALTER TABLE[^;]*IF NOT EXISTS|DELIMITER/', $lib));

$s1 = $snap(1, [$zone($A, 'show-low-az', 'Show Low area'), $zone($B, 'albuquerque-nm', 'Albuquerque area')], [$A => [1, 2], $B => [3, 4, 5]]);
$geo0 = $geo(); $towns0 = $towns();

// ---- r3d2a on live: no Guard task opened, so nothing is adopted (move 1095 (8))
$r = ZoneSuggester::adopt($db);
$t('no Guard task: adopt() is a no-op (no row, no town, no snapshot changed), and says why', $geo() === $geo0 && $towns() === $towns0 && $snapStatus(1) === 'suggested'
    && str_contains($r[9]['note'], 'waits for its Privacy & 0066 Guard task'), $r);
PlaceResolver::reset();
$t('…PlaceResolver still reads zone-towns.php (Show Low is in the Borderlands)', PlaceResolver::zoneFor($db, '85901')['geo_hub_id'] === 1 && PlaceResolver::adopted($db) === []);
$t('…and the tick script runs adopt() before the cleanup and settle() after it', (bool) preg_match('/ZoneSuggester::adopt\(.*PlaceCleanup::auto\(.*ZoneSuggester::settle\(/s', (string) file_get_contents("$app/scripts/place_coverage_tick.php")));

// ---- the Guard task done wakes the job (R38)
$db->exec("INSERT INTO support_tasks VALUES (77, 326, 'Privacy & 0066 Guard: zone names and slugs, version 1', 'Open')");
$db->exec("INSERT INTO zone_guard (snapshot_id, task_id, opened_at) VALUES ($s1, 77, '2026-12-31 00:00:00')");
$t('a Guard task not done yet: still nothing adopted', ZoneSuggester::adopt($db)[9]['adopted'] === 0 && $geo() === $geo0);
Dispatcher::$woke = [];
ZoneSuggester::onTaskDone($db, 76);
$t('another task done: nothing marked, no wake', Dispatcher::$woke === [] && $db->query("SELECT done_at FROM zone_guard WHERE snapshot_id = $s1")->fetchColumn() === null);
$db->exec("UPDATE support_tasks SET status = 'Done' WHERE id = 77");
ZoneSuggester::onTaskDone($db, 77);
$t('its Guard task done: marked, and the places job woken at once (PlaceCleanup::changed → Dispatcher::wake)', Dispatcher::$woke === ['place_coverage_tick'] && $db->query("SELECT done_at FROM zone_guard WHERE snapshot_id = $s1")->fetchColumn() !== null, Dispatcher::$woke);
$t('…SupportRun::afterDone calls the hook', (bool) preg_match('/function afterDone\b[^}]*afterZoneGuard\(/s', (string) file_get_contents("$app/lib/SupportRun.php")) && str_contains((string) file_get_contents("$app/lib/SupportRun.php"), 'ZoneSuggester::onTaskDone($pdo, $doneId)'));

// ---- never on a data gap or a failed look
$db->prepare('UPDATE zone_snapshots SET zones = ? WHERE id = ?')->execute([json_encode(['zones' => [$zone($A, 'show-low-az', 'Show Low area'), $zone($B, 'albuquerque-nm', 'Albuquerque area')], 'unplaced' => [['id' => 9, 'name' => 'Nowhere']]]), $s1]);
$r = ZoneSuggester::adopt($db);
$t('a snapshot that left a town out (a data gap) is not adopted', $r[9]['adopted'] === 0 && str_contains($r[9]['note'], 'data gap') && $geo() === $geo0, $r);
$db->prepare('UPDATE zone_snapshots SET zones = ? WHERE id = ?')->execute([json_encode(['zones' => [$zone($A, 'show-low-az', 'Show Low area'), $zone($B, 'albuquerque-nm', 'Albuquerque area')], 'unplaced' => []]), $s1]);
PageCache::put($db, 'zones:look:9', 3600, ['at' => time(), 'why' => '', 'error' => 'boom']);
$r = ZoneSuggester::adopt($db);
$t('…nor one whose last suggestion failed', $r[9]['adopted'] === 0 && str_contains($r[9]['note'], 'failed: boom') && $geo() === $geo0, $r);
PageCache::put($db, 'zones:look:9', 3600, ['at' => time(), 'why' => '', 'error' => '']);

// ---- adoption
PageCache::put($db, 'place:zonecounts:9:abc', 3600, [['sentinel' => 1]]);
$r = ZoneSuggester::adopt($db);
$z = []; foreach ($geo() as $g) if ($g['zone_key'] !== null) $z[$g['zone_key']] = $g;
$t('adopted: one geo_hubs row per zone (role zone, its key, slug and working name, the hub\'s support)', $r[9]['adopted'] === 1 && count($z) === 2
    && $z[$A]['slug'] === 'show-low-az' && $z[$A]['role'] === 'zone' && $z[$A]['status'] === 'active' && $z[$B]['name'] === 'Albuquerque area' && $z[$B]['hub_id'] == 9, [$r, $z]);
$t('…the snapshot is adopting, ledgered with a copy of the rows first', $snapStatus(1) === 'adopting' && (int) $db->query("SELECT COUNT(*) FROM zone_adoptions WHERE status = 'adopting'")->fetchColumn() === 1);
$t('…the zone counts\' cache is forgotten (move 1095 (9))', PageCache::get($db, 'place:zonecounts:9:abc') === null);
$t('…the 15\'s rows are untouched (themes keep their pages)', array_slice($geo(), 0, 2) === array_slice($geo0, 0, 2));
$n = count($geo());
$r2 = ZoneSuggester::adopt($db);
$t('adopt() again: safe twice (no second row, it says why)', count($geo()) === $n && $r2[9]['adopted'] === 0 && str_contains($r2[9]['note'], 'adopting'), $r2);
PlaceResolver::reset();
$t('PlaceResolver reads the snapshot: Show Low\'s ZIP is in the Show Low zone', PlaceResolver::zoneFor($db, '85901')['geo_hub_id'] === (int) $z[$A]['id']);
$c = PlaceResolver::zoneFor($db, '85924');
$t('…a ZIP in no zone\'s county whose hub_counties row names a theme: the nearest adopted zone in its hub (move 1095 (6))', $c['geo_hub_id'] === (int) $z[$A]['id'] && str_contains($c['why'], 'nearest'), $c);
$k = PlaceResolver::zoneFor($db, '67501');
$t('…a ZIP of another hub stays in its hub (never an Ancient America zone)', $k['level'] === 'hub' && $k['hub_id'] === 10, $k);
$t('…and no town waits for a regions.md zone not drawn', PlaceResolver::undrawnZone($db, '87301') === null);

// ---- the cleanup re-places the towns; settle()
$db->exec("INSERT INTO place_zone_choices (cluster_id, geo_hub_id, at) VALUES (5, 1, '2026-12-01 00:00:00')");   // a person set Gallup's zone (the Borderlands)
SupportIntake::$calls = [];
$a1 = $run();
$o = $zoneOf();
$t('the cleanup moves the auto-seeded towns to their zones', $o[1] === (int) $z[$A]['id'] && $o[3] === (int) $z[$B]['id'] && $o[4] === (int) $z[$B]['id'], [$o, $a1]);
$hb = $db->query('SELECT id, slug, name, primary_zip FROM micro_clusters WHERE id = 2')->fetch(PDO::FETCH_ASSOC);
$t('…a person-made town too, by its anchor ZIP, keeping its id, name, slug and anchor (move 1095 (1))', $o[2] === (int) $z[$A]['id'] && $hb === ['id' => 2, 'slug' => 'holbrook', 'name' => 'Holbrook', 'primary_zip' => '86025'], $hb);
$flag = array_values(array_filter(SupportIntake::$calls, fn ($x) => ($x[1]['id'] ?? '') === 'place-cleanup-person-zone'));
$t('…a town whose zone a person set, which the adopted zones don\'t hold, stays and is flagged on one ticket', $o[5] === 1 && count($flag) === 1 && str_contains($flag[0][1]['detail'], 'Gallup (#5'), SupportIntake::$calls);
$st = ZoneSuggester::settle($db);
$t('settle(): adopted once nothing is left to move', $snapStatus(1) === 'adopted' && str_contains($st[9] ?? '', 'version 1 adopted'), $st);

// ---- a later version with the same zones: adopted by itself (b)
$s2 = $snap(2, [$zone($A, 'show-low-az', 'Show Low area'), $zone($B, 'albuquerque-nm', 'Albuquerque area')], [$A => [1, 2, 4], $B => [3, 5]]);
$r = ZoneSuggester::adopt($db);
$t('a later version with the same zones (only towns differ) is adopted with no new Guard task; the rows are reused', $r[9]['adopted'] === 2 && $snapStatus(1) === 'superseded' && count($geo()) === $n, [$r, $geo()]);
$run(); ZoneSuggester::settle($db);
$t('…and Rio Rancho moves with it', $zoneOf()[4] === (int) $z[$A]['id'] && $snapStatus(2) === 'adopted');

// ---- a version that drops a zone: its Guard task first, then a redirect (chains collapsed)
$s3 = $snap(3, [$zone($B, 'albuquerque-nm', 'Albuquerque area'), $zone($C, 'gallup-nm', 'Gallup area')], [$B => [1, 2, 3, 4], $C => [5]]);
$r = ZoneSuggester::adopt($db);
$t('a version that adds or drops a zone waits for its own Guard task (move 1095 (5))', $r[9]['adopted'] === 0 && str_contains($r[9]['note'], 'Guard') && $snapStatus(3) === 'suggested', $r);
// a redirect the adopted version (2) holds, into a zone version 3 drops: version 3 collapses it (the CTO's move 1105 reproduced this)
$db->exec("INSERT INTO geo_redirects (old_path, new_path, snapshot_id, made_at) VALUES ('/hub/?geo=old-x', '/hub/?geo=show-low-az', $s2, '2026-12-01'), ('/hub/?geo=show-low-az', '/hub/?geo=gone', $s2, '2026-12-01')");
$db->exec("UPDATE geo_redirects SET retired_at = '2026-12-02' WHERE old_path = '/hub/?geo=show-low-az'");   // a retired row for a path version 3 redirects again: reused, then put back
$redir = fn () => $db->query('SELECT * FROM geo_redirects ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$redirBefore = $redir();
$db->exec("INSERT INTO support_tasks VALUES (78, 326, 'Guard v3', 'Done')");
$db->exec("INSERT INTO zone_guard (snapshot_id, task_id, opened_at, done_at) VALUES ($s3, 78, '2026-12-31', '2026-12-31')");
$r = ZoneSuggester::adopt($db);
$gA = $db->query("SELECT status FROM geo_hubs WHERE zone_key = '$A'")->fetchColumn();
$t('its Guard task done: adopted; the dropped zone is retired (kept, slug and all), a new one made', $r[9]['adopted'] === 3 && $gA === 'retired' && (int) $db->query("SELECT COUNT(*) FROM geo_hubs WHERE zone_key = '$C'")->fetchColumn() === 1, $r);
$t('…its address 301s to the zone that took most of its towns', ZoneSuggester::redirectFor($db, '/hub/?geo=show-low-az') === '/hub/?geo=albuquerque-nm');
$t('…and a redirect that led to it now leads there in one step (A→B→C becomes A→C)', ZoneSuggester::redirectFor($db, '/hub/?geo=old-x') === '/hub/?geo=albuquerque-nm');
$run(); ZoneSuggester::settle($db);
$t('…the towns follow (Show Low and Holbrook to Albuquerque\'s zone)', $zoneOf()[1] === (int) $z[$B]['id'] && $zoneOf()[2] === (int) $z[$B]['id'] && $snapStatus(3) === 'adopted');
$hubSrc = (string) file_get_contents("$root/website/hub/index.php");
$t('the hub page answers a retired address with a 301 before it looks the place up', (bool) preg_match('/ZoneSuggester::redirectFor\(\$pdo, \'\/hub\/\?geo=\'.*header\(\'Location: \' \. \$to, true, 301\).*Guides::fromQuery/s', $hubSrc));

// ---- the redirects check refuses loops and dead targets (move 1095 (4))
$loop = ['/hub/?geo=albuquerque-nm' => '/hub/?geo=old-x'];
$dead = ['/hub/?geo=gallup-nm' => '/hub/?geo=no-such-zone'];
$self = ['/hub/?geo=x' => '/hub/?geo=x'];
$ok = ['/hub/?geo=y' => '/hub/?hub=ancient-america'];
$t('the redirects check refuses a loop, a target that is not a page and a path to itself; passes one to the hub', str_contains(ZoneSuggester::redirectsCheck($db, $loop), 'loop')
    && str_contains(ZoneSuggester::redirectsCheck($db, $dead), 'not a page') && str_contains(ZoneSuggester::redirectsCheck($db, $self), 'itself') && ZoneSuggester::redirectsCheck($db, $ok) === '');
$x = ['/hub/?geo=z' => '/hub/?geo=show-low-az'];
$t('…a redirect to a retired zone is collapsed to where that zone went', ZoneSuggester::redirectsCheck($db, $x) === '' && $x === ['/hub/?geo=z' => '/hub/?geo=albuquerque-nm'], $x);
$db->exec("UPDATE geo_hubs SET status = 'retired' WHERE slug = 'plains'");
$y = ['/hub/?geo=z' => '/hub/?geo=plains'];
$t('…and a retired zone nothing redirects is not a page to redirect to', str_contains(ZoneSuggester::redirectsCheck($db, $y), 'not a page'));
$db->exec("UPDATE geo_hubs SET status = 'planned' WHERE slug = 'plains'");

// ---- Undo: Access::can, greyed with its reason (R14); the cleanup's runs and the adoption undone together; the hub held (move 1095 (2))
$refused = '';
try { ZoneSuggester::undo($db, 9, 'test', [false, 'Only the IT Manager\'s lane can undo an adoption.']); } catch (InvalidArgumentException $e) { $refused = $e->getMessage(); }
$t('Undo refused without Access, with its reason (the button greyed with it)', $refused === 'Only the IT Manager\'s lane can undo an adoption.', $refused);
$before3 = $zoneOf();
$u = ZoneSuggester::undo($db, 9, 'test', [true, '']);
PlaceResolver::reset();
$t('Undo: the cleanup\'s runs since the adoption are undone (the towns back where version 2 put them)', $zoneOf()[1] === (int) $z[$A]['id'] && $zoneOf()[2] === (int) $z[$A]['id'] && $zoneOf() !== $before3, [$u, $zoneOf()]);
$t('…the zone it made is retired, never deleted; the one it retired is back', $db->query("SELECT status FROM geo_hubs WHERE zone_key = '$C'")->fetchColumn() === 'retired' && $db->query("SELECT status FROM geo_hubs WHERE zone_key = '$A'")->fetchColumn() === 'active');
$t('…its redirects are retired (move 1095 (4)); the one version 2 made leads where it led again', ZoneSuggester::redirectFor($db, '/hub/?geo=show-low-az') === null && ZoneSuggester::redirectFor($db, '/hub/?geo=old-x') === '/hub/?geo=show-low-az');
$after = $redir(); $kept = array_values(array_filter($after, fn ($r) => in_array($r['id'], array_column($redirBefore, 'id'), true)));
$t('…every redirect that was there before version 3 is exactly as it was (a collapsed chain and a reused row put back; the CTO\'s move 1105)', $kept === $redirBefore
    && !array_filter($after, fn ($r) => !in_array($r['id'], array_column($redirBefore, 'id'), true) && $r['retired_at'] === null), [$redirBefore, $after]);
$t('…and no redirect leads to a retired zone', !array_filter($after, fn ($r) => $r['retired_at'] === null && preg_match('#geo=([a-z0-9-]+)$#', $r['new_path'], $m) && $db->query("SELECT status FROM geo_hubs WHERE slug = '" . $m[1] . "'")->fetchColumn() === 'retired'), $after);
$t('…version 3 undone, version 2 the geography again, the hub held', $snapStatus(3) === 'undone' && $snapStatus(2) === 'adopted' && ZoneSuggester::hold($db, 9) !== null);
$s4 = $snap(4, [$zone($A, 'show-low-az', 'Show Low area'), $zone($B, 'albuquerque-nm', 'Albuquerque area')], [$A => [1, 2], $B => [3, 4, 5]]);
$r = ZoneSuggester::adopt($db);
$t('held: no snapshot of the hub is adopted, a newer one included, until Adopt again', $r[9]['adopted'] === 0 && str_contains($r[9]['note'], 'held since its Undo') && $snapStatus(4) === 'suggested', $r);
$refused = '';
try { ZoneSuggester::adoptAgain($db, 9, 'test', [false, 'No access.']); } catch (InvalidArgumentException $e) { $refused = $e->getMessage(); }
$t('Adopt again refused without Access, with its reason', $refused === 'No access.' && ZoneSuggester::hold($db, 9) !== null);
ZoneSuggester::adoptAgain($db, 9, 'test', [true, '']);
$r = ZoneSuggester::adopt($db);
$t('Adopt again: the hold is cleared and the newest version is adopted (the same zones as version 2)', ZoneSuggester::hold($db, 9) === null && $r[9]['adopted'] === 4 && $snapStatus(4) === 'adopting', $r);

// ---- a failed re-placing undoes the adoption and its runs together, with one ticket (move 1095 (3))
$db->prepare("UPDATE place_cleanup_state SET v = ? WHERE k = 'look'")->execute([json_encode(['at' => time() + 5, 'error' => 'the disk is full', 'note' => 'x'])]);
SupportIntake::$calls = [];
$st = ZoneSuggester::settle($db);
$tk = array_values(array_filter(SupportIntake::$calls, fn ($x) => ($x[1]['id'] ?? '') === 'zone-adopt-failed-9'));
$t('a failed cleanup after adoption: version 4 undone with its runs, version 2 the geography again, one ticket, the hub not held', $snapStatus(4) === 'undone' && $snapStatus(2) === 'adopted' && count($tk) === 1
    && ZoneSuggester::hold($db, 9) === null && str_contains($st[9] ?? '', 'undone'), [$st, SupportIntake::$calls]);

// ---- the zone counts are cached per hub and filter (the CTO's move 1088)
PageCache::put($db, 'place:zonecounts:9:' . sha1('1=1'), 3600, [['id' => 1, 'n' => 99]]);
$t('PlaceScope::zoneCounts reads its cache (an hour, per hub and filter)', PlaceScope::zoneCounts($db, 9, '1=1') === [['id' => 1, 'n' => 99]]);
$src = (string) file_get_contents("$app/lib/Themes.php") . (string) file_get_contents("$app/lib/PlaceCleanup.php");
$t('…forgotten by Themes\' Seed and Undo and by a cleanup run, as by adoption and its Undo', substr_count($src, "'place:zonecounts:'") >= 2);

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
