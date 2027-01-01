<?php
// tools/trvgo-tests/unexpire-lock.php <root> — support #322 C6 (the CTO's follow-up, move 881 on move 873): OwnCodes::unexpire reads
//   the code's row, its payload and the expiry it answers again under the code's row lock (SELECT … FOR UPDATE) inside its
//   transaction, as takeBack does. A change another request made while it waited (a repoint's history) is kept, and an expiry
//   that is no longer the one Staff pressed Undo on is refused, not given back to the older holder.
// <root> holds app/ (the live mirror with the zip laid over). Needs a MySQL or MariaDB (row locks, two connections):
//   TV_TEST_DSN='mysql:host=127.0.0.1;dbname=tv' TV_TEST_USER=t TV_TEST_PASS=t php unexpire-lock.php <root>   (or MYSQL_TEST_DSN/_USER/_PASS)
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (basename($root) === 'app' && is_dir($root . '/lib')) $root = dirname($root);   // the release check passes <root>/app (donewhen.py)
if (!is_file("$root/app/lib/OwnCodes.php")) { fwrite(STDERR, "usage: unexpire-lock.php <root with app/>\n"); exit(2); }
// TV_TEST_*, else the release check's own test database (MYSQL_TEST_*, tools/test-db.json through donewhen.py's testdb.fill)
foreach (['DSN', 'USER', 'PASS'] as $k) if ((getenv('TV_TEST_' . $k) ?: '') === '' && (getenv('MYSQL_TEST_' . $k) ?: '') !== '') putenv('TV_TEST_' . $k . '=' . getenv('MYSQL_TEST_' . $k));
$dsn = getenv('TV_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set TV_TEST_DSN (a MySQL test database), TV_TEST_USER, TV_TEST_PASS (or MYSQL_TEST_*)\n"); exit(2); }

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

// the request under test: its transaction starts only after $before has run, as another request's write landing between
// unexpire's first read and its row lock would
final class LateLockPdo extends PDO { public $before = null;
    public function beginTransaction(): bool { if ($this->before) { $f = $this->before; $this->before = null; $f(); } return parent::beginTransaction(); } }
$pdo = new LateLockPdo($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$other = new PDO($dsn, getenv('TV_TEST_USER') ?: null, getenv('TV_TEST_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);   // another request, its own connection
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
$row = fn (int $id) => $other->query('SELECT * FROM short_codes WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
// a code given to the member with an end date, and back with us the day after it
$expired = function (string $title) use ($pdo, $plus, $today): int {
    $a = OwnCodes::create($pdo, 7, 'https://example.com/' . strtolower(str_replace(' ', '-', $title)), $title);
    OwnCodes::assign($pdo, 7, $a['id'], 'member@example.com', 'Event partner', 'grant', $plus($today, 5));
    OwnCodes::tick($pdo, $plus($today, 6));
    return (int) $a['id'];
};

// 1. the source: the payload and the expiry are read under the row lock, as takeBack does
$s = (string) file_get_contents("$root/app/lib/OwnCodes.php");
$fn = substr($s, strpos($s, 'public static function unexpire('), strpos($s, 'public static function lastExpired(') - strpos($s, 'public static function unexpire('));
$tx = substr($fn, (int) strpos($fn, '$pdo->beginTransaction()'));
$ok(str_contains($tx, "'SELECT * FROM short_codes WHERE id = ?' . self::forUpdate(\$pdo)") && str_contains($tx, '$p = self::payload($c)') && !str_contains(substr($fn, 0, (int) strpos($fn, '$pdo->beginTransaction()')), 'self::payload('), 'unexpire reads the row and its payload under FOR UPDATE inside its transaction, never before it');

// 2. a repoint made while Undo waited for the lock is kept (the old code wrote back the payload it read before the lock)
$id = $expired('Repoint meanwhile');
$ok(OwnCodes::lastExpired($pdo, OwnCodes::get($pdo, $id)) !== null, 'set up: the code came back to us by its end date, with Undo offered');
$pdo->before = function () use ($other, $id) { OwnCodes::repoint($other, 7, $id, 'https://example.com/moved'); };
$ok(OwnCodes::unexpire($pdo, 7, $id) === 'member@example.com', 'Undo gives it back to the member');
$c = $row($id);
$h = OwnCodes::history($c);
$ok($c['target'] === 'https://example.com/moved' && count($h) === 1 && $h[0]['to'] === 'https://example.com/repoint-meanwhile', 'the repoint made meanwhile is kept: it opens the new page and its history still has the old one (what Undo of a repoint reads)');
$ok((int) $c['owner_user_id'] === 20 && (OwnCodes::assigned($c, $other)['name'] ?? '') === 'member@example.com', 'it is the member\'s again, its new grant read from the ledger');

// 3. given to someone else and back with us again while Undo waited: this press is refused, nobody is given it from the older grant
$id = $expired('Regranted meanwhile');
$pdo->before = function () use ($other, $id, $plus, $today) {
    OwnCodes::assign($other, 7, $id, 'other@example.com', 'Next event', 'grant', $plus($today, 7));
    OwnCodes::tick($other, $plus($today, 8));
};
$msg = $throws(fn () => OwnCodes::unexpire($pdo, 7, $id));
$c = $row($id);
$ev = array_column(OwnCodeLedger::rows($other, $id), 'event');
$ok($msg === 'It has been given back already.' && $c['owner_user_id'] === null, 'the expiry Staff pressed Undo on is no longer the newest: refused, and the code stays with us');
$ok($ev === ['grant', 'expired', 'grant', 'expired'], 'nothing was written: no reversal and no grant from the older holder');
$x = OwnCodes::lastExpired($other, $row($id));
$ok($x !== null && $x['grant']['name'] === 'other@example.com', 'the drawer now offers Undo for the newer holder instead');

// 4. a second Undo on another connection, while this one waited: given back once
$id = $expired('Two presses');
$pdo->before = function () use ($other, $id) { OwnCodes::unexpire($other, 7, $id); };
$msg = $throws(fn () => OwnCodes::unexpire($pdo, 7, $id));
$ev = array_column(OwnCodeLedger::rows($other, $id), 'event');
$ok($msg === 'It has been given back already.' && $ev === ['grant', 'expired', 'reversal', 'grant'], 'two presses at once give it back once');

// 5. the plain path is unchanged
$id = $expired('Plain undo');
$ok(OwnCodes::unexpire($pdo, 7, $id) === 'member@example.com' && (int) $row($id)['owner_user_id'] === 20 && OwnCodeLedger::openGrant($other, $id)['ends_on'] === null, 'with nothing in between, Undo gives it back with no end date, as before');

echo ($fail ? "$fail of $n FAILED" : "$n ok, all passed") . "\n";
exit($fail ? 1 : 0);
