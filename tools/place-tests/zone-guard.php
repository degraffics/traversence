<?php
// Support #326 r3d2b2 (planning Go with conditions, move 1152): the Guard task the site opens per snapshot (ZoneSuggester::openGuard, once,
// none for a version with the adopted zones' keys, never on a held hub or a failure), adoption only once it is done, the naming task once a
// version is adopted (the Editorial Director, with the CMO), its names checked by code (each refusal with its reason), a second Guard task on
// the names, the names written only then (geo_hubs.name alone; slug and zone_key unchanged), Undo the names, and the tables safe twice.
// SQLite stand-in for the live tables (zone-adopt.php's set-up), stubs for SupportIntake and SupportQueue.
// php tools/place-tests/zone-guard.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);
// Xdebug off (release-send's refusals of 2026-12-31 21:38, 22:32, 22:44): GitHub's ubuntu-26.04 image enables Xdebug 3 (develop mode) by
// default, and Xdebug keeps the local variables of a caught exception's frames alive (from_exception stacks), so a PDOStatement the code
// under test left mid-read stays open and SQLite refuses the test's own DROP TABLE ("database table is locked"). The test measures the code,
// not a debugger, so it runs itself again once with XDEBUG_MODE=off (live runs PHP 8.0 and MySQL, with no Xdebug).
// ZONE_GUARD_XDEBUG=on keeps Xdebug's default, to check the code itself closes its cursors (sm-zone-open-cursors, move 1666)
if (extension_loaded('xdebug') && getenv('XDEBUG_MODE') !== 'off' && getenv('ZONE_GUARD_XDEBUG') !== 'on' && PHP_SAPI === 'cli') {
    putenv('XDEBUG_MODE=off');
    passthru(escapeshellarg(PHP_BINARY) . ' ' . implode(' ', array_map('escapeshellarg', $argv)), $rc);
    exit((int) $rc);
}

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/ZoneSuggester.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/ZoneSuggester.php")) { fwrite(STDERR, "usage: php zone-guard.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

final class SupportIntake { public static array $calls = []; public static array $ids = [];
    public static function receive(string $source, array $payload, ?PDO $pdo = null): array { self::$calls[] = [$source, $payload]; $k = (string) ($payload['id'] ?? ''); self::$ids[$k] ??= 100 + count(self::$ids); return ['id' => self::$ids[$k]]; } }
// the support queue: addTask records each call and makes the task (Queued, or Done at once when $autoDone: its agent ran on the event)
final class SupportQueue { public static array $calls = []; public static bool $fail = false; public static bool $autoDone = false; public static string $autoEvidence = '';
    public static function addTask(PDO $pdo, int $id, string $task, string $action, string $agent, string $who, string $tz = ''): int {
        if (self::$fail) throw new RuntimeException('the queue is down');
        $pdo->prepare('INSERT INTO support_tasks (ticket_id, task, status, evidence) VALUES (?, ?, ?, ?)')->execute([$id, $task, self::$autoDone ? 'Done' : 'Queued', self::$autoDone ? self::$autoEvidence : null]);
        $tid = (int) $pdo->lastInsertId(); self::$calls[] = ['ticket' => $id, 'task' => $task, 'agent' => $agent, 'who' => $who, 'id' => $tid]; return $tid; } }
final class Dispatcher { public static array $woke = []; public static function wake(PDO $pdo, string $job): void { self::$woke[] = $job; } }
require_once "$app/lib/ZoneSuggester.php";
require_once "$app/lib/PlaceCleanup.php";
require_once "$app/lib/PlaceResolver.php";
require_once "$app/lib/PlaceScope.php";
(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); if (PHP_VERSION_ID < 80100) $r->setAccessible(true); $r->setValue(null, true); })();   // SQLite has no SHOW COLUMNS

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'));
foreach ([
    'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)',
    'CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, description TEXT, hub_number INT, status TEXT)',
    'CREATE TABLE hub_counties (id INTEGER PRIMARY KEY AUTOINCREMENT, hub_number INT, state TEXT, county TEXT, geo_hub_id INT)',
    'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT, role TEXT)',
    'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT, associated_zips TEXT, center_lat REAL, center_lon REAL, source TEXT, confidence_score REAL, created_at TEXT, updated_at TEXT)',
    'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
    'CREATE TABLE entities (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, primary_zip TEXT, micro_cluster_id INT NULL)',
    'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, home_cluster_id INT NULL, area_zip TEXT)',
    'CREATE TABLE cluster_overrides (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_id INT, forced_cluster_id INT)',
    'CREATE TABLE user_places (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, level TEXT, scope_slug TEXT)',
    'CREATE TABLE cluster_subgroups (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT, name TEXT, status TEXT)',
    'CREATE TABLE anchors (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, slug TEXT, name TEXT)',
    'CREATE TABLE situation_gaps (id INTEGER PRIMARY KEY AUTOINCREMENT, need_key TEXT, cluster_id INT NULL, status TEXT)',
    'CREATE TABLE crawl_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, cluster_id INT NULL, group_label TEXT, status TEXT)',
    'CREATE TABLE support_tasks (id INTEGER PRIMARY KEY, ticket_id INT, task TEXT, status TEXT)',
] as $sql) $db->exec($sql);
$db->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', '', 9, 'active'), (10, 'great-plains', 'Great Plains', '', 10, 'planned')");
// today's two drawn rows, themes since r3c (their names match app/data/zone-towns.php)
$db->exec("INSERT INTO geo_hubs VALUES (1, 9, 'ancient-borderlands', 'The Ancient Borderlands & Painted Desert', '', 'active', 1, 'theme'), (4, 9, 'albuquerque-metro', 'Albuquerque Metropolitan Core', '', 'planned', 4, 'theme'),
    (20, 10, 'plains', 'Plains', '', 'planned', 1, NULL)");
$db->exec("INSERT INTO hub_counties (hub_number, state, county, geo_hub_id) VALUES (9, 'AZ', 'Navajo', 1), (9, 'NM', 'Bernalillo', 4), (9, 'AZ', 'Apache', 1), (10, 'KS', 'Reno', NULL)");
$db->exec("INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES
    ('85901', 'Show Low', 'AZ', 'Navajo', 34.25, -110.03, 11000), ('86025', 'Holbrook', 'AZ', 'Navajo', 34.90, -110.16, 5000),
    ('87102', 'Albuquerque', 'NM', 'Bernalillo', 35.08, -106.65, 300000), ('87124', 'Rio Rancho', 'NM', 'Sandoval', 35.25, -106.67, 100000),
    ('87301', 'Gallup', 'NM', 'McKinley', 35.53, -108.74, 22000), ('85924', 'Concho', 'AZ', 'Apache', 34.47, -109.60, 500),
    ('67501', 'Hutchinson', 'KS', 'Reno', 38.06, -97.93, 40000)");
$db->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip, associated_zips, source, confidence_score) VALUES
    (1, 1, 'cluster-auto-show-low', 'Show Low', '85901', '[]', 'automated_seed', 1), (2, 1, 'holbrook', 'Holbrook', '86025', '[]', 'manual', 1),
    (3, 4, 'cluster-auto-albuquerque', 'Albuquerque', '87102', '[]', 'automated_seed', 1), (4, 4, 'cluster-auto-rio-rancho', 'Rio Rancho', '87124', '[]', 'automated_seed', 1),
    (5, 1, 'gallup', 'Gallup', '87301', '[]', 'manual', 1)");
$db->exec("INSERT INTO entities (name, primary_zip, micro_cluster_id) VALUES ('Diner', '86025', 2), ('Inn', '87124', 4)");
$geo = fn () => $db->query('SELECT id, hub_id, slug, name, status, sort_order, role, zone_key FROM geo_hubs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$towns = fn () => $db->query('SELECT id, geo_hub_id, slug, name, primary_zip FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$zoneOf = function () use ($db) { $o = []; foreach ($db->query('SELECT id, geo_hub_id FROM micro_clusters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(int) $r['id']] = (int) $r['geo_hub_id']; return $o; };
$snapStatus = fn (int $v) => (string) $db->query('SELECT status FROM zone_snapshots WHERE hub_id = 9 AND version = ' . $v)->fetchColumn();
$A = 'hub_aa:geo_show_low_az'; $B = 'hub_aa:geo_albuquerque_nm'; $C = 'hub_aa:geo_gallup_nm';
$zone = fn (string $k, string $slug, string $name) => ['key' => $k, 'slug' => $slug, 'name' => $name, 'name_step' => 'curate', 'nations' => [], 'states' => [str_contains($slug, '-az') ? 'AZ' : 'NM'], 'towns' => 2, 'people' => 40000, 'reason' => explode(' area', $name)[0] . ' and the towns within an hour of it.'];
$snap = function (int $v, array $zones, array $members, array $unplaced = []) use ($db): int {
    $db->prepare("INSERT INTO zone_snapshots (hub_id, version, status, method, params, zones, counts, seen, made_at, made_by) VALUES (9, ?, 'suggested', 'r3b-1', '{}', ?, '{}', 'x', ?, 'test')")
        ->execute([$v, json_encode(['zones' => $zones, 'unplaced' => $unplaced]), gmdate('Y-m-d H:i:s')]);
    $id = (int) $db->lastInsertId();
    $ins = $db->prepare("INSERT INTO zone_members (snapshot_id, zone_key, cluster_id, cluster_name, why) VALUES (?, ?, ?, '', 'test')");
    foreach ($members as $k => $ids) foreach ($ids as $c) $ins->execute([$id, $k, $c]);
    return $id;
};
$run = function () use ($db) { PlaceResolver::reset(); return PlaceCleanup::auto($db, 'test'); };


// ---- the tables (R34): made by the code, safe twice
$db->exec('ALTER TABLE support_tasks ADD COLUMN evidence TEXT');
ZoneSuggester::ensureAdoption($db);
ZoneSuggester::ensureAdoption($db);
$cols = array_column($db->query('PRAGMA table_info(zone_naming)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$t('ensureAdoption() makes zone_naming (snapshot_id first), safe twice', $cols === ['snapshot_id', 'task_id', 'guard_task_id', 'names', 'refused', 'opened_at', 'named_at', 'written_at', 'backup', 'undone_at'], $cols);
$lib = (string) file_get_contents("$app/lib/ZoneSuggester.php");
$t('…CREATE TABLE IF NOT EXISTS only, no IF NOT EXISTS inside ALTER, no DELIMITER (R34); PHP 8.0 (no readonly, enum, first-class callable)', str_contains($lib, 'CREATE TABLE IF NOT EXISTS zone_naming')
    && !preg_match('/ALTER TABLE[^;]*IF NOT EXISTS|DELIMITER|\breadonly\b|^\s*enum\s|\(\.\.\.\)/m', $lib));

// the design renders (ZG_RENDER=<file>): Admin Zones' own section code at each step, for r3d2b2-render.php to wrap in the page's CSS
$R = (string) (getenv('ZG_RENDER') ?: ''); $shots = [];
if (!function_exists('tv_e')) { function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
$shot = function (string $label, bool $always = false) use (&$shots, $R, $db, $root): string {
    if ($R === '' && !$always) return '';
    $src = (string) file_get_contents("$root/website/admin/cluster-tools.php");
    $a = strpos($src, '<?php   // support #326 r3b: zones suggested by code'); $b = strpos($src, '<?php   // support #326 r3c: the 15 drawn zones');
    $code = str_replace('[$zCan, $zWhy] = ZoneSuggester::can() + [false, \'\'];', '[$zCan, $zWhy] = [true, \'\'];', substr($src, $a, $b - $a));
    $pdo = $db; $csrf = 'x'; $hubId = 9; PlaceResolver::reset();
    ob_start(); try { eval('?>' . $code); } catch (Throwable $x) { echo 'RENDER ERROR ' . $x->getMessage(); } $html = (string) ob_get_clean();
    if ($R !== '') $shots[] = [$label, $html];
    return $html;
};
$navajo = ['nations' => ['Navajo Nation' => 1], 'name_step' => 'guard'] + $zone($A, 'show-low-az', 'Show Low area');
$s1 = $snap(1, [$navajo, $zone($B, 'albuquerque-nm', 'Albuquerque area'), $zone($C, 'gallup-nm', 'Gallup area')], [$A => [1, 2], $B => [3, 4], $C => [5]]);
$db->exec("UPDATE zone_members SET nation = 'Navajo Nation' WHERE snapshot_id = $s1 AND cluster_id = 2");
$geo0 = $geo();
$guardCalls = fn (string $id) => array_values(array_filter(SupportIntake::$calls, fn ($c) => ($c[1]['id'] ?? '') === $id));
$guardRow = fn (int $sid) => $db->query("SELECT * FROM zone_guard WHERE snapshot_id = $sid")->fetch(PDO::FETCH_ASSOC);

// ---- (1) the Guard task, opened by the site, once per snapshot
$r = ZoneSuggester::adopt($db);
$g = $guardCalls('zone-guard-9-v1');
$task = SupportQueue::$calls[0] ?? [];
$t('adopt() opens version 1\'s Guard task: one ticket "zone-guard-9-v1" (local/taxonomy, priority 3)', count($g) === 1 && $g[0][0] === 'system' && $g[0][1]['component'] === 'local/taxonomy' && $g[0][1]['priority'] === 3, SupportIntake::$calls);
$t('…its words list every zone\'s working name and address, nations\' land marked', str_contains($g[0][1]['detail'], 'Show Low area (address show-low-az): on a nation\'s land; inside it: Navajo Nation')
    && str_contains($g[0][1]['detail'], 'Albuquerque area (address albuquerque-nm)') && str_contains($g[0][1]['detail'], 'Gallup area (address gallup-nm)') && str_contains($g[0][1]['what'], 'version 1'), $g[0][1] ?? null);
$t('…one task on that ticket, for the Privacy & 0066 Guards, by the system, at most 400 characters', count(SupportQueue::$calls) === 1 && $task['ticket'] === SupportIntake::$ids['zone-guard-9-v1'] && $task['agent'] === 'Privacy & 0066 Guards'
    && $task['who'] === 'the system' && mb_strlen($task['task']) <= 400 && str_contains($task['task'], '3 working names') && str_contains($task['task'], '1 on a nation'), SupportQueue::$calls);
$t('…its zone_guard row holds the task (not the placeholder 0)', (int) $guardRow($s1)['task_id'] === $task['id'] && $guardRow($s1)['done_at'] === null);
$t('…and nothing is adopted until it is done', $r[9]['adopted'] === 0 && str_contains($r[9]['note'], 'waits for its Privacy & 0066 Guard task') && $geo() === $geo0 && $snapStatus(1) === 'suggested', $r);
$shot('1. Suggested: the site has opened its Guard task');
$db->exec('UPDATE support_tasks SET ticket_id = 0 WHERE id = ' . $task['id']); $shot('2. The Guard task\'s ticket can\'t be found'); $db->exec('UPDATE support_tasks SET ticket_id = ' . $task['ticket'] . ' WHERE id = ' . $task['id']);
ZoneSuggester::adopt($db);
$t('adopt() again: no second ticket or task (the row went in first)', count($guardCalls('zone-guard-9-v1')) === 1 && count(SupportQueue::$calls) === 1 && ZoneSuggester::openGuard($db, 9) === '');
$t('…refreshHub opens it on the event that saves a version (R38)', (bool) preg_match("/'saved' => \\\$v[^\\n]*\\n/", $lib) && (bool) preg_match('/self::look\(\$pdo, \$hubId, \[[^\]]*\]\);\s*\n\s*self::openGuard\(\$pdo, \$hubId\);[^\n]*\n\s*return \[\'saved\' => \$v/', $lib));

// ---- done: adopted, and the naming task opens once
$gt = $task['id'];
$db->exec("UPDATE support_tasks SET status = 'Done' WHERE id = $gt");
Dispatcher::$woke = [];
ZoneSuggester::onTaskDone($db, $gt);
$t('its Guard task done: marked and the places job woken', $guardRow($s1)['done_at'] !== null && Dispatcher::$woke === ['place_coverage_tick']);
$r = ZoneSuggester::adopt($db);
$t('…then adopted by code', $r[9]['adopted'] === 1 && $snapStatus(1) === 'adopting', $r);
$nm = $guardCalls('zone-names-9-v1');
$nt = SupportQueue::$calls[1] ?? [];
$t('the naming task opens once adopted: ticket "zone-names-9-v1", the Editorial Director, the CMO named, "<slug> = <name>" asked', count($nm) === 1 && $nt['agent'] === 'Editorial Director' && str_contains($nt['task'], 'With the CMO')
    && str_contains($nt['task'], '"<address> = <name>"') && mb_strlen($nt['task']) <= 400 && str_contains($nm[0][1]['detail'], '- gallup-nm = Gallup area (working name)'), [$nm, $nt]);
$naming = fn () => ZoneSuggester::naming($db, $s1);
$t('…zone_naming holds it, opened, not named', $naming()['task_id'] === $nt['id'] && $naming()['named_at'] === null && $naming()['done'] === false);
$run(); ZoneSuggester::settle($db); ZoneSuggester::adopt($db);
$t('…once only: settle and adopt again open no second naming task', count($guardCalls('zone-names-9-v1')) === 1 && count(SupportQueue::$calls) === 2 && $snapStatus(1) === 'adopted');
$t('…adoption() carries the naming for Admin Zones', (ZoneSuggester::adoption($db, 9)['naming']['task_id'] ?? 0) === $nt['id']);
$shot('3. Adopted: the naming task is open');

// ---- (4) the names checked, each refusal with its reason
$live = function () use ($db) { $o = []; foreach ($db->query("SELECT id, slug, name FROM geo_hubs WHERE role = 'zone' AND status <> 'retired'")->fetchAll(PDO::FETCH_ASSOC) as $r) $o[$r['slug']] = ['id' => (int) $r['id'], 'name' => $r['name']]; return $o; };
$c = ZoneSuggester::checkNames($db, "show-low-az = White Mountains\nalbuquerque-nm = Navajo Country\ngallup-nm = Albuquerque Metro Area\nold-x = Somewhere\nshow-low-az = Second\n"
    . "gallup-nm = \ngallup-nm = " . str_repeat('x', 121) . "\nalbuquerque-nm = Gallup area\nalbuquerque-nm = Albuquerque Metropolitan Core\nno line here", $live(), $s1);
$why = array_column($c['refused'], 'why');
$has = fn (string $w) => (bool) array_filter($why, fn ($x) => str_contains($x, $w));
$t('accepted: show-low-az = White Mountains (only)', $c['names'] === ['show-low-az' => 'White Mountains'], $c);
$t('refused: a nation\'s name, from the snapshot\'s members (decisions/0066)', $has('is a nation\'s name (Navajo Nation)'), $why);
$t('refused: a statistical-area name (CBSA, metro area)', $has('statistical area or a tourism region'), $why);
$t('refused: a tourism region\'s name (a theme row\'s name)', count(array_filter($c['refused'], fn ($r) => $r['name'] === 'Albuquerque Metropolitan Core' && str_contains($r['why'], 'tourism region'))) === 1, $c['refused']);
$t('refused: a slug not among the zones in use', $has('not an address of the zones in use'));
$t('refused: a zone named twice, empty, over 120 characters, another zone\'s name', $has('named twice') && $has('the name is empty') && $has('longer than 120') && $has('another zone has that name (gallup-nm)'), $why);
$nr = array_values(array_filter($c['refused'], fn ($r) => str_contains($r['why'], 'is a nation\'s name')));
$t('r3e (the Guard\'s 1573): a nation refusal keeps its slug and the reason only: the typed name blanked, nowhere in the refusal', count($nr) === 1 && $nr[0]['slug'] === 'albuquerque-nm' && $nr[0]['name'] === ''
    && stripos(json_encode($c['refused'], JSON_UNESCAPED_UNICODE), 'navajo country') === false, $nr);
$t('…eight refusals, each with its slug, name and reason', count($c['refused']) === 8 && count(array_filter($c['refused'], fn ($r) => $r['slug'] !== '' && $r['why'] !== '')) === 8, $c['refused']);
// r3e (the Guard's No-go 1727): the nation check runs before every refusal but the held ones: a nation's name in a line that also fails an
// earlier check (not an address, named twice, over 120 characters, empty after it) is still refused as a nation's name, the typed name blanked
foreach (['not an address' => "old-x = Navajo Country", 'named twice' => "gallup-nm = Red Mesa\ngallup-nm = Navajo Country", 'over 120 characters' => "gallup-nm = Navajo Country " . str_repeat('x', 120),
          'named twice and not plain-cased' => "show-low-az = Pine\nshow-low-az = NAVAJO COUNTRY", 'an address not in use, squeezed' => "retired-zone = NavajoCountry"] as $case => $ev) {
    $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
    $nr = array_values(array_filter($c['refused'], fn ($r) => str_contains($r['why'], 'is a nation\'s name (Navajo Nation)')));
    $t("r3e (Guard 1727): a nation's name in a line that is also $case: refused as a nation's name, the typed name blanked, nowhere stored",
        count($nr) === 1 && $nr[0]['name'] === '' && !array_filter($c['refused'], fn ($r) => stripos((string) $r['name'], 'navajo') !== false) && stripos(json_encode($c, JSON_UNESCAPED_UNICODE), 'navajo country') === false
        && ($case !== 'named twice' || $c['names'] === ['gallup-nm' => 'Red Mesa']), $c);
}

// r3e (the Guard's No-go 1732): a nation's name typed in the address slot, alone or split across both slots, near spellings too: the address
// blanked as well, only the reason (naming the nation, a public fact) kept; never stored, shown or written in a task's words
foreach (['navajo-country = Pine', 'navajo = Country', 'nav4jo-country = Pine', 'nabajo = Pine Flats', 'nava = jo Country', "show-low-az = Pine\nnavajo-land = Mesa"] as $ev) {
    $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
    $nr = array_values(array_filter($c['refused'], fn ($r) => str_contains($r['why'], 'the address holds a nation\'s name (Navajo Nation)')));
    $t("r3e (Guard 1732): \"" . str_replace("\n", ' / ', $ev) . "\": refused with the address and the name blanked, the reason naming the nation", count($nr) === 1 && $nr[0]['slug'] === '' && $nr[0]['name'] === ''
        && !preg_match('/nav[a4@]?[jb]o|nabajo|jo country/i', json_encode(array_map(fn ($r) => [$r['slug'], $r['name']], $c['refused']))) && !isset($c['names']['navajo-country']), $c);
}
// sm-zone-nation-slug (move 1746, Release & QA's 1744 advisory): a zone IN USE whose own address holds a nation's word can't be named: the
// line fails closed and says why (the nation named, a public fact), the address and name blanked. Live read 2027-01-01: no zone row in use
// on live (geo_hubs role 'zone': 0 of 15 rows), so no live zone is caught; this pins the message if one ever is (then: the Guard decides, 1746)
$inUse = $live() + ['navajo-flats-az' => ['id' => 990, 'name' => 'Navajo Flats area']];
$c = ZoneSuggester::checkNames($db, "navajo-flats-az = Pine Flats\nshow-low-az = White Mountains", $inUse, $s1);
$t("sm-zone-nation-slug (1746): a zone in use whose address holds a nation's word: refused, fail closed, with the nation named and nothing typed kept",
    $c['names'] === ['show-low-az' => 'White Mountains'] && $c['refused'] === [['slug' => '', 'name' => '', 'why' => "the address holds a nation's name (Navajo Nation): a nation's land is shown as its own, never inside a zone's name or address"]], $c);
$c = ZoneSuggester::checkNames($db, "show-low-az = White Mountains\ngallup-nm = Red Mesa", $live(), $s1);
$t('…plain addresses and names still taken (no false nation match across the slots)', $c['names'] === ['show-low-az' => 'White Mountains', 'gallup-nm' => 'Red Mesa'] && $c['refused'] === [], $c);
$c = ZoneSuggester::checkNames($db, "navajo-country = Pine\nold-x = Somewhere", $live(), $s1);
$g = ZoneSuggester::refusalGroups($c['refused']);
$t('…the grouped counts and Show each: the nation\'s address counted as "an address", never shown', $g[0]['slug'] === '' && !preg_match('/navajo-country/i', json_encode($g)) && $g[1]['slug'] === 'old-x', $g);

// ---- a held name (the Guard's No-go, move 1368): refused with only its slug and the reason, never stored or shown
$db->exec('CREATE TABLE landmarks (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT)');
$db->exec('CREATE TABLE ' . Database::t('landmark_loads') . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, file TEXT, started_at TEXT, finished_at TEXT)');
$db->exec("INSERT INTO landmarks (name, status) VALUES ('Kiva Spring', 'held'), ('Painted Rock', 'shown')");
$c = ZoneSuggester::checkNames($db, "gallup-nm = Kiva Spring Area\nalbuquerque-nm = Painted Rock Country", $live(), $s1);
$hr = $c['refused'][0] ?? [];
$t('a held name: refused "is a name the site holds back"; a shown landmark\'s name is taken', count($c['refused']) === 1 && $hr['slug'] === 'gallup-nm' && str_contains((string) $hr['why'], 'holds back') && $c['names'] === ['albuquerque-nm' => 'Painted Rock Country'], $c);
$t('…the refusal keeps only its slug and the reason: name \'\', held true, the name nowhere in it', $hr['name'] === '' && ($hr['held'] ?? false) === true && stripos(json_encode($c['refused'], JSON_UNESCAPED_UNICODE), 'kiva') === false, $hr);
$was = $db->query("SELECT refused FROM zone_naming WHERE snapshot_id = $s1")->fetchColumn();
$db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([json_encode($c['refused'], JSON_UNESCAPED_UNICODE), $s1]);
$html = $shot('3b. A held name refused: only its address and the reason', true);
$t('…Admin Zones shows "gallup-nm: is a name the site holds back", never the held name', str_contains($html, '<b>gallup-nm</b>: is a name the site holds back') && stripos($html, 'kiva') === false && !str_contains($html, 'RENDER ERROR'), mb_substr($html, 0, 300));
// ---- r3e (the Guard's 1573): leet and near spellings, on the held side only (1→i/l, 0→o, 3→e, 4→a, 5→s, 7→t, @→a; w↔v, b↔v, x↔h; l↔i, j→jh), fail closed
$nearHeld = ['K1va Spring', 'Kiwa Spring', 'Klva Spring', 'Kiba Spring', 'K1v4 5pr1ng', 'Kiv@ Spring', 'KIVA SPR1NG', 'Kiva Spr!ng Mesa' => null, 'Klwa-5pring', 'kiva 5pring'];
$bad = [];
foreach ($nearHeld as $k0 => $v) {
    if ($v === null) continue;
    foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
        $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
        if (!(count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['refused'][0]['name'] === '' && $c['names'] === [] && stripos(json_encode($c, JSON_UNESCAPED_UNICODE), strtolower(substr($v, 0, 4))) === false)) $bad[] = [$slot, $v, $c];
    }
}
$t('r3e: held "Kiva Spring" written with leet or near letters (K1va, Kiwa, Klva, Kiba, K1v4 5pr1ng, Kiv@, KIVA SPR1NG, Klwa-5pring) refused as held in both slots, nothing typed kept', $bad === [], $bad);
$bad = [];
foreach (['Nabajo Country', 'Navaxo Country', 'Navajho Country', 'N4vajo Country', 'Nav@jo Country', 'D1ne Country', 'Dlne Mesa', 'NabajoCountry', 'Dinetah Country'] as $v) {
    $c = ZoneSuggester::checkNames($db, "albuquerque-nm = $v", $live(), $s1);
    if (!($c['names'] === [] && count($c['refused']) === 1 && str_contains($c['refused'][0]['why'], "is a nation's name (Navajo Nation)") && $c['refused'][0]['name'] === '')) $bad[] = [$v, $c];
}
$t('r3e: a nation\'s name or alias with leet or near letters (Nabajo, Navaxo, Navajho, N4vajo, Nav@jo, D1ne, Dlne, NabajoCountry; Dinetah, CTO 1551 (3)) refused as a nation\'s name, the name blanked', $bad === [], $bad);
$bad = [];
foreach (['K&#105;va <b Spring>', "A\u{0142}ee Spring", "Din\u{00E9}Country", "Din\u{00E9}tah Country"] as $v) {
    $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
    if (!($c['names'] === [] && count($c['refused']) === 1 && $c['refused'][0]['why'] === ZoneSuggester::UNPLAIN_WHY && $c['refused'][0]['name'] === '')) $bad[] = [$v, $c];
}
$t('r3e: the CTO\'s 1551 advisories stay closed: an entity with a tag, a stroke letter, "DinéCountry", "Dinétah Country" refused as not plain, nothing kept', $bad === [], $bad);
$c = ZoneSuggester::checkNames($db, "show-low-az = White Mountains\nalbuquerque-nm = Painted Rock Country\ngallup-nm = Dinosaur Flats", $live(), $s1);
$t('…and names near neither are still taken (White Mountains, Painted Rock Country, Dinosaur Flats)', $c['names'] === ['show-low-az' => 'White Mountains', 'albuquerque-nm' => 'Painted Rock Country', 'gallup-nm' => 'Dinosaur Flats'] && $c['refused'] === [], $c);
// the held check runs before every other refusal (the Guard's No-go 1387): a held name refused for an earlier reason is still never stored or shown
$held4 = [];
foreach (['an unknown address' => "old-x = Kiva Spring Area", 'a zone named twice' => "show-low-az = White Mountains\nshow-low-az = Kiva Spring Area",
          'over 120 characters' => 'gallup-nm = Kiva Spring ' . str_repeat('x', 110), 'a nation\'s name with it' => 'gallup-nm = Navajo Kiva Spring'] as $case => $ev) {
    $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
    $hr = array_values(array_filter($c['refused'], fn ($r) => str_contains((string) $r['why'], 'holds back')));
    $t("a held name with $case: refused \"holds back\" first, name '', held true, the name nowhere in the refusal", count($hr) === 1 && $hr[0]['name'] === '' && ($hr[0]['held'] ?? false) === true
        && stripos(json_encode($c, JSON_UNESCAPED_UNICODE), 'kiva') === false, $c);
    $held4 = array_merge($held4, $c['refused']);
}
$db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([json_encode($held4, JSON_UNESCAPED_UNICODE), $s1]);
$html = $shot('3c. Held names refused for other reasons too: never shown', true);
$t('…Admin Zones with all four stored: the held name nowhere in it', stripos($html, 'kiva') === false && substr_count($html, 'is a name the site holds back') >= 4 && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 600));
$db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([$was, $s1]);

// ---- (3) the naming task done: nothing taken asks again; names given go to a second Guard task
// (with a held name typed in the address slot, the Guard's No-go 1403: refused with slug '', never in the refusal, the next task's words or Admin)
$db->exec("UPDATE support_tasks SET status = 'Done', evidence = 'albuquerque-nm = Navajo Country
kiva-spring-area = Pine Country' WHERE id = " . $nt['id']);
ZoneSuggester::onTaskDone($db, $nt['id']);
$n = $naming();
$again = SupportQueue::$calls[2] ?? [];
$t('no name could be taken: the naming task again on the same ticket, with the reasons (never a dead end)', $n['task_id'] === $again['id'] && $again['agent'] === 'Editorial Director' && $again['ticket'] === $nt['ticket']
    && str_contains($again['task'], 'Name again (refused: albuquerque-nm:') && $n['named_at'] === null && count($n['refused']) === 2, [$n, $again]);
$ha = array_values(array_filter($n['refused'], fn ($r) => !empty($r['held'])));
$t('a held name in the address slot: refused "the address holds a name the site holds back", slug \'\', name \'\', held true', count($ha) === 1 && $ha[0]['slug'] === '' && $ha[0]['name'] === '' && str_contains($ha[0]['why'], 'the address holds a name the site holds back'), $n['refused']);
$t('…kiva nowhere in the stored refusal or the next task\'s words ("an address: …" there)', stripos((string) $db->query("SELECT refused FROM zone_naming WHERE snapshot_id = $s1")->fetchColumn(), 'kiva') === false
    && stripos($again['task'], 'kiva') === false && str_contains($again['task'], 'an address: the address holds a name'), $again['task']);
$html = $shot('3d. A held name typed as the address: never shown', true);
$kivas = ["Kiva's Spring", 'Kiva’s Spring', 'KivaSpring', 'kivaspring', 'Kíva Spring', 'KÍVA SPRÏNG', 'kIvA sPrInG', 'Kiva-Spring', 'Kiva.Spring', 'Kiva_Spring', 'Kiva - Spring',
    'Old Kiva Spring Road', 'The Kiva Springs Country', "Kiva\u{00A0}Spring", "Ki\u{200B}va Spring", "Kiva\u{200B}\u{00A0}Spring", 'kiva-spring-area', 'kiva--spring', 'Kiva  Spring',
    // look-alikes shown as the held name (the Guard's No-go 1419): Cyrillic а (U+0430), fullwidth, dotless ı, Greek Κ, Cyrillic Ѕ, fullwidth with an ideographic space
    "Kiv\u{0430} Spring", "\u{FF2B}\u{FF49}\u{FF56}\u{FF41} Spring", "K\u{0131}va Spring", "\u{039A}iva Spring", "Kiva \u{0405}pring", "\u{FF2B}\u{FF49}\u{FF56}\u{FF41}\u{3000}\u{FF33}\u{FF50}\u{FF52}\u{FF49}\u{FF4E}\u{FF47}"];
// any trace of the held word, whatever its spelling or script, in what is stored or shown
$KIV = '/[k\x{FF2B}\x{FF4B}\x{039A}\x{03BA}\x{041A}\x{043A}]\W*[i\x{00ED}\x{00CD}\x{0131}\x{FF49}\x{0456}]\W*[v\x{FF56}]\W*[a\x{0430}\x{FF41}]/iu';
foreach ($kivas as $v) foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
    $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
    $j = json_encode($c, JSON_UNESCAPED_UNICODE);
    $t('held variant in ' . $slot . ' (' . json_encode($v) . '): refused as held, nothing typed kept', count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['refused'][0]['name'] === '' && $c['names'] === []
        && !preg_match($KIV, $j) && ($slot === 'the name' || $c['refused'][0]['slug'] === ''), $c);
}
$t('…nor in the Admin render ("an address: …")', stripos($html, 'kiva') === false && str_contains($html, '<b>an address</b>: the address holds a name the site holds back') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 600));
// ---- held names stored accented or possessive, and the server without intl or iconv (the Guard's No-go 1419; sm-php-intl-check, move 1418):
// the held side is folded from the landmark's raw name the same way as the typed side, so each held spelling catches every variant, in both slots
$wasD = $db->query("SELECT refused FROM zone_naming WHERE snapshot_id = $s1")->fetchColumn();
$heldFix = ['Kiva Spring', 'Kíva Spring', "Kiva's Spring"];
$plainVars = ['Kiva Spring', 'KivaSpring', 'Kiva-Spring', 'kiva spring', "Kiva's Spring", 'Kíva Spring'];
$ctype = setlocale(LC_CTYPE, '0');
foreach (['' => 'with intl', 'iconv' => 'without intl, iconv under LC_CTYPE C', 'plain' => 'without intl or iconv'] as $fm => $mode) {
    ZoneSuggester::$foldMode = $fm;
    setlocale(LC_CTYPE, $fm === 'iconv' ? 'C' : $ctype);   // the CTO's No-go 1421: iconv //TRANSLIT under C gives 'k?va'
    foreach ($heldFix as $hf) {
        $db->exec('DELETE FROM landmarks');
        $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held'), ('Painted Rock', 'shown')")->execute([$hf]);
        $bad = []; $all = [];
        foreach (array_merge($plainVars, $kivas) as $v) foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
            $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
            $ok = count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['refused'][0]['name'] === '' && $c['names'] === []
                && !preg_match($KIV, json_encode($c, JSON_UNESCAPED_UNICODE)) && ($slot === 'the name' || $c['refused'][0]['slug'] === '');
            if (!$ok) $bad[] = [$slot, $v, $c];
            $all = array_merge($all, $c['refused']);
        }
        $t('held ' . json_encode($hf, JSON_UNESCAPED_UNICODE) . " ($mode): " . (2 * count(array_merge($plainVars, $kivas))) . ' variants × both slots refused as held, nothing typed kept', $bad === [], $bad);
        $db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([json_encode($all, JSON_UNESCAPED_UNICODE), $s1]);
        $h2 = $shot('3e', true); if ($R !== '') array_pop($shots);   // checked here, not one of the review's renders
        $t('…stored in zone_naming.refused and shown by Admin Zones: no trace of the held word', !preg_match($KIV, (string) $db->query("SELECT refused FROM zone_naming WHERE snapshot_id = $s1")->fetchColumn())
            && !preg_match($KIV, $h2) && !str_contains($h2, 'RENDER ERROR'));
    }
    $c = ZoneSuggester::checkNames($db, "gallup-nm = Painted Rock Country\nalbuquerque-nm = Sandia Country", $live(), $s1);
    $t("…($mode) names that hold no held name are still taken", $c['refused'] === [] && count($c['names']) === 2, $c);
}
// ---- fail closed (the CTO's No-go 1421, the Guard's 1438, the CTO's 1439): a letter folding can't make plain is never let through, whatever
// FOLD_MAP holds; a held name's such letter matches any one letter or none; the nation check folded too. Every mode, both slots.
$TRACE = '/iv|va|spr|ntsaa|ntsa|navaj|avajo/iu';   // any part of what was typed
$unmapped = ["Kiv\u{1EA1} Spring", "\u{1E30}iva Spring", "K\u{0268}va Spr\u{0268}ng", "K\u{1E2D}va Spr\u{1E2D}ng", "K\u{1EC9}va Spr\u{1EC9}ng", "Kiv\u{01FB} Spring",
    "\u{1D40A}iva Spring", "Kiv\u{2C65} Spring", "K\u{1ECB}va Spring", "Kiva Sprin\u{01E5}", "\u{13E6}iva Spring", "K\u{02AE}va Spring"];
$pick = fn (array $r) => mb_chr(intdiv($r[0] + $r[1], 2), 'UTF-8');   // fixed, so every run (and runner) checks the same letters
$rand = [];   // a few random letters from scripts no folding makes plain (Cherokee, Armenian, Georgian, Ethiopic, Hebrew)
foreach ([[0x13A0, 0x13F4], [0x0561, 0x0586], [0x10D0, 0x10F0], [0x1200, 0x1248], [0x05D0, 0x05EA], [0x0531, 0x0556]] as $r) $rand[] = 'Pine ' . $pick($r) . 'ountry';
$heldRaw = ['Kiva Spring', "T\u{01EB}\u{0301} Ntsaa Wash", "T\u{02AE} Ntsaa Wash"];   // Navajo ǫ́ (CTO 1439), and an IPA letter no map holds
$heldTyped = ['To Ntsaa Wash', "T\u{01EB} Ntsaa Wash", "T\u{01EB}\u{0301} Ntsaa Wash", 'Tntsaawash', 'TO-NTSAA WASH'];
$natTyped = ["Nav\u{0430}jo Country", "N\u{00E1}vajo Country", 'NavajoCountry', "\u{FF2E}avajo Country", 'Navajo Country'];
foreach (['' => 'with intl', 'iconv' => 'without intl, iconv under LC_CTYPE C', 'plain' => 'without intl or iconv'] as $fm => $mode) {
    ZoneSuggester::$foldMode = $fm;
    setlocale(LC_CTYPE, $fm === 'iconv' ? 'C' : $ctype);
    $db->exec('DELETE FROM landmarks');
    $ins = $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held')");
    foreach ($heldRaw as $h) $ins->execute([$h]);
    $db->exec("INSERT INTO landmarks (name, status) VALUES ('Painted Rock', 'shown')");
    $bad = [];
    foreach (array_merge($unmapped, $heldTyped) as $v) foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
        $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
        $r0 = $c['refused'][0] ?? [];
        if (!(count($c['refused']) === 1 && ($r0['held'] ?? false) === true && $r0['name'] === '' && $c['names'] === [] && !preg_match($TRACE, json_encode($c, JSON_UNESCAPED_UNICODE))
            && ($slot === 'the name' || $r0['slug'] === '') && (str_contains($r0['why'], 'holds back') || $r0['why'] === ZoneSuggester::UNPLAIN_WHY))) $bad[] = [$slot, $v, $c];
    }
    $t("fail closed ($mode): " . count($unmapped) . " letters outside FOLD_MAP and held 'T\u{01EB}\u{0301} Ntsaa Wash' / 'T\u{02AE} Ntsaa Wash' (" . count($heldTyped) . " spellings) × both slots: refused, nothing typed kept", $bad === [], $bad);
    $c = ZoneSuggester::checkNames($db, "gallup-nm = Kiv\u{1EA1} Spring", $live(), $s1);
    $t("…($mode) 'Kiv\u{1EA1} Spring' refused with slug '' and \"" . ZoneSuggester::UNPLAIN_WHY . '" where the map can\'t fold it', ($fm === '' && ($c['refused'][0]['held'] ?? false) === true) || (($c['refused'][0] ?? []) === ['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]), $c);
    $db->exec('DELETE FROM landmarks');   // no held name at all: the fail-closed rule alone
    $bad = [];
    foreach (array_merge($unmapped, $rand) as $v) foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Painted Rock Country"] as $slot => $ev) {
        $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
        $unp = $c['refused'] === [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]] && $c['names'] === [];
        // plan 1546: the typed side is never folded, so every one of these is refused as not plain, in every mode ('ạ' too, which NFD would make 'a')
        if (!$unp) $bad[] = [$slot, $v, $c];
    }
    $t("…($mode) no held name: random letters " . json_encode(array_map(fn ($r) => mb_substr($r, 5, 1), $rand), JSON_UNESCAPED_UNICODE) . ' and the unmapped ones refused, nothing typed kept, in both slots', $bad === [], $bad);
    $c = ZoneSuggester::checkNames($db, "gallup-nm = Painted Rock Country\nalbuquerque-nm = St. John's Wash\nshow-low-az = Espa\u{00F1}ola Pine\u{2013}Top", $live(), $s1);
    $t("…($mode) names in plain letters still taken; 'Española Pine–Top' (ñ, an en dash) refused as not plain, nothing of it kept (plan 1546)", count($c['names']) === 2 && $c['names']['albuquerque-nm'] === "St. John's Wash"
        && $c['refused'] === [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]] && stripos(json_encode($c['refused']), 'espa') === false, $c);
    $bad = [];
    foreach ($natTyped as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        $want = preg_match('/[^\x20-\x7E]/', $v) ? [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]] : null;   // plan 1546: not plain, refused as such
        if (!($c['names'] === [] && count($c['refused']) === 1 && ($want !== null ? $c['refused'] === $want : str_contains($c['refused'][0]['why'], "is a nation's name (Navajo Nation)")))) $bad[] = ['the name', $v, $c];
        $c = ZoneSuggester::checkNames($db, "$v = Pine Country", $live(), $s1);
        if (!($c['names'] === [] && !preg_match($TRACE, json_encode($c['refused'], JSON_UNESCAPED_UNICODE)))) $bad[] = ['the address', $v, $c];
    }
    $t("…($mode) a nation's name: " . implode(', ', $natTyped) . ' refused, as not plain where a letter isn\'t plain ASCII, else as a nation\'s name; in the address slot nothing kept', $bad === [], $bad);
    // the CTO's No-go 1453: (a) a letter folded from another character is optional on the held side (a lone held 'Tǫ́ Ntsaa Wash', ǫ now in
    // FOLD_MAP); (b) the held match is a plain loop, not a regex: a 300-character held name and line finish fast, and an error counts as held
    $db->exec('DELETE FROM landmarks');
    $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held')")->execute(["T\u{01EB}\u{0301} Ntsaa Wash"]);
    $bad = [];
    foreach (['Tntsaawash', 'Tontsaawash', 'To Ntsaa Wash', 'T Ntsaa Wash', 'Old Tntsaa Wash Road'] as $v) foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
        $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
        if (!(count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['names'] === [] && !preg_match($TRACE, json_encode($c, JSON_UNESCAPED_UNICODE)))) $bad[] = [$slot, $v, $c];
    }
    $t("…($mode) a lone held 'T\u{01EB}\u{0301} Ntsaa Wash': 'Tntsaawash', 'Tontsaawash', 'To Ntsaa Wash' refused as held in both slots (a folded letter matches itself or nothing)", $bad === [], $bad);
    $long = trim(str_repeat("T\u{01EB}\u{0301} \u{02AE}a ", 43));   // 300 characters of optional and wild letters
    $db->exec('DELETE FROM landmarks');
    $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held')")->execute([$long]);
    $t0 = microtime(true); $cy = ZoneSuggester::checkNames($db, 'gallup-nm = ' . trim(str_repeat('Toa ', 75)), $live(), $s1); $msY = (microtime(true) - $t0) * 1000;
    $t0 = microtime(true); $cn = ZoneSuggester::checkNames($db, 'gallup-nm = ' . trim(str_repeat('Tob ', 75)), $live(), $s1); $msN = (microtime(true) - $t0) * 1000;
    $t("…($mode) a " . mb_strlen($long) . '-character held name against a 300-character line: refused as held on a match, not on a miss, each under 1 s, linear not exponential (' . round($msY, 1) . ' / ' . round($msN, 1) . ' ms)',
        mb_strlen($long) >= 300 && ($cy['refused'][0]['held'] ?? false) === true && $cy['names'] === [] && empty($cn['refused'][0]['held']) && str_contains((string) ($cn['refused'][0]['why'] ?? ''), 'longer than') && $msY < 1000 && $msN < 1000, [$cy, $cn, $msY, $msN]);
    $db->exec('DELETE FROM landmarks');
    $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held')")->execute(["T\u{01EB}\u{0301} Ntsaa Wash"]);
    // the CTO's No-go 1481 [B]: a step costs O(states), never a fresh walk per state: 400 optional or 4-spelling letters against 1000 characters
    $hpR = new ReflectionMethod(ZoneSuggester::class, 'heldPattern'); if (PHP_VERSION_ID < 80100) $hpR->setAccessible(true);
    $hmR = new ReflectionMethod(ZoneSuggester::class, 'heldMatch'); if (PHP_VERSION_ID < 80100) $hmR->setAccessible(true);
    $slow = []; $wrong = [];
    foreach ([['abc' . str_repeat("\u{0142}", 400) . 'q', 'abc' . str_repeat('lh', 498) . 'z', false, false], ['abc' . str_repeat("\u{00E9}", 400) . 'q', 'abc' . str_repeat('e', 996) . 'z', false, false],
              ['abc' . str_repeat("\u{0142}", 400) . 'q', str_repeat('x', 396) . 'abc' . str_repeat('lh', 300) . 'q', true, false], ['abc' . str_repeat("\u{0142}", 400), 'abc' . str_repeat('thl', 299) . 'zzzz', false, true],
              ['abc' . str_repeat("\u{0142}", 400), 'abc' . str_repeat('thl', 99) . str_repeat('hl', 301) . 'zz', true, true], ['abc' . str_repeat("\u{02AE}", 400) . 'q', 'abc' . str_repeat('x', 996) . 'z', false, false]] as [$hn, $line, $want, $strict]) {
        $pp = $hpR->invoke(null, $hn, $strict);
        $t0 = microtime(true); $got = $hmR->invoke(null, $pp, $line); $ms = (microtime(true) - $t0) * 1000;
        if ($ms >= 1000) $slow[] = [mb_substr($hn, 0, 5), round($ms, 1)];
        if ($got !== $want) $wrong[] = [mb_substr($hn, 0, 5), $strict, $want, $got];
    }
    $t("…($mode) 400 optional, 4-spelling or wild letters against 1000 characters: each under 1 s (a backtracking walk would take hours), matched and missed rightly", $slow === [] && $wrong === [], [$slow, $wrong]);
    // the CTO's No-go 1568 [F]: heldMatch() against a regex reference, anywhere and at the start, on random patterns whose first tokens are
    // often optional or wild (seeded, so the same every run)
    mt_srand(1568); $refBad = []; $refN = 0;
    $hmA = fn (array $pp, string $q, bool $at) => $hmR->invoke(null, $pp, $q, $at);
    $refBad = $hmA([['w', 0, 3], ['a', ['x']], ['a', ['y']]], 'axy', true) === true ? [] : [['[w(0,3),x,y] on axy at the start', false]];
    for ($i = 0; $i < 750; $i++) {   // 1500 cases a mode: well inside the check's 120 s on any runner
        $pp = []; $rx = '';
        for ($k = 0, $len = mt_rand(1, 5); $k < $len; $k++) {
            if (mt_rand(0, 2) === 0) { $lo = mt_rand(0, 2); $hi = mt_rand(max(1, $lo), 3); $pp[] = ['w', $lo, $hi]; $rx .= "[a-z0-9]{" . $lo . ',' . $hi . '}'; continue; }
            $sp = []; for ($j = 0, $ns = mt_rand(1, 3); $j < $ns; $j++) { $L = mt_rand(0, 2); $w = ''; for ($c = 0; $c < $L; $c++) $w .= 'xyz'[mt_rand(0, 2)]; $sp[] = $w; }
            $sp = array_values(array_unique($sp));
            if ($sp === ['']) $sp = ['x', ''];
            $pp[] = ['a', $sp]; $rx .= '(?:' . implode('|', $sp) . ')';
        }
        $q = ''; for ($c = 0, $L = mt_rand(1, 8); $c < $L; $c++) $q .= 'axyz'[mt_rand(0, 3)];
        foreach ([false, true] as $at) {
            $refN++;
            // (*NO_START_OPT): PCRE2 10.46's start-of-match optimization (Ubuntu 26.04's PHP 8.5) misses real matches such as
            // /(?:yx|xz)[a-z0-9]{0,2}z/ on 'azaxzza' (release-send's refusals of 2026-12-31 21:38 and 22:32); the reference must be right
            $want = (bool) preg_match('/(*NO_START_OPT)' . ($at ? '^' : '') . $rx . '/', $q);
            if ($hmA($pp, $q, $at) !== $want && count($refBad) < 5) $refBad[] = [json_encode($pp), $q, $at, $want];
        }
    }
    $t("…($mode) heldMatch() against a regex reference on $refN random patterns and lines, anywhere and at the start ([w(0,3),x,y] on 'axy' at the start included)", $refBad === [], $refBad);
    ZoneSuggester::$matchFail = true;
    $c = ZoneSuggester::checkNames($db, 'gallup-nm = Painted Rock Country', $live(), $s1);
    ZoneSuggester::$matchFail = false;
    $t("…($mode) an error in the held match counts as held (fail closed): refused, nothing typed kept", count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['refused'][0]['name'] === '' && $c['names'] === [], $c);
    $c = ZoneSuggester::checkNames($db, 'gallup-nm = Painted Rock Country', $live(), $s1);
    $t("…($mode) and without the error the same name is taken", $c['refused'] === [] && $c['names'] === ['gallup-nm' => 'Painted Rock Country'], $c);
    $db->exec('DELETE FROM landmarks');
    // the Guard's No-gos 1465, 1470: a letter's standard two-letter plain spelling, and a held name whose one word folding drops entirely
    $two = ["T\u{021F}a\u{014B}ka Wakp\u{00E1}" => 'Thangka Wakpa', "Pah\u{00E1} \u{0160}\u{00E1}pa" => 'Paha Shapa', "\u{017D}a\u{017E}a Spring" => 'Zhazha Spring',
        "Dzi\u{0142} \u{0141}igai Si\u{02BC}\u{00E1}n" => 'Dzihl Hligai Sian', "M\u{00FC}ller Spring" => 'Mueller Spring', "\u{13E3}\u{13B3}\u{13A9} Falls" => 'Tsalagi Falls',
        "Pahá S\u{030C}ápa" => 'Paha Shapa'];   // the last with a combining caron
    $TR2 = '/thang|tanka|wakp|paha|shapa|sapa|zhazha|zaza|dzi|hligai|ligai|sian|m\w?e?ller|tsalagi|falls/iu';
    $bad = [];
    foreach ($two as $heldName => $v) {
        $db->exec('DELETE FROM landmarks');
        $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held')")->execute([$heldName]);
        $all = [];
        foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country", 'split across the slots' => strtolower(strtok($v, ' ')) . ' = ' . substr($v, strpos($v, ' ') + 1)] as $slot => $ev) {
            $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
            $all = array_merge($all, $c['refused']);
            if (!(count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['refused'][0]['name'] === '' && $c['names'] === [] && !preg_match($TR2, json_encode($c, JSON_UNESCAPED_UNICODE))
                && ($slot === 'the name' || $c['refused'][0]['slug'] === ''))) $bad[] = [$heldName, $slot, $v, $c];
        }
        $db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([json_encode($all, JSON_UNESCAPED_UNICODE), $s1]);
        $h3 = $shot('3f', true); if ($R !== '') array_pop($shots);
        if (preg_match($TR2, strip_tags($h3)) || str_contains($h3, 'RENDER ERROR')) $bad[] = [$heldName, 'Admin render'];
    }
    $t("…($mode) held names whose letters are spelled with two ('Tȟaŋka Wakpá' as 'Thangka Wakpa', š sh, ž zh, ł hl, ü ue) and a Cherokee word with 'Falls': refused as held in the name, the address and split across them; nothing stored or shown", $bad === [], $bad);
    $db->exec('DELETE FROM landmarks');
    $db->exec("INSERT INTO landmarks (name, status) VALUES ('Kiva Spring', 'held')");
    $bad = [];
    foreach (['Ki<b></b>va Spring', 'K&#105;va Spring', 'K&amp;#105;va Spring', 'Kiv&aacute; Spring', 'kiva = Spring Wash'] as $v) {
        $c = ZoneSuggester::checkNames($db, str_contains($v, '=') ? $v : "gallup-nm = $v", $live(), $s1);
        if (!(count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['names'] === [] && stripos(json_encode($c), 'kiva') === false && stripos(json_encode($c), '105') === false)) $bad[] = [$v, $c];
    }
    $t("…($mode) markup and entities never hide a held name ('Ki<b></b>va', 'K&#105;va', 'K&amp;#105;va', 'Kiv&aacute;'), nor a split across the slots ('kiva = Spring Wash')", $bad === [], $bad);
    $db->exec('DELETE FROM landmarks');
    $bad = [];
    foreach (['Dine Country', 'Navaho Country'] as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        if (!($c['names'] === [] && str_contains((string) ($c['refused'][0]['why'] ?? ''), "is a nation's name (Navajo Nation)"))) $bad[] = [$v, $c];
    }
    $c = ZoneSuggester::checkNames($db, "gallup-nm = Din\u{00E9} Country", $live(), $s1);
    if ($c['refused'] !== [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]] || $c['names'] !== []) $bad[] = ['Diné Country', $c];
    $t("…($mode) the nation's other names ('Dine Country', 'Navaho Country') refused as Navajo Nation's name; 'Diné Country' refused as not plain (plan 1546)", $bad === [], $bad);
    // the CTO's No-go 1481 [A]: a bare '<' never hides a held name (strip_tags() ate from it to the end); the raw text and the unmarked one are both checked
    $db->exec('DELETE FROM landmarks');
    $db->exec("INSERT INTO landmarks (name, status) VALUES ('Kiva Spring', 'held'), ('Painted Rock', 'shown')");
    $bad = [];
    foreach (['<Kiva Spring', 'Pine <3 Kiva Spring', 'x<y Kiva Spring', '<Kiva Spring = Pine Country'] as $v) {
        $evs = str_contains($v, '=') ? ['as typed' => $v, 'the name' => 'gallup-nm = ' . strtok($v, '=')] : ['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"];
        foreach ($evs as $slot => $ev) {
            $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
            if (!(count($c['refused']) === 1 && ($c['refused'][0]['held'] ?? false) === true && $c['refused'][0]['name'] === '' && $c['names'] === [] && stripos(json_encode($c), 'kiva') === false)) $bad[] = [$slot, $ev, $c];
        }
    }
    $c = ZoneSuggester::checkNames($db, 'gallup-nm = Pine <3 Country', $live(), $s1);
    $t("…($mode) a bare '<' never hides a held name: '<Kiva Spring', 'Pine <3 Kiva Spring', 'x<y Kiva Spring', '<Kiva Spring = Pine Country' refused in both slots, never taken or dropped; 'Pine <3 Country' refused as not plain too ('<', '>', '&': the CTO, move 1551's follow-up)", $bad === [] && $c['names'] === [] && $c['refused'] === [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]], [$bad, $c]);
    // the Guard's No-go 1488: a held name stored in plain digraphs catches the letter they spell, and the other way round (each pair both ways, all slots)
    $pairs = [['Mueller Spring', "M\u{00FC}ller Spring"], ['Mueller Spring', "Mu\u{0308}ller Spring"], ['Paha Shapa', "Paha \u{0160}apa"], ['Paha Shapa', "Pah\u{00E1} \u{0160}\u{00E1}pa"],
        ['Zhazha Spring', "\u{017D}a\u{017E}a Spring"], ['Dzihl Hligai Sian', "Dzi\u{0142} \u{0141}igai Si\u{02BC}\u{00E1}n"], ['Oerlikon Butte', "\u{00D8}rlikon Butte"], ['Oerlikon Butte', "\u{00D6}rlikon Butte"],
        ['Chaco Wash', "\u{010C}aco Wash"], ['Aedan Spring', "\u{00C4}dan Spring"], ['Khanka Mesa', "\u{021E}anka Mesa"], ['Thangka Wakpa', "T\u{021F}a\u{014B}ka Wakp\u{00E1}"]];
    $TR3 = '/m\w?e?ller|paha|apa\b|zhazha|aza|dzi|igai|sian|rlikon|butte|aco\b|wash|dan\b|anka|mesa|wakp|spring/iu';
    $bad = [];
    foreach ($pairs as [$a, $b]) foreach ([[$a, $b], [$b, $a]] as [$heldName, $v]) {
        $db->exec('DELETE FROM landmarks');
        $db->prepare("INSERT INTO landmarks (name, status) VALUES (?, 'held'), ('Painted Rock', 'shown')")->execute([$heldName]);
        foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
            $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
            $r0 = $c['refused'][0] ?? [];
            if (!(count($c['refused']) === 1 && ($r0['held'] ?? false) === true && $r0['name'] === '' && $c['names'] === [] && !preg_match($TR3, json_encode($c, JSON_UNESCAPED_UNICODE))
                && ($slot === 'the name' || $r0['slug'] === ''))) $bad[] = [$heldName, $slot, $v, $c];
        }
    }
    $t("…($mode) held names in plain digraphs and in the letters they spell, each way ('Mueller'↔'Müller', 'Shapa'↔'Šapa', 'Zhazha'↔'Žaža', 'Hligai'↔'Łigai', 'Oerlikon'↔'Ørlikon', 'Chaco'↔'Čaco', 'Aedan'↔'Ädan', 'Khanka'↔'Ȟanka', 'Thangka'↔'Tȟaŋka'): refused as held in both slots, nothing kept", $bad === [], $bad);
    // the CTO's No-go 1481 [C], the Guard's 1488: a nation's short alias matches whole words only; a folded letter is never optional in it
    $db->exec('DELETE FROM landmarks');
    $bad = [];
    foreach (['Dinosaur Country', 'Gardiner', 'Dining Rock', 'Bodine Flats'] as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        if ($c['names'] !== ['gallup-nm' => $v]) $bad[] = ['taken', $v, $c];
    }
    // plan 1546 (3): where the alias starts a word, spaced or in the squeezed run of the words from there, never mid-word
    $natStartCases = ['Dine Country', 'DineCountry', 'DINECOUNTRY', 'Dinecountry', 'D-i-n-e Country', 'D i n e Country', 'Di-ne Country', 'Di.ne Country', 'Di_ne Country',
        'Navaho Country', 'NavahoCountry', 'N-a-v-a-h-o Country', 'Old DineCountry Road', 'Pine D-i-n-e', 'DineBikeyah Country', 'Navajo', 'NavajoCountry', 'Navajoland', 'N-a-v-a-j-o', 'Dine&#769; Country'];
    foreach ($natStartCases as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        $nonAscii = $v === 'Dine&#769; Country';   // the entity decodes to a combining accent: not plain
        if (!($c['names'] === [] && ($nonAscii ? $c['refused'] === [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]] : str_contains((string) ($c['refused'][0]['why'] ?? ''), "is a nation's name (Navajo Nation)")))) $bad[] = ['refused', $v, $c];
    }
    foreach (["Din\u{00E9} Country", "Din\u{00E9}Bik\u{00E9}yah Country", "Din\u{00E9}Country", "Di-n\u{00E9} Country"] as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        if ($c['names'] !== [] || $c['refused'] !== [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]]) $bad[] = ['not plain', $v, $c];
    }
    $t("…($mode) a nation's aliases where they start a word: 'Dinosaur Country', 'Gardiner', 'Dining Rock', 'Bodine Flats' taken; " . count($natStartCases) . " spaced, squeezed and split ('DineCountry', 'D-i-n-e Country', 'NavahoCountry'…) refused as Navajo Nation's; 'Diné…' refused as not plain", $bad === [], $bad);
}
ZoneSuggester::$foldMode = ''; setlocale(LC_CTYPE, $ctype);
// ---- plan 1546 (the Guard's No-go 1544): the typed side is plain ASCII only, in every mode and locale; held names and nations keep their checks
foreach (['' => 'with intl', 'iconv' => 'without intl, LC_CTYPE C', 'plain' => 'without intl or iconv'] as $fm => $mode) {
    ZoneSuggester::$foldMode = $fm;
    setlocale(LC_CTYPE, $fm === 'iconv' ? 'C' : $ctype);
    $db->exec('DELETE FROM landmarks');
    $db->exec("INSERT INTO landmarks (name, status) VALUES ('Kiva Spring', 'held'), ('Paha Shapa', 'held'), ('Painted Rock', 'shown')");
    $UNP = [['slug' => '', 'name' => '', 'why' => ZoneSuggester::UNPLAIN_WHY, 'held' => true]];
    $TR4 = '/kiv|iva|spr|navaj|avaj|din|paha|apa\b|country|pine|wash/iu';
    // the Guard's 1544 cases (izhitsa U+0475, rho symbol U+03F1) and every way a non-ASCII character can arrive: typed, as an entity, inside a tag's
    // text, as a space or a mark, a line break inside the line (U+2028, NEL), and invalid UTF-8
    $g1544 = ["Din\u{00E9}Country", 'D-i-n-e Country', "Ki\u{0475}a Spring", "Na\u{0475}ajo Country", "Kiva S\u{03F1}ring", "Paha \u{0160}a\u{03F1}a", "Na\u{0475}aho Country"];
    $nonAscii = ["Pine\u{00A0}Country", "Pine\u{200B}Country", "Pine \u{2014} Country", "\u{201C}Pine Country\u{201D}", "Pine Country\u{00AE}", "Pine &nbsp;Country", 'Pine &#x200B;Country', 'Pine &eacute; Country',
        "Pine\u{2028}Country", "Pine\u{0085}Country", "Pine \xC3 Country", "Pine \xFF\xFE Country", "Pine\x01Country", "Pine\x7FCountry", "\u{FF30}ine Country", "Pi\u{0301}ne Country", "Pine \u{1F332} Country",
        "Kiva Spring\u{FE0F}", "Pine <b>\u{00E9}</b> Country"];
    $bad = []; $all = [];
    foreach (array_merge($g1544, $nonAscii) as $v) {
        $isAscii = $v === 'D-i-n-e Country';   // the one plain line: a nation's name in the name slot; elsewhere nothing of it kept
        foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country", 'a bulleted line' => "\u{2022} gallup-nm = $v", 'a line without an address' => "Names: $v"] as $slot => $ev) {
            $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
            $all = array_merge($all, $c['refused']);
            $j = json_encode($c, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($isAscii) { if ($c['names'] !== [] || (($slot === 'the name' || $slot === 'a bulleted line') ? count($c['refused']) !== 1 || !str_contains($c['refused'][0]['why'], "is a nation's name (Navajo Nation)") : preg_match('/d.i.n.e/i', json_encode($c['refused'])))) $bad[] = [$slot, $v, $c]; continue; }
            if ($c['names'] !== [] || $c['refused'] !== $UNP || preg_match($TR4, (string) $j)) $bad[] = [$slot, $v, $c];
        }
    }
    $t("plan 1546 ($mode): the Guard's 1544 lines ('DinéCountry', 'Kiѵa Spring', 'Naѵajo Country', 'Kiva Sϱring', 'Paha Šaϱa', 'Naѵaho Country') and " . count($nonAscii) . ' other non-ASCII lines (NBSP, ZWSP, dashes, curly quotes, entities, U+2028, NEL, bad UTF-8, controls, fullwidth, marks, emoji) × 4 slots: refused "' . ZoneSuggester::UNPLAIN_WHY . '", slug and name \'\', nothing kept; \'D-i-n-e Country\' as a nation\'s', $bad === [], $bad);
    $db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([json_encode($all, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $s1]);
    $h4 = $shot('3g', true); if ($R !== '') array_pop($shots);
    $t("…($mode) stored and shown by Admin Zones: only the reason, no trace of what was typed", !preg_match('/kiv|paha|spr|na\x{0475}|\x{03F1}/iu', (string) $db->query("SELECT refused FROM zone_naming WHERE snapshot_id = $s1")->fetchColumn()) && !preg_match('/kiv|paha|spr|na\x{0475}|\x{03F1}/iu', strip_tags($h4)) && !str_contains($h4, 'RENDER ERROR'));
    // plain names still taken; held names in plain letters still refused as held; a tab is a space
    $c = ZoneSuggester::checkNames($db, "gallup-nm = Painted Rock Country\nalbuquerque-nm =\tSt. John's Wash\n\u{2022} show-low-az = Pine-Top (Old), #2\nNames with the CMO, done.", $live(), $s1);
    $t("…($mode) plain names taken ('Painted Rock Country', \"St. John's Wash\" after a tab, a bulleted 'Pine-Top (Old), #2'); prose ignored", $c['refused'] === [] && $c['names'] === ['gallup-nm' => 'Painted Rock Country', 'albuquerque-nm' => "St. John's Wash", 'show-low-az' => 'Pine-Top (Old), #2'], $c);
    $bad = [];
    $db->exec("INSERT INTO landmarks (name, status) VALUES ('Ashlee Spring', 'held')");   // the CTO's (2): a greedy digraph scan on the held side
    foreach (['Kiva Spring Area', 'KivaSpring', 'K-i-v-a Spring', "Kiva's Spring", 'Paha Sapa', 'PahaShapa', 'Ashlee Spring', 'AshleeSpring'] as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        if ($c['names'] !== [] || ($c['refused'][0]['held'] ?? false) !== true || $c['refused'][0]['name'] !== '' || !str_contains($c['refused'][0]['why'], 'holds back')) $bad[] = [$v, $c];
    }
    $t("…($mode) held names in plain letters still refused as held ('KivaSpring', 'K-i-v-a Spring', \"Kiva's Spring\", 'Paha Sapa', 'PahaShapa', 'Ashlee Spring')", $bad === [], $bad);
    // the CTO (move 1551's follow-up): (1) markup and entities refuse the line outright, so no form of them can hide a held name; (2) held
    // 'Ashlee Spring' typed 'Ałee Spring' (the greedy digraph scan's gap) is refused as not plain; nothing kept in any of them
    $bad = [];
    foreach (['K&amp;#105;va <b Spring>', 'K&#105;va Spring', 'Kiva&#39;s Spring', 'Ki<b></b>va Spring', 'Kiva <b Spring>', '<i>Kiva</i> Spring', 'Kiva &amp; Spring', 'Kiva &lt;b&gt;Spring', 'Pine & Co', 'A > B Wash',
              "A\u{0142}ee Spring", "Ash\u{0142}ee Spring"] as $v) foreach (['the name' => "gallup-nm = $v", 'the address' => "$v = Pine Country"] as $slot => $ev) {
        $c = ZoneSuggester::checkNames($db, $ev, $live(), $s1);
        if ($c['names'] !== [] || $c['refused'] !== $UNP || preg_match('/kiv|spr|ash|ee|105|pine|wash/iu', json_encode($c['refused']))) $bad[] = [$slot, $v, $c];
    }
    $t("…($mode) the CTO's 'K&amp;#105;va <b Spring>' and every line with '<', '>' or '&', and 'Ałee Spring' against held 'Ashlee Spring': refused as not plain in both slots, nothing kept", $bad === [], $bad);
    // (3) 'Dinétah' typed plain: the word-start alias rule refuses it
    $bad = [];
    foreach (['Dinetah Country', 'DinetahCountry', 'Old Dinetah Road', 'D-i-n-e-t-a-h Country'] as $v) {
        $c = ZoneSuggester::checkNames($db, "gallup-nm = $v", $live(), $s1);
        if ($c['names'] !== [] || !str_contains((string) ($c['refused'][0]['why'] ?? ''), "is a nation's name (Navajo Nation)")) $bad[] = [$v, $c];
    }
    $c = ZoneSuggester::checkNames($db, "gallup-nm = Din\u{00E9}tah Country", $live(), $s1);
    if ($c['names'] !== [] || $c['refused'] !== $UNP) $bad[] = ['Dinétah Country', $c];
    $t("…($mode) 'Dinetah Country', 'DinetahCountry', 'Old Dinetah Road', 'D-i-n-e-t-a-h Country' refused as Navajo Nation's (the alias starts a word); 'Dinétah Country' as not plain", $bad === [], $bad);
}
ZoneSuggester::$foldMode = ''; setlocale(LC_CTYPE, $ctype);
$db->exec('DELETE FROM landmarks');
$db->exec("INSERT INTO landmarks (name, status) VALUES ('Kiva Spring', 'held'), ('Painted Rock', 'shown')");
$db->prepare('UPDATE zone_naming SET refused = ? WHERE snapshot_id = ?')->execute([$wasD, $s1]);
$db->exec('DROP TABLE landmarks');
$db->prepare("UPDATE support_tasks SET status = 'Done', evidence = ? WHERE id = ?")->execute(["Names, with the CMO:\n- show-low-az = White Mountains\n- albuquerque-nm = Sandia Country\n- gallup-nm = Navajo Gateway", $again['id']]);
$geo1 = $geo();
ZoneSuggester::onTaskDone($db, $again['id']);
$n = $naming();
$ng = SupportQueue::$calls[3] ?? [];
$t('names given: two accepted, one refused, kept on zone_naming', $n['names'] === ['show-low-az' => 'White Mountains', 'albuquerque-nm' => 'Sandia Country'] && count($n['refused']) === 1 && $n['refused'][0]['slug'] === 'gallup-nm' && $n['named_at'] !== null, $n);
$t('…a second Guard task on them (the Privacy & 0066 Guards, the same ticket), its id on the row', $ng['agent'] === 'Privacy & 0066 Guards' && $ng['ticket'] === $nt['ticket'] && $n['guard_task_id'] === $ng['id'] && str_contains($ng['task'], 'show-low-az = White Mountains') && mb_strlen($ng['task']) <= 400, $ng);
$t('…and nothing is written before it is done', $geo() === $geo1);
$shot('4. Names given: the Guard checks them first');
ZoneSuggester::onTaskDone($db, $again['id']);
$t('the naming task done twice: nothing more', count(SupportQueue::$calls) === 4);

// ---- (5) the Guard on the names done: geo_hubs.name only
PageCache::put($db, 'hub:9', 3600, ['sentinel' => 1]);
$db->exec("UPDATE support_tasks SET status = 'Done' WHERE id = " . $ng['id']);
ZoneSuggester::onTaskDone($db, $ng['id']);
$after = $geo();
$byKey = fn (array $rows) => array_column(array_filter($rows, fn ($r) => $r['zone_key'] !== null), null, 'zone_key');
$b0 = $byKey($geo1); $b1 = $byKey($after);
$t('names written once the Guard is done: White Mountains and Sandia Country; Gallup keeps its working name', $b1[$A]['name'] === 'White Mountains' && $b1[$B]['name'] === 'Sandia Country' && $b1[$C]['name'] === 'Gallup area', $b1);
$t('…slugs, zone keys, statuses and every other row unchanged', array_map(fn ($r) => array_diff_key($r, ['name' => 1]), $after) === array_map(fn ($r) => array_diff_key($r, ['name' => 1]), $geo1));
$t('…the old names kept for Undo, the hub pages forgotten', ($naming()['written_at'] ?? null) !== null && PageCache::get($db, 'hub:9') === null
    && json_decode((string) $db->query("SELECT backup FROM zone_naming WHERE snapshot_id = $s1")->fetchColumn(), true) === [['id' => (int) $b0[$A]['id'], 'name' => 'Show Low area'], ['id' => (int) $b0[$B]['id'], 'name' => 'Albuquerque area']]);
$t('…the UPDATE carries its data_reason, and sets only name', (bool) preg_match('/data_reason: the zone names[^\n]*\n\s*\$pdo->prepare\("UPDATE geo_hubs SET name = \? WHERE id = \? AND role = \'zone\'"\)/', $lib));

$html = $shot('5. Names in use', true);
$t('…written count from the backup\'s rows (2), Undo the names offered for those 2 (CTO 1404)', $naming()['written'] === 2 && str_contains($html, 'c_zs_names_undo') && str_contains($html, 'Put back the 2 working names') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 600));

// ---- a later version with the same zones: no Guard task; its naming asks only for the zones still on working names
$s2 = $snap(2, [$navajo, $zone($B, 'albuquerque-nm', 'Albuquerque area'), $zone($C, 'gallup-nm', 'Gallup area')], [$A => [1, 2, 4], $B => [3], $C => [5]]);
$r = ZoneSuggester::adopt($db);
$t('version 2, the same zone keys: no Guard task, adopted by itself', $r[9]['adopted'] === 2 && $guardCalls('zone-guard-9-v2') === [] && $guardRow($s2) === false, $r);
$n2 = $guardCalls('zone-names-9-v2');
$t('…its naming task lists only Gallup (the named zones keep their names)', count($n2) === 1 && str_contains($n2[0][1]['detail'], 'gallup-nm') && !str_contains($n2[0][1]['detail'], 'show-low-az =') && $byKey($geo())[$A]['name'] === 'White Mountains', $n2);
$run(); ZoneSuggester::settle($db);

// ---- Undo the names
$threw = '';
try { ZoneSuggester::undoNames($db, 9, 'Undo the names by Pat', [false, 'Managers in Engineering or Operations only']); } catch (InvalidArgumentException $x) { $threw = $x->getMessage(); }
$t('Undo the names: refused without Access (its reason)', $threw === 'Managers in Engineering or Operations only' && $byKey($geo())[$A]['name'] === 'White Mountains');
$w = ZoneSuggester::undoNames($db, 9, 'Undo the names by Pat', [true, '']);
$b2 = $byKey($geo());
$t('…with it: the working names back, addresses unchanged, undone_at set', $b2[$A]['name'] === 'Show Low area' && $b2[$B]['name'] === 'Albuquerque area' && $b2[$A]['slug'] === 'show-low-az'
    && str_contains($w, '2 working names put back') && $naming()['undone_at'] !== null, [$w, $b2]);
$threw = '';
try { ZoneSuggester::undoNames($db, 9, 'Pat', [true, '']); } catch (InvalidArgumentException $x) { $threw = $x->getMessage(); }
$t('…twice: nothing to undo, said so', str_contains($threw, 'No names are written to undo'));

// ---- (2) a version with new keys: a held hub opens none; a failure is taken back and is one ticket; an agent done at once is caught
$s3 = $snap(3, [$zone($B, 'albuquerque-nm', 'Albuquerque area'), $zone($C, 'gallup-nm', 'Gallup area')], [$B => [1, 2, 3, 4], $C => [5]]);
$db->exec("INSERT INTO zone_holds (hub_id, at, by_name, why) VALUES (9, '2026-12-31 00:00:00', 'Pat', 'test')");
ZoneSuggester::adopt($db);
$t('a held hub: no Guard task for version 3', $guardCalls('zone-guard-9-v3') === [] && $guardRow($s3) === false);
$db->exec('DELETE FROM zone_holds');
SupportQueue::$fail = true;
$before = count(SupportQueue::$calls);
$note = ZoneSuggester::openGuard($db, 9);
$tk = $guardCalls('zone-task-failed-9');
$t('the queue down: the placeholder taken back, one ticket, the suggestion\'s look not marked failed', $guardRow($s3) === false && count($tk) === 1 && str_contains($note, 'Not opened') && ZoneSuggester::lastLook($db, 9)['error'] === '', [$note, $tk]);
SupportQueue::$fail = false;
SupportQueue::$autoDone = true;
$db->exec('CREATE TABLE landmarks (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT)');
$db->exec("INSERT INTO landmarks (name, status) VALUES ('Kíva Spring', 'held'), ('Kiva''s Spring', 'held'), ('Painted Rock', 'shown')");   // held only accented and possessive (Guard 1419)
SupportQueue::$autoEvidence = implode("\n", array_merge(array_map(fn ($v) => "gallup-nm = $v", $kivas), array_map(fn ($v) => "$v = Pine Country", $kivas)));
ZoneSuggester::adopt($db);
$g3 = $guardRow($s3);
$t('…the next look opens it (one ticket "zone-guard-9-v3"); its agent done at once is caught (done_at set, R38)', count(array_filter(SupportQueue::$calls, fn ($c) => str_starts_with($c['task'], 'Check zones version 3'))) === 1 && (int) $g3['task_id'] > 0
    && SupportQueue::$calls[(int) array_search((int) $g3['task_id'], array_column(SupportQueue::$calls, 'id'), true)]['ticket'] === SupportIntake::$ids['zone-guard-9-v3'] && $g3['done_at'] !== null, $g3);
$t('…its naming task, done at once with no names, is asked again twice, then one ticket for the Project Manager', count(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === (SupportIntake::$ids['zone-names-9-v3'] ?? -1) && str_starts_with($c['task'], 'Name again'))) === 2
    && count($guardCalls('zone-names-stuck-9')) === 1 && str_contains($guardCalls('zone-names-stuck-9')[0][1]['detail'], 'the Project Manager asks the Editorial Director'), array_column(SupportQueue::$calls, 'task'));
SupportQueue::$autoDone = false; SupportQueue::$autoEvidence = '';
$db->exec('DROP TABLE landmarks');
$st3 = ZoneSuggester::naming($db, $s3);
$t('every held variant, both slots, three rounds: in no stored refusal, no task\'s words, not the stuck ticket', count($st3['refused']) === 2 * count($kivas) && !preg_match($KIV, (string) $db->query("SELECT refused FROM zone_naming WHERE snapshot_id = $s3")->fetchColumn())
    && !preg_match($KIV, json_encode(array_column(SupportQueue::$calls, 'task'), JSON_UNESCAPED_UNICODE)) && !preg_match($KIV, json_encode($guardCalls('zone-names-stuck-9'), JSON_UNESCAPED_UNICODE)), [$st3['refused'], $guardCalls('zone-names-stuck-9')]);

// ---- the stuck step (Release & QA move 1374 (2)): a Project Manager task on the stuck ticket, its names picked up, its state shown truthfully
$stk = SupportIntake::$ids['zone-names-stuck-9'] ?? -1;
$pm = array_values(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk));
$n3 = ZoneSuggester::naming($db, $s3);
$t('stuck: one Project Manager task on the stuck ticket, and the naming row now follows it', count($pm) === 1 && $pm[0]['agent'] === 'Project Manager' && str_starts_with($pm[0]['task'], ZoneSuggester::STUCK_WORDS)
    && mb_strlen($pm[0]['task']) <= 400 && $n3['task_id'] === $pm[0]['id'] && $n3['ticket_id'] === $stk, [$pm, $n3]);
$t('…its step done at once with no names: no loop (no more tasks), shown as stuck and done', $n3['stuck'] === true && $n3['stuck_done'] === true && count(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk)) === 1, $n3);
$html = $shot('6. Stuck: the Project Manager\'s step brought no name either', true);
$t('…the held variants nowhere in that Admin render', !preg_match($KIV, $html) && !str_contains($html, 'RENDER ERROR'));
$t('…Admin Zones says so with the stuck ticket\'s link, never "open"', str_contains($html, 'no name could be taken from the Editorial Director\'s 3 tries') && str_contains($html, '/admin/dashboard/support/' . $stk . '"')
    && str_contains($html, 'brought no name the site could take either') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 600));
// r3e (move 1385, R23): the step done with no name offers a tracked next task: Ask the Project Manager again
$t('r3e: …and offers "Ask the Project Manager again" (a form, data-confirm), not just text', str_contains($html, 'value="c_zs_names_ask"') && str_contains($html, 'Ask the Project Manager again') && str_contains($html, 'data-confirm="Open a new task for the Project Manager on that ticket?'), mb_substr(strip_tags($html), 0, 600));
// r3e design (move 1705): the refusals grouped by address with their reasons counted, the full list folded behind Show each; no empty Made with clause
$grp = ZoneSuggester::refusalGroups($st3['refused']);
$t('r3e design: refusalGroups(): one group per address, its count and reasons counted, the full count kept', array_sum(array_column($grp, 'n')) === count($st3['refused']) && count($grp) < count($st3['refused'])
    && count(array_unique(array_column($grp, 'slug'))) === count($grp) && array_sum(array_map(fn ($g) => array_sum($g['why']), $grp)) === count($st3['refused']), $grp);
$t('…pure: in the order first refused, a blank reason counted in n only, nothing for no refusals', ZoneSuggester::refusalGroups([]) === []
    && ZoneSuggester::refusalGroups([['slug' => 'b', 'why' => 'x'], ['slug' => '', 'why' => 'y'], ['slug' => 'b', 'why' => 'x'], ['slug' => '', 'why' => 'z'], ['slug' => '', 'why' => 'y'], ['slug' => 'b', 'why' => '']])
       === [['slug' => 'b', 'n' => 3, 'why' => ['x' => 2]], ['slug' => '', 'n' => 3, 'why' => ['y' => 2, 'z' => 1]]]);
$plain = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('~<details class="ct-each.*?</details>~s', '', $html))));
$t('…the stuck line: each reason once with its count, "N addresses" for the held ones, the full list in a details "Show each (N)"', preg_match('~<details class="ct-each[^"]*"><summary>Show each \(' . count($st3['refused']) . '\)</summary><ul>(<li>.*?</li>){' . count($st3['refused']) . '}</ul></details>~s', $html) === 1
    && preg_match('~no name could be taken from the Editorial Director\'s 3 tries \((.*?)\)\. The Project Manager~', $plain, $sl) === 1 && preg_match('/\(\d+\)/', $sl[1]) === 1
    && preg_match('/^gallup-nm: .+ \(\d+\); \d+ addresses: .+ \(\d+\)$/', $sl[1]) === 1 && mb_strlen($sl[1]) < 300, $sl[1] ?? $plain);
$t('…no browser dialog and no held variant in the fold', !preg_match('/\b(alert|confirm|prompt)\(/', $html) && !preg_match($KIV, $html));
$t('…Made with: no empty clause ("seeds at least ;", "more than 0 minutes") from a version without settings', !str_contains($html, 'seeds at least ;') && !str_contains($html, 'more than 0 minutes') && !str_contains($html, 'at least  ') , mb_substr(strip_tags($html), -400));
$t('…madeWith(): the real settings in words; an empty or zero value leaves its clause out; nothing at all gives ""', ZoneSuggester::madeWith(['seed_min' => ['dense' => 30, 'middle' => 45, 'rural' => 90], 'county_split' => 90])
       === 'seeds at least 30 minutes apart (dense), 45 minutes apart (middle), 90 minutes apart (rural); a county stays whole unless its towns are more than 90 minutes apart.'
    && ZoneSuggester::madeWith(['seed_min' => [], 'county_split' => 90]) === 'a county stays whole unless its towns are more than 90 minutes apart.'
    && ZoneSuggester::madeWith(['seed_min' => ['dense' => 30, 'middle' => 0, 'rural' => ''], 'county_split' => 0]) === 'seeds at least 30 minutes apart (dense).'
    && ZoneSuggester::madeWith([]) === '' && ZoneSuggester::madeWith(['seed_min' => 'x', 'county_split' => null]) === '');
$t('…a version with its settings: the page says them', (function () use ($db, $root): bool { $src = (string) file_get_contents("$root/website/admin/cluster-tools.php"); return str_contains($src, 'ZoneSuggester::madeWith(') && !str_contains($src, 'Made with: seeds at least <?='); })());
$denied = ''; try { ZoneSuggester::askAgain($db, 9, 'Pat', [false, 'Only the Executive can ask again']); } catch (InvalidArgumentException $x) { $denied = $x->getMessage(); }
$t('…askAgain() under can(): refused with its reason, nothing opened', $denied === 'Only the Executive can ask again' && count(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk)) === 1, $denied);
$msg = ZoneSuggester::askAgain($db, 9, 'Pat', [true, '']);
$pm2 = array_values(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk));
$n3 = ZoneSuggester::naming($db, $s3);
$t('…askAgain(): one new Project Manager task on the stuck ticket, the naming row follows it, shown as open (stuck, not done)', count($pm2) === 2 && $pm2[1]['agent'] === 'Project Manager' && str_starts_with($pm2[1]['task'], ZoneSuggester::STUCK_WORDS)
    && str_contains($pm2[1]['task'], 'asked again by Pat') && mb_strlen($pm2[1]['task']) <= 400 && $n3['task_id'] === $pm2[1]['id'] && $n3['stuck'] === true && $n3['stuck_done'] === false && str_contains($msg, 'task #' . $pm2[1]['id']), [$msg, $pm2, $n3]);
$html = $shot('6b. Asked the Project Manager again: its task is open', true);
$t('r3e design: …6b, asked again: the stuck line still grouped, with its Show each, the fold never inside a <p>', str_contains($html, 'asks for the names there') && str_contains($html, '<summary>Show each (' . count($n3['refused']) . ')</summary>')
    && preg_match('~<p[^>]*>(?:(?!</p>).)*<details class="ct-each~s', $html) !== 1, mb_substr(strip_tags($html), 0, 900));
$t('…Admin Zones: the step open, no Ask again button while it is', str_contains($html, 'asks for the names there') && !str_contains($html, 'c_zs_names_ask') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 600));
$again = ''; try { ZoneSuggester::askAgain($db, 9, 'Pat', [true, '']); } catch (InvalidArgumentException $x) { $again = $x->getMessage(); }
$t('…askAgain() while that task is open: refused, nothing opened', str_starts_with($again, 'Nothing to ask again') && count(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk)) === 2, $again);
$refusedBefore = ZoneSuggester::naming($db, $s3)['refused'];
$db->prepare("UPDATE support_tasks SET status = 'Done', evidence = 'Asked; no names yet.' WHERE id = ?")->execute([$pm2[1]['id']]);
ZoneSuggester::onTaskDone($db, $pm2[1]['id']);
$n3 = ZoneSuggester::naming($db, $s3);
$t('…that task done with no name: stuck and done again, no loop (no task opened by itself)', $n3['stuck_done'] === true && count(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk)) === 2, $n3);
$t('sm-zone (the CTO\'s 1722 advisory): …a task with no "<address> = <name>" line keeps the earlier refusals (Admin still says why)', $refusedBefore !== [] && $n3['refused'] === $refusedBefore, [$refusedBefore, $n3['refused']]);
// …and a later Done task the pick-up adopts, prose only, keeps them too (the row follows it; the names a newer task brings are still read, below)
$db->prepare("INSERT INTO support_tasks (ticket_id, task, status, evidence) VALUES (?, 'Still waiting', 'Done', 'Asked the Editorial Director again; nothing yet.')")->execute([$stk]);
$prose = (int) $db->lastInsertId();
ZoneSuggester::onTaskDone($db, $prose);
$n3 = ZoneSuggester::naming($db, $s3);
$t('…a later Done task adopted with no names: the row follows it, the earlier refusals kept, no task opened', $n3['task_id'] === $prose && $n3['refused'] === $refusedBefore && $n3['stuck_done'] === true
    && count(array_filter(SupportQueue::$calls, fn ($c) => $c['ticket'] === $stk)) === 2, $n3);
// Release & QA 1384: a person's own further task on the stuck ticket (not opened by the code) is tracked: the names it brings are read
$db->prepare("INSERT INTO support_tasks (ticket_id, task, status, evidence) VALUES (?, 'Names from the Editorial Director', 'Done', ?)")->execute([$stk, "From the Editorial Director:\nalbuquerque-nm = Sandia Country\ngallup-nm = Red Rock Country"]);
$own = (int) $db->lastInsertId();
$db->prepare("INSERT INTO support_tasks (ticket_id, task, status, evidence) VALUES (?, 'Unrelated', 'Done', 'gallup-nm = Elsewhere')")->execute([SupportIntake::$ids['zone-guard-9-v1']]);
ZoneSuggester::onTaskDone($db, (int) $db->lastInsertId());
$t('…a done task on another ticket is never taken for the names', ZoneSuggester::naming($db, $s3)['task_id'] === $prose);   // the row follows the stuck ticket's newest done task (the prose one, above)
ZoneSuggester::onTaskDone($db, $own);
$pm[0]['id'] = $own;
$n3 = ZoneSuggester::naming($db, $s3);
$g3n = SupportQueue::$calls[count(SupportQueue::$calls) - 1];
$t('…the names the Project Manager\'s step brings are picked up: checked, kept, and the Guard task on them opened', $n3['names'] === ['albuquerque-nm' => 'Sandia Country', 'gallup-nm' => 'Red Rock Country'] && $n3['stuck'] === false
    && $g3n['agent'] === 'Privacy & 0066 Guards' && $n3['guard_task_id'] === $g3n['id'] && str_contains($g3n['task'], 'refuse <address>: <reason>') && mb_strlen($g3n['task']) <= 400, [$n3, $g3n]);

// ---- the name Guard's own refusal (CTO move 1372 (b)): "refuse <address>: <reason>" holds that name back, never written or kept
$db->prepare("UPDATE support_tasks SET status = 'Done', evidence = ? WHERE id = ?")->execute(["Checked.\n- refuse gallup-nm: Red Rock is a held place's name", $g3n['id']]);
ZoneSuggester::onTaskDone($db, $g3n['id']);
$n3 = ZoneSuggester::naming($db, $s3);
$b3 = $byKey($geo());
$hr = array_values(array_filter($n3['refused'], fn ($r) => $r['slug'] === 'gallup-nm' && !empty($r['held'])));
$t('…Sandia Country written; gallup-nm keeps its working name, its refusal stored without the name', $b3[$B]['name'] === 'Sandia Country' && $b3[$C]['name'] === 'Gallup area' && $n3['names'] === ['albuquerque-nm' => 'Sandia Country']
    && count($hr) === 1 && $hr[0]['name'] === '' && stripos(json_encode($n3, JSON_UNESCAPED_UNICODE), 'red rock') === false, [$n3, $b3]);
ZoneSuggester::undoNames($db, 9, 'test', [true, '']);

// ---- the name Guard refused every name (CTO move 1389): nothing written, so no "Undo the names"
$db->prepare("UPDATE zone_naming SET names = ?, refused = '[]', written_at = NULL, backup = NULL, undone_at = NULL WHERE snapshot_id = ?")->execute([json_encode(['albuquerque-nm' => 'Sandia Country', 'gallup-nm' => 'Red Rock Country']), $s3]);
$db->prepare("UPDATE support_tasks SET evidence = ? WHERE id = ?")->execute(["Checked.\n- refuse albuquerque-nm: not cleared\n- refuse gallup-nm: Red Rock is a held place's name", $g3n['id']]);
$geo3 = $geo();
ZoneSuggester::onTaskDone($db, $g3n['id']);
$n3 = ZoneSuggester::naming($db, $s3);
$t('the Guard refused every name: written_at set, backup [], no zone renamed', $n3['written_at'] !== null && $n3['names'] === [] && $db->query("SELECT backup FROM zone_naming WHERE snapshot_id = $s3")->fetchColumn() === '[]' && $geo() === $geo3, $n3);
$html = $shot('7. The Guard held every name back: nothing to undo', true);
$t('…its written count is the backup\'s rows: 0 (CTO 1404)', $n3['written'] === 0, $n3);
$t('…Admin Zones: no "Undo the names", says the zones keep their working names', !str_contains($html, 'c_zs_names_undo') && str_contains($html, 'No name was written: the Guard held every one back; the zones keep their working names.') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 600));

// ---- r3e (the CTO's 1411 (2)): the words follow the counts: a named zone retired before the names were written isn't "the Guard held every one back"
$db->prepare("UPDATE zone_naming SET names = ?, refused = '[]', written_at = NULL, backup = NULL, undone_at = NULL WHERE snapshot_id = ?")->execute([json_encode(['albuquerque-nm' => 'Sandia Country']), $s3]);
$db->prepare("UPDATE support_tasks SET evidence = 'Checked.' WHERE id = ?")->execute([$g3n['id']]);
$db->exec("UPDATE geo_hubs SET status = 'retired' WHERE role = 'zone' AND slug = 'albuquerque-nm'");
$geo3 = $geo();
ZoneSuggester::onTaskDone($db, $g3n['id']);
$n3 = ZoneSuggester::naming($db, $s3);
$html = $shot('7b. The named zone was retired before the names were written', true);
$t('r3e: the named zone retired since: nothing written, counted as retired (1), none held by the Guard', $n3['written'] === 0 && $n3['retired'] === 1 && $n3['guard_held'] === 0 && $geo() === $geo3, $n3);
$t('…Admin Zones says so, never "the Guard held every one back", and no Undo', str_contains($html, 'No name was written: the named zone was retired before the names were written; the zones keep their working names.') && !str_contains($html, 'held every one back')
    && !str_contains($html, 'c_zs_names_undo') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 700));
$db->prepare("UPDATE zone_naming SET names = ?, refused = '[]', written_at = NULL, backup = NULL, undone_at = NULL WHERE snapshot_id = ?")->execute([json_encode(['albuquerque-nm' => 'Sandia Country', 'gallup-nm' => 'Red Rock Country']), $s3]);
$db->prepare("UPDATE support_tasks SET evidence = ? WHERE id = ?")->execute(["- refuse gallup-nm: held", $g3n['id']]);
ZoneSuggester::onTaskDone($db, $g3n['id']);
$html = $shot('7c. One held back by the Guard, the other zone retired', true);
$t('…one held by the Guard and the other retired: both told', str_contains($html, 'No name was written: the Guard held one back and the named zone was retired before the names were written;') && !str_contains($html, 'RENDER ERROR'), mb_substr(strip_tags($html), 0, 700));
$db->exec("UPDATE geo_hubs SET status = 'live' WHERE role = 'zone' AND slug = 'albuquerque-nm'");
$db->prepare("UPDATE zone_naming SET names = ?, refused = '[]', written_at = NULL, backup = NULL, undone_at = NULL WHERE snapshot_id = ?")->execute([json_encode(['albuquerque-nm' => 'Sandia Country', 'gallup-nm' => 'Red Rock Country']), $s3]);
$db->exec("UPDATE geo_hubs SET status = 'retired' WHERE role = 'zone' AND slug = 'gallup-nm'");
$db->prepare("UPDATE support_tasks SET evidence = 'Checked.' WHERE id = ?")->execute([$g3n['id']]);
ZoneSuggester::onTaskDone($db, $g3n['id']);
$n3 = ZoneSuggester::naming($db, $s3);
$html = $shot('7d. One written, the other zone retired', true);
$t('…one written and one retired: Undo for the one, and the retired one told', $n3['written'] === 1 && $n3['retired'] === 1 && str_contains($html, 'c_zs_names_undo') && str_contains($html, 'One named zone was retired before the names were written: its name wasn\'t used.'), mb_substr(strip_tags($html), 0, 700));
ZoneSuggester::undoNames($db, 9, 'test', [true, '']);
$db->exec("UPDATE geo_hubs SET status = 'live' WHERE role = 'zone' AND slug = 'gallup-nm'");

// ---- the sweep (CTO move 1372 (a)): a placeholder left at task_id 0 is taken back after PLACEHOLDER_MINUTES, and its task opens again
$old = gmdate('Y-m-d H:i:s', time() - (ZoneSuggester::PLACEHOLDER_MINUTES + 5) * 60);
$db->prepare('UPDATE zone_naming SET task_id = 0, opened_at = ? WHERE snapshot_id = ?')->execute([$old, $s3]);
$before = count($guardCalls('zone-names-9-v3'));
ZoneSuggester::adopt($db);
$n3 = ZoneSuggester::naming($db, $s3);
$t('a naming row left at task_id 0: swept on the look, the naming task opened again with its id', count($guardCalls('zone-names-9-v3')) === $before + 1 && $n3['task_id'] > 0 && $n3['task_id'] === SupportQueue::$calls[count(SupportQueue::$calls) - 1]['id'], $n3);
$D = 'hub_aa:geo_concho_az';
$s4 = $snap(4, [$zone($B, 'albuquerque-nm', 'Albuquerque area'), $zone($D, 'concho-az', 'Concho area')], [$B => [1, 2, 3, 4], $D => [5]]);
$db->prepare('INSERT INTO zone_guard (snapshot_id, task_id, opened_at) VALUES (?, 0, ?)')->execute([$s4, gmdate('Y-m-d H:i:s')]);
ZoneSuggester::adopt($db);
$t('…a fresh placeholder (another look is opening it) is left alone', $guardCalls('zone-guard-9-v4') === [] && (int) $guardRow($s4)['task_id'] === 0);
$db->prepare('UPDATE zone_guard SET opened_at = ? WHERE snapshot_id = ?')->execute([$old, $s4]);
$r = ZoneSuggester::adopt($db);
$t('…an old one is taken back and the Guard task opens on that look (version 4 waits for it)', count($guardCalls('zone-guard-9-v4')) === 1 && (int) $guardRow($s4)['task_id'] > 0 && $r[9]['adopted'] === 0, [$guardRow($s4), $r]);

// ---- sm-zone-open-cursors (move 1666): every single-row read closes its cursor, so a statement still held (as Xdebug holds a caught
// exception's frames' locals) never keeps SQLite's tables locked. The probe holds the statement while it drops the table.
$db->exec('CREATE TABLE cur_probe (id INTEGER)');
$probe = function (?string $how) use ($db): bool {
    $db->exec('INSERT INTO cur_probe VALUES (1), (2)');
    $st = $db->query('SELECT id FROM cur_probe');
    if ($how === null) $st->fetch();
    elseif (!method_exists(ZoneSuggester::class, $how)) return false;   // the code before 1666 has no such read
    else { $m = new ReflectionMethod(ZoneSuggester::class, $how); if (PHP_VERSION_ID < 80100) $m->setAccessible(true); $m->invoke(null, $st); }
    try { $db->exec('DROP TABLE cur_probe'); $db->exec('CREATE TABLE cur_probe (id INTEGER)'); return true; } catch (PDOException) { return false; }
};
$open = $probe(null);
$t('sm-zone-open-cursors (1666): the probe sees a lock: a statement left mid-read keeps SQLite\'s table locked', $open === false);
$db->exec('DELETE FROM cur_probe');
$t('…one() and cell() read a row or a value and close the cursor: the table drops while the statement is still held', $probe('one') && $probe('cell'));
$lint = [];
foreach (['ZoneSuggester', 'PlaceCleanup', 'PlaceResolver'] as $cls) {
    $ln = file("$app/lib/$cls.php", FILE_IGNORE_NEW_LINES) ?: [];
    foreach ($ln as $i => $l) if (preg_match('/->fetch(Column)?\(/', $l) && !str_contains($l, 'while') && !str_contains($l . ($ln[$i + 1] ?? ''), 'closeCursor')) $lint[] = "$cls:" . ($i + 1);
}
$t('…every single-row read in ZoneSuggester, PlaceCleanup and PlaceResolver closes its cursor (a loop or fetchAll() reads to the end)', $lint === [], $lint);

// ---- Admin Zones (move 1152 (6))
$page = is_file("$root/website/admin/cluster-tools.php") ? (string) file_get_contents("$root/website/admin/cluster-tools.php") : '';
$t('Admin Zones: no empty ticket link ("Its ticket wasn\'t found; open the support queue or ask the Project Manager")', $page !== '' && str_contains($page, 'Its ticket wasn\\\'t found; <a href="/admin/dashboard/support">open the support queue</a> or ask the Project Manager.')
    && !str_contains($page, "/admin/dashboard/support/<?= \$zG['ticket_id'] > 0 ? (int) \$zG['ticket_id'] : '' ?>"));
$t('…the naming line, the Guard on the names, refused names with reasons, Undo the names (data-confirm, under can())', str_contains($page, "'c_zs_names_undo', 'Undo the names'") && str_contains($page, 'Guard task on the names:')
    && str_contains($page, 'Until it is done the zones keep their working names') && str_contains($page, "case 'c_zs_names_undo':") && str_contains($page, 'ZoneSuggester::undoNames($pdo') && str_contains($page, 'ZoneSuggester::can())'));
$t('…"Version N is the geography in use", and "Compared with the zones in use" for a newer version', str_contains($page, 'is the geography in use: each zone\'s towns are its towns') && str_contains($page, "'Compared with the zones in use' : 'Compared with today'"));
$faq = (string) @file_get_contents("$app/ui/faq/020-exploring-places/0550-will-the-areas-on-traversence-change.md") . (string) @file_get_contents("$app/ui/faq/020-exploring-places/0553-what-s-on-an-area-s-page.md");
$t('FAQ: no "Coming" left on the two answers, headings kept, working names and the 301 told', $faq !== '' && !str_contains($faq, 'Coming') && str_contains($faq, '### Will the areas on Traversence change?') && str_contains($faq, "### What's on an area's page?")
    && str_contains($faq, '"Show Low area"') && str_contains($faq, '(a 301)'));

if ($R !== '') file_put_contents($R, json_encode(['admin' => $shots]));
echo "\n$pass ok, $fail failed\n";
exit($fail ? 1 : 0);
