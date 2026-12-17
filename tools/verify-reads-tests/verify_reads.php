<?php
// VerifyReads (#628, help plan G16): what a PM verify call reads to judge a Done when.
//  - releases(): a ticket's releases matched by its release move (release.json's "ticket" kept as 'wqticket:<id>', an
//    agent's 'ticket:<id>', the ticket's own rel = zip_name, last a zip named "…-<ticket>.zip"), never by title; each with
//    its state, Live time in UTC and the byte check's line. #21's case: vendor-default-category-21.zip, live 16:52:41.
//  - sandbox(): refused without a test account (R29) and for an unknown name; in the sandbox (QB_ENV=mock here, a fake
//    vendor list) it reads each vendor's own category through VendorDefaultAccount, and fails, saying how, with no vendor.
// On the bench's MySQL or MariaDB (it makes the tables it needs; its rows use ids 9601+ and are removed first).
//   php tools/verify-reads-tests/verify_reads.php <app folder>
$app = rtrim($argv[1] ?? '', '/');
putenv('TV_TEST=1'); putenv('STAGING=0'); putenv('QB_ENV=mock');
if (!getenv('DB_DATABASE')) putenv('DB_DATABASE=lv_main'); foreach (['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv'] as $k => $v) if (!getenv($k)) putenv("$k=$v");   // #2067 r2j: the bench's defaults (release #684's gate had no DB_DATABASE)
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/GaugeTasks.php';
require_once $app . '/lib/VerifyReads.php';
$pdo = Database::connection(); Releases::ensure($pdo); GaugeTasks::ensure($pdo);
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }

$pdo->exec('DELETE FROM site_releases WHERE id >= 9601 AND id < 9700');
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'wqticket:96%' OR k LIKE 'ticket:96%'");
$pdo->exec('DELETE FROM control_gauge_tasks WHERE id >= 96001 AND id < 96100');
$rel = function (int $id, string $zip, string $state, ?string $live, array $log = [], string $title = '') use ($pdo) {
    $pdo->prepare('INSERT INTO site_releases (id, title, state, step, zip_name, log, created_at, updated_at, live_at, staged_at) VALUES (?, ?, ?, 3, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?, ?)')
        ->execute([$id, $title ?: 'Release ' . $id, $state, $zip, json_encode($log), $live, $live]);
};
$set = fn (string $k, string $v) => $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
$task = function (int $id, string $rel) use ($pdo) {
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, kind, gauge, item, what, rel, at) VALUES (?, 'fix', 'area:test', ?, ?, ?, UTC_TIMESTAMP())")->execute([$id, 'test-' . $id, 'Test ticket ' . $id, $rel]);
};

// #21's case, at the test's ids: its release.json named the ticket; live and byte-checked
$rel(9603, 'vendor-default-category-96021.zip', 'live', '2026-12-10 16:52:41', [['at' => 'x', 'by' => 0, 'msg' => 'Published.'], ['at' => 'y', 'by' => 0, 'msg' => 'Live, byte-checked: 2 files on the live site match the 3-way sync\'s commit 19d1b3e (Sync).']], 'A vendor\'s default category');
$set('wqticket:9603', '96021');
// an older try of the same ticket, withdrawn, found by its zip name only
$rel(9601, 'vendor-default-category-96021-1.zip', 'withdrawn', null);
// a ticket whose release names it nowhere but its own rel (the PM's "being fixed in")
$task(96030, 'queue-fix.zip'); $rel(9604, 'queue-fix.zip', 'staged', null);
// an agent's release: team_ticket, and a title that names another ticket (titles never match)
$rel(9605, 'agent-thing.zip', 'live', '2026-12-10 10:00:00', [], 'For #96021 and #96030 (a title only)'); $set('ticket:9605', '96040');
// a zip named for a ticket that release.json says is another's: the stronger match wins, the name isn't used
$rel(9606, 'helper-96021.zip', 'live', '2026-12-10 11:00:00'); $set('wqticket:9606', '96030');
// a zip named for #96021 that another ticket names as its own release: not #96021's
$task(96060, 'other-96021-2.zip'); $rel(9607, 'other-96021-2.zip', 'planned', null);

$r = VerifyReads::releases($pdo, [96021, 96030, 96040, 96050, 0, -3]);
ok(array_keys($r) === [96021, 96030, 96040, 96050], 'one entry per asked ticket, bad ids dropped: ' . implode(',', array_keys($r)));
$a = $r[96021];
ok(count($a) === 2 && $a[0]['id'] === 9603 && $a[1]['id'] === 9601, '#96021: its two releases, newest first (' . implode(',', array_column($a, 'id')) . ')');
ok($a[0]['zip'] === 'vendor-default-category-96021.zip' && $a[0]['state'] === 'live' && $a[0]['live_at'] === '2026-12-10T16:52:41Z', '#96021: zip, state live, Live 2026-12-10T16:52:41Z (' . $a[0]['live_at'] . ')');
ok($a[0]['matched_by'] === ['release.json ticket'], '#96021: matched by its release.json ticket');
ok(str_starts_with($a[0]['byte_check'], 'Live, byte-checked: 2 files'), '#96021: the byte check\'s line');
ok($a[1]['state'] === 'withdrawn' && $a[1]['live_at'] === '' && $a[1]['matched_by'] === ['zip name'], '#96021: the withdrawn try, by its zip name, no Live time');
$b = $r[96030];
ok(count($b) === 2 && $b[0]['id'] === 9606 && $b[1]['id'] === 9604, '#96030: its rel (9604) and the release.json that named it (9606), not the title (' . implode(',', array_column($b, 'id')) . ')');
ok($b[1]['matched_by'] === ['the ticket\'s release (queue-fix.zip)'] && $b[1]['state'] === 'staged', '#96030: queue-fix.zip by the ticket\'s own release, On staging');
ok(!in_array(9606, array_column($r[96021], 'id'), true), 'helper-96021.zip is #96030\'s by its release.json, not #96021\'s by its name');
$only = VerifyReads::releases($pdo, [96021]);
ok(array_column($only[96021], 'id') === [9603, 9601], 'asked for #96021 alone: still not 9606 (another ticket\'s release.json) nor 9607 (another ticket\'s rel)');
ok(count($r[96040]) === 1 && $r[96040][0]['matched_by'] === ['release.json team_ticket'], '#96040: the agent\'s release by team_ticket');
ok($r[96050] === [], '#96050: no release, an empty list');
ok(VerifyReads::releases($pdo, []) === [], 'no tickets asked: nothing');
ok(VerifyReads::byteLine('not json') === '' && VerifyReads::byteLine(json_encode([['msg' => 'Live, not byte-checked: the sync differs']])) === 'Live, not byte-checked: the sync differs', 'byteLine: bad log and a not-byte-checked line');

// the sandbox check
VerifyReads::$testFake = false;
$s = VerifyReads::sandbox($pdo, 'vendor-default-category');
ok($s['ok'] === null && str_contains($s['lines'][0][1], 'Only a test account'), 'no test account signed in: refused, nothing read (R29)');
VerifyReads::$testFake = true;
$s = VerifyReads::sandbox($pdo, 'no-such-check');
ok($s['ok'] === null && str_contains($s['lines'][0][1], 'vendor-default-category'), 'an unknown check names the checks there are');
$paths = [];
VerifyReads::$fake = function ($p) use (&$paths) { $paths[] = $p; return ['QueryResponse' => ['Vendor' => [['DisplayName' => 'Acme Signs'], ['DisplayName' => 'Bolt Print']]]]; };
$s = VerifyReads::sandbox($pdo, 'vendor-default-category');
ok($s['ok'] === true && $s['ticket'] === 21 && $s['env'] === 'mock', 'in the sandbox (mock here): passes for #21 (' . json_encode($s['ok']) . ', ' . $s['env'] . ')');
ok(count($paths) === 1 && str_starts_with($paths[0], 'query?query=') && str_contains(rawurldecode($paths[0]), 'from Vendor'), 'one QuickBooks read: the vendor list (a GET; nothing made)');
$txt = implode("\n", array_column($s['lines'], 1));
ok(str_contains($txt, 'Acme Signs: its own category 6100 · Vendor default (mock)') && str_contains($txt, '2 of 2 sandbox vendors have their own category'), 'each vendor\'s own category, read by VendorDefaultAccount');
VerifyReads::$fake = fn ($p) => ['QueryResponse' => []];
$s = VerifyReads::sandbox($pdo, 'vendor-default-category');
ok($s['ok'] === false && str_contains(end($s['lines'])[1], 'Default expense category'), 'no sandbox vendor: fails, and says how to make one');
VerifyReads::$fake = fn ($p) => new RuntimeException('QuickBooks (401): AuthenticationFailed [intuit_tid 1-abc]');
$s = VerifyReads::sandbox($pdo, 'vendor-default-category');
ok($s['ok'] === null && str_contains(end($s['lines'])[1], 'couldn\'t be read: QuickBooks (401): AuthenticationFailed') && !str_contains(end($s['lines'])[1], 'intuit_tid'), 'QuickBooks refuses: couldn\'t run (not a fail), its words without the tid');

// the tools, as the admin's API calls them
$tools = require $app . '/admin/tools.php';
[$rows, $tot] = ($tools['config/verify_releases']['list'])($pdo, ['ids' => '96021, 96050']);
ok($tot === 2 && $rows[0]['ticket'] === 96021 && $rows[0]['releases'][0]['live_at'] === '2026-12-10T16:52:41Z' && $rows[1]['releases'] === [], 'config/verify_releases: a row per ticket with its releases');
VerifyReads::$fake = fn ($p) => ['QueryResponse' => ['Vendor' => [['DisplayName' => 'Acme Signs']]]];
[$rows, $tot, $c] = ($tools['config/sandbox_check']['list'])($pdo, ['check' => 'vendor-default-category']);
ok($c['checks'][0]['ok'] === true && $c['checks'][0]['ticket'] === 21 && $tot === count($rows) && $rows[0]['ok'] === true && $rows[0]['check'] === 'vendor-default-category', 'config/sandbox_check by name: its lines as rows, the verdict in counts.checks');
[$rows, , $c] = ($tools['config/sandbox_check']['list'])($pdo, ['ticket' => '21']);
ok(count($c['checks']) === 1 && $c['checks'][0]['check'] === 'vendor-default-category' && $c['checks'][0]['ok'] === true, 'config/sandbox_check by ticket: #21\'s checks run');
[$rows, , $c] = ($tools['config/sandbox_check']['list'])($pdo, ['ticket' => '42']);
ok($c['checks'] === [] && $rows[0]['ok'] === null && str_contains($rows[0]['line'], 'No sandbox check is written for ticket #42'), 'a ticket with no check: says so, and what to do');
ok(VerifyReads::checksFor(21) === ['vendor-default-category'] && VerifyReads::checksFor(42) === [], 'checksFor');

$pdo->exec('DELETE FROM site_releases WHERE id >= 9601 AND id < 9700');
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'wqticket:96%' OR k LIKE 'ticket:96%'");
$pdo->exec('DELETE FROM control_gauge_tasks WHERE id >= 96001 AND id < 96100');
echo "\n" . ($n - $fails) . " of $n passed\n";
exit($fails ? 1 : 0);
