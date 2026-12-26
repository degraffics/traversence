<?php
// tools/legal-tests/update.php — #2372 R3c-2: LegalTexts::UPDATES on MariaDB. The Terms of purchase for the cart's one held
// order (v2026.2, needs acceptance) publish by themselves only once CartHold is switched on, only over the published words they
// replace, and never with a person's unpublished edits (held, once, as one ticket). Safe twice. A site first set up with the
// new words publishes nothing new.
//   php update.php <build app with lib/LegalTexts.php, legal-seed.php> <the mirror's sync-app> <the seed before this release>
//   (a local MariaDB, root; the seed before: git show <live>:sync-app/lib/legal-seed.php)
declare(strict_types=1);
[$_, $build, $mirror, $oldSeed] = $argv + [null, null, null, null];
if (!$build || !$mirror || !$oldSeed) exit("php update.php <build app> <mirror sync-app> <old legal-seed.php>\n");
$root = sys_get_temp_dir() . '/legal-update-' . getmypid();
@mkdir("$root/lib", 0777, true);
copy("$build/lib/LegalTexts.php", "$root/lib/LegalTexts.php");
copy("$mirror/lib/ContentTemplates.php", "$root/lib/ContentTemplates.php");
file_put_contents("$root/lib/EnvSettings.php", '<?php final class EnvSettings { public static function set(string $k, string $v): array { putenv("$k=$v"); return ["", $v]; } }');
// stand-ins: the switch, and the support door (records what it's given)
file_put_contents("$root/lib/CartHold.php", '<?php final class CartHold { public static bool $on = false; public static function on(): bool { return self::$on; } }');
file_put_contents("$root/lib/SupportIntake.php", '<?php final class SupportIntake { public static array $got = []; public static function receive(string $s, array $p, $pdo = null): array { self::$got[] = $p; return []; } }');
$seed = fn (string $f) => copy($f, "$root/lib/legal-seed.php");
$seed($oldSeed);
require "$root/lib/LegalTexts.php";
require "$root/lib/CartHold.php";
require "$root/lib/SupportIntake.php";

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
$words = fn (?array $l) => LegalTexts::text($l['sections'] ?? [], LegalTexts::identity());
$keys = fn (?array $l) => array_column($l['sections'] ?? [], 'key');
$marked = fn (PDO $p) => in_array('update:v2026.2', (array) (ContentTemplates::get($p, 'legal_terms')['spec']['added'] ?? []), true);
putenv('ANALYTICS_SRC=');
// a site launched with today's words (v2026.1), then this release's seed arrives
$launched = function () use ($fresh, $seed, $oldSeed, $build): PDO { $seed($oldSeed); $pdo = $fresh(); LegalTexts::seed($pdo); $seed("$build/lib/legal-seed.php"); return $pdo; };   // seed(): live() sets up only once a request

// 1. switched off: v2026.1 stays, nothing saved, nothing marked
CartHold::$on = false; $pdo = $launched(); $v = $count($pdo);
$l = LegalTexts::live($pdo, 'terms');
$ok(($l['label'] ?? '') === 'v2026.1', 'off: the Terms stay v2026.1');
$ok(str_contains($words($l), 'Your card is charged when you tap Pay') && !str_contains($words($l), 'non-refundable'), 'off: today\'s words (true while the cart still charges at Pay)');
$ok($count($pdo) === $v && !$marked($pdo), 'off: no version saved, nothing marked');

// 2. switched on: v2026.2 publishes, needs acceptance, with the cart section after Buying GO Codes
CartHold::$on = true;
$l = LegalTexts::live($pdo, 'terms');
$ok(($l['label'] ?? '') === 'v2026.2' && ($l['needs'] ?? null) === true && ($l['effective'] ?? '') === date('Y-m-d'), 'on: v2026.2 live today, needs acceptance');
$k = $keys($l); $ok(array_search('cart', $k, true) === array_search('buying', $k, true) + 1 && in_array('plans', $k, true), 'on: "Ordering from your cart" right after Buying GO Codes (#buying, #plans and #go-codes kept)');
$w = $words($l);
foreach (['non-refundable', '10 minutes at most', 'It usually leaves your statement within 10 business days, but your bank decides.', 'charged for the rest of that period, then on the plan\'s schedule', 'billed at full price', 'waits until the account has a plan', 'registered to that business, with WHOIS privacy on', 'its billing email (or its owner\'s', 'As a guest, your card is charged when you tap Pay', 'Sales tax is added to plans where the law requires it.'] as $s) $ok(str_contains($w, $s), "on: says \"$s\"");
$ok(!str_contains($w, 'Your card is charged when you tap Pay, the full amount at once, and your codes'), 'on: the old Payment line is gone');
$ok(LegalTexts::gaps($l['sections']) === [], 'on: no [bracketed] gap');
$ok($marked($pdo), 'on: marked done');
$sec = array_column($l['sections'], null, 'key');
$v1 = null; foreach (ContentTemplates::get($pdo, 'legal_terms')['spec']['published'] as $p) if ($p['label'] === 'v2026.1') $v1 = $p;
$st = $pdo->prepare('SELECT spec FROM content_template_versions WHERE template_id = ? AND version = ?'); $st->execute([(int) $l['template_id'], (int) $v1['version']]);
$old = array_column(json_decode((string) $st->fetchColumn(), true)['sections'], null, 'key');
$same = true; foreach ($old as $kk => $s0) if (!in_array($kk, ['buying', 'plans'], true) && $s0 !== $sec[$kk]) $same = false;
$ok($same && count($sec) === count($old) + 1, 'on: every other section exactly as v2026.1');
$ok(SupportIntake::$got === [], 'on: no ticket');

// 3. safe twice
$v = $count($pdo); LegalTexts::live($pdo, 'terms'); LegalTexts::update($pdo, 'terms');
$ok($count($pdo) === $v, 'safe twice: no new version');
$ok(count(array_filter(ContentTemplates::get($pdo, 'legal_terms')['spec']['published'], fn ($p) => $p['label'] === 'v2026.2')) === 1, 'safe twice: published once');

// 4. a person's unpublished edit elsewhere: held, one ticket, nothing published, their draft kept
CartHold::$on = false; $pdo = $launched(); SupportIntake::$got = [];
$t = ContentTemplates::get($pdo, 'legal_terms'); $spec = $t['spec'];
foreach ($spec['sections'] as $i => $s) if ($s['key'] === 'contact') $spec['sections'][$i]['body'] .= ' (an editor\'s draft)';
ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 7, 'An editor\'s draft.');
CartHold::$on = true;
$l = LegalTexts::live($pdo, 'terms'); LegalTexts::live($pdo, 'terms');
$ok(($l['label'] ?? '') === 'v2026.1', 'draft: v2026.1 stays live');
$ok(count(SupportIntake::$got) === 1 && str_contains(SupportIntake::$got[0]['detail'], 'nobody has published'), 'draft: held as one ticket, saying why');
$ok(str_contains((string) json_encode(ContentTemplates::get($pdo, 'legal_terms')['spec']['sections']), 'an editor\'s draft') && $marked($pdo), 'draft: their words kept, marked held');

// 5. a reworded section someone changed and published since: held, not overwritten
CartHold::$on = false; $pdo = $launched(); SupportIntake::$got = [];
$t = ContentTemplates::get($pdo, 'legal_terms'); $spec = $t['spec'];
foreach ($spec['sections'] as $i => $s) if ($s['key'] === 'buying') $spec['sections'][$i]['body'] .= "\n- **Gift codes** are coming.";
ContentTemplates::save($pdo, (int) $t['id'], ['spec' => $spec], 7, 'An editor\'s change.');
LegalTexts::publish($pdo, (int) $t['id'], 'v2026.4', date('Y-m-d'), false, 7);
CartHold::$on = true;
$l = LegalTexts::live($pdo, 'terms');
$ok(($l['label'] ?? '') === 'v2026.4' && str_contains($words($l), 'Gift codes'), 'changed: the editor\'s version stays');
$ok(count(SupportIntake::$got) === 1 && str_contains(SupportIntake::$got[0]['detail'], '"buying" section was changed'), 'changed: held as one ticket naming the section');

// 6. a site first set up with the new words: nothing new published, marked
CartHold::$on = false; $seed("$build/lib/legal-seed.php"); $pdo = $fresh(); SupportIntake::$got = [];
LegalTexts::seed($pdo); CartHold::$on = true;
$l = LegalTexts::live($pdo, 'terms');
$ok(($l['label'] ?? '') === 'v2026.1' && str_contains($words($l), 'non-refundable') && $marked($pdo) && SupportIntake::$got === [], 'new site: already in these words, nothing published, no ticket');

$admin->exec('DROP DATABASE IF EXISTS tv_legal_test');
echo $fail ? "$fail of $n checks failed\n" : "$n checks passed\n";
exit($fail ? 1 : 0);
