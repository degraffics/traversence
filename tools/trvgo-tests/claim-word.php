<?php
// claim-onboarding, release C1: trvgo.us/claim (Jason's business card: "Claim Your Listing: trvgo.us/claim").
//   php tools/trvgo-tests/claim-word.php <root>   root: a tree holding app/ and trvgo/ (the release laid over the live mirror)
// 'claim' is a word trvgo.us keeps (ShortCodes::RESERVED) with a page (WORD_PAGES): the router sends it to traversence.com/claim.php
// with the visitor's query (utm, src) and never to a shop or code; 'staging' keeps its "not found"; a shop can't take either name.
declare(strict_types=1);
$root = rtrim($argv[1] ?? (getenv('ROOT') ?: ''), '/');
if ($root === '' || !is_file("$root/app/lib/ShortCodes.php")) { fwrite(STDERR, "usage: claim-word.php <root with app/ and trvgo/>\n"); exit(2); }
require_once "$root/app/lib/ShortCodes.php";
$fail = 0;
function ok(bool $c, string $what): void { global $fail; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; }
$site = 'https://traversence.com';

ok(in_array('claim', ShortCodes::RESERVED, true) && in_array('staging', ShortCodes::RESERVED, true), 'RESERVED keeps claim and staging');
ok(ShortCodes::reserved('claim') && ShortCodes::reserved('CLAIM') && ShortCodes::reserved('/claim/'), 'claim is reserved, any case');
ok(ShortCodes::wordPage('claim', $site) === 'https://traversence.com/claim.php', 'claim opens /claim.php');
ok(ShortCodes::wordPage('Claim', $site . '/') === 'https://traversence.com/claim.php', 'any case, a trailing slash on the site');
ok(ShortCodes::wordPage('claim', $site, 'utm_source=card&src=bc') === 'https://traversence.com/claim.php?utm_source=card&src=bc', 'the query (utm, src) is kept');
ok(ShortCodes::wordPage('claim', $site, '?src=qr') === 'https://traversence.com/claim.php?src=qr', 'a leading ? is not doubled');
ok(ShortCodes::wordPage('claim', $site, 'c=claim&src=qr') === 'https://traversence.com/claim.php?src=qr', "the router's own ?c= is dropped");
ok(ShortCodes::wordPage('staging', $site) === '', 'staging opens nothing (its "not found" stays)');
ok(ShortCodes::wordPage('claim/more', $site) === '', 'claim/<more> is not the card word');
ok(ShortCodes::wordPage('abc234', $site) === '', 'a code is not a word');
foreach (ShortCodes::WORD_PAGES as $w => $p) ok(in_array($w, ShortCodes::RESERVED, true) && str_starts_with($p, '/'), "WORD_PAGES[$w] is reserved and a site path");

// The router: the reserved check, with its page, comes before any code or shop lookup.
$r = (string) file_get_contents("$root/trvgo/index.php");
$at = strpos($r, 'ShortCodes::wordPage(');
ok($at !== false && $at < strpos($r, 'ShortCodes::resolve(') && $at < strpos($r, 'Storefront::looksLikeShop('), 'the router sends a word before codes and shops');
ok((bool) preg_match("/wordPage\\([^;]+;\\s*\\n\\s*if \\(\\\$to !== ''\\) \\{ header\\('Location: ' \\. \\\$to, true, 302\\); exit; \\}/", $r), 'a 302, as codes (0094)');

// A shop can never take a word trvgo.us keeps (Storefront::nameProblem reads ShortCodes::RESERVED).
require_once "$root/app/lib/Storefront.php";
$pdo = new class extends PDO { public function __construct() {} };   // never reached for a reserved name
foreach (['claim', 'staging'] as $w) ok(str_contains(Storefront::nameProblem($pdo, $w, 1), 'kept for Traversence'), "a shop can't be named $w");

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
