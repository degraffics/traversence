<?php
// tools/claim-tests/c4b-read.php <root> — support #322 C4b: reading a business card on the claim page switched on (Jason's
// Tier 5 ruling, 2026-12-30, ticket 322 move 1012: "turn on card reading"). The real AiClient.php and ClaimCard.php from
// <root> (the live mirror with the zip laid over) run against an SQLite stand-in for ai_jobs and ai_features, and a stand-in
// Claude (a local PHP server at ANTHROPIC_BASE_URL: no AI call, no money, R29). Checks:
//   on by default (Haiku, 50 a day, Claude only), its note citing the ruling; a saved off row would hold it off on live, and
//   the release's migration switches that row on, safe twice;
//   with the feature on, a read fills the fields and is counted (ai_jobs, done);
//   the day's runs, the month's AI cap and the API balance's floor each hold it: "type it in instead" (R26), no call, no ticket;
//   a call that fails opens one ticket (claim-card-read) and is counted as failed; a photo with no details opens none;
//   claim-card.js says the held reason without "take it again", and the FAQ says reading is on.
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if (is_dir("$root/lib") && !is_dir("$root/app")) $root = dirname($root);   // the release check passes <root>/app
if (!is_file("$root/app/lib/ClaimCard.php") || !is_file("$root/app/lib/AiClient.php")) { fwrite(STDERR, "usage: c4b-read.php <root with app/lib/ClaimCard.php>\n"); exit(2); }
$fail = 0; $n = 0;
$ok = function (bool $c, string $what) use (&$fail, &$n) { $n++; echo ($c ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$c) $fail++; };

$tmp = sys_get_temp_dir() . '/c4b-' . bin2hex(random_bytes(4));
@mkdir("$tmp/lib/crawler", 0700, true);
copy("$root/app/lib/AiClient.php", "$tmp/lib/AiClient.php");
copy("$root/app/lib/ClaimCard.php", "$tmp/lib/ClaimCard.php");
// stand-ins for what the two files reach (each the shape the real one has)
$stub = [
    'Database' => 'final class Database { public static ?PDO $pdo = null; public static function t(string $t): string { return "`" . $t . "`"; } public static function connection(): PDO { return self::$pdo; } }',
    'Thresholds' => 'final class Thresholds { public static function get(PDO $p, string $k) { return $k === "ai_month_usd" ? 40.0 : null; } }',
    'Automation' => 'final class Automation { public static function feature(PDO $p, string $f): ?string { return null; } public static function provider(string $p): ?string { return null; } }',
    'Staging' => 'final class Staging { public static function allow(string $w): bool { return true; } }',
    'ApiBalance' => 'final class ApiBalance { public static string $why = ""; public static function stopWhy(PDO $p): string { return self::$why; } }',
    'crawler/CrawlService' => 'final class CrawlService { public const FEATURE_WF = []; }',
    'WorkflowSettings' => 'final class WorkflowSettings {}',
    'ServiceHealth' => 'final class ServiceHealth { public static function held(string $u): ?string { return null; } }',
    'ClaudeCalls' => 'final class ClaudeCalls { public static function after(...$a): void {} }',
    'SupportIntake' => 'final class SupportIntake { public static array $got = []; public static function receive(string $s, array $p, ?PDO $pdo = null): array { self::$got[] = $p; return ["id" => 1, "ticket_no" => "T-1", "created" => true]; } }',
    'Store' => 'final class Store { public static function claimsRoot(): string { return sys_get_temp_dir(); } }',
    'Claims' => 'final class Claims { public static function listing(PDO $p, int $id): ?array { return null; } }',
    'Gemini' => 'final class Gemini { public static function refused(string $k): ?string { return "private"; } }',
];
foreach ($stub as $f => $code) file_put_contents("$tmp/lib/$f.php", "<?php\n$code\n");

// the stand-in Claude: answers /v1/messages as the mode file says (ok: a card read; empty: nothing on it; down: a 500)
file_put_contents("$tmp/claude.php", '<?php $m = trim((string) @file_get_contents(__DIR__ . "/mode")); header("content-type: application/json");
if ($m === "down") { http_response_code(500); echo json_encode(["error" => ["message" => "overloaded"]]); return; }
$d = $m === "empty" ? ["name" => "", "person" => "", "phone" => "", "email" => "", "street" => "", "town" => "", "state" => "", "website" => ""]
   : ["name" => "Ruby\'s Diner", "person" => "Ruby R", "phone" => "928-555-0142", "email" => "owner@rubys.com", "street" => "123 N Main St", "town" => "St. Johns", "state" => "AZ", "website" => "rubysdiner.com"];
echo json_encode(["content" => [["type" => "text", "text" => json_encode($d)]], "stop_reason" => "end_turn", "usage" => ["input_tokens" => 900, "output_tokens" => 60]]);');
$port = 18000 + random_int(0, 999);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$tmp/claude.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($srv, $tmp) { @proc_terminate($srv); foreach (glob("$tmp/{,lib/,lib/crawler/}*", GLOB_BRACE) ?: [] as $f) if (is_file($f)) @unlink($f); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$mode = fn (string $m) => file_put_contents("$tmp/mode", $m);
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key'); putenv("ANTHROPIC_BASE_URL=http://127.0.0.1:$port");

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);
$pdo->sqliteCreateFunction('CURDATE', fn () => date('Y-m-d'), 0);
$pdo->exec('CREATE TABLE ai_jobs (id INTEGER PRIMARY KEY, kind TEXT, ref_id INT DEFAULT 0, provider TEXT, model TEXT, status TEXT, attempts INT, result TEXT, error TEXT, tokens_in INT, tokens_out INT, cost_micros INT NOT NULL DEFAULT 0, charged_to TEXT, created_by INT, started_at TEXT, done_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, tokens_cached INT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE ai_features (feature TEXT PRIMARY KEY, enabled INT, model TEXT, per_day INT, month_usd REAL, searches INT, provider TEXT, updated_by INT, updated_at TEXT)');
require "$tmp/lib/Database.php"; Database::$pdo = $pdo;
require "$tmp/lib/AiClient.php"; require "$tmp/lib/ClaimCard.php"; require_once "$tmp/lib/SupportIntake.php"; require_once "$tmp/lib/ApiBalance.php";
$fresh = function () { (new ReflectionProperty(AiClient::class, 'featRows'))->setValue(null, null); };   // as setFeature does: read the rows again
$jobs = fn (string $st = '') => (int) $pdo->query("SELECT COUNT(*) FROM ai_jobs WHERE kind = 'claim_card'" . ($st !== '' ? " AND status = '$st'" : ''))->fetchColumn();
$jpeg = 'not-really-a-jpeg';   // the stand-in doesn't look at it

// ---- the ruling: on by default, its note citing it; the cap, Haiku, 50 a day and Claude only kept
$f = AiClient::FEATURES['claim_card'];
$ok($f[5] === true && $f[2] === 'claude-haiku-5-5' && $f[3] === 50 && $f[4] === 0, 'AiClient: claim_card on by default, Haiku, 50 a day, no web search');
$ok(str_contains($f[1], 'move 1012') && str_contains($f[1], '2026-12-30') && str_contains($f[1], 'turn on card reading') && !str_contains($f[1], 'stays off until it is ruled on'), 'AiClient: its note cites the ruling (Jason, 2026-12-30, ticket 322 move 1012), not "stays off until it is ruled on"');
$ok((AiClient::INPUT['claim_card'] ?? '') === 'private' && (AiClient::ROUTES['claim_card'] ?? []) === ['claude'], 'AiClient: still private input, Claude only (never Gemini, 0164 §0.8)');
$ok(AiClient::feature($pdo, 'claim_card')['enabled'] === true && ClaimCard::reading($pdo) === true, 'no saved row: the code default applies, reading is on');

// ---- a saved off row (System Configuration → AI use) overrides the default on live: the migration switches it on, safe twice
$mig = glob("$root/app/migrations/*claim_card_on_322.sql")[0] ?? (glob(dirname(__DIR__, 2) . '/handoffs/322-c4b/build/app/migrations/*claim_card_on_322.sql')[0] ?? '');
$pdo->exec("INSERT INTO ai_features (feature, enabled, model, per_day, month_usd, searches) VALUES ('claim_card', 0, 'claude-haiku-5-5', 50, 0, 0)"); $fresh();
$ok(ClaimCard::reading($pdo) === false, 'a saved off row holds reading off, whatever the code default (why the release carries a migration)');
if ($mig === '') { $ok(false, 'the migration is found (app/migrations/*claim_card_on_322.sql)'); }
else {
    $sql = (string) file_get_contents($mig);
    $ok(str_contains($sql, 'data_reason') && str_contains($sql, 'Undo') && !preg_match('/\b(DELETE|DROP|ALTER|INSERT)\b/i', preg_replace('/^--.*$/m', '', $sql)), 'migration: names its data_reason and Undo; it only updates (no delete, drop, alter or insert)');
    $run = function () use ($pdo, $sql) { foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); };
    $run(); $fresh();
    $r = $pdo->query("SELECT * FROM ai_features WHERE feature = 'claim_card'")->fetch(PDO::FETCH_ASSOC);
    $ok((int) $r['enabled'] === 1 && (int) $r['per_day'] === 50 && $r['model'] === 'claude-haiku-5-5' && ClaimCard::reading($pdo), 'migration: the off row is switched on, its model and 50 a day kept');
    $run(); $fresh();
    $ok((int) $pdo->query("SELECT COUNT(*) FROM ai_features")->fetchColumn() === 1 && (int) $pdo->query("SELECT enabled FROM ai_features WHERE feature = 'claim_card'")->fetchColumn() === 1, 'migration: safe twice (one row, still on)');
    $pdo->exec("INSERT INTO ai_features (feature, enabled, model, per_day, month_usd, searches) VALUES ('source_terms', 0, 'claude-haiku-5-5', 20, 0, 0)"); $run();
    $ok((int) $pdo->query("SELECT enabled FROM ai_features WHERE feature = 'source_terms'")->fetchColumn() === 0, 'migration: no other feature is touched');
}

// ---- a read fills the fields, and is counted
$pdo->exec("UPDATE ai_features SET per_day = 3 WHERE feature = 'claim_card'"); $fresh();
$mode('ok');
$r = ClaimCard::read($pdo, $jpeg);
$ok($r['state'] === 'read' && $r['fields']['name'] === "Ruby's Diner" && $r['fields']['phone'] === '928-555-0142' && $r['fields']['street'] === '123 N Main St' && $r['fields']['website'] === 'rubysdiner.com', 'on: a read fills the fields (name, phone, street, website)');
$ok($r['fields']['state'] === 'AZ' && $r['fields']['town'] === 'St. Johns' && $r['fields']['email'] === 'owner@rubys.com', 'on: town, state (two letters) and email filled too');
$ok($jobs('done') === 1 && (int) $pdo->query("SELECT cost_micros FROM ai_jobs WHERE kind = 'claim_card'")->fetchColumn() > 0, 'on: the call is recorded with its cost (counted in the month\'s AI cap and the day\'s runs)');
$ok(SupportIntake::$got === [], 'on: a good read opens no ticket');

// ---- a photo with no details: the visitor's photo, not a failure
$mode('empty');
$r = ClaimCard::read($pdo, $jpeg);
$ok($r['state'] === 'failed' && empty($r['held']) && str_contains($r['why'], 'couldn\'t find') && SupportIntake::$got === [], 'a card with nothing on it: type it in instead, no ticket (not a real failure)');

// ---- the day's runs: held, no call, no ticket (R26)
$before = $jobs();
$r = ClaimCard::read($pdo, $jpeg);   // the 3rd run today is past per_day 3? two so far: this one is allowed
$r = ClaimCard::read($pdo, $jpeg);   // now 3 runs: held
$ok($r['state'] === 'failed' && !empty($r['held']) && $r['why'] === 'We can\'t read cards just now.' && $jobs() === $before + 1, 'the day\'s runs reached: held ("We can\'t read cards just now."), nothing sent to Claude');
$ok(SupportIntake::$got === [], 'the day\'s runs reached: no ticket (a limit, not a failure)');

// ---- the month's AI cap: held
$pdo->exec("UPDATE ai_features SET per_day = 0 WHERE feature = 'claim_card'"); $fresh();
$pdo->exec("INSERT INTO ai_jobs (kind, status, provider, cost_micros, created_at) VALUES ('topic_assist', 'done', 'claude', 40010000, '" . date('Y-m-d H:i:s') . "')");
$before = $jobs();
$r = ClaimCard::read($pdo, $jpeg);
$ok($r['state'] === 'failed' && !empty($r['held']) && $jobs() === $before && SupportIntake::$got === [], 'the month\'s AI cap reached: held, nothing sent, no ticket');
$pdo->exec("DELETE FROM ai_jobs WHERE kind <> 'claim_card'");

// ---- the API balance's floor: held
ApiBalance::$why = 'paused: the API balance is at its $2.00 floor';
$r = ClaimCard::read($pdo, $jpeg);
$ok($r['state'] === 'failed' && !empty($r['held']) && $jobs() === $before && SupportIntake::$got === [], 'the API balance at its floor: held, nothing sent, no ticket');
ApiBalance::$why = '';

// ---- switched off again on AI use: off, as before (the photo still kept, typed in)
$pdo->exec("UPDATE ai_features SET enabled = 0 WHERE feature = 'claim_card'"); $fresh();
$ok(ClaimCard::read($pdo, $jpeg)['state'] === 'off', 'switched off on AI use: state off (the page\'s "coming" words), no call');
$pdo->exec("UPDATE ai_features SET enabled = 1 WHERE feature = 'claim_card'"); $fresh();

// ---- a call that really fails: one ticket, counted as failed
$mode('down');
$r = ClaimCard::read($pdo, $jpeg);
$ok($r['state'] === 'failed' && empty($r['held']) && $r['why'] === 'We couldn\'t read that card.', 'Claude down: type it in instead (or take it again)');
$ok(count(SupportIntake::$got) === 1 && (SupportIntake::$got[0]['id'] ?? '') === 'claim-card-read' && (SupportIntake::$got[0]['component'] ?? '') === 'claim' && str_contains((string) (SupportIntake::$got[0]['what'] ?? ''), 'couldn\'t be read'), 'Claude down: one ticket (claim-card-read, the claim component), deduped by its id');
$ok($jobs('failed') >= 1, 'Claude down: the failed call is recorded');

// ---- the page's words
$js = (string) file_get_contents("$root/website/js/claim-card.js");
$ok(str_contains($js, 'card.why') && str_contains($js, 'card.held') && str_contains($js, 'Type your details') && str_contains($js, 'Read from your card — please double-check.') && str_contains($js, 'so customers and search engines always see the same name, address and phone'), 'claim-card.js: the held reason, type it in instead (R26), the read label and the NAP tip');
$faq = (string) @file_get_contents((glob("$root/app/ui/faq/*/2725-*.md") ?: [''])[0]);
$ok(str_contains($faq, 'read your card and fill in the form') && !str_contains($faq, '**coming**') && str_contains($faq, 'Read from your card — please double-check.'), 'FAQ 2725: reading is on (no "coming"), with its double-check mark');
$page = (string) file_get_contents("$root/website/claim.php");
$ok(str_contains($page, '<?php if (!$cardRead): ?>') && str_contains($page, 'on since C4b'), 'claim.php: the "coming" line shows only while reading is off');

echo "$n checks, " . ($n - $fail) . " ok\n";
exit($fail ? 1 : 0);
