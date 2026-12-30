<?php
// tools/trvgo-tests/word-codes.php <root> — support #322 C2c (claim-onboarding), Jason's rulings of 2026-12-30:
//   word codes on our own short codes (~16:15 UTC), trvgo.us/claim as one of them (made by the release, through create()),
//   scans of a GO Code (?src=qr) counted apart from typed visits (~16:20 UTC), and the router that serves them.
// <root> holds app/, trvgo/ and website/ (the live mirror with the zip laid over). Needs a MySQL or MariaDB to run against:
//   TV_TEST_DSN='mysql:host=127.0.0.1;port=3399;dbname=tv' TV_TEST_USER=t TV_TEST_PASS=t php word-codes.php <root>
// The tables are a stand-in for the live short_codes, short_scans, storefronts and staff_accounts (only the columns these
// libraries read); the release's migration is run on them twice (R11: safe twice). Then the router itself is started with
// PHP's own server (php -S) against the same database, and asked for trvgo.us/claim, a scan, a typed visit and a shop.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (!is_file("$root/app/lib/OwnCodes.php") || !is_file("$root/trvgo/index.php")) { fwrite(STDERR, "usage: word-codes.php <root with app/ and trvgo/>\n"); exit(2); }
$dsn = getenv('TV_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set TV_TEST_DSN (a MySQL test database), TV_TEST_USER, TV_TEST_PASS\n"); exit(2); }
require "$root/app/lib/OwnCodes.php";
require "$root/app/lib/Storefront.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };

$pdo = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['short_scans', 'short_codes', 'storefronts', 'staff_accounts', 'users', 'entities'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec("CREATE TABLE short_codes (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(16) NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT 'url', target VARCHAR(2048) NOT NULL DEFAULT '', target_key CHAR(40) NULL,
    payload TEXT NULL, title VARCHAR(120) NOT NULL DEFAULT '', style VARCHAR(255) NULL, owner_user_id INT NULL, entity_id INT NULL, dynamic TINYINT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1,
    off_reason VARCHAR(200) NOT NULL DEFAULT '', scans INT NOT NULL DEFAULT 0, last_scan_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY code (code), UNIQUE KEY target_key (target_key))");
$pdo->exec("CREATE TABLE short_scans (code_id INT NOT NULL, day DATE NOT NULL, device VARCHAR(10) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (code_id, day, device))");
$pdo->exec("CREATE TABLE storefronts (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT NOT NULL, slug VARCHAR(40) NOT NULL)");
$pdo->exec("INSERT INTO storefronts (entity_id, slug) VALUES (55, 'joes-pizza')");
$pdo->exec("CREATE TABLE staff_accounts (user_id INT, status VARCHAR(10))"); $pdo->exec("INSERT INTO staff_accounts VALUES (7, 'active')");
$pdo->exec("CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(120))"); $pdo->exec("INSERT INTO users VALUES (7, 'a@staff.traversence.invalid'), (20, 'member@example.com')");
$pdo->exec("CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), plan_tier VARCHAR(20) NULL)"); $pdo->exec("INSERT INTO entities VALUES (1234, 'Joe''s Pizza', 'free')");
putenv('SITE_HOSTS=traversence.com,www.traversence.com');

// before the migration: nothing breaks (no words, the total only)
$pre = OwnCodes::create($pdo, 7, '/plans.php', 'Before the migration');
$ok($pre['word'] === '' && strlen($pre['code']) === 6, 'before the migration: a code without a word is still made');
$ok(str_contains($throws(fn () => OwnCodes::create($pdo, 7, '/x.php', 'x', 'brand', 'spring-fair')), 'migration'), 'before the migration: a word is refused, saying why');
ShortCodes::count($pdo, $pre['id'], 'Mozilla/5.0 (iPhone)', true);
$ok((int) $pdo->query('SELECT n FROM short_scans WHERE code_id = ' . $pre['id'])->fetchColumn() === 1, 'before the migration: a visit is still counted (the total)');
$ok(OwnCodes::seed($pdo) === [], 'before the migration: claim can\'t be made yet, and nothing throws');

// the migration, twice
$sql = (string) file_get_contents("$root/app/migrations/2026-12-30-own-code-words.sql");
$run = function () use ($pdo, $sql) { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); };
$run(); $run();
$cols = $pdo->query("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('word', 'qr', 'typed')")->fetchAll(PDO::FETCH_COLUMN);
sort($cols);
$ok($cols === ['short_codes.word', 'short_scans.qr', 'short_scans.typed'], 'the migration adds short_codes.word, short_scans.qr and .typed, and runs twice');
$ok(!preg_match('/\b(UPDATE|DELETE|DROP|MODIFY|CHANGE|DELIMITER|PROCEDURE)\b/i', preg_replace('/^--.*$/m', '', $sql)), 'add-only: no row changed, nothing dropped or modified (R11, R34)');

// the Word's rules (Jason, ~16:15 UTC)
foreach (['ab' => 'too short', str_repeat('a', 41) => 'over 40', 'Claim' => 'capitals', 'spring fair' => 'a space', '-fair' => 'a leading hyphen', 'fair-' => 'a trailing hyphen', 'spring--fair' => 'two hyphens',
          'k7qm2x' => 'a made code\'s shape', 'staging' => 'trvgo.us\'s own word', 'joes-pizza' => 'a shop\'s name', $pre['code'] => 'another code'] as $bad => $what)
    $ok(($m = OwnCodes::wordProblem($pdo, (string) $bad)) !== '' && str_ends_with($m, '.'), "a word is refused: $what (a sentence)");
$ok(OwnCodes::wordProblem($pdo, 'claim') === '' && OwnCodes::wordProblem($pdo, 'spring-fair-2027') === '' && OwnCodes::wordProblem($pdo, 'k7qm2xy') === '', 'claim, spring-fair-2027 and a seven-letter word are fine');
$ok(OwnCodes::checkWord($pdo, '')['ok'] && str_contains(OwnCodes::checkWord($pdo, '')['say'], 'random'), 'blank: the line under it says it gets a random code');
$ok(OwnCodes::checkWord($pdo, 'spring-fair')['say'] === 'Its short code: trvgo.us/spring-fair', 'the line under Word shows its short code');

// made with a word, through create(); a word code resolves by its word and its code
$f = OwnCodes::create($pdo, 7, 'https://example.com/fair', 'Spring fair poster', 'brand', 'spring-fair');
$row = OwnCodes::get($pdo, $f['id']);
$ok($f['word'] === 'spring-fair' && $f['address'] === 'https://trvgo.us/spring-fair' && $row['word'] === 'spring-fair' && OwnCodes::is($row, $pdo), 'made with a word: kept on the row, one of ours');
$ok(ShortCodes::resolve($pdo, 'spring-fair')['row']['id'] == $f['id'] && ShortCodes::resolve($pdo, 'SPRING-FAIR') !== null && ShortCodes::resolve($pdo, $f['code'])['row']['id'] == $f['id'], 'trvgo.us/<word> (any case) and its code both open it');
$ok(str_contains($throws(fn () => OwnCodes::create($pdo, 7, '/x.php', 'x', 'brand', 'spring-fair')), 'already a short code'), 'a word in use is refused');
$ok(ShortCodes::qrData($row) === 'https://trvgo.us/spring-fair?src=qr', 'its GO Code holds trvgo.us/<word>?src=qr');
$ok(ShortCodes::qrData(OwnCodes::get($pdo, $pre['id'])) === 'https://trvgo.us/' . $pre['code'] . '?src=qr', 'a code without a word: trvgo.us/<code>?src=qr');
$ok(str_contains(Storefront::nameProblem($pdo, 'spring-fair', 1), 'short codes'), 'a shop can\'t take a word code\'s name while it\'s in use');

// trvgo.us/claim: made by the release through create(), idempotent; a seed is ours without a staff maker
$ok(str_contains(Storefront::nameProblem($pdo, 'claim', 1), 'kept for Traversence'), 'a shop can\'t take claim, even before it\'s made');
$ok(OwnCodes::seed($pdo) === ['claim'] && OwnCodes::seed($pdo) === [] && (int) $pdo->query("SELECT COUNT(*) FROM short_codes WHERE word = 'claim'")->fetchColumn() === 1, 'claim is made once (seed is idempotent)');
$cl = ShortCodes::byWord($pdo, 'claim');
$pl = json_decode((string) $cl['payload'], true);
$ok($cl['target'] === '/claim.php' && $cl['title'] === 'Claim a Traversence business listing' && (int) $cl['dynamic'] === 1 && $cl['owner_user_id'] === null && $cl['entity_id'] === null, 'claim opens /claim.php, titled "Claim a Traversence business listing", dynamic, no owner');
$ok(($pl['system'] ?? '') === 'traversence' && ($pl['seed'] ?? '') === 'claim' && OwnCodes::is($cl, $pdo), 'the release made it (payload seed: claim), and it\'s one of ours');
$fake = $cl; $fake['word'] = 'other';
$ok(!OwnCodes::is($fake, $pdo), 'a seed flag on a row without its word isn\'t ours');
$ok(OwnCodes::target('trvgo.us/claim?utm_source=x', $pdo) === '/claim.php?utm_source=x', 'Opens: trvgo.us/claim becomes what claim opens now (copied, never chained)');
$ok(str_contains($throws(fn () => OwnCodes::target('trvgo.us/staging', $pdo)), 'kept by trvgo.us'), 'Opens: trvgo.us/staging is refused as trvgo.us\'s own (Release & QA\'s nit, move 666)');
OwnCodes::repoint($pdo, 7, (int) $cl['id'], '/claim.php?from=card');
$ok(ShortCodes::resolve($pdo, 'claim')['to'] === '/claim.php?from=card', 'claim is repointed like any of ours (Undo kept)');
OwnCodes::undo($pdo, 7, (int) $cl['id']);
OwnCodes::setActive($pdo, 7, (int) $cl['id'], false);
$ok(ShortCodes::resolve($pdo, 'claim') === null && OwnCodes::seed($pdo) === [], 'switched off: it resolves to nothing, and the release doesn\'t make it again');
OwnCodes::setActive($pdo, 7, (int) $cl['id'], true);

// Assign: the word goes with the code
OwnCodes::assign($pdo, 7, $f['id'], 'member@example.com', 'Fair host');
$as = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $f['id'])->fetch(PDO::FETCH_ASSOC);
$ok($as['word'] === 'spring-fair' && (int) $as['owner_user_id'] === 20 && ShortCodes::resolve($pdo, 'spring-fair') !== null, 'assigned: the word goes with it and still opens it');
$ok(OwnCodes::wordProblem($pdo, 'spring-fair') !== '' && Storefront::nameProblem($pdo, 'spring-fair', 1) !== '', 'assigned: its word is still in use (no shop or new code takes it)');
OwnCodes::unassign($pdo, 7, $f['id']);

// scans and typed visits, counted apart (Jason, ~16:20 UTC)
$pdo->exec('INSERT INTO short_scans (code_id, day, device, n) VALUES (' . (int) $cl['id'] . ", '" . date('Y-m-d', strtotime('-3 days')) . "', 'ios', 4)");   // a day before they were told apart
foreach ([['iPhone', true], ['iPhone', true], ['Android', true], ['iPhone', false], ['Windows NT', false]] as [$ua, $qr]) ShortCodes::count($pdo, (int) $cl['id'], "Mozilla/5.0 ($ua)", $qr);
ShortCodes::count($pdo, (int) $cl['id'], 'facebookexternalhit/1.1', true);
$s = OwnCodes::stats($pdo, (int) $cl['id']);
$ok($s['total'] === 9 && $s['qr'] === 3 && $s['typed'] === 2 && $s['untold'] === 4, 'stats: 3 scans, 2 typed, 4 from before, link previews not counted');
$ok($s['qr_dev'] == ['ios' => 2, 'android' => 1] && $s['typed_dev'] == ['ios' => 1, 'desktop' => 1], 'by kind of device, scans and typed apart; never who');
$sp = OwnCodes::splitTotals($pdo, [(int) $cl['id'], $f['id']]);
$ok($sp[(int) $cl['id']] === ['qr' => 3, 'typed' => 2] && !isset($sp[$f['id']]), 'the list\'s Scans and Typed columns');
$ok((int) $pdo->query('SELECT scans FROM short_codes WHERE id = ' . (int) $cl['id'])->fetchColumn() === 5, 'the code\'s own total still counts each visit');
$cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'short_scans' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
$ok($cols === ['code_id', 'day', 'device', 'n', 'qr', 'typed'], 'short_scans holds counts only: no IP, account or cookie (0094)');

// the router itself, on PHP's own server, against this database
$tmp = sys_get_temp_dir() . '/wc-' . getmypid();
@mkdir("$tmp/a/b", 0777, true);
$dsnP = []; foreach (explode(';', substr($dsn, 6)) as $kv) { [$k, $v] = array_pad(explode('=', $kv, 2), 2, ''); $dsnP[$k] = $v; }
file_put_contents("$tmp/.env", '');
$port = 18000 + getmypid() % 1000;
$env = ['DB_HOST' => $dsnP['host'] ?? '127.0.0.1', 'DB_PORT' => $dsnP['port'] ?? '3306', 'DB_DATABASE' => $dsnP['dbname'] ?? '', 'DB_USERNAME' => getenv('TV_TEST_USER') ?: '', 'DB_PASSWORD' => getenv('TV_TEST_PASS') ?: '',
        'SITE_BASE' => 'https://traversence.com', 'TRVGO_BASE' => 'https://trvgo.us', 'SITE_HOSTS' => 'traversence.com,www.traversence.com', 'PATH' => getenv('PATH')];
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/trvgo", "$root/trvgo/index.php"], [1 => ['file', "$tmp/srv.log", 'a'], 2 => ['file', "$tmp/srv.log", 'a']], $pp, null, $env);
usleep(700000);
$get = function (string $path, string $ua = 'Mozilla/5.0 (iPhone)') use ($port): array {
    $c = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true, 'header' => "User-Agent: $ua\r\n"]]);
    $body = @file_get_contents("http://127.0.0.1:$port/" . ltrim($path, '/'), false, $c);
    $hs = $http_response_header ?? []; $code = (int) (preg_match('/ (\d{3})/', $hs[0] ?? '', $m) ? $m[1] : 0); $loc = '';
    foreach ($hs as $h) if (stripos($h, 'Location:') === 0) $loc = trim(substr($h, 9));
    return [$code, $loc, (string) $body];
};
[$c1, $l1] = $get('/claim?src=qr');
$ok($c1 === 302 && $l1 === 'https://traversence.com/claim.php?src=qr', 'router: a scan of trvgo.us/claim?src=qr opens /claim.php?src=qr (src kept for our own page)');
[$c2, $l2] = $get('/claim');
$ok($c2 === 302 && $l2 === 'https://traversence.com/claim.php', 'router: typed trvgo.us/claim opens /claim.php');
$s2 = OwnCodes::stats($pdo, (int) $cl['id']);
$ok($s2['qr'] === 4 && $s2['typed'] === 3, 'router: the scan and the typed visit are counted apart');
$pdo->exec("INSERT INTO short_codes (code, kind, target, payload, owner_user_id, dynamic) VALUES ('mmm234', 'url', 'https://example.com/out', NULL, 20, 1)");
[$c3, $l3] = $get('/mmm234?src=qr&utm_source=x');
$ok($c3 === 302 && $l3 === 'https://example.com/out', 'router: another site never gets the visitor\'s query (src stripped; CTO move 652)');
[, $l4] = $get('/spring-fair?src=qr');
$ok($l4 === 'https://example.com/fair', 'router: a word code to another site opens it, src stripped');
OwnCodes::setActive($pdo, 7, (int) $cl['id'], false);
$pdo->exec("INSERT INTO storefronts (entity_id, slug) VALUES (56, 'claim')");   // even if a shop somehow held the word
[$c5, , $b5] = $get('/claim');
$ok($c5 === 404 && str_contains($b5, 'This code isn\'t active') && str_contains($b5, 'href="https://traversence.com"'), 'router: a switched-off word code says it isn\'t active, with a link to traversence.com, and never opens a shop');
[$c6] = $get('/staging');
$ok($c6 === 404, 'router: trvgo.us/staging stays "not found"');
proc_terminate($srv); proc_close($srv);
@unlink("$tmp/.env"); @unlink("$tmp/srv.log"); @rmdir("$tmp/a/b"); @rmdir("$tmp/a"); @rmdir($tmp);

echo $fail ? "$fail of $n failed\n" : "all $n passed\n";
exit($fail ? 1 : 0);
