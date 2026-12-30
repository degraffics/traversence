<?php
// tools/trvgo-tests/end-dates.php <root> — support #322 C2d2 (claim-onboarding): our own GO Codes' end dates turned on.
//   own_codes_tick in Scheduler::JOBS and AUTO (R35) with its script; Notify's code.grant kind (the holder told 14 days ahead, at
//   the end, and when Undo gives it back); END_DATES on: Assign asks an optional end date and the server keeps it; the tick ends a
//   grant through the append-only ledger, with Undo (OwnCodes::unexpire); every failure opens a support ticket (FAILURE-IS-A-TICKET).
//   Grants are free: nothing is charged (R29, R36); a free grant's comp memo runs to its end date.
// <root> holds app/ (the live mirror with the zip laid over). Needs a MySQL or MariaDB (no migration read: the columns C2c's
// migration added are made here):
//   TV_TEST_DSN='mysql:host=127.0.0.1;dbname=tv' TV_TEST_USER=t TV_TEST_PASS=t php end-dates.php <root>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (basename($root) === 'app' && is_dir($root . '/lib')) $root = dirname($root);   // the release check passes <root>/app (donewhen.py)
if (!is_file("$root/app/lib/OwnCodes.php") || !is_file("$root/app/lib/Scheduler.php")) { fwrite(STDERR, "usage: end-dates.php <root with app/>\n"); exit(2); }
$dsn = getenv('TV_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set TV_TEST_DSN (a MySQL test database), TV_TEST_USER, TV_TEST_PASS\n"); exit(2); }

// stand-ins: the site's messages (what would be sent, to whom; $reach = how many it reaches), the support door, and Access
final class Notify { public static array $sent = []; public static int $reach = 1; public static bool $boom = false;
    public static function send(PDO $pdo, string $kind, array $to, array $about, array $words): int { if (self::$boom) throw new RuntimeException('mail down'); self::$sent[] = compact('kind', 'to', 'about', 'words'); return self::$reach; } }
final class SupportIntake { public static array $got = []; public static bool $boom = false; public static array $nogo = [];
    public static function receive(string $source, array $payload, ?PDO $pdo = null): array { if (self::$boom) throw new RuntimeException('intake down'); self::$got[] = ['source' => $source] + $payload; return ['id' => count(self::$got)]; }
    public static function noGo(PDO $pdo, string $what, string $next): void { self::$nogo[] = $what; } }
final class Access { public static function can(string $rule, array $def): array { return [true, '']; } }
require "$root/app/lib/OwnCodes.php";
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };

$pdo = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['comms_messages', 'own_code_log', 'short_scans', 'short_codes', 'storefronts', 'staff_accounts', 'users', 'entities', 'member_plans'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec("CREATE TABLE short_codes (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(16) NOT NULL, word VARCHAR(40) NULL, kind VARCHAR(10) NOT NULL DEFAULT 'url', target VARCHAR(2048) NOT NULL DEFAULT '', target_key CHAR(40) NULL,
    payload TEXT NULL, title VARCHAR(120) NOT NULL DEFAULT '', style VARCHAR(255) NULL, owner_user_id INT NULL, entity_id INT NULL, dynamic TINYINT NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1,
    off_reason VARCHAR(200) NOT NULL DEFAULT '', scans INT UNSIGNED NOT NULL DEFAULT 0, last_scan_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY code (code), UNIQUE KEY word (word), UNIQUE KEY target_key (target_key))");
$pdo->exec("CREATE TABLE short_scans (code_id INT NOT NULL, day DATE NOT NULL, device VARCHAR(10) NOT NULL, n INT NOT NULL DEFAULT 0, qr INT NULL, typed INT NULL, PRIMARY KEY (code_id, day, device))");
$pdo->exec("CREATE TABLE storefronts (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT NOT NULL, slug VARCHAR(40) NOT NULL)");
$pdo->exec("CREATE TABLE staff_accounts (user_id INT, status VARCHAR(10))"); $pdo->exec("INSERT INTO staff_accounts VALUES (7, 'active')");
$pdo->exec("CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(120))"); $pdo->exec("INSERT INTO users VALUES (7, 'a@staff.traversence.invalid'), (20, 'member@example.com'), (21, 'other@example.com')");
$pdo->exec("CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), plan_tier VARCHAR(20) NULL)"); $pdo->exec("INSERT INTO entities VALUES (1234, 'Joe''s Pizza', 'free'), (1300, 'Core Cafe', 'core')");
putenv('SITE_HOSTS=traversence.com,www.traversence.com');
$plus = fn (string $d, int $k) => gmdate('Y-m-d', strtotime($d . sprintf(' %+d days', $k)));
$today = gmdate('Y-m-d');

// 1. the job is registered (R35): JOBS (daily) and AUTO, with its script
$sch = (string) file_get_contents("$root/app/lib/Scheduler.php");
$jobs = substr($sch, strpos($sch, 'public const JOBS'), strpos($sch, 'public const AUTO') - strpos($sch, 'public const JOBS'));
$ok((bool) preg_match("/'own_codes_tick' => \\['Our GO Codes\\\\' end dates', '[^\\n]*', 'daily', \\d+\\],/", $jobs), 'Scheduler::JOBS has own_codes_tick, daily');
$ok((bool) preg_match("/public const AUTO = \\[[^\\]]*'own_codes_tick'/", $sch), 'Scheduler::AUTO sets it up in cPanel by itself (R35)');
$scr = "$root/app/scripts/own_codes_tick.php";
$ss = is_file($scr) ? (string) file_get_contents($scr) : '';
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($scr) . ' 2>&1', $lint, $lrc);
$ok($ss !== '' && $lrc === 0 && str_contains($ss, "Scheduler::run('own_codes_tick')") && str_contains($ss, 'OwnCodes::tick($pdo)') && str_contains($ss, "PHP_SAPI !== 'cli'"), 'its script: CLI only, records its run, runs OwnCodes::tick (php -l clean)');
$ok(str_contains($ss, 'OwnCodes::ticket($pdo, \'own-codes-tick-run\''), 'its script: a run that stops opens a support ticket');

// 2. Notify's code.grant kind: the holder's own messages, email on, business kinds to the team who take messages
$nt = (string) file_get_contents("$root/app/lib/Notify.php");
$ok((bool) preg_match("/'code\\.grant'\\s+=> \\['A GO Code we gave you', '[^']*14 days[^\\n]*', 'notice', 'any', 'Your codes', true, true, 'system', 'messages'\\],/", $nt), 'Notify::KINDS has code.grant: notice level, for members and businesses, email on, to who takes messages');

// 3. END_DATES on: Assign keeps an optional end date
$ok(OwnCodes::END_DATES === true, 'END_DATES is on');
$a = OwnCodes::create($pdo, 7, 'https://example.com/fair', 'Chamber fair', 'brand', 'chamber-fair');
$ends = $plus($today, 20);
$ok(str_contains($throws(fn () => OwnCodes::assign($pdo, 7, $a['id'], 'member@example.com', 'x', 'grant', $today)), 'after today') && !OwnCodeLedger::rows($pdo, $a['id']), 'an end date of today is refused, nothing recorded');
$name = OwnCodes::assign($pdo, 7, $a['id'], 'member@example.com', 'Chamber partner, Jan 2027 event', 'grant', $ends);
$g = OwnCodeLedger::openGrant($pdo, $a['id']);
$ok($name === 'member@example.com' && $g && $g['ends_on'] === $ends && (int) $g['list_cents'] === 1495 && str_contains($g['memo'], 'to ' . $ends) && str_contains($g['memo'], 'no journal entry'), 'Assign with an end date: the grant keeps it; the comp memo runs to it at list $14.95, no journal entry (CFO 663)');
$ok((int) OwnCodes::assigned($pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC), $pdo)['grant'] === (int) $g['id'], 'assigned() reads the grant with its end date');

// 4. the tick: told 14 days ahead (once), back to us the day after, told again; recorded in the ledger by the system
Notify::$sent = []; SupportIntake::$got = [];
$ok(OwnCodes::tick($pdo, $plus($ends, -15)) === ['notices' => 0, 'expired' => 0, 'failed' => 0], '15 days before: nothing yet');
$ok(OwnCodes::tick($pdo, $plus($ends, -14)) === ['notices' => 1, 'expired' => 0, 'failed' => 0], '14 days before: the holder is told');
$ok(OwnCodes::tick($pdo, $plus($ends, -2)) === ['notices' => 0, 'expired' => 0, 'failed' => 0] && count(Notify::$sent) === 1, 'told once only');
$m = Notify::$sent[0];
$ok($m['kind'] === 'code.grant' && $m['to'] === ['users' => [20]] && $m['about']['url'] === '/qr/' && str_contains($m['words']['title'], 'trvgo.us/chamber-fair') && str_contains($m['words']['body'], 'yours until ' . $ends), 'the notice: code.grant to the holder, naming the code and its end date');
$ok(!str_contains($m['words']['body'], 'stops opening your page') && str_contains($m['words']['body'], 'no longer change where it opens'), 'its words are true: it comes back to us (where it opens is ours to change), not "stops opening your page"');
$ok(OwnCodes::tick($pdo, $ends)['expired'] === 0, 'on its end date it\'s still theirs');
$ok(OwnCodes::tick($pdo, $plus($ends, 1)) === ['notices' => 0, 'expired' => 1, 'failed' => 0], 'the day after: the tick ends the grant');
$c = OwnCodes::get($pdo, $a['id']);
$rows = OwnCodeLedger::rows($pdo, $a['id']);
$ok($c['owner_user_id'] === null && OwnCodes::assigned($c, $pdo) === null && array_column($rows, 'event') === ['grant', 'notice', 'expired'] && (int) $rows[2]['refers'] === (int) $g['id'] && (int) $rows[2]['by_uid'] === 0, 'it\'s ours again: grant, notice, expired, by the system; the grant row unchanged');
$ok(count(Notify::$sent) === 2 && str_contains(Notify::$sent[1]['words']['title'], 'back with Traversence') && str_ends_with(Notify::$sent[1]['about']['thing'], '-ended'), 'the holder is told it\'s back with us (its own message)');
$ok(SupportIntake::$got === [], 'nothing failed: no ticket');

// 5. Undo of the expiry: given back with no end date, recorded, told; a second press refused
$x = OwnCodes::lastExpired($pdo, $c);
$ok($x && $x['expired']['event'] === 'expired' && (int) $x['grant']['id'] === (int) $g['id'], 'the drawer offers Undo of the expiry (lastExpired)');
$ok(OwnCodes::unexpire($pdo, 7, $a['id']) === 'member@example.com', 'Undo gives it back to the account');
$c = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $a['id'])->fetch(PDO::FETCH_ASSOC);
$rows = OwnCodeLedger::rows($pdo, $a['id']);
$ng = OwnCodeLedger::openGrant($pdo, $a['id']);
$ok((int) $c['owner_user_id'] === 20 && array_column($rows, 'event') === ['grant', 'notice', 'expired', 'reversal', 'grant'] && (int) $rows[3]['refers'] === (int) $rows[2]['id'] && (int) $rows[3]['by_uid'] === 7, 'Undo appends a reversal naming the expired row, then a new grant; nothing changed in place');
$ok($ng && $ng['ends_on'] === null && (int) $ng['refers'] === (int) $g['id'] && str_contains($ng['memo'], 'until it\'s taken back') && (int) OwnCodes::assigned($c, $pdo)['grant'] === (int) $ng['id'], 'the new grant: no end date, names the grant it gives back, its comp memo open-ended');
$ok(count(Notify::$sent) === 3 && str_contains(Notify::$sent[2]['words']['title'], 'yours again') && str_ends_with(Notify::$sent[2]['about']['thing'], '-restored'), 'the holder is told it\'s theirs again');
$ok(OwnCodes::lastExpired($pdo, $c) === null && $throws(fn () => OwnCodes::unexpire($pdo, 7, $a['id'])) !== '', 'a second Undo is refused (it\'s theirs now)');
$ok(OwnCodes::tick($pdo, $plus($ends, 400)) === ['notices' => 0, 'expired' => 0, 'failed' => 0], 'given back with no end, the tick leaves it alone');
$ok(OwnCodes::unassign($pdo, 7, $a['id']) === 'member@example.com' && OwnCodeLedger::openGrant($pdo, $a['id']) === null, 'and the usual Undo still takes it back');
$ok(OwnCodes::lastExpired($pdo, OwnCodes::get($pdo, $a['id'])) === null, 'taken back by hand: no expiry Undo offered');
// a code given to someone else since its expiry: no Undo of that expiry
$b = OwnCodes::create($pdo, 7, '/plans.php', 'Pizza window');
OwnCodes::assign($pdo, 7, $b['id'], '1234', 'Window cling', 'grant', $plus($today, 3));
OwnCodes::tick($pdo, $plus($today, 4));
OwnCodes::assign($pdo, 7, $b['id'], 'other@example.com', 'Next event', 'grant');
$ok(OwnCodes::lastExpired($pdo, $pdo->query('SELECT * FROM short_codes WHERE id = ' . $b['id'])->fetch(PDO::FETCH_ASSOC)) === null, 'given to someone else since: that expiry has no Undo');
$ok((Notify::$sent[3]['to'] ?? null) === ['entity' => 1234] && (Notify::$sent[3]['about']['url'] ?? '') === '/business/1234', 'a business\'s message goes to the business, linking its portal');

// 6. failures open a ticket (FAILURE-IS-A-TICKET)
$d = OwnCodes::create($pdo, 7, '/plans.php', 'Fail checks');
OwnCodes::assign($pdo, 7, $d['id'], 'other@example.com', 'x', 'grant', $plus($today, 10));
$dg = OwnCodeLedger::openGrant($pdo, $d['id']);
Notify::$sent = []; SupportIntake::$got = []; Notify::$reach = 0;
$r = OwnCodes::tick($pdo, $today);
$ok($r === ['notices' => 0, 'expired' => 0, 'failed' => 1] && !OwnCodeLedger::answered($pdo, (int) $dg['id'], ['notice']), 'a notice that reached nobody: no notice row (words true), counted as failed');
$ok(count(SupportIntake::$got) === 1 && SupportIntake::$got[0]['source'] === 'system' && SupportIntake::$got[0]['id'] === 'own-codes-tell-' . (int) $dg['id'] . '-ending' && str_contains(SupportIntake::$got[0]['detail'], 'https://traversence.com/admin/market/codes/' . $d['id']), 'it opens a ticket through SupportIntake::receive(\'system\', …), with the code\'s page');
Notify::$reach = 1;
$ok(OwnCodes::tick($pdo, $plus($today, 1))['notices'] === 1, 'the next day\'s run tells them');
Notify::$boom = true; SupportIntake::$got = [];
$r = OwnCodes::tick($pdo, $plus($today, 11));
$ok($r['expired'] === 1 && OwnCodes::lastExpired($pdo, OwnCodes::get($pdo, $d['id'])) !== null && count(SupportIntake::$got) === 1 && str_ends_with(SupportIntake::$got[0]['id'], '-ended'), 'Notify failing at the end: the grant still ends, and a ticket says the holder wasn\'t told');
Notify::$boom = false;
OwnCodes::unexpire($pdo, 7, $d['id']);
// a grant that can't be taken back (the ledger write fails): a ticket for the CTO, the run goes on
$e = OwnCodes::create($pdo, 7, '/plans.php', 'Broken grant');
OwnCodes::assign($pdo, 7, $e['id'], 'member@example.com', 'x', 'grant', $plus($today, 2));
$pdo->exec('ALTER TABLE short_codes ADD COLUMN guard INT NULL');
$pdo->exec("CREATE TRIGGER no_release BEFORE UPDATE ON short_codes FOR EACH ROW BEGIN IF NEW.owner_user_id IS NULL AND OLD.owner_user_id IS NOT NULL AND OLD.title = 'Broken grant' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused for the test'; END IF; END");
SupportIntake::$got = [];
$r = OwnCodes::tick($pdo, $plus($today, 3));
$pdo->exec('DROP TRIGGER no_release');
$ok($r['failed'] === 1 && (int) $pdo->query('SELECT owner_user_id FROM short_codes WHERE id = ' . $e['id'])->fetchColumn() === 20 && OwnCodeLedger::openGrant($pdo, $e['id']) !== null, 'a take-back that fails rolls back: still theirs, no expired row');
$ok(count(SupportIntake::$got) === 1 && SupportIntake::$got[0]['id'] === 'own-codes-tick-grant-' . (int) OwnCodeLedger::openGrant($pdo, $e['id'])['id'] && str_contains(SupportIntake::$got[0]['detail'], 'CTO'), 'it opens a ticket for the CTO; the next daily run tries again');
$ok(OwnCodes::tick($pdo, $plus($today, 3))['expired'] === 1, 'the next run ends it');
SupportIntake::$boom = true; SupportIntake::$nogo = [];
OwnCodes::ticket($pdo, 'own-codes-test', 'a test failure', 'detail');
$ok(count(SupportIntake::$nogo) === 1 && str_contains(SupportIntake::$nogo[0], 'its ticket could not be opened'), 'if the ticket can\'t be opened either, the control log\'s No-go records it');
SupportIntake::$boom = false;

// 6b. CTO Tier 4 (move 864) and Release & QA (move 862): one run at a time; take-back under the code's row lock; a message already sent counts as told; the end date by Honolulu's day
$ok(OwnCodes::END_ZONE === 'Pacific/Honolulu' && OwnCodes::endToday() === (new DateTime('now', new DateTimeZone('Pacific/Honolulu')))->format('Y-m-d'), 'the job measures end dates by Pacific/Honolulu\'s date (nothing ends early, whatever hour it runs)');
$ok(str_contains((string) file_get_contents("$root/app/lib/OwnCodes.php"), 'self::tickLocked($pdo, $today ?? self::endToday(), $out)'), 'tick() with no day given uses endToday()');
$h = OwnCodes::create($pdo, 7, '/plans.php', 'Lock check');
OwnCodes::assign($pdo, 7, $h['id'], 'member@example.com', 'x', 'grant', $plus($today, 2));
$p2 = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$p2->query("SELECT GET_LOCK('own_codes_tick', 0)");   // another run holds the job
$r = OwnCodes::tick($pdo, $plus($today, 3));
$ok(!empty($r['busy']) && $r['expired'] === 0 && OwnCodeLedger::openGrant($pdo, $h['id']) !== null, 'two runs at once: the second finds the lock held and does nothing');
$p2->query("SELECT RELEASE_LOCK('own_codes_tick')");
$ok(OwnCodes::tick($pdo, $plus($today, 3))['expired'] === 1 && OwnCodes::tick($pdo, $plus($today, 3))['expired'] === 0, 'once free, one run ends the grant once; a run after it finds nothing');
$ok(count(array_filter(OwnCodeLedger::rows($pdo, $h['id']), fn ($r) => $r['event'] === 'expired')) === 1, 'one expired row for the grant');
$ok(str_contains((string) file_get_contents("$root/app/scripts/own_codes_tick.php"), "if (!empty(\$r['busy'])) { echo \"Already running"), 'the script says "Already running" and exits 0 when the lock is held');
// a staff Assign between the job's read and its take-back: the take-back of the old grant is refused under the lock, nothing wiped
$k = OwnCodes::create($pdo, 7, '/plans.php', 'Race check');
OwnCodes::assign($pdo, 7, $k['id'], 'member@example.com', 'x', 'grant', $plus($today, 2));
$old = OwnCodeLedger::openGrant($pdo, $k['id']);
OwnCodes::unassign($pdo, 7, $k['id']); OwnCodes::assign($pdo, 7, $k['id'], 'other@example.com', 'New partner', 'grant');   // what staff did meanwhile
$tb = new ReflectionMethod('OwnCodes', 'takeBack'); $tb->setAccessible(true);
$res = $tb->invoke(null, $pdo, 0, (int) $k['id'], 'expired', (int) $old['id']);
$kc = $pdo->query('SELECT * FROM short_codes WHERE id = ' . $k['id'])->fetch(PDO::FETCH_ASSOC);
$ok($res === null && (int) $kc['owner_user_id'] === 21 && OwnCodeLedger::openGrant($pdo, $k['id'])['name'] === 'other@example.com' && !in_array('expired', array_column(OwnCodeLedger::rows($pdo, $k['id']), 'event'), true), 'an Assign meanwhile is left alone: no wipe, no expired row; the ledger matches short_codes');
// the take-back waits on the code's row lock (it reads under FOR UPDATE inside its transaction)
OwnCodes::unassign($pdo, 7, $k['id']); OwnCodes::assign($pdo, 7, $k['id'], 'member@example.com', 'x', 'grant', $plus($today, 2));
$p2->exec('SET SESSION innodb_lock_wait_timeout = 2');
$pdo->beginTransaction(); $pdo->query('SELECT id FROM short_codes WHERE id = ' . $k['id'] . ' FOR UPDATE');
$waited = (function () use ($p2, $k) { try { OwnCodes::unassign($p2, 7, (int) $k['id']); return 'ran'; } catch (Throwable $e) { return $e->getMessage(); } })();
$pdo->rollBack();
$ok(str_contains($waited, 'Lock wait'), 'take-back waits on the code\'s row lock held by another (no read outside its transaction)');
// a notice that already went (a run stopped between sending and its ledger row): recorded as told, no ticket
$pdo->exec("CREATE TABLE comms_messages (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40), thing VARCHAR(120), to_user INT)");
$m2 = OwnCodes::create($pdo, 7, '/plans.php', 'Sent before');
OwnCodes::assign($pdo, 7, $m2['id'], 'member@example.com', 'x', 'grant', $plus($today, 10));
$mg = OwnCodeLedger::openGrant($pdo, $m2['id']);
$pdo->prepare("INSERT INTO comms_messages (kind, thing, to_user) VALUES ('code.grant', ?, 20)")->execute(['own-code-grant-' . (int) $mg['id'] . '-ending']);
Notify::$sent = []; SupportIntake::$got = []; Notify::$reach = 0;
$r = OwnCodes::tick($pdo, $today);
Notify::$reach = 1;
$mine = fn (array $xs, string $key) => array_filter($xs, fn ($x) => str_contains((string) ($x[$key] ?? ''), 'own-code-grant-' . (int) $mg['id'] . '-') || str_contains((string) ($x[$key] ?? ''), 'own-codes-tell-' . (int) $mg['id'] . '-'));
$ok(OwnCodeLedger::answered($pdo, (int) $mg['id'], ['notice']) && $mine(array_map(fn ($x) => $x['about'], Notify::$sent), 'thing') === [] && $mine(SupportIntake::$got, 'id') === [], 'a notice already in Notify\'s messages is recorded as told: not sent again, no false ticket');

// 7. the admin: Assign asks an optional end date (no greyed "coming"); the drawer offers Undo of an expiry; act() does it
$tools = require "$root/app/admin/tools.php";
$t = $tools['market/codes'];
$f = OwnCodes::create($pdo, 7, '/plans.php', 'Drawer check');
$dr = $t['get']($pdo, (int) $f['id']);
$as = array_values(array_filter($dr['acts'], fn ($x) => $x['key'] === 'assign'))[0];
$endsAsk = array_values(array_filter($as['asks'], fn ($x) => $x[0] === 'ends_on'))[0];
$ok($endsAsk[2] === 'date' && ($endsAsk[5] ?? '') === 'optional' && $endsAsk[4] === [$plus(gmdate('Y-m-d'), 1), gmdate('Y-m-d', strtotime('+5 years'))] && str_contains($endsAsk[1], 'Ends (optional)') && str_contains($endsAsk[1], 'told 14 days ahead') && !str_contains(json_encode($as), 'coming: codes return'), 'Assign: Ends is an optional date picker (from tomorrow to 5 years), saying they\'re told 14 days ahead; no "End dates (coming)" (PM move 859)');
$kit = (string) @file_get_contents("$root/website/js/admin-kit.js");
if ($kit !== '') $ok(str_contains($kit, "if (q[2] === 'date') return '<label>' + esc(q[1]) + '<input class=\"ak-in\" type=\"date\"") && str_contains($kit, "' min=\"' + esc(q[4][0])"), 'admin-kit draws an action\'s date field as the browser\'s date picker, with its earliest and latest');
$msg = $t['act']($pdo, (int) $f['id'], 'assign', ['email_or_number' => 'member@example.com', 'how' => 'grant', 'ends_on' => $plus($today, 30), 'why' => 'Drawer test'], 7);
$ok(str_contains($msg, 'until ' . $plus($today, 30)) && str_contains($msg, 'told 14 days ahead'), 'Assign\'s answer says until when, and that they\'re told ahead');
$dr = $t['get']($pdo, (int) $f['id']);
$un = array_values(array_filter($dr['acts'], fn ($x) => $x['key'] === 'unassign'))[0] ?? null;
$ok($un && str_contains($un['note'], 'comes back to us by itself after ' . $plus($today, 30)), 'the holder\'s drawer: Undo, and when it comes back by itself');
OwnCodes::tick($pdo, $plus($today, 16));
OwnCodes::tick($pdo, $plus($today, 31));
$dr = $t['get']($pdo, (int) $f['id']);
$ux = array_values(array_filter($dr['acts'], fn ($x) => $x['key'] === 'unexpire'))[0] ?? null;
$ok($ux && str_contains($ux['label'], 'Undo: give it back to member@example.com') && str_contains($ux['note'], 'UTC') && $ux['asks'] === [], 'back with us by its date: the drawer offers Undo: give it back, one press');
$ok(str_contains(json_encode(array_column($dr['timeline'] ?? [], 'text')), 'comes back to us after'), 'the ledger timeline: told it comes back after its date');
$msg = $t['act']($pdo, (int) $f['id'], 'unexpire', [], 7);
$ok(str_starts_with($msg, 'Given back to member@example.com') && (int) $pdo->query('SELECT owner_user_id FROM short_codes WHERE id = ' . $f['id'])->fetchColumn() === 20, 'pressed: given back, and it says so');

// 8. the FAQ says it (R16)
$faq = (string) @file_get_contents("$root/app/ui/faq/080-go-codes-and-short-links/0136-what-are-traversence-s-own-go-codes.md");
$ok(str_starts_with($faq, '### What are Traversence\'s own GO Codes?') && str_contains($faq, '14 days before') && str_contains($faq, 'the day after that date it comes back to us') && str_contains($faq, 'nothing is charged'), 'FAQ 0136: end dates, the message 14 days before, back the day after; still free');

// 9. no money: nothing here charges, invoices or records a payment (R29, R36)
$src = (string) file_get_contents("$root/app/lib/OwnCodes.php") . $ss;
$ok(!preg_match('/\b(QuickBooksPay::\w+|Billing::(charge|renew)\w*|Orders::create|INSERT INTO\s+`?(orders|qr_issued|payments))/i', $src), 'nothing in our codes\' code or the job charges, invoices or makes an order');

echo ($fail ? "$fail of $n FAILED" : "$n ok, all passed") . "\n";
exit($fail ? 1 : 0);
