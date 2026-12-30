<?php
// Support #326 r2c (Release & QA, move 891): once r2c draws Ancient America's 14 planned zones and files towns in them, a planned zone with
// listings says "Coming soon" wherever visitors meet a list of zones: the classic directory's "Narrow to" chips (api/place.php's hub-level
// children), the search box's suggestions (api/suggest.php), the place search (api/place.php) and the journeys' place picker
// (api/journeys.php), as /hub/ and the guides already do. Its listings stay reachable (R26): the chip still narrows to them.
// php tools/place-tests/zones-coming-soon.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceCleanup.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/website/api/place.php")) { fwrite(STDERR, "usage: php zones-coming-soon.php <tree with app/ and website/>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$place = (string) file_get_contents("$root/website/api/place.php");
$classic = (string) file_get_contents("$root/website/directory/classic.php");
$suggest = (string) file_get_contents("$root/website/api/suggest.php");
$journeys = (string) file_get_contents("$root/website/api/journeys.php");

// the hub-level children query, run as written (its $base, the listing filter, stood in by "1 = 1")
preg_match('/"(SELECT g\.slug, g\.name[^"]*FROM geo_hubs g\s+LEFT JOIN micro_clusters[^"]*)"/s', $place, $m);
$t('api/place.php: the hub-level zones query is found', isset($m[1]), null);
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, status TEXT)');
$db->exec('CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY, geo_hub_id INT)');
$db->exec('CREATE TABLE entities (id INTEGER PRIMARY KEY, micro_cluster_id INT)');
$db->exec("INSERT INTO geo_hubs VALUES (1, 1, 'ancient-borderlands', 'Ancient Borderlands', 'active'), (4, 1, 'albuquerque-metro', 'Albuquerque Metropolitan Core', 'planned'), (5, 1, 'phoenix-metro', 'Phoenix Metropolitan Core', 'planned')");
$db->exec('INSERT INTO micro_clusters VALUES (10, 1), (111, 4)');
$db->exec('INSERT INTO entities VALUES (1, 10), (2, 111), (3, 111)');
$rows = [];
if (isset($m[1])) { $st = $db->prepare(str_replace('$base', '1 = 1', $m[1])); $st->execute([1]); $rows = $st->fetchAll(PDO::FETCH_ASSOC); }
$by = array_column($rows, null, 'slug');
$t('…it reads each zone\'s status: the Borderlands active, Albuquerque Metropolitan Core planned with its 2 listings', ($by['ancient-borderlands']['status'] ?? '') === 'active'
    && ($by['albuquerque-metro']['status'] ?? '') === 'planned' && (int) ($by['albuquerque-metro']['n'] ?? 0) === 2, $rows);
$t('…and each child says "soon" when its zone is planned (the chip still narrows to its listings)', preg_match("/'level' => 'geo_hub', 'slug' => \\\$r\\['slug'\\], 'name' => \\\$r\\['name'\\], 'count' => \\(int\\)\\\$r\\['n'\\], 'soon' => \\(string\\)\\(\\\$r\\['status'\\] \\?\\? ''\\) === 'planned'\\]/", $place) === 1);
$t('the classic directory\'s Narrow to chip says "Coming soon" for such a zone, and still applies it', str_contains($classic, "chip(c.name + (c.soon ? ' · Coming soon' : '') + ' ('")
    && str_contains($classic, "applyLocation({ scope: { level: c.level, slug: c.slug, label: c.name } }, 'picked')"));
$t('the search box\'s suggestions read a zone\'s status and say Coming soon for a planned one', str_contains($suggest, "SELECT slug, name, status FROM geo_hubs") && str_contains($suggest, "'soon' => \$soon, 'sub' => \$soon ? 'Coming soon' : 'Region'];\n        }\n    } catch")
    && substr_count($suggest, "'sub' => \$soon ? 'Coming soon' : 'Region'") === 2);
$t('the place search and the journeys\' place picker name a planned zone "Coming soon"', str_contains($place, "CASE WHEN g.status = \\'planned\\' THEN CONCAT(h.name, \\' · Coming soon\\') ELSE h.name END AS within FROM geo_hubs g")
    && str_contains($journeys, "CASE WHEN g.status = 'planned' THEN CONCAT(h.name, ' · Coming soon') ELSE h.name END AS within FROM geo_hubs g"));
$t('/hub/ and the guides already say Coming soon for a planned zone (kept)', str_contains((string) file_get_contents("$root/website/hub/index.php"), "'Coming soon'")
    && str_contains((string) file_get_contents("$root/app/lib/Guides.php"), "\$g['planned'] ? 0 : \$count(\$g['sql'])"));

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
