<?php
// decisions/0170 build order 1 (support #326, place-funnel-0170): the one place resolver, no default hub.
// php tools/place-tests/place-resolver.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceResolver.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/app/lib/PlaceResolver.php")) { fwrite(STDERR, "usage: php place-resolver.php <tree with app/ and website/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

if (!class_exists('Database')) { final class Database { static function t(string $n): string { return $n; } static function transaction(callable $f) { return $f(new PDO('sqlite::memory:')); } } }
require_once "$app/lib/CrawlerIngest.php";
require_once "$app/lib/PlaceResolver.php";

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
$pdo->sqliteCreateFunction('JSON_CONTAINS', fn ($doc, $val) => in_array(json_decode((string) $val, true), (array) json_decode((string) $doc, true), true) ? 1 : 0);
$pdo->sqliteCreateFunction('JSON_ARRAY_APPEND', fn ($doc, $path, $val) => json_encode(array_merge((array) json_decode((string) $doc, true), [$val])));
$pdo->exec('CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT)');
$pdo->exec('CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)');
$pdo->exec('CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, status TEXT, sort_order INT)');
$pdo->exec('CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)');
$pdo->exec('CREATE TABLE search_demand (day TEXT, state TEXT, county TEXT, town TEXT, anchor TEXT, dest TEXT, inside INT, n INT)');
$pdo->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9), (12, 'test-plains', 'Test Plains Hub', 12)");
$pdo->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (12, 'TX', 'Taylor', NULL), (9, 'AZ', 'Mohave', NULL), (9, 'AZ', 'Yavapai', 6)");   // the hubs' own counties (PlaceScope reads them)
$zones = ['The Ancient Borderlands & Painted Desert' => 'ancient-borderlands', 'Mesa Verde & San Juan Basin' => 'mesa-verde-san-juan', 'Rio Grande & Taos/Santa Fe Corridor' => 'rio-grande-taos-santa-fe',
    'Albuquerque Metropolitan Core' => 'albuquerque-metro', 'Phoenix Metropolitan Core' => 'phoenix-metro', 'Bradshaw, Prescott & Verde Transition' => 'prescott-verde', 'Flagstaff, Grand Canyon & The Colorado Rim' => 'flagstaff-grand-canyon',
    'Gila Country & Copper Corridor' => 'gila-copper', 'Southern Desert & Tucson Basin' => 'tucson-basin', 'Historic Old West & Border Frontier' => 'old-west-border', 'Moab & Canyonlands Red-Rock' => 'moab-canyonlands',
    'High Plateaus & Canyon Gateway' => 'high-plateaus', 'Salt Lake Front Core' => 'salt-lake-front', 'Denver Front Range Core' => 'denver-front-range', 'Wasatch, Pioneer & Dinosaur Heartland' => 'wasatch-dinosaur'];
$i = 0; $ins = $pdo->prepare('INSERT INTO geo_hubs VALUES (?, 9, ?, ?, ?, ?)');
foreach ($zones as $name => $slug) { $i++; $ins->execute([$i, $slug, $name, $i === 1 ? 'active' : 'planned', $i]); }
$z = $pdo->prepare('INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([
    ['85901', 'Show Low', 'AZ', 'Navajo', 34.2542, -110.0298, 11000], ['85935', 'Pinetop', 'AZ', 'Navajo', 34.1317, -109.9406, 4000],
    ['85936', 'St Johns', 'AZ', 'Apache', 34.5058, -109.3609, 3500],
    ['87101', 'Albuquerque', 'NM', 'Bernalillo', 35.1995, -106.6446, 60000], ['87102', 'Albuquerque', 'NM', 'Bernalillo', 35.0820, -106.6480, 60000],
    ['87015', 'Edgewood', 'NM', 'Santa Fe', 35.0614, -106.1914, 6000], ['87501', 'Santa Fe', 'NM', 'Santa Fe', 35.6870, -105.9378, 40000],
    ['87056', 'Stanley', 'NM', 'Santa Fe', 35.1500, -105.9700, 400], ['87010', 'Cerrillos', 'NM', 'Santa Fe', 35.4400, -106.1200, 300],
    ['84512', 'Bluff', 'UT', 'San Juan', 37.2836, -109.5521, 300], ['84511', 'Blanding', 'UT', 'San Juan', 37.6244, -109.4787, 3500],
    ['84531', 'Mexican Hat', 'UT', 'San Juan', 37.1489, -109.8573, 30], ['84532', 'Moab', 'UT', 'Grand', 38.5733, -109.5498, 5000],
    ['85364', 'Yuma', 'AZ', 'Yuma', 32.6927, -114.6277, 90000], ['79601', 'Abilene', 'TX', 'Taylor', 32.4487, -99.7331, 30000],
    ['86401', 'Kingman', 'AZ', 'Mohave County', 35.1894, -114.0530, 30000], ['99501', 'Anchorage', 'AK', 'Anchorage', 61.2181, -149.9003, 20000],
    ['86333', 'Mayer', 'AZ', 'Yavapai', 34.4, -112.2, 2000],
] as $r) $z->execute($r);
$pdo->exec("INSERT INTO micro_clusters (geo_hub_id, slug, name, primary_zip, associated_zips, center_lat, center_lon, source, confidence_score) VALUES (1, 'show-low', 'Greater Show Low', '85901', '[\"85901\"]', 34.2542, -110.0298, 'manual', 1)");
// the Albuquerque mix-up as it is on live: one seeded under the Ancient Borderlands (release 2 merges it, with Undo)
$pdo->exec("INSERT INTO micro_clusters (geo_hub_id, slug, name, primary_zip, associated_zips, center_lat, center_lon, source, confidence_score) VALUES (1, 'cluster-auto-albuquerque', 'Albuquerque (auto-seeded, needs review)', '87120', '[\"87120\"]', 35.1, -106.7, 'automated_seed', 1)");

(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); $r->setAccessible(true); $r->setValue(null, true); })();   // SQLite has no SHOW COLUMNS

// ---- zone geography: regions.md's towns through zip_coordinates
$chk = PlaceResolver::check($pdo);
$t('all 15 zones are found in geo_hubs by their names', count(array_filter($chk, fn ($c) => $c['geo_hub_id'] !== null)) === 15, array_column(array_filter($chk, fn ($c) => $c['geo_hub_id'] === null), 'key'));
$t('a zone\'s geography is its towns\' ZIPs (the Albuquerque zone: 2 ZIPs of Albuquerque, 1 of Edgewood)', ($chk[3]['zips'] ?? 0) === 3, $chk[3] ?? null);
$t('a town not in our locations data is reported, not guessed (Rio Rancho)', in_array('Rio Rancho, NM', $chk[3]['missing'] ?? [], true));
$t('"St. Johns" in regions.md is "St Johns" in the ZIP list', PlaceResolver::townKey('St. Johns', 'AZ') === PlaceResolver::townKey('St Johns', 'az') && PlaceResolver::townKey('Española', 'NM') === PlaceResolver::townKey('Espanola', 'NM'));

$zf = fn (string $zip) => PlaceResolver::zoneFor($pdo, $zip);
$t('a town\'s own ZIP: Albuquerque 87102 → the Albuquerque zone (planned)', ($r = $zf('87102'))['level'] === 'zone' && $r['zone_slug'] === 'albuquerque-metro' && $r['zone_status'] === 'planned', $r);
$t('a county one zone\'s towns sit in: Pinetop (Navajo County) → the Ancient Borderlands', ($r = $zf('85935'))['zone_slug'] === 'ancient-borderlands', $r);
$t('a county two zones share goes to the nearest of their towns in it: Stanley (Santa Fe County, by Edgewood) → Albuquerque', ($r = $zf('87056'))['zone_slug'] === 'albuquerque-metro' && str_contains($r['why'], 'Edgewood'), $r);
$t('…and Cerrillos (Santa Fe County, by Santa Fe) → the Rio Grande corridor', ($r = $zf('87010'))['zone_slug'] === 'rio-grande-taos-santa-fe', $r);
$t('a town regions.md lists in two zones (Bluff, 1C and 11B) goes to the zone with more towns in its county: Moab & Canyonlands', ($r = $zf('84512'))['zone_slug'] === 'moab-canyonlands' && str_contains($r['why'], 'also listed under'), $r);
$t('in Ancient America\'s states but no zone\'s county (Yuma) → the hub, no zone', ($r = $zf('85364'))['level'] === 'hub' && $r['hub'] === 'Ancient America' && $r['geo_hub_id'] === null, $r);
$t('a county another hub has (Abilene, Taylor County, TX) → that hub, no zone (0170 §5\'s note: the other hubs exist)', ($r = $zf('79601'))['level'] === 'hub' && $r['hub'] === 'Test Plains Hub' && $r['geo_hub_id'] === null, $r);
$t('hub_counties matched whether it says "Mohave" or zip_coordinates says "Mohave County" (Kingman → Ancient America)', ($r = $zf('86401'))['level'] === 'hub' && $r['hub'] === 'Ancient America', $r);
$t('a county row naming a zone (Yavapai → zone 6) places there when the towns\' geography already agrees', ($r = $zf('86333'))['zone_slug'] === 'prescott-verde', $r);
$t('outside every hub (Anchorage, AK) → "no hub yet", never the Ancient Borderlands', ($r = $zf('99501'))['level'] === 'none' && $r['geo_hub_id'] === null && str_contains($r['why'], 'no hub yet'), $r);
$t('a ZIP not in our locations data → no zone, said so', ($r = $zf('99999'))['level'] === 'none' && str_contains($r['why'], 'locations data'), $r);

// ---- the cascade, writing
$count = fn (string $w = '1=1') => (int) $pdo->query("SELECT COUNT(*) FROM micro_clusters WHERE $w")->fetchColumn();
$t('an existing town first: 85901 → Greater Show Low', CrawlerIngest::resolveMicroClusterId($pdo, '85901') === 1);
$t('a ZIP no town lists joins the nearest town with room in its zone: Pinetop → Greater Show Low', CrawlerIngest::resolveMicroClusterId($pdo, '85935') === 1 && $count() === 2);
$abq = CrawlerIngest::resolveMicroClusterId($pdo, '87101');
$t('Albuquerque 87101 seeds its town in the Albuquerque zone, planned or not, never under the Ancient Borderlands', $abq > 2 && $count("id = $abq AND geo_hub_id = 4 AND name = 'Albuquerque (auto-seeded, needs review)'") === 1);
$t('Albuquerque 87102 joins that town (same town, past the population ceiling): no second Albuquerque', CrawlerIngest::resolveMicroClusterId($pdo, '87102') === $abq && $count("geo_hub_id = 4") === 1);
$t('the one mis-filed under the Ancient Borderlands is left for release 2\'s merge, never deleted here', $count("slug = 'cluster-auto-albuquerque' AND geo_hub_id = 1") === 1);
$before = $count();
$p = PlaceResolver::place($pdo, '79601');
$t('Abilene: at its hub, no town, no cluster made, never the Ancient Borderlands', $p['cluster_id'] === 0 && $p['level'] === 'hub' && $count() === $before, $p);
$p = PlaceResolver::place($pdo, '99501');
$t('Anchorage: "no hub yet" (a valid answer), nothing made', $p['cluster_id'] === 0 && $p['level'] === 'none' && $count() === $before, $p);
$d = $pdo->query("SELECT state, county, town, dest, inside, n FROM search_demand ORDER BY state")->fetchAll(PDO::FETCH_ASSOC);
$t('…both counted as demand by place (dest find; outside)', count($d) === 2 && $d[1]['dest'] === 'find' && $d[1]['town'] === 'Abilene' && $d[1]['county'] === 'Taylor' && (int) $d[1]['inside'] === 0 && $d[0]['town'] === 'Anchorage', $d);
$p = PlaceResolver::place($pdo, '85364');
$t('Yuma: no town, at the hub, counted', $p['cluster_id'] === 0 && $p['level'] === 'hub' && $count() === $before && (int) $pdo->query("SELECT COUNT(*) FROM search_demand WHERE town = 'Yuma'")->fetchColumn() === 1, $p);
$t('no ZIP: nothing placed, nothing made', CrawlerIngest::resolveMicroClusterId($pdo, '') === 0 && CrawlerIngest::resolveMicroClusterId($pdo, '0') === 0 && $count() === $before);

// ---- the review card's panel offers only the ZIP's own zone's clusters (the PM's design review, #326)
require_once "$app/lib/crawler/IntakeClusters.php";
$pn = IntakeClusters::panel($pdo, '87102');
$t('panel: ZIP 87102 is covered by its Albuquerque-zone town now; its zone is named', ($pn['zone']['level'] ?? '') === 'zone' && ($pn['zone']['geo_hub_id'] ?? 0) === 4, $pn['zone'] ?? null);
$pn = IntakeClusters::panel($pdo, '87015');
$t('panel: Edgewood is offered only the Albuquerque zone\'s clusters, never the one mis-filed under the Ancient Borderlands', $pn['nearby'] !== [] && array_unique(array_column($pn['nearby'], 'geo_hub_id')) === [4], array_map(fn ($n) => [$n['name'], $n['geo_hub_id']], $pn['nearby']));
$pn = IntakeClusters::panel($pdo, '79601');
$t('panel: Abilene (its hub, no zone) is offered no cluster at all; its hub is named', $pn['nearby'] === [] && $pn['zone']['level'] === 'hub' && $pn['zone']['name'] === 'Test Plains Hub');
$pn = IntakeClusters::panel($pdo, '99501');
$t('panel: Anchorage (no hub yet) is offered no cluster at all', $pn['nearby'] === [] && $pn['zone']['level'] === 'none');
$pn = IntakeClusters::panel($pdo, '85364');
$t('panel: Yuma (the hub, no zone) is offered no cluster at all', $pn['nearby'] === [] && $pn['zone']['level'] === 'hub');
$li = (string) @file_get_contents("$root/website/admin/listing-intake.php");
$t('panel page: nothing preselected (Choose a cluster), Add disabled until chosen; no zone → Leave it unplaced', str_contains($li, '<option value="" selected disabled>Choose a cluster</option>') && str_contains($li, 'disabled title="Choose a cluster first">Add') && str_contains($li, "a.disabled = !e.target.value") && str_contains($li, 'Leave it unplaced (') && str_contains($li, "if (b.dataset.cAct === 'leave') { cPanel.hidden = true; return; }"));
$t('panel page: short option labels (no "(auto-seeded, needs review)", no zone name)', str_contains($li, "' · needs a name'") && !str_contains($li, "esc(n.name) + ' · ' + esc(n.geo_hub)"));

// ---- the default hub is gone from every path (0170 "Replaces")
$src = fn (string $f) => (string) @file_get_contents("$root/$f");
foreach (['website/api/ingest.php', 'app/lib/crawler/IntakeStager.php', 'app/lib/crawler/IntakeClusters.php', 'app/lib/AddBusiness.php', 'app/lib/CrawlerIngest.php', 'website/api/admin/intake/review.php', 'website/admin/listing-intake.php'] as $f) {
    $s = preg_replace('#^\s*(//|\*|/\*\*).*$#m', '', $src($f));   // code, not comments
    $t("$f: no DEFAULT_GEO_HUB_SLUG, no 'ancient-borderlands' fallback", $s !== '' && !str_contains($s, 'DEFAULT_GEO_HUB_SLUG') && !str_contains($s, "'ancient-borderlands'") && !str_contains($s, 'default_geo_hub'));
}
$t('IntakeStager::defaultGeoHubId is gone, and nothing calls it', !preg_match('/defaultGeoHubId/', $src('app/lib/crawler/IntakeStager.php') . $src('app/lib/AddBusiness.php')));
$t('every path places through the resolver: ingest → upsertEntity($pdo, $record, true); IntakeStager and AddBusiness → resolveMicroClusterId($pdo, $zip)',
    str_contains($src('website/api/ingest.php'), 'CrawlerIngest::upsertEntity($pdo, $record, true)') && str_contains($src('app/lib/AddBusiness.php'), 'CrawlerIngest::resolveMicroClusterId($pdo, $zip)')
    && str_contains($src('app/lib/crawler/IntakeStager.php'), "CrawlerIngest::resolveMicroClusterId(\$pdo, \$v['zip'])") && str_contains($src('app/lib/crawler/IntakeClusters.php'), 'PlaceResolver::zoneFor(')
    && str_contains($src('website/api/auth/setup.php'), 'CrawlerIngest::coveringClusterId('));
$t('Settings\' "Default place" row is gone (Settings and Outside services)', !str_contains($src('website/admin/settings.php'), "'Default place'") && !str_contains($src('app/ui/outside-services.php'), "'Default place'"));
$t('the review card preselects the ZIP\'s own zone (never the nearest cluster\'s, which may be mis-filed), and says where it belongs', str_contains($src('website/admin/listing-intake.php'), 'hubOptions(d.geo_hubs, zoneHub)') && !str_contains($src('website/admin/listing-intake.php'), 'nearHub') && str_contains($src('website/admin/listing-intake.php'), 'By its place, ZIP'));

// ---- the zones' towns are regions.md's (when run from the docs repo)
$reg = @file_get_contents(__DIR__ . '/../../regions.md');
if ($reg !== false) {
    $data = require "$app/data/zone-towns.php";
    $odd = [];
    foreach ($data as $k => $zz) foreach ($zz['towns'] as [$town, $st]) {
        $look = ['Dewey' => 'Dewey-Humboldt', 'Humboldt' => 'Dewey-Humboldt', 'Grand Canyon' => 'Grand Canyon Village', 'Canon City' => 'Canon City'][$town] ?? $town;
        if (!str_contains($reg, $look)) $odd[] = $town;
    }
    $t('every town in app/data/zone-towns.php is in regions.md\'s table', $odd === [], $odd);
    $t('15 zones, in regions.md\'s order', count($data) === 15 && array_key_first($data) === 'borderlands' && array_key_last($data) === 'wasatch');
}

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
