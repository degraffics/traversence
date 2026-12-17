<?php
// tools/money-review-tests/ai-caps.php <build app/lib dir> (#728, M09/M10/M11/M25; #43): AI credits and spend caps hold.
//  M09/M10: a database error while counting refuses the ask (credits, the member's backstop, the month's cap, a feature's own count).
//  M11: N parallel asks never take more credits than remain (a control without the lock takes more).
//  M25: a business's cover is held on the business's own spend, so two owners don't each get the whole cover.
//  #43: Gemini's counted spend stops its calls at the prepaid balance.
// The real AiCredits / AiClient / Gemini run against stubs of their neighbours (a temp copy); MariaDB at 127.0.0.1 (tv/tv); no AI call, no money (R29).
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/');
$dir = $argv[3] ?? '';
const DBN = 'ai_caps_test';
function tv_pdo(): PDO { return new PDO('mysql:host=127.0.0.1;dbname=' . DBN, 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }

if (($argv[2] ?? '') === 'worker') {   // php ai-caps.php <lib> worker <dir> <locked|bare> <label>
    require $dir . '/AiCredits.php';
    $pdo = tv_pdo(); $mode = $argv[4];
    $ask = function (array $cr) use ($pdo) {
        usleep(300000);   // the call to Claude: the gap another asker would slip through
        $pdo->prepare("INSERT INTO ai_jobs (kind, status, charged_to, created_by, cost_micros) VALUES ('topic_assist', 'done', ?, 1, 1000)")->execute([(string) $cr['next']]);
        return 'made';
    };
    try {
        if ($mode === 'locked') echo AiCredits::spend($pdo, 1, '', fn ($c) => 'none left', $ask), "\n";
        else { $cr = AiCredits::state($pdo, 1, ''); if (!$cr['next']) throw new InvalidArgumentException('none left'); echo $ask($cr), "\n"; }
    } catch (Throwable $e) { echo 'told: ' . $e->getMessage() . "\n"; }
    exit(0);
}

// ---- the stubs: AiCredits' neighbours, beside a copy of the real file ----
$dir = sys_get_temp_dir() . '/ai-caps-' . getmypid(); @mkdir($dir);
copy("$lib/AiCredits.php", "$dir/AiCredits.php");
file_put_contents("$dir/Database.php", '<?php final class Database { public static function t(string $t): string { return "`" . $t . "`"; } public static function connection(): PDO { return new PDO("mysql:host=127.0.0.1;dbname=' . DBN . '", "tv", "tv", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } }');
file_put_contents("$dir/Billing.php", '<?php final class Billing {
  public const PLANS = ["plus" => ["Plus", "user", 5000, 25, 3, ""]]; public const ADDONS = [];
  public static function current(PDO $p, string $type, int $id, string $kind = ""): ?array { return in_array($type . ":" . $id, explode(",", (string) getenv("AICAPS_PLANS")), true) ? ["id" => 1, "plan" => "plus", "cycle" => "month", "status" => "active"] : null; }
  public static function planPrice(string $plan, string $cycle): int { return 5000; }
  public static function addons(PDO $p, int $sid): array { return []; } }');
file_put_contents("$dir/Thresholds.php", '<?php final class Thresholds { public static function get(PDO $p, string $k) { return ["ai_cover" => 0.5, "ai_free_asks" => (int) getenv("AICAPS_FREE"), "ai_month_usd" => 25.0, "gemini_balance_usd" => 20.0, "gemini_daily" => 1000, "gemini_per_minute" => 15, "gemini_reserve_pct" => 20][$k] ?? null; } }');
file_put_contents("$dir/Team.php", '<?php final class Team { public static function listingsOf(PDO $p, int $uid): array { return in_array($uid, [1, 2], true) && getenv("AICAPS_BIZ") ? [5 => ["role" => "owner", "name" => "Biz"]] : []; } }');
$root = new PDO('mysql:host=127.0.0.1', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('CREATE DATABASE IF NOT EXISTS ' . DBN); $pdo = tv_pdo();
$ok = 0; $n = 0; $t = function (string $w, bool $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'ok   ' : 'FAIL ') . "$w\n"; };
$reset = function () use ($pdo) { $pdo->exec('DROP TABLE IF EXISTS ai_jobs'); $pdo->exec('CREATE TABLE ai_jobs (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40), status VARCHAR(20), charged_to VARCHAR(30), created_by INT, cost_micros BIGINT NOT NULL DEFAULT 0, provider VARCHAR(20) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)'); };
$php = PHP_BINARY;
$run = function (string $mode) use ($lib, $dir, $php, $reset, $pdo): array {
    $reset(); $ps = []; $pp = [];
    foreach (range(1, 6) as $w) { $ps[$w] = proc_open([$php, __FILE__, $lib, 'worker', $dir, $mode, (string) $w], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['AICAPS_PLANS' => 'user:1', 'AICAPS_FREE' => '0', 'PATH' => getenv('PATH')]); $pp[$w] = $pipes; }
    $out = []; foreach ($ps as $w => $p) { $out[$w] = trim((string) stream_get_contents($pp[$w][1])); proc_close($p); }
    return [(int) $pdo->query("SELECT COUNT(*) FROM ai_jobs WHERE status = 'done'")->fetchColumn(), $out];
};
// M11
[$c0] = $run('bare'); $t('control, no lock: six parallel asks take more than the 3 credits that remain (the defect this closes)', $c0 > 3);
[$c, $out] = $run('locked');
$t("locked: six parallel asks take exactly the 3 credits that remain (took $c)", $c === 3);
$t('locked: the other three are told none is left', count(array_filter($out, fn ($o) => str_starts_with($o, 'told: none left'))) === 3);

// M09 / M10: a database error refuses
putenv('AICAPS_PLANS=user:1'); putenv('AICAPS_FREE=3'); $_ENV['AICAPS_PLANS'] = 'user:1';
require "$dir/AiCredits.php";
$reset();
$cr = AiCredits::state($pdo, 1);
$t('control: with the database healthy the member has a next ask', $cr['next'] === 'free' && $cr['why'] === null);
final class FailingPdo extends PDO { public $break = ''; public function prepare($q, $o = []) { if ($this->break !== '' && str_contains($q, $this->break)) throw new PDOException('simulated database error'); return parent::prepare($q, $o); } public function query($q, $m = null, ...$a) { if ($this->break !== '' && str_contains($q, $this->break)) throw new PDOException('simulated database error'); return parent::query($q, $m, ...$a); } }
$bad = new FailingPdo('mysql:host=127.0.0.1;dbname=' . DBN, 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$bad->break = 'ai_jobs';
$cr = AiCredits::state($bad, 1);
$t('M09: a database error counting the credits refuses the ask (no next, why = error)', $cr['next'] === null && $cr['why'] === 'error');
$t('M09: it is not read as "nothing used" (no free ask offered)', $cr['free_left'] === 0);
$made = false;
try { AiCredits::spend($bad, 1, '', fn ($c) => 'none', function ($c) use (&$made) { $made = true; return 'made'; }); } catch (RuntimeException $e) { $t('M09: spend() refuses with a plain reason on a database error', str_contains($e->getMessage(), 'can\'t check your credits')); }
$t('M09: the ask was never made', $made === false);
$bad->break = 'SUM(cost_micros)';   // only the backstop's spend sum fails; the counts work
$cr = AiCredits::state($bad, 1);
$t('M10: a database error reading the member\'s spend (the backstop) refuses the ask', $cr['next'] === null && $cr['why'] === 'error');
$bad->break = 'subscriptions';   // nothing in the stub reads it; control that an unrelated break changes nothing
$t('control: an unrelated failure changes nothing', AiCredits::state($bad, 1)['next'] === 'free');
$bad->break = '';

// the backstop still holds when healthy: half of the plan's $50 a month = $25
$pdo->exec("INSERT INTO ai_jobs (kind, status, charged_to, created_by, cost_micros) VALUES ('topic_assist', 'done', 'free', 1, 26000000)");
$cr = AiCredits::state($pdo, 1);
$t('M10: the backstop holds a member at half what their plan pays (spent $26 of $25 cover)', $cr['next'] === null && $cr['why'] === 'cover');

// M25: a business's cover is its own, across its owners
putenv('AICAPS_PLANS=listing:5'); putenv('AICAPS_BIZ=1'); putenv('AICAPS_FREE=0');
$reset();
$a = AiCredits::state($pdo, 2);
$t('M25: control, a business plan pays an owner\'s asks', $a['next'] === 'listing:5');
$pdo->exec("INSERT INTO ai_jobs (kind, status, charged_to, created_by, cost_micros) VALUES ('topic_assist', 'done', 'listing:5', 1, 26000000)");   // owner 1 spent $26 on the business's $50 plan
$b = AiCredits::state($pdo, 2);
$t('M25: owner 2 gets no more credits once the business\'s own cover ($25) is spent, whoever spent it', $b['next'] === null && ($b['pots']['listing:5']['left'] ?? -1) === 0);

// #43 / #728: the month's cap and a feature's count, and Gemini's balance, in the real AiClient / Gemini
$d2 = $dir;   // the stubs' own folder: one Database for both
foreach (['AiClient', 'Gemini'] as $f) copy("$lib/$f.php", "$d2/$f.php");
file_put_contents("$d2/Automation.php", '<?php final class Automation { public static function feature(PDO $p, string $f): ?string { return null; } public static function provider(string $p): ?string { return null; } public static function serviceOff(PDO $p, string $s): ?string { return null; } }');
file_put_contents("$d2/Staging.php", '<?php final class Staging { public static function allow(string $w): bool { return true; } }');
file_put_contents("$d2/ApiBalance.php", '<?php final class ApiBalance { public static function stopWhy(PDO $p): string { return ""; } }');
@mkdir("$d2/crawler"); file_put_contents("$d2/crawler/CrawlService.php", '<?php final class CrawlService { public const FEATURE_WF = []; }'); file_put_contents("$d2/WorkflowSettings.php", '<?php final class WorkflowSettings {}');
putenv('ANTHROPIC_API_KEY=test'); putenv('GEMINI_API_KEY=test');
require "$d2/AiClient.php"; require "$d2/Gemini.php";
$reset(); $pdo->exec('DROP TABLE IF EXISTS ai_features'); $pdo->exec('CREATE TABLE ai_features (feature VARCHAR(40), enabled TINYINT, model VARCHAR(60), per_day INT, month_usd DECIMAL(8,2), searches INT)');
[$okc] = AiClient::allow($pdo, 'topic_assist');
$t('control: with the database healthy a feature may ask', $okc === true);
$bad->break = 'ai_jobs'; [$okb, $whyb] = AiClient::allow($bad, 'topic_assist');
$t('M10: a database error reading the month\'s spend refuses the ask (the cap is never read as $0)', $okb === false);
$bad->break = 'WHERE kind = ?';
$t('M10: a database error reading a feature\'s own count refuses it', AiClient::allow($bad, 'topic_assist')[0] === false);
$bad->break = '';
$pdo->exec("INSERT INTO ai_jobs (kind, status, charged_to, created_by, cost_micros, provider) VALUES ('topic_assist', 'done', 'free', 1, 26000000, 'claude')");
$t('M10: the month\'s cap still stops the ask when it is reached', AiClient::allow($pdo, 'topic_assist')[0] === false);

$reset();
$t('#43: Gemini\'s counted spend is priced from tokens (Flash-Lite 1M in + 1M out = $0.50)', Gemini::callMicros('gemini-flash-lite-latest', 1000000, 1000000) === 500000);
$t('#43: with nothing spent Gemini has room (balance $20)', Gemini::room($pdo, true) === null);
$pdo->exec("INSERT INTO ai_jobs (kind, status, cost_micros, provider) VALUES ('page_read', 'done', 19990000, 'gemini')");
$t('#43: just under the balance Gemini still has room', Gemini::room($pdo, true) === null);
$pdo->exec("INSERT INTO ai_jobs (kind, status, cost_micros, provider) VALUES ('page_read', 'done', 10000, 'gemini')");
$w = Gemini::room($pdo, true);
$t('#43: Gemini stops (work waits, no Claude fallback) when the month\'s counted spend reaches the balance', is_string($w) && str_contains($w, 'prepaid balance') && str_contains($w, 'no fallback to Claude'));
$t('#43: Gemini\'s spend counts in dollars', abs(Gemini::monthUsd($pdo) - 20.0) < 1e-9);
$bad->break = 'ai_jobs'; $w = Gemini::room($bad, true);
$t('#43: an uncountable month holds Gemini too', is_string($w) && str_contains($w, 'can\'t be counted'));

echo "\n$ok of $n passed\n";
$pdo->exec('DROP TABLE IF EXISTS ai_jobs'); $pdo->exec('DROP TABLE IF EXISTS ai_features');
exit($ok === $n ? 0 : 1);
