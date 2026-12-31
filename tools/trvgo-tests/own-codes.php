<?php
// tools/trvgo-tests/own-codes.php <root> — support #322 C2: Traversence's own GO Codes (app/lib/OwnCodes.php) and the
// admin's Market → GO Codes tool (app/admin/tools.php 'market/codes'). <root> holds app/ (the live mirror with the zip
// laid over). The table is an SQLite stand-in for short_codes and short_scans: what's checked is OwnCodes' own rules.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (basename($root) === 'app' && is_dir($root . '/lib')) $root = dirname($root);   // the release check passes <root>/app (donewhen.py)
if (!is_file("$root/app/lib/OwnCodes.php")) { fwrite(STDERR, "usage: own-codes.php <root with app/lib/OwnCodes.php>\n"); exit(2); }
require "$root/app/lib/OwnCodes.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE short_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, word TEXT UNIQUE, kind TEXT, target TEXT DEFAULT '', target_key TEXT, payload TEXT, title TEXT DEFAULT '', style TEXT,
            owner_user_id INTEGER, entity_id INTEGER, dynamic INTEGER DEFAULT 0, active INTEGER DEFAULT 1, off_reason TEXT DEFAULT '', scans INTEGER DEFAULT 0, last_scan_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE staff_accounts (user_id INTEGER, status TEXT)");
$pdo->exec("INSERT INTO staff_accounts (user_id, status) VALUES (7, 'active'), (9, 'left')");
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT)");
$pdo->exec("INSERT INTO users (id, email) VALUES (7, 'a@staff.traversence.invalid'), (9, 'b@staff.traversence.invalid'), (20, 'member@example.com')");
$pdo->exec("CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT)");
$pdo->exec("INSERT INTO entities (id, name) VALUES (1234, 'Joe''s Pizza')");
$pdo->exec("CREATE TABLE short_scans (code_id INTEGER, day TEXT, device TEXT, n INTEGER, PRIMARY KEY (code_id, day, device))");
// C2d: the ledger the grants are written to (app/migrations/2026-12-30-own-code-ledger.sql; ledger.php checks it on MySQL)
$pdo->exec("CREATE TABLE own_code_log (id INTEGER PRIMARY KEY AUTOINCREMENT, code_id INTEGER, event TEXT, how TEXT DEFAULT '', user_id INTEGER, entity_id INTEGER, name TEXT DEFAULT '', why TEXT DEFAULT '',
    ends_on TEXT, list_cents INTEGER DEFAULT 0, memo TEXT DEFAULT '', refers INTEGER, detail TEXT, by_uid INTEGER DEFAULT 0, at TEXT)");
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
$ok(stripos($throws(fn () => OwnCodes::create($pdo, 7, '/admin/tools.php', 'x')), 'Admin pages') !== false, 'an admin page is refused (NO_SHARE kept)');
$ok($throws(fn () => OwnCodes::create($pdo, 7, '/api/qr.php', 'x')) !== '', 'the API is refused');
$ok(OwnCodes::target('https://Example.com/sale?x=1#top') === 'https://example.com/sale?x=1#top', 'any web link is taken (Jason, 16:10 UTC), its host normalised');
$ok(OwnCodes::target('example.com/sale') === 'https://example.com/sale', 'a link without https:// gets it');
$ok(OwnCodes::target('https://example.com') === 'https://example.com/', 'a bare host opens its home page');
// the CTO's guards (move 652): each refusal says what to type instead
foreach (['javascript:alert(1)' => 'javascript:', 'data:text/html,hi' => 'data:', 'ftp://example.com/f' => 'ftp:', 'http://127.0.0.1/' => 'an IP address', 'http://[::1]/' => 'an IPv6 address',
          'https://user:pw@example.com/' => 'userinfo', 'https://example.com:8080/' => 'another port', 'http://localhost/x' => 'localhost', 'https://intranet/x' => 'a one-word host',
          "https://example.com/a\r\nSet-Cookie: x" => 'CR LF', 'https://trvgo.us/abc234' => 'trvgo.us', 'https://shop.trvgo.us/x' => 'a trvgo.us subdomain', 'https://bit.ly/x' => 'a denylisted host', 'https://www.bit.ly/x' => 'a denylisted host\'s subdomain',
          'https://example.com/' . str_repeat('a', 2001) => 'over 2,000 characters', 'https://traversence.com/admin/' => 'our admin'] as $bad => $what)
    $ok(($m = $throws(fn () => OwnCodes::target($bad, $pdo))) !== '' && str_ends_with($m, '.'), "refused: $what (a sentence)");
$ok(str_contains($throws(fn () => OwnCodes::target('https://bit.ly/x')), 'bit.ly is on our list'), 'the denylist names the entry');
$ok(OwnCodes::target('https://bücher.example/') === 'https://xn--bcher-kva.example/', 'an international name is kept as punycode');
$ok($throws(fn () => OwnCodes::create($pdo, 7, '/claim.php', '  ')) !== '', 'a title is needed');

// Opens, as typed (Jason's dialog, 2026-12-30): a word code of ours becomes what it opens (C2c: trvgo.us/claim is one, made by
// OwnCodes::seed), a code or storefront and a member's listing are refused with the page to type
$ok(OwnCodes::seed($pdo) === ['claim'], 'the release makes trvgo.us/claim (C2c)');
$ok(OwnCodes::target('trvgo.us/claim', $pdo) === '/claim.php', 'trvgo.us/claim opens /claim.php (what our word code opens)');
$ok(OwnCodes::target('https://trvgo.us/CLAIM?src=card', $pdo) === '/claim.php?src=card', 'https://trvgo.us/claim, any case, keeps its query');
$ok(OwnCodes::target('traversence.com/claim.php') === '/claim.php' && OwnCodes::target('https://www.traversence.com/plans.php') === '/plans.php', 'traversence.com, with or without https://, becomes the site path');
$pdo->exec("INSERT INTO short_codes (code, kind, target, owner_user_id, dynamic) VALUES ('abc234', 'url', '/faq.php', 5, 1)");
$e = $throws(fn () => OwnCodes::target('trvgo.us/abc234', $pdo));
$ok(str_contains($e, 'is a short code') && str_contains($e, 'It opens /faq.php'), 'a trvgo.us code is refused, offering the page it opens');
$e = $throws(fn () => OwnCodes::target('trvgo.us/zz2345', $pdo));
$ok(str_contains($e, 'is a short code') && str_contains($e, 'Type the link'), 'an unknown code is refused, offering a page to type');
$ok(str_contains($throws(fn () => OwnCodes::target('trvgo.us/joes-pizza')), 'storefront'), 'a trvgo.us storefront is refused (no chains)');
$ok($throws(fn () => OwnCodes::target('trvgo.us')) !== '' && $throws(fn () => OwnCodes::target('trvgo.us/staging')) !== '', 'trvgo.us alone and a word with no page are refused');
$ok(OwnCodes::target('/listing/view.php?id=3') === '/listing/view.php?id=3', 'a listing page may be opened (Jason superseded CFO move 625)');
$ok($throws(fn () => OwnCodes::create($pdo, 7, 'trvgo.us/joes-pizza', 'x')) !== '', 'create refuses what Opens refuses');
$chk = OwnCodes::check($pdo, 'trvgo.us/claim');
$ok($chk['ok'] && $chk['say'] === 'Opens https://traversence.com/claim.php', 'the line under Opens shows the page it resolves to');
$chk = OwnCodes::check($pdo, 'trvgo.us/abc234');
$ok(!$chk['ok'] && str_contains($chk['say'], '/faq.php'), 'the line under Opens says why not, with the page to type');
$ok(OwnCodes::check($pdo, 'example.com/sale')['say'] === 'Opens https://example.com/sale', 'an outside link shows as it will open');
$c2 = OwnCodes::create($pdo, 7, 'trvgo.us/claim', 'Business card, Jan 2027 (word)');   // a copy of where claim goes, not a chain
$ok(OwnCodes::get($pdo, $c2['id'])['target'] === '/claim.php', 'made from trvgo.us/claim, it opens /claim.php');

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
$ok((int) $pdo->query('SELECT COUNT(*) FROM short_codes WHERE ' . OwnCodes::where())->fetchColumn() === 3, 'the Ours filter picks ours only (two made here, and claim)');
// CTO move 626: no owner and the system flag aren't enough; its maker ('by') must be a staff login (AccountDeletion nulls owners)
$pdo->exec("INSERT INTO short_codes (code, kind, target, payload, owner_user_id, dynamic) VALUES ('nnnnnn', 'url', '/x.php', '{\"system\":\"traversence\",\"by\":42,\"history\":[]}', NULL, 1)");
$orph = $pdo->query("SELECT * FROM short_codes WHERE code = 'nnnnnn'")->fetch(PDO::FETCH_ASSOC);
$ok(!OwnCodes::is($orph, $pdo) && $throws(fn () => OwnCodes::repoint($pdo, 9, (int) $orph['id'], '/claim.php')) !== '', 'a code whose maker is no staff login isn\'t ours, and isn\'t changed here');
$ok(OwnCodes::is(OwnCodes::get($pdo, $c['id']), $pdo) && OwnCodes::staffMade($pdo, 9), 'ours, made by a staff login, stays ours (a staff login that has left counts)');

// Assign (Jason, 16:10 UTC): a free grant with a reason, recorded, with Undo; once theirs it isn't ours
$a = OwnCodes::create($pdo, 7, 'https://example.com/promo', 'Chamber promo');
$ok($throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], 'member@example.com', ' ')) !== '', 'assigning needs a reason');
$ok($throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], 'nobody@example.com', 'x')) !== '' && $throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], '999', 'x')) !== '', 'an unknown member or listing is told');
$ok($throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], 'a@staff.traversence.invalid', 'x')) !== '', 'a staff login can\'t be given one');
$ok(str_contains($throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], '1234', 'x', 'offer')), 'Offer it for a price'), 'Assign never sells: an offer for a price is its own action, Offer it for a price (C2e; tools/trvgo-tests/offers.php)');
$ok(str_contains($throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], '1234', 'x', 'plan')), 'Core'), 'onto their plan: refused for a business not on Core or higher');
$ok(str_contains($throws(fn () => OwnCodes::assign($pdo, 9, $a['id'], 'member@example.com', 'x', 'plan')), 'QR plan'), 'onto their plan: refused for a member with no QR plan');
$ok(OwnCodes::assign($pdo, 9, $a['id'], '1234', 'Chamber partner, Jan 2027') === "Joe's Pizza (listing #1234)", 'assigned to a business by its listing number');
$ok(OwnCodes::assigned($pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC), $pdo)['how'] === 'grant', 'the record says how (a free grant)');
$row = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC);
$ok((int) $row['entity_id'] === 1234 && (int) $row['dynamic'] === 1 && !OwnCodes::is($row, $pdo), 'theirs now: a dynamic code, no longer ours');
$rec = OwnCodes::assigned($row, $pdo);
$ok($rec && $rec['by'] === 9 && $rec['why'] === 'Chamber partner, Jan 2027' && $rec['at'] !== '', 'the record: who, when, why');
$ok($throws(fn () => OwnCodes::repoint($pdo, 9, $a['id'], '/claim.php')) !== '', 'once theirs, we can\'t repoint it here');
$ok(OwnCodes::unassign($pdo, 9, $a['id']) === "Joe's Pizza (listing #1234)" && OwnCodes::is(OwnCodes::get($pdo, $a['id']), $pdo), 'Undo takes it back: ours again');
$ok(array_column(OwnCodeLedger::rows($pdo, $a['id']), 'event') === ['grant', 'reversal'], 'the assign and its Undo stay in the record (C2d: two ledger rows, never edited)');
$ok($throws(fn () => OwnCodes::unassign($pdo, 9, $a['id'])) !== '', 'nothing to take back is told');
$pdo->exec("CREATE TABLE member_plans (user_id INTEGER, product TEXT, status TEXT)"); $pdo->exec("INSERT INTO member_plans VALUES (20, 'qr', 'active')");
OwnCodes::assign($pdo, 9, $a['id'], 'member@example.com', 'Event host', 'plan');
$ok(OwnCodes::assigned($pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC), $pdo)['how'] === 'plan', 'onto a member\'s QR plan when they have one');
$pdo->exec('UPDATE short_codes SET owner_user_id = 21 WHERE id = ' . $a['id']);   // it moved on (theirs to give)
$ok($throws(fn () => OwnCodes::unassign($pdo, 9, $a['id'])) !== '', 'after it moved on, it isn\'t ours to take back');

// scans and print files
$pdo->prepare('INSERT INTO short_scans (code_id, day, device, n) VALUES (?, ?, ?, ?)')->execute([$c['id'], date('Y-m-d'), 'ios', 3]);
$pdo->prepare('INSERT INTO short_scans (code_id, day, device, n) VALUES (?, ?, ?, ?)')->execute([$c['id'], date('Y-m-d', strtotime('-40 days')), 'ios', 5]);
$s = OwnCodes::stats($pdo, $c['id']);
$ok($s['total'] === 3 && ($s['devices']['ios'] ?? 0) === 3 && count($s['days']) === 30, 'scans: the last 30 days, by device');
$f = OwnCodes::files(OwnCodes::get($pdo, $c['id']));
$ok(str_contains($f[0][1], 'format=png&px=2400') && str_ends_with($f[1][1], 'format=svg') && str_contains($f[0][1], 'download=1'), 'print files: PNG 2400 px and a vector SVG (its size picked on tap, 0094)');

// the admin tool: its rules and its acts
if (is_file("$root/website/js/admin-kit.js")) {
    $js = file_get_contents("$root/website/js/admin-kit.js");
    $ok((bool) preg_match('/NOT_WORDS = \/[^\/]*\blink\b/', $js), 'admin-kit leaves a field named link out of spell check');
    $ok(str_contains($js, "esc(c.go || c.label)") && str_contains($js, "action: 'fieldcheck'"), 'admin-kit: the button takes create.go; a check field asks fieldcheck');
}
if (is_file("$root/website/admin/api.php")) $ok(str_contains(file_get_contents("$root/website/admin/api.php"), "if (\$act === 'fieldcheck')"), 'the admin endpoint answers fieldcheck (read only, behind .create)');
if (is_file("$root/app/admin/sections.php")) $ok(str_contains(file_get_contents("$root/app/admin/sections.php"), "foreach ((array) (\$t['rules'] ?? []) as \$r)"), 'Permissions lists a tool\'s own rules');
if (is_file("$root/app/admin/widgets.php")) $ok(str_contains(file_get_contents("$root/app/admin/widgets.php"), "'go' => (string) (\$t['create']['go'] ?? '')"), 'widgets hand create.go to the page');
if (is_file("$root/app/admin/tools.php")) {
    $src = file_get_contents("$root/app/admin/tools.php");
    $seg = substr($src, strpos($src, "'market/codes' => ["), 24000);   // C2d's ledger and test-visit actions made the section longer
    $ok(str_contains($seg, "'create' => ['label' => 'New GO code of ours', 'go' => 'Make it', 'rule' =>"), 'create has its own rule (market/codes.create), and its button says Make it (R23)');
    $ok(str_contains($seg, "[['link', 'Opens") && !str_contains($seg, "[['to', 'Opens"), 'Opens is named link: no spell check on it (R25, admin-kit NOT_WORDS)');
    $ok(str_contains($seg, "'input', null, null, 'check']") && str_contains($seg, "'check' => function"), 'Opens shows what it resolves to, as typed (create.check)');
    $ok(substr_count($seg, "['link', 'Opens (any link, or a page on traversence.com)'") === 2, 'create\'s and Repoint\'s Opens: any link, named link');
    $ok(str_contains($seg, "'key' => 'assign'") && str_contains($seg, "Access::can('market/codes.assign'") && str_contains($seg, "'rules' => [['assign',"), 'Assign sits behind market/codes.assign, listed in Permissions');
    $ok(str_contains($seg, "'key' => 'unassign'"), 'an assigned code\'s drawer offers Undo');
    $ok(str_contains($seg, "['how', 'How', 'select'"), 'Assign asks how (grant, onto their plan, offer: coming)');
    $ok(str_contains($seg, "'edit' => ['min' => 'staff'") && str_contains($seg, "'act' => function"), 'repoint, Undo and off/on sit behind market/codes.edit');
    $ok(str_contains($seg, "'key' => 'undo'") && str_contains($seg, "'key' => 'repoint'"), 'the drawer offers Repoint and Undo');
    // C2c: the Word, scans and typed apart, the glossary's words
    $ok(str_contains($seg, "['word_code', 'Word (optional)") && str_contains($seg, "'input', null, 'optional', 'check']"), 'C2c: Make it has an optional Word, never spell-checked (word_code), checked as typed');
    $ok(str_contains($seg, "['scans', 'Scans', 'count'], ['typed', 'Typed', 'count']") && str_contains($seg, "OwnCodes::splitTotals("), 'C2c: the list shows Scans and Typed apart');
    $ok(str_contains($seg, "'Last 30 days: scans'") && str_contains($seg, "'Last 30 days: typed'"), 'C2c: the drawer shows scans and typed apart, by device');
    $ok(str_contains($seg, "['title', 'Short code', 'name']") && str_contains($seg, "OwnCodes::seed(\$pdo)"), 'C2c: the words: short code (the address); the list makes the release\'s word codes');
}
if (is_file("$root/app/admin/manifests.php")) $ok(str_contains(file_get_contents("$root/app/admin/manifests.php"), "[['html', 'tv_admin_mod_codes_words'], ['table', 'market/codes']]"), 'C2c: the page\'s glossary sits above the list');
if (is_file("$root/app/admin/manifests.php")) { $sx = file_get_contents("$root/app/admin/manifests.php"); $ok(str_contains($sx, 'function tv_admin_mod_codes_words') && str_contains($sx, "'Short code'") && str_contains($sx, "'GO Code'") && str_contains($sx, "'Plain QR (not counted)', 'A Wi-Fi QR."), 'C2c: the glossary: short code, GO Code, plain QR (Wi-Fi only, 0098 4a)'); }
$ok(str_contains(OwnCodes::files(OwnCodes::get($pdo, $c['id']))[0][0], 'GO Code for print'), 'C2c: the print files are its GO Code');
echo ($fail ? "$fail of $n FAILED" : "$n ok, all passed") . "\n";
exit($fail ? 1 : 0);
