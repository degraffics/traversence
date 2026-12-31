<?php
// Support #326 r3b (planning Go, move 988; decisions/0170 §5 Amendment: "The suggester is code, not AI"): ZoneSuggester suggests a hub's zones
// from its towns (pull = people + what draws visitors; seeds spaced by drive time by density band; every town to its nearest seed; counties
// whole unless far apart or holding two seeds), saves named, versioned snapshots (zone_snapshots, zone_members, made by the code), and the
// diff against today's geography; nations' land listed inside a zone as the nation's own (0066; 0170 CMO (2)–(3)); working names only;
// nothing moves. SQLite stand-in for the live tables.
// php tools/place-tests/zone-suggester.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/ZoneSuggester.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/ZoneSuggester.php")) { fwrite(STDERR, "usage: php zone-suggester.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

final class SupportIntake { public static array $calls = []; public static function receive(string $source, array $payload, ?PDO $pdo = null): array { self::$calls[] = [$source, $payload]; return ['id' => 1]; } }
require_once "$app/lib/ZoneSuggester.php";

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT, lat REAL, lon REAL, zips TEXT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT)',
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, description TEXT, hub_number INT, status TEXT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE travel_legs (a_ref TEXT, b_ref TEXT, mode TEXT, minutes REAL, meters INT, source TEXT, a_lat REAL, a_lon REAL, b_lat REAL, b_lon REAL, found_at TEXT, PRIMARY KEY (a_ref, b_ref, mode))',
    'CREATE TABLE landmarks (gnis_id INTEGER PRIMARY KEY, name TEXT, status TEXT, zip5 TEXT)',
    'CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INT, name TEXT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY, micro_cluster_id INT, category_id INT, is_suppressed INT DEFAULT 0)',
    'CREATE TABLE nations (id INTEGER PRIMARY KEY, name TEXT, match_names TEXT)',
    'CREATE TABLE nation_shapes (id INTEGER PRIMARY KEY, name TEXT, min_lat REAL, max_lat REAL, min_lon REAL, max_lon REAL, rings TEXT, file TEXT, loaded_at TEXT)',
    'CREATE TABLE nation_decision_log (id INTEGER PRIMARY KEY)',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', '', 9, 'active'), (10, 'great-plains', 'Great Plains', '', 10, 'planned')");
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'Ancient Borderlands', '', 'active', 1), (4, 9, 'albuquerque-metro', 'Albuquerque Metropolitan Core', '', 'planned', 4),
    (7, 9, 'gallup-nm', 'A zone using the slug gallup-nm', '', 'planned', 7), (20, 10, 'plains', 'Plains', '', 'planned', 1)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES
    ('87102', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.65, 300000), ('87110', 'Albuquerque', 'NM', 'Bernalillo', 35.11, -106.58, 200000),
    ('87124', 'Rio Rancho', 'NM', 'Sandoval', 35.25, -106.67, 100000), ('87004', 'Bernalillo', 'NM', 'Sandoval', 35.31, -106.55, 9000),
    ('87301', 'Gallup', 'NM', 'McKinley', 35.53, -108.74, 22000), ('86515', 'Window Rock', 'AZ', 'Apache', 35.68, -109.05, 3000),
    ('86503', 'Chinle', 'AZ', 'Apache', 36.15, -109.55, 4500), ('85936', 'St. Johns', 'AZ', 'Apache', 34.50, -109.36, 4000),
    ('85938', 'Springerville', 'AZ', 'Apache', 34.13, -109.29, 3000), ('86025', 'Holbrook', 'AZ', 'Navajo', 34.80, -110.25, 5000),
    ('85901', 'Show Low', 'AZ', 'Navajo', 34.25, -110.03, 11000), ('86047', 'Winslow', 'AZ', 'Navajo', 34.90, -110.45, 9000),
    ('67501', 'Hutchinson', 'KS', 'Reno', 38.06, -97.93, 40000)");
$db->exec("INSERT INTO micro_clusters VALUES
    (1, 4, 'cluster-auto-albuquerque', 'Albuquerque', '87102', '[\"87110\"]', NULL, NULL, 'automated_seed'), (2, 4, 'cluster-auto-rio-rancho', 'Rio Rancho', '87124', '[]', NULL, NULL, 'automated_seed'),
    (3, 4, 'cluster-auto-bernalillo', 'Bernalillo (auto-seeded, needs review)', '87004', '[]', NULL, NULL, 'automated_seed'), (4, 1, 'cluster-auto-gallup', 'Gallup', '87301', '[]', NULL, NULL, 'automated_seed'),
    (5, 1, 'cluster-auto-window-rock', 'Window Rock', '86515', '[]', NULL, NULL, 'automated_seed'), (6, 1, 'cluster-auto-chinle', 'Chinle', '86503', '[]', NULL, NULL, 'automated_seed'),
    (7, 1, 'cluster-1a-st-johns', 'St. Johns', '85936', '[]', NULL, NULL, 'manual'), (8, 1, 'cluster-auto-springerville', 'Springerville', '85938', '[]', NULL, NULL, 'automated_seed'),
    (9, 1, 'cluster-auto-holbrook', 'Holbrook', '86025', '[]', NULL, NULL, 'automated_seed'), (10, 1, 'cluster-auto-show-low', 'Show Low', '85901', '[]', NULL, NULL, 'automated_seed'),
    (11, 1, 'cluster-auto-winslow', 'Winslow', '86047', '[]', NULL, NULL, 'automated_seed'), (12, 1, 'cluster-auto-nowhere', 'Nowhere', '99999', '[]', NULL, NULL, 'automated_seed'),
    (13, 20, 'cluster-auto-hutchinson', 'Hutchinson', '67501', '[]', NULL, NULL, 'automated_seed')");
$db->exec("INSERT INTO anchors VALUES (105, 5, 'window-rock-az', 'Window Rock', 'AZ', 35.68, -109.05, '86515'), (106, 6, 'chinle-az', 'Chinle', 'AZ', 36.15, -109.55, '86503')");
$db->exec("INSERT INTO landmarks VALUES (1, 'Arch', 'shown', '85938'), (2, 'Butte', 'approved', '85938'), (3, 'Falls', 'shown', '85938'),
    (11, 'held 1', 'waiting', '85936'), (12, 'held 2', 'waiting', '85936'), (13, 'held 3', 'waiting', '85936'), (14, 'closed', 'closed', '85936'), (15, 'held 4', 'story_only', '85936')");
$db->exec("INSERT INTO nations VALUES (1, 'Navajo Nation', 'Navajo Nation Reservation')");
$db->exec("INSERT INTO nation_shapes VALUES (1, 'Navajo Nation Reservation', 35.5, 36.5, -110.0, -108.9, '[[[-110.0,35.5],[-108.9,35.5],[-108.9,36.5],[-110.0,36.5],[-110.0,35.5]]]', 'f1', '2026-12-01')");
$clusters = fn () => json_encode($db->query('SELECT * FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
$before = $clusters();

// ---- the tables, made by the code (live keeps no migrations)
ZoneSuggester::ensure($db); ZoneSuggester::reset(); ZoneSuggester::ensure($db);
$tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'zone_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$t('ensure() makes zone_snapshots and zone_members, safe twice', $tables === ['zone_members', 'zone_snapshots'], $tables);
$t('the hubs suggested now: Ancient America only (the other hubs are r3e)', array_column(ZoneSuggester::hubs($db), 'slug') === ['ancient-america']);

// ---- a suggestion
$s = ZoneSuggester::suggest($db, 9);
$z = $s['zones'];
$byName = []; foreach ($z as $k => $x) $byName[$x['seed_name']] = $x;
$zoneOf = []; foreach ($s['members'] as $m) $zoneOf[$m['cluster_name']] = $z[$m['zone_key']]['seed_name'];
$t('deterministic: the same towns give the same suggestion', json_encode(ZoneSuggester::suggest($db, 9)) === json_encode($s));
$t('only the hub\'s own towns (Hutchinson, under another hub, is not one); a town with no point is left out and named', $s['counts']['towns'] === 11 && !isset($zoneOf['Hutchinson'])
    && array_column($s['unplaced'], 'name') === ['Nowhere'] && str_contains($s['unplaced'][0]['why'], '99999'), [$s['counts'], $s['unplaced']]);
$seeds = array_keys($byName); sort($seeds);
$t('five seeds: Albuquerque (the strongest pull), Gallup, Chinle, Springerville and Winslow, each farther than its band\'s spacing from the others', $seeds === ['Albuquerque', 'Chinle', 'Gallup', 'Springerville', 'Winslow'], $seeds);
$t('a metro seed is dense, so its spacing is 30 minutes (Rio Rancho, about 21 min, and Bernalillo, about 30, join it rather than seeding)', $byName['Albuquerque']['band'] === 'dense' && $byName['Albuquerque']['seed_min'] === 30
    && $zoneOf['Rio Rancho'] === 'Albuquerque' && $zoneOf['Bernalillo'] === 'Albuquerque', [$byName['Albuquerque']['band'], $zoneOf]);
$t('a rural seed\'s spacing is 90 minutes (Chinle, about 100 min from Gallup, seeds; Window Rock, about 35 min from Gallup, joins it)', $byName['Chinle']['band'] === 'rural' && $byName['Chinle']['seed_min'] === 90 && $zoneOf['Window Rock'] === 'Gallup', [$byName['Chinle'], $zoneOf]);
$t('a town\'s name is its display name (the auto-seeded note dropped)', isset($zoneOf['Bernalillo']));
$t('working names only: "<seed town> area"', $byName['Albuquerque']['name'] === 'Albuquerque area' && $byName['Winslow']['name'] === 'Winslow area');
$t('address keyed by the seed: albuquerque-nm, key hub_aa:geo_albuquerque_nm (regions.md\'s namespace)', $byName['Albuquerque']['slug'] === 'albuquerque-nm' && $byName['Albuquerque']['key'] === 'hub_aa:geo_albuquerque_nm', $byName['Albuquerque']);
$t('a slug a geo_hubs row already uses gets "-area" (gallup-nm-area)', $byName['Gallup']['slug'] === 'gallup-nm-area' && $byName['Gallup']['key'] === 'hub_aa:geo_gallup_nm_area', $byName['Gallup']['slug']);

// ---- pull: landmarks people can see (R33), never held or closed ones
$t('Springerville seeds over St. Johns (fewer people, but 3 landmarks shown); St. Johns\' 5 held or closed ones count for nothing', $zoneOf['St. Johns'] === 'Springerville' && str_contains($byName['Springerville']['reason'], '3 landmarks')
    && str_contains($byName['Springerville']['reason'], '3,000 people (2020 Census)'), $byName['Springerville']['reason'] ?? $zoneOf);
$db->exec("UPDATE landmarks SET status = 'waiting' WHERE zip5 = '85938'");
$s2 = ZoneSuggester::suggest($db, 9); $n2 = array_column($s2['zones'], 'seed_name');
$z2 = []; foreach ($s2['members'] as $m) $z2[$m['cluster_name']] = $s2['zones'][$m['zone_key']]['seed_name'];
$t('…held as sensitive, Springerville\'s landmarks no longer pull: it is no seed, and St. Johns no longer joins it', !in_array('Springerville', $n2, true) && $z2['St. Johns'] !== 'Springerville', [$n2, $z2]);
$db->exec("UPDATE landmarks SET status = 'shown' WHERE zip5 = '85938'");

// ---- counties
$sl = array_values(array_filter($s['members'], fn ($m) => $m['cluster_name'] === 'Show Low'))[0];
$t('Navajo County, one seed (Winslow) and its towns within 90 minutes of one another, stays whole: Show Low (nearer Springerville) joins Winslow, and says why', $zoneOf['Show Low'] === 'Winslow' && $zoneOf['Holbrook'] === 'Winslow'
    && str_contains($sl['why'], 'Navajo County stays whole') && str_contains($sl['why'], 'joins the zone of most of its towns'), $sl);
$wr = array_values(array_filter($s['members'], fn ($m) => $m['cluster_name'] === 'Window Rock'))[0];
$t('Apache County holds two seeds (Chinle, Springerville): split between their zones, each town to its nearest, and says so', str_contains($wr['why'], 'Apache County holds 2 seeds') && $zoneOf['Window Rock'] === 'Gallup', $wr);
$t('a town\'s why names its seed and the minutes, "about" when estimated', (bool) preg_match('/^nearest seed: Gallup, about 3\d min \(estimated from the distance\)/', $wr['why']) && $wr['about'] === true, $wr['why']);

// ---- nations' land (0066; 0170 CMO (2)-(3))
$t('towns on a nation\'s land are marked with the nation\'s own name (Navajo Nation, not the Census area name)', $wr['nation'] === 'Navajo Nation', $wr);
$t('a zone holding them lists that land inside it, by the nation\'s name and how many towns', $byName['Gallup']['nations'] === ['Navajo Nation' => 1] && $byName['Chinle']['nations'] === ['Navajo Nation' => 1], [$byName['Gallup']['nations'], $byName['Chinle']['nations']]);
$t('a zone whose seed is on a nation\'s land has its name marked for the Privacy & 0066 Guard\'s step; the others for curation', $byName['Chinle']['name_step'] === 'guard' && $byName['Gallup']['name_step'] === 'curate' && $s['counts']['guard_names'] === 1, array_column($z, 'name_step', 'seed_name'));
$t('no zone is named after a nation', !array_filter($z, fn ($x) => stripos($x['name'], 'navajo') !== false));

// ---- a held openrouteservice leg wins over the estimate
$db->exec("INSERT INTO travel_legs VALUES ('town:105', 'town:106', 'drive', 20.4, 30000, 'ors', 35.68, -109.05, 36.15, -109.55, '" . date('Y-m-d H:i:s') . "')");
$s3 = ZoneSuggester::suggest($db, 9);
$wr3 = array_values(array_filter($s3['members'], fn ($m) => $m['cluster_name'] === 'Window Rock'))[0];
$t('with a 20-minute road leg held between the anchors, Window Rock joins Chinle, "by road (openrouteservice)"', $s3['zones'][$wr3['zone_key']]['seed_name'] === 'Chinle' && str_contains($wr3['why'], 'nearest seed: Chinle, 20 min by road (openrouteservice)') && !$wr3['about'] && $s3['counts']['held_legs'] === 1, $wr3);
$db->exec('DELETE FROM travel_legs');

// ---- snapshots: saved, versioned, only when the zones differ; nothing moves
SupportIntake::$calls = [];
$r = ZoneSuggester::refresh($db);
$v1 = ZoneSuggester::latest($db, 9);
$t('refresh() saves version 1 for Ancient America, suggested, with its parameters and counts', ($r[9]['saved'] ?? 0) === 1 && $v1 && $v1['version'] === 1 && $v1['status'] === 'suggested' && $v1['params']['seed_min'] === ZoneSuggester::SEED_MIN
    && $v1['params']['county_split'] === 90 && count($v1['zones']) === 5 && $v1['counts']['towns'] === 11, [$r, $v1['counts'] ?? null]);
$gap = array_values(array_filter(SupportIntake::$calls, fn ($c) => ($c[1]['id'] ?? '') === 'zone-suggester-data-gap-9'));
$t('a town left out (no point) opens one data-gap ticket by itself, stable id, naming the town and its ZIP; no staff step asked (move 855)', count($gap) === 1 && str_contains($gap[0][1]['detail'], 'Nowhere (#12, ZIP 99999)')
    && $gap[0][1]['component'] === 'local/taxonomy' && !str_contains($gap[0][1]['detail'], 'Manage clusters'), SupportIntake::$calls);
$mem = ZoneSuggester::members($db, $v1['id']);
$t('zone_members keeps every town with its zone, why, and the zone it is filed under today', array_sum(array_map('count', $mem)) === 11 && $mem['hub_aa:geo_albuquerque_nm'][0]['cluster_name'] === 'Albuquerque'
    && $mem['hub_aa:geo_albuquerque_nm'][0]['from_geo_hub_id'] === 4 && $mem['hub_aa:geo_albuquerque_nm'][0]['why'] === 'the zone\'s seed', $mem['hub_aa:geo_albuquerque_nm'] ?? null);
$t('nothing moves: no town\'s zone, name or ZIPs changed', $clusters() === $before);
$r = ZoneSuggester::refresh($db);
$t('the next run, nothing it reads changed: no new version', ($r[9]['saved'] ?? -1) === 0 && str_contains($r[9]['note'], 'Nothing it reads changed since version 1') && ZoneSuggester::latest($db, 9)['version'] === 1, $r);
$r = ZoneSuggester::refresh($db, 'Suggest again by an admin', true);
$t('Suggest again: worked out again, the same zones, so no new version (checked again)', ($r[9]['saved'] ?? -1) === 0 && str_contains($r[9]['note'], 'the same zones as version 1') && ZoneSuggester::latest($db, 9)['version'] === 1, $r);
$db->exec("INSERT INTO travel_legs VALUES ('town:999', 'town:998', 'drive', 5, 100, 'ors', 1, 1, 1, 1, '" . date('Y-m-d H:i:s') . "')");
$r = ZoneSuggester::refresh($db);
// r3c (the CTO's move 997, R38): a leg counts by its age, so a matrix filling every 15 minutes doesn't work the zones out again each run
$t('r3c: a drive leg found just now doesn\'t count yet (leg age, move 997): nothing it reads changed', ($r[9]['saved'] ?? -1) === 0 && str_contains($r[9]['note'], 'Nothing it reads changed'), $r);
$fpNow = ZoneSuggester::fingerprint($db);
$t('r3c: …a day later the same leg has settled: the fingerprint changes', ZoneSuggester::fingerprint($db, time() + 25 * 3600) !== $fpNow);
$db->exec("UPDATE travel_legs SET found_at = '" . date('Y-m-d H:i:s', time() - 25 * 3600) . "' WHERE a_ref = 'town:999'");
$r = ZoneSuggester::refresh($db);
$t('a drive leg held a day changes what it reads: it looks again, and the same zones keep version 1', ($r[9]['saved'] ?? -1) === 0 && str_contains($r[9]['note'], 'the same zones'), $r);
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES ('86040', 'Page', 'AZ', 'Coconino', 36.91, -111.46, 7000)");
$db->exec("INSERT INTO micro_clusters VALUES (14, 1, 'cluster-auto-page', 'Page', '86040', '[]', NULL, NULL, 'automated_seed')");
$r = ZoneSuggester::refresh($db);
$v2 = ZoneSuggester::latest($db, 9);
$t('a new town far from every seed (Page): version 2, with a sixth zone; version 1 is kept', ($r[9]['saved'] ?? 0) === 2 && $v2['version'] === 2 && count($v2['zones']) === 6
    && (int) $db->query('SELECT COUNT(*) FROM zone_snapshots WHERE hub_id = 9')->fetchColumn() === 2, $r);
$t('…its key holds for the zones whose seed holds', in_array('hub_aa:geo_albuquerque_nm', array_column($v2['zones'], 'key'), true));

// ---- the diff against today's geography
$d = ZoneSuggester::diff($db, ZoneSuggester::members($db, $v2['id']));
$t('the diff: today\'s 2 zones with towns, where their towns go; Ancient Borderlands is split, Albuquerque\'s 3 towns stay together', count($d['today']) === 2 && $d['split'] === 1 && $d['today'][4]['to'] === ['hub_aa:geo_albuquerque_nm' => 3]
    && count($d['today'][1]['to']) === 5, $d['today']);
$t('…a town changes when it leaves the suggested zone most of its zone\'s towns go to (Winslow\'s, with 3): 6 of the Borderlands\' 9', $d['today'][1]['main'] === 'hub_aa:geo_winslow_az' && $d['changed'] === 6 && $d['today'][1]['towns'] === 9 && !isset($d['changes'][9]) && isset($d['changes'][4]), [$d['today'][1], $d['changes']]);

// ---- a failure is a ticket, and the page says so
$db->exec('ALTER TABLE micro_clusters RENAME TO mc_away');
SupportIntake::$calls = [];
$r = ZoneSuggester::refresh($db, 'the site, by itself', true);
$db->exec('ALTER TABLE mc_away RENAME TO micro_clusters');
$look = ZoneSuggester::lastLook($db, 9);
$t('a failed suggestion never throws: one ticket (zone-suggester-failed, local/taxonomy), its note says so', str_starts_with($r[9]['note'] ?? '', 'The suggestion failed') && count(SupportIntake::$calls) === 1
    && SupportIntake::$calls[0][1]['id'] === 'zone-suggester-failed' && SupportIntake::$calls[0][1]['component'] === 'local/taxonomy', [$r, SupportIntake::$calls]);
$t('…the last look keeps the error (the page shows it beside the last good suggestion, version 2)', $look['error'] !== '' && ZoneSuggester::latest($db, 9)['version'] === 2, $look);
$r = ZoneSuggester::refresh($db);
$t('…and the next run, working again, clears it', ZoneSuggester::lastLook($db, 9)['error'] === '', [$r, ZoneSuggester::lastLook($db, 9)]);

// ---- the page and the job (wiring)
$page = (string) file_get_contents("$root/website/admin/cluster-tools.php");
$job = (string) file_get_contents("$app/scripts/place_coverage_tick.php");
$t('the places job suggests each run (refresh never throws)', str_contains($job, 'ZoneSuggester::refresh(Database::connection())'));
$t('Taxonomy & clusters: "Zones" under Places (r3d2b1: no longer "(suggested)"), its diff, one filter dropdown, Suggest again', str_contains($page, '>Zones</h2>') && str_contains($page, 'ZoneSuggester::diff(') && str_contains($page, 'data-zs-filter') && str_contains($page, "case 'c_zs_run':"));
$t('r3d2b1 (move 1123 (5)): no Adopt button (adopting is the site\'s, after the Guard task); only Undo and Adopt again, under can(), greyed with the reason', !preg_match('/>Adopt<\/button>/', $page) && !preg_match('/ZoneSuggester::adopt\(/', $page) && str_contains($page, "ZoneSuggester::undo(\$pdo, \$zh, 'Undo by ' . \$who, \$zCan)") && str_contains($page, 'disabled aria-disabled="true" title="\' . tv_e($off)'));
$t('the page names working names, the Guard\'s step and nations\' land as the nation\'s own', str_contains($page, 'working name') && str_contains($page, 'Privacy &amp; 0066 Guard') && str_contains($page, "nation's own named land"));
$t('the left-out line says it is a data gap with a ticket open, never a staff fix (the design gate); its times go through data-tv-time (R27)', str_contains($page, "A data gap: we've opened a ticket, and the next suggestion takes") && !str_contains($page, 'Fix its ZIP')
    && str_contains($page, 'data-tv-time><?= tv_e($zs[\'made_at\']) ?> UTC</time>'));
$t('no browser dialog in the new section (R24)', !preg_match('/\b(alert|confirm|prompt)\(/', substr($page, (int) strpos($page, 'support #326 r3b: zones suggested by code'), 12000)));
$lib = (string) file_get_contents("$app/lib/ZoneSuggester.php");
$t('the suggester never asks an outside service and never writes a town (code, not AI)', !preg_match('/curl_|file_get_contents\(|TravelLegs::prepare|UPDATE micro_clusters|DELETE FROM micro_clusters|Anthropic|Claude/', $lib));

// ---- r3d1: UNIQUE(hub_id, version) (the CTO's condition (2), move 997; the PM's condition (1), move 1075) ------------------------------------
$u1 = new PDO('sqlite::memory:'); $u1->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
ZoneSuggester::reset(); ZoneSuggester::ensure($u1); ZoneSuggester::reset(); ZoneSuggester::ensure($u1);
$ix = array_filter($u1->query('PRAGMA index_list(zone_snapshots)')->fetchAll(PDO::FETCH_ASSOC), fn ($i) => $i['name'] === 'hub_version');
$t('r3d1: zone_snapshots gets UNIQUE(hub_id, version), once (ensure twice)', count($ix) === 1 && (int) array_values($ix)[0]['unique'] === 1 && ZoneSuggester::uniqueVersions($u1) === 'there');
$u1->exec("INSERT INTO zone_snapshots (hub_id, version, params, zones, counts, made_at) VALUES (9, 1, '{}', '{}', '{}', '2026-12-31 03:00:00')");
$dupOk = false; try { $u1->exec("INSERT INTO zone_snapshots (hub_id, version, params, zones, counts, made_at) VALUES (9, 1, '{}', '{}', '{}', '2026-12-31 03:01:00')"); } catch (PDOException $e) { $dupOk = true; }
$t('…a second snapshot with the same hub and version is refused', $dupOk);
$u2 = new PDO('sqlite::memory:'); $u2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$u2->exec("CREATE TABLE zone_snapshots (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_id INT NOT NULL, version INT NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'suggested', method VARCHAR(20) NOT NULL DEFAULT '', params TEXT NOT NULL, zones TEXT NOT NULL, counts TEXT NOT NULL, seen CHAR(40) NOT NULL DEFAULT '', made_at DATETIME NOT NULL, made_by VARCHAR(120) NOT NULL DEFAULT '', checked_at DATETIME NULL)");
$u2->exec("INSERT INTO zone_snapshots (hub_id, version, params, zones, counts, made_at) VALUES (9, 1, '{}', '{}', '{}', 'a'), (9, 1, '{}', '{}', '{}', 'b'), (9, 2, '{}', '{}', '{}', 'c')");
$rowsBefore = $u2->query('SELECT * FROM zone_snapshots ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
SupportIntake::$calls = [];
ZoneSuggester::reset(); ZoneSuggester::ensure($u2);
$dupT = array_values(array_filter(SupportIntake::$calls, fn ($c) => ($c[1]['id'] ?? '') === 'zone-snapshots-duplicate-versions'));
$t('…with duplicates already there: no row changed, no index added, one ticket naming them (the PM\'s condition (1))', $u2->query('SELECT * FROM zone_snapshots ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $rowsBefore
    && !array_filter($u2->query('PRAGMA index_list(zone_snapshots)')->fetchAll(PDO::FETCH_ASSOC), fn ($i) => $i['name'] === 'hub_version')
    && count($dupT) === 1 && str_contains($dupT[0][1]['detail'], 'hub #9 version 1 (2 rows)') && $dupT[0][1]['component'] === 'local/taxonomy', SupportIntake::$calls);
$t('…and the MySQL path is guarded by information_schema (R34): no IF NOT EXISTS inside ALTER, no DELIMITER', str_contains($lib, "information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?")
    && str_contains($lib, 'ALTER TABLE zone_snapshots ADD UNIQUE KEY hub_version (hub_id, version)') && !preg_match('/ALTER TABLE[^;]*IF NOT EXISTS|DELIMITER/', $lib));
ZoneSuggester::reset();

echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
