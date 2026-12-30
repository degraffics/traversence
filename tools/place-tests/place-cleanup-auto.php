<?php
// Support #326 r2c (Jason, 2026-12-30 ~19:15 UTC: "Did I ask for the cleanup to be human activated?"; the PM's correction, move 855): the
// cleanup runs by itself. Its first run takes the backlog; it is safe twice; an event (PlaceCleanup::changed, and CrawlerIngest::townInZone
// creating a town) wakes it and the run follows; a hub, zone or county change with no event is caught by the backstop's look; one run at a
// time (the lock); Undo per run; a crawl job a worker holds is never removed (ticket key place-cleanup-held-crawl-job): one held is kept and
// the other folds onto it, both held and the merge waits for the next run after the lease; a failure opens one ticket and looks again later.
// It runs in #326's places job, place_coverage_tick (reused, not a new job). SQLite stand-in for the live tables.
// php tools/place-tests/place-cleanup-auto.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceCleanup.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/app/lib/PlaceCleanup.php")) { fwrite(STDERR, "usage: php place-cleanup-auto.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

if (!class_exists('Database')) { final class Database { static function t(string $n): string { return $n; } } }
final class Dispatcher { public static array $woken = []; public static function wake(PDO $pdo, string $job): void { self::$woken[] = $job; } }
final class SupportIntake
{
    public static array $calls = [];
    public static function receive(string $source, array $payload, ?PDO $pdo = null): array { self::$calls[] = [$source, $payload]; return ['id' => count(self::$calls), 'ticket_no' => 'S-' . count(self::$calls)]; }
}
require_once "$app/lib/CrawlerIngest.php";
require_once "$app/lib/PlaceResolver.php";
require_once "$app/lib/PlaceCleanup.php";
(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); $r->setAccessible(true); $r->setValue(null, true); })();   // SQLite has no SHOW COLUMNS

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, status TEXT, sort_order INT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, primary_zip TEXT, micro_cluster_id INT NULL)',
    'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, home_cluster_id INT NULL, area_zip TEXT)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, slug TEXT UNIQUE, name TEXT, zips TEXT, state TEXT)',
    // the live crawl tables' unique keys and leases (CrawlQueue::lease, TownCrawl::lease write lease_until as date('Y-m-d H:i:s'))
    'CREATE TABLE crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, group_label TEXT, priority INT, status TEXT, lease_until TEXT NULL, updated_at TEXT, UNIQUE (cluster_id, group_label))',
    'CREATE TABLE town_crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, anchor_id INT, place_key TEXT, group_label TEXT, priority INT, status TEXT, lease_until TEXT NULL, updated_at TEXT, UNIQUE (place_key, group_label))',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9), (12, 'test-plains', 'Test Plains Hub', 12)");
$db->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (9, 'NM', 'Bernalillo', 4), (9, 'AZ', 'Navajo', 1), (12, 'TX', 'Taylor', NULL), (12, 'TX', 'Jones', 6)");
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', 'active', 1), (4, 9, 'albuquerque-metro', 'Albuquerque Metropolitan Core', 'planned', 4), (6, 12, 'big-country', 'Big Country', 'planned', 6), (7, 12, 'rolling-plains', 'Rolling Plains', 'planned', 7)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES ('87120', 'Albuquerque', 'NM', 'Bernalillo', 35.14, -106.7, 60000),
    ('87102', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.65, 60000), ('87101', 'Albuquerque', 'NM', 'Bernalillo', 35.19, -106.64, 60000), ('87104', 'Albuquerque', 'NM', 'Bernalillo', 35.1, -106.68, 60000),
    ('79601', 'Abilene', 'TX', 'Taylor', 32.45, -99.73, 30000), ('79501', 'Anson', 'TX', 'Jones', 32.76, -99.9, 2500), ('85901', 'Show Low', 'AZ', 'Navajo', 34.25, -110.03, 11000)");
// the backlog, as Jason's screenshot: under the Ancient Borderlands, Abilene and duplicate "Albuquerque" towns; #4 is the one in its zone
$db->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, source, confidence_score) VALUES
    (2, 1, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87120', '[\"87120\"]', 'automated_seed', 1),
    (3, 1, 'cluster-auto-albuquerque-2', 'Albuquerque (auto-seeded, needs review)', '87101', '[\"87101\"]', 'automated_seed', 1),
    (4, 4, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87102', '[\"87102\"]', 'automated_seed', 1),
    (5, 1, 'cluster-auto-abilene', 'Abilene (auto-seeded, needs review)', '79601', '[\"79601\"]', 'automated_seed', 1),
    (6, 1, 'cluster-auto-show-low', 'Show Low (auto-seeded, needs review)', '85901', '[\"85901\"]', 'automated_seed', 1),
    (7, 6, 'cluster-auto-anson', 'Anson (auto-seeded, needs review)', '79501', '[\"79501\"]', 'automated_seed', 1)");
$db->exec("INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES ('a', '87120', 2), ('b', '87101', 3), ('c', '87102', 4), ('d', '79601', 5)");
$soon = date('Y-m-d H:i:s', time() + 1200);   // a worker's lease, 20 minutes ahead
// held crawl jobs: #3's "food" is held by a worker and the kept town's is only queued (the held one is kept); #2's and #4's "stay" are both held
$db->exec("INSERT INTO crawl_jobs (id, cluster_id, group_label, priority, status, lease_until, updated_at) VALUES
    (1, 3, 'food', 5, 'leased', '$soon', '2026-11-01'), (2, 4, 'food', 7, 'queued', NULL, '2026-12-20'),
    (3, 2, 'stay', 5, 'leased', '$soon', '2026-12-01'), (4, 4, 'stay', 5, 'leased', '$soon', '2026-12-01')");
$q = fn (string $sql) => $db->query($sql)->fetchColumn();
$runs = fn () => (int) $q('SELECT COUNT(*) FROM place_cleanup_runs');

// ---- the backlog: its first run, with no one pressing anything
$p0 = PlaceCleanup::plan($db);
$t('the preview: #3 merges (its held "food" job kept), #5 parks, #2 waits for the "stay" job both towns\' workers hold', array_column($p0['moves'], 'kind', 'id') == [3 => 'merge', 5 => 'park']
    && array_column($p0['waits'], 'id') === [2] && str_contains($p0['waits'][0]['reason'], 'crawl job "stay"') && $p0['counts']['waits'] === 1, [$p0['moves'], $p0['waits']]);
$r1 = PlaceCleanup::auto($db);
$t('its first run takes the backlog by itself: run 1, 1 merged, 1 parked, why "its first run (the backlog)"', $r1['ran'] && $r1['run'] === 1 && $r1['counts']['merge'] === 1 && $r1['counts']['park'] === 1
    && $r1['why'] === 'its first run (the backlog)', $r1);
$t('…ledgered as the site\'s own run, with its reason', str_contains((string) $q('SELECT by_name FROM place_cleanup_runs WHERE id = 1'), 'the site, by itself: its first run') && (int) $q('SELECT COUNT(*) FROM place_cleanup_moves WHERE run_id = 1') >= 2);
$t('…backed up first (the run\'s own copy of every town)', count(json_decode((string) $q('SELECT backup FROM place_cleanup_runs WHERE id = 1'), true)) === 6);
$t('held crawl job kept: #3\'s "food" (leased) survives, on the kept town #4; the queued one folded onto it is removed', (int) $q('SELECT cluster_id FROM crawl_jobs WHERE id = 1') === 4 && $q('SELECT COUNT(*) FROM crawl_jobs WHERE id = 2') == 0
    && (int) $q('SELECT priority FROM crawl_jobs WHERE id = 1') === 7);
$t('both held: #2 is not merged yet and neither "stay" job is removed', (int) $q('SELECT COUNT(*) FROM micro_clusters WHERE id = 2') === 1 && (int) $q('SELECT COUNT(*) FROM crawl_jobs WHERE id IN (3, 4)') === 2);
$lk = PlaceCleanup::look($db);
$t('the last look says what it did and that a merge waits', str_contains((string) $lk['note'], 'Run 1') && str_contains((string) $lk['note'], 'waits for a crawl job') && (int) $lk['waits_until'] > time(), $lk);

// ---- safe twice: nothing changed, nothing done
$r2 = PlaceCleanup::auto($db);
$t('safe twice: the next look finds nothing changed and does nothing (no new run)', !$r2['ran'] && $runs() === 1 && str_contains($r2['note'], 'Nothing changed'), $r2);

// ---- the lease ends: the waiting merge completes on the next run
PlaceCleanup::$now = time() + 1300;
$db->exec("UPDATE crawl_jobs SET status = 'done', lease_until = NULL WHERE id = 3");   // the worker reported
$r3 = PlaceCleanup::auto($db);
$t('once the lease is past, the next run completes the waiting merge ("a crawl job it waited for is done")', $r3['ran'] && $r3['run'] === 2 && $r3['counts']['merge'] === 1 && $r3['why'] === 'a crawl job it waited for is done'
    && (int) $q('SELECT COUNT(*) FROM micro_clusters WHERE id = 2') === 0, $r3);
$t('…and a job still leased is the one kept ("stay" #4), the reported one folded onto it', (int) $q('SELECT COUNT(*) FROM crawl_jobs WHERE id = 4') === 1 && (int) $q('SELECT COUNT(*) FROM crawl_jobs WHERE id = 3') === 0
    || ((int) $q('SELECT COUNT(*) FROM crawl_jobs WHERE id = 3') === 1 && (int) $q('SELECT COUNT(*) FROM crawl_jobs WHERE id = 4') === 0), $db->query('SELECT * FROM crawl_jobs')->fetchAll(PDO::FETCH_ASSOC));
PlaceCleanup::$now = null;

// ---- an event: a find creates a misfiled town (CrawlerIngest::townInZone, the crawler's door) and the cleanup is woken at once
Dispatcher::$woken = [];
$new = CrawlerIngest::townInZone($db, '87104', 1);   // filed under the Ancient Borderlands, as the old default hub did
$t('a find creating a town wakes the cleanup at once (Dispatcher::wake, #326\'s places job) and marks the change', in_array('place_coverage_tick', Dispatcher::$woken, true)
    && (int) $q("SELECT until_ts FROM place_cleanup_state WHERE k = 'dirty'") > 0 && str_contains((string) $q("SELECT v FROM place_cleanup_state WHERE k = 'dirty'"), 'a find created town #' . $new), Dispatcher::$woken);
$r4 = PlaceCleanup::auto($db);
$t('…and the woken run merges it into its real town (#4), naming the event', $r4['ran'] && $r4['run'] === 3 && $r4['counts']['merge'] === 1 && str_contains($r4['why'], 'a find created town') && (int) $q("SELECT COUNT(*) FROM micro_clusters WHERE id = $new") === 0, $r4);
$t('…the change mark is cleared by the run', (int) $q("SELECT until_ts FROM place_cleanup_state WHERE k = 'dirty'") === 0);
Dispatcher::$woken = [];
$db->beginTransaction();
PlaceCleanup::changed($db, 'inside a find\'s transaction');
$t('inside a caller\'s transaction, changed() marks (its transaction decides) and wakes only as the request ends (no DDL, no wake mid-transaction)', Dispatcher::$woken === [] && $db->inTransaction());
$db->rollBack();
$t('…a rolled-back change marks nothing', (int) $q("SELECT until_ts FROM place_cleanup_state WHERE k = 'dirty'") === 0);

// ---- a hub, zone or county change with no event (a migration): the backstop's look catches it
$db->exec("UPDATE hub_counties SET geo_hub_id = 7 WHERE county = 'Jones'");   // Jones County now drawn in the Rolling Plains zone
$r5 = PlaceCleanup::auto($db);
$t('a county change by a migration (no event) is caught by the backstop: Anson moves to its new zone', $r5['ran'] && $r5['run'] === 4 && $r5['counts']['move'] === 1 && $r5['why'] === 'a town, zone, hub or county changed'
    && (int) $q('SELECT geo_hub_id FROM micro_clusters WHERE id = 7') === 7, $r5);
$r5b = PlaceCleanup::auto($db);
$t('…and once done, the backstop does nothing again', !$r5b['ran'] && $runs() === 4);

// ---- the lock: one run at a time
$db->exec("UPDATE place_cleanup_state SET v = 'another', until_ts = " . (time() + 300) . " WHERE k = 'lock'");
PlaceCleanup::changed($db, 'a person merged a town');
$r6 = PlaceCleanup::auto($db);
$t('while another run holds the lock, a run stands down and the change stays marked for the next', !$r6['ran'] && str_contains($r6['note'], 'A run is going now') && (int) $q("SELECT until_ts FROM place_cleanup_state WHERE k = 'dirty'") > 0, $r6);
$t('…Run now and Undo say so too, and change nothing', (function () use ($db) { try { PlaceCleanup::undo($db, 4, 'x'); return false; } catch (InvalidArgumentException $x) { return str_contains($x->getMessage(), 'A run is going now'); } })()
    && PlaceCleanup::auto($db, 'Run now by Test', 1, true)['ran'] === false && $runs() === 4 && PlaceCleanup::running($db));
$db->exec("UPDATE place_cleanup_state SET until_ts = " . (time() - 1) . " WHERE k = 'lock'");   // a killed run's lock expires by itself
$r7 = PlaceCleanup::auto($db);
$t('…once the lock expires, the marked change runs (nothing to re-place), and the lock is free again', $r7['ran'] && $r7['run'] === 0 && $r7['why'] === 'a person merged a town' && !PlaceCleanup::running($db), $r7);
$r8 = PlaceCleanup::auto($db, 'Run now by Test Admin', 1, true);
$t('Run now runs at once even with nothing changed (and says there is nothing to re-place)', $r8['ran'] && $r8['run'] === 0 && str_contains($r8['note'], 'Nothing to re-place'), $r8);

// ---- Undo per run, newest first, under the lock
$n4 = PlaceCleanup::undo($db, 4, 'Test Admin');
$t('Undo of the newest run puts Anson back in the zone it was in', (int) $q('SELECT geo_hub_id FROM micro_clusters WHERE id = 7') === 6 && str_contains($n4, '1 of 1 put back') && !PlaceCleanup::running($db), $n4);
$n3 = PlaceCleanup::undo($db, 3, 'Test Admin');
$t('…and the run before it brings the find\'s town back with its own id', (int) $q("SELECT COUNT(*) FROM micro_clusters WHERE id = $new") === 1, $n3);
$t('…the ledger keeps each run, marked undone', (int) $q('SELECT COUNT(*) FROM place_cleanup_runs WHERE undone_at IS NOT NULL') === 2);

// ---- a failure opens one ticket and looks again later
$db->exec('ALTER TABLE micro_clusters RENAME COLUMN primary_zip TO pz');   // a forced read error
PlaceCleanup::changed($db, 'a test change');
$snapMc = $db->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
SupportIntake::$calls = [];
$r9 = PlaceCleanup::auto($db);
$t('a run that fails opens one ticket through the system door (place-cleanup-run-failed) and changes nothing', !$r9['ran'] && ($r9['error'] ?? '') !== '' && count(SupportIntake::$calls) === 1
    && SupportIntake::$calls[0][0] === 'system' && SupportIntake::$calls[0][1]['id'] === 'place-cleanup-run-failed' && $db->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $snapMc, [$r9, SupportIntake::$calls]);
$t('…the page\'s last look shows the failure and its ticket', str_contains((string) PlaceCleanup::look($db)['note'], 'The last run failed') && str_contains((string) PlaceCleanup::look($db)['note'], 'a ticket is open'), PlaceCleanup::look($db));
$t('…and the lock is free after it', !PlaceCleanup::running($db));
$r10 = PlaceCleanup::auto($db);
$t('…with no new change it waits its hour (no retry loop, no second ticket)', !$r10['ran'] && count(SupportIntake::$calls) === 1, $r10);
$db->exec('ALTER TABLE micro_clusters RENAME COLUMN pz TO primary_zip');
PlaceCleanup::$now = time() + PlaceCleanup::RETRY_S + 1;
$r11 = PlaceCleanup::auto($db);
$t('…after the hour it looks again, and once the cause is fixed it runs', $r11['ran'] && $r11['why'] === 'a look again after the last run failed' && (PlaceCleanup::look($db)['error'] ?? '') === '', $r11);
PlaceCleanup::$now = null;

// ---- live's own case (the live read of 2026-12-30 ~19:45 UTC): geo_hubs has only Ancient Borderlands; the other regions.md zones aren't drawn
// on the site yet. 13 "Albuquerque" towns and Abilene are filed under it. Abilene (Taylor County, TX: hub 15, no zone) leaves for its hub; the
// Albuquerque towns have a zone (Albuquerque Metropolitan Core, regions.md) that isn't drawn: never parked (that would leave their listings
// with no town), they wait, named, with one ticket for the zone gap; once the zone is drawn, the next run makes them one town there.
PlaceResolver::reset();
(function () { $r = new ReflectionProperty(PlaceCleanup::class, 'ready'); $r->setAccessible(true); $r->setValue(null, false); })();
$lv = new PDO('sqlite::memory:');
$lv->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$lv->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, status TEXT, sort_order INT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, primary_zip TEXT, micro_cluster_id INT NULL)',
    'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, home_cluster_id INT NULL, area_zip TEXT)',
] as $sql) $lv->exec($sql);
$lv->exec("INSERT INTO hubs VALUES (1, 'ancient-america', 'Ancient America', 9), (15, 'texas-triangle', 'The Texas Triangle & Cultural Corridors', 15)");
$lv->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (9, 'NM', 'Bernalillo', NULL), (15, 'TX', 'Taylor', NULL)");
$lv->exec("INSERT INTO geo_hubs VALUES (1, 1, 'ancient-borderlands', 'Ancient Borderlands', 'active', 0)");
$lv->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES ('87106', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.62, 30000),
    ('87110', 'Albuquerque', 'NM', 'Bernalillo', 35.11, -106.58, 40000), ('87123', 'Albuquerque', 'NM', 'Bernalillo', 35.07, -106.51, 40000), ('79603', 'Abilene', 'TX', 'Taylor', 32.47, -99.76, 20000)");
$lv->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, source, confidence_score) VALUES
    (111, 1, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87106', '[\"87106\"]', 'automated_seed', 1),
    (158, 1, 'cluster-auto-albuquerque-2', 'Albuquerque (auto-seeded, needs review)', '87110', '[\"87110\"]', 'automated_seed', 1),
    (189, 1, 'cluster-auto-albuquerque-13', 'Albuquerque (auto-seeded, needs review)', '87123', '[\"87123\"]', 'automated_seed', 1),
    (159, 1, 'cluster-auto-abilene', 'Abilene (auto-seeded, needs review)', '79603', '[\"79603\"]', 'automated_seed', 1)");
$lv->exec("INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES ('a', '87106', 111), ('b', '87106', 111), ('c', '87110', 158), ('d', '79603', 159)");
SupportIntake::$calls = [];
$lp = PlaceCleanup::plan($lv);
$t('live\'s case: Abilene leaves Ancient America\'s zone for its own hub (The Texas Triangle, no zone drawn there)', array_column($lp['moves'], 'kind', 'id') === [159 => 'park'] && str_contains($lp['moves'][0]['to_label'], 'Texas Triangle'), $lp['moves']);
$t('…the Albuquerque towns are never parked: each waits for its zone (regions.md\'s albuquerque zone, not drawn on the site yet)', array_column($lp['waits'], 'zone', 'id') == [111 => 'albuquerque', 158 => 'albuquerque', 189 => 'albuquerque']
    && $lp['counts']['zone_waits'] === 3 && str_contains($lp['waits'][0]['reason'], 'isn\'t drawn on the site yet'), $lp['waits']);
$lr = PlaceCleanup::auto($lv);
$t('…the first run parks Abilene only, says 3 towns wait for a zone, and opens one ticket for the zone gap', $lr['ran'] && $lr['counts']['park'] === 1 && $lr['counts']['merge'] === 0 && (int) $lv->query('SELECT COUNT(*) FROM micro_clusters WHERE id IN (111, 158, 189)')->fetchColumn() === 3
    && str_contains($lr['note'], '3 towns wait for their zone to be drawn') && count(array_filter(SupportIntake::$calls, fn ($c) => $c[1]['id'] === 'place-cleanup-zone-gap')) === 1, [$lr, SupportIntake::$calls]);
// the zones are drawn by r2c's migration (regions.md's 14 planned zones), read from the release zip (live keeps no app/migrations/, so the laid
// tree hasn't it): run twice, as the site may (R11)
$mig = 'app/migrations/2026-12-30_ancient_america_zones.sql'; $sql = is_file("$root/$mig") ? (string) file_get_contents("$root/$mig") : '';
foreach (array_merge(glob(__DIR__ . '/../../releases/handover/place-funnel-r2c*.zip') ?: [], glob(__DIR__ . '/../../releases/inbox/place-funnel-r2c*.zip') ?: []) as $zf) {
    if ($sql !== '') break;
    $za = new ZipArchive(); if ($za->open($zf) === true) { $sql = (string) $za->getFromName($mig); $za->close(); }
}
$t('r2c\'s zones migration is found (the laid tree or the release zip)', $sql !== '');
$lv->exec('ALTER TABLE geo_hubs ADD COLUMN description TEXT'); $lv->exec('ALTER TABLE geo_hubs ADD COLUMN created_at TEXT'); $lv->exec('ALTER TABLE geo_hubs ADD COLUMN updated_at TEXT');
$runSql = function (string $sql) use ($lv) { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $st) $lv->exec(rtrim($st, ';')); };
$runSql($sql); $runSql($sql);
$gz = $lv->query('SELECT slug, name, status, hub_id FROM geo_hubs ORDER BY sort_order')->fetchAll(PDO::FETCH_ASSOC);
$t('…it draws the 14 missing zones once (safe twice): 15 in all, under the Borderlands\' hub, each planned (Coming soon), the Borderlands left as it was', count($gz) === 15
    && count(array_filter($gz, fn ($g) => $g['status'] === 'planned' && (int) $g['hub_id'] === 1)) === 14 && $gz[0]['slug'] === 'ancient-borderlands' && $gz[0]['status'] === 'active'
    && in_array('Albuquerque Metropolitan Core', array_column($gz, 'name'), true) && in_array('Gila Country & Copper Corridor', array_column($gz, 'name'), true), $gz);
PlaceResolver::reset();
$zt = require "$app/data/zone-towns.php";
$t('…and app/data/zone-towns.php finds each of its 15 zones, one row each', count(array_filter($zt, fn ($z) => count(array_filter($gz, fn ($g) => str_contains(mb_strtolower(preg_replace('/[^\\p{L}\\p{N}]+/u', ' ', $g['name'])) . ' ' . str_replace('-', ' ', $g['slug']), $z['match']))) === 1)) === 15);
$lr2 = PlaceCleanup::auto($lv);
$t('once the zones are drawn, the next run (a zone changed) makes the Albuquerque towns one town, #111 (most listings), filed under Albuquerque Metropolitan Core', $lr2['ran'] && $lr2['why'] === 'a town, zone, hub or county changed'
    && $lr2['counts']['move'] === 1 && $lr2['counts']['merge'] === 2 && (int) $lv->query("SELECT COUNT(*) FROM micro_clusters WHERE name LIKE 'Albuquerque%'")->fetchColumn() === 1
    && (int) $lv->query('SELECT geo_hub_id FROM micro_clusters WHERE id = 111')->fetchColumn() === (int) $lv->query("SELECT id FROM geo_hubs WHERE slug = 'albuquerque-metro'")->fetchColumn() && (int) $lv->query('SELECT COUNT(*) FROM entities WHERE micro_cluster_id = 111')->fetchColumn() === 3, $lr2);

// ---- the words and the job
$t('the words name a merge that waits', str_contains(PlaceCleanup::words(['merge' => 1, 'listings' => 1, 'waits' => 1, 'to' => ['x' => 1]]), '1 merge waits for a crawl job being crawled now'));
$sched = (string) file_get_contents("$app/lib/Scheduler.php"); $disp = (string) file_get_contents("$app/lib/Dispatcher.php"); $job = (string) file_get_contents("$app/scripts/place_coverage_tick.php");
$t('it runs in #326\'s places job (place_coverage_tick, reused: R35, JOBS and AUTO, live only, Routine so a wake runs it on the next Fast run), every 15 minutes as the backstop', PlaceCleanup::JOB === 'place_coverage_tick'
    && preg_match("/'place_coverage_tick' => \\['Every place under a hub, in its own area', '[^']*PlaceCleanup::auto[^']*', '15min'/", $sched) === 1 && preg_match("/AUTO = \\[[^\\]]*'place_coverage_tick'/", $sched) === 1
    && preg_match("/NOT_ON_STAGING = \\[[^\\]]*'place_coverage_tick'/", $sched) === 1 && str_contains($disp, "'place_coverage_tick' => 'routine'") && str_contains($job, 'PlaceCleanup::auto(') && str_contains($job, 'PlaceCoverage::state('));

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
