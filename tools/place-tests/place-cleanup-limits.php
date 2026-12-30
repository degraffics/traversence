<?php
// Support #326 r3a (the CTO's and Release & QA's notes on r2c, moves 892, 896, 897, 901, 902): the place cleanup's run limits, tested. A merge
// that waits for a crawl job a worker holds takes no slot (the moves after it are done in the same run); a run stops between moves once MAX_S
// has passed and one move is done (the rest come back at once: more > 0); and the waits' checks are time-bounded too before the first move is
// done (the run keeps nothing, wakes nothing, and the backstop looks again in WAITS_AGAIN_S). The clock is PlaceCleanup::$clock, read at each
// look at the time. Same SQLite stand-in for the live tables as place-cleanup-auto.php.
// php tools/place-tests/place-cleanup-limits.php <live mirror with the zip laid over: the tree, or its app/>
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

$fresh = function () {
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
    (function () { $r = new ReflectionProperty(PlaceCleanup::class, 'ready'); $r->setAccessible(true); $r->setValue(null, false); })();   // its tables, made again for each stand-in
    PlaceCleanup::ensure($db);
    return $db;
};
$apply = function (PDO $db, array $p) { $m = new ReflectionMethod(PlaceCleanup::class, 'applyPlan'); $m->setAccessible(true); return $m->invoke(null, $db, $p, 0, 'test'); };
$tick = function (int $step) { $t0 = time(); $n = 0; return function () use ($t0, $step, &$n) { return $t0 + $step * $n++; }; };

// ---- a merge that waits takes no slot: held after the preview, it waits, and the park after it is done in the same run
$db = $fresh();
$p = PlaceCleanup::plan($db);
$t('the preview: #3 merges into #4, #5 parks (as place-cleanup-auto.php)', array_column($p['moves'], 'kind', 'id') == [3 => 'merge', 5 => 'park'], $p['moves']);
$db->exec("UPDATE crawl_jobs SET status = 'leased', lease_until = '" . date('Y-m-d H:i:s', time() + 1200) . "' WHERE id = 2");   // #4's "food" is held now too
$r = $apply($db, $p);
$t('…the merge now waits (both towns\' "food" held): no slot taken, the park after it is done in the same run', $r['run'] > 0 && $r['counts']['park'] === 1 && $r['counts']['merge'] === 0 && $r['more'] === 0
    && (int) $db->query('SELECT COUNT(*) FROM micro_clusters WHERE id = 3')->fetchColumn() === 1 && (int) $db->query('SELECT COUNT(*) FROM micro_clusters WHERE id = 5')->fetchColumn() === 0, $r);
$t('…and it is counted as waiting, not as a move', ($r['counts']['waits'] ?? 0) >= 1, $r['counts']);

// ---- MAX_S: a run stops between moves once its time has passed and one move is done; the rest come back at once
$db = $fresh();
$p = PlaceCleanup::plan($db);
PlaceCleanup::$clock = $tick(PlaceCleanup::MAX_S + 10);   // each look at the time is past the run's MAX_S
$r = $apply($db, $p);
PlaceCleanup::$clock = null;
$t('past MAX_S after its first move, the run stops: 1 done, 1 more for the next run (woken at once)', $r['run'] > 0 && count(array_filter([$r['counts']['merge'] ?? 0, $r['counts']['park'] ?? 0])) === 1 && $r['more'] === 1, $r);
$t('…the first move is kept with its ledger row (one transaction, committed)', (int) $db->query('SELECT COUNT(*) FROM place_cleanup_moves WHERE run_id = ' . (int) $r['run'])->fetchColumn() >= 1);
$t('MAX_S is inside the lock (LOCK_S)', PlaceCleanup::MAX_S < PlaceCleanup::LOCK_S);

// ---- before the first move: the waits' checks are time-bounded too
$db = $fresh();
$p = PlaceCleanup::plan($db);
$db->exec("UPDATE crawl_jobs SET status = 'leased', lease_until = '" . date('Y-m-d H:i:s', time() + 1200) . "' WHERE id = 2");
$snap = $db->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
PlaceCleanup::$clock = $tick(PlaceCleanup::MAX_S + 10);
$r = $apply($db, $p);
PlaceCleanup::$clock = null;
$t('a run whose time goes on a merge that waits, with nothing done, stops: no run kept, nothing changed, no wake (more 0)', $r['run'] === 0 && $r['more'] === 0
    && $db->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $snap && (int) $db->query('SELECT COUNT(*) FROM place_cleanup_runs')->fetchColumn() === 0, $r);
$t('…and says how many moves it didn\'t look at, for the backstop (timed 1)', ($r['timed'] ?? 0) === 1, $r);
$src = (string) file_get_contents("$app/lib/PlaceCleanup.php");
$t('auto() hands a timed run to the backstop: the look\'s waits_until within WAITS_AGAIN_S, and a note that says so', PlaceCleanup::WAITS_AGAIN_S === 900
    && str_contains($src, "if (!empty(\$r['timed'])) \$until =") && str_contains($src, 'looked at again within'));

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
