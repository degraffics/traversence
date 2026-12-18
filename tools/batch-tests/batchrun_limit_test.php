<?php
// Ticket #2033 (Jason, 2026-12-16 ~14:50 UTC: "fix the limit on batch calls immediately"): the batch month limit is Thresholds
// batch_month_usd, never a constant; the Batch API's own usage-limit refusal sets ONE hold until the reset it names, so later
// submits return the hold's line and no new 0182 incident each try (#1918, #2028). The reopen (the CFO's Tier 4, move 15172):
// batches plus the site's AI stay under the Console limit they share (console_month_usd, 109 standing; the AI keeps its $40),
// batch_month_usd is 69 by default, 0–109, never above the Console limit; a new Console reading lifts a hold too.
// No database, no network.
// Run: php tools/batch-tests/batchrun_limit_test.php [mirror sync-app root] (default: ../traverse-3way-sync/sync-app)
declare(strict_types=1);
$root = rtrim($argv[1] ?? __DIR__ . '/../../../traverse-3way-sync/sync-app', '/') . '/lib/';
$lib = sys_get_temp_dir() . '/batchlimit-test-' . getmypid() . '/lib';
@mkdir($lib, 0777, true);
copy($root . 'BatchRun.php', $lib . '/BatchRun.php');
file_put_contents($lib . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } public static function connection() { return $GLOBALS["pdo"]; } }');
file_put_contents($lib . '/Automation.php', '<?php final class Automation { public static function provider(string $p): ?string { return null; } }');
file_put_contents($lib . '/StagingGate.php', '<?php final class StagingGate { public static function hold(string $u, string $w = "", string $r = "", bool $b = false): ?string { return null; } }');
file_put_contents($lib . '/ApiBalance.php', '<?php final class ApiBalance { public static function stopWhy($p): string { return ""; } }');
file_put_contents($lib . '/AiClient.php', '<?php final class AiClient { public static function claudeKey(): string { return "k"; } public static function monthUsd($p): float { return $GLOBALS["ai_spent"] ?? 0.0; } public static function capUsd(): float { return $GLOBALS["ai_cap"] ?? 40.0; } }');
file_put_contents($lib . '/DocsRepo.php', '<?php final class DocsRepo { public static function now(string $p): ?string { return $GLOBALS["files"][$p] ?? null; } }');
file_put_contents($lib . '/QueueDispatch.php', '<?php final class QueueDispatch { public static function record(PDO $p, int $id, string $s, string $k, string $b, string $r = "", array $x = []): int { $GLOBALS["notes"][] = [$id, $k, $b]; return 1; }
  public static function incident(PDO $p, int $id, string $rule, string $who, string $what, string $ev, string $act, string $by = "", string $role = ""): int { $GLOBALS["notes"][] = [$id, "incident", $what]; return 1; } }');
file_put_contents($lib . '/AuditClock.php', '<?php final class AuditClock { public static function batchPayload(string $j, int $t, float $m, string $by = "pm"): array { return [["jobs" => $j], ""]; } }');
// the setting and the state, as the site keeps them (search_index_state)
file_put_contents($lib . '/Thresholds.php', '<?php final class Thresholds { public static function get($p, string $k) { return $k === "batch_month_usd" ? ($GLOBALS["setting"] ?? 69.0) : ($k === "console_month_usd" ? ($GLOBALS["console"] ?? 109.0) : null); } }');
file_put_contents($lib . '/SearchIndex.php', '<?php final class SearchIndex { public static function state($p, string $k): string { return $GLOBALS["state"][$k] ?? ""; } public static function setState($p, string $k, string $v): void { $GLOBALS["state"][$k] = $v; } }');
putenv('TV_TEST=1');

class StubStmt extends PDOStatement { public $v; public function __construct() {} public function execute($a = null): bool { return true; } public function fetch($m = 0, $o = 0, $x = 0): mixed { return $this->v; } public function fetchColumn($c = 0): mixed { return $this->v; } }
class StubPDO extends PDO {
    public array $log = []; public int $month = 0;
    public function __construct() {}
    #[\ReturnTypeWillChange] public function query($sql, $m = null, ...$a) { $this->log[] = $sql; $s = new StubStmt(); $s->v = str_contains($sql, 'GET_LOCK') ? 1 : (str_contains($sql, 'SUM(COALESCE') ? $this->month : null); return $s; }
    #[\ReturnTypeWillChange] public function prepare($sql, $o = []) { $this->log[] = $sql; $s = new StubStmt(); $s->v = false; return $s; }
    public function lastInsertId($n = null): string|false { return '7'; }
    public function sqls(): string { return implode("\n", $this->log); }
}
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
require $lib . '/BatchRun.php';

$job = json_encode(['id' => 'a', 'ticket' => 1918, 'model' => 'claude-haiku-5-5', 'max_tokens' => 1000, 'prompt' => 'hi']);
$GLOBALS['files'] = ['r/j.jsonl' => $job]; $GLOBALS['state'] = []; $GLOBALS['setting'] = 69.0;
$run = function (callable $api, int $month = 0, int $ticket = 1918) {
    $GLOBALS['pdo'] = $pdo = new StubPDO(); $pdo->month = $month; $GLOBALS['notes'] = []; $GLOBALS['calls'] = 0;
    BatchRun::$fake = function ($m, $u, $j) use ($api) { $GLOBALS['calls']++; return $api($m, $u, $j); };
    return [BatchRun::submit($pdo, 'r/j.jsonl', $ticket, 1.0, 'test'), $pdo];
};
$incidents = fn () => count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'incident'));

// 1. the limit is the setting
$t(BatchRun::capUsd(new StubPDO()) === 69.0 && BatchRun::consoleUsd(new StubPDO()) === 109.0, 'the limits are Thresholds batch_month_usd (69 by default) and console_month_usd (109)');
[$why] = $run(fn () => [200, json_encode(['id' => 'msgbatch_1'])], 60000000);
$t($why === '', 'at $60 spent a batch is sent (the old $50 constant would have refused it)');
$t(str_contains($GLOBALS['notes'][0][2] ?? '', 'of $69') && str_contains($GLOBALS['notes'][0][2] ?? '', 'Console\'s $109'), 'the start note names the month\'s limit and the Console limit from the settings');
$GLOBALS['setting'] = 50.0;
[$why, $pdo] = $run(fn () => [200, json_encode(['id' => 'msgbatch_2'])], 60000000);
$t(str_contains($why, 'batch limit is $50.00') && !str_contains($pdo->sqls(), 'INSERT INTO') && $GLOBALS['calls'] === 0, 'a lower setting refuses before anything is reserved or sent');
$GLOBALS['setting'] = 69.0;

// 1b. the reopen's (1): batches plus the site's AI never pass the Console limit; the AI keeps its month's cap
$GLOBALS['setting'] = 109.0;   // even with the batch limit at the Console's own figure
[$why, $pdo] = $run(fn () => [200, json_encode(['id' => 'msgbatch_c'])], 69000000);
$t(str_contains($why, 'Console limit is $109.00') && str_contains($why, 'keeps $40.00') && !str_contains($pdo->sqls(), 'INSERT INTO') && $GLOBALS['calls'] === 0, 'batch $69 + the AI\'s $40 kept: refused before anything is reserved or sent (the AI is never starved)');
[$why] = $run(fn () => [200, json_encode(['id' => 'msgbatch_d'])], 68000000);
$t($why === '', 'batch $68 + the AI\'s $40 + this one\'s cents: sent');
$GLOBALS['ai_spent'] = 50.0;   // the AI past its own cap (it can't, but its spend counts when more)
[$why] = $run(fn () => [200, json_encode(['id' => 'msgbatch_e'])], 60000000);
$t(str_contains($why, 'keeps $50.00'), 'the AI\'s spend counts when it is more than its cap');
$GLOBALS['ai_spent'] = 0.0;
$t(abs(BatchRun::limitUsd(new StubPDO()) - 69.0) < 1e-9, 'limitUsd: 109 less the AI\'s 40 = 69, the batches\' share');
$GLOBALS['console'] = 200.0; $t(abs(BatchRun::limitUsd(new StubPDO()) - 109.0) < 1e-9, 'limitUsd: the batch limit when the Console leaves more'); $GLOBALS['console'] = 109.0;
$GLOBALS['setting'] = 69.0;

// 2. the API's usage-limit refusal: one hold, one incident
$limit = json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'You have reached your specified API usage limits. You will regain access on 2027-01-01 at 00:00 UTC.']]);
[$why, $pdo] = $run(fn () => [400, $limit]);
$h = json_decode($GLOBALS['state'][BatchRun::HOLD] ?? '', true);
$t(is_array($h) && (int) $h['until'] === gmmktime(0, 0, 0, 1, 1, 2027), 'the refusal sets one hold until the reset it names (2027-01-01 00:00 UTC)');
$t($incidents() === 1 && str_contains($pdo->sqls(), 'cost_micros = 0'), 'the first refusal: one incident, booked at $0');
$t(str_contains($why, 'wait until 2027-01-01 00:00 UTC'), 'it says the hold\'s line');
for ($i = 0; $i < 3; $i++) { [$why, $pdo] = $run(fn () => [400, $limit]); }
$t($incidents() === 0 && $GLOBALS['calls'] === 0 && !str_contains($pdo->sqls(), 'INSERT INTO') && str_contains($why, 'Batch API refused'), 'later submits return the hold\'s line: no call, no ledger row, no new incident');
[$why] = $run(fn () => [400, $limit], 0, 2028);
$t($incidents() === 0 && str_contains($why, 'wait until'), 'the hold covers every ticket (#2028 too)');
$dw = BatchRun::submitDraft(new StubPDO(), 1918, ['id' => 'draft-1918', 'ticket' => 1918, 'prompt' => 'x'], 1.0);   // since 2026-12-18 the old queue's drafts are stopped first (BatchRun::$oldQueueOff)
$t(str_contains($dw, 'wait until') || (property_exists('BatchRun', 'oldQueueOff') && BatchRun::$oldQueueOff !== '' && $dw === BatchRun::$oldQueueOff), 'a PM draft batch waits on the same hold, or is stopped with the old queue');

// 3. its way back: changing the setting lifts it; it ends by itself at its moment
$t(BatchRun::held(new StubPDO()) !== null && (float) ($h['console'] ?? 0) === 109.0, 'the hold keeps the Console limit it was set under');
$GLOBALS['console'] = 120.0;
$t(BatchRun::held(new StubPDO()) === null, 'a new Console reading (console_month_usd) lifts the hold');
$GLOBALS['console'] = 109.0;
[$why] = $run(fn () => [400, $limit]);
$GLOBALS['setting'] = 60.0;
$t(BatchRun::held(new StubPDO()) === null, 'changing batch_month_usd lifts the hold');
[$why] = $run(fn () => [200, json_encode(['id' => 'msgbatch_3'])]);
$t($why === '' && $GLOBALS['calls'] === 1, 'and batches go again');
$GLOBALS['state'][BatchRun::HOLD] = json_encode(['until' => time() - 1, 'why' => 'x', 'at' => 'y', 'cap' => 60.0]);
$t(BatchRun::held(new StubPDO()) === null, 'a hold past its moment is gone');

// 4. limitReset: pure
$now = gmmktime(15, 0, 0, 12, 16, 2026);
$t(BatchRun::limitReset('You have reached your specified API usage limits. You will regain access on 2027-01-01 at 00:00 UTC.', $now) === gmmktime(0, 0, 0, 1, 1, 2027), 'the named reset is read');
$t(BatchRun::limitReset('You have reached your specified API usage limits.', $now) === gmmktime(0, 0, 0, 1, 1, 2027), 'no date named: the first of next month, UTC');
$t(BatchRun::limitReset('rate_limit_error: slow down', $now) === null && BatchRun::limitReset('This API key is not scoped to a workspace', $now) === null, 'other refusals are not the usage limit');
// another 4xx still opens its incident each time, as before
$GLOBALS['state'] = [];
[$why] = $run(fn () => [400, json_encode(['error' => ['message' => 'bad key scope']])]);
$t($incidents() === 1 && !isset($GLOBALS['state'][BatchRun::HOLD]) && str_contains($why, 'bad key scope'), 'another 4xx: its incident, no hold');

// 5. the register and the other reader
$th = file_get_contents($root . 'Thresholds.php');
$t((bool) preg_match("/'batch_month_usd' => \\[[^\\n]*'number', 69\\.0, 0\\.0, 109\\.0, 1\\.0, 'USD'/", $th), 'Thresholds lists batch_month_usd: 69, 0–109, USD (the reopen\'s (2))');
$t((bool) preg_match("/'console_month_usd' => \\[[^\\n]*'number', 109\\.0, 0\\.0, 500\\.0, 1\\.0, 'USD', [^\\n]*stands every month, January 2027 included/", $th) && !str_contains($th, 'for December'), 'Thresholds records 109 as the standing Console limit, not "for December" (the reopen\'s (3))');
$t(str_contains($th, "\$key === 'batch_month_usd' && \$v > (float) self::get(\$pdo, 'console_month_usd')"), 'batch_month_usd can never be set above the Console limit');
$ab = file_get_contents($root . 'ApiBalance.php');
$t(str_contains($ab, 'BatchRun::limitUsd($pdo)') && !str_contains($ab, 'BatchRun::CAP_USD'), 'ApiBalance\'s earmark reads the effective limit (BatchRun::limitUsd)');
$src = file_get_contents($root . 'BatchRun.php');
$t(!str_contains($src, '$50') || substr_count($src, '$50') === 1 && str_contains($src, 'was the $50 of 0180\'s note'), 'no "the batch\'s $50" wording left (the reopen\'s (4))');
$t(substr_count($src, 'self::CAP_USD') === 1 && !preg_match('/\breadonly\b|\benum\s+\w|\bnever\b\s*\{|\(\.\.\.\)/', $src), 'CAP_USD is only capUsd()\'s fallback; PHP 8.0 only');
array_map('unlink', glob($lib . '/*.php')); @rmdir($lib);
echo $fail ? "$fail failing\n" : "all passed\n"; exit($fail ? 1 : 0);
