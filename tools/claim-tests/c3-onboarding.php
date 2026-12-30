<?php
// tools/claim-tests/c3-onboarding.php <root> — support #322 C3: claim.php's "Who & Where" first, its routing, and the
// signed-out last step (app/lib/ClaimFind.php, app/lib/ClaimGuest.php, website/listing/api/claim-start.php,
// website/js/claim-gate.js, website/claim.php). <root> holds app/ and website/ (the live mirror with the zip laid over).
// The tables are an SQLite stand-in: what's checked is the normalised matching, the routes, the last step's refusals,
// and that every action the page had before is still on it.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (is_dir("$root/lib") && !is_dir("$root/app")) $root = dirname($root);   // the release check passes <root>/app
if (!is_file("$root/app/lib/ClaimFind.php")) { fwrite(STDERR, "usage: c3-onboarding.php <root with app/lib/ClaimFind.php>\n"); exit(2); }
require "$root/app/lib/ClaimFind.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };

// ---- normalising (the spec: case, punctuation, apostrophes, LLC / Inc / The)
$N = fn ($s) => ClaimFind::normalize($s);
$ok($N("The Ruby's Diner, LLC") === 'rubys diner', 'normalize: The, apostrophe, LLC');
$ok($N('RUBY’S DINER INC.') === 'rubys diner', 'normalize: curly apostrophe, Inc.');
$ok($N('Smith & Sons Co') === 'smith and sons', 'normalize: & and Co');
$ok($N('Nexus Fitness L.L.C.') === 'nexus fitness', 'normalize: L.L.C.');
$ok($N('The Company') === 'company', 'normalize: never empties a real name to nothing');
$ok(ClaimFind::match('rubys diner', 'rubys diner') === 'exact', 'match: exact');
$ok(ClaimFind::match('rubys diner', 'ruby s diner') === 'exact', 'match: spacing only is exact');
$ok(ClaimFind::match('rubys', 'rubys diner') === 'close', 'match: a name inside another is close');
$ok(ClaimFind::match('rubys diner', 'payson hardware') === '', 'match: different names miss');
$ok(ClaimFind::keyWord('rubys diner') === 'rubys', 'keyWord: the longest word');
$ok(ClaimFind::route([]) === 'none', 'route: nothing found → Add');
$ok(ClaimFind::route([['claimed' => false]]) === 'one', 'route: one unclaimed → Claim');
$ok(ClaimFind::route([['claimed' => true]]) === 'claimed', 'route: one held → Request access');
$ok(ClaimFind::route([['claimed' => false], ['claimed' => true]]) === 'many', 'route: several → pick the location');

// ---- find() over an SQLite stand-in
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($v) => $v === null ? null : (is_string($j = json_decode((string) $v)) ? $j : (string) $v), 1);
$pdo->exec("CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT, status TEXT, entity_type TEXT DEFAULT 'merchant', is_suppressed INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE entity_metadata (entity_id INTEGER, meta_key TEXT, meta_value TEXT)");
$pdo->exec("CREATE TABLE listing_claims (id INTEGER PRIMARY KEY, entity_id INTEGER, user_id INTEGER, status TEXT)");
$add = function (int $id, string $name, string $city, string $state, string $status = 'unclaimed', int $hidden = 0, string $addr = '') use ($pdo) {
    $pdo->prepare('INSERT INTO entities (id, name, status, is_suppressed) VALUES (?, ?, ?, ?)')->execute([$id, $name, $status, $hidden]);
    foreach (['city' => $city, 'state' => $state, 'address' => $addr, 'category' => 'restaurant'] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata VALUES (?, ?, ?)')->execute([$id, $k, json_encode($v)]);
};
$add(1, "Ruby's Diner LLC", 'Payson', 'AZ', 'unclaimed', 0, '512 S Beeline Hwy');
$add(2, 'Nexus Fitness', 'Payson', 'AZ', 'unclaimed', 0, '201 W Main St');
$add(3, 'Nexus Fitness', 'Payson', 'AZ', 'unclaimed', 0, '800 E Hwy 260, Unit B');
$add(4, 'Pine Cafe', 'Payson', 'AZ', 'managed');
$add(5, "Ruby's Diner", 'Prescott', 'AZ');
$add(6, 'Hidden Grill', 'Payson', 'AZ', 'unclaimed', 1);
$add(7, 'Tonto Bakery', 'Payson', 'AZ');
$pdo->exec("INSERT INTO listing_claims (entity_id, user_id, status) VALUES (7, 50, 'verified')");
$r = ClaimFind::find($pdo, 'the rubys diner', 'payson', 'AZ');
$ok(count($r) === 1 && $r[0]['id'] === 1 && ClaimFind::route($r) === 'one', "find: \"the rubys diner\" finds Ruby's Diner LLC in Payson only");
$ok(($r[0]['address'] ?? '') === '512 S Beeline Hwy' && ($r[0]['category'] ?? '') === 'Restaurant' && ($r[0]['state'] ?? '') === 'AZ', 'find: the card has the address, category and state');
$ok(ClaimFind::route(ClaimFind::find($pdo, 'Nexus Fitness', 'Payson', 'AZ')) === 'many', 'find: two Nexus locations → pick one');
$ok(ClaimFind::route(ClaimFind::find($pdo, 'Pine Cafe', 'Payson', 'AZ')) === 'claimed', 'find: a managed listing → already claimed');
$ok(ClaimFind::route(ClaimFind::find($pdo, 'Tonto Bakery', 'Payson', 'AZ')) === 'claimed', 'find: unclaimed status but a verified claim holds it → already claimed');
$ok(ClaimFind::find($pdo, 'Hidden Grill', 'Payson', 'AZ') === [], 'find: a hidden listing is never offered');
$ok(ClaimFind::find($pdo, 'Pine Cafe', 'Payson', 'NM') === [], 'find: another state misses');
$ok(ClaimFind::route(ClaimFind::find($pdo, 'Copper Kettle', 'Payson', 'AZ')) === 'none', 'find: no match → Add');
$ok(count(ClaimFind::find($pdo, 'Ton', 'Payson', 'AZ', true)) === 1, 'suggest: a name that starts the same is offered as you type');

// ---- the signed-out last step: what it refuses before anything is sent or saved
require "$root/app/lib/ClaimGuest.php";
$_SESSION = [];
$refuse = function (array $in) use ($pdo): string { try { ClaimGuest::send($pdo, $in); return ''; } catch (InvalidArgumentException $x) { return $x->getMessage(); } };
$base = ['mode' => 'claim', 'entity_id' => 1, 'email' => 'ruby.payson@gmail.com', 'account_phone' => '(928) 555-0142', 'age' => 1];
$ok(str_contains($refuse(['mode' => 'x'] + $base), 'start again'), 'send: an unknown mode is refused');
$ok(str_contains($refuse(['email' => 'ruby@gmail'] + $base), 'email address'), 'send: an address without a dot-domain is refused');
$ok(str_contains($refuse(['account_phone' => '555'] + $base), 'mobile number'), 'send: the mobile number is needed');
$ok(str_contains($refuse(['age' => 0] + $base), '18 or older'), 'send: the 18+ tick is needed');
$ok(!isset($_SESSION[ClaimGuest::KEY]), 'send: nothing is kept after a refusal');
$ok(ClaimGuest::email(' Ruby.Payson@Yahoo.com ') === 'ruby.payson@yahoo.com', 'email: personal providers welcome, case folded');
$ok(ClaimGuest::masked('ruby@gmail.com') === 'r***@gmail.com', 'masked: the address is shown masked');
$c = ''; try { ClaimGuest::confirm($pdo, '123456'); } catch (InvalidArgumentException $x) { $c = $x->getMessage(); }
$ok(str_contains($c, 'kept'), 'confirm: with nothing waiting, it says what to do and that the form is kept');
$ok(ClaimGuest::pending() === null, 'pending: nothing waiting');

// ---- staff never get in by an email code (CTO move 762): an is_admin account with no admin_access or role_grants row
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, is_admin INTEGER DEFAULT 0, is_suspended INTEGER DEFAULT 0, session_version INTEGER DEFAULT 1, email_verified_at TEXT, password_hash TEXT, updated_at TEXT)");
$pdo->exec("INSERT INTO users (id, email, is_admin, email_verified_at) VALUES (1, 'boss@example.com', 1, '2026-01-01'), (2, 'owner@example.com', 0, '2026-01-01')");
$acct = new ReflectionMethod('ClaimGuest', 'account'); $acct->setAccessible(true);
if (!class_exists('Database')) { final class Database { public static function t(string $n): string { return $n; } public static function connection(): PDO { return $GLOBALS['__pdo']; } } }
$GLOBALS['__pdo'] = $pdo;
$_SESSION = [];
$r = @$acct->invoke(null, $pdo, 'boss@example.com');
$ok(is_string($r) && str_starts_with($r, '/login.php') && !isset($_SESSION['user_id']), 'account: an is_admin-only account is sent to Sign in, never signed in by the code');
$src = (string) file_get_contents("$root/app/lib/ClaimGuest.php");
$ok((bool) preg_match('/SELECT id, email, is_admin,/', $src), 'account: is_admin is read with the account');
$ok(str_contains($src, "['created']"), 'act: a retried add reuses the listing it made, never two');
$ok(str_contains($src, 'array_merge($in, [\'email\' => $email])'), 'send: the checked email wins over the raw one');
$ok(str_contains($src, 'SignInLinks::afterSignIn'), 'session: a waiting sign-in is linked, as Auth::attemptLogin does');
$ok(str_contains((string) file_get_contents("$root/website/listing/api/claim-start.php"), 'tv_claim_find_at'), 'find/suggest: a per-visit budget');

// ---- the page keeps every action it had, and adds the new ones
$page = (string) file_get_contents("$root/website/claim.php");
foreach (['id="cl-start"', 'id="cl-confirm"', 'id="cl-hold"', 'data-withdraw', 'class="cl-doc', 'id="cl-dispute"', 'id="cl-add"', 'id="cl-new"', 'data-golive', 'data-resend', 'id="cl-mine"', 'data-here', 'data-dups'] as $k)
    $ok(str_contains($page, $k), "claim.php keeps $k");
foreach (['id="cl-gate"', 'Find My Business', 'Claim or Add Your Free Listing', 'Not the owner? Suggest a business instead', 'Email Me My Activation Code', 'Pro tip: match your Name, Address &amp; Phone (NAP)',
          'Why does this matter?', 'Your next win:', '602-708-3795', 'support@traversence.com', '/js/claim-gate.js', "'Confirm'", "'Code'", "'Publish'", 'Managed by owner'] as $k)
    $ok(str_contains($page, $k), "claim.php has $k");
$ok(!str_contains($page, 'live with your edits'), 'claim.php never says "live with your edits"');
$ok(!preg_match('/<input[^>]*(type="email"|inputmode="tel"|inputmode="numeric")[^>]*data-spell/', $page), 'R25: no spell check on email, phone or code fields');
$ok((bool) preg_match('/id="n-name"[^>]*data-spell/', $page) && (bool) preg_match('/id="g-name"[^>]*data-spell/', $page), 'R25: spell check on the business name');
$ok(!preg_match('/Claims::verifyNumber\(\)[^\n]*cl-help|cl-help[^\n]*verifyNumber/', $page), 'the help strip never uses the Verify number helper');
$ok(!preg_match('/\b(alert|confirm|prompt)\s*\(/', (string) file_get_contents("$root/website/js/claim-gate.js")), 'R24: no browser dialogs in claim-gate.js');
$api = (string) file_get_contents("$root/website/listing/api/claim-start.php");
$ok(str_contains($api, 'Response::requireCsrf()') && !str_contains($api, 'require_auth.php'), 'claim-start.php: CSRF checked, no sign-in wall');
$ok(str_contains($api, "'signed_in'"), 'claim-start.php: send refuses a signed-in session (its own steps run)');
$guest = (string) file_get_contents("$root/app/lib/ClaimGuest.php");
$ok(str_contains($guest, 'TwoStep::isStaff') && str_contains($guest, 'session_regenerate_id(true)'), 'ClaimGuest: staff sign in themselves; a new session id across the sign-in');
$ok(str_contains($guest, 'Acceptance::signup') && str_contains($guest, 'AgeGate::confirm'), 'ClaimGuest: a new account records the Terms and the 18+');
$hdr = (string) file_get_contents("$root/app/ui/header.php");
$ok(str_contains($hdr, 'claim\.php)#'), 'header: no directory search on claim.php');

echo "\n$n checks, $fail failed\n";
exit($fail ? 1 : 0);
