<?php
// tools/claim-tests/c4-card.php <root> — support #322 C4 (moves 833 item 3, 837; the session manager's direction on move
// 886): the business card photo on /claim.php, on Add and on claiming a listing. Through the one uploader (target
// claim_card, a guest target that checks the page's form token), kept privately in the claims folder for this session
// until the code makes the claim (ClaimCard::attach), then only its protected path in listing_claims.details; deleted when
// the claim is decided (ClaimCard::purge, with Claims::purgeDocuments). Reading is AI use's claim_card: on by default since C4b,
// Claude only (private input), counted (AiClient::allow, record). The card is compared with the listing: a match is a
// signal, a difference a quick check, never a block.
// <root> holds app/ and website/ (the live mirror with the zip laid over). The tables are an SQLite stand-in; the
// claims folder is a temporary one (CLAIM_STORAGE). The rendered check is tools/claim-tests/c4-render.mjs.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (is_dir("$root/lib") && !is_dir("$root/app")) $root = dirname($root);   // the release check passes <root>/app
if (!is_file("$root/app/lib/ClaimCard.php")) { fwrite(STDERR, "usage: c4-card.php <root with app/lib/ClaimCard.php>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/c4card-' . bin2hex(random_bytes(4));
@mkdir($tmp . '/sess', 0700, true);
session_save_path($tmp . '/sess');
session_start();   // before any output
// the claims folder: inside the hosting account's own folders (AccountBoundary). The test's own home (AccountBoundary::$home,
// cli with TV_TEST), so it works wherever the tree is laid (the release check's runner can't write four folders above it)
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY');   // no Claude key here: reading stays off in this test (C4b's reads: c4b-read.php)
require_once "$root/app/lib/AccountBoundary.php";
$home = $tmp . '/home';
AccountBoundary::$home = $home;
$claims = $home . '/traversence-private/claims-c4test';
@mkdir($claims, 0700, true);
putenv('CLAIM_STORAGE=' . $claims);
require "$root/app/lib/ClaimCard.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };

// ---- pure parts
$ok(ClaimCard::okPath('cards/pending/' . str_repeat('a', 24) . '.jpg') && ClaimCard::okPath('cards/2026/12/' . str_repeat('0f', 12) . '.jpg'), 'okPath: a waiting photo and a claim\'s');
$ok(!ClaimCard::okPath('cards/../x.jpg') && !ClaimCard::okPath('members/abc/' . str_repeat('a', 24) . '.jpg') && !ClaimCard::okPath('cards/pending/x.php') && !ClaimCard::okPath(''), 'okPath: anything else is refused (no .., other folders, other names)');
$ok(ClaimCard::street('123 N. Main St.') === ClaimCard::street('123 North Main Street'), 'street: "123 N. Main St." and "123 North Main Street" are one');
$ok(ClaimCard::street('12 Elm Avenue, Suite 4') === '12 elm ave ste 4', 'street: avenue and suite as compared');
$L = ['name' => "Ruby's Diner LLC", 'phone' => '928-555-0142', 'address' => '123 North Main Street', 'city' => 'St. Johns'];
$k = ClaimCard::check(['name' => 'The Rubys Diner', 'phone' => '(928) 555-0142', 'street' => '123 N Main St', 'town' => 'Saint Johns'], $L, []);
$ok($k['result'] === 'match' && $k['same'] === ['name', 'phone', 'street', 'town'] && $k['differs'] === [], 'check: name, phone, street and town match → a match (a verification signal)');
$k = ClaimCard::check(['name' => "Ruby's Diner", 'phone' => '928-555-9999'], $L, ['phone' => '928 555 0142']);
$ok($k['result'] === 'differs' && $k['differs'] === ['phone'], 'check: a card phone that is neither the listing\'s nor the one entered → differs (noted, never a block)');
$k = ClaimCard::check(['name' => "Ruby's Diner", 'phone' => '480-555-1111'], $L, ['phone' => '480-555-1111']);
$ok($k['result'] === 'match' && in_array('phone', $k['same'], true), 'check: the card\'s phone is the one they entered → it counts as the same');
$k = ClaimCard::check(['name' => 'Lamplighter Cafe', 'phone' => '928-555-0142'], $L, []);
$ok($k['result'] === 'differs' && in_array('name', $k['differs'], true), 'check: another business\'s name → differs');
$ok(ClaimCard::check(array_fill_keys(array_keys(ClaimCard::FIELDS), ''), $L, [])['result'] === 'photo', 'check: nothing read (reading off) → photo only, for staff to compare');
$ok(ClaimCard::check(['name' => "Ruby's Diner"], [], [])['result'] === 'photo', 'check: no listing (Add) → photo only');
$k = ClaimCard::check(['name' => "Ruby's Diner", 'email' => 'Owner@Rubys.com'], $L, ['email' => 'owner@rubys.com']);
$ok(in_array('email', $k['same'], true) && $k['result'] === 'photo', 'check: the email is compared too, but a name alone isn\'t a match');

// ---- the AI feature: one switch, off, Claude only, counted
require_once "$root/app/lib/AiClient.php";
$f = AiClient::FEATURES['claim_card'] ?? null;
$ok(is_array($f) && $f[5] === true && $f[2] === 'claude-haiku-5-5' && $f[3] > 0 && $f[4] === 0, 'AiClient: claim_card is an AI use feature, on by default since C4b (Jason\'s ruling, move 1012), on Haiku, with runs a day and no web search');
$ok((AiClient::INPUT['claim_card'] ?? '') === 'private' && (AiClient::ROUTES['claim_card'] ?? []) === ['claude'], 'AiClient: private input, Claude only (never Gemini, 0164 §0.8)');
$ok(str_contains($f[1] ?? '', 'move 1012') && str_contains($f[1] ?? '', '#322'), 'AiClient: its note cites the ruling that switched it on (#322 move 1012)');
$src = (string) file_get_contents("$root/app/lib/ClaimCard.php");
$ok(str_contains($src, 'AiClient::allow($pdo, self::FEATURE)') && substr_count($src, 'AiClient::record($pdo, self::FEATURE') === 2, 'ClaimCard::read: asks allow() first (switch, cap, runs a day), and records every call, done or failed');
$ok(str_contains($src, "CardScan::jpeg(\$file, \$mime)"), 'ClaimCard: the photo is made a 1600 px JPEG with no metadata (CardScan::jpeg, reused)');
$ok(str_contains((string) file_get_contents("$root/app/lib/CardScan.php"), 'public static function jpeg('), 'CardScan::jpeg is shared (public)');

// ---- over an SQLite stand-in: receive, attach, purge
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($v) => $v === null ? null : (is_string($j = json_decode((string) $v)) ? $j : (string) $v), 1);
$pdo->exec("CREATE TABLE entities (id INTEGER PRIMARY KEY, name TEXT, status TEXT, owner_user_id INTEGER, plan_tier TEXT, entity_type TEXT DEFAULT 'merchant', is_suppressed INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE entity_metadata (entity_id INTEGER, meta_key TEXT, meta_value TEXT)");
$pdo->exec("CREATE TABLE listing_claims (id INTEGER PRIMARY KEY, entity_id INTEGER, user_id INTEGER, status TEXT, details TEXT, doc_path TEXT DEFAULT '', doc_name TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT)");
$pdo->exec("INSERT INTO entities (id, name, status) VALUES (7, 'Ruby''s Diner', 'unclaimed'), (8, 'Gallup Grill', 'unclaimed')");
foreach (['city' => 'St. Johns', 'state' => 'AZ', 'phone' => '9285550142', 'address' => '123 North Main Street'] as $mk => $mv) $pdo->prepare('INSERT INTO entity_metadata VALUES (7, ?, ?)')->execute([$mk, json_encode($mv)]);
$pdo->exec("INSERT INTO users (id, email) VALUES (5, 'owner@rubys.com')");
$jpg = $tmp . '/card.jpg';
$im = imagecreatetruecolor(2400, 1400); imagefill($im, 0, 0, imagecolorallocate($im, 240, 230, 200)); imagejpeg($im, $jpg, 90); imagedestroy($im);

$_SESSION['csrf_token'] = 'tok'; $_SERVER['HTTP_X_CSRF_TOKEN'] = 'bad';
$threw = function (callable $f): string { try { $f(); return ''; } catch (Throwable $x) { return $x->getMessage(); } };
$ok(str_contains($threw(fn () => ClaimCard::canSend(7, 'claim')), 'expired'), 'canSend: refuses without the page\'s own form token');
$_SERVER['HTTP_X_CSRF_TOKEN'] = 'tok';
$ok($threw(fn () => ClaimCard::canSend(7, 'claim')) === '' && $threw(fn () => ClaimCard::canSend(0, 'add')) === '', 'canSend: the page\'s token, Add or a claim → allowed, signed in or not');
$ok($threw(fn () => ClaimCard::canSend(0, 'claim')) !== '' && $threw(fn () => ClaimCard::canSend(7, 'hold')) !== '', 'canSend: a claim needs its listing; only Add and claim take a card');

$ok(ClaimCard::reading($pdo) === false, 'reading: off without a Claude key (the route; C4b: on by default, tools/claim-tests/c4b-read.php reads with one): nothing is sent to Claude');
$r = ClaimCard::photo($pdo, $jpg, 'image/jpeg', 7, 'claim');
$p = ClaimCard::pending();
$ok($r['state'] === 'off' && ($r['check']['result'] ?? '') === 'photo', 'receive: reading off → state off, the check is photo only');
$ok($p !== null && str_starts_with($p['path'], 'cards/pending/') && (int) $p['entity'] === 7 && $p['mode'] === 'claim', 'receive: the photo waits for this session (cards/pending), with its listing');
$abs = $claims . '/' . $p['path'];
$ok(is_file($abs) && (fileperms($abs) & 0777) === 0600 && getimagesize($abs)[0] === 1600, 'receive: kept 0600, made 1600 px (outside the web root: the claims folder)');
$ok(!str_contains(realpath($abs), '/website/') && !str_contains(realpath($abs), '/public_html/'), 'receive: never under the web root');
$first = $abs;
ClaimCard::photo($pdo, $jpg, 'image/jpeg', 7, 'claim');
$ok(!is_file($first) && is_file($claims . '/' . ClaimCard::pending()['path']), 'Take it again: the earlier photo is deleted, the new one waits');
ClaimCard::forget();
$ok(ClaimCard::pending() === null && count(glob($claims . '/cards/pending/*.jpg')) === 0, 'Remove photo: deleted, nothing kept');

// an old photo nobody finished is swept by the next one
ClaimCard::photo($pdo, $jpg, 'image/jpeg', 7, 'claim');
$old = $claims . '/cards/pending/' . str_repeat('ab', 12) . '.jpg'; copy($jpg, $old); touch($old, time() - 2 * 86400);
ClaimCard::sweep();
$ok(!is_file($old) && ClaimCard::pending() !== null, 'sweep: an expired photo is deleted; this visit\'s stays');
$ok(ClaimCard::TTL === 4500 && ($_SESSION[ClaimCard::KEY]['expires'] ?? 0) - ($_SESSION[ClaimCard::KEY]['at'] ?? 0) === 4500, 'expiry: set when stored, 75 minutes (the claim page\'s hour plus the code\'s 15 minutes)');
$a = "$claims/cards/pending/" . str_repeat('a1', 12) . '.jpg'; copy($jpg, $a); touch($a, time() - 80 * 60);
$b = "$claims/cards/pending/" . str_repeat('b2', 12) . '.jpg'; copy($jpg, $b); touch($b, time() - 60 * 60);
ClaimCard::sweep();
$ok(!is_file($a) && is_file($b), 'sweep: 80 minutes old goes, 60 minutes old stays');
@unlink($b);
// expired is refused when read, and its file goes at once, before any sweep
$keep = $_SESSION[ClaimCard::KEY];
$_SESSION[ClaimCard::KEY]['expires'] = time() - 1;
$exp = $claims . '/' . $keep['path'];
$ok(ClaimCard::pending() === null && !is_file($exp) && !isset($_SESSION[ClaimCard::KEY]), 'expiry: an expired photo is refused when read (pending), and deleted then');
ClaimCard::photo($pdo, $jpg, 'image/jpeg', 7, 'claim');

// attach: only to the listing it was sent for, and only once the claim exists
$pdo->exec("INSERT INTO listing_claims (id, entity_id, user_id, status, details) VALUES (30, 8, 5, 'managed', NULL)");
$p0 = $claims . '/' . ClaimCard::pending()['path'];
$ok(ClaimCard::attach($pdo, ['id' => 30, 'entity_id' => 8], 'claim') === false && ClaimCard::pending() === null && !is_file($p0) && json_decode((string) $pdo->query('SELECT details FROM listing_claims WHERE id = 30')->fetchColumn(), true) === null, 'attach: a claim made on another listing doesn\'t take it, and the waiting photo is deleted at once');
ClaimCard::photo($pdo, $jpg, 'image/jpeg', 7, 'claim');
$ok(ClaimCard::attach($pdo, ['id' => 30, 'entity_id' => 8], 'add') === false && ClaimCard::pending() === null, 'attach: an Add doesn\'t take a claim\'s photo (deleted too)');
ClaimCard::photo($pdo, $jpg, 'image/jpeg', 7, 'claim');
$pdo->exec("INSERT INTO listing_claims (id, entity_id, user_id, status, details) VALUES (31, 7, 5, 'managed', '{\"role\":\"Owner\"}')");
$ok(ClaimCard::attach($pdo, ['id' => 31, 'entity_id' => 7], 'claim', ['phone' => '9285550142']) === true, 'attach: the claim made by the code takes it');
$d = json_decode((string) $pdo->query('SELECT details FROM listing_claims WHERE id = 31')->fetchColumn(), true);
$ok(($d['role'] ?? '') === 'Owner' && ClaimCard::okPath($d['card']['path'] ?? '') && !str_contains($d['card']['path'], 'pending'), 'attach: only the protected path joins the claim\'s details (other details kept)');
$ok(is_file($claims . '/' . $d['card']['path']) && ClaimCard::pending() === null && count(glob($claims . '/cards/pending/*.jpg')) === 0, 'attach: the photo moved beside the claim; nothing waits');
$ok(($d['card']['read'] ?? '') === 'off' && ($d['card']['check']['result'] ?? '') === 'photo', 'attach: reading off is recorded, so staff compare the photo themselves');
[$line, $has] = ClaimCard::summary(['details' => json_encode($d)]);
$ok($has && str_contains($line, 'Photo only') && str_contains($line, 'switched off'), 'summary: staff see "Photo only: compare it with the listing" and why');
$ok(ClaimCard::attach($pdo, ['id' => 31, 'entity_id' => 7], 'claim') === false, 'attach: nothing waiting → nothing done');

// a card that was read: the fields and the check go with it
$_SESSION[ClaimCard::KEY] = ['path' => 'cards/pending/' . str_repeat('cd', 12) . '.jpg', 'at' => time(), 'entity' => 0, 'mode' => 'add', 'state' => 'read',
    'fields' => ['name' => "Ruby's Diner", 'person' => 'Ruby R', 'phone' => '928-555-0142', 'email' => '', 'street' => '123 N Main St', 'town' => 'Saint Johns', 'state' => 'AZ', 'website' => '']];
copy($jpg, $claims . '/' . $_SESSION[ClaimCard::KEY]['path']);
$pdo->exec("INSERT INTO listing_claims (id, entity_id, user_id, status, details) VALUES (32, 7, 5, 'managed', NULL)");
$ok(ClaimCard::attach($pdo, ['id' => 32, 'entity_id' => 7], 'add') === true, 'attach (Add): the listing just made takes the photo');
$d = json_decode((string) $pdo->query('SELECT details FROM listing_claims WHERE id = 32')->fetchColumn(), true);
$ok(($d['card']['check']['result'] ?? '') === 'match' && ($d['card']['fields']['person'] ?? '') === 'Ruby R' && !isset($d['card']['fields']['email']), 'attach: what was read (empty fields left out) and the match are kept for staff');
[$line] = ClaimCard::summary(['details' => json_encode($d)]);
$ok(str_contains($line, 'Matches the listing') && str_contains($line, 'Name on the card Ruby R'), 'summary: "Matches the listing · same …" and what was read');

// decided → deleted, like a document
$path32 = $claims . '/' . $d['card']['path'];
$pdo->exec("UPDATE listing_claims SET status = 'verified' WHERE id = 32");
$ok(ClaimCard::purge($pdo) === 1 && !is_file($path32), 'purge: a decided claim\'s card photo is deleted');
$d = json_decode((string) $pdo->query('SELECT details FROM listing_claims WHERE id = 32')->fetchColumn(), true);
$ok(($d['card']['path'] ?? 'x') === '' && !empty($d['card']['deleted']) && ClaimCard::summary(['details' => json_encode($d)]) === ['Deleted when the claim was decided', false], 'purge: the record says it was deleted, no path kept');
$ok(ClaimCard::purge($pdo) === 0 && is_file($claims . '/' . json_decode((string) $pdo->query('SELECT details FROM listing_claims WHERE id = 31')->fetchColumn(), true)['card']['path']), 'purge: twice is safe; a claim still open keeps its photo');
$ok(str_contains((string) file_get_contents("$root/app/lib/Claims.php"), 'ClaimCard::purge($pdo)'), 'Claims::purgeDocuments deletes card photos too');

// ---- the CTO's move 910: a per-network limit, a ceiling on waiting photos, and the daily sweep
$pdo->exec("CREATE TABLE auth_throttle (kind TEXT, key_hash TEXT, fails INTEGER, window_start INTEGER, PRIMARY KEY (kind, key_hash))");
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$got = []; for ($i = 1; $i <= 2 * ClaimCard::PER_HOUR + 1; $i++) $got[] = $threw(fn () => ClaimCard::throttle($pdo));
$ok(count(array_filter($got, fn ($m) => $m === '')) === 2 * ClaimCard::PER_HOUR && $got[2 * ClaimCard::PER_HOUR] === ClaimCard::BUSY, 'throttle: 10 photos an hour from one network (each counted at start and finish), then refused');
$ok(str_contains(ClaimCard::BUSY, 'Type your details in instead'), 'throttle: the refusal gives the way forward (R26)');
$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
$ok($threw(fn () => ClaimCard::throttle($pdo)) === '', 'throttle: another network isn\'t held up');
$pdo->exec("UPDATE auth_throttle SET window_start = window_start - 3700 WHERE kind = 'claim_card_hour'");
$pdo->exec("UPDATE auth_throttle SET fails = " . (2 * ClaimCard::PER_DAY) . " WHERE kind = 'claim_card_day'");
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$ok($threw(fn () => ClaimCard::throttle($pdo)) === ClaimCard::BUSY, 'throttle: 30 a day, past the hour');
$_SERVER['REMOTE_ADDR'] = '192.0.2.77';
$_SESSION['csrf_token'] = 'tok'; $_SERVER['HTTP_X_CSRF_TOKEN'] = 'tok';
$ok($threw(fn () => ClaimCard::canSend(7, 'claim', $pdo)) === '', 'canSend with the database: under the limit and the ceiling → allowed');
ClaimCard::forget();
$pend = $claims . '/cards/pending';
for ($i = 0; $i < ClaimCard::PENDING_MAX; $i++) file_put_contents(sprintf('%s/%024x.jpg', $pend, $i), 'x');
$ok($threw(fn () => ClaimCard::room($pdo)) === ClaimCard::BUSY, 'ceiling: ' . ClaimCard::PENDING_MAX . ' photos waiting → new ones refused, with the way forward');
$src = (string) file_get_contents("$root/app/lib/ClaimCard.php");
$ok(str_contains($src, "'id' => 'claim-card-pending-full'") && str_contains($src, 'SupportIntake::receive(\'system\''), 'ceiling: it opens one ticket (one id, deduped by SupportIntake)');
foreach (glob("$pend/*.jpg") as $f) @unlink($f);
$ok($threw(fn () => ClaimCard::room($pdo)) === '', 'ceiling: room again once they go');
// the daily job: a 25 h old photo goes with no new upload
$old = "$pend/" . str_repeat('ef', 12) . '.jpg'; copy($jpg, $old); touch($old, time() - 80 * 60);
$new = "$pend/" . str_repeat('12', 12) . '.jpg'; copy($jpg, $new);
$run = 'putenv("TV_TEST=1"); require ' . var_export("$root/app/lib/AccountBoundary.php", true) . '; AccountBoundary::$home = ' . var_export($home, true) . '; require ' . var_export("$root/app/scripts/claim_cards_tick.php", true) . ';';
$out = []; exec('CLAIM_STORAGE=' . escapeshellarg($claims) . ' TV_TEST=1 ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($run) . ' 2>/dev/null', $out, $code);
$ok($code === 0 && !is_file($old) && is_file($new) && str_contains(implode("\n", $out), 'Unfinished card photos deleted: 1'), 'claim_cards_tick: run on its own (no upload), it deletes a photo 80 minutes old and keeps a new one');
@unlink($new);
$sch = (string) file_get_contents("$root/app/lib/Scheduler.php");
$ok(preg_match("/'claim_cards_tick' => \\['[^']+', '.*?', 'hourly\\d?', \\d+\\]/", $sch) === 1 && preg_match("/const AUTO = \\[[^\\]]*'claim_cards_tick'/", $sch) === 1, 'Scheduler: claim_cards_tick is an hourly job in JOBS and AUTO (R35)');
$tick = (string) file_get_contents("$root/app/scripts/claim_cards_tick.php");
$ok(str_contains($tick, "Scheduler::run('claim_cards_tick')") && str_contains($tick, "'id' => 'claim-cards-tick'") && str_contains($tick, 'exit(1)'), 'claim_cards_tick: recorded by the Scheduler; a failure opens a ticket');
$t = (string) file_get_contents("$root/app/lib/upload-targets.php");
$ok(str_contains($t, "ClaimCard::canSend((int) (\$ctx['entity'] ?? 0), (string) (\$ctx['mode'] ?? ''), \$pdo)"), 'upload-targets: the target\'s check runs the limit and the ceiling');

// ---- the uploader target, the endpoints, the staff record and the page (as wired; the live shell needs the database)
$t = (string) file_get_contents("$root/app/lib/upload-targets.php");
$i = strpos($t, "Uploads::target('claim_card'"); $tb = $i === false ? '' : substr($t, $i, 1400);
$ok($tb !== '' && str_contains($tb, "'guest' => true") && str_contains($tb, 'ClaimCard::canSend') && str_contains($tb, 'ClaimCard::photo') && str_contains($tb, '$u->remove()'), 'upload-targets: claim_card is the one uploader\'s target (guest, its own token check), the staged copy removed');
$ok(str_contains($tb, "'sniff' => true") && str_contains($tb, 'ClaimCard::MAX_BYTES') && !str_contains($tb, "'pdf'"), 'upload-targets: photos only, sniffed, 10 MB at most');
// the target itself, as Uploads::start runs it (its check, then its plan)
require_once "$root/app/lib/Uploads.php"; require_once "$root/app/lib/upload-targets.php";
$def = (fn () => self::$targets['claim_card'] ?? null)->bindTo(null, Uploads::class)();
$plan = $def ? ($def['check'])($pdo, 0, ['mode' => 'claim', 'entity' => 7], ['name' => 'card.jpg', 'ext' => 'jpg', 'size' => 1000]) : [];
$ok(Uploads::guest('claim_card') && ($plan['kind'] ?? '') === 'guests' && preg_match('/^[a-f0-9]{16}$/', (string) ($plan['ref'] ?? '')) === 1, 'target check: a signed-out visitor\'s photo is staged in a guests folder named from the session (never who they are)');
// the limit can't be skipped (the CTO's question): a finish needs the token its own start signed, and each step counts
$ok(str_contains($threw(fn () => Uploads::finish($pdo, 0, 'forged.token', [])), 'isn\'t one this page started'), 'throttle: a finish with no start of its own is refused (the token is signed at start)');
$_SERVER['REMOTE_ADDR'] = '192.0.2.200';
$st = []; for ($i = 1; $i <= 2 * ClaimCard::PER_HOUR + 1; $i++) $st[] = $threw(fn () => ($def['check'])($pdo, 0, ['mode' => 'claim', 'entity' => 7], ['name' => 'c.jpg', 'ext' => 'jpg', 'size' => 9]));
$ok(count(array_filter($st, fn ($m) => $m === '')) === 2 * ClaimCard::PER_HOUR && end($st) === ClaimCard::BUSY, 'throttle: starts alone are counted too (the target\'s check, run at start and at finish, counts each)');
$_SERVER['REMOTE_ADDR'] = '192.0.2.77';
$pdo->exec("DELETE FROM auth_throttle");
$_SERVER['HTTP_X_CSRF_TOKEN'] = 'other';
$ok($def && str_contains($threw(fn () => ($def['check'])($pdo, 0, ['mode' => 'add'], ['name' => 'c.jpg', 'ext' => 'jpg', 'size' => 9])), 'expired'), 'target check: a request without the page\'s token is refused');
$_SERVER['HTTP_X_CSRF_TOKEN'] = 'tok';
$cs = (string) file_get_contents("$root/website/listing/api/claim-start.php");
$ok(str_contains($cs, "case 'card_remove':") && str_contains($cs, 'ClaimCard::forget()'), 'claim-start: card_remove deletes the waiting photo');
$ok(strpos($cs, '$g = is_array($_SESSION[ClaimGuest::KEY]') < strpos($cs, 'ClaimGuest::confirm($pdo') && str_contains($cs, 'ClaimCard::attach($pdo, $out[\'claim\']'), 'claim-start: confirm attaches the photo to the claim it made (mode read before confirm clears it)');
$ca = (string) file_get_contents("$root/website/listing/api/claim.php");
$ok(str_contains($ca, "ClaimCard::attach(\$pdo, \$c, 'claim'") && str_contains($ca, "ClaimCard::attach(\$pdo, \$c, 'add')"), 'claim.php api: signed-in confirm and add_confirm attach it too');
$tools = (string) file_get_contents("$root/app/admin/tools.php");
$ok(str_contains($tools, "['Business card', \$card]") && str_contains($tools, "['Their business card', '/admin/claims.php?card='"), 'Claims record (local/claims): the card line and its photo link, staff only');
$adm = (string) file_get_contents("$root/website/admin/claims.php");
$ok(strpos($adm, 'tv_crawler_require_admin') < strpos($adm, 'ClaimCard::stream'), 'admin/claims.php ?card=: streamed only after the admin check, like ?doc=');
$page = (string) file_get_contents("$root/website/claim.php");
$ok(substr_count($page, '$cardBox(') === 3 && str_contains($page, "\$cardBox('add', 0, 'cc-add')") && str_contains($page, "\$cardBox('claim', (int) \$biz['id'], 'cc-claim')") && str_contains($page, "\$cardBox('claim', (int) \$biz['id'], 'cc-start')"), 'claim.php: the card on Add, on claiming signed out (cl-guest) and signed in (cl-start)');
$ok(str_contains($page, 'accept="image/*" capture="environment"') && str_contains($page, 'Snap a Photo of Your Business Card') && str_contains($page, 'For verification &amp; quick setup only — never shown publicly.'), 'claim.php: the camera input, the button and the privacy note (the spec\'s words)');
$ok(!str_contains($page, 'Snap your business card to fill this in · <i>coming</i>') && str_contains($page, 'Fill this in from your website · <i>coming</i>'), 'claim.php: the greyed card line is gone; the website line stays coming (C5)');
$ok(str_contains($page, 'Nothing is saved to a listing until you enter the code') && !str_contains($page, 'Nothing is saved until you enter the code.'), 'claim.php: words kept true (a card photo waits privately)');
$ok(str_contains($page, '/js/claim-card.js'), 'claim.php: loads js/claim-card.js');
$js = (string) file_get_contents("$root/website/js/claim-card.js");
$ok(str_contains($js, "target: 'claim_card'") && str_contains($js, 'TvUpload.send') && str_contains($js, 'Read from your card — please double-check.') && !preg_match('/\b(alert|confirm|prompt)\(/', $js), 'claim-card.js: through TvUpload, the read label, no browser dialogs');
$ok(str_contains($js, "kept.push(k)") && str_contains($js, 'type your details'), 'claim-card.js: never writes over what was typed; a failed read says to type it in (R26)');
$faq = (string) @file_get_contents("$root/app/ui/faq/030-the-directory-get-local/2725-can-i-snap-my-business-card-when-i-claim-or-add-my-business.md");
$ok(str_starts_with($faq, '### Can I snap my business card when I claim or add my business?') && str_contains($faq, 'never shown publicly') && str_contains($faq, 'read your card and fill in the form'), 'FAQ 2725: the card, private, read into the form (R16; on since C4b)');
$ok(str_contains((string) @file_get_contents("$root/app/ui/faq/030-the-directory-get-local/2440-what-do-i-need-to-add-or-claim-a-business.md"), '#can-i-snap-my-business-card-when-i-claim-or-add-my-business'), 'FAQ 2440: kept true, links the new entry');

// clean up
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($claims, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $x) $x->isDir() ? @rmdir((string) $x) : @unlink((string) $x);
@rmdir($claims);
echo "\n$n checks, $fail failed\n";
exit($fail ? 1 : 0);
