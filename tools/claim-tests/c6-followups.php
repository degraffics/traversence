<?php
// tools/claim-tests/c6-followups.php <root> — support #322 C6: the CTO's and Release & QA's follow-ups on C5 (move 950, on moves 948 and 949).
//   1. SiteFetcher::publicIp also refuses Teredo (2001::/32), local-use NAT64 (64:ff9b:1::/48) and site-local (fec0::/10).
//   2. ListingExtractor: a JSON-LD ContactPoint, PostalAddress or GeoCoordinates is part of a business, never one itself, so its
//      name ("Customer Service") is never offered as the business's name.
//   3. A claim read has one deadline for the whole read (robots.txt and every redirect included, ClaimSite::READER's
//      deadline_seconds), well under the ~40 s each request's own 5 s allowed; the crawler's other callers keep no deadline.
// <root> holds app/ (the live mirror with the zip laid over). The reader's timing runs against a local PHP server (block_private off
// for that part only: it is on 127.0.0.1), as c5-site.php does.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (is_dir("$root/lib") && !is_dir("$root/app")) $root = dirname($root);   // the release check passes <root>/app
if (!is_file("$root/app/lib/ClaimSite.php")) { fwrite(STDERR, "usage: c6-followups.php <root with app/lib/ClaimSite.php>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/c6-' . bin2hex(random_bytes(4));
@mkdir($tmp . '/www', 0700, true);
putenv('TV_TEST=1');
putenv('STAGING=0');   // never held as staging, never through a proxy (as c5-site.php)
foreach (['http_proxy', 'https_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY'] as $pv) putenv($pv);
putenv('no_proxy=127.0.0.1,localhost'); putenv('NO_PROXY=127.0.0.1,localhost');
require_once "$root/app/lib/AccountBoundary.php";
AccountBoundary::$home = $tmp . '/home';
require "$root/app/lib/ClaimSite.php";
require_once "$root/app/lib/crawler/SiteFetcher.php";
require_once "$root/app/lib/crawler/ListingExtractor.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what, $why = null) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . (!$c && $why !== null ? '  [' . mb_substr(json_encode($why, JSON_UNESCAPED_SLASHES), 0, 300) . ']' : '') . "\n"; if (!$c) $fail++; };

// ---- 1. publicIp: the three ranges, and the public addresses beside them still public
foreach (['2001:0:4136:e378:8000:63bf:3fff:fdd2' => 'Teredo', '2001::1' => 'Teredo', '2001:0:ffff::1' => 'Teredo',
          '64:ff9b:1::808:808' => 'local-use NAT64', '64:ff9b:1:ffff::1' => 'local-use NAT64',
          'fec0::1' => 'site-local', 'feff:ffff::1' => 'site-local'] as $ip => $what) $ok(!SiteFetcher::publicIp($ip), "publicIp: $ip ($what) is refused");
foreach (['2001:4860:4860::8888', '2001:1::1', '2606:4700::1111', '64:ff9b::808:808', '8.8.8.8'] as $ip) $ok(SiteFetcher::publicIp($ip), "publicIp: $ip is still public");

// ---- 2. the extractor: a contact point, an address or a map point is never the business
$page = '<html><head><title>Ruby\'s Diner | St. Johns AZ</title><meta property="og:site_name" content="Ruby\'s Diner">'
    . '<script type="application/ld+json">{"@context":"https://schema.org","@graph":['
    . '{"@type":"ContactPoint","name":"Customer Service","telephone":"(928) 555-0199","contactType":"customer service"},'
    . '{"@type":"PostalAddress","name":"Mailing Address","telephone":"(928) 555-0198","streetAddress":"PO Box 9","addressLocality":"St. Johns","addressRegion":"AZ"},'
    . '{"@type":"GeoCoordinates","name":"Map Pin","address":"123 N. Main St., St. Johns, AZ","latitude":34.5058,"longitude":-109.3609}'
    . ']}</script></head><body><h1>Ruby\'s Diner</h1><p>123 N. Main St., St. Johns, AZ 85936</p><a href="tel:9285550142">Call</a></body></html>';
$cands = ListingExtractor::extract([['url' => 'https://rubysdiner.com/', 'status' => 200, 'html' => $page]], 'https://rubysdiner.com/');
$names = array_map(fn ($c) => (string) (is_array($c['name'] ?? null) ? ($c['name']['value'] ?? '') : ($c['name'] ?? '')), $cands);
$ok($cands !== [], 'extractor: the page still gives a candidate (from its title and heading)', $names);
$ok(!array_filter($names, fn ($x) => preg_match('/customer service|mailing address|map pin/i', $x)), 'extractor: no candidate is named after the ContactPoint, PostalAddress or GeoCoordinates node', $names);
$blob = json_encode($cands);
$ok(!str_contains($blob, '555-0199') && !str_contains($blob, '555-0198'), 'extractor: their phones aren\'t taken as the business\'s own JSON-LD phone', $names);
$biz = '<html><head><title>x</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"Restaurant","name":"Ruby\'s Diner","telephone":"(928) 555-0142",'
    . '"address":{"@type":"PostalAddress","streetAddress":"123 N. Main St.","addressLocality":"St. Johns","addressRegion":"AZ","postalCode":"85936"},'
    . '"contactPoint":{"@type":"ContactPoint","name":"Customer Service","telephone":"(928) 555-0199"}}</script></head><body></body></html>';
$cands = ListingExtractor::extract([['url' => 'https://rubysdiner.com/', 'status' => 200, 'html' => $biz]], 'https://rubysdiner.com/');
$f = $cands ? ClaimSite::fields(ClaimSite::pick($cands, 'St. Johns'), 'https://rubysdiner.com/') : [];
$ok(($f['name'] ?? '') === "Ruby's Diner" && ($f['phone'] ?? '') === '928-555-0142' && ($f['town'] ?? '') === 'St. Johns', 'extractor: a Restaurant with a nested PostalAddress and ContactPoint still gives its own name, phone and town (as C5)', $f);

// ---- 3. one deadline for the whole read
$ok(isset(ClaimSite::READER['deadline_seconds']) && ClaimSite::READER['deadline_seconds'] <= 15 && ClaimSite::READER['timeout'] === 5 && ClaimSite::READER['max_hops'] === 3,
    'ClaimSite::READER: a deadline for the whole read, well under ~40 s; each request still 5 s, 3 redirects');
$p = property_exists(SiteFetcher::class, 'deadlineSeconds') ? new ReflectionProperty(SiteFetcher::class, 'deadlineSeconds') : null; if ($p) $p->setAccessible(true);
$ok($p && $p->getValue(new SiteFetcher([])) === null && $p->getValue(new SiteFetcher(ClaimSite::READER)) === (float) (ClaimSite::READER['deadline_seconds'] ?? 0), 'SiteFetcher: the crawler\'s other callers name no deadline and keep none; the claim reader keeps its own');
// a slow site: robots.txt takes 3 s, then every hop 3 s before it redirects (robots plus 4 requests: ~15 s with no deadline)
file_put_contents("$tmp/www/router.php", '<?php $u = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
if ($u === "/robots.txt") { sleep(3); echo "User-agent: *\nAllow: /\n"; return true; }
if (preg_match("#^/drip/(\\d)$#", $u, $m)) { sleep(3); header("Location: /drip/" . ((int) $m[1] + 1), true, 302); return true; }
if ($u === "/quick") { header("Content-Type: text/html"); echo "<html><head><title>Quick</title></head><body>ok</body></html>"; return true; }
http_response_code(404); return true;');
$port = 0; $srv = null;
for ($try = 0; $try < 5 && !$srv; $try++) {
    $port = random_int(20000, 60000);
    $srv = @proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/www/router.php"], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, "$tmp/www");
    for ($w = 0; $w < 40 && $srv; $w++) { $c = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($c) { fclose($c); break; } usleep(100000); }
    if ($w >= 40 && $srv) { proc_terminate($srv); $srv = null; }
}
if (!$srv) { echo "FAIL the local server for the reader's timing didn't start\n"; $fail++; $n++; }
else {
    $base = "http://127.0.0.1:$port";
    $R = ['block_private' => false, 'deadline_seconds' => 7] + array_diff_key(ClaimSite::READER, ['ports' => 1]);
    $F = new SiteFetcher($R);
    $t0 = microtime(true); $r = $F->fetchPages(["$base/drip/0"]); $dt = microtime(true) - $t0;
    $ok(!$r['pages'] && $dt < 8.5, 'reader: robots.txt and every redirect share one 7 s deadline (the read gave up at ' . round($dt, 1) . ' s, not ~15 s)', $r['log'] ?? null);
    $F = new SiteFetcher($R);
    if (method_exists($F, 'startClock')) { $s = new ReflectionMethod($F, 'startClock'); $s->setAccessible(true); $s->invoke($F); }
    $g = new ReflectionMethod($F, 'get'); $g->setAccessible(true);
    $t0 = microtime(true); $res = $g->invoke($F, "$base/drip/0"); $dt = microtime(true) - $t0;
    $ok($dt < 8.5 && (bool) preg_match('/timed? ?out|Timeout/i', (string) $res['error']), 'reader: its error reads as a timeout, so the visitor is told "That site didn\'t answer in time." (' . round($dt, 1) . ' s)', $res['error'] ?? null);
    $t0 = microtime(true); $r = (new SiteFetcher($R))->fetchPages(["$base/quick"]); $dt = microtime(true) - $t0;
    $ok($dt >= 2.5 && count($r['pages']) === 1, 'reader: a quick page after a slow robots.txt is still read within the deadline (' . round($dt, 1) . ' s)', $r['log'] ?? null);
    proc_terminate($srv);
}
@array_map('unlink', glob("$tmp/www/*") ?: []); @rmdir("$tmp/www"); @rmdir($tmp);
echo ($fail ? "$fail of $n FAILED" : "$n ok, all passed") . "\n";
exit($fail ? 1 : 0);
