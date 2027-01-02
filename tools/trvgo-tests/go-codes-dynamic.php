<?php
// tools/trvgo-tests/go-codes-dynamic.php <root> — support #649 (key sm-go-codes-dynamic), Jason's Tier 5 direction of
// 2027-01-02 (moves 5129, 5133; decisions/0094's note of that date): every short code but Wi-Fi is dynamic, the paid gate
// opens changing one to its owner, our team can always (with Undo), and a page code for a listing opens that record's page as
// it is now, so trvgo.us/596fw5 keeps opening listing 8807 whatever its address becomes.
// <root> holds app/, trvgo/ and website/ (the live mirror with the zip laid over). Needs a MySQL or MariaDB to run against:
//   TV_TEST_DSN='mysql:host=127.0.0.1;port=3399;dbname=tv' TV_TEST_USER=t TV_TEST_PASS=t php go-codes-dynamic.php <root>
// The tables are a stand-in for the live short_codes, short_scans, qr_issued, member_plans and entities (only the columns
// these libraries read); the release's migration runs on them twice (R11: safe twice). Then the router itself is started
// with PHP's own server (php -S) and asked for 596fw5. Nothing here charges, refunds or pays (R29): no order is paid.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (substr($root, -4) === '/app') $root = substr($root, 0, -4);   // donewhen.py passes <root>/app
if (!is_file("$root/app/lib/ShortCodes.php") || !is_file("$root/trvgo/index.php")) { fwrite(STDERR, "usage: go-codes-dynamic.php <root with app/ and trvgo/>\n"); exit(2); }
foreach (['TV_TEST_DSN' => 'MYSQL_TEST_DSN', 'TV_TEST_USER' => 'MYSQL_TEST_USER', 'TV_TEST_PASS' => 'MYSQL_TEST_PASS'] as $k => $f) if (!getenv($k) && getenv($f)) putenv("$k=" . getenv($f));   // the release check's test database (tools/test-db.json)
$dsn = getenv('TV_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set TV_TEST_DSN (a MySQL test database), TV_TEST_USER, TV_TEST_PASS\n"); exit(2); }
require "$root/app/lib/ShortCodes.php";
require "$root/app/lib/QrIssue.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };

$pdo = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['short_scans', 'short_codes', 'qr_issued', 'member_plans', 'entities', 'users', 'storefronts'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec("CREATE TABLE short_codes (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(16) NOT NULL, word VARCHAR(40) NULL, kind VARCHAR(10) NOT NULL DEFAULT 'url', target VARCHAR(2048) NOT NULL DEFAULT '', target_key CHAR(40) NULL,
    payload TEXT NULL, title VARCHAR(120) NOT NULL DEFAULT '', style VARCHAR(255) NULL, owner_user_id INT NULL, entity_id INT NULL, dynamic TINYINT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1,
    off_reason VARCHAR(200) NOT NULL DEFAULT '', scans INT NOT NULL DEFAULT 0, last_scan_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY code (code), UNIQUE KEY word (word), UNIQUE KEY target_key (target_key))");
$pdo->exec("CREATE TABLE short_scans (code_id INT NOT NULL, day DATE NOT NULL, device VARCHAR(10) NOT NULL, n INT NOT NULL DEFAULT 0, qr INT NULL, typed INT NULL, PRIMARY KEY (code_id, day, device))");
$pdo->exec("CREATE TABLE qr_issued (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, guest_key VARCHAR(80) NULL, type VARCHAR(10) NOT NULL, fields TEXT, content TEXT, style TEXT, title VARCHAR(120) NOT NULL DEFAULT '',
    status VARCHAR(12) NOT NULL, price_cents INT NOT NULL DEFAULT 0, order_id INT NULL, issued_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, short_code_id INT NULL)");
$pdo->exec("CREATE TABLE member_plans (user_id INT NOT NULL, product VARCHAR(10) NOT NULL, status VARCHAR(10) NOT NULL, source VARCHAR(12) NULL, PRIMARY KEY (user_id, product))");
$pdo->exec("CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), plan_tier VARCHAR(20) NULL, owner_user_id INT NULL, status VARCHAR(20) NULL)");
$pdo->exec("INSERT INTO entities VALUES (8807, 'Listing 8807', 'free', NULL, 'verified'), (55, 'Core Shop', 'core', NULL, 'verified'), (56, 'Free Shop', 'free', NULL, 'verified')");
$pdo->exec("CREATE TABLE storefronts (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT NOT NULL, slug VARCHAR(40) NOT NULL)");
putenv('SITE_HOSTS=traversence.com,www.traversence.com');
$dsnP = []; foreach (explode(';', substr($dsn, 6)) as $kv) { [$k, $v] = array_pad(explode('=', $kv, 2), 2, ''); $dsnP[$k] = $v; }
foreach (['DB_HOST' => $dsnP['host'] ?? '127.0.0.1', 'DB_PORT' => $dsnP['port'] ?? '3306', 'DB_DATABASE' => $dsnP['dbname'] ?? '', 'DB_USERNAME' => getenv('TV_TEST_USER') ?: '', 'DB_PASSWORD' => getenv('TV_TEST_PASS') ?: ''] as $k => $v) putenv("$k=$v");

// ---- live rows as they are before the release: 596fw5 for listing 8807, a static GO Code, a member's link ------------------
$pdo->exec("INSERT INTO short_codes (code, kind, target, target_key, dynamic) VALUES ('596fw5', 'page', '/listing/view.php?id=8807', '" . sha1('/listing/view.php?id=8807') . "', 0)");
$pdo->exec("INSERT INTO qr_issued (user_id, type, fields, content, title, status) VALUES (20, 'link', '{\"url\":\"https://example.com/old\"}', 'https://example.com/old', 'Old link', 'paid')");
$goOld = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO short_codes (code, kind, payload, title, dynamic) VALUES ('oldgo2', 'go', '{\"go\":$goOld}', 'Old link', 0)");
$pdo->exec("UPDATE qr_issued SET short_code_id = " . (int) $pdo->lastInsertId() . " WHERE id = $goOld");
$pdo->exec("INSERT INTO short_codes (code, kind, target, owner_user_id, dynamic) VALUES ('mlink2', 'url', 'https://example.com/m', 20, 0)");
$mlink = (int) $pdo->lastInsertId();

// ---- (3) the migration: every code dynamic, safe twice, nothing else changes ------------------------------------------------
$sqlFile = "$root/app/migrations/2027-01-02-go-codes-dynamic.sql";
$sqlText = is_file($sqlFile) ? (string) file_get_contents($sqlFile) : '';
if ($sqlText === '') foreach (glob(__DIR__ . '/../../releases/handover/go-codes-dynamic*.zip') ?: [] as $zf) {   // the release check's tree keeps no app/migrations/ (layover.py): read it from the handover zip
    $za = new ZipArchive(); if ($za->open($zf) === true) { $sqlText = (string) $za->getFromName('app/migrations/2027-01-02-go-codes-dynamic.sql'); $za->close(); } if ($sqlText !== '') break; }
if ($sqlText === '' && is_file($h = __DIR__ . '/2027-01-02-go-codes-dynamic.sql')) $sqlText = (string) file_get_contents($h);   // release-send runs on main with the zip moved aside and lays over only tools/<area>-tests/: its copy beside this test (the zip's bytes)
$sql = preg_replace('/^--.*$/m', '', $sqlText);
$ok($sqlText !== '', 'the migration is in the zip');
$ok(!preg_match('/\b(DELIMITER|PROCEDURE|ALTER|DROP|DELETE|CREATE)\b/i', $sql), 'the migration is one UPDATE: no DELIMITER, procedure, ALTER or delete (R34)');
$pdo->exec("INSERT INTO short_codes (code, kind, target, target_key, dynamic) VALUES ('slug22', 'page', '/listing/view.php?id=8807&slug=x', '" . sha1('/listing/view.php?id=8807&slug=x') . "', 0), ('lmk222', 'page', '/place/landmark.php?id=924', NULL, 0), ('rec222', 'page', '/place/recreation.php?id=31', NULL, 0), ('abt222', 'page', '/about.php', NULL, 0)");
$before = $pdo->query('SELECT code, kind, target, target_key, title, active FROM short_codes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
foreach ([1, 2] as $run) foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) $pdo->exec($q);
$ok((int) $pdo->query('SELECT COUNT(*) FROM short_codes WHERE dynamic = 0')->fetchColumn() === 0, 'after the migration (run twice) every code is dynamic');
$ok($pdo->query('SELECT code, kind, target, target_key, title, active FROM short_codes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $before, 'the migration changes no code\'s letters, destination, key, title or state');
$pl = $pdo->query("SELECT code, payload FROM short_codes WHERE kind = 'page'")->fetchAll(PDO::FETCH_KEY_PAIR);
$ok(json_decode((string) $pl['596fw5'], true) === ['rec' => 'listing', 'id' => 8807] && json_decode((string) $pl['lmk222'], true) === ['rec' => 'landmark', 'id' => 924] && json_decode((string) $pl['rec222'], true) === ['rec' => 'recreation', 'id' => 31], 'the migration gives each record page\'s code its record (596fw5: listing 8807)');
$ok($pl['slug22'] === null && $pl['abt222'] === null, 'a code for an address with more on it, or a page that isn\'t a record\'s, is left for the code to read (no payload)');
$ok(ShortCodes::resolve($pdo, 'slug22')['to'] === '/listing/view.php?id=8807' && ShortCodes::resolve($pdo, 'abt222')['to'] === '/about.php', 'and both still open as they should');
$pdo->exec("DELETE FROM short_codes WHERE code IN ('slug22', 'lmk222', 'rec222', 'abt222')");

// ---- (4) page codes resolve from their record -------------------------------------------------------------------------------
$h = ShortCodes::resolve($pdo, '596fw5');
$ok($h && $h['to'] === '/listing/view.php?id=8807', '596fw5 (made before the release, no payload) opens listing 8807\'s page, from its record');
$ok(ShortCodes::recordOf('/listing/view.php?id=8807&slug=joes-diner') === ['listing', 8807], 'a slug on the address doesn\'t change the record');
$ok(ShortCodes::recordOf('/listing/view.php?id=abc') === null && ShortCodes::recordOf('/about.php') === null, 'a page that isn\'t a record\'s is left as it is');
$ok(ShortCodes::forPage($pdo, 'https://traversence.com/listing/view.php?id=8807&slug=joes-diner') === 'https://trvgo.us/596fw5', 'Share on listing 8807 (with a slug) hands out 596fw5, the one code for the record');
$u = ShortCodes::forPage($pdo, '/place/landmark.php?id=924849');
$lm = $pdo->query("SELECT * FROM short_codes WHERE target = '/place/landmark.php?id=924849'")->fetch(PDO::FETCH_ASSOC);
$ok($u !== '' && (int) $lm['dynamic'] === 1 && json_decode((string) $lm['payload'], true) === ['rec' => 'landmark', 'id' => 924849], 'a new page code is dynamic and keeps its record (landmark 924849)');
// the listing's address changes (a future slug path, or any new route): one place in code, and every code follows
$pdo->exec("UPDATE short_codes SET target = '/old-route/8807' WHERE code = '596fw5'");   // even a stale stored path
$ok(ShortCodes::resolve($pdo, '596fw5')['to'] === '/listing/view.php?id=8807', 'a stale stored path on 596fw5 still opens the record\'s current page (record first)');
$pdo->exec("UPDATE short_codes SET payload = '{\"rec\":\"listing\",\"id\":8807}' WHERE code = '596fw5'");
$ok(ShortCodes::resolve($pdo, '596fw5')['to'] === '/listing/view.php?id=8807', 'with its record in the payload, 596fw5 opens listing 8807');
$pdo->exec("UPDATE short_codes SET target = '/listing/view.php?id=8807', payload = NULL WHERE code = '596fw5'");
$ok(ShortCodes::resolve($pdo, '596fw5')['to'] === '/listing/view.php?id=8807', 'a code still without its record (before the migration runs) reads it from its address');
$pdo->exec("UPDATE short_codes SET payload = '{\"rec\":\"listing\",\"id\":8807}' WHERE code = '596fw5'");   // as after the migration

// ---- (2) our team: repoint any page or link code, with Undo; a page repoint moves its Share key -----------------------------
$id596 = (int) $pdo->query("SELECT id FROM short_codes WHERE code = '596fw5'")->fetchColumn();
$ok(str_contains($throws(fn () => ShortCodes::staffRepoint($pdo, 7, $id596, 'https://example.com/x')), 'page on our site'), 'a page\'s code takes only a page on our site');
$old = ShortCodes::staffRepoint($pdo, 7, $id596, 'https://traversence.com/listing/view.php?id=55');
$r = $pdo->query("SELECT * FROM short_codes WHERE id = $id596")->fetch(PDO::FETCH_ASSOC);
$ok($old === '/listing/view.php?id=8807' && ShortCodes::resolve($pdo, '596fw5')['to'] === '/listing/view.php?id=55', 'staff repoint: 596fw5 opens listing 55 now');
$ok($r['target_key'] === sha1('/listing/view.php?id=55'), 'the Share key moved with it (listing 55\'s Share now hands out 596fw5)');
$new8807 = ShortCodes::forPage($pdo, '/listing/view.php?id=8807');
$ok($new8807 !== '' && $new8807 !== 'https://trvgo.us/596fw5', 'listing 8807\'s Share no longer hands out the repointed code');
$ok(ShortCodes::staffUndo($pdo, 7, $id596) === '/listing/view.php?id=8807' && ShortCodes::resolve($pdo, '596fw5')['to'] === '/listing/view.php?id=8807', 'Undo: 596fw5 opens listing 8807 again');
$r = $pdo->query("SELECT * FROM short_codes WHERE id = $id596")->fetch(PDO::FETCH_ASSOC);
$ok($r['target_key'] === null && ShortCodes::history($r) === [], 'after Undo the key is left off (8807\'s newer code holds it) and the history is empty');
$ok(str_contains($throws(fn () => ShortCodes::staffUndo($pdo, 7, $id596)), 'Nothing to undo'), 'a second Undo says there\'s nothing to undo');
ShortCodes::staffRepoint($pdo, 7, $id596, '/about.php');
$ok(ShortCodes::resolve($pdo, '596fw5')['to'] === '/about.php', 'a page code repointed to a page that isn\'t a record\'s opens that page (no stale record)');
ShortCodes::staffUndo($pdo, 7, $id596);
ShortCodes::staffRepoint($pdo, 7, $mlink, 'https://example.com/staff');
$ok(ShortCodes::resolve($pdo, 'mlink2')['to'] === 'https://example.com/staff', 'staff repoint of a member\'s link');
$ok(ShortCodes::staffUndo($pdo, 7, $mlink) === 'https://example.com/m', 'and Undo puts the member\'s link back');
$goRow = (int) $pdo->query("SELECT id FROM short_codes WHERE code = 'oldgo2'")->fetchColumn();
$ok(str_contains($throws(fn () => ShortCodes::staffRepoint($pdo, 7, $goRow, 'https://example.com/y')), 'on its order'), 'a GO Code is changed on its order (Fix), never here');

// ---- (2) owners: the paid gate ----------------------------------------------------------------------------------------------
$ok(!ShortCodes::canRoute($pdo, 20, ShortCodes::resolve($pdo, 'mlink2')['row']), 'a member without the QR plan: their link is locked');
$ok(str_contains($throws(fn () => ShortCodes::update($pdo, 20, $mlink, ['target' => 'https://example.com/n'])), 'opens with the QR plan'), 'and changing it says the QR plan opens it, still working');
$ok(ShortCodes::resolve($pdo, 'mlink2')['to'] === 'https://example.com/m', 'locked, it keeps working where it points');
$ok(!ShortCodes::canRoute($pdo, 20, ShortCodes::resolve($pdo, '596fw5')['row']), 'no owner can repoint a shared page\'s code');

$mem = ['uid' => 20, 'guest' => ''];
$list = QrIssue::listFor($pdo, $mem);
$ok(count($list) === 1 && !$list[0]['can_fix'] && str_contains($list[0]['edit_lock'], 'QR plan'), 'Manage GO Codes: a bought code without the plan is locked, greyed with its reason');
$ok(str_contains($throws(fn () => QrIssue::fix($pdo, $mem, $goOld, ['url' => 'https://example.com/new'])), 'Our team can correct it any time'), 'fixing it without the plan is refused, with the way forward');
$pdo->exec("INSERT INTO member_plans VALUES (21, 'qr', 'trial', 'promotional')");
$pdo->exec("INSERT INTO qr_issued (user_id, type, fields, content, title, status) VALUES (21, 'link', '{\"url\":\"https://example.com/a\"}', 'https://example.com/a', 'Plan link', 'paid')");
$goPlan = (int) $pdo->lastInsertId();
$code = QrIssue::issueShort($pdo, $goPlan);
$sc = $pdo->query("SELECT * FROM short_codes WHERE code = " . $pdo->quote($code))->fetch(PDO::FETCH_ASSOC);
$ok((int) $sc['dynamic'] === 1, 'a new GO Code is issued dynamic');
$pm = ['uid' => 21, 'guest' => ''];
$list = QrIssue::listFor($pdo, $pm);
$ok($list[0]['can_fix'] && $list[0]['edit_lock'] === '', 'with the QR plan, its pencil is open');
$b4 = QrIssue::fix($pdo, $pm, $goPlan, ['url' => 'https://example.com/b'], 'Plan link');
$ok($b4['f'] === ['url' => 'https://example.com/a'], 'the owner\'s change returns what it held, for Undo');
$q = $pdo->query("SELECT content FROM qr_issued WHERE id = $goPlan")->fetchColumn();
$ok($q === 'https://example.com/b' && QrIssue::qrData($pdo, $pdo->query("SELECT * FROM qr_issued WHERE id = $goPlan")->fetch(PDO::FETCH_ASSOC)) === 'https://trvgo.us/' . $code . '?src=qr', 'it does the new thing; its QR still holds the same trvgo.us address');
QrIssue::fix($pdo, $pm, $goPlan, $b4['f'], $b4['title']);
$ok($pdo->query("SELECT content FROM qr_issued WHERE id = $goPlan")->fetchColumn() === 'https://example.com/a', 'Undo (the same fix with what it held) puts it back');
$pdo->exec("INSERT INTO qr_issued (user_id, type, fields, content, title, status) VALUES (21, 'wifi', '{\"ssid\":\"Home\"}', 'WIFI:S:Home;;', 'Wifi', 'paid')");
$wifi = (int) $pdo->lastInsertId();
$ok(QrIssue::issueShort($pdo, $wifi) === '' && str_contains($throws(fn () => QrIssue::fix($pdo, $pm, $wifi, ['ssid' => 'Other'])), 'Wi-Fi'), 'Wi-Fi: no trvgo.us code, and it can\'t be changed once printed, even with the plan');
QrIssue::pause($pdo, $goPlan, true);
$ok(str_contains($throws(fn () => QrIssue::fix($pdo, $pm, $goPlan, ['url' => 'https://example.com/c'])), 'paused'), 'a code our team paused (a dispute) can\'t be changed by its owner');
QrIssue::pause($pdo, $goPlan, false);
QrIssue::revoke($pdo, $goPlan, 'refunded');
$ok(str_contains($throws(fn () => QrIssue::fix($pdo, $pm, $goPlan, ['url' => 'https://example.com/c'])), 'isn\'t here'), 'a refunded code is switched off beyond its owner\'s reach: no change');
$ok(ShortCodes::resolve($pdo, $code) === null, 'and it stays off');
$ok(str_contains($throws(fn () => QrIssue::fix($pdo, ['uid' => 0, 'guest' => 'g'], $goPlan, ['url' => 'https://example.com/c'])), ''), 'a guest can\'t reach another\'s code');
$pdo->exec("INSERT INTO qr_issued (user_id, guest_key, type, fields, content, title, status) VALUES (NULL, 'gk', 'link', '{\"url\":\"https://example.com/g\"}', 'https://example.com/g', 'Guest', 'paid')");
$gid = (int) $pdo->lastInsertId();
$ok(str_contains($throws(fn () => QrIssue::fix($pdo, ['uid' => 0, 'guest' => 'gk'], $gid, ['url' => 'https://example.com/h'])), 'needs an account'), 'a guest\'s own code: only our team changes it (no account, no paid gate)');
$ok(str_contains(QrIssue::lockedWhy($pdo, ['uid' => 0, 'guest' => 'listing:56', 'listing' => 56, 'by' => 20], ['type' => 'link', 'status' => 'paid']), 'Core plan'), 'a business on the free plan: locked, the Core plan opens it');
$ok(QrIssue::lockedWhy($pdo, ['uid' => 0, 'guest' => 'listing:55', 'listing' => 55, 'by' => 20], ['type' => 'link', 'status' => 'paid']) === '', 'a business on Core: open');

// ---- the router: trvgo.us/596fw5 opens listing 8807 --------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/gcd-' . getmypid();
@mkdir($tmp, 0777, true);
$port = 19000 + getmypid() % 1000;
$env = ['DB_HOST' => $dsnP['host'] ?? '127.0.0.1', 'DB_PORT' => $dsnP['port'] ?? '3306', 'DB_DATABASE' => $dsnP['dbname'] ?? '', 'DB_USERNAME' => getenv('TV_TEST_USER') ?: '', 'DB_PASSWORD' => getenv('TV_TEST_PASS') ?: '',
        'SITE_BASE' => 'https://traversence.com', 'TRVGO_BASE' => 'https://trvgo.us', 'SITE_HOSTS' => 'traversence.com,www.traversence.com', 'PATH' => getenv('PATH')];
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/trvgo", "$root/trvgo/index.php"], [1 => ['file', "$tmp/srv.log", 'a'], 2 => ['file', "$tmp/srv.log", 'a']], $pp, null, $env);
usleep(700000);
$get = function (string $path) use ($port): array {
    $c = stream_context_create(['http' => ['follow_location' => 0, 'ignore_errors' => true, 'header' => "User-Agent: Mozilla/5.0 (iPhone)\r\n"]]);
    @file_get_contents("http://127.0.0.1:$port/" . ltrim($path, '/'), false, $c);
    $hs = $http_response_header ?? []; $code = (int) (preg_match('/ (\d{3})/', $hs[0] ?? '', $m) ? $m[1] : 0); $loc = '';
    foreach ($hs as $hh) if (stripos($hh, 'Location:') === 0) $loc = trim(substr($hh, 9));
    return [$code, $loc];
};
[$c1, $l1] = $get('/596fw5?src=test');
$ok($c1 === 302 && str_starts_with($l1, 'https://traversence.com/listing/view.php?id=8807'), 'router: trvgo.us/596fw5 opens https://traversence.com/listing/view.php?id=8807 (got ' . $c1 . ' ' . $l1 . ')');
$pdo->exec("UPDATE short_codes SET target = '/somewhere-old' WHERE code = '596fw5'");
[$c2, $l2] = $get('/596fw5?src=test');
$ok($c2 === 302 && str_starts_with($l2, 'https://traversence.com/listing/view.php?id=8807'), 'router: with its stored address out of date, 596fw5 still opens listing 8807 (record resolution)');
$pdo->exec("UPDATE short_codes SET target = '/listing/view.php?id=8807' WHERE code = '596fw5'");
proc_terminate($srv); proc_close($srv);

// ---- the words (R16): FAQ entries reworded, anchors kept --------------------------------------------------------------------
$faq = "$root/app/ui/faq/080-go-codes-and-short-links";
$f60 = (string) @file_get_contents("$faq/0060-what-s-a-dynamic-go-code.md");
$ok(str_starts_with($f60, "### What's a Dynamic GO Code?\n") && str_contains($f60, 'Every GO Code except Wi-Fi is dynamic'), 'FAQ 0060 keeps its title (anchor) and says every code but Wi-Fi is dynamic');
$f20 = (string) @file_get_contents("$faq/0020-what-do-go-codes-cost.md");
$ok(str_starts_with($f20, "### What do GO Codes cost?\n") && str_contains($f20, '#what-s-a-dynamic-go-code') && str_contains($f20, '$4.95'), 'FAQ 0020 keeps its title, price, and links to the dynamic entry');
$f80 = (string) @file_get_contents("$faq/0080-why-does-my-go-code-go-through-trvgo-us.md");
$ok(str_starts_with($f80, "### Why does my GO Code go through trvgo.us?\n") && str_contains($f80, 'follows that page'), 'FAQ 0080 keeps its title and says a page\'s code follows the page');

echo "\n$n checks, $fail failed\n";
exit($fail ? 1 : 0);
