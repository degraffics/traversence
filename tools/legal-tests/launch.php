<?php
// tools/legal-tests/launch.php — #113: the legal texts' launch publish (LegalTexts::launch; decisions/0142's note of
// 2026-12-16) on MariaDB: a fresh site, a second look (nothing again), a text a person edited (their words kept, Jason's
// values filled), one with a gap of its own (held, the rest published), one published already (only marked), the lock,
// LEGAL_PHONE set once, and Usage analytics' wording only while ANALYTICS_SRC is set.
//   php launch.php <app root with lib/LegalTexts.php, legal-seed.php> <the mirror's sync-app>   (a local MariaDB, root)
declare(strict_types=1);
[$_, $build, $mirror] = $argv + [null, null, null];
if (!$build || !$mirror) exit("php launch.php <build app> <mirror sync-app>\n");
$root = sys_get_temp_dir() . '/legal-launch-' . getmypid();
@mkdir("$root/lib", 0777, true);
foreach (['LegalTexts.php', 'legal-seed.php'] as $f) copy("$build/lib/$f", "$root/lib/$f");
copy("$mirror/lib/ContentTemplates.php", "$root/lib/ContentTemplates.php");
// a stand-in for .env's writer: records what's set
file_put_contents("$root/lib/EnvSettings.php", '<?php final class EnvSettings { public static array $set = []; public static function set(string $k, string $v): array { self::$set[] = [$k, $v]; putenv("$k=$v"); return ["", $v]; } }');
require "$root/lib/LegalTexts.php";

$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; if (!$c) { $fail++; echo "FAIL $what\n"; } };
$admin = new PDO('mysql:host=localhost', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fresh = function () use ($admin): PDO {
    $admin->exec('DROP DATABASE IF EXISTS tv_legal_test'); $admin->exec('CREATE DATABASE tv_legal_test');
    $pdo = new PDO('mysql:host=localhost;dbname=tv_legal_test;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE content_templates (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) UNIQUE, name VARCHAR(80), kind VARCHAR(20), status VARCHAR(20), spec MEDIUMTEXT, version INT, updated_by INT, updated_at DATETIME, created_at DATETIME)');
    $pdo->exec('CREATE TABLE content_template_versions (id INT AUTO_INCREMENT PRIMARY KEY, template_id INT, version INT, name VARCHAR(80), status VARCHAR(20), spec MEDIUMTEXT, note VARCHAR(300), saved_by INT, saved_at DATETIME, UNIQUE KEY (template_id, version))');
    return $pdo;
};
$count = fn (PDO $p) => (int) $p->query('SELECT COUNT(*) FROM content_template_versions')->fetchColumn();
putenv('LEGAL_PHONE='); putenv('ANALYTICS_SRC='); putenv('ANALYTICS_NAME=');
$today = date('Y-m-d');

// 1. a fresh site: the first look at /terms.php sets up all five texts and publishes v2026.1
$pdo = $fresh();
$l = LegalTexts::live($pdo, 'terms');
$ok(($l['label'] ?? '') === 'v2026.1' && ($l['effective'] ?? '') === $today, 'terms live as v2026.1 today');
foreach (array_keys(LegalTexts::DOCS) as $d) {
    $lv = LegalTexts::live($pdo, $d);
    $ok(($lv['label'] ?? '') === 'v2026.1', "$d published");
    $ok(($lv['needs'] ?? null) === ($d === 'seller'), "$d needs acceptance only for the Seller Agreement");
    $ok(LegalTexts::gaps($lv['sections'] ?? []) === [], "$d: no [bracketed] gap");
    $ok(!preg_match('/attorney|counsel/i', LegalTexts::text($lv['sections'] ?? [], LegalTexts::identity())), "$d: no attorney/counsel marker");
}
$ok(EnvSettings::$set === [['LEGAL_PHONE', '(602) 708-3795']], 'LEGAL_PHONE set once, to the number on record');
[$lab] = LegalTexts::current($pdo, 'privacy');
$ok($lab === 'v2026.1', 'sign-up accepts the published Privacy Policy\'s version');
[$lab] = LegalTexts::current($pdo, 'seller');
$ok($lab === 'v2026.1', 'a business accepts the published Seller Agreement');
$c = LegalTexts::clause($pdo, 'checkout', 'line');
$ok(($c['version'] ?? '') === 'v2026.1' && str_contains((string) $c['body'], "isn't a party to the sale"), 'checkout line from the published version');

// 2. a second look changes nothing (seed() first notes the sections ADDED once, as before this release)
LegalTexts::seed($pdo); $v = $count($pdo); LegalTexts::seed($pdo); LegalTexts::launch($pdo);
$ok($count($pdo) === $v, 'safe twice: no new version');
$ok(count(EnvSettings::$set) === 1, 'LEGAL_PHONE not set again');

// 3. a text a person edited keeps their words, with Jason's values filled
$pdo = $fresh(); EnvSettings::$set = []; putenv('LEGAL_PHONE=(928) 555-0100');
$orig = require $mirror . '/lib/legal-seed.php';
foreach (array_keys(LegalTexts::DOCS) as $d) {
    $secs = LegalTexts::clean((array) $orig[$d]);
    if ($d === 'terms') $secs[0]['body'] .= "\n\nA sentence our team added.";
    $id = ContentTemplates::create($pdo, LegalTexts::slug($d), LegalTexts::DOCS[$d][0], 'sections', ['family' => 'legal', 'doc' => $d, 'sections' => $secs, 'published' => [], 'added' => ['warranties', 'indemnity', 'records', 'reword:pausing']], 0, 'First draft.', 'draft');
    if ($d === 'terms' || $d === 'privacy') ContentTemplates::save($pdo, $id, ['name' => LegalTexts::DOCS[$d][0] . ' (ours)'], 7, 'A person saved it.');
}
$pub = LegalTexts::launch($pdo);
$ok(count($pub) === 5, 'all five published from edited and unedited texts');
$t = LegalTexts::live($pdo, 'terms');
$txt = LegalTexts::text($t['sections'], LegalTexts::identity());
$ok(str_contains($txt, 'A sentence our team added.'), "a person's words kept");
$ok(str_contains($txt, 'at least 30 days before') && str_contains($txt, 'for 90 days after') && str_contains($txt, 'Sales tax is added to plans where the law requires it.'), 'terms: values filled');
$ok(!str_contains($txt, '[') || LegalTexts::gaps($t['sections']) === [], 'terms: no gap left');
$p = LegalTexts::text(LegalTexts::live($pdo, 'privacy')['sections'], LegalTexts::identity());
$ok(str_contains($p, 'hosting (Bluehost; background work runs on Railway)') && str_contains($p, 'text-message codes (Twilio)') && str_contains($p, 'Server records and backups: 30 days.'), 'privacy: providers and keeping filled');
$ok(stripos($p, 'analytics') === false, 'privacy: no analytics wording while ANALYTICS_SRC is unset');
$ok(EnvSettings::$set === [], 'LEGAL_PHONE already set: left as it is');

// 4. a gap of its own holds only that text
$pdo = $fresh();
$secs = LegalTexts::clean((array) $orig['seller']); $secs[0]['body'] .= ' [the seller\'s county]';
$id = ContentTemplates::create($pdo, LegalTexts::slug('seller'), 'Seller Agreement', 'sections', ['family' => 'legal', 'doc' => 'seller', 'sections' => $secs, 'published' => [], 'added' => ['warranties', 'indemnity', 'records', 'reword:pausing']], 0, '', 'draft');
ContentTemplates::save($pdo, $id, ['name' => 'Seller Agreement (ours)'], 9, 'A person saved it.');
LegalTexts::seed($pdo);
$ok(LegalTexts::live($pdo, 'seller') === null, 'a text with a gap of its own isn\'t published');
$ok((LegalTexts::live($pdo, 'terms')['label'] ?? '') === 'v2026.1', 'the others are');
$v = $count($pdo); LegalTexts::launch($pdo);
$ok($count($pdo) === $v, 'the held one is tried again without new versions');

// 5. published by hand already: only marked
$pdo = $fresh();
$id = ContentTemplates::create($pdo, LegalTexts::slug('terms'), 'Platform Terms', 'sections', ['family' => 'legal', 'doc' => 'terms', 'sections' => LegalTexts::clean((array) (require "$root/lib/legal-seed.php")['terms']), 'published' => []], 0, '', 'draft');
LegalTexts::publish($pdo, $id, 'v2026.1', $today, false, 5);
$before = ContentTemplates::get($pdo, $id)['spec']['published'];
LegalTexts::seed($pdo);
$after = ContentTemplates::get($pdo, $id)['spec'];
$ok($after['published'] === $before && in_array('launch:v2026.1', $after['added'], true), 'published by hand: kept, only marked');

// 6. the lock: another request holding it means this one does nothing
$pdo = $fresh(); LegalTexts::seed($pdo);   // sets up and publishes
$pdo2 = $fresh();
$other = new PDO('mysql:host=localhost;dbname=tv_legal_test', 'root', ''); $other->query("SELECT GET_LOCK('tv_legal_launch', 5)");
foreach (array_keys(LegalTexts::DOCS) as $d) ContentTemplates::create($pdo2, LegalTexts::slug($d), $d, 'sections', ['family' => 'legal', 'doc' => $d, 'sections' => LegalTexts::clean((array) $orig[$d]), 'published' => []], 0, '', 'draft');
$ok(LegalTexts::launch($pdo2) === [], 'while another request holds the lock, nothing is done');
$other->query("SELECT RELEASE_LOCK('tv_legal_launch')");
$ok(count(LegalTexts::launch($pdo2)) === 5, 'then it publishes');

// 7. Usage analytics' wording shows once a service is set up
putenv('ANALYTICS_SRC=https://analytics.example/script.js'); putenv('ANALYTICS_NAME=Example Analytics');
$secs = LegalTexts::live($pdo2, 'privacy')['sections'];
$h = LegalTexts::html($secs, LegalTexts::identity());
$ok(str_contains($h, 'id="analytics"') && str_contains($h, 'Example Analytics') && !preg_match('/\{(analytics|else)/', $h), 'analytics wording with ANALYTICS_SRC set');
putenv('ANALYTICS_SRC=');
$h = LegalTexts::html($secs, LegalTexts::identity());
$ok(!str_contains($h, 'id="analytics"') && stripos(strip_tags($h), 'analytics') === false && substr_count($h, '<table') === 2, 'none without it; the cookie tables still whole');

$admin->exec('DROP DATABASE IF EXISTS tv_legal_test');
array_map('unlink', glob("$root/lib/*")); @rmdir("$root/lib"); @rmdir($root);
echo $fail ? "$fail of $n checks failed\n" : "$n checks passed\n";
exit($fail ? 1 : 0);
