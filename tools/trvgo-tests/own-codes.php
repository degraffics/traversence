<?php
// tools/trvgo-tests/own-codes.php <root> — support #322 C2: Traversence's own GO Codes (app/lib/OwnCodes.php) and the
// admin's Market → GO Codes tool (app/admin/tools.php 'market/codes'). <root> holds app/ (the live mirror with the zip
// laid over). The table is an SQLite stand-in for short_codes and short_scans: what's checked is OwnCodes' own rules.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (!is_file("$root/app/lib/OwnCodes.php")) { fwrite(STDERR, "usage: own-codes.php <root with app/lib/OwnCodes.php>\n"); exit(2); }
require "$root/app/lib/OwnCodes.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE short_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, kind TEXT, target TEXT DEFAULT '', target_key TEXT, payload TEXT, title TEXT DEFAULT '', style TEXT,
            owner_user_id INTEGER, entity_id INTEGER, dynamic INTEGER DEFAULT 0, active INTEGER DEFAULT 1, off_reason TEXT DEFAULT '', scans INTEGER DEFAULT 0, last_scan_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE short_scans (code_id INTEGER, day TEXT, device TEXT, n INTEGER, PRIMARY KEY (code_id, day, device))");
putenv('SITE_HOSTS=traversence.com,www.traversence.com');

// made: always dynamic, no owner, the system flag, a site page only
$c = OwnCodes::create($pdo, 7, 'https://traversence.com/claim.php?src=card', 'Business card, Jan 2027', 'brand_round');
$row = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $c['id'])->fetch(PDO::FETCH_ASSOC);
$ok(preg_match('/^[' . ShortCodes::ALPHA . ']{' . ShortCodes::LEN . '}$/', $c['code']) === 1, 'a fresh code in ShortCodes\' alphabet');
$ok($row['kind'] === 'url' && (int) $row['dynamic'] === 1, 'always dynamic (kind url, dynamic 1)');
$ok($row['owner_user_id'] === null && $row['entity_id'] === null, 'no person or listing owns it');
$ok(OwnCodes::is($row), 'it carries the system owner (payload system: traversence)');
$ok($row['target'] === '/claim.php?src=card', 'it opens a site path, the host dropped');
$ok((json_decode($row['style'], true)['round'] ?? false) === true && json_decode($row['style'], true)['dark'] === '#3E2B1F', 'the look chosen is drawn (brown, round)');
$ok(!$pdo->query("SELECT COUNT(*) FROM short_codes WHERE kind = 'go'")->fetchColumn(), 'no GO Code row, no cart, no order: only the short code');
$ok(stripos($throws(fn () => OwnCodes::create($pdo, 7, '/admin/tools.php', 'x')), 'traversence.com') !== false, 'an admin page is refused (NO_SHARE kept)');
$ok($throws(fn () => OwnCodes::create($pdo, 7, '/api/qr.php', 'x')) !== '', 'the API is refused');
$ok($throws(fn () => OwnCodes::create($pdo, 7, 'https://example.com/', 'x')) !== '', 'another site is refused');
$ok($throws(fn () => OwnCodes::create($pdo, 7, '/claim.php', '  ')) !== '', 'a title is needed');

// repoint, Undo, off and on
$old = OwnCodes::repoint($pdo, 9, $c['id'], '/listing/new.php');
$ok($old === '/claim.php?src=card' && OwnCodes::get($pdo, $c['id'])['target'] === '/listing/new.php', 'repointed: it opens the new page, the old one returned');
$ok(count(OwnCodes::history(OwnCodes::get($pdo, $c['id']))) === 1, 'the old destination is kept for Undo');
$ok($throws(fn () => OwnCodes::repoint($pdo, 9, $c['id'], '/listing/new.php')) !== '', 'repointing to where it already goes is told');
$ok($throws(fn () => OwnCodes::repoint($pdo, 9, $c['id'], '/admin/')) !== '', 'repointing to an admin page is refused');
$ok(OwnCodes::undo($pdo, 9, $c['id']) === '/claim.php?src=card' && OwnCodes::get($pdo, $c['id'])['target'] === '/claim.php?src=card', 'Undo puts the last destination back');
$ok($throws(fn () => OwnCodes::undo($pdo, 9, $c['id'])) !== '', 'nothing more to undo is told');
OwnCodes::setActive($pdo, 9, $c['id'], false);
$ok(ShortCodes::resolve($pdo, $c['code']) === null, 'switched off: scanning finds nothing active');
OwnCodes::setActive($pdo, 9, $c['id'], true);
$hit = ShortCodes::resolve($pdo, $c['code']);
$ok($hit !== null && $hit['to'] === '/claim.php?src=card', 'switched on: the router sends scans to its page again');

// only ours: a member's code isn't changed here, and ours is in nobody's list
$pdo->exec("INSERT INTO short_codes (code, kind, target, owner_user_id, dynamic) VALUES ('mmmmmm', 'url', 'https://example.com', 7, 1)");
$mid = (int) $pdo->lastInsertId();
$ok($throws(fn () => OwnCodes::repoint($pdo, 9, $mid, '/claim.php')) !== '', 'a member\'s code can\'t be repointed here');
$ok(!OwnCodes::is($pdo->query("SELECT * FROM short_codes WHERE id = $mid")->fetch(PDO::FETCH_ASSOC)), 'a member\'s code isn\'t ours');
$ok((int) $pdo->query('SELECT COUNT(*) FROM short_codes WHERE ' . OwnCodes::where())->fetchColumn() === 1, 'the Ours filter picks ours only');

// scans and print files
$pdo->prepare('INSERT INTO short_scans (code_id, day, device, n) VALUES (?, ?, ?, ?)')->execute([$c['id'], date('Y-m-d'), 'ios', 3]);
$pdo->prepare('INSERT INTO short_scans (code_id, day, device, n) VALUES (?, ?, ?, ?)')->execute([$c['id'], date('Y-m-d', strtotime('-40 days')), 'ios', 5]);
$s = OwnCodes::stats($pdo, $c['id']);
$ok($s['total'] === 3 && ($s['devices']['ios'] ?? 0) === 3 && count($s['days']) === 30, 'scans: the last 30 days, by device');
$f = OwnCodes::files(OwnCodes::get($pdo, $c['id']));
$ok(str_contains($f[0][1], 'format=png&px=2400') && str_ends_with($f[1][1], 'format=svg') && str_contains($f[0][1], 'download=1'), 'print files: PNG 2400 px and a vector SVG (its size picked on tap, 0094)');

// the admin tool: its rules and its acts
if (is_file("$root/app/admin/tools.php")) {
    $src = file_get_contents("$root/app/admin/tools.php");
    $seg = substr($src, strpos($src, "'market/codes' => ["), 9000);
    $ok(str_contains($seg, "'create' => ['label' => 'New GO code of ours', 'rule' =>"), 'create has its own rule (market/codes.create, in Permissions)');
    $ok(str_contains($seg, "'edit' => ['min' => 'staff'") && str_contains($seg, "'act' => function"), 'repoint, Undo and off/on sit behind market/codes.edit');
    $ok(str_contains($seg, "'key' => 'undo'") && str_contains($seg, "'key' => 'repoint'"), 'the drawer offers Repoint and Undo');
}
echo ($fail ? "$fail of $n FAILED" : "$n ok, all passed") . "\n";
exit($fail ? 1 : 0);
