<?php
// #605 (queue move 1160): ClaudeCalls: every Claude call logged, judged against its thresholds, raised and cleared as an alarm, and read by the board's card.
// Stand-ins for the database, ServiceHealth, ControlAlarms and AiClient; no network. Run: php tools/batch-tests/claudecalls_test.php [path/to/ClaudeCalls.php]
declare(strict_types=1);
$real = $argv[1] ?? '/home/user/traverse-3way-sync/sync-app/lib/ClaudeCalls.php';
$lib = sys_get_temp_dir() . '/claudecalls-test-' . getmypid() . '/lib'; @mkdir($lib, 0777, true);
copy($real, $lib . '/ClaudeCalls.php');
file_put_contents($lib . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } public static function connection() { return $GLOBALS["pdo"]; } }');
file_put_contents($lib . '/ServiceHealth.php', '<?php final class ServiceHealth { public static function seen(string $u, int $c, $b = "", string $e = "", string $w = ""): void { $GLOBALS["seen"][] = [$c, $w]; }
  public static function answered($p, string $h, string $c): void { $GLOBALS["answered"][] = $h; } public static function classify(int $s, string $b = "", string $e = "", string $h = ""): string { return $s === 0 ? "timeout" : ($s >= 500 ? "server" : ($s === 429 ? "rate" : ($s >= 400 ? "ban" : ""))); } }');
file_put_contents($lib . '/ControlAlarms.php', '<?php final class ControlAlarms { public static function raise(PDO $p, string $k, string $proc, string $lv, string $kind, string $t, string $m = "", string $d = "", string $r = "", array $f = [], bool $e = true): int { $GLOBALS["open"][$k] = $t; $GLOBALS["raised"][] = [$k, $lv, $t]; return 1; }
  public static function openOf(PDO $p, string $k): ?array { return isset($GLOBALS["open"][$k]) ? ["level" => "warning"] : null; } public static function clear(PDO $p, string $k, string $h): bool { unset($GLOBALS["open"][$k]); $GLOBALS["cleared"][] = $k; return true; } }');
file_put_contents($lib . '/AiClient.php', '<?php final class AiClient { public static function capUsd(): float { return 40.0; } public static function callMicros(string $m, int $i, int $o, int $s = 0): int { return (int) ceil($i * 2 + $o * 10); } }');
$GLOBALS['rows'] = []; $GLOBALS['month'] = 0;
class St extends PDOStatement { public $v = []; public $one = null; public function __construct() {} public function execute($a = null): bool { return true; } public function fetch($m = 0, $o = 0, $x = 0): mixed { return $this->one ?? false; } public function fetchAll($m = 0, ...$a): array { return $this->v; } public function fetchColumn($c = 0): mixed { return $this->one; } }
/** answers the call log's queries from $GLOBALS['rows'] (newest last): [result, at, kind, caller, via, cost]. */
class P extends PDO {
    public array $sql = []; public function __construct() {}
    private function st(string $q, array $a = []): St {
        $s = new St(); $this->sql[] = [$q, $a]; $rows = $GLOBALS['rows'];
        if (str_starts_with($q, 'INSERT INTO ai_call_log')) { $GLOBALS['rows'][] = [$a[2], gmdate('Y-m-d H:i:s'), $a[4], $a[0], $a[1], $a[8]]; }
        elseif (str_contains($q, 'SUM(result IN') && !str_contains($q, 'GROUP BY')) { $calls = array_filter($rows, fn ($r) => in_array($r[0], ['ok', 'fail'], true));
            $s->one = ['n' => count($calls), 'f' => count(array_filter($rows, fn ($r) => $r[0] === 'fail')), 'h' => count(array_filter($rows, fn ($r) => $r[0] === 'held')), 'b' => count(array_filter($calls, fn ($r) => $r[4] === 'batch')), 'c' => array_sum(array_column($rows, 5))]; }
        elseif (str_contains($q, 'GROUP BY')) { $s->v = []; }
        elseif (str_contains($q, 'ORDER BY id DESC LIMIT 200')) { $s->v = array_map(fn ($r) => ['result' => $r[0], 'at' => $r[1], 'kind' => $r[2]], array_reverse(array_values(array_filter($rows, fn ($r) => in_array($r[0], ['ok', 'fail'], true))))); }
        elseif (str_contains($q, 'ai_jobs')) { $s->one = $GLOBALS['month']; }
        return $s;
    }
    #[\ReturnTypeWillChange] public function exec($q) { $this->sql[] = [$q, []]; return 0; }
    #[\ReturnTypeWillChange] public function query($q, $m = null, ...$a) { return $this->st($q); }
    #[\ReturnTypeWillChange] public function prepare($q, $o = []) { $self = $this; return new class($self, $q) extends St { public function __construct(public $p, public $q) {} public function execute($a = null): bool { $s = $this->p->st($this->q, (array) $a); $this->v = $s->v; $this->one = $s->one; return true; } }; }
    public function st2(string $q, array $a) { return $this->st($q, $a); }
}
// let the anonymous statement reach the private st()
class PP extends P { public function __construct() {} #[\ReturnTypeWillChange] public function prepare($q, $o = []) { $self = $this; return new class($self, $q) extends St { public function __construct(public $p, public $q) {} public function execute($a = null): bool { $s = $this->p->st2($this->q, (array) $a); $this->v = $s->v; $this->one = $s->one; return true; } }; } }
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
require $lib . '/ClaudeCalls.php';
$reset = function () { $GLOBALS['rows'] = []; $GLOBALS['open'] = []; $GLOBALS['raised'] = []; $GLOBALS['cleared'] = []; $GLOBALS['seen'] = []; $GLOBALS['answered'] = []; $GLOBALS['month'] = 0; $GLOBALS['pdo'] = new PP(); };
$s = fn (int $calls, int $failed, int $streak) => ['calls' => $calls, 'failed' => $failed, 'streak' => $streak, 'last_kind' => 'timeout', 'last_ok' => null, 'batch' => 0, 'held' => 0, 'micros' => 0];

// the thresholds
$t(ClaudeCalls::judge($s(0, 0, 0))[0] === 'none', 'no calls: nothing to judge');
$t(ClaudeCalls::judge($s(3, 3, 3))[0] === 'good', 'three failed calls in a row are a blip, not an alarm');
$t(ClaudeCalls::judge($s(5, 5, ClaudeCalls::FAIL_STREAK))[0] === 'poor', 'the streak line: failures in a row');
$t(ClaudeCalls::judge($s(40, 10, 1))[0] === 'poor' && ClaudeCalls::judge($s(40, 10, 1))[1] === '10 of 40 calls failed in 24 hours', 'the rate line: over a quarter of a day\'s calls (said in words)');
$t(ClaudeCalls::judge($s(40, 8, 1))[0] === 'good', 'a failure rate under the line is fine');
$t(ClaudeCalls::judge($s(8, 4, 1))[0] === 'good', 'a rate over too few calls means nothing');

// after(): a failure reaches ServiceHealth and the log; an answer closes the back-off; a held call is logged, not a failure
$reset();
$k = ClaudeCalls::after('guide', 'ai', 'https://api.anthropic.com/v1/messages', 0, false, 'getaddrinfo() thread failed to start', [], 'claude-haiku-5-5');
$t($k === 'timeout' && count($GLOBALS['seen']) === 1 && $GLOBALS['rows'][0][0] === 'fail' && $GLOBALS['rows'][0][3] === 'guide', 'a reach failure is told to ServiceHealth and logged with its caller');
$k = ClaudeCalls::after('guide', 'ai', 'https://api.anthropic.com/v1/messages', 200, '{}', '', ['usage' => ['input_tokens' => 100, 'output_tokens' => 50]], 'claude-haiku-5-5');
$t($k === '' && $GLOBALS['answered'] === ['api.anthropic.com'] && $GLOBALS['rows'][1][0] === 'ok' && $GLOBALS['rows'][1][5] === 700, 'an answer closes the back-off and logs its cost (100 in, 50 out)');
ClaudeCalls::after('batch', 'batch', 'https://api.anthropic.com/v1/messages/batches', -2, '', '', [], '', 'batch look: held');
$t(end($GLOBALS['rows'])[0] === 'held' && count($GLOBALS['seen']) === 1, 'a call not made (held) is logged as held and is not a failure');

// the alarm: raised at the streak, cleared by the next answer
$reset();
for ($i = 0; $i < ClaudeCalls::FAIL_STREAK - 1; $i++) ClaudeCalls::after('find-it', 'ai', 'https://api.anthropic.com/v1/messages', 503, 'x', '', [], 'claude-haiku-5-5');
$t(!$GLOBALS['raised'], 'one failure short of the streak raises nothing');
ClaudeCalls::after('find-it', 'ai', 'https://api.anthropic.com/v1/messages', 503, 'x', '', [], 'claude-haiku-5-5');
$t(count($GLOBALS['raised']) === 1 && $GLOBALS['raised'][0][0] === ClaudeCalls::KEY && $GLOBALS['raised'][0][1] === 'warning', 'the streak raises one warning on the Claude part');
ClaudeCalls::after('find-it', 'ai', 'https://api.anthropic.com/v1/messages', 200, '{}', '', ['usage' => []], 'claude-haiku-5-5');
$t($GLOBALS['cleared'] === [ClaudeCalls::KEY] && !$GLOBALS['open'], 'an answer clears it ');

// the card
$reset(); $GLOBALS['month'] = 12000000;
$r = ClaudeCalls::reading($GLOBALS['pdo']);
$t($r['band'] === 'good' && $r['reading'] === 30.0 && str_contains($r['reading_text'], '$12.00 of $40.00') && str_contains($r['reading_text'], 'no calls in 24 hours') && $r['live'] === true, 'the card with no calls shows the spend against the cap, honestly');
$reset(); $GLOBALS['month'] = 39000000;
$t(ClaudeCalls::reading($GLOBALS['pdo'])['band'] === 'poor', 'the card is red at 95% of the cap');
$reset(); for ($i = 0; $i < 6; $i++) ClaudeCalls::after('guide', 'ai', 'https://api.anthropic.com/v1/messages', 0, false, 'x', [], 'claude-haiku-5-5');
$r = ClaudeCalls::reading($GLOBALS['pdo']);
$t($r['band'] === 'poor' && str_contains($r['reading_text'], '6 failed calls in a row'), 'the card goes red, in words, on a streak of failures');
@unlink($lib . '/ClaudeCalls.php');
echo $fail ? "$fail failing\n" : "all passed\n"; exit($fail ? 1 : 0);
