<?php
// Support #326 r3c (planning Go, move 1013; handoffs/326-r3-plan.md §2, §4): Ancient America's 15 drawn zones become themes and corridors in
// place. Checks: the columns and tables are added safely twice (R34); the seed keeps every row's id, slug, name, status and its towns' zone;
// zone 8 stays "Gila Country & Copper Corridor"; a theme's kind is seeded from its name as a first value and stored; its own topic, never a
// place topic of the same name; the towns from regions.md's list, with a nation's own name for its land (0066); safe twice; Undo puts back
// exactly what was there and the places job then leaves it alone; Seed again; the pages' reads; "Coming soon" is the hub's, in every
// visitor list is zones-coming-soon.php's (the PM's condition (1)); the Thresholds register's values (moves 972, 997).
// r3c2 (Jason's direction on #326): no By place | By theme switch; one Areas list with the state filter; ?by=theme lands on that list;
// themes as "Part of" tags on an area's and a town's page (forArea, forTown), the stored kind, each linking to its theme's page; none after Undo.
// r3c3 (session manager's go on #326): a community's page too (forCluster: its anchors by cluster id, never the display name); one query.
// r3d1 (planning Go, move 1075): Undo puts removed links back with their old ids (two seeds and one Undo leave no orphan), towns() reads anchors
// in one query, theme_links indexed (target_type, target_key) safely twice, clusterIds, the register's defaults equal the constants, the At a glance
// line stays story only, the hero has no trail and community and town pages carry one "In <area>" chip (today's area only, not named twice).
// SQLite stand-ins. php tools/place-tests/themes.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/Themes.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/app/lib/Themes.php")) { fwrite(STDERR, "usage: php themes.php <tree with app/ and website/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

require_once "$app/lib/Database.php";
if (!class_exists('SupportIntake')) { final class SupportIntake { static array $got = []; static function receive(string $from, array $t, $pdo = null) { self::$got[] = $t; return ['ticket_no' => 'T-1']; } } }
require_once "$app/lib/CrawlerIngest.php";
require_once "$app/lib/PlaceResolver.php";
require_once "$app/lib/Themes.php";
(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); $r->setAccessible(true); $r->setValue(null, true); })();

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT, status TEXT)");
$pdo->exec('CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT)');
$pdo->exec('CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT)');
$pdo->exec('CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)');
$pdo->exec('CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT)');
$pdo->exec("CREATE TABLE topics (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, name TEXT, kind TEXT, place_key TEXT DEFAULT '')");
$pdo->exec('CREATE TABLE topic_names (name_key TEXT PRIMARY KEY, topic_id INT, name TEXT)');
$pdo->exec('CREATE TABLE topic_facts (topic_id INT, fact_id INT)');
$pdo->exec('CREATE TABLE topic_places (topic_id INT, place_key TEXT)');
$pdo->exec('CREATE TABLE topic_relations (a_id INT, b_id INT)');
$pdo->exec('CREATE TABLE nations (id INTEGER PRIMARY KEY, name TEXT, match_names TEXT)');
$pdo->exec('CREATE TABLE nation_shapes (id INTEGER PRIMARY KEY, name TEXT, rings TEXT, min_lat REAL, max_lat REAL, min_lon REAL, max_lon REAL, loaded_at TEXT)');
$pdo->exec('CREATE TABLE nation_decision_log (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)');
$pdo->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9, 'active'), (12, 'test-plains', 'Test Plains Hub', 12, 'planned')");
$zones = ['The Ancient Borderlands & Painted Desert' => 'ancient-borderlands', 'Mesa Verde & San Juan Basin' => 'mesa-verde-san-juan', 'Rio Grande & Taos/Santa Fe Corridor' => 'rio-grande-taos-santa-fe',
    'Albuquerque Metropolitan Core' => 'albuquerque-metro', 'Phoenix Metropolitan Core' => 'phoenix-metro', 'Bradshaw, Prescott & Verde Transition' => 'prescott-verde', 'Flagstaff, Grand Canyon & The Colorado Rim' => 'flagstaff-grand-canyon',
    'Gila Country & Copper Corridor' => 'gila-copper', 'Southern Desert & Tucson Basin' => 'tucson-basin', 'Historic Old West & Border Frontier' => 'old-west-border', 'Moab & Canyonlands Red-Rock' => 'moab-canyonlands',
    'High Plateaus & Canyon Gateway' => 'high-plateaus', 'Salt Lake Front Core' => 'salt-lake-front', 'Denver Front Range Core' => 'denver-front-range', 'Wasatch, Pioneer & Dinosaur Heartland' => 'wasatch-dinosaur'];
$i = 0; $ins = $pdo->prepare('INSERT INTO geo_hubs VALUES (?, 9, ?, ?, ?, ?, ?)');
foreach ($zones as $name => $slug) { $i++; $ins->execute([$i, $slug, $name, 'Towns of ' . $name, $i === 1 ? 'active' : 'planned', $i]); }
$pdo->exec("INSERT INTO geo_hubs VALUES (40, 12, 'plains-one', 'Plains One', '', 'planned', 1)");   // a zone under a planned hub: not a theme, Coming soon kept
$z = $pdo->prepare('INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([['85901', 'Show Low', 'AZ', 'Navajo', 34.2542, -110.0298, 11000], ['86515', 'Window Rock', 'AZ', 'Apache', 35.6803, -109.0526, 3000], ['87327', 'Zuni', 'NM', 'McKinley', 35.0687, -108.8510, 6000],
          ['85936', 'St Johns', 'AZ', 'Apache', 34.5058, -109.3609, 3500], ['84512', 'Bluff', 'UT', 'San Juan', 37.2836, -109.5521, 300], ['81301', 'Durango', 'CO', 'La Plata', 37.2753, -107.8801, 19000],
          ['85501', 'Globe', 'AZ', 'Gila', 33.3942, -110.7865, 7000], ['85550', 'San Carlos', 'AZ', 'Gila', 33.3456, -110.4551, 4000]] as $r) $z->execute($r);
$pdo->exec("INSERT INTO micro_clusters (geo_hub_id, slug, name, primary_zip) VALUES (1, 'show-low', 'Greater Show Low', '85901'), (1, 'window-rock', 'Window Rock', '86515'), (2, 'durango', 'Durango', '81301'), (8, 'globe', 'Globe', '85501')");
$pdo->exec("INSERT INTO anchors VALUES (1, 1, 'show-low-az', 'Show Low', 'AZ')");
// the Navajo Nation's land around Window Rock (a square), and the nation's own name for it
$pdo->exec("INSERT INTO nations VALUES (1, 'Navajo Nation', 'Navajo Nation Reservation')");
$pdo->exec("INSERT INTO nation_shapes VALUES (1, 'Navajo Nation Reservation', '[[[-109.5,35.3],[-108.6,35.3],[-108.6,36.1],[-109.5,36.1],[-109.5,35.3]]]', 35.3, 36.1, -109.5, -108.6, '2026-12-01')");
// a place topic that a guide made under the Borderlands' own name (Topics::forPlace): never taken for its theme
$pdo->exec("INSERT INTO topics (slug, name, kind, place_key) VALUES ('the-ancient-borderlands-painted-desert', 'The Ancient Borderlands & Painted Desert', 'place', 'geo_hub:1')");
$pdo->exec("INSERT INTO topic_names VALUES ('the ancient borderlands & painted desert', 1, 'The Ancient Borderlands & Painted Desert')");
$before = $pdo->query('SELECT id, hub_id, slug, name, description, status FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$clusters = fn () => $pdo->query('SELECT id, geo_hub_id FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$cl0 = $clusters();

// ---- before the seed: nothing reads as a theme, the pages render as before r3c
$t('before the seed (no columns yet): no themes, and of() is null', Themes::all($pdo) === [] && Themes::of($pdo, 1) === null);

// ---- the columns and tables, safe twice (R34)
Themes::ensure($pdo); Themes::reset(); Themes::ensure($pdo);
$cols = array_column($pdo->query('PRAGMA table_info(geo_hubs)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$t('geo_hubs gains role and topic_id, once (ensure twice)', count(array_intersect($cols, ['role', 'topic_id'])) === 2 && count($cols) === 9, $cols);
$t('theme_links and theme_seed_log are made', (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'theme_links'")->fetchColumn() && (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'theme_seed_log'")->fetchColumn());
$src = (string) file_get_contents("$app/lib/Themes.php");
$t('on MySQL each column is added only when information_schema says it is missing (R34: no IF NOT EXISTS in ALTER TABLE)', str_contains($src, "information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?")
    && !preg_match('/ALTER TABLE[^"]*IF NOT EXISTS/i', $src) && !str_contains($src, 'DELIMITER'));

// ---- the seed
Themes::reset();
$r = Themes::sync($pdo, 'the test');
$t('the seed runs and says what it did', $r['done'] && str_contains($r['note'], '15 themes seeded from regions.md'), $r);
$after = $pdo->query('SELECT id, hub_id, slug, name, description, status FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$t('every row keeps its id, slug, name, description and status: nothing re-keyed or moved', $after === $before, $after);
$t('zone 8 is still named "Gila Country & Copper Corridor"', $pdo->query('SELECT name FROM geo_hubs WHERE id = 8')->fetchColumn() === 'Gila Country & Copper Corridor');
$t('no town changes zone (geography is unchanged until r3d)', $clusters() === $cl0);
$roles = $pdo->query("SELECT id, role FROM geo_hubs ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
$t('the 15 are themes; a zone under another hub is not', count(array_filter($roles, fn ($v) => $v === 'theme')) === 15 && $roles[40] === null, $roles);
$kinds = $pdo->query("SELECT g.id, t.kind FROM geo_hubs g JOIN topics t ON t.id = g.topic_id ORDER BY g.id")->fetchAll(PDO::FETCH_KEY_PAIR);
$t('the two corridors are routes (zones 3 and 8, "Corridor" in the drawn name), the rest subjects: a first value, stored', $kinds[3] === 'route' && $kinds[8] === 'route' && count(array_filter($kinds, fn ($k) => $k === 'subject')) === 13, $kinds);
$t('…and where the kind came from is recorded with the seed ("seeded from the name, editable")', str_contains((string) $pdo->query("SELECT detail FROM theme_seed_log ORDER BY id DESC LIMIT 1")->fetchColumn(), 'seeded from the name, editable'));
$tp1 = $pdo->query('SELECT topic_id FROM geo_hubs WHERE id = 1')->fetchColumn();
$t('the Borderlands\' theme has its own topic, never the guide\'s place topic of the same name', (int) $tp1 !== 1 && $pdo->query("SELECT kind FROM topics WHERE id = 1")->fetchColumn() === 'place'
    && $pdo->query("SELECT place_key FROM topics WHERE id = " . (int) $tp1)->fetchColumn() === 'geo_hub:1');
$t('…and a name lookup still finds the place topic', (int) $pdo->query("SELECT topic_id FROM topic_names WHERE name_key = 'the ancient borderlands & painted desert'")->fetchColumn() === 1);
$data = require "$app/data/zone-towns.php";
$want = array_sum(array_map(fn ($zz) => count($zz['towns']), $data));
$t('each theme lists regions.md\'s towns for it: ' . $want . ' links', (int) $pdo->query("SELECT COUNT(*) FROM theme_links WHERE target_type = 'town'")->fetchColumn() === $want);
$bt = Themes::towns($pdo, 1);
$t('the Borderlands\' towns in regions.md\'s order, St. Johns first', ($bt[0]['name'] ?? '') === 'St. Johns' && ($bt[0]['state'] ?? '') === 'AZ', array_slice($bt, 0, 2));
$wr = array_values(array_filter($bt, fn ($x) => $x['name'] === 'Window Rock'))[0] ?? [];
$t('a town on a nation\'s land carries the nation\'s own name for it, and nothing more (0066)', ($wr['nation'] ?? '') === 'Navajo Nation' && !isset($wr['lat']) && !isset($wr['lon']), $wr);
$t('a town off a nation\'s land carries none', (array_values(array_filter($bt, fn ($x) => $x['name'] === 'Show Low'))[0]['nation'] ?? 'x') === '');
$sl = array_values(array_filter($bt, fn ($x) => $x['name'] === 'Show Low'))[0] ?? [];
$t('a town with a guide links to it; one without, to the directory for it (never a dead end)', ($sl['url'] ?? '') === '/hub/?town=show-low-az' && ($wr['url'] ?? '') === '/directory/?town=Window+Rock&state=AZ', [$sl['url'] ?? '', $wr['url'] ?? '']);

// ---- the pages' reads
Themes::reset();
$all = Themes::all($pdo, 9);
$by = array_column($all, null, 'id');
$t('all(): 15 themes in the hub\'s order, each with its kind\'s word, towns and states', count($all) === 15 && $all[0]['id'] === 1 && $by[3]['kind_label'] === 'Corridor' && $by[1]['kind_label'] === 'Theme'
    && $by[1]['towns'] === count($data['borderlands']['towns']) && $by[1]['states'] === ['AZ', 'NM', 'UT'], $by[1] ?? null);
$t('every theme keeps its address: /hub/?geo=<its slug>', array_map(fn ($x) => $x['url'], $all) === array_map(fn ($s) => '/hub/?geo=' . $s, array_values($zones)));
$t('of(): a theme by its zone\'s id', (Themes::of($pdo, 8)['name'] ?? '') === 'Gila Country & Copper Corridor' && Themes::of($pdo, 40) === null);
$as = Themes::areaStates($pdo, [1, 2, 8]);
$t('By place\'s states come from the towns filed in each area today', $as === [1 => ['AZ'], 2 => ['CO'], 8 => ['AZ']], $as);
$t('the page shows the stored kind, never reads it off the name', !str_contains((string) file_get_contents("$root/website/hub/index.php"), 'orridor/i'));

// ---- safe twice; the places job's backstop
$r = Themes::sync($pdo);
$t('the next run: nothing it reads changed', !$r['done'] && str_contains($r['note'], 'nothing they read changed'), $r);
$n0 = (int) $pdo->query('SELECT COUNT(*) FROM theme_links')->fetchColumn();
$r = Themes::sync($pdo, 'Seed again by the test', true);
$t('Seed again on a seeded set adds nothing twice', $r['done'] && (int) $pdo->query('SELECT COUNT(*) FROM theme_links')->fetchColumn() === $n0 && (int) $pdo->query('SELECT COUNT(*) FROM topics')->fetchColumn() === 16, $r);
$pdo->exec("UPDATE nation_shapes SET loaded_at = '2026-12-31'");
$r = Themes::sync($pdo);
$t('new nation boundaries loaded: it looks again (the nations\' names follow the boundaries)', $r['done'], $r);
// a town regions.md no longer lists is removed (only a link the seed made); one an editor added stays
$pdo->exec("INSERT INTO theme_links (theme_id, target_type, target_key, label, state, weight, source, added_by, added_at) VALUES (1, 'town', 'old town|AZ', 'Old Town', 'AZ', 99, 'curated', 'app/data/zone-towns.php', '2026-12-30'),
    (1, 'link', 'https://example.org/story', 'A story', '', 0, 'curated', 'editor 7', '2026-12-30')");
$r = Themes::sync($pdo, 'the test', true);
$t('a town no longer on regions.md\'s list goes; what an editor attached stays', !$pdo->query("SELECT 1 FROM theme_links WHERE target_key = 'old town|AZ'")->fetchColumn()
    && (bool) $pdo->query("SELECT 1 FROM theme_links WHERE target_type = 'link'")->fetchColumn() && str_contains($r['note'], '1 removed'), $r);

// ---- Undo
$pdo->exec('INSERT INTO topic_facts VALUES (' . (int) $pdo->query('SELECT topic_id FROM geo_hubs WHERE id = 5')->fetchColumn() . ', 77)');   // something filed under Phoenix's theme since
$tp5 = (int) $pdo->query('SELECT topic_id FROM geo_hubs WHERE id = 5')->fetchColumn();
$r = Themes::undo($pdo, 'Undo by the test');
$after = $pdo->query('SELECT id, role, topic_id FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$t('Undo: every row back as it was (role and topic_id empty)', $r['done'] && !array_filter($after, fn ($x) => $x['role'] !== null || $x['topic_id'] !== null), $r);
$t('…the seed\'s town links gone, the one it removed put back, the editor\'s kept', (int) $pdo->query("SELECT COUNT(*) FROM theme_links WHERE added_by = 'app/data/zone-towns.php'")->fetchColumn() === 1
    && (bool) $pdo->query("SELECT 1 FROM theme_links WHERE target_key = 'old town|AZ'")->fetchColumn() && (bool) $pdo->query("SELECT 1 FROM theme_links WHERE target_type = 'link'")->fetchColumn());
$t('…the topics it made deleted, except one with a fact filed under it since (kept, and said)', (int) $pdo->query("SELECT COUNT(*) FROM topics")->fetchColumn() === 2
    && (bool) $pdo->query("SELECT 1 FROM topics WHERE id = $tp5")->fetchColumn() && str_contains($r['note'], "topic $tp5 kept"), $r);
$t('…the place topic untouched', $pdo->query("SELECT kind FROM topics WHERE id = 1")->fetchColumn() === 'place');
$t('…and the rows, names, slugs and statuses are as they were before r3c', $pdo->query('SELECT id, hub_id, slug, name, description, status FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $before);
Themes::reset();
$t('after Undo the pages read no themes (they render as before r3c)', Themes::all($pdo) === [] && Themes::of($pdo, 1) === null);
$r = Themes::sync($pdo);
$t('the places job leaves undone themes alone', !$r['done'] && str_contains($r['note'], 'undone'), $r);
$r = Themes::undo($pdo, 'the test');
$t('Undo twice: nothing to undo', !$r['done'] && str_contains($r['note'], 'Nothing to undo'), $r);
$pdo->exec("DELETE FROM theme_links WHERE target_key = 'old town|AZ'");
$r = Themes::sync($pdo, 'Seed again by the test', true);
Themes::reset();
$t('Seed again puts them back, Phoenix\'s kept topic its own again', $r['done'] && count(Themes::all($pdo)) === 15 && (int) $pdo->query('SELECT topic_id FROM geo_hubs WHERE id = 5')->fetchColumn() === $tp5
    && (int) $pdo->query("SELECT COUNT(*) FROM topics WHERE kind IN ('subject', 'route')")->fetchColumn() === 15, $r);

// ---- every old /hub/?geo=<slug> still resolves (no 404), seeded and undone alike: the page's own lookup (PlaceScope, as Guides::fromQuery)
require_once "$app/lib/PlaceScope.php";
$miss = []; foreach ($zones as $slug) { $sc = PlaceScope::resolve($pdo, ['geo' => $slug]); if (!$sc || !$sc['found'] || $sc['level'] !== 'geo_hub') $miss[] = $slug; }
$t('every one of the 15 old ?geo= slugs resolves to its own row', !$miss, $miss);

// ---- r3c2: "Part of" tags on an area's and a town's page (theme_links; no new data)
Themes::reset(); Themes::sync($pdo, 'Seed again by the test', true); Themes::reset();
$pdo->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip) VALUES (50, 11, 'bluff', 'Bluff', '84512')");
$pdo->exec("INSERT INTO anchors VALUES (2, 50, 'bluff-ut', 'Bluff', 'UT'), (3, 2, 'window-rock-az', 'Window Rock', 'AZ')");
$pdo->exec("UPDATE anchors SET cluster_id = 2 WHERE id = 3");
$names = fn (array $tags) => array_column($tags, 'name');
$bt = Themes::forTown($pdo, 'Bluff', 'UT');
$t('a town is tagged with every theme that lists it (Bluff: two), in the hub\'s order', $names($bt) === ['The Ancient Borderlands & Painted Desert', 'Moab & Canyonlands Red-Rock'], $bt);
$t('…each tag links to its theme\'s page (/hub/?geo=<slug>) and carries the stored kind\'s label', ($bt[0]['url'] ?? '') === '/hub/?geo=ancient-borderlands' && ($bt[1]['url'] ?? '') === '/hub/?geo=moab-canyonlands' && ($bt[0]['kind_label'] ?? '') === 'Theme', $bt);
$pdo->exec("UPDATE topics SET kind = 'route' WHERE id = (SELECT topic_id FROM geo_hubs WHERE id = 11)"); Themes::reset();
$t('…the kind is the stored one (a CMO change to Corridor shows as Corridor)', (Themes::forTown($pdo, 'Bluff', 'UT')[1]['kind_label'] ?? '') === 'Corridor');
$pdo->exec("UPDATE topics SET kind = 'subject' WHERE id = (SELECT topic_id FROM geo_hubs WHERE id = 11)"); Themes::reset();
$t('a town in one theme gets one tag; a town in none gets none', $names(Themes::forTown($pdo, 'Show Low', 'AZ')) === ['The Ancient Borderlands & Painted Desert'] && Themes::forTown($pdo, 'Nowhere', 'AZ') === [] && Themes::forTown($pdo, '', '') === []);
$ma = Themes::forArea($pdo, 11);
$t('an area is tagged with the other themes touching the towns filed in it (Moab, holding Bluff: the Borderlands), never its own', $names($ma) === ['The Ancient Borderlands & Painted Desert'] && ($ma[0]['url'] ?? '') === '/hub/?geo=ancient-borderlands', $ma);
$t('…an area whose towns no other theme lists gets no tag (the Borderlands: its own theme only)', Themes::forArea($pdo, 1) === [] && Themes::forArea($pdo, 0) === []);
$pdo->exec("UPDATE micro_clusters SET name = 'The Show Low District' WHERE id = 1");
$sc = Themes::forCluster($pdo, 1);
$t('r3c3: a community is tagged with the themes of the towns anchored in it, by cluster id (The Show Low District: the Borderlands), its own area\'s kept', $names($sc) === ['The Ancient Borderlands & Painted Desert'] && ($sc[0]['url'] ?? '') === '/hub/?geo=ancient-borderlands' && array_keys($sc[0]) === ['id', 'name', 'kind', 'kind_label', 'url'], $sc);
$t('…a community holding a town in two themes gets both (Bluff\'s cluster), in the hub\'s order', $names(Themes::forCluster($pdo, 50)) === ['The Ancient Borderlands & Painted Desert', 'Moab & Canyonlands Red-Rock']);
$t('…a community with no anchored town, or no id, gets none', Themes::forCluster($pdo, 3) === [] && Themes::forCluster($pdo, 0) === [] && Themes::forCluster($pdo, 999) === []);
$t('…its display name is never matched: renaming it changes nothing', $names(Themes::forCluster($pdo, 1)) === $names($sc));
$spy = new class('sqlite::memory:') extends PDO { public int $n = 0; public ?PDO $real = null; public function prepare($sql, $o = []): PDOStatement|false { $this->n++; return $this->real->prepare($sql, $o); } public function query($sql, $mode = null, ...$a): PDOStatement|false { $this->n++; return $this->real->query($sql); } };
$spy->real = $pdo; Themes::all($pdo); $spy->n = 0; Themes::forCluster($spy, 1);
$t('…one query per page (all() already held)', $spy->n === 1, $spy->n);
$wr = Themes::forTown($pdo, 'Window Rock', 'AZ');
$wt = array_values(array_filter(Themes::towns($pdo, 1), fn ($x) => $x['name'] === 'Window Rock'));
$t('a town on a nation\'s land: its tags are theme names only, and its theme card the nation\'s own name only (0066)', $names($wr) === ['The Ancient Borderlands & Painted Desert'] && count($wt) === 1 && $wt[0]['nation'] === 'Navajo Nation'
    && array_keys($wr[0]) === ['id', 'name', 'kind', 'kind_label', 'url'], [$wr, $wt]);
Themes::undo($pdo, 'the test'); Themes::reset();
$t('after Undo: no tags anywhere (the pages render as before r3c)', Themes::forTown($pdo, 'Bluff', 'UT') === [] && Themes::forArea($pdo, 11) === [] && Themes::forCluster($pdo, 1) === [] && Themes::forCluster($pdo, 50) === []);
Themes::sync($pdo, 'Seed again by the test', true); Themes::reset();
$t('Seed again: the tags come back', count(Themes::forTown($pdo, 'Bluff', 'UT')) === 2 && count(Themes::forCluster($pdo, 50)) === 2);
$bad2 = new PDO('sqlite::memory:'); $bad2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); Themes::reset();
$t('the tag reads never throw (no tables: none)', Themes::forTown($bad2, 'Bluff', 'UT') === [] && Themes::forArea($bad2, 11) === [] && Themes::forCluster($bad2, 1) === []);
Themes::reset();

// ---- a failure is a ticket
$bad = new PDO('sqlite::memory:'); $bad->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Themes::reset();
$r = Themes::sync($bad);
$t('a failed seed opens one ticket (stable id) and says so; it never throws', !$r['done'] && str_contains($r['note'], 'a ticket is open') && (SupportIntake::$got[0]['id'] ?? '') === 'themes-seed-failed', $r);

// ---- "Coming soon" is the hub's, in every visitor list: tools/place-tests/zones-coming-soon.php (r3c)

// ---- the hub page (r3c2): one Areas list, no switch; the theme page as r3c built it; the tags on area and town pages
$hub = (string) file_get_contents("$root/website/hub/index.php");
$t('no By place | By theme switch is rendered: no switch, no second list, nothing reads ?by=', !str_contains($hub, '>By place</a>') && !str_contains($hub, '>By theme</a>') && !str_contains($hub, 'data-by-list="theme"')
    && !str_contains($hub, "\$_GET['by']") && !str_contains($hub, 'data-by="'));
$t('?by=theme lands on the same single Areas list: one list, rendered whatever the query says', substr_count($hub, '<div class="gd-next" data-by-list>') === 1 && !preg_match('/\$_(GET|REQUEST)\[.by.\]/', $hub));
$t('…one filter (state) over the areas, and a way back when none match', substr_count($hub, '<select data-by-state') === 1 && str_contains($hub, 'data-by-all>Show all states'));
$t('the tags: "Part of:" on an area\'s page (forArea) and a town\'s (forTown), each to its theme\'s page with the stored kind', str_contains($hub, 'Themes::forArea($pdo, (int) $p[\'id\'])') && str_contains($hub, 'Themes::forTown($pdo, (string) $p[\'name\'], (string) $p[\'state\'])')
    && str_contains($hub, '<span>Part of:</span>') && str_contains($hub, "tv_e(\$po['url'])") && str_contains($hub, "tv_e(\$po['kind_label'])"));
$t('r3c3: a community\'s page shows them too (forCluster by its id), never matched on its display name', str_contains($hub, "\$p['level'] === 'cluster' ? Themes::forCluster(\$pdo, (int) \$p['id'])") && !preg_match('/forCluster\([^)]*name/', $hub));
$t('the theme page: "Towns on this theme" (or corridor), the stored kind and its states in the header', str_contains($hub, "'Towns on this ' . strtolower(\$theme['kind_label'])") && str_contains($hub, "\$theme ? \$theme['kind_label'] : \$p['kind']") && str_contains($hub, 'Spans '));
$t('no pin, coordinates or directions for a town on a nation\'s land: its card is its name, state and the nation\'s land', str_contains($hub, "tv_e(\$tw['nation']) . ' land</small>'") && !preg_match('/\$tw\[.(lat|lon)/', $hub));
$t('no browser dialogs (R24)', !preg_match('/\b(alert|confirm|prompt)\(/', $hub . $src));

// ---- the Thresholds register (moves 972, 996, 997)
require_once "$app/lib/Thresholds.php";
$g = Thresholds::GATES;
$keys = ['nearby_dense_minutes' => 15, 'nearby_middle_minutes' => 30, 'nearby_rural_minutes' => 60, 'nearby_dense_per_sqmi' => 1000, 'nearby_rural_per_sqmi' => 100, 'zone_seed_dense_minutes' => 30,
    'zone_seed_middle_minutes' => 45, 'zone_seed_rural_minutes' => 90, 'zone_county_split_minutes' => 90, 'zone_pull_tourism_w' => 0.5, 'zone_pull_landmark_w' => 0.5, 'zone_pull_lodging_w' => 0.25,
    'zone_pull_seasonal_w' => 0.25, 'zone_leg_settle_hours' => 24];
$bad = []; foreach ($keys as $k => $v) if (($g[$k][1] ?? '') !== 'number' || ($g[$k][2] ?? null) !== $v || strlen($k) > 40) $bad[] = $k;
$t('the register holds r3a\'s and r3b\'s values unchanged, and the leg age (24 h), each named by what it gates', !$bad, $bad);
require_once "$app/lib/TownNearby.php";
require_once "$app/lib/ZoneSuggester.php";
$t('TownNearby reads them (the defaults when the register can\'t be read)', TownNearby::bands($pdo) === TownNearby::BANDS && TownNearby::lines($pdo) === [1000, 100]);
$zp = ZoneSuggester::params($pdo);
$t('ZoneSuggester reads them: the same parameters r3b\'s snapshots keep', $zp['seed_min'] === ZoneSuggester::SEED_MIN && $zp['county_split'] === 90 && $zp['tourism_w'] === 0.5 && $zp['seasonal_w'] === 0.25, $zp);

// ---- r3d1 (planning Go, move 1075) -----------------------------------------------------------------------------------------------------------
Themes::reset();
Themes::undo($pdo, 'test'); Themes::reset();
$r = Themes::sync($pdo, 'test', true); Themes::reset();   // seed 1 (Seed again)
$s1 = Themes::last($pdo);
$xid = (int) (($s1['detail']['links_made'] ?? [])[0] ?? 0);
$x = $pdo->query('SELECT * FROM theme_links WHERE id = ' . $xid)->fetch(PDO::FETCH_ASSOC) ?: null;
$others = (int) $pdo->query('SELECT COUNT(*) FROM theme_links')->fetchColumn() - count($s1['detail']['links_made'] ?? []);   // links no seed since the last Undo made (earlier checks')
// seed 2, as the seed writes it when regions.md drops a town: the link deleted, the whole row kept in links_removed
$pdo->prepare('DELETE FROM theme_links WHERE id = ?')->execute([(int) $x['id']]);
$pdo->prepare("INSERT INTO theme_seed_log (action, seen, detail, note, by_who, at) VALUES ('seed', 'x', ?, 'seed 2', 'test', '2026-12-31 03:00:00')")
    ->execute([json_encode(['themes' => [], 'links_made' => [], 'links_removed' => [$x], 'missing' => []])]);
$u = Themes::undo($pdo, 'test'); Themes::reset();
$left = (int) $pdo->query('SELECT COUNT(*) FROM theme_links WHERE id = ' . $xid)->fetchColumn() + (int) $pdo->query('SELECT COUNT(*) FROM theme_links')->fetchColumn() - $others;
$t('1028: two seeds and one Undo leave no orphan (the removed link comes back with its old id, so seed 1\'s Undo deletes it)', $r['done'] && $x !== null && $u['done'] && $xid > 0 && $left === 0, ['left' => $left, 'undo' => $u]);
$pdo->prepare("INSERT INTO theme_seed_log (action, seen, detail, note, by_who, at) VALUES ('seed', 'y', ?, 'seed 3', 'test', '2026-12-31 03:01:00')")
    ->execute([json_encode(['themes' => [], 'links_made' => [], 'links_removed' => [$x], 'missing' => []])]);
Themes::undo($pdo, 'test'); Themes::reset();
$t('…and a link an Undo puts back has the id it had', (int) $pdo->query('SELECT id FROM theme_links WHERE id = ' . (int) $x['id'])->fetchColumn() === (int) $x['id']);
$pdo->exec('DELETE FROM theme_links');
Themes::sync($pdo, 'test', true); Themes::reset();

// the index (move 1051), safe twice
Themes::ensure($pdo); Themes::reset(); Themes::ensure($pdo);
$ix = array_column($pdo->query('PRAGMA index_list(theme_links)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$cols = array_column($pdo->query('PRAGMA index_info(theme_target_key)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$t('1051: theme_links is indexed on (target_type, target_key), once (ensure twice)', count(array_keys($ix, 'theme_target_key', true)) === 1 && $cols === ['target_type', 'target_key'], [$ix, $cols]);

// towns(): one anchors query for the whole list (move 1028)
final class CountStmt extends PDOStatement { public static array $ran = []; protected function __construct() {} #[\ReturnTypeWillChange] public function execute($a = null) { self::$ran[] = $this->queryString; return parent::execute($a); } }
final class CountPdo extends PDO { public array $sql = []; #[\ReturnTypeWillChange] public function prepare($q, $o = []) { $this->sql[] = $q; return parent::prepare($q, $o); } }
$cp = new CountPdo('sqlite::memory:'); $cp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $cp->setAttribute(PDO::ATTR_STATEMENT_CLASS, [CountStmt::class]);
$cp->exec('CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT)');
$cp->exec('CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT)');
Themes::reset(); Themes::ensure($cp);
$cp->exec("INSERT INTO anchors VALUES (1, 1, 'show-low-az', 'Show Low', 'AZ'), (2, 3, 'bluff-ut', 'Bluff', 'UT'), (3, 4, 'bluff-ut-2', 'Bluff', 'UT'), (4, 5, 'globe-az', 'Globe', 'AZ'), (5, 6, 'globe-nm', 'Globe', 'NM')");
$li = $cp->prepare("INSERT INTO theme_links (theme_id, target_type, target_key, label, state, weight, added_at) VALUES (1, 'town', ?, ?, ?, ?, '2026-12-31')");
foreach ([['show low|AZ', 'Show Low', 'AZ'], ['bluff|UT', 'Bluff', 'UT'], ['globe|AZ', 'Globe', 'AZ'], ['zuni|NM', 'Zuni', 'NM']] as $i => $row) $li->execute([$row[0], $row[1], $row[2], $i]);
$cp->sql = []; CountStmt::$ran = [];
$tw = Themes::towns($cp, 1);
$aq = count(array_filter(CountStmt::$ran, fn ($q) => stripos($q, 'FROM anchors') !== false));
$t('1028: a theme\'s towns read anchors in one query, not one per town', $aq === 1, CountStmt::$ran);
$t('…each to its guide by name and state (the first anchor wins; Globe AZ, not Globe NM), else the directory (R26)', array_column($tw, 'url') === ['/hub/?town=show-low-az', '/hub/?town=bluff-ut', '/hub/?town=globe-az', '/directory/?town=Zuni&state=NM'], array_column($tw, 'url'));

// clusterIds: a theme's towns' communities through theme_links (what a theme page reads once r3d2 files its towns under computed zones)
Themes::reset();
$sl = (int) $pdo->query("SELECT cluster_id FROM anchors WHERE slug = 'show-low-az'")->fetchColumn();
$want = array_map('intval', $pdo->query("SELECT DISTINCT a.cluster_id FROM theme_links l JOIN anchors a ON a.name = l.label AND a.state = l.state WHERE l.theme_id = 1 AND l.target_type = 'town' ORDER BY a.cluster_id")->fetchAll(PDO::FETCH_COLUMN));
$t('clusterIds: a theme\'s towns\' communities, by their anchors\' name and state (Borderlands: Show Low\'s among them), ints', Themes::clusterIds($pdo, 1) === $want && in_array($sl, $want, true), [Themes::clusterIds($pdo, 1), $want]);
$none = new PDO('sqlite::memory:'); $none->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); Themes::reset();
$t('…none for an area that isn\'t a theme, or on a failure', Themes::clusterIds($pdo, 40) === [] && Themes::clusterIds($none, 1) === []);
$scope = (string) file_get_contents("$app/lib/PlaceScope.php"); $gd = (string) file_get_contents("$app/lib/Guides.php");
$t('a theme\'s listings, centre, communities and ZIPs take in its towns\' communities (PlaceScope, Guides::place and ::children, the hub page)', str_contains($scope, 'WHERE hc.geo_hub_id = $id)" . self::themeTowns($pdo, $id)')
    && substr_count($gd, 'Themes::clusterIds(') === 2 && str_contains($hub, "Themes::clusterIds(\$pdo, (int) \$p['id'])"));

// the register's defaults are the constants (move 1028)
$t('1028: the register\'s defaults equal the code\'s constants (SEED_MIN, COUNTY_SPLIT, the pull weights, the bands)', $g['zone_seed_dense_minutes'][2] === ZoneSuggester::SEED_MIN['dense'] && $g['zone_seed_middle_minutes'][2] === ZoneSuggester::SEED_MIN['middle']
    && $g['zone_seed_rural_minutes'][2] === ZoneSuggester::SEED_MIN['rural'] && $g['zone_county_split_minutes'][2] === ZoneSuggester::COUNTY_SPLIT && $g['zone_pull_tourism_w'][2] === ZoneSuggester::TOURISM_W
    && $g['zone_pull_landmark_w'][2] === ZoneSuggester::LANDMARK_W && $g['zone_pull_lodging_w'][2] === ZoneSuggester::LODGING_W && $g['zone_pull_seasonal_w'][2] === ZoneSuggester::SEASONAL_W
    && [$g['nearby_dense_minutes'][2], $g['nearby_middle_minutes'][2], $g['nearby_rural_minutes'][2]] === array_values(TownNearby::BANDS));

// At a glance stays story only (the Guard's note, move 1028; 0066)
$descNow = $pdo->query('SELECT id, description FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$t('1028: the seeds leave each area\'s own "At a glance" words as they were', $descNow === array_column($before, 'description', 'id'));
$t('…and the page shows them as story only: escaped text in a paragraph, no pin, coordinates or directions', str_contains($hub, "'<div class=\"gd-w\"><p>' . tv_e(\$p['about']) . '</p></div>'") && !preg_match('/\$glance[^;]*\$p\[.(lat|lon)/', $hub));

// the hero (move 1069; R17, 0058 §11) and the In-area chip (the PM's conditions (2)-(3), move 1075)
$t('1069: the hero has no trail (no breadcrumbs): the guide page passes none', !preg_match("/'trail'\s*=>/", $hub));
$t('…a community\'s and a town\'s page say where they are with one "In <area>" chip, the area from its own chain (today\'s only)', str_contains($hub, "if (in_array(\$p['level'], ['cluster', 'town', 'sub'], true)) foreach (\$parents as \$pa) if ((\$pa['level'] ?? '') === 'geo_hub') { \$inArea = \$pa; break; }")
    && substr_count($hub, 'class="gd-in"') === 1);
$t('…and that area\'s own theme isn\'t named twice', str_contains($hub, "array_filter(\$partOf, fn (\$po) => (int) \$po['id'] !== (int) \$inArea['id'])"));

// design gate (move 1078): the theme tag shows whenever the page's area isn't that theme; "Part of:" and its tags are one group
$tagsCode = (function (string $src) { $a = strpos($src, "<?php // r3c2: the themes this area or town is part of"); return substr($src, $a, strpos($src, '<div class="gd-fc"', $a) - $a); })($hub);
$tagsFor = function (array $p, array $parents) use ($pdo, $tagsCode): string { if (!function_exists('tv_e')) { function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
    ob_start(); eval('?>' . $tagsCode); return (string) ob_get_clean(); };
Themes::reset();
$sl = (int) $pdo->query("SELECT cluster_id FROM anchors WHERE slug = 'show-low-az'")->fetchColumn();
$com = ['level' => 'cluster', 'id' => $sl, 'name' => 'The Show Low District', 'state' => 'AZ'];
$hubRow = ['level' => 'hub', 'id' => 9, 'name' => 'Ancient America', 'url' => '/hub/?hub=ancient-america'];
$asTheme = $tagsFor($com, [['level' => 'geo_hub', 'id' => 1, 'name' => 'The Ancient Borderlands & Painted Desert', 'url' => '/hub/?geo=ancient-borderlands'], $hubRow]);
$asZone = $tagsFor($com, [['level' => 'geo_hub', 'id' => 77, 'name' => 'Show Low area', 'url' => '/hub/?geo=show-low-az'], $hubRow]);
$t('design (move 1078): while the area is the theme (r3c\'s 15), the In chip names it and no Part of tag repeats it', str_contains($asTheme, 'class="gd-in" href="/hub/?geo=ancient-borderlands"') && !str_contains($asTheme, 'Part of:'), $asTheme);
$t('…and once the page\'s area isn\'t that theme (r3d2\'s computed zone), the theme\'s Part of tag shows again', str_contains($asZone, 'class="gd-in" href="/hub/?geo=show-low-az"') && str_contains($asZone, '<span class="gd-pf"><span>Part of:</span><a href="/hub/?geo=ancient-borderlands">'), $asZone);
$t('…"Part of:" and its tags are one group, the label kept beside its first tag (they wrap together at 390)', str_contains($asZone, '<span class="gd-pg"><span class="gd-pf"><span>Part of:</span>') && str_contains($hub, '.gd-part .gd-pg{display:inline-flex;flex-wrap:wrap'));

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
