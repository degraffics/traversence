<?php
// claim-onboarding: trvgo.us/claim (Jason's business card: "Claim Your Listing: trvgo.us/claim").
//   php tools/trvgo-tests/claim-word.php <root>   root: a tree holding app/ and trvgo/ (the release laid over the live mirror)
// C1 kept 'claim' as a reserved word with a page (WORD_PAGES). C2c (Jason, 2026-12-30 ~16:15 UTC): trvgo.us/claim is just one
// of our own short codes, with a word (OwnCodes::SEEDS, made through OwnCodes::create); the map is gone and the router looks
// our codes up by word (ShortCodes::resolve). 'staging' stays a kept word ("not found"); a shop can take neither name.
// The router's behaviour against a database is in word-codes.php; this is the shape, with no database.
declare(strict_types=1);
$root = rtrim($argv[1] ?? (getenv('ROOT') ?: ''), '/');
if (basename($root) === 'app' && is_dir($root . '/lib')) $root = dirname($root);   // the release check passes <root>/app (donewhen.py)
if ($root === '' || !is_file("$root/app/lib/ShortCodes.php")) { fwrite(STDERR, "usage: claim-word.php <root with app/ and trvgo/>\n"); exit(2); }
require_once "$root/app/lib/OwnCodes.php";
require_once "$root/app/lib/Storefront.php";
$fail = 0;
function ok(bool $c, string $what): void { global $fail; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; }

ok(ShortCodes::RESERVED === ['staging'], 'RESERVED keeps staging only: claim is one of our codes now');
ok(!defined('ShortCodes::WORD_PAGES') && !method_exists('ShortCodes', 'wordPage'), "C1's map of words to pages is gone");
ok(ShortCodes::reserved('staging') && ShortCodes::reserved('/STAGING/') && !ShortCodes::reserved('claim'), 'staging is reserved, any case; claim isn\'t');
ok((OwnCodes::SEEDS['claim'] ?? null) === ['/claim.php', 'Claim a Traversence business listing'], 'the release makes claim: it opens /claim.php, "Claim a Traversence business listing"');
ok(ShortCodes::word('Claim') === 'claim' && ShortCodes::word('spring-fair') === 'spring-fair' && ShortCodes::word('a') === '' && ShortCodes::word('-x-') === '', 'a word: lower-case letters, digits and single hyphens, 3-40');
ok(ShortCodes::codeShape('k7qm2x') && !ShortCodes::codeShape('claim') && !ShortCodes::codeShape('claims'), 'a word never has a made code\'s shape (claims has an i, l and s: not a code)');
ok(ShortCodes::qrData(['code' => 'abc234', 'word' => 'claim']) === 'https://trvgo.us/claim?src=qr' && ShortCodes::address(['code' => 'abc234', 'word' => null]) === 'https://trvgo.us/abc234', 'its GO Code holds trvgo.us/claim?src=qr; a code without a word, its code');

// Bought GO Codes (static or not, 0098 4a) hold ?src=qr too; Wi-Fi (QrIssue::DIRECT) holds the network itself.
$q = (string) file_get_contents("$root/app/lib/QrIssue.php");
ok(str_contains($q, 'return self::shortUrl($code) . \'?src=qr\';') && str_contains($q, "public const DIRECT = ['wifi'];"), 'a bought GO Code holds trvgo.us/<code>?src=qr; Wi-Fi stays direct');

// The router: the word comes through ShortCodes::resolve, before any shop; a switched-off word never opens a shop.
$r = (string) file_get_contents("$root/trvgo/index.php");
ok(!str_contains($r, 'wordPage('), 'the router no longer has a map of words');
ok(strpos($r, 'ShortCodes::resolve(') < strpos($r, 'Storefront::looksLikeShop('), 'codes and word codes are looked up before shops');
ok(str_contains($r, "if (!\$hit && !\$wordRow && Storefront::looksLikeShop(\$raw))"), 'a switched-off word code never falls through to a shop');
ok(str_contains($r, "OwnCodes::seed(\$pdo, \$w)"), 'claim is made the first time it\'s needed (idempotent)');
ok(str_contains($r, "ShortCodes::count(\$pdo, (int) \$row['id'], \$ua, \$src === 'qr')") && str_contains($r, "!in_array(\$src, ['admin', 'test'], true)"), 'a scan (?src=qr) is counted apart from a typed visit; src=admin and src=test never (C2d, move 742)');
ok((bool) preg_match("/if \\(\\\$to\\[0\\] === '\\/'\\) \\\$to = \\\$site \\. \\\$to \\. \\(\\\$query/", $r) && !preg_match('/Location: \' \. \$to \. .*\$query/', $r), 'the visitor\'s query goes on to our own pages only');

// A shop can never take claim or staging (Storefront::nameProblem; claim through OwnCodes::SEEDS even before it's made).
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE short_codes (id INTEGER PRIMARY KEY, code TEXT, word TEXT)");
$pdo->exec("CREATE TABLE storefronts (entity_id INTEGER, slug TEXT)");
foreach (['claim', 'staging'] as $w) ok(str_contains(Storefront::nameProblem($pdo, $w, 1), 'kept for Traversence'), "a shop can't be named $w");

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
