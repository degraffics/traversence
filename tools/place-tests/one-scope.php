<?php
// Support #326 r3d2a (move 1095 (8); the CTO's move 1088): before geography moves, Links' place links (placeClusters), Market's area centre
// (placeCenter) and Community's nearby places (nearKeys) read an area's communities through one scope, Themes::areaClusterIds (its own,
// micro_clusters.geo_hub_id, and a theme's towns', theme_links), as /hub/, the funnel and listings already do (r3d1). On today's geography the
// answers are unchanged: each read is run as the live code ran it (its own SQL, kept here) and as it runs now, for every area; the only
// difference is a theme's town filed under another area (Bluff, listed in two themes today), which joins that theme as it already does on
// /hub/. SQLite stand-in for the live tables.
// php tools/place-tests/one-scope.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/Themes.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/Themes.php")) { fwrite(STDERR, "usage: php one-scope.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

require_once "$app/lib/Themes.php";
require_once "$app/lib/Links.php";
require_once "$app/lib/Market.php";
require_once "$app/lib/Community.php";
$t('Themes::areaClusterIds is there (r3d2a)', method_exists('Themes', 'areaClusterIds'));
if (!method_exists('Themes', 'areaClusterIds')) { echo "\n$pass ok, $fail failed\n"; exit(1); }

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, status TEXT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT, role TEXT, topic_id INT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT)',
    'CREATE TABLE topics (id INTEGER PRIMARY KEY, kind TEXT)',
    'CREATE TABLE theme_links (id INTEGER PRIMARY KEY AUTOINCREMENT, theme_id INT, target_type TEXT, target_key TEXT, label TEXT, state TEXT, anchor_id INT, weight INT, source TEXT, added_by TEXT, added_at TEXT, run_id INT)',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 'active')");
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'Borderlands', '', 'active', 1, 'theme', NULL), (2, 9, 'mesa-verde-san-juan', 'Mesa Verde', '', 'planned', 2, 'theme', NULL), (3, 9, 'albuquerque-metro', 'Albuquerque', '', 'planned', 3, 'theme', NULL)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, latitude, longitude) VALUES ('85901', 'Show Low', 'AZ', 34.25, -110.03), ('86025', 'Holbrook', 'AZ', 34.90, -110.16),
    ('84512', 'Bluff', 'UT', 37.28, -109.55), ('81321', 'Cortez', 'CO', 37.35, -108.58), ('87102', 'Albuquerque', 'NM', 35.08, -106.65)");
$db->exec("INSERT INTO micro_clusters VALUES (1, 1, 'show-low', 'Show Low', '85901', '[]', 34.25, -110.03), (2, 1, 'holbrook', 'Holbrook', '86025', '[]', NULL, NULL),
    (3, 2, 'bluff', 'Bluff', '84512', '[]', 37.28, -109.55), (4, 2, 'cortez', 'Cortez', '81321', '[]', 37.35, -108.58), (5, 3, 'abq', 'Albuquerque', '87102', '[]', 35.08, -106.65)");
$db->exec("INSERT INTO anchors VALUES (11, 1, 'show-low-az', 'Show Low', 'AZ'), (12, 2, 'holbrook-az', 'Holbrook', 'AZ'), (13, 3, 'bluff-ut', 'Bluff', 'UT'), (14, 4, 'cortez-co', 'Cortez', 'CO'), (15, 5, 'albuquerque-nm', 'Albuquerque', 'NM')");
// today's seed (r3c): each theme lists its own towns; Bluff is listed under the Borderlands too (regions.md 1C and 11B)
$db->exec("INSERT INTO theme_links (theme_id, target_type, target_key, label, state, source) VALUES (1, 'town', 'show low|AZ', 'Show Low', 'AZ', 'curated'), (1, 'town', 'holbrook|AZ', 'Holbrook', 'AZ', 'curated'),
    (1, 'town', 'bluff|UT', 'Bluff', 'UT', 'curated'), (2, 'town', 'bluff|UT', 'Bluff', 'UT', 'curated'), (2, 'town', 'cortez|CO', 'Cortez', 'CO', 'curated'), (3, 'town', 'albuquerque|NM', 'Albuquerque', 'NM', 'curated')");

// the live code's own reads, as they were before r3d2a
$oldLinks = function (int $id) use ($db): array { $o = []; foreach ($db->query("SELECT id FROM micro_clusters WHERE geo_hub_id = $id")->fetchAll(PDO::FETCH_COLUMN) as $c) $o[(int) $c] = 'L'; return $o; };
$oldCenter = function (int $id) use ($db): ?array {
    $st = $db->prepare('SELECT AVG(COALESCE(mc.center_lat, z.latitude)) AS lat, AVG(COALESCE(mc.center_lon, z.longitude)) AS lon FROM micro_clusters mc LEFT JOIN zip_coordinates z ON z.zip = mc.primary_zip WHERE mc.geo_hub_id = ?');
    $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r && $r['lat'] !== null ? [(float) $r['lat'], (float) $r['lon']] : null;
};
$oldNear = function (string $key) use ($db): array {
    $out = [$key => 0]; preg_match('/^(geo_hub|cluster):(\d+)$/', $key, $m); $id = (int) $m[2];
    $col = fn (string $sql, array $a) => (function () use ($db, $sql, $a) { $st = $db->prepare($sql); $st->execute($a); return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)); })();
    if ($m[1] === 'cluster') {
        $gh = $col('SELECT geo_hub_id FROM micro_clusters WHERE id = ?', [$id])[0] ?? 0;
        if ($gh) { $out['geo_hub:' . $gh] = 1; foreach ($col('SELECT id FROM micro_clusters WHERE geo_hub_id = ? AND id <> ?', [$gh, $id]) as $c) $out['cluster:' . $c] = 2; $h = $col('SELECT hub_id FROM geo_hubs WHERE id = ?', [$gh])[0] ?? 0; if ($h) $out['hub:' . $h] = 3; }
    } else {
        foreach ($col('SELECT id FROM micro_clusters WHERE geo_hub_id = ?', [$id]) as $c) $out['cluster:' . $c] = 1; $h = $col('SELECT hub_id FROM geo_hubs WHERE id = ?', [$id])[0] ?? 0; if ($h) $out['hub:' . $h] = 3;
    }
    return $out;
};
$links = new ReflectionMethod('Links', 'placeClusters'); $links->setAccessible(true);
$near = new ReflectionMethod('Community', 'nearKeys'); $near->setAccessible(true);
$sortK = function (array $a) { ksort($a); return $a; };

foreach ([2 => 'Mesa Verde (its own towns, Bluff among them)', 3 => 'Albuquerque (its own town only)'] as $g => $name) {
    $t("$name: Links' place links are unchanged", $sortK($links->invoke(null, $db, [['target_id' => "geo_hub:$g", 'label' => 'L']])) === $sortK($oldLinks($g)));
    $t("$name: Market's area centre is unchanged", Market::placeCenter($db, "geo_hub:$g") == $oldCenter($g), [Market::placeCenter($db, "geo_hub:$g"), $oldCenter($g)]);
    $t("$name: Community's nearby places are unchanged", $sortK($near->invoke(null, $db, "geo_hub:$g")) === $sortK($oldNear("geo_hub:$g")));
}
foreach ([1, 4, 5] as $c) $t("a community's nearby places (cluster:$c) are unchanged where its area's theme lists no town of another area", $c === 1 || $sortK($near->invoke(null, $db, "cluster:$c")) === $sortK($oldNear("cluster:$c")), [$near->invoke(null, $db, "cluster:$c"), $oldNear("cluster:$c")]);
// the Borderlands lists Bluff (filed under Mesa Verde): the one difference, and the same one /hub/ and the funnel already make (r3d1)
$nowL = $links->invoke(null, $db, [['target_id' => 'geo_hub:1', 'label' => 'L']]);
$t('the Borderlands: its own towns plus Bluff, its theme\'s town filed elsewhere, as /hub/ lists it; nothing else', array_keys($sortK($nowL)) === [1, 2, 3] && array_keys($oldLinks(1)) === [1, 2], $nowL);
$d = array_diff_key($near->invoke(null, $db, 'geo_hub:1'), $oldNear('geo_hub:1'));
$t('…and the same one difference in its nearby places', $d === ['cluster:3' => 1], $d);
$t('Themes::areaClusterIds: own and theme towns, each once, in id order', Themes::areaClusterIds($db, 1) === [1, 2, 3] && Themes::areaClusterIds($db, 2) === [3, 4] && Themes::areaClusterIds($db, 0) === []);
// a computed zone (role 'zone', r3d2a): no theme links, so its own towns only
$db->exec("INSERT INTO geo_hubs VALUES (21, 9, 'show-low-az', 'Show Low area', '', 'active', 100, 'zone', NULL)");
$db->exec('UPDATE micro_clusters SET geo_hub_id = 21 WHERE id IN (1, 2)');
$t('a computed zone reads its own towns; the theme keeps its towns through theme_links once they move', Themes::areaClusterIds($db, 21) === [1, 2] && Themes::areaClusterIds($db, 1) === [1, 2, 3]);
foreach (['Links.php' => "'geo_hub' => \"SELECT id FROM micro_clusters WHERE geo_hub_id", 'Market.php' => '"$sel WHERE mc.geo_hub_id = ?"', 'Community.php' => "SELECT id FROM micro_clusters WHERE geo_hub_id = ?'"] as $f => $old) {
    $src = (string) file_get_contents("$app/lib/$f");
    $t("$f reads an area's communities only through Themes::areaClusterIds", !str_contains($src, $old) && str_contains($src, 'Themes::areaClusterIds('));
}

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
