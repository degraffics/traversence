<?php
// Support #326 r2c (Release & QA, move 891) made every visitor list say the same of a zone: the classic directory's "Narrow to" chips
// (api/place.php's hub-level children), the search box's suggestions (api/suggest.php), the place search (api/place.php), the journeys'
// place picker (api/journeys.php), /hub/ and the guides (Guides::place). r3c (decisions/0170 §2, Jason 2026-11-17: "No need to say coming
// soon, because open hubs vs closed hubs is more about administration support over data available"; the PM's condition (1), move 1013):
// "Coming soon" is the hub's, never the zone's own, so each list reads its zone's hub's status. Run, not just read: each query as written,
// against SQLite stand-ins with an open hub (Ancient America, its 14 planned rows) and a planned one. Its listings stay reachable (R26).
// php tools/place-tests/zones-coming-soon.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceCleanup.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/website/api/place.php")) { fwrite(STDERR, "usage: php zones-coming-soon.php <tree with app/ and website/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT, status TEXT)");
$pdo->exec('CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT)');
$pdo->exec('CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY, geo_hub_id INT)');
$pdo->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9, 'active'), (12, 'test-plains', 'Test Plains Hub', 12, 'planned')");
$pdo->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', '', 'active', 1), (2, 9, 'mesa-verde-san-juan', 'Mesa Verde & San Juan Basin', '', 'planned', 2),
    (40, 12, 'plains-one', 'Plains One', '', 'planned', 1)");
$pdo->exec('INSERT INTO micro_clusters VALUES (1, 1), (3, 2), (4, 40)');

// ---- "Coming soon" is the hub's, in every visitor list (0170 §2; the PM's condition (1))
$place = (string) file_get_contents("$root/website/api/place.php");
$suggest = (string) file_get_contents("$root/website/api/suggest.php");
$journeys = (string) file_get_contents("$root/website/api/journeys.php");
$guides = (string) file_get_contents("$app/lib/Guides.php");
// r3d1 (the CTO's move 1083): narrow's zone counts moved to PlaceScope::zoneCounts (each zone by its own scope); run it here
require_once "$app/lib/PlaceScope.php";
$pdo->sqliteCreateCollation('utf8mb4_general_ci', fn ($a, $b) => strcasecmp((string) $a, (string) $b));
$pdo->exec('CREATE TABLE entities (id INTEGER PRIMARY KEY, micro_cluster_id INT, primary_zip TEXT)');
$pdo->exec('INSERT INTO entities VALUES (1, 1, NULL), (2, 3, NULL), (3, 4, NULL)');
$pdo->exec('ALTER TABLE micro_clusters ADD COLUMN primary_zip TEXT');
$pdo->exec('CREATE TABLE zip_coordinates (zip TEXT, state TEXT, county TEXT)');
$pdo->exec('CREATE TABLE hub_counties (hub_number INT, geo_hub_id INT, state TEXT, county TEXT)');
$rows = array_column(PlaceScope::zoneCounts($pdo, 9, '1 = 1'), null, 'slug');
$t('directory chips (api/place.php narrow, PlaceScope::zoneCounts): a planned zone under the open hub reads open', str_contains($place, 'PlaceScope::zoneCounts($pdo, (int)$scope[\'id\'], $base)')
    && ($rows['mesa-verde-san-juan']['status'] ?? '') === 'active' && (int) ($rows['mesa-verde-san-juan']['n'] ?? 0) === 1, $rows['mesa-verde-san-juan'] ?? $rows);
$pl = PlaceScope::zoneCounts($pdo, 12, '1 = 1');
$t('…and a zone under a planned hub still says Coming soon', ($pl[0]['status'] ?? '') === 'planned', $pl);
$t('…the chip reads that status as before ("soon" when planned)', str_contains($place, "'soon' => (string)(\$r['status'] ?? '') === 'planned']"));
$q = function (string $sql) use ($pdo) { $st = $pdo->prepare($sql); $st->execute(['%Mesa Verde%']); return $st->fetchAll(PDO::FETCH_ASSOC); };
preg_match("/'(SELECT g\\.slug, g\\.name, CASE WHEN h\\.status = \\\\'planned\\\\'[^;]*?AS within FROM geo_hubs g JOIN hubs h ON h\\.id = g\\.hub_id WHERE )' \\. \\\$col\\('g\\.name'\\)/", $place, $pm);
$ps = isset($pm[1]) ? $q(stripslashes($pm[1]) . "g.name LIKE ?") : [];
$t('place search (api/place.php): Mesa Verde reads "Ancient America", not Coming soon', ($ps[0]['within'] ?? '') === 'Ancient America', $ps ?: ($pm[1] ?? null));
preg_match('/"(SELECT g\.id, g\.name, CASE WHEN h\.status = \'planned\'[^"]*?) LIMIT 8"/', $journeys, $jm);
$js = isset($jm[1]) ? $q(str_replace(" ESCAPE '!'", '', $jm[1])) : [];
$t('the journeys\' place picker (api/journeys.php): the same', ($js[0]['within'] ?? '') === 'Ancient America', $js ?: ($jm[1] ?? null));
preg_match("/prepare\\('(SELECT g\\.slug, g\\.name, COALESCE\\(h\\.status[^;]*?) ORDER BY/", $suggest, $sm);
$ss = isset($sm[1]) ? $q(str_replace(" ESCAPE \\'!\\'", '', stripslashes(str_replace("\\'\\'", "''", $sm[1])))) : [];
$t('the search box\'s suggestions (api/suggest.php): its hub\'s status, so open', ($ss[0]['status'] ?? '') === 'active', $ss ?: ($sm[1] ?? null));
$t('the guides and /hub/ (Guides::place): planned is the hub\'s', str_contains($guides, "'planned' => (string) (\$r['hub_status'] ?? '') === 'planned'") && str_contains($guides, 'LEFT JOIN hubs h ON h.id = g.hub_id WHERE g.id = ?'));
$t('no visitor list reads a zone\'s own status for Coming soon any more', !preg_match("/g\\.status = \\\\?'planned/", $place . $journeys) && !str_contains($suggest, "SELECT slug, name, status FROM geo_hubs"));

$classic = (string) file_get_contents("$root/website/directory/classic.php");
$t('the classic directory\'s Narrow to chip still says "Coming soon" for such a zone, and still applies it', str_contains($classic, "chip(c.name + (c.soon ? ' · Coming soon' : '') + ' ('")
    && str_contains($classic, "applyLocation({ scope: { level: c.level, slug: c.slug, label: c.name } }, 'picked')"));
$hub = (string) file_get_contents("$root/website/hub/index.php");
$t('/hub/ says Coming soon only from Guides::place\'s planned (the hub\'s)', str_contains($hub, "\$planned ? 'Coming soon'") && str_contains($guides, "\$g['planned'] ? 0 : \$count(\$g['sql'])"));

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
