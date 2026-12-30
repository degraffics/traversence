<?php
// tools/claim-tests/c3b-zip.php <root> — support #322 C3b (move 833 items 1 and 2): claim.php's "Who & Where" takes a
// 5-digit ZIP code (ClaimFind::zipPlace through zip_coordinates, R28; an unknown ZIP says so with the way forward, R26),
// "St." and "Saint" are one town, and tv-ask.js's anchored "Fill in … first." notice clears itself on input or submit.
// <root> holds app/ and website/ (the live mirror with the zip laid over). The tables are an SQLite stand-in.
// The rendered check (the notice going, the ZIP line at 390) is tools/claim-tests/c3b-render.mjs.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (is_dir("$root/lib") && !is_dir("$root/app")) $root = dirname($root);   // the release check passes <root>/app
if (!is_file("$root/app/lib/ClaimFind.php")) { fwrite(STDERR, "usage: c3b-zip.php <root with app/lib/ClaimFind.php>\n"); exit(2); }
require "$root/app/lib/ClaimFind.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };

// ---- pure parts
$ok(ClaimFind::isZip('85936') && ClaimFind::isZip(' 85936 ') && ClaimFind::isZip('85936-1234') && ClaimFind::isZip('859361234'), 'isZip: 5 digits, ZIP+4');
$ok(!ClaimFind::isZip('Payson') && !ClaimFind::isZip('8593') && !ClaimFind::isZip('859366') && !ClaimFind::isZip('Saint Johns 85936'), 'isZip: a town, 4 or 6 digits, a town with a ZIP are not');
$ok(ClaimFind::townKey('St. Johns') === 'st johns' && ClaimFind::townKey('Saint Johns') === 'st johns' && ClaimFind::townKey('ST JOHNS') === 'st johns', 'townKey: St., St and Saint are one town');
$ok(ClaimFind::townKey('Stanfield') === 'stanfield' && ClaimFind::townKey('Show Low') === 'show low', 'townKey: a town that only starts with St is left alone');

// ---- over an SQLite stand-in
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($v) => $v === null ? null : (is_string($j = json_decode((string) $v)) ? $j : (string) $v), 1);
$pdo->exec("CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT, status TEXT, entity_type TEXT DEFAULT 'merchant', is_suppressed INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE entity_metadata (entity_id INTEGER, meta_key TEXT, meta_value TEXT)");
$pdo->exec("CREATE TABLE listing_claims (id INTEGER PRIMARY KEY, entity_id INTEGER, user_id INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL)");
$pdo->exec("INSERT INTO zip_coordinates (zip, city, state) VALUES ('85936', 'Saint Johns', 'AZ'), ('85541', 'PAYSON', 'AZ'), ('85541', 'Star Valley', 'AZ'), ('87301', 'Gallup', 'NM'), ('00000', '', '')");
$add = function (int $id, string $name, string $city, string $state) use ($pdo) {
    $pdo->prepare('INSERT INTO entities (id, name, status) VALUES (?, ?, ?)')->execute([$id, $name, 'unclaimed']);
    foreach (['city' => $city, 'state' => $state, 'address' => '', 'category' => 'restaurant'] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata VALUES (?, ?, ?)')->execute([$id, $k, json_encode($v)]);
};
$add(1, 'Lamplighter Cafe', 'St. Johns', 'AZ');
$add(2, "Ruby's Diner", 'Payson', 'AZ');
$add(3, 'Gallup Grill', 'Gallup', 'NM');

$z = ClaimFind::zipPlace($pdo, '85936');
$ok($z === ['zip' => '85936', 'town' => 'Saint Johns', 'state' => 'AZ'], 'zipPlace: 85936 → Saint Johns, AZ (zip_coordinates)');
$ok((ClaimFind::zipPlace($pdo, '85936-0001')['town'] ?? '') === 'Saint Johns', 'zipPlace: ZIP+4 reads its first 5 digits');
$ok((ClaimFind::zipPlace($pdo, '85541') ?? [])['town'] === 'Payson', 'zipPlace: a ZIP held twice takes its first row, a town in capitals shown in ordinary case');
$ok(ClaimFind::zipPlace($pdo, '99999') === null, 'zipPlace: a ZIP we don\'t know → null');
$ok(ClaimFind::zipPlace($pdo, '00000') === null, 'zipPlace: a row with no town → null');
$ok(ClaimFind::zipPlace($pdo, 'Payson') === null, 'zipPlace: a town is not looked up as a ZIP');
$r = ClaimFind::find($pdo, 'Lamplighter Cafe', $z['town'], $z['state']);
$ok(count($r) === 1 && $r[0]['id'] === 1, 'find: the ZIP\'s town "Saint Johns" finds a listing written "St. Johns"');
$ok(count(ClaimFind::find($pdo, 'Lamplighter Cafe', 'St Johns', 'AZ')) === 1, 'find: town and state still work as before');
$ok(ClaimFind::find($pdo, 'Gallup Grill', 'Gallup', 'AZ') === [] && count(ClaimFind::find($pdo, 'Gallup Grill', 'Gallup', 'NM')) === 1, 'find: the ZIP\'s state decides (87301 is NM)');
$ok(count(ClaimFind::find($pdo, "Ruby's Diner", 'Payson', 'AZ')) === 1, 'find: an ordinary town is unchanged');

// ---- the endpoint, the page and the script (as wired, the live shell needs the database)
$api = (string) @file_get_contents("$root/website/listing/api/claim-start.php");
$ok(str_contains($api, 'ClaimFind::isZip($town)') && str_contains($api, 'ClaimFind::zipPlace($pdo, $town)'), 'claim-start: find and suggest resolve a ZIP before searching');
$ok(str_contains($api, "'unknown_zip'") && str_contains($api, 'or type the town and state instead'), 'claim-start: an unknown ZIP says so and offers the way forward (R26)');
$ok(substr_count($api, "'zip' => \$zip") >= 2, 'claim-start: find and suggest send the ZIP\'s town back');
$ok(strpos($api, 'ClaimFind::zipPlace') < strpos($api, "\$_SESSION['tv_claim_gate']"), 'claim-start: the Add form starts from the ZIP\'s town, never the digits');
$page = (string) @file_get_contents("$root/website/claim.php");
$ok(str_contains($page, 'Where · Town, state or ZIP') && !str_contains($page, 'Where · Town or city, state'), 'claim.php: the label reads "Where · Town, state or ZIP"');
$ok(str_contains($page, 'data-zip-place') && str_contains($page, 'aria-describedby="g-place"'), 'claim.php: the ZIP\'s town has its line under Where');
foreach (['id="g-name"', 'id="g-town"', 'id="g-state"', 'Find My Business', 'Not the owner? Suggest a business instead', 'id="cl-found"'] as $kept)
    $ok(str_contains($page, $kept), 'claim.php: Who & Where keeps ' . $kept);
$js = (string) @file_get_contents("$root/website/js/claim-gate.js");
$ok(str_contains($js, '[data-zip-place]') && str_contains($js, "z.zip + ' · ' + z.town"), 'claim-gate.js: shows "85936 · Saint Johns, AZ"');
$ok(str_contains($js, "d.error.code === 'unknown_zip'"), 'claim-gate.js: an unknown ZIP is told and Where is ready to retype');
foreach (["action = 'suggest'", "action = 'find'", 'data-again', "route === 'claimed'", "route === 'none'"] as $kept)
    $ok(str_contains($js, $kept), 'claim-gate.js: keeps ' . $kept);
$ask = (string) @file_get_contents("$root/website/js/tv-ask.js");
$ok(str_contains($ask, 'function clearWith(box, f)') && str_contains($ask, 'clearWith(box, f);'), 'tv-ask.js: the invalid notice is tied to its field');
$ok(str_contains($ask, "f.addEventListener('input', off)") && str_contains($ask, "form.addEventListener('submit', off, true)"), 'tv-ask.js: it clears on input and on its form\'s submit');
$ok(!preg_match('/\b(alert|confirm|prompt)\s*\(/', $js), 'claim-gate.js: no browser dialogs (R24)');
$faq = (string) @file_get_contents("$root/app/ui/faq/030-the-directory-get-local/2720-how-do-i-claim-my-business.md");
$ok(str_starts_with($faq, '### How do I claim my business?') && str_contains($faq, '5-digit ZIP code'), 'FAQ 2720: same heading (anchor kept), says a ZIP works');

echo "\n$n checks, $fail failed\n";
exit($fail ? 1 : 0);
