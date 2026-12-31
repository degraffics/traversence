<?php
// tools/trvgo-tests/ledger.php <root> — support #322 C2d (claim-onboarding):
//   the CFO's move 663: grants of our own codes in an append-only ledger (Undo appends a reversal), an optional end date
//   (the holder told 14 days ahead; back to us the day after), a comp memo at list price for each free grant;
//   Jason's move 742: src=admin and src=test never counted, known test visits taken off through the ledger, with Undo;
//   CTO move 723: trvgo.us/claim still opens /claim.php when the database can't be reached;
//   the CFO's move 672: Offer for a price greyed (its reason carried to the list), and ShortCodes::listingDynamic on live.
// <root> holds app/, trvgo/ and website/ (the live mirror with the zip laid over). Needs a MySQL or MariaDB:
//   TV_TEST_DSN='mysql:host=127.0.0.1;dbname=tv' TV_TEST_USER=t TV_TEST_PASS=t php ledger.php <root>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (basename($root) === 'app' && is_dir($root . '/lib')) $root = dirname($root);   // the release check passes <root>/app (donewhen.py)
if (!is_file("$root/app/lib/OwnCodeLedger.php") || !is_file("$root/trvgo/index.php")) { fwrite(STDERR, "usage: ledger.php <root with app/ and trvgo/>\n"); exit(2); }
$dsn = getenv('TV_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set TV_TEST_DSN (a MySQL test database), TV_TEST_USER, TV_TEST_PASS\n"); exit(2); }

// a stand-in for the site's messages: what would be sent, to whom
final class Notify { public static array $sent = []; public static function send(PDO $pdo, string $kind, array $to, array $about, array $words): int { self::$sent[] = compact('kind', 'to', 'about', 'words'); return 1; } }
require "$root/app/lib/OwnCodes.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };

$pdo = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['own_code_log', 'short_scans', 'short_codes', 'storefronts', 'staff_accounts', 'users', 'entities', 'member_plans'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec("CREATE TABLE short_codes (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(16) NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT 'url', target VARCHAR(2048) NOT NULL DEFAULT '', target_key CHAR(40) NULL,
    payload TEXT NULL, title VARCHAR(120) NOT NULL DEFAULT '', style VARCHAR(255) NULL, owner_user_id INT NULL, entity_id INT NULL, dynamic TINYINT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1,
    off_reason VARCHAR(200) NOT NULL DEFAULT '', scans INT UNSIGNED NOT NULL DEFAULT 0, last_scan_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY code (code), UNIQUE KEY target_key (target_key))");
$pdo->exec("CREATE TABLE short_scans (code_id INT NOT NULL, day DATE NOT NULL, device VARCHAR(10) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (code_id, day, device))");
$pdo->exec("CREATE TABLE storefronts (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT NOT NULL, slug VARCHAR(40) NOT NULL)");
$pdo->exec("CREATE TABLE staff_accounts (user_id INT, status VARCHAR(10))"); $pdo->exec("INSERT INTO staff_accounts VALUES (7, 'active')");
$pdo->exec("CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(120))"); $pdo->exec("INSERT INTO users VALUES (7, 'a@staff.traversence.invalid'), (20, 'member@example.com'), (21, 'other@example.com')");
$pdo->exec("CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), plan_tier VARCHAR(20) NULL)"); $pdo->exec("INSERT INTO entities VALUES (1234, 'Joe''s Pizza', 'free'), (1300, 'Core Cafe', 'core')");
putenv('SITE_HOSTS=traversence.com,www.traversence.com');
// C2c's migration, from the zip when it carries it; live keeps no app/migrations/ (the lay-over), so its columns are made here then (C2d2)
$run = function (string $file) use ($pdo, $root) { if (!is_file("$root/app/migrations/$file")) { $pdo->exec('ALTER TABLE short_codes ADD COLUMN word VARCHAR(40) NULL, ADD UNIQUE KEY word (word)'); $pdo->exec('ALTER TABLE short_scans ADD COLUMN qr INT NULL, ADD COLUMN typed INT NULL'); return ''; }
    $sql = (string) file_get_contents("$root/app/migrations/$file"); foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); return $sql; };
$run('2026-12-30-own-code-words.sql');

// one assigned before the ledger (C2b's payload record), for the adoption below
$legacy = OwnCodes::create($pdo, 7, '/plans.php', 'Assigned under C2b');
$lp = json_decode((string) $pdo->query('SELECT payload FROM short_codes WHERE id = ' . $legacy['id'])->fetchColumn(), true);
$lp['assigned'] = ['user' => 21, 'entity' => null, 'name' => 'other@example.com', 'how' => 'grant', 'at' => '2026-12-30T16:40:00Z', 'by' => 7, 'why' => 'C2b test'];
$pdo->prepare('UPDATE short_codes SET owner_user_id = 21, payload = ? WHERE id = ?')->execute([json_encode($lp), $legacy['id']]);

// the ledger's table: made in code the first time it's needed (no migration), add-only, safe twice
$tableThere = fn () => (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'own_code_log'")->fetchColumn();
$ok(!$tableThere() && OwnCodeLedger::ready($pdo) && $tableThere() && OwnCodeLedger::ready($pdo), 'ready() makes own_code_log the first time, and again is a no-op');
$ok(OwnCodes::tick($pdo) === ['notices' => 0, 'expired' => 0, 'failed' => 0], 'an empty ledger: the job does nothing, and nothing throws');
$lsrc = (string) file_get_contents("$root/app/lib/OwnCodeLedger.php");
$ok(preg_match('/CREATE TABLE IF NOT EXISTS own_code_log/', $lsrc) && !preg_match('/\b(DROP|ALTER|TRUNCATE)\b/i', $lsrc), 'add-only: CREATE TABLE IF NOT EXISTS, nothing dropped or altered (R11, R34)');
$ok(str_ends_with('own_code_log', '_log'), 'its name ends in _log: staging copies it from live like the other logs (staging-tables.php FOLLOWS_LIKE)');

// append-only: nothing in the release, or the rest of the site, ever changes or removes a ledger row
$hits = [];
foreach (['app', 'website', 'trvgo'] as $d) if (is_dir("$root/$d")) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS)) as $f)
    if (preg_match('/\.(php|sql)$/', (string) $f) && preg_match('/\b(UPDATE|DELETE\s+FROM|REPLACE\s+INTO|TRUNCATE)\s+`?own_code_log\b/i', (string) file_get_contents((string) $f))) $hits[] = (string) $f;
$ok($hits === [], 'append-only: no UPDATE, DELETE, REPLACE or TRUNCATE of own_code_log anywhere' . ($hits ? ' (' . implode(', ', $hits) . ')' : ''));

// an end date's rules
foreach (['2026-12-30' => 'today', '2026-12-01' => 'the past', '2026-13-01' => 'no such month', '31/12/2027' => 'another format', '2032-12-31' => 'over 5 years'] as $bad => $what)
    $ok(($m = $throws(fn () => OwnCodeLedger::endsOn((string) $bad, '2026-12-30'))) !== '' && str_ends_with($m, '.'), "an end date is refused: $what (a sentence)");
$ok(OwnCodeLedger::endsOn('', '2026-12-30') === '' && OwnCodeLedger::endsOn('2027-06-30', '2026-12-30') === '2027-06-30', 'blank is no end; a date ahead is kept');

// end dates: on since C2d2, which registers own_codes_tick (tools/trvgo-tests/end-dates.php tests the job, Assign's end date and Undo of an expiry)
$a = OwnCodes::create($pdo, 7, 'https://example.com/fair', 'Chamber fair', 'brand', 'chamber-fair');
$ends = gmdate('Y-m-d', strtotime('+20 days'));
$ok(OwnCodes::END_DATES === true && str_contains($throws(fn () => OwnCodes::assign($pdo, 7, $a['id'], 'member@example.com', 'x', 'grant', gmdate('Y-m-d'))), 'after today') && !OwnCodeLedger::rows($pdo, $a['id']), 'end dates are on (C2d2); one of today is refused, nothing recorded');
$ok(str_contains(OwnCodes::ENDS_COMING, 'coming') && !preg_match('/\b14 days\b|told/', OwnCodes::ENDS_COMING), 'the switch\'s "coming" words, for when it is off, promise nothing (no "told 14 days ahead")');
// a free grant: one ledger row with the comp memo at list price
$name = OwnCodes::assign($pdo, 7, $a['id'], 'member@example.com', 'Chamber partner, Jan 2027 event', 'grant');
$rows = OwnCodeLedger::rows($pdo, $a['id']);
$ok($name === 'member@example.com' && count($rows) === 1 && $rows[0]['event'] === 'grant' && (int) $rows[0]['user_id'] === 20 && $rows[0]['ends_on'] === null && (int) $rows[0]['by_uid'] === 7, 'Assign writes one grant row: who, to whom, no end');
$ok((int) $rows[0]['list_cents'] === 1495 && str_contains($rows[0]['memo'], '$14.95 a month') && str_contains($rows[0]['memo'], 'until it\'s taken back') && str_contains($rows[0]['memo'], 'no journal entry'), 'the free grant\'s comp memo: at list $14.95 a month, until taken back, no journal entry (CFO 663)');
$c = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC);
$ok((int) $c['owner_user_id'] === 20 && !isset(json_decode((string) $c['payload'], true)['assigned']), 'the code is theirs; the grant is in the ledger, not the payload');
$as = OwnCodes::assigned($c, $pdo);
$ok($as && $as['ends'] === '' && (int) $as['grant'] === (int) $rows[0]['id'], 'assigned() reads the open grant from the ledger');
$ok(OwnCodes::assigned($c) === null, 'without the database, a ledger grant isn\'t guessed from the payload');

// onto their plan: no comp; offer: refused, and greyed with its reason
$b = OwnCodes::create($pdo, 7, '/plans.php', 'Core cafe table tent');
OwnCodes::assign($pdo, 7, $b['id'], '1300', 'On their Core plan', 'plan');
$br = OwnCodeLedger::rows($pdo, $b['id'])[0];
$ok($br['how'] === 'plan' && (int) $br['list_cents'] === 0 && str_contains($br['memo'], 'no comp') && $br['ends_on'] === null, 'onto their plan: no comp (covered by its subscription, CFO 672), no end date');
$x = OwnCodes::create($pdo, 7, '/plans.php', 'Offer test');
$ok(str_contains($throws(fn () => OwnCodes::assign($pdo, 7, $x['id'], 'member@example.com', 'x', 'offer')), 'Offer it for a price') && !OwnCodeLedger::rows($pdo, $x['id']), 'Assign never sells: offer for a price is refused there (its own action since C2e), nothing recorded');
$ok(OwnCodes::HOW['offer'][2] !== '' && OwnCodes::HOW['grant'][2] === '' && OwnCodes::HOW['plan'][2] === '', 'HOW: only offer carries a reason it can\'t be chosen (greyed)');
$ok(method_exists('ShortCodes', 'listingDynamic') && ShortCodes::listingDynamic($pdo, 1300) && !ShortCodes::listingDynamic($pdo, 1234), 'ShortCodes::listingDynamic is there (live mirror) and reads Core and up (CFO 672 (2))');
$kit = (string) @file_get_contents("$root/website/js/admin-kit.js");
$ok(str_contains($kit, "(o[3] ? ' disabled title=\"' + esc(o[3])") && str_contains($kit, "(o[3] ? ' off' : '')"), 'admin-kit greys a choice with a reason, in the list and its pop-up');
$tools = (string) file_get_contents("$root/app/admin/tools.php");
$ok(str_contains($tools, "[\$k, \$h[0], \$h[1], \$h[2]]"), 'the Assign form hands HOW\'s reason to the list');

// Undo appends a reversal; the grant's row is never changed
$before = $pdo->query('SELECT * FROM own_code_log WHERE id = ' . (int) $rows[0]['id'])->fetch(PDO::FETCH_ASSOC);
$ok(OwnCodes::unassign($pdo, 7, $a['id']) === 'member@example.com', 'Undo takes it back');
$rows = OwnCodeLedger::rows($pdo, $a['id']);
$ok(count($rows) === 2 && $rows[1]['event'] === 'reversal' && (int) $rows[1]['refers'] === (int) $rows[0]['id'] && $rows[0] == $before, 'Undo appends a reversal naming the grant; the grant row is unchanged');
$c = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC);
$ok($c['owner_user_id'] === null && OwnCodes::is($c, $pdo) && OwnCodes::assigned($c, $pdo) === null && OwnCodeLedger::openGrant($pdo, $a['id']) === null, 'it\'s ours again, with no open grant');
$ok(str_contains($throws(fn () => OwnCodes::unassign($pdo, 7, $a['id'])), 'Only a code we assigned'), 'a second Undo is refused');

// one assigned before the ledger: its grant is recorded first, then the reversal
$ok(OwnCodes::unassign($pdo, 7, $legacy['id']) === 'other@example.com', 'a C2b assignment (payload only) can still be taken back');
$lr = OwnCodeLedger::rows($pdo, $legacy['id']);
$ok(count($lr) === 2 && $lr[0]['event'] === 'grant' && str_contains($lr[0]['memo'], 'from before the ledger') && $lr[0]['at'] === '2026-12-30 16:40:00' && $lr[1]['event'] === 'reversal' && (int) $lr[1]['refers'] === (int) $lr[0]['id'], 'its grant is recorded as it was (when, comp memo), then its reversal');

// the job (own_codes_tick, registered by C2d2): told 14 days ahead (once), back to us the day after the end date (told again).
// A grant with an end is written as assign() writes it.
$grantEnding = function (int $id, ?int $uid, ?int $eid, string $name, string $ends) use ($pdo) {
    $pdo->prepare('UPDATE short_codes SET owner_user_id = ?, entity_id = ? WHERE id = ?')->execute([$uid, $eid, $id]);
    [$cents, $memo] = OwnCodeLedger::memo('grant', $ends, gmdate('Y-m-d'));
    OwnCodeLedger::add($pdo, ['code_id' => $id, 'event' => 'grant', 'how' => 'grant', 'user_id' => $uid, 'entity_id' => $eid, 'name' => $name, 'why' => 'With an end', 'ends_on' => $ends, 'list_cents' => $cents, 'memo' => $memo, 'by' => 7]);
};
$grantEnding((int) $a['id'], 20, null, 'member@example.com', $ends);
$ok(str_contains(OwnCodeLedger::openGrant($pdo, $a['id'])['memo'], 'to ' . $ends), 'a grant with an end: its comp memo runs to the end date');
$g = OwnCodeLedger::openGrant($pdo, $a['id']);
Notify::$sent = [];
$ok(OwnCodes::tick($pdo, gmdate('Y-m-d', strtotime($ends . ' -15 days'))) === ['notices' => 0, 'expired' => 0, 'failed' => 0], '15 days before: nothing yet');
$ok(OwnCodes::tick($pdo, gmdate('Y-m-d', strtotime($ends . ' -14 days'))) === ['notices' => 1, 'expired' => 0, 'failed' => 0], '14 days before: the holder is told');
$ok(OwnCodes::tick($pdo, gmdate('Y-m-d', strtotime($ends . ' -3 days'))) === ['notices' => 0, 'expired' => 0, 'failed' => 0], 'told once only');
$m = Notify::$sent[0] ?? [];
$ok(count(Notify::$sent) === 1 && $m['kind'] === 'code.grant' && $m['to'] === ['users' => [20]] && str_contains($m['words']['title'], 'trvgo.us/chamber-fair') && str_contains($m['words']['body'], $ends) && $m['about']['url'] === '/qr/', 'the notice: the site\'s own message to the holder, naming the code and its end date');
$ok(OwnCodes::tick($pdo, $ends) === ['notices' => 0, 'expired' => 0, 'failed' => 0], 'on its end date it\'s still theirs');
$ok(OwnCodes::tick($pdo, gmdate('Y-m-d', strtotime($ends . ' +1 day'))) === ['notices' => 0, 'expired' => 1, 'failed' => 0], 'the day after: it comes back to us');
$c = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC);
$er = array_values(array_filter(OwnCodeLedger::rows($pdo, $a['id']), fn ($r) => (int) $r['refers'] === (int) $g['id']));
$ok($c['owner_user_id'] === null && OwnCodes::is($c, $pdo) && array_column($er, 'event') === ['notice', 'expired'] && (int) $er[1]['by_uid'] === 0, 'it\'s ours again: a notice and an expired row answer the grant, by the system');
$ok(count(Notify::$sent) === 2 && str_contains(Notify::$sent[1]['words']['title'], 'back with Traversence') && Notify::$sent[1]['about']['thing'] !== Notify::$sent[0]['about']['thing'], 'the holder is told it\'s back with us (its own message)');
$ok(OwnCodes::tick($pdo, gmdate('Y-m-d', strtotime($ends . ' +2 days'))) === ['notices' => 0, 'expired' => 0, 'failed' => 0], 'nothing more after that');
// a business's grant goes to its owners; one that moved on is left alone
$d = OwnCodes::create($pdo, 7, '/plans.php', 'Pizza window');
$grantEnding((int) $d['id'], null, 1234, "Joe's Pizza (listing #1234)", gmdate('Y-m-d', strtotime('+5 days')));
Notify::$sent = [];
OwnCodes::tick($pdo);
$ok((Notify::$sent[0]['to'] ?? null) === ['entity' => 1234] && Notify::$sent[0]['about']['url'] === '/business/1234', 'a business\'s notice goes to the business (its owners), linking its portal');
$pdo->exec('UPDATE short_codes SET entity_id = NULL, owner_user_id = 21 WHERE id = ' . $d['id']);   // moved on (another path)
$ok(OwnCodes::tick($pdo, gmdate('Y-m-d', strtotime('+7 days'))) === ['notices' => 0, 'expired' => 0, 'failed' => 0] && (int) $pdo->query('SELECT owner_user_id FROM short_codes WHERE id = ' . $d['id'])->fetchColumn() === 21, 'a code that moved on since is never taken back');

// the timeline the drawer shows
$tl = OwnCodeLedger::timeline($pdo, $a['id'], fn (int $u) => 'staff' . $u);
$ok(count($tl) === 5 && $tl[0]['kind'] === 'expired' && $tl[0]['by'] === 'the system' && str_ends_with($tl[0]['at'], 'UTC') && $tl[4]['kind'] === 'grant' && str_contains($tl[4]['text'], 'Comp memo'), 'the drawer\'s ledger: newest first, by whom, times labelled UTC, the comp memo shown');

// Jason's move 742: known test visits taken off, recorded, with Undo
$cl = OwnCodes::create($pdo, 7, '/claim.php', 'Claim (test)', 'brand', 'claimtest');
$pdo->exec("INSERT INTO short_scans (code_id, day, device, n, qr, typed) VALUES ({$cl['id']}, '2026-12-30', 'desktop', 3, 1, 2), ({$cl['id']}, '2026-12-30', 'ios', 2, 2, 0)");
$pdo->exec("UPDATE short_codes SET scans = 5 WHERE id = {$cl['id']}");
$ok(str_contains($throws(fn () => OwnCodeLedger::subtract($pdo, 7, $cl['id'], '2026-12-30', 0, 3, 'x')), 'fewer than that') && (int) $pdo->query("SELECT scans FROM short_codes WHERE id = {$cl['id']}")->fetchColumn() === 5, 'taking off more than was counted is refused, nothing changed');
$ok(str_contains($throws(fn () => OwnCodeLedger::subtract($pdo, 7, $cl['id'], '2026-12-30', 1, 1, ' ')), 'Say which'), 'a reason is required');
$ok(str_contains($throws(fn () => OwnCodeLedger::subtract($pdo, 7, $cl['id'], '30/12/2026', 1, 1, 'x')), 'year-month-day'), 'a bad day is refused');
OwnCodeLedger::subtract($pdo, 7, $cl['id'], '2026-12-30', 1, 1, 'Our own test visits (move 742)');
$sp = OwnCodes::splitTotals($pdo, [$cl['id']])[$cl['id']];
$ok($sp === ['qr' => 2, 'typed' => 1] && (int) $pdo->query("SELECT scans FROM short_codes WHERE id = {$cl['id']}")->fetchColumn() === 3 && (int) $pdo->query("SELECT SUM(n) FROM short_scans WHERE code_id = {$cl['id']}")->fetchColumn() === 3, '1 scan and 1 typed taken off: the split, the day\'s total and the code\'s total');
$adj = OwnCodeLedger::openAdjust($pdo, $cl['id']);
$ok($adj && $adj['event'] === 'count_adjust' && (int) $adj['by_uid'] === 7 && (json_decode((string) $adj['detail'], true)['rows'] ?? []) !== [], 'recorded in the ledger, with the rows it changed');
$ok(!preg_match('/\b(ip|cookie|email|user)\b/i', (string) $adj['detail']), 'the record names a day and how many, never who (0094)');
OwnCodeLedger::unsubtract($pdo, 7, $cl['id']);
$ok(OwnCodes::splitTotals($pdo, [$cl['id']])[$cl['id']] === ['qr' => 3, 'typed' => 2] && (int) $pdo->query("SELECT scans FROM short_codes WHERE id = {$cl['id']}")->fetchColumn() === 5 && OwnCodeLedger::openAdjust($pdo, $cl['id']) === null, 'Undo puts exactly those back, as a reversal row');
$ul = (string) file_get_contents("$root/app/lib/OwnCodeLedger.php"); $us = substr($ul, strpos($ul, 'function unsubtract'), 1200);
$ok(strpos($us, 'FOR UPDATE') !== false && strpos($us, 'FOR UPDATE') < strpos($us, 'openAdjust(') && strpos($us, 'beginTransaction') < strpos($us, 'FOR UPDATE'), 'Undo reads the open adjustment under the code\'s row lock, inside its transaction (Release & QA 783: no double put-back)');
// two Undos at once: a second connection waits on the lock, then finds nothing to undo
OwnCodeLedger::subtract($pdo, 7, $cl['id'], '2026-12-30', 1, 0, 'race check');
$p2 = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->beginTransaction(); $pdo->query("SELECT id FROM short_codes WHERE id = {$cl['id']} FOR UPDATE");
$p2->exec('SET SESSION innodb_lock_wait_timeout = 2');
$blocked = str_contains((string) (function () use ($p2, $cl) { try { OwnCodeLedger::unsubtract($p2, 7, $cl['id']); return 'ran'; } catch (Throwable $e) { return $e->getMessage(); } })(), 'Lock wait');
$pdo->rollBack();
OwnCodeLedger::unsubtract($pdo, 7, $cl['id']);
$ok($blocked && str_contains($throws(fn () => OwnCodeLedger::unsubtract($p2, 7, $cl['id'])), 'No count adjustment') && OwnCodes::splitTotals($pdo, [$cl['id']])[$cl['id']] === ['qr' => 3, 'typed' => 2], 'a second Undo waits on the lock, then is refused: the visits are put back once');
$ok(array_column(OwnCodeLedger::rows($pdo, $cl['id']), 'event') === ['count_adjust', 'reversal', 'count_adjust', 'reversal'], 'the adjustment\'s row is kept; its Undo is a new one');

// the router: src=admin and src=test never counted; the database down still opens /claim.php
$tmp = sys_get_temp_dir() . '/ld-' . getmypid(); @mkdir($tmp, 0777, true);
$dsnP = []; foreach (explode(';', substr($dsn, 6)) as $kv) { [$k, $v] = array_pad(explode('=', $kv, 2), 2, ''); $dsnP[$k] = $v; }
$serve = function (int $port, string $dbPort) use ($root, $tmp, $dsnP) {
    $env = ['DB_HOST' => $dsnP['host'] ?? '127.0.0.1', 'DB_PORT' => $dbPort, 'DB_DATABASE' => $dsnP['dbname'] ?? '', 'DB_USERNAME' => getenv('TV_TEST_USER') ?: '', 'DB_PASSWORD' => getenv('TV_TEST_PASS') ?: '',
            'SITE_BASE' => 'https://traversence.com', 'TRVGO_BASE' => 'https://trvgo.us', 'SITE_HOSTS' => 'traversence.com,www.traversence.com', 'PATH' => getenv('PATH')];
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/trvgo", "$root/trvgo/index.php"], [1 => ['file', "$tmp/srv.log", 'a'], 2 => ['file', "$tmp/srv.log", 'a']], $pp, null, $env);
    usleep(700000);
    return $p;
};
$get = function (int $port, string $path): array {
    $c = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true, 'header' => "User-Agent: Mozilla/5.0 (iPhone)\r\n"]]);
    $body = @file_get_contents("http://127.0.0.1:$port/" . ltrim($path, '/'), false, $c);
    $hs = $http_response_header ?? []; $code = (int) (preg_match('/ (\d{3})/', $hs[0] ?? '', $m) ? $m[1] : 0); $loc = '';
    foreach ($hs as $h) if (stripos($h, 'Location:') === 0) $loc = trim(substr($h, 9));
    return [$code, $loc, (string) $body];
};
$port = 19000 + getmypid() % 500;
$srv = $serve($port, $dsnP['port'] ?? '3306');
$total = fn () => (int) $pdo->query("SELECT scans FROM short_codes WHERE id = {$cl['id']}")->fetchColumn();
$t0 = $total();
[$c1, $l1] = $get($port, '/claimtest?src=admin');
[$c2] = $get($port, '/claimtest?src=test');
$ok($c1 === 302 && $l1 === 'https://traversence.com/claim.php?src=admin' && $c2 === 302 && $total() === $t0, 'router: ?src=admin (the admin\'s Open it) and ?src=test (our checks) open the page and aren\'t counted');
$get($port, '/claimtest?src=qr'); $get($port, '/claimtest');
$ok($total() === $t0 + 2 && OwnCodes::splitTotals($pdo, [$cl['id']])[$cl['id']] === ['qr' => 4, 'typed' => 3], 'router: a scan and a typed visit still count, apart');
proc_terminate($srv); proc_close($srv);
$srv = $serve($port + 1, '1');   // a database that can't be reached
[$c3, $l3] = $get($port + 1, '/claim?src=qr');
[$c4, , $b4] = $get($port + 1, '/k7qm2x');
$ok($c3 === 302 && $l3 === 'https://traversence.com/claim.php?src=qr', 'router, database down: trvgo.us/claim still opens /claim.php (CTO 723), never "isn\'t active"');
$ok($c4 === 404 && str_contains($b4, 'This code isn\'t active'), 'router, database down: an ordinary code is still "isn\'t active"');
proc_terminate($srv); proc_close($srv);
@unlink("$tmp/srv.log"); @rmdir($tmp);

// Release & QA's nit (move 666): trvgo.us/staging is trvgo.us's own word, never "a business's storefront"
$st = $throws(fn () => OwnCodes::target('https://trvgo.us/staging', $pdo));
$ok(str_contains($st, 'kept by trvgo.us itself') && !str_contains($st, 'storefront'), 'trvgo.us/staging in Opens: "kept by trvgo.us itself", not a storefront');
$ok(str_contains(OwnCodes::wordProblem($pdo, 'staging'), 'kept by trvgo.us itself'), 'staging as a Word: "kept by trvgo.us itself"');

// the job is on the Scheduler, and the kind of message is registered
$tools = (string) file_get_contents("$root/app/admin/tools.php");
$ok(str_contains($tools, "OwnCodes::END_DATES ? ['ends_on', 'Ends (optional)") && str_contains($tools, "' days ahead; it comes back to us the day after. Blank: no end'") && str_contains($tools, "'End dates (coming)'"), 'Assign reads the one switch: on, Ends is a date saying they\'re told ahead; off, greyed as coming with its reason (R7, R14)');

echo $fail ? "$fail of $n failed\n" : "all $n passed\n";
exit($fail ? 1 : 0);
