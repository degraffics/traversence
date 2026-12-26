<?php
// tools/legal-tests/update.php — #2372 R3c-2: LegalTexts::UPDATES on MariaDB. The Terms of purchase for the cart's one held
// order (v2026.2, needs acceptance) publish by themselves only once CartHold is switched on, only over the published words they
// replace, and never with a person's unpublished edits (held, once, as one ticket). Safe twice. A site first set up with the
// new words publishes nothing new.
//   php update.php <app root: the live mirror with the release laid over it>   (a local MariaDB, root; as donewhen.py runs it)
// The seed as it was before this release is made from the release's own: v2026.1's buying and plans (below, checked against
// UPDATES' sha1s) and no cart section.
declare(strict_types=1);
[$_, $build] = $argv + [null, null];
if (!$build) exit("php update.php <app root>\n");
$mirror = $build;
$root = sys_get_temp_dir() . '/legal-update-' . getmypid();
@mkdir("$root/lib", 0777, true);
$OLD = ['buying' => "- **Prices** are shown before you buy (a GO Code is \$4.95 once, per code), plus sales tax where it applies, worked out from your billing address.\n- **Payment** is by card on our checkout page, processed by QuickBooks Payments (Intuit): your card number goes from your browser straight to Intuit, which handles it under its own terms; we never see or keep it. You can also pay on QuickBooks' own invoice page (card or bank transfer). Your card is charged when you tap Pay, the full amount at once, and your codes are issued as soon as the payment goes through.\n- **Fixing a mistake:** you can change a code yourself while it's in your cart. Once it's issued, write to us and our team corrects it; because it goes through trvgo.us, the code you printed stays the same (a Wi-Fi code is a new picture to download).\n- **If something's wrong:** see [Fix it, credit, then refund](#fix-credit-refund) below.\n- **Guests** can buy without an account. Keep your receipt email: its link opens your codes on any device.\n- **Plans** renew until you cancel: see [Plans and automatic renewal](#plans).",
    'plans' => "- **Prices.** Each plan's price, what it includes and how often it's billed (monthly, or yearly at 10 months' price for 12) are on the Plans page before you choose. Storage and AI Assist packs are billed at full price on your plan's schedule. Sales tax is added to plans where the law requires it.\n- **Automatic renewal.** By choosing a paid plan and adding a card, you authorize us to charge that card for the plan and any packs at the start of each period, at the price shown, until you cancel. Each charge is processed by QuickBooks Payments (Intuit), which keeps the card; we never see or keep the number. A receipt is emailed each time, and a yearly plan gets a reminder 7 days before it renews.\n- **Cancelling.** Choose *Stop at the end of this period* on the Plans page, any time. You keep the plan until the end of the period you've paid for and aren't charged again. Periods already started aren't refunded.\n- **Changes.** Moving to a bigger plan starts at once and the difference for the rest of the period is charged then; moving to a smaller one starts at your next renewal. If we change a plan's price, we tell you at least 30 days before it applies to you, and it starts at your next renewal after that.\n- **Trials.** A free trial starts only after you review it and agree to these Terms. It needs no card, and nothing is charged during it. We email you 5 days and 1 day before it ends, and on the day. To keep the plan, set up billing (add a card and choose *Keep my plan*); the plan's price is then charged from the day the trial ends, renewing as above. If you don't, the account goes back to the free plan on its own when the trial ends: nothing is charged, your listing and content stay, and the paid tools pause. You can end a trial early any time on the Plans page.\n- **Promo codes.** A code gives the offer it describes, between its dates, once per account, and only to whom it's for (anyone with it, or one business or person). It can't be exchanged for cash or combined with another code on the same purchase, and it never applies to storage or AI Assist packs. A percentage off a plan applies to the payments it says, then the plan's full price applies. We can end an offer at any time; codes already used keep what they gave.\n- **Declined payments.** If a renewal is declined we try again after 3 and 7 days; if it's still declined, the plan ends and the account goes back to the free plan. Your listing stays up."];
$secs = require "$build/lib/legal-seed.php";
foreach ($secs['terms'] as $i => $sec) if (isset($OLD[$sec['key']])) $secs['terms'][$i]['body'] = $OLD[$sec['key']];
$secs['terms'] = array_values(array_filter($secs['terms'], fn ($sec) => $sec['key'] !== 'cart'));
$oldSeed = "$root/legal-seed-before.php";
file_put_contents($oldSeed, '<?php return ' . var_export($secs, true) . ';');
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
foreach (LegalTexts::UPDATES['v2026.2']['reword'] as $k => $sha) if (sha1(trim($OLD[$k])) !== $sha) exit("the test's v2026.1 words for $k don't match UPDATES\n");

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
