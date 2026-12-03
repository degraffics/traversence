<?php
// Work queue #203: the Twilio Verify number (decisions/0070 §3 and its note of 2026-12-03; app/lib/TwilioVerify.php,
// website/api/twilio-webhook.php). TwilioVerify runs as shipped; Claims, Database and StagingGate are stand-ins (SQLite in
// memory, the claim decisions recorded), so this checks the Verify number's own logic, not MySQL.
//   Run: php tools/listing-tests/twilio-verify.php <the release dir, with app/ and website/>
declare(strict_types=1);
$rel = rtrim($argv[1] ?? '', '/');
if (!is_file($rel . '/app/lib/TwilioVerify.php')) { fwrite(STDERR, "usage: php twilio-verify.php <release dir>\n"); exit(2); }

final class Database {
    public static ?PDO $p = null;
    public static function connection(): PDO { return self::$p ??= new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }
    public static function readEnv(): void {}
}
final class Claims {
    public static array $verified = []; public static array $told = [];
    public static function phone10(?string $s): string { $d = preg_replace('/\D/', '', (string) $s); if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1); return strlen($d) === 10 ? $d : ''; }
    public static function fmtPhone(string $p): string { return strlen($p) === 10 ? sprintf('(%s) %s-%s', substr($p, 0, 3), substr($p, 3, 3), substr($p, 6)) : $p; }
    public static function verify(PDO $pdo, int $id, ?int $admin, string $how, string $note = ''): void { self::$verified[] = [$id, $admin, $how, $note]; $pdo->prepare("UPDATE listing_claims SET status = 'verified' WHERE id = ?")->execute([$id]); }
    public static function listing(PDO $pdo, int $e): ?array { return ['name' => 'Test Diner']; }
    public static function notifyAdmins(PDO $pdo, string $s, string $b): void { self::$told[] = [$s, $b]; }
}
define('TV_STUBS', true);
// the shipped file, its require_once lines pointed at the stand-ins above
$src = file_get_contents($rel . '/app/lib/TwilioVerify.php');
$src = str_replace(["declare(strict_types=1);", "INSERT IGNORE"], ["", "INSERT OR IGNORE"], $src);   // SQLite's words for the stand-in
$src = preg_replace("~^require_once .*$~m", '', $src);
eval('?>' . $src);

$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; if (!$c) { $fails++; echo "FAIL: $what\n"; } }

$pdo = Database::connection();
$pdo->exec("CREATE TABLE listing_claims (id INTEGER PRIMARY KEY, entity_id INT, status TEXT, text_code TEXT, listed_phone TEXT, claimant_phone TEXT, contact_log TEXT, due_at TEXT)");
$pdo->exec(str_replace(['ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'INT UNSIGNED', "KEY twilio_texts_to (to_phone),\n  KEY twilio_texts_claim (claim_id)"], ['', 'INT', 'UNIQUE (sid, to_phone)'],
    preg_replace('/^--.*$/m', '', file_get_contents($rel . '/app/migrations/2026-12-03_twilio_texts.sql'))));
$pdo->exec("INSERT INTO listing_claims VALUES (1, 10, 'managed', 'TV-1234', '9285551000', '', '', '2026-12-05 12:00:00'), (2, 11, 'managed', 'TV-5678', '9285552000', '', '', '2026-12-05 12:00:00'), (3, 12, 'verified', 'TV-9999', '9285553000', '', '', NULL)");

// 1. switched off with no keys: nothing reads as on, nothing live
foreach (TwilioVerify::KEYS as $k) putenv($k);
ok(!TwilioVerify::on(), 'off with no keys');
ok(TwilioVerify::missing() === TwilioVerify::KEYS, 'all three keys named as missing');
ok(!TwilioVerify::live($pdo), 'not live with no keys');
putenv('TWILIO_ACCOUNT_SID=ACtest'); putenv('TWILIO_AUTH_TOKEN=secret-token');
ok(!TwilioVerify::on(), 'off with two keys of three');
putenv('TWILIO_VERIFY_NUMBER=+19285550100');
ok(TwilioVerify::on(), 'on with all three');
ok(TwilioVerify::number() === '(928) 555-0100', 'number formatted');
ok(!TwilioVerify::live($pdo), 'on but not live until a text arrives');

// 2. the signature, against an independent HMAC (Python's, when there is one)
$url = 'https://traversence.com/api/twilio-webhook.php';
$post = ['To' => '+19285550100', 'From' => '+19285551000', 'Body' => 'TV-1234', 'MessageSid' => 'SM1'];
$sig = TwilioVerify::signature($url, $post, 'secret-token');
$py = trim((string) shell_exec('python3 -c ' . escapeshellarg('import hmac,hashlib,base64,sys,json;p=json.loads(sys.argv[1]);s=sys.argv[2]+"".join(k+p[k] for k in sorted(p));print(base64.b64encode(hmac.new(b"secret-token",s.encode(),hashlib.sha1).digest()).decode())') . ' ' . escapeshellarg(json_encode($post)) . ' ' . escapeshellarg($url) . ' 2>/dev/null'));
if ($py !== '') ok($sig === $py, 'signature matches an independent HMAC-SHA1');
ok(TwilioVerify::signed($url, $post, $sig), 'a good signature passes');
ok(!TwilioVerify::signed($url, $post + ['X' => '1'], $sig), 'a changed field fails');
ok(!TwilioVerify::signed($url, $post, ''), 'no signature fails');

// 3. the code in a text
ok(TwilioVerify::code('TV-1234') === 'TV-1234' && TwilioVerify::code('my code is tv 1234 thanks') === 'TV-1234' && TwilioVerify::code('TV1234') === 'TV-1234', 'codes read in their forms');
ok(TwilioVerify::code('hello') === '' && TwilioVerify::code('TV-12') === '', 'no code read where there is none');

// 4. texts
[$o, $r] = TwilioVerify::inbound($pdo, 'SM1', '+19285551000', '+19285550100', 'TV-1234');
ok($o === 'verified' && Claims::$verified[0][0] === 1 && Claims::$verified[0][1] === null && Claims::$verified[0][2] === 'text', 'from the listed number: verified by itself');
ok(str_contains($r, 'TV-1234 is confirmed'), 'reply confirms');
ok(TwilioVerify::live($pdo), 'live once a signed text reached today\'s number');
[$o] = TwilioVerify::inbound($pdo, 'SM1', '+19285551000', '+19285550100', 'TV-1234');
ok($o === 'seen' && count(Claims::$verified) === 1, 'the same message handled once');
[$o, $r] = TwilioVerify::inbound($pdo, 'SM2', '+16025559999', '+19285550100', 'tv 5678');
$c = $pdo->query('SELECT * FROM listing_claims WHERE id = 2')->fetch(PDO::FETCH_ASSOC);
ok($o === 'waiting' && $c['status'] === 'managed', 'from another number: still Managed by owner');
ok($c['claimant_phone'] === '6025559999' && str_contains((string) $c['contact_log'], '(602) 555-9999'), 'sender put on the claim and its log');
ok($c['due_at'] === '2026-12-05 12:00:00', 'the 48-hour due time kept');
ok(count(Claims::$told) === 1 && str_contains(Claims::$told[0][1], '(928) 555-2000'), 'admins told, with the listed phone');
ok(str_contains($r, 'within 48 hours'), 'reply says 48 hours');
[$o, $r] = TwilioVerify::inbound($pdo, 'SM3', '+19285553000', '+19285550100', 'TV-9999');
ok($o === 'no_claim' && str_contains($r, 'support@traversence.com'), 'a decided claim\'s code: no claim, a way forward');
[$o, $r] = TwilioVerify::inbound($pdo, 'SM4', '+19285553000', '+19285550100', 'hi there');
ok($o === 'no_code' && str_contains($r, 'TV-1234'), 'no code: says what to send');
[$o, $r] = TwilioVerify::inbound($pdo, 'SM5', '+19285553000', '+19285550100', 'help');
ok($o === 'help' && str_contains($r, 'STOP'), 'HELP answered');
[$o, $r] = TwilioVerify::inbound($pdo, 'SM6', '+19285553000', '+19285550100', 'STOP');
ok($o === 'stop' && $r === '', 'STOP left to Twilio\'s opt-out, no reply');
ok($pdo->query('SELECT COUNT(*) FROM twilio_texts')->fetchColumn() == 6, 'each message recorded once');

// 4b. code guessing (the CIO's F1): 3 codes in 24 h that match no waiting claim stop the lookups for that sender
foreach (['SM10' => 'TV-0001', 'SM11' => 'TV-0002', 'SM12' => 'TV-0003'] as $sid => $g) TwilioVerify::inbound($pdo, $sid, '+15205550000', '+19285550100', $g);
[$o, $r] = TwilioVerify::inbound($pdo, 'SM13', '+15205550000', '+19285550100', 'TV-5678');
ok($o === 'locked' && str_contains($r, 'support@traversence.com') && strlen($r) < 160, 'fourth code: locked, one reply naming support');
ok(Claims::$verified === [[1, null, 'text', Claims::$verified[0][3]]] && count(Claims::$told) === 1, 'a locked sender reaches no claim, even a real code');
[$o, $r] = TwilioVerify::inbound($pdo, 'SM14', '+15205550000', '+19285550100', 'TV-5678');
ok($o === 'locked' && $r === '', 'then no more replies');
[$o] = TwilioVerify::inbound($pdo, 'SM15', '+16025559999', '+19285550100', 'TV-5678');
ok($o === 'waiting', 'another sender is not locked');
$pdo->exec("UPDATE twilio_texts SET received_at = '2000-01-01 00:00:00' WHERE from_phone = '5205550000'");
[$o] = TwilioVerify::inbound($pdo, 'SM16', '+19285552000', '+19285550100', 'TV-5678');
ok($o === 'verified', 'the lock lasts 24 hours only (and a listed phone still verifies)');
// F3: numbers on texts that reached no claim are blanked after 30 days, as the next text arrives
ok((int) $pdo->query("SELECT COUNT(*) FROM twilio_texts WHERE from_phone = '5205550000'")->fetchColumn() === 0, 'old unclaimed senders forgotten');
ok((int) $pdo->query("SELECT COUNT(*) FROM twilio_texts WHERE from_phone = '9285551000'")->fetchColumn() === 1, 'texts with a claim keep their number');

// 5. the reply
ok(TwilioVerify::twiml('') === '<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 'empty reply: empty Response');
ok(str_contains(TwilioVerify::twiml('a < b & "c"'), '<Message>a &lt; b &amp; &quot;c&quot;</Message>'), 'reply escaped');

// 6. a new number: not live until it gets a text of its own
putenv('TWILIO_VERIFY_NUMBER=+19285550200');
ok(!TwilioVerify::live($pdo), 'a changed number waits for its own text');

echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exit($fails ? 1 : 0);
