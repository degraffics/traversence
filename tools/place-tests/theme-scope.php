<?php
// Support #326 r3d1 (the CTO's Tier 4 No-go, move 1083: listing pages must stay consistent, Jason): a theme with a linked town filed outside
// it (Bluff, listed under the Borderlands theme but filed in Moab & Canyonlands) must read the same everywhere. For that theme, /hub/'s
// communities and counts (Guides::children), the directory funnel's (api/place.php action=narrow, run as the endpoint) and PlaceScope's
// listing count agree: at the hub level (each zone's count) and at the zone level (its communities, each counted once, and their counts).
// Before r3d1, narrow read a zone only through micro_clusters.geo_hub_id. SQLite stand-ins (the MySQL collation registered for it).
// php tools/place-tests/theme-scope.php <live mirror with the zip laid over: the tree, with app/ and website/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/Themes.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/Themes.php") || !is_file("$root/website/api/place.php")) { fwrite(STDERR, "usage: php theme-scope.php <tree with app/ and website/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$file = sys_get_temp_dir() . '/theme-scope-' . getmypid() . '.sqlite';
@unlink($file);
$open = function () use ($file): PDO {
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->sqliteCreateCollation('utf8mb4_general_ci', fn ($a, $b) => strcasecmp((string) $a, (string) $b));   // MySQL's, as the live SQL names it
    return $pdo;
};
$pdo = $open();
foreach ([
    "CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, description TEXT DEFAULT '', hub_number INT, status TEXT)",
    "CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT DEFAULT '', status TEXT, sort_order INT, role TEXT, topic_id INT)",
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    "CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT, zips TEXT DEFAULT '', lat REAL, lon REAL)",
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY, hub_number INT, geo_hub_id INT, state TEXT, county TEXT)',
    'CREATE TABLE categories (id INTEGER PRIMARY KEY, slug TEXT)',
    "CREATE TABLE entities (id INTEGER PRIMARY KEY, entity_type TEXT DEFAULT 'merchant', is_suppressed INT DEFAULT 0, status TEXT DEFAULT 'verified', micro_cluster_id INT, primary_zip TEXT, category_id INT)",
    'CREATE TABLE topics (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT, name TEXT, kind TEXT, place_key TEXT)',
    "CREATE TABLE theme_links (id INTEGER PRIMARY KEY AUTOINCREMENT, theme_id INT, target_type TEXT, target_key TEXT, label TEXT, state TEXT, nation TEXT DEFAULT '', anchor_town_id INT, weight INT DEFAULT 0, source TEXT DEFAULT 'curated', added_by TEXT DEFAULT '', added_at TEXT)",
    'CREATE TABLE place_guides (place_key TEXT PRIMARY KEY)',
    'CREATE TABLE cluster_subgroups (id INTEGER PRIMARY KEY, cluster_id INT, name TEXT, status TEXT)',
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
] as $q) $pdo->exec($q);
$pdo->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', '', 9, 'active')");
$pdo->exec("INSERT INTO topics (id, slug, name, kind, place_key) VALUES (1, 'borderlands-theme', 'The Ancient Borderlands & Painted Desert', 'subject', 'geo_hub:1'), (2, 'moab-theme', 'Moab & Canyonlands Red-Rock', 'subject', 'geo_hub:11')");
$pdo->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', '', 'active', 1, 'theme', 1), (11, 9, 'moab-canyonlands', 'Moab & Canyonlands Red-Rock', '', 'active', 11, 'theme', 2)");
$pdo->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude) VALUES ('85901', 'Show Low', 'AZ', 'Navajo', 34.25, -110.03), ('86515', 'Window Rock', 'AZ', 'Apache', 35.68, -109.05),
    ('84512', 'Bluff', 'UT', 'San Juan', 37.28, -109.55), ('84532', 'Moab', 'UT', 'Grand', 38.57, -109.55)");
// Show Low and Window Rock filed under the Borderlands; Bluff and Moab under Moab & Canyonlands. The Borderlands theme lists Bluff too (regions.md).
$pdo->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips) VALUES (1, 1, 'show-low', 'Greater Show Low', '85901', '[]'), (2, 1, 'window-rock', 'Window Rock', '86515', '[]'),
    (3, 11, 'bluff', 'Bluff', '84512', '[]'), (4, 11, 'moab', 'Moab', '84532', '[]')");
$pdo->exec("INSERT INTO anchors (id, cluster_id, slug, name, state, zips) VALUES (1, 1, 'show-low-az', 'Show Low', 'AZ', '85901'), (5, 1, 'lakeside-az', 'Lakeside', 'AZ', '85929'),
    (2, 2, 'window-rock-az', 'Window Rock', 'AZ', '86515'), (3, 3, 'bluff-ut', 'Bluff', 'UT', '84512'), (4, 4, 'moab-ut', 'Moab', 'UT', '84532'), (6, 4, 'spanish-valley-ut', 'Spanish Valley', 'UT', '84532')");
$li = $pdo->prepare("INSERT INTO theme_links (theme_id, target_type, target_key, label, state, weight, added_at) VALUES (?, 'town', ?, ?, ?, ?, '2026-12-31')");
foreach ([[1, 'show low|AZ', 'Show Low', 'AZ'], [1, 'window rock|AZ', 'Window Rock', 'AZ'], [1, 'bluff|UT', 'Bluff', 'UT'], [11, 'moab|UT', 'Moab', 'UT'], [11, 'bluff|UT', 'Bluff', 'UT']] as $i => $r) $li->execute([$r[0], $r[1], $r[2], $r[3], $i]);
// listings: by community, and two by ZIP only (a listing at Bluff's ZIP with no community set; one at Show Low's); one suppressed, one a drop-off
$pdo->exec("INSERT INTO categories VALUES (90, 'mail-package-drop-off')");
$pdo->exec("INSERT INTO entities (micro_cluster_id, primary_zip) VALUES (1, '85901'), (1, '85901'), (1, '85901'), (2, '86515'), (3, '84512'), (3, '84512'), (NULL, '84512'), (NULL, '85901'), (4, '84532'), (4, '84532')");
$pdo->exec("INSERT INTO entities (micro_cluster_id, primary_zip, is_suppressed) VALUES (3, '84512', 1)");
$pdo->exec("INSERT INTO entities (micro_cluster_id, primary_zip, category_id) VALUES (3, '84512', 90)");
unset($pdo);

// ---- the endpoint, as the directory calls it (its own process: it echoes and exits)
$narrow = function (array $get) use ($app, $root, $file): array {
    $code = '$_GET = ' . var_export($get + ['action' => 'narrow'], true) . '; $_SERVER["REQUEST_METHOD"] = "GET";'
       
        . ' require ' . var_export("$app/lib/Database.php", true) . ';'
        . ' $p = new PDO("sqlite:" . ' . var_export($file, true) . '); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->sqliteCreateCollation("utf8mb4_general_ci", fn ($a, $b) => strcasecmp((string) $a, (string) $b));'
        . ' $r = new ReflectionProperty(Database::class, "instance"); $r->setAccessible(true); $r->setValue(null, $p);'
        . ' require ' . var_export("$root/website/api/place.php", true) . ';';
    $out = (string) shell_exec('php -d display_errors=stderr -r ' . escapeshellarg('namespace { ' . $code . ' }') . ' 2>&1');
    $j = json_decode(substr($out, (int) strpos($out, '{')), true);
    return is_array($j) ? $j : ['raw' => $out];
};
$hubN = $narrow(['hub' => 'ancient-america']);
$geoN = $narrow(['geo' => 'ancient-borderlands']);
$t('the endpoint answers (hub and zone)', ($hubN['success'] ?? false) && ($geoN['success'] ?? false), [$hubN, $geoN]);

// ---- the same, read by the site's own code
$pdo = $open();
require_once "$app/lib/Database.php";
(function () use ($pdo) { $r = new ReflectionProperty(Database::class, 'instance'); $r->setAccessible(true); $r->setValue(null, $pdo); })();
require_once "$app/lib/PlaceScope.php";
require_once "$app/lib/Themes.php";
require_once "$app/lib/Guides.php";
$base = "e.entity_type = 'merchant' AND e.is_suppressed = 0 AND e.status IN ('" . implode("','", PlaceScope::PUBLIC_STATUSES) . "') AND " . PlaceScope::businessOnly('e');
$scopeN = fn (array $q) => (int) $pdo->query("SELECT COUNT(*) FROM entities e WHERE $base AND " . PlaceScope::resolve($pdo, $q)['sql'])->fetchColumn();
$t('a theme reaches its out-of-zone town: the Borderlands\' communities are Show Low, Window Rock and Bluff', Themes::clusterIds($pdo, 1) === [1, 2, 3], Themes::clusterIds($pdo, 1));

// hub level: each zone's count
$hubKids = Guides::children($pdo, Guides::place($pdo, 'hub:9'));
$hubG = []; foreach ($hubKids as $k) $hubG[$k[0]] = (int) $k[4];
$hubD = []; foreach ($hubN['children'] ?? [] as $c) $hubD[$c['slug']] = (int) $c['count'];
$t('hub level: the Borderlands counts 8 listings: its own (4 at Show Low, 1 at Window Rock) and Bluff\'s 3, the ZIP-only ones included, the suppressed and the drop-off not', $scopeN(['geo' => 'ancient-borderlands']) === 8, $scopeN(['geo' => 'ancient-borderlands']));
$t('…the directory funnel (narrow), /hub/ (Guides::children) and PlaceScope give each zone the same count', $hubD === ['ancient-borderlands' => $scopeN(['geo' => 'ancient-borderlands']), 'moab-canyonlands' => $scopeN(['geo' => 'moab-canyonlands'])]
    && $hubG === ['geo_hub:1' => $hubD['ancient-borderlands'], 'geo_hub:11' => $hubD['moab-canyonlands']], ['narrow' => $hubD, 'hub' => $hubG]);

// zone level: its communities and their counts
$geoKids = Guides::children($pdo, Guides::place($pdo, 'geo_hub:1'));
$geoG = []; foreach ($geoKids as $k) $geoG[(int) substr($k[0], 8)] = (int) $k[4];
ksort($geoG);
$geoD = []; foreach ($geoN['children'] ?? [] as $c) $geoD[(int) $c['slug']] = (int) $c['count'];
ksort($geoD);
$t('zone level: the funnel lists the theme\'s out-of-zone community (Bluff) with its own and the theme\'s, each once', array_keys($geoD) === [1, 2, 3], $geoD);
$t('…and the funnel\'s communities and counts equal /hub/\'s (Guides::children) and each community\'s scope', $geoD === $geoG && $geoD === [1 => $scopeN(['cluster' => '1']), 2 => $scopeN(['cluster' => '2']), 3 => $scopeN(['cluster' => '3'])], ['narrow' => $geoD, 'hub' => $geoG]);
$t('…and the communities\' counts add up to the zone\'s (no listing counted twice here)', array_sum($geoD) === $hubD['ancient-borderlands'], [$geoD, $hubD]);

// a zone that isn't a theme (none of r3c's rows, or after Undo): its own communities only, as before r3d1
$pdo->exec("UPDATE geo_hubs SET role = NULL WHERE id = 1"); Themes::reset();
$pdo->exec('DELETE FROM page_cache');
$geoN2 = $narrow(['geo' => 'ancient-borderlands']);
$d2 = []; foreach ($geoN2['children'] ?? [] as $c) $d2[(int) $c['slug']] = (int) $c['count'];
ksort($d2);
$t('not a theme (after Undo): its own communities only, as before', array_keys($d2) === [1, 2] && $scopeN(['geo' => 'ancient-borderlands']) === 5, [$d2, $scopeN(['geo' => 'ancient-borderlands'])]);

@unlink($file);
echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
