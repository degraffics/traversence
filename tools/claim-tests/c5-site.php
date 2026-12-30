<?php
// tools/claim-tests/c5-site.php <root> — support #322 C5 (the spec's "Paste Your Website URL"; move 837: both paths, Add and
// claiming a listing): "Fill this in from your website" on /claim.php. The owner types their website; ClaimSite reads that one
// public page with the crawler's own reader (SiteFetcher: robots.txt, our user agent, every hop checked against private
// addresses and pinned to the checked address, 3-5 s, 1.5 MB, 3 redirects, ports 80/443) and parser (ListingExtractor:
// JSON-LD first). Add: fills the empty fields. Claim: a check against the listing (a signal, never a block), joined to the
// claim when the code makes it (details.site), shown to staff on the Claims record. Limited per network and per site.
// <root> holds app/ and website/ (the live mirror with the zip laid over). The tables are an SQLite stand-in; the reader's own
// checks run against a local PHP server (block_private off for that part only: it is on 127.0.0.1). The rendered check is
// tools/claim-tests/c5-render.mjs.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (is_dir("$root/lib") && !is_dir("$root/app")) $root = dirname($root);   // the release check passes <root>/app
if (!is_file("$root/app/lib/ClaimSite.php")) { fwrite(STDERR, "usage: c5-site.php <root with app/lib/ClaimSite.php>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/c5site-' . bin2hex(random_bytes(4));
@mkdir($tmp . '/sess', 0700, true);
@mkdir($tmp . '/www', 0700, true);
session_save_path($tmp . '/sess');
session_start();   // before any output
putenv('TV_TEST=1');
// the reader's own checks run against 127.0.0.1 here: never through a proxy, and never held as staging (Staging::here reads STAGING
// first; a runner's .env or proxy settings must not change what is being tested)
putenv('STAGING=0');
foreach (['http_proxy', 'https_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY'] as $pv) putenv($pv);
putenv('no_proxy=127.0.0.1,localhost'); putenv('NO_PROXY=127.0.0.1,localhost');
require_once "$root/app/lib/AccountBoundary.php";
AccountBoundary::$home = $tmp . '/home';
require "$root/app/lib/ClaimSite.php";
require_once "$root/app/lib/crawler/SiteFetcher.php";
require_once "$root/app/lib/crawler/ListingExtractor.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what, $why = null) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . (!$c && $why !== null ? '  [' . mb_substr(json_encode($why, JSON_UNESCAPED_SLASHES), 0, 300) . ']' : '') . "\n"; if (!$c) $fail++; };
$threw = function (callable $f): string { try { $f(); return ''; } catch (Throwable $x) { return $x->getMessage(); } };

// ---- the address: http(s), a public name, ports 80 and 443, no sign-in pages, never social media
$ok(ClaimSite::url('rubysdiner.com') === 'https://rubysdiner.com/' && ClaimSite::url(' https://www.RubysDiner.com/contact ') === 'https://www.rubysdiner.com/contact', 'url: a bare name becomes https; the path is kept, the host lower-cased');
$ok(ClaimSite::url('http://rubysdiner.com:80/') === 'http://rubysdiner.com:80/' && ClaimSite::url('https://rubysdiner.com:443/') !== '', 'url: ports 80 and 443 are fine');
foreach (['ftp://rubysdiner.com/' => 'http or https', 'file:///etc/passwd' => 'http or https', 'javascript:alert(1)' => '', 'gopher://rubysdiner.com/' => 'http or https',
          'http://127.0.0.1/' => 'public website', 'http://10.0.0.5/' => 'public website', 'http://[::1]/' => 'public website', 'http://localhost/' => 'public website',
          'http://intranet.local/' => 'public website', 'http://metadata.google.internal/' => 'public website', 'http://2130706433/' => '', 'http://0x7f.0.0.1/' => '',
          'https://user:pw@rubysdiner.com/' => 'user name', 'https://rubysdiner.com:8080/' => 'port', 'https://rubysdiner.com:22/' => 'port',
          'https://facebook.com/rubysdiner' => 'Facebook', 'https://www.instagram.com/rubys' => 'Facebook', 'https://rubysdiner.com/wp-admin/' => 'public page',
          'https://rubysdiner.com/login' => 'public page', 'https://rubysdiner.com/menu.pdf' => 'public page', '' => 'Type your website', str_repeat('a', 295) . '.com/x/y/z' => 'too long'] as $u => $word) {
    $m = $threw(fn () => ClaimSite::url($u));
    $ok($m !== '' && ($word === '' || str_contains($m, $word)), 'url: refuses ' . (strlen($u) > 40 ? substr($u, 0, 20) . '…' : ($u === '' ? '(nothing)' : $u)) . ($word !== '' ? ' ("' . $word . '")' : ''));
}

// ---- the reader's address check (SiteFetcher::publicIp): every private, loopback, link-local, CGNAT, mapped or reserved address
foreach (['10.1.2.3', '172.16.0.1', '192.168.1.1', '127.0.0.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '192.0.0.8', '198.18.0.1', '224.0.0.1', '255.255.255.255',
          '::1', '::', '::ffff:127.0.0.1', '::127.0.0.1', 'fec0::1', '2001:db8::1', '100::1', '::ffff:192.168.0.1', '::ffff:10.0.0.1', '64:ff9b::7f00:1', 'not-an-ip', '999.1.1.1', '2002:7f00:1::1', 'fc00::1', 'fd12::1', 'fe80::1', 'ff02::1'] as $ip) $ok(!SiteFetcher::publicIp($ip), "publicIp: $ip is refused");
foreach (['8.8.8.8', '151.101.1.69', '2606:4700::1111', '::ffff:8.8.8.8', '64:ff9b::808:808', '2002:808:808::1'] as $ip) $ok(SiteFetcher::publicIp($ip), "publicIp: $ip is public");
$sf = (string) file_get_contents("$root/app/lib/crawler/SiteFetcher.php");
$ok((bool) preg_match('/for \(\$hop = 0; \$hop <= \$this->maxHops; \$hop\+\+\) \{\s*try \{ \$this->assertPublicHost\(\(string\) parse_url\(\$url, PHP_URL_HOST\)\); \$this->assertPort\(\$url\); \}/', $sf), 'SiteFetcher: every hop (redirects too) is checked for a public address and an allowed port before it is requested (R18)');
$ok(str_contains($sf, 'CURLOPT_RESOLVE, [$h . \':\' . $port . \':\' . $this->pinned[$h]]') && str_contains($sf, "CURLOPT_NOPROXY, '*'"), 'SiteFetcher: the request is pinned to the address that was checked (no second lookup to rebind)');
$ok(str_contains($sf, 'CURLOPT_FOLLOWLOCATION => false') && str_contains($sf, 'CURLPROTO_HTTP | CURLPROTO_HTTPS'), 'SiteFetcher: redirects by hand only, http and https only');
$ok(ClaimSite::READER['max_pages'] === 1 && ClaimSite::READER['timeout'] === 5 && ClaimSite::READER['connect_timeout'] === 3 && ClaimSite::READER['max_hops'] === 3 && ClaimSite::READER['ports'] === [80, 443] && ClaimSite::READER['max_bytes'] === 1_500_000 && !array_key_exists('block_private', ClaimSite::READER),
    'ClaimSite: one page, 5 s (3 s to connect), 3 redirects, ports 80 and 443, 1.5 MB, private addresses refused (block_private left on)');

// ---- the reader against a local server (block_private off for 127.0.0.1 only, as SiteFetcher's own tests do)
$page = '<html><head><title>Ruby\'s Diner | St. Johns AZ</title><meta property="og:site_name" content="Ruby\'s Diner">'
    . '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Restaurant","name":"Ruby\'s Diner","telephone":"(928) 555-0142","email":"hello@rubysdiner.com",'
    . '"address":{"@type":"PostalAddress","streetAddress":"123 N. Main St.","addressLocality":"St. Johns","addressRegion":"AZ","postalCode":"85936"},"openingHours":"Mo-Fr 07:00-14:00"}</script></head>'
    . '<body><h1>Ruby\'s Diner</h1><a href="tel:9285550142">Call</a></body></html>';
file_put_contents("$tmp/www/router.php", '<?php $u = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
if ($u === "/robots.txt") { echo "User-agent: *\nDisallow: /private\n"; return true; }
if ($u === "/slow") { sleep(7); echo "<html>late</html>"; return true; }
if ($u === "/big") { header("Content-Type: text/html"); echo str_repeat("x", 1600000); return true; }
if ($u === "/away") { header("Location: http://169.254.169.254/latest/meta-data/", true, 302); return true; }
if ($u === "/hop") { header("Location: /home", true, 302); return true; }
if ($u === "/no") { http_response_code(403); echo "no"; return true; }
if ($u === "/doc") { header("Content-Type: application/pdf"); echo "%PDF"; return true; }
header("Content-Type: text/html; charset=utf-8"); echo file_get_contents(__DIR__ . "/page.html"); return true;');
file_put_contents("$tmp/www/page.html", $page);
$port = 0; $srv = null;
for ($try = 0; $try < 5 && !$srv; $try++) {
    $port = random_int(20000, 60000);
    $srv = @proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/www/router.php"], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, "$tmp/www");
    for ($w = 0; $w < 40 && $srv; $w++) { $c = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($c) { fclose($c); break; } usleep(100000); }
    if ($w >= 40 && $srv) { proc_terminate($srv); $srv = null; }
}
if (!$srv) { echo "FAIL the local server for the reader's checks didn't start\n"; $fail++; $n++; }
else {
    $base = "http://127.0.0.1:$port";
    $R = ['block_private' => false] + array_diff_key(ClaimSite::READER, ['ports' => 1]);
    // SiteFetcher::fetch needs a name with a dot-suffix, so the local server is read through fetchPages and get() (the same requests)
    $get = function (array $opts, string $url): array { $F = new SiteFetcher($opts); $m = new ReflectionMethod($F, 'get'); $m->setAccessible(true); return $m->invoke($F, $url); };
    $r = (new SiteFetcher($R))->fetchPages(["$base/home"]);
    $ok(count($r['pages']) === 1 && str_contains($r['pages'][0]['html'], 'ld+json'), 'reader: the page is read (its JSON-LD with it)', $r['log'] ?? null);
    $cand = ListingExtractor::extract($r['pages'], "$base/home");
    $f = ClaimSite::fields(ClaimSite::pick($cand, 'Saint Johns'), $r['pages'][0]['url']);
    $ok($f['name'] === "Ruby's Diner" && $f['phone'] === '928-555-0142' && $f['email'] === 'hello@rubysdiner.com' && $f['street'] !== '' && $f['town'] === 'St. Johns' && $f['state'] === 'AZ', 'parse: JSON-LD gives the name, phone, email, street, town and state (the crawler\'s own ListingExtractor)', $f);
    $ok($f['hours'] !== '' && $f['website'] === "$base/home", 'parse: the hours, and the page it was read from', $f);
    $r = (new SiteFetcher($R))->fetchPages(["$base/private/x"]);
    $ok(!$r['pages'] && str_contains(implode("\n", $r['log']), 'Skipped (robots.txt)'), 'reader: a page robots.txt disallows is never read', $r['log'] ?? null);
    $t0 = microtime(true); $g = $get($R, "$base/slow"); $dt = microtime(true) - $t0;
    $ok($g['body'] === '' && $dt < 7.0 && preg_match('/timed? ?out/i', (string) $g['error']), 'reader: a slow site is given up on at 5 s (' . round($dt, 1) . ' s)', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get($R, "$base/big");
    $ok(str_contains((string) $g['error'], 'larger than 1.5 MB'), 'reader: a page over 1.5 MB is cut off, not read', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get($R, "$base/away");
    $ok($g['body'] === '' && $g['error'] === 'redirects off-site', 'reader: a redirect off the site (to the cloud metadata address) is never followed', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get($R, "$base/hop");
    $ok($g['error'] === null && $g['final_url'] === "$base/home" && str_contains($g['body'], 'ld+json'), 'reader: a redirect on the same site is followed', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get(['block_private' => false, 'max_hops' => 0] + $R, "$base/hop");
    $ok($g['error'] === 'too many redirects', 'reader: past its redirects (max_hops), it stops', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get(['block_private' => false] + ClaimSite::READER, "$base/home");
    $ok($g['body'] === '' && str_contains((string) $g['error'], 'Refusing to read port ' . $port), 'reader: a port other than 80 and 443 is refused (ClaimSite\'s ports)', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get($R, "$base/no");
    $ok($g['status'] === 403, 'reader: a site that turns us away answers 403 (SiteFetcher::fetch then holds it for a person, 0164 §1.2; never tried another way)', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $g = $get($R, "$base/doc");
    $ok(stripos($g['type'], 'html') === false && !(new SiteFetcher($R))->fetchPages(["$base/doc"])['pages'], 'reader: a document that isn\'t a page isn\'t read', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    $m = $threw(fn () => (new SiteFetcher(ClaimSite::READER))->fetchPages(["$base/home"]));
    $g = $get(ClaimSite::READER, "$base/home");
    $ok(str_contains($m, 'private or reserved') && str_contains((string) $g['error'], 'private or reserved') && $g['status'] === 0, 'reader: with private addresses refused (as ClaimSite reads), 127.0.0.1 is never requested, on the first hop or any', ['error' => $g['error'] ?? null, 'status' => $g['status'] ?? null, 'type' => $g['type'] ?? null]);
    proc_terminate($srv);
}

// ---- the crawler's parser: every kind of local business in schema.org (Restaurant, Dentist…), never a person or a page
$ld = fn (string $json) => ListingExtractor::extract([['url' => 'https://x.com/', 'html' => '<html><head><script type="application/ld+json">' . $json . '</script></head><body></body></html>']], 'https://x.com/');
$addr = '"address":{"@type":"PostalAddress","streetAddress":"9 Elm St","addressLocality":"Show Low","addressRegion":"AZ","postalCode":"85901"},"telephone":"928-555-0100"';
foreach (['Restaurant', 'Dentist', 'Bakery', 'AutoRepair', 'LocalBusiness', 'HomeAndConstructionBusiness'] as $t) { $c = $ld('{"@type":"' . $t . '","name":"Elm ' . $t . '",' . $addr . '}'); $ok(($c[0]['where']['address'] ?? '') === '9 Elm St' && ($c[0]['actions']['phone'] ?? '') === '928-555-0100', "parse: a schema.org $t's address and phone are read"); }
foreach (['Person', 'WebSite', 'Event'] as $t) { $c = $ld('{"@type":"' . $t . '","name":"Pat",' . $addr . '}'); $ok(($c[0]['where']['address'] ?? '') === '', "parse: a schema.org $t's address isn't taken as the business's"); }

// ---- the check: website domain, name, phone, street, town
$L = ['name' => "Ruby's Diner LLC", 'phone' => '9285550142', 'address' => '123 North Main Street', 'city' => 'St. Johns', 'website' => 'http://www.rubysdiner.com'];
$k = ClaimSite::check(['name' => "Ruby's Diner", 'phone' => '928-555-0142', 'street' => '123 N. Main St.', 'town' => 'St. Johns', 'website' => 'https://rubysdiner.com/'], $L, []);
$ok($k['result'] === 'match' && $k['same'][0] === 'website' && in_array('phone', $k['same'], true) && !$k['differs'], 'check: the same website (www or not), name, phone and street → a match');
$k = ClaimSite::check(['website' => 'https://rubysdiner.com/'], $L, []);
$ok($k['result'] === 'match' && $k['same'] === ['website'], 'check: the listing\'s own website, nothing else read → a match (a hint for staff, never proof)');
$k = ClaimSite::check(['name' => "Ruby's Diner", 'phone' => '480-555-1111', 'website' => 'https://rubysdiner.com/'], $L, []);
$ok($k['result'] === 'differs' && $k['differs'] === ['phone'], 'check: the same website but another phone → differs (a quick check, never a block)');
$k = ClaimSite::check(['name' => 'Lamplighter Cafe', 'website' => 'https://lamplighter.cafe/'], $L, []);
$ok($k['result'] === 'differs' && $k['differs'][0] === 'website' && in_array('name', $k['differs'], true), 'check: another business\'s site → differs');
$k = ClaimSite::check(['name' => "Ruby's Diner", 'website' => 'https://rubysdiner.com/'], ['name' => "Ruby's Diner"] + array_diff_key($L, ['website' => 1]), []);
$ok($k['result'] === 'read', 'check: a listing with no website, only a name in common → nothing to compare (staff look)');
$ok(ClaimSite::check(['name' => 'x'], [], [])['result'] === 'read', 'check: no listing (Add) → nothing to compare');

// ---- pick and fields
$c1 = ['name' => 'Nexus', 'where' => ['city' => 'Show Low'], 'actions' => [], 'when' => []]; $c2 = ['name' => 'Nexus', 'where' => ['city' => 'Saint Johns'], 'actions' => [], 'when' => []];
$ok(ClaimSite::pick([$c1, $c2], 'St. Johns') === $c2 && ClaimSite::pick([$c1, $c2], '') === $c1 && ClaimSite::pick([], 'x') === null, 'pick: a site with several locations → the one in the typed (or the listing\'s) town, else the first');
$f = ClaimSite::fields(['name' => 'Unnamed entry 2', 'where' => ['state' => 'Arizona'], 'actions' => ['email' => 'https://x.com/contact', 'phone' => '928-555-0142'], 'when' => ['hours' => ['<b>Mon</b> 8-5', 'Tue 8-5']]], 'https://x.com/a?utm=1#top');
$ok($f['name'] === '' && $f['state'] === '' && $f['email'] === '' && $f['hours'] === 'Mon 8-5; Tue 8-5' && $f['website'] === 'https://x.com/a', 'fields: no made-up name, a state only as its 2 letters, an email only if it is one, tags stripped, no tracking on the link');

// ---- over an SQLite stand-in: read (stand-in reader), throttle, attach, summary
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($v) => $v === null ? null : (is_string($j = json_decode((string) $v)) ? $j : (string) $v), 1);
$pdo->exec("CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT, status TEXT, owner_user_id INTEGER, plan_tier TEXT, entity_type TEXT DEFAULT 'merchant', is_suppressed INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE entity_metadata (entity_id INTEGER, meta_key TEXT, meta_value TEXT)");
$pdo->exec("CREATE TABLE listing_claims (id INTEGER PRIMARY KEY, entity_id INTEGER, user_id INTEGER, status TEXT, details TEXT, doc_path TEXT DEFAULT '', doc_name TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT)");
$pdo->exec("CREATE TABLE auth_throttle (kind TEXT, key_hash TEXT, fails INTEGER, window_start INTEGER, PRIMARY KEY (kind, key_hash))");
$pdo->exec("INSERT INTO entities (id, name, status) VALUES (7, 'Ruby''s Diner', 'unclaimed'), (8, 'Gallup Grill', 'unclaimed')");
foreach (['city' => 'St. Johns', 'state' => 'AZ', 'phone' => '9285550142', 'address' => '123 North Main Street', 'website' => 'rubysdiner.com'] as $mk => $mv) $pdo->prepare('INSERT INTO entity_metadata VALUES (7, ?, ?)')->execute([$mk, json_encode($mv)]);
$pdo->exec("INSERT INTO users (id, email) VALUES (5, 'owner@rubys.com')");
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$stand = fn (array $pages, string $why = '') => fn (string $url) => [$pages, $why];
$good = $stand([['url' => 'https://rubysdiner.com/', 'status' => 200, 'html' => $page]]);
$r = ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, 'St. Johns', $good);
$ok($r['state'] === 'read' && $r['fields']['name'] === "Ruby's Diner" && $r['fields']['phone'] === '928-555-0142' && $r['check'] === null && $r['why'] === '', 'read (Add): read, with the fields for the form, and no listing check');
$ok(($_SESSION[ClaimSite::KEY]['url'] ?? '') === 'https://rubysdiner.com/' && !isset($_SESSION[ClaimSite::KEY]['html']) && !str_contains(json_encode($_SESSION), 'ld+json'), 'read: kept for this visit as the address and the facts, never the page (0164 §1.3)');
$r = ClaimSite::read($pdo, 'https://www.rubysdiner.com', 'claim', 7, '', $good);
$ok($r['state'] === 'read' && $r['check']['result'] === 'match' && $r['check']['same'][0] === 'website', 'read (a claim): the listing\'s own site → a match');
$r = ClaimSite::read($pdo, 'rubysdiner.com', 'claim', 7, '', $stand([], 'robots'));
$ok($r['state'] === 'failed' && $r['fields'] === [] && $r['why'] === ClaimSite::WHY['robots'], 'read: robots.txt says no → failed, with why (and the page says type it in instead)');
$r = ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, '', $stand([['url' => 'https://rubysdiner.com/', 'status' => 200, 'html' => '<html><body>Hello</body></html>']]));
$ok($r['state'] === 'failed' && $r['why'] === ClaimSite::WHY['nothing'], 'read: a page with nothing of the business on it → failed ("didn\'t find your business\'s details")');
foreach (['timeout', 'blocked', 'held', 'notfound', 'page'] as $w) $ok(ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, '', $stand([], $w))['why'] === ClaimSite::WHY[$w], "read: failed ($w) says so");
$ok(str_contains($threw(fn () => ClaimSite::read($pdo, 'rubysdiner.com', 'claim', 0, '', $good)), 'Pick the listing') && str_contains($threw(fn () => ClaimSite::read($pdo, 'x.com', 'hold', 0, '', $good)), 'adding or claiming'), 'read: a claim needs its listing; only Add and a claim');
// throttle: 10 an hour from one network, 30 a day, 20 an hour for one site
$pdo->exec('DELETE FROM auth_throttle');
$got = []; for ($i = 1; $i <= ClaimSite::PER_HOUR + 1; $i++) $got[] = $threw(fn () => ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, '', $good));
$ok(count(array_filter($got, fn ($m) => $m === '')) === ClaimSite::PER_HOUR && end($got) === ClaimSite::BUSY && str_contains(ClaimSite::BUSY, 'Type your details in instead'), 'throttle: 10 reads an hour from one network, then refused with the way forward (R26)');
$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
$ok($threw(fn () => ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, '', $good)) === '', 'throttle: another network isn\'t held up');
$pdo->exec("UPDATE auth_throttle SET window_start = window_start - 3700 WHERE kind = 'claim_site_hour'");
$pdo->exec("UPDATE auth_throttle SET fails = " . ClaimSite::PER_DAY . " WHERE kind = 'claim_site_day'");
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$ok($threw(fn () => ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, '', $good)) === ClaimSite::BUSY, 'throttle: 30 a day, past the hour');
$pdo->exec('DELETE FROM auth_throttle');
$got = []; for ($i = 1; $i <= ClaimSite::PER_SITE_HOUR + 1; $i++) { $_SERVER['REMOTE_ADDR'] = '203.0.113.' . (100 + intdiv($i, 5)); $got[] = $threw(fn () => ClaimSite::read($pdo, 'www.rubysdiner.com/x', 'add', 0, '', $good)); }
$ok(count(array_filter($got, fn ($m) => $m === '')) === ClaimSite::PER_SITE_HOUR && end($got) === ClaimSite::BUSY, 'throttle: one website is read at most 20 times an hour, from everyone (polite to the site, R38)');
$pdo->exec('DELETE FROM auth_throttle'); $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$ok($threw(fn () => ClaimSite::read($pdo, 'http://127.0.0.1/', 'add', 0, '', $good)) !== '' && $pdo->query("SELECT COUNT(*) FROM auth_throttle")->fetchColumn() == 0, 'read: an address it won\'t read is refused before anything is counted or fetched');

// attach: the read joins the claim the code made (details.site); another listing's read doesn't
ClaimSite::read($pdo, 'rubysdiner.com', 'claim', 7, '', $good);
$pdo->exec("INSERT INTO listing_claims (id, entity_id, user_id, status, details) VALUES (40, 7, 5, 'managed', '{\"role\":\"Owner\"}'), (41, 8, 5, 'managed', '{}')");
$ok(ClaimSite::attach($pdo, ['id' => 41, 'entity_id' => 8], 'claim') === false && ClaimSite::pending() === null, 'attach: a read for another listing doesn\'t join this claim, and is dropped');
ClaimSite::read($pdo, 'rubysdiner.com', 'claim', 7, '', $good);
$ok(ClaimSite::attach($pdo, ['id' => 40, 'entity_id' => 7], 'claim', ['phone' => '9285550142']) === true && ClaimSite::pending() === null, 'attach: the code made the claim → the read joins it, and leaves the session');
$d = json_decode((string) $pdo->query('SELECT details FROM listing_claims WHERE id = 40')->fetchColumn(), true);
$ok(($d['role'] ?? '') === 'Owner' && ($d['site']['url'] ?? '') === 'https://rubysdiner.com/' && ($d['site']['check']['result'] ?? '') === 'match' && ($d['site']['fields']['phone'] ?? '') === '928-555-0142' && !str_contains(json_encode($d), '<html'), 'attach: details.site holds the address, what was read and the check (never the page); the claim\'s other details kept');
$s = ClaimSite::summary(['details' => json_encode($d)]);
$ok(str_starts_with($s, 'Matches the listing · same website') && str_contains($s, 'https://rubysdiner.com/') && str_contains($s, "Read: Business name Ruby's Diner") && str_contains($s, 'not proof'), 'summary (staff): the result, the address, what was read, and that a match is a hint, not proof');
ClaimSite::read($pdo, 'rubysdiner.com', 'add', 0, '', $stand([], 'timeout'));
$pdo->exec("INSERT INTO listing_claims (id, entity_id, user_id, status, details) VALUES (42, 9, 5, 'managed', '{}')");
ClaimSite::attach($pdo, ['id' => 42, 'entity_id' => 9], 'add');
$s = ClaimSite::summary(['details' => (string) $pdo->query('SELECT details FROM listing_claims WHERE id = 42')->fetchColumn()]);
$ok(str_starts_with($s, 'Couldn\'t be read: the link only') && str_contains($s, ClaimSite::WHY['timeout']), 'summary (staff): a failed read says so, with why');
$ok(ClaimSite::summary(['details' => '{}']) === '', 'summary: no website read → no line');
$_SESSION[ClaimSite::KEY] = ['url' => 'https://x.com/', 'expires' => time() - 1, 'mode' => 'add'];
$ok(ClaimSite::pending() === null && !isset($_SESSION[ClaimSite::KEY]), 'pending: past its 75 minutes, the read is forgotten');
$ok(ClaimSite::attach($pdo, null, 'add') === false && ClaimSite::attach($pdo, ['id' => 0], 'add') === false, 'attach: nothing waiting or no claim → nothing done');
$src = (string) file_get_contents("$root/app/lib/ClaimSite.php");
$ok(str_contains($src, "SupportIntake::receive('system', ['id' => 'claim-site-attach'") && !preg_match('/AiClient|Gemini|Anthropic|api\.openai/i', preg_replace('#^//.*$#m', '', $src)), 'ClaimSite: a failed attach opens a ticket (the claim stands); no AI or paid call anywhere (R36: a plain fetch, $0)');

// ---- the endpoint, the page, the script, staff and the FAQ
$cs = (string) file_get_contents("$root/website/listing/api/claim-start.php");
$ok(str_contains($cs, "case 'site_read':") && str_contains($cs, 'ClaimSite::read($pdo, (string) ($body[\'url\'] ?? \'\')') && str_contains($cs, "case 'site_forget':") && str_contains($cs, 'Response::requireCsrf()'), 'claim-start.php: site_read and site_forget, behind the page\'s form token');
$ok(str_contains($cs, "ClaimSite::attach(\$pdo, \$out['claim']"), 'claim-start.php: the guest confirm joins the read to the claim');
$api = (string) file_get_contents("$root/website/listing/api/claim.php");
$ok(substr_count($api, 'ClaimSite::attach($pdo, $c, ') === 2, 'listing/api/claim.php: signed-in confirm and add_confirm join it too');
$cl = (string) file_get_contents("$root/website/claim.php");
$ok(substr_count($cl, '$siteBox(') === 3 && str_contains($cl, "\$siteBox('add', 0, 'cs-add')") && str_contains($cl, "\$siteBox('claim', (int) \$biz['id'], 'cs-claim')") && str_contains($cl, "\$siteBox('claim', (int) \$biz['id'], 'cs-start')"), 'claim.php: the website box on Add and on both claim paths (signed out and in)');
$ok(!str_contains($cl, 'Fill this in from your website · <i>coming</i></p>' . "\n    <label") && str_contains($cl, 'if (!ClaimSite::reading()) return'), 'claim.php: the greyed "coming" line is gone (shown only where the server has no curl)');
$ok(str_contains($cl, '/js/claim-site.js?v='), 'claim.php: loads js/claim-site.js');
$js = (string) file_get_contents("$root/website/js/claim-site.js");
$ok(!preg_match('/\b(alert|confirm|prompt)\s*\(/', $js), 'claim-site.js: no browser dialogs (R24)');
$ok(str_contains($js, 'tvSafe(body)'), 'claim-site.js: the address goes wrapped past ModSecurity (R32)');
$ok(str_contains($js, 'Read from your website — please double-check.') && str_contains($js, 'We saved the link and you can fill in the basics below.') && str_contains($js, 'Google or Facebook listing'), 'claim-site.js: the spec\'s words: the mark, the fallback, the NAP tip');
$ok(str_contains($js, "if (now !== '' && now.toLowerCase() !== v.toLowerCase()) { kept.push(k); return; }"), 'claim-site.js: never writes over what someone typed');
$ok(str_contains($js, "if (e.key === 'Enter') { e.preventDefault(); read(box); }"), 'claim-site.js: Enter in the box reads the site, never sends the claim form');
$tools = (string) file_get_contents("$root/app/admin/tools.php");
$ok(str_contains($tools, "['Their website', \$siteRead]") && str_contains($tools, 'ClaimSite::summary($c)'), 'tools.php: the Claims record shows Their website and its check (staff only)');
$faq = glob("$root/app/ui/faq/*/2726-can-i-fill-in-my-listing-from-my-website.md");
$ok($faq && str_contains((string) file_get_contents($faq[0]), 'Fill this in from your website') && !str_contains((string) file_get_contents($faq[0]), 'coming'), 'FAQ 2726 (R16): Can I fill in my listing from my website? (live, not "coming")');
$f2440 = glob("$root/app/ui/faq/*/2440-*.md");
$ok($f2440 && str_contains((string) file_get_contents($f2440[0]), '(#can-i-fill-in-my-listing-from-my-website)'), 'FAQ 2440 links the new entry by its anchor');

echo "\n" . ($n - $fail) . " ok, $fail failed\n";
exit($fail ? 1 : 0);
