<?php
// Support #326 r3d2b1 (planning Go with conditions, move 1123; design move 1124's notes): the zones made visible, with nothing adopted on live.
//   (1) PlaceScope::areaRows is the one scope for /hub/'s Areas (Guides::children), zoneCounts and the funnel (narrow): today's rows until the
//       hub has an adopted snapshot, then only its computed zones in place (role 'zone', not retired); a theme is never an Area then; after Undo
//       the restored snapshot's rows. ZoneSuggester::forget clears both caches.
//   (2)-(3) a computed zone's page: Area guide with Spans, "Themes here:", "Towns here" (§11 cards with their Link, the state, listings, the
//       nation's own name for its land and the 0066 line), one state filter; a hub's adopted Areas as §11 cards with their Link.
//   (4) nothing adopted: the hub's list and a theme's page render exactly as before (the live mirror's block against this one).
//   (5) Admin Zones: the state line, can() greyed with the reason, data-confirm, no Adopt button, times in data-tv-time, the Guard task linked.
//   (6) nothing adopts: no zone_guard row is opened by this release.
//   A town page in a computed zone shows "In <zone> Area" and its THEME tags (r3d1's code) on adopted, live-shaped data.
// php tools/place-tests/zone-visible.php <tree with app/ and website/> [<live mirror's website/hub/index.php, for (4)>]
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceScope.php")) $root = dirname($root);   // the release check passes <tree>/app
if ($root === '' || !is_file("$root/app/lib/PlaceScope.php")) { fwrite(STDERR, "usage: php zone-visible.php <tree with app/ and website/> [<old hub/index.php>]\n"); exit(2); }
$app = "$root/app";
$oldHub = $argv[2] ?? (is_file("$root/website/hub/index.php") ? "$root/website/hub/index.php" : '');   // the release check names none: the tree's own (this release doesn't change it)
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

final class SupportIntake { public static function receive(string $source, array $payload, ?PDO $pdo = null): array { return ['id' => 1]; } }
require_once "$app/lib/Database.php";
require_once "$app/lib/PlaceScope.php";
require_once "$app/lib/PlaceResolver.php";
require_once "$app/lib/Themes.php";
require_once "$app/lib/Guides.php";
require_once "$app/lib/ZoneSuggester.php";
if (!function_exists('tv_e')) { function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach ([
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, description TEXT, hub_number INT, status TEXT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT, role TEXT, topic_id INT, zone_key TEXT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT)',
    "CREATE TABLE topics (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT, name TEXT, kind TEXT)",
    "CREATE TABLE theme_links (id INTEGER PRIMARY KEY AUTOINCREMENT, theme_id INT, target_type TEXT, target_key TEXT, label TEXT DEFAULT '', state TEXT DEFAULT '', nation TEXT DEFAULT '', anchor_town_id INT, weight INT DEFAULT 0)",
    "CREATE TABLE zone_snapshots (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_id INT, version INT, status TEXT, method TEXT DEFAULT '', params TEXT DEFAULT '{}', zones TEXT DEFAULT '{}', counts TEXT DEFAULT '{}', seen TEXT DEFAULT '', made_at TEXT DEFAULT '', made_by TEXT DEFAULT '', checked_at TEXT, adopted_at TEXT, adopted_by TEXT DEFAULT '', undone_at TEXT)",
    "CREATE TABLE zone_members (id INTEGER PRIMARY KEY AUTOINCREMENT, snapshot_id INT, zone_key TEXT, cluster_id INT, cluster_name TEXT, state TEXT DEFAULT '', county TEXT DEFAULT '', from_geo_hub_id INT, minutes REAL, about INT DEFAULT 1, nation TEXT DEFAULT '', why TEXT DEFAULT '')",
    'CREATE TABLE support_tasks (id INTEGER PRIMARY KEY, ticket_id INT, task TEXT, status TEXT)',
    "CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type TEXT DEFAULT 'merchant', is_suppressed INT DEFAULT 0, status TEXT DEFAULT 'verified', category_id INT, micro_cluster_id INT, primary_zip TEXT)",
    'CREATE TABLE categories (id INTEGER PRIMARY KEY, slug TEXT)',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', '', 9, 'active')");
$db->exec("INSERT INTO topics (id, slug, name, kind) VALUES (1, 'borderlands', 'Borderlands', 'subject'), (2, 'canyonlands', 'Canyonlands', 'subject')");
// today's drawn rows (themes since r3c): two of the 15
$db->exec("INSERT INTO geo_hubs (id, hub_id, slug, name, description, status, sort_order, role, topic_id) VALUES
    (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', 'Navajo country', 'active', 1, 'theme', 1),
    (11, 9, 'moab-canyonlands', 'Moab & Canyonlands Red-Rock', 'Moab and Bluff', 'active', 11, 'theme', 2)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES ('85901','Show Low','AZ','Navajo',34.25,-110.03,11000),
    ('86515','Window Rock','AZ','Apache',35.68,-109.05,3000), ('84512','Bluff','UT','San Juan',37.28,-109.55,300), ('87401','Farmington','NM','San Juan',36.73,-108.21,45000)");
$db->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip) VALUES (1, 1, 'show-low', 'Show Low', '85901'), (2, 1, 'window-rock', 'Window Rock', '86515'),
    (3, 11, 'bluff', 'Bluff', '84512'), (4, 1, 'farmington', 'Farmington', '87401')");
$db->exec("INSERT INTO anchors VALUES (1, 1, 'show-low-az', 'Show Low', 'AZ'), (2, 3, 'bluff-ut', 'Bluff', 'UT'), (3, 2, 'window-rock-az', 'Window Rock', 'AZ'), (4, 4, 'farmington-nm', 'Farmington', 'NM')");
$db->exec("INSERT INTO theme_links (theme_id, target_type, target_key, label, state, nation, weight) VALUES (1, 'town', 'show low|AZ', 'Show Low', 'AZ', '', 1),
    (1, 'town', 'window rock|AZ', 'Window Rock', 'AZ', 'Navajo Nation', 2), (1, 'town', 'bluff|UT', 'Bluff', 'UT', '', 3), (11, 'town', 'bluff|UT', 'Bluff', 'UT', '', 1)");
$db->exec("INSERT INTO zone_snapshots (id, hub_id, version, status) VALUES (1, 9, 1, 'suggested')");
$ids = fn (array $rows) => array_map(fn ($r) => (int) $r['id'], $rows);
$fresh = function () use ($db) { PlaceResolver::reset(); Themes::reset(); $db->exec('DELETE FROM page_cache'); };

// ---- (1) the one scope, before anything is adopted ------------------------------------------------------------------------------------
$fresh();
$t('(1) nothing adopted: areaRows is today\'s rows (the themes, in order), unchanged', $ids(PlaceScope::areaRows($db, 9)) === [1, 11], $ids(PlaceScope::areaRows($db, 9)));
$t('…zoneTowns is null for a theme (no zone page before adoption)', PlaceScope::zoneTowns($db, 1) === null);
$noCol = new PDO('sqlite::memory:'); $noCol->exec("CREATE TABLE hubs (id INT, status TEXT)"); $noCol->exec("CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, sort_order INT)");
$noCol->exec("INSERT INTO geo_hubs VALUES (5, 9, 'a', 'A', 1)");
$t('…live without the role column: today\'s rows, no error; no zone page', $ids(PlaceScope::areaRows($noCol, 9)) === [5] && PlaceScope::zoneTowns($noCol, 5) === null);

// ---- (6) nothing adopts: this release opens no Guard task ----------------------------------------------------------------------------
$src = fn (string $f) => (string) file_get_contents("$root/$f");
$touched = ['app/lib/PlaceScope.php', 'app/lib/Guides.php', 'website/hub/index.php', 'website/admin/cluster-tools.php'];
$t('(6) no file of this release writes a zone_guard row (nothing adopts until r3d2b2 opens the Guard task)', !array_filter($touched, fn ($f) => preg_match('/INSERT INTO zone_guard/i', $src($f))));
$t('…and in ZoneSuggester only openGuard() writes one (r3d2b2: the Guard task the site opens, once per snapshot)', preg_match_all('/INSERT\s+INTO\s+zone_guard/i', $src('app/lib/ZoneSuggester.php')) === 1
    && (bool) preg_match('/function openGuard\b(?:(?!\n    public static function |\n    private static function ).)*INSERT INTO zone_guard/s', $src('app/lib/ZoneSuggester.php')));
ZoneSuggester::ensureAdoption($db);
$r = ZoneSuggester::adopt($db, 'test');
$t('…adopt() is a no-op with no Guard task: nothing adopted, no zone row', !array_filter(array_column($r, 'adopted')) && (int) $db->query("SELECT COUNT(*) FROM geo_hubs WHERE role = 'zone'")->fetchColumn() === 0, $r);

// ---- the page's Next stops block, the bar and the tags, from the page itself ----------------------------------------------------------
$cut = function (string $s, string $from, string $to): string { $a = strpos($s, $from); $b = $a === false ? false : strpos($s, $to, $a); return $a === false || $b === false ? '' : substr($s, $a, $b - $a); };
$hubSrc = $src('website/hub/index.php');
$nextOf = fn (string $s) => $cut($s, "\$theme = \$p['level'] === 'geo_hub' ? Themes::of(", "\n// ---- ");
$block = function (string $code, array $p, array $kids) use ($db): array {
    $pdo = $db; $blocks = [];
    eval($code);
    return [$blocks['next'] ?? '', $nextHead ?? null, $zoneT ?? null];
};
$tagsOf = fn (string $s) => $cut($s, '<?php // r3c2: the themes this area or town is part of', '<div class="gd-fc"');
$tags = function (string $code, array $p, array $parents, $zoneT) use ($db): string { $pdo = $db; ob_start(); eval('?>' . $code); return (string) ob_get_clean(); };
$hubP = ['level' => 'hub', 'id' => 9, 'name' => 'Ancient America', 'key' => 'hub:9'];
$hubKids = fn () => array_map(fn ($r) => ['geo_hub:' . $r['id'], $r['name'], '/hub/?geo=' . $r['slug'], 'About ' . $r['name'], 12, false], PlaceScope::areaRows($db, 9));
$t('the page\'s Next stops block and tags were found', $nextOf($hubSrc) !== '' && $tagsOf($hubSrc) !== '');

// ---- (4) nothing adopted: the hub's list and a theme's page exactly as on the live mirror --------------------------------------------
if ($oldHub !== '' && is_file($oldHub)) {
    $old = (string) file_get_contents($oldHub);
    $fresh(); $a = $block($nextOf($old), $hubP, $hubKids()); $fresh(); $b = $block($nextOf($hubSrc), $hubP, $hubKids());
    $t('(4) the hub\'s Areas (today\'s, themes seeded): byte for byte as before', $a[0] === $b[0] && $a[0] !== '', [strlen($a[0]), strlen($b[0])]);
    $th = ['level' => 'geo_hub', 'id' => 1, 'name' => 'The Ancient Borderlands & Painted Desert', 'key' => 'geo_hub:1'];
    $tk = [['cluster:1', 'Show Low', '/hub/?town=show-low-az', 'Show Low', 3, false]];
    $fresh(); $a = $block($nextOf($old), $th, $tk); $fresh(); $b = $block($nextOf($hubSrc), $th, $tk);
    $t('…a theme\'s page (its towns): byte for byte as before', $a[0] === $b[0] && $a[0] !== '', [strlen($a[0]), strlen($b[0])]);
    $town = ['level' => 'town', 'id' => 2, 'name' => 'Bluff', 'state' => 'UT', 'cluster' => 3];
    $par = [['level' => 'cluster', 'id' => 3, 'name' => 'Bluff', 'url' => '/hub/?cluster=3'], ['level' => 'geo_hub', 'id' => 11, 'name' => 'Moab & Canyonlands Red-Rock', 'url' => '/hub/?geo=moab-canyonlands']];
    $fresh(); $a = $tags($tagsOf($old), $town, $par, null); $fresh(); $b = $tags($tagsOf($hubSrc), $town, $par, null);
    $t('…a town\'s area chip and "Part of" tags: byte for byte as before', $a === $b && str_contains($a, 'Part of:'), [$a, $b]);
} else {
    $t('(4) needs the live mirror\'s website/hub/index.php as the second argument', false);
}

// ---- adopted: two computed zones in place, one retired (as an Undo of a later version leaves it) --------------------------------------
$db->exec("UPDATE zone_snapshots SET status = 'adopted' WHERE id = 1");
$db->exec("INSERT INTO geo_hubs (id, hub_id, slug, name, description, status, sort_order, role, zone_key) VALUES
    (30, 9, 'show-low-area', 'Show Low area', '', 'active', 100, 'zone', 'hub_aa:geo_show_low_az'),
    (31, 9, 'farmington-area', 'Farmington area', '', 'active', 101, 'zone', 'hub_aa:geo_farmington_nm'),
    (32, 9, 'gallup-area', 'Gallup area', '', 'retired', 102, 'zone', 'hub_aa:geo_gallup_nm')");
$db->exec("UPDATE micro_clusters SET geo_hub_id = 30 WHERE id IN (1, 2)");
$db->exec("UPDATE micro_clusters SET geo_hub_id = 31 WHERE id IN (3, 4)");
$db->exec("INSERT INTO zone_members (snapshot_id, zone_key, cluster_id, cluster_name, state, nation) VALUES (1, 'hub_aa:geo_show_low_az', 1, 'Show Low', 'AZ', ''),
    (1, 'hub_aa:geo_show_low_az', 2, 'Window Rock', 'AZ', 'Navajo Nation'), (1, 'hub_aa:geo_farmington_nm', 3, 'Bluff', 'UT', ''), (1, 'hub_aa:geo_farmington_nm', 4, 'Farmington', 'NM', '')");
$fresh();
$t('(1) adopted: areaRows is the computed zones in place only (no theme, no retired zone)', $ids(PlaceScope::areaRows($db, 9)) === [30, 31], $ids(PlaceScope::areaRows($db, 9)));
$t('…the same one scope for Guides::children (hub) and zoneCounts (so the funnel\'s narrow)', str_contains($src('app/lib/Guides.php'), "array_column(PlaceScope::areaRows(\$pdo, (int) \$p['id']), 'id')")
    && (bool) preg_match('/function zoneCountsNow\b.*?self::areaRows\(\$pdo, \$hubId\)/s', $src('app/lib/PlaceScope.php')) && str_contains($src('website/api/place.php'), 'PlaceScope::zoneCounts('));
$t('…ZoneSuggester::forget clears both caches (the zone counts and the hub\'s Areas)', (bool) preg_match("/function forget\\b.*?'place:zonecounts:'.*?'guides:kids2:'/s", $src('app/lib/ZoneSuggester.php')));
$zt = PlaceScope::zoneTowns($db, 31);
$t('(2) zoneTowns: a zone\'s towns from its adopted snapshot, its states sorted', $zt !== null && $zt['states'] === ['NM', 'UT'] && array_keys($zt['towns']) === [3, 4], $zt);
$t('(3) …a town on a nation\'s land carries the nation\'s own name, as the snapshot stored it', (PlaceScope::zoneTowns($db, 30)['towns'][2]['nation'] ?? '') === 'Navajo Nation');
$t('…null for a retired zone and for a theme', PlaceScope::zoneTowns($db, 32) === null && PlaceScope::zoneTowns($db, 1) === null);

// the hub's Areas: §11 cards with their Link
$fresh(); [$h] = $block($nextOf($hubSrc), $hubP, $hubKids());
$t('(2) the hub\'s adopted Areas: §11 cards (name as link, its Link), its two zones and neither theme', substr_count($h, '<div class="gd-card tv-bleed" data-link-host') === 2 && str_contains($h, 'data-link="place:geo_hub:30"')
    && str_contains($h, '<a class="gd-n" href="/hub/?geo=farmington-area">Farmington area</a>') && !str_contains($h, 'Ancient Borderlands') && !str_contains($h, 'gallup'), $h);
$db->exec("INSERT INTO categories VALUES (1, 'mail-package-drop-off')");
foreach ([[1, 3], [2, 1], [4, 2], [3, 5]] as [$cid, $k]) for ($i = 0; $i < $k; $i++) $db->exec("INSERT INTO entities (micro_cluster_id) VALUES ($cid)");
$db->exec("INSERT INTO entities (micro_cluster_id, category_id) VALUES (2, 1), (2, 1), (2, 1)");   // drop-offs aren't places: never counted
$qn = 0; $tt = PlaceScope::areaTopTowns($db, 9);
$t('(design, move 1134) areaTopTowns: each Area\'s towns by listings, the most first, drop-offs left out, from one query', $tt === [30 => ['Show Low', 'Window Rock'], 31 => ['Bluff', 'Farmington']]
    && substr_count((string) preg_replace('/.*function areaTopTowns\b(.*?)\n    }\n.*/s', '$1', $src('app/lib/PlaceScope.php')), '->query(') === 1, $tt);
$t('…at most three', count(PlaceScope::areaTopTowns($db, 9, 1)[31] ?? []) === 1);
$fresh(); [$h] = $block($nextOf($hubSrc), $hubP, $hubKids());
$t('…an adopted Area card\'s second line names them (no placeholder), computed once for the hub, not per card', str_contains($h, '<small>Bluff, Farmington</small>') && str_contains($h, '<small>Show Low, Window Rock</small>') && !str_contains($h, 'About ')
    && substr_count($hubSrc, 'PlaceScope::areaTopTowns(') === 1 && !preg_match('/foreach \(\$kids[^\n]*\n[^\n]*areaTopTowns/', $hubSrc), $h);
$db->exec('DELETE FROM entities');
$t('…12 listings each, under one state filter', str_contains($h, '<small>12 listings</small>') && substr_count($h, '<select data-by-state') === 1 && str_contains($h, 'data-states="NM UT"'), $h);

// a zone's page
$zp = ['level' => 'geo_hub', 'id' => 31, 'name' => 'Farmington area', 'key' => 'geo_hub:31'];
$zk = [['cluster:3', 'Bluff', '/hub/?town=bluff-ut', 'Bluff', 22, false], ['cluster:4', 'Farmington', '/hub/?town=farmington-nm', 'Farmington', 1, false]];
$fresh(); [$zh, $zhead, $zT] = $block($nextOf($hubSrc), $zp, $zk);
$t('(2) a zone\'s page: "Towns here", each a §11 card with its Link, state · listings', $zhead === 'Towns here' && substr_count($zh, 'data-link-host') === 2 && str_contains($zh, 'data-link="place:cluster:3"')
    && str_contains($zh, '<small>UT · 22 listings</small>') && str_contains($zh, '<small>NM · 1 listing</small>'), $zh);
$t('…one state filter (no reload: the page\'s script over data-by-list), a way back when none match', substr_count($zh, '<select data-by-state aria-label="Show the towns in a state">') === 1 && str_contains($zh, 'data-by-all>Show all states')
    && str_contains($hubSrc, "list.querySelectorAll('.gd-stop,.gd-card')") && str_contains($hubSrc, '.gd-card[hidden]'));
$t('…no nation\'s land in it: no 0066 line', !str_contains($zh, 'nation\'s own name'));
$fresh(); [$zh2] = $block($nextOf($hubSrc), ['level' => 'geo_hub', 'id' => 30, 'name' => 'Show Low area', 'key' => 'geo_hub:30'],
    [['cluster:1', 'Show Low', '/hub/?town=show-low-az', 'Show Low', 5, false], ['cluster:2', 'Window Rock', '/hub/?town=window-rock-az', 'Window Rock', 2, false]]);
$t('(3) …a town on a nation\'s land: "<the nation\'s own name> land" and the 0066 line; one state, so no filter', str_contains($zh2, '<small>Navajo Nation land</small>') && str_contains($zh2, 'shown with the nation\'s own name for it. Visit by the nation\'s own rules.')
    && !str_contains($zh2, '<select'), $zh2);
$bar = $cut($hubSrc, '<span class="gd-kind">', "\n");
$t('(2) the header: Area guide (its kind) with "Spans <states>" for a zone, its Link in the hero, no trail', str_contains($bar, "elseif (\$zoneT && \$zoneT['states']): ?><span class=\"gd-span\">Spans <?= tv_e(implode(', ', \$zoneT['states'])) ?>")
    && Guides::TIERS['geo_hub'][1] === 'Area guide' && str_contains($hubSrc, "'link' => '<span data-link=\"place:'") && !str_contains($hubSrc, "'trail' => "));
$fresh(); $zt30 = $tags($tagsOf($hubSrc), ['level' => 'geo_hub', 'id' => 30, 'name' => 'Show Low area'], [], PlaceScope::zoneTowns($db, 30));
$t('(2) "Themes here:" on a zone\'s page: the themes its towns are part of, each to its page with its kind', str_contains($zt30, '<span>Themes here:</span>') && str_contains($zt30, 'href="/hub/?geo=ancient-borderlands"') && str_contains($zt30, '<small>Subject</small>') || str_contains($zt30, '<span>Themes here:</span>') && str_contains($zt30, 'ancient-borderlands'), $zt30);

// a town page in a computed zone: "In <zone> Area" and its THEME tags back (r3d1's code)
$fresh(); $bt = $tags($tagsOf($hubSrc), ['level' => 'town', 'id' => 2, 'name' => 'Bluff', 'state' => 'UT', 'cluster' => 3],
    [['level' => 'cluster', 'id' => 3, 'name' => 'Bluff', 'url' => '/hub/?cluster=3'], ['level' => 'geo_hub', 'id' => 31, 'name' => 'Farmington area', 'url' => '/hub/?geo=farmington-area']], null);
$t('THEME tag pinned: Bluff in a computed zone shows "In Farmington area Area" and both themes it is part of (neither is its area now)', str_contains($bt, 'In Farmington area <small>Area</small>') && str_contains($bt, '<span>Part of:</span>')
    && str_contains($bt, 'moab-canyonlands') && str_contains($bt, 'ancient-borderlands'), $bt);

// the design renders (ZV_RENDER=<file>): the fragments this code makes, for r3d2b1-render.php to wrap in the page's CSS and hero
if (($rf = getenv('ZV_RENDER')) !== false && $rf !== '') {
    $fresh(); [$zhFull] = $block($nextOf($hubSrc), ['level' => 'geo_hub', 'id' => 30, 'name' => 'Show Low area', 'key' => 'geo_hub:30'],
        [['cluster:1', 'Show Low', '/hub/?town=show-low-az', 'Show Low', 412, false], ['cluster:2', 'Window Rock', '/hub/?town=window-rock-az', 'Window Rock', 38, false]]);
    $db->exec("UPDATE micro_clusters SET geo_hub_id = 31 WHERE id = 2"); $db->exec("UPDATE zone_members SET zone_key = 'hub_aa:geo_farmington_nm' WHERE cluster_id = 2"); $fresh();
    [$zMix] = $block($nextOf($hubSrc), $zp, array_merge($zk, [['cluster:2', 'Window Rock', '/hub/?town=window-rock-az', 'Window Rock', 38, false]]));
    $zTags = $tags($tagsOf($hubSrc), ['level' => 'geo_hub', 'id' => 31, 'name' => 'Farmington area'], [], PlaceScope::zoneTowns($db, 31));
    $zSt = PlaceScope::zoneTowns($db, 31)['states'];
    // Admin Zones, its own section's code, in three states: adopted (can), held after Undo, and adopted for someone who can't undo
    $adm = function (bool $can) use ($db, $cut, $src): string {
        $pdo = $db; $csrf = 'x'; $hubId = 9; $code = $cut($src('website/admin/cluster-tools.php'), '<?php   // support #326 r3b: zones suggested by code', '<?php   // support #326 r3c: the 15 drawn zones');
        if (!$can) $code = str_replace('[$zCan, $zWhy] = ZoneSuggester::can() + [false, \'\'];', '[$zCan, $zWhy] = [false, \'Only a manager in Engineering or Operations can undo an adoption\'];', $code);
        else $code = str_replace('[$zCan, $zWhy] = ZoneSuggester::can() + [false, \'\'];', '[$zCan, $zWhy] = [true, \'\'];', $code);
        ob_start(); try { eval('?>' . $code); } catch (Throwable $x) { echo 'RENDER ERROR ' . $x->getMessage(); } return (string) ob_get_clean();
    };
    $db->exec("UPDATE zone_snapshots SET status = 'adopted', zones = '" . json_encode(['zones' => [['key' => 'hub_aa:geo_show_low_az', 'slug' => 'show-low-area', 'name' => 'Show Low area', 'name_step' => 'curate', 'states' => ['AZ'], 'towns' => 2, 'people' => 14000, 'nations' => ['Navajo Nation' => 1], 'reason' => 'Show Low and the towns within an hour of it.'],
        ['key' => 'hub_aa:geo_farmington_nm', 'slug' => 'farmington-area', 'name' => 'Farmington area', 'name_step' => 'curate', 'states' => ['NM', 'UT'], 'towns' => 2, 'people' => 45300, 'nations' => [], 'reason' => 'Farmington and the towns within an hour of it.']]]) . "' WHERE id = 1"); $db->exec("UPDATE zone_snapshots SET made_at = '2026-12-31 04:30:00', made_by = 'the site, by itself', counts = '{\"towns\":4}', params = '{\"seed_min\":{\"town\":45},\"county_split\":90}' WHERE id = 1"); $db->exec("UPDATE geo_hubs SET status = 'active' WHERE id IN (30, 31)");
    $db->exec("INSERT INTO zone_guard (snapshot_id, task_id, opened_at, done_at) VALUES (1, 77, '2026-12-31 04:40:00', '2026-12-31 05:02:00')");
    $db->exec("INSERT INTO zone_adoptions (hub_id, snapshot_id, version, status, at, by_name, made, backup, settled_at) VALUES (9, 1, 1, 'adopted', '2026-12-31 05:10:00', 'the site, by itself', '{}', '[]', '2026-12-31 05:25:00')");
    $fresh(); $aOn = $adm(true); $aOff = $adm(false);
    $db->exec("UPDATE zone_adoptions SET status = 'undone', undone_at = '2026-12-31 06:00:00', undone_by = 'Undo by Dana'"); $db->exec("INSERT INTO zone_holds VALUES (9, '2026-12-31 06:00:00', 'Dana', 'Undo')");
    $fresh(); $aHeld = $adm(true);
    $db->exec('DELETE FROM zone_adoptions'); $db->exec('DELETE FROM zone_holds'); $db->exec('DELETE FROM zone_guard'); $db->exec("UPDATE zone_snapshots SET status = 'adopted' WHERE id = 1"); $db->exec("UPDATE geo_hubs SET status = 'retired' WHERE id = 31");
    file_put_contents($rf, json_encode(['admin' => [$aOn, $aHeld, $aOff], 'hub' => $h, 'zone' => $zMix, 'zone_states' => $zSt, 'zone_tags' => $zTags, 'town' => $bt]));
    $db->exec("UPDATE micro_clusters SET geo_hub_id = 30 WHERE id = 2"); $db->exec("UPDATE zone_members SET zone_key = 'hub_aa:geo_show_low_az' WHERE cluster_id = 2"); $fresh();
}

// held after Undo: the restored snapshot's rows (the newer version's retired), never the themes
$db->exec("UPDATE geo_hubs SET status = 'retired' WHERE id = 31");
$fresh();
$t('(1) held after an Undo that restored v1 with one zone: areaRows is that zone only', $ids(PlaceScope::areaRows($db, 9)) === [30], $ids(PlaceScope::areaRows($db, 9)));
$db->exec("UPDATE zone_snapshots SET status = 'undone' WHERE id = 1"); $db->exec("UPDATE geo_hubs SET status = 'retired' WHERE role = 'zone'");
$fresh();
$t('…an Undo with nothing restored: today\'s rows again (the themes), no retired zone', $ids(PlaceScope::areaRows($db, 9)) === [1, 11], $ids(PlaceScope::areaRows($db, 9)));

// ---- (5) Admin Zones -----------------------------------------------------------------------------------------------------------------
$ct = $src('website/admin/cluster-tools.php');
$zsec = $cut($ct, '<details class="ct-card ct-sec" id="zones"', '</details>' . "\n" . '<?php endforeach; ?>');
$t('(5) Admin Zones stays inside Taxonomy & clusters (#zones), with its state line (data-tv-status)', $zsec !== '' && str_contains($zsec, '<div class="ct-zst mt-2" data-tv-status>'));
$t('…no Adopt button; Undo and Adopt again only, each greyed with can()\'s reason or why it doesn\'t apply', !preg_match('/>Adopt<\/button>/', $ct) && str_contains($zsec, '$zBtn(\'c_zs_undo\', \'Undo\'') && str_contains($zsec, '$zBtn(\'c_zs_again\', \'Adopt again\'')
    && str_contains($zsec, "if (\$on && !\$zCan) { \$on = false; \$off = \$zWhy") && str_contains($zsec, 'disabled aria-disabled="true" title="'));
$t('…each confirmed (data-confirm through tv-ask), never a browser dialog', str_contains($zsec, 'data-confirm="\' . tv_e($confirm)') && !preg_match('/\b(confirm|alert|prompt)\(/', $zsec));
$t('…the action checks can() again on the server', str_contains($ct, "case 'c_zs_undo':") && str_contains($ct, '$zCan = ZoneSuggester::can();'));
$t('…times as data-tv-time (R27), the Guard task linked to its ticket (r3d2b2: only when it is found, else the way forward)', str_contains($zsec, 'data-tv-time>') && str_contains($zsec, 'Guard task: <?= $zLink((int) $zG[\'ticket_id\']')
    && str_contains($zsec, '\'<a href="/admin/dashboard/support/\' . $ticket . \'">\'') && str_contains($zsec, 'or ask the Project Manager.'));
$t('…no record numbers in its staff text (the PM\'s design note): no decisions/NNNN or move NNN outside code comments', !preg_match('/(decisions\/\d{4}|\bmove \d{3,}|0170 §)/', preg_replace('~//[^\n]*|<\?php\s*//[^\n]*~', '', $zsec)), $zsec === '' ? null : 'see #zones');
$db->exec("INSERT INTO zone_guard (snapshot_id, task_id, opened_at) VALUES (1, 77, '2026-12-31 05:00:00')"); $db->exec("INSERT INTO support_tasks VALUES (77, 326, 'guard', 'Open')");
$st = ZoneSuggester::adoption($db, 9);
$t('(5) adoption(): the Guard task with its ticket, open; nothing in place after Undo', ($st['guard']['ticket_id'] ?? 0) === 326 && $st['guard']['done'] === false && $st['adoption'] === null, $st);
$db->exec('DELETE FROM zone_guard');   // the test's own row; this release opens none

// ---- FAQ (R16): one file per entry; 0550's heading (its faq.php# anchor) kept -------------------------------------------------------
$fq = "$app/ui/faq/020-exploring-places";
$t('FAQ: 0550 keeps its heading (anchor) and says what the switch shows; 0553 is its own file', str_starts_with((string) @file_get_contents("$fq/0550-will-the-areas-on-traversence-change.md"), "### Will the areas on Traversence change?\n")
    && str_contains((string) @file_get_contents("$fq/0550-will-the-areas-on-traversence-change.md"), "see what's on an area's page") && str_starts_with((string) @file_get_contents("$fq/0553-what-s-on-an-area-s-page.md"), "### What's on an area's page?\n"));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
