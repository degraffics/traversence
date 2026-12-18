<?php
// Ticket #286 (CFO Tier 4, item 3): BatchRun run against stand-ins, so the money path's behaviour is tested, not its text:
// the cap boundary, a 4xx booked at $0, a timeout or 5xx keeping its reserve, a refusal before any request booked at $0,
// a duplicate refused, a double settle recorded once, a late timeout settled at the real cost. No database, no network.
// Run: php tools/batch-tests/batchrun_run_test.php [path/to/BatchRun.php, or a sync-app root] (default: the live mirror's,
// ../traverse-3way-sync/sync-app: #286's old build folder has no MIN_TRIES, #2033 r2)
declare(strict_types=1);
$real = $argv[1] ?? __DIR__ . '/../../../traverse-3way-sync/sync-app/lib/BatchRun.php';
if (is_dir($real)) $real = rtrim($real, '/') . '/lib/BatchRun.php';
$lib = sys_get_temp_dir() . '/batchrun-test-' . getmypid() . '/lib';
@mkdir($lib, 0777, true);
copy($real, $lib . '/BatchRun.php');
// stand-ins for what BatchRun requires (the real ones need a database or the network)
file_put_contents($lib . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } public static function connection() { return $GLOBALS["pdo"]; } }');
file_put_contents($lib . '/Automation.php', '<?php final class Automation { public static function provider(string $p): ?string { return $GLOBALS["paused"] ?? null; } }');
file_put_contents($lib . '/StagingGate.php', '<?php final class StagingGate { public static function hold(string $u, string $w = "", string $r = "", bool $b = false): ?string { return $GLOBALS["held"] ?? null; } }');
file_put_contents($lib . '/AiClient.php', '<?php final class AiClient { public static function claudeKey(): string { return $GLOBALS["key"] ?? "k"; } public static function monthUsd($p): float { return 0.0; } public static function capUsd(): float { return 40.0; } }');
file_put_contents($lib . '/ApiBalance.php', '<?php final class ApiBalance { public static function stopWhy($p): string { return ""; } }');   // the balance's floor: not this test's (#1126 r3)
file_put_contents($lib . '/DocsRepo.php', '<?php final class DocsRepo { public static function now(string $p): ?string { return $GLOBALS["files"][$p] ?? null; } public static function saveAnswer(string $p, string $t, string $m): array { return ["ok" => true]; } }');
file_put_contents($lib . '/QueueDispatch.php', '<?php final class QueueDispatch { public static function record(PDO $p, int $id, string $s, string $k, string $b, string $r = "", array $x = []): int { $GLOBALS["notes"][] = [$id, $k, $b]; return 1; }
  public static function incident(PDO $p, int $id, string $rule, string $who, string $what, string $ev, string $act, string $by = "", string $role = ""): int { $GLOBALS["notes"][] = [$id, "incident", $what]; return 1; } }');
file_put_contents($lib . '/AuditClock.php', '<?php final class AuditClock { public static function batchPayload(string $j, int $t, float $m, string $by = "pm"): array { return $t < 1 || $m <= 0 || $m > 50 ? [[], "bad request"] : [["jobs" => $j, "ticket" => (string) $t, "max_usd" => (string) $m, "by" => $by], ""]; } }');
putenv('TV_TEST=1');

/** A PDO that records every statement and answers the few queries BatchRun makes. */
class StubStmt extends PDOStatement { public $v; public $rc = 1; public function __construct() {} public function execute($a = null): bool { return true; } public function fetch($m = 0, $o = 0, $x = 0): mixed { return $this->v; } public function fetchColumn($c = 0): mixed { return $this->v; } public function fetchAll($m = 0, ...$a): array { return $this->v ?? []; } public function rowCount(): int { return $this->rc; } }
class StubPDO extends PDO {
    public array $log = []; public int $month = 0; public $open = false; public int $rc = 1; public ?int $rcSettle = null; public array $due = [];
    public function __construct() {}
    private function stmt(string $sql, array $a = []): StubStmt {
        $this->log[] = [$sql, $a]; $s = new StubStmt();
        if (str_contains($sql, 'GET_LOCK')) $s->v = 1;
        elseif (str_contains($sql, 'SUM(COALESCE')) $s->v = $this->month;
        elseif (preg_match('/ticket = \? AND jobs_path (= \?|IN \()/', $sql)) $s->v = $this->open;
        elseif (str_starts_with(ltrim($sql), 'UPDATE')) $s->rc = $this->rc;
        elseif (str_contains($sql, "status = 'sent' AND next_at")) $s->v = $this->due;
        elseif (str_contains($sql, "status = 'sending'")) $s->v = [];
        return $s;
    }
    #[\ReturnTypeWillChange] public function query($sql, $m = null, ...$a) { return $this->stmt($sql); }
    #[\ReturnTypeWillChange] public function prepare($sql, $o = []) { $self = $this; return new class($self, $sql) extends StubStmt { public function __construct(public $p, public $q) {} public function execute($a = null): bool { $this->p->log[] = [$this->q, (array) $a]; $this->p->last = $this->q; return true; } public function fetch($m = 0, $o = 0, $x = 0): mixed { return preg_match('/ticket = \? AND jobs_path (= \?|IN \()/', $this->q) ? $this->p->open : false; } public function rowCount(): int { if (!str_starts_with(ltrim($this->q), 'UPDATE')) return 1; return str_contains($this->q, "status = 'done'") && $this->p->rcSettle !== null ? $this->p->rcSettle : $this->p->rc; } }; }
    public function lastInsertId($n = null): string|false { return '7'; }
    public ?string $last = null;
    public function sqls(): string { return implode("\n", array_map(fn ($l) => $l[0], $this->log)); }
}
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
require $lib . '/BatchRun.php';

$job = json_encode(['id' => 'a', 'ticket' => 286, 'model' => 'claude-haiku-5-5', 'max_tokens' => 1000, 'prompt' => 'hi']);
$run = function (callable $api, array $o = []) use ($job) {
    $GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $GLOBALS['files'] = ['r/j.jsonl' => $job]; $GLOBALS['key'] = 'k'; $GLOBALS['held'] = null;
    foreach ($o as $k => $v) { if (property_exists($pdo, $k)) $pdo->$k = $v; else $GLOBALS[$k] = $v; }
    BatchRun::$fake = $api;
    $why = BatchRun::submit($pdo, 'r/j.jsonl', 286, 1.0, 'test');
    return [$why, $pdo];
};
// sent: reserve, send, start on the ticket
[$why, $pdo] = $run(fn ($m, $u, $j) => [200, json_encode(['id' => 'msgbatch_x', 'processing_status' => 'in_progress'])]);
$t($why === '' && str_contains($pdo->sqls(), "status = 'sent'") && $GLOBALS['notes'][0][1] === 'start', 'a good submit is sent and starts on the ticket');
$t(str_contains($pdo->sqls(), 'GET_LOCK') && str_contains($pdo->sqls(), 'RELEASE_LOCK'), 'the lock is taken and released');
// the API's 4xx: books $0
[$why, $pdo] = $run(fn ($m, $u, $j) => [400, json_encode(['error' => ['message' => 'bad key scope']])]);
$t(str_contains($why, 'bad key scope') && str_contains($pdo->sqls(), 'cost_micros = 0') && !str_contains($pdo->sqls(), 'cost_micros = est_micros'), 'a 4xx books $0 and says the API\'s own line');
// a timeout (0) and a 5xx keep the reserve
foreach ([0, 503] as $c) { [$why, $pdo] = $run(fn ($m, $u, $j) => [$c, 'x']); $t(str_contains($pdo->sqls(), 'cost_micros = est_micros') && !str_contains($pdo->sqls(), 'cost_micros = 0') && $GLOBALS['notes'][0][1] === 'incident', "code $c keeps the reserve and opens an incident"); }
// refused before any request: no key, held on staging: $0
[$why, $pdo] = $run(fn ($m, $u, $j) => [200, '{}'], ['key' => '']);
$t(str_contains($pdo->sqls(), 'cost_micros = 0') && !str_contains($pdo->sqls(), 'cost_micros = est_micros'), 'no key: refused before any request, $0');
// the cap: the month's $50, and the request's own limit
[$why, $pdo] = $run(fn ($m, $u, $j) => [200, '{}'], ['month' => (int) (BatchRun::CAP_USD * 1e6) - 1]);   // #2033: the cap is Thresholds batch_month_usd (CAP_USD its fallback)
$t(str_contains($why, 'limit') && !str_contains($pdo->sqls(), 'INSERT INTO'), 'the month\'s batch limit stops a submit that would pass it');
[$why, $pdo] = $run(fn ($m, $u, $j) => [200, json_encode(['id' => 'b'])], ['month' => 0]);
$t($why === '', 'an empty month sends');
[$why, $pdo] = $run(fn ($m, $u, $j) => [200, json_encode(['id' => 'b'])], ['month' => 49000000]);
$t($why === '', 'a month with room for the estimate still sends (the estimate here is about $0.0006)');
// a file already out is not sent twice
[$why, $pdo] = $run(fn ($m, $u, $j) => [200, '{}'], ['open' => ['batch_id' => 'msgbatch_old', 'status' => 'sent']]);
$t(str_contains($why, 'already out') && !str_contains($pdo->sqls(), 'INSERT INTO'), 'a duplicate submit is refused before anything is reserved');
// a job that names another ticket, or a file not on main
$GLOBALS['pdo'] = $p2 = new StubPDO(); $GLOBALS['files'] = ['r/j.jsonl' => json_encode(['id' => 'a', 'ticket' => 5, 'prompt' => 'x'])]; BatchRun::$fake = fn () => [200, '{}'];
$t(str_contains(BatchRun::submit($p2, 'r/j.jsonl', 286, 1.0), 'ticket 5'), 'a job of another ticket is refused');
// the tick settles once: a second settle (rowCount 0) records nothing
$batchBody = json_encode(['processing_status' => 'ended', 'results_url' => 'https://r/u']);
$answers = json_encode(['custom_id' => 'a', 'result' => ['type' => 'succeeded', 'message' => ['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 1000, 'output_tokens' => 500], 'content' => [['type' => 'text', 'text' => 'an answer']]]]]);
$due = [['id' => 7, 'ticket' => 286, 'batch_id' => 'msgbatch_x', 'name' => 'j', 'jobs_path' => 'r/j.jsonl', 'jobs' => json_encode(['a' => 'claude-haiku-5-5']), 'tries' => 0, 'created_at' => gmdate('Y-m-d H:i:s'), 'est_micros' => 500000]];
$tick = function (int $rc, ?int $rcSettle = null) use ($batchBody, $answers, $due) {
    $GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $due; $pdo->rc = $rc; $pdo->rcSettle = $rcSettle;
    BatchRun::$fake = fn ($m, $u, $j) => str_contains($u, 'https://r/u') ? [200, $answers] : [200, $batchBody];
    BatchRun::$save = fn ($p, $t, $m) => ['ok' => true];
    return [BatchRun::tick($pdo), $pdo];
};
[$out, $pdo] = $tick(1);
$t(count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'result')) === 1 && str_contains($pdo->sqls(), "status = 'done'"), 'an ended batch is settled and the result recorded once');
[$out, $pdo] = $tick(0);
$t(count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'result')) === 0 && !str_contains($pdo->sqls(), "status = 'done'"), 'a claim that lost the race works on nothing');
[$out, $pdo] = $tick(1, 0);   // the claim wins, the settle loses: nothing is recorded twice
$t(count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'result')) === 0 && str_contains($pdo->sqls(), "status = 'done'") && str_contains(implode(' ', $out), 'already settled'), 'a settle that lost the race records nothing and says it was already settled');
// the backoff and a batch still running
$GLOBALS['pdo'] = $pdo = new StubPDO(); $pdo->due = $due; BatchRun::$fake = fn () => [200, json_encode(['processing_status' => 'in_progress'])];
$o = BatchRun::tick($pdo);
$t(str_contains($pdo->sqls(), 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE)') && str_contains($o[0], 'still in_progress'), 'a batch still running is looked at again later');
// a late timeout after the batch ended settles at the real cost, not the estimate
$late = $due; $late[0]['created_at'] = gmdate('Y-m-d H:i:s', time() - 4 * 3600); $late[0]['tries'] = BatchRun::MIN_TRIES;
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $late; BatchRun::$fake = fn ($m, $u, $j) => str_contains($u, 'https://r/u') ? [200, $answers] : [200, $batchBody]; BatchRun::$save = fn ($p, $t, $m) => ['ok' => false, 'error' => 'GitHub away'];
BatchRun::tick($pdo);
$sql = $pdo->sqls();
$t(!str_contains($sql, "status = 'failed'") && str_contains($sql, "SET error = ?") && count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'incident')) === 1, 'a late save trouble (move 1159) does not end the batch: one incident, and it looks again');
// #604: past its window the looks go hourly; the incident is said once, not every look
$again = $late; $again[0]['error'] = 'late: the answers could not be saved to main: x';
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $again; BatchRun::tick($pdo);
$t(count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'incident')) === 0, 'an already-late batch says nothing new each look');
$t(in_array(BatchRun::LATE_BACKOFF_MIN, array_merge(...array_map(fn ($l) => $l[1], $pdo->log)), true), 'a late batch is looked at hourly');
// #604: after KEEP_DAYS Claude no longer holds the results: it ends then, at the real cost, with an incident
$old = $late; $old[0]['created_at'] = gmdate('Y-m-d H:i:s', time() - (BatchRun::KEEP_DAYS + 1) * 86400);
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $old; BatchRun::tick($pdo);
$sql = $pdo->sqls();
$t(str_contains($sql, "status = 'failed', cost_micros = ?") && !str_contains($sql, 'cost_micros = est_micros') && $GLOBALS['notes'][0][1] === 'incident', 'after the days Claude keeps results it ends at the real cost, with an incident');
// #604: a reach failure backs off and counts a try; held (code -2, not called) waits and counts none
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $due; BatchRun::$fake = fn () => [0, 'Couldn\'t reach Claude (getaddrinfo() thread failed to start).']; $o = BatchRun::tick($pdo);
$t(str_contains($pdo->sqls(), 'SET tries = ?') && !str_contains($pdo->sqls(), "status = 'failed'") && !$GLOBALS['notes'], 'a reach failure backs off, counts a try, ends nothing');
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $late; BatchRun::$fake = fn () => [0, 'Couldn\'t reach Claude (x).']; BatchRun::tick($pdo);
$t(!str_contains($pdo->sqls(), "status = 'failed'") && count(array_filter($GLOBALS['notes'], fn ($n) => $n[1] === 'incident')) === 1, 'a reach failure past its window opens one incident and still does not end the batch');
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $pdo->due = $late; BatchRun::$fake = fn () => [-2, 'Claude is held: x']; BatchRun::tick($pdo);
$t(!str_contains($pdo->sqls(), 'SET tries = ?') && !str_contains($pdo->sqls(), "status = 'failed'") && !$GLOBALS['notes'], 'a held host is not called, uses no try and ends nothing');
// queue move 1158: a site batch's name ('site:draft-374') makes a safe answer folder, and a row put back to 'sent' (tries 0) isn't ended on its first save trouble
$GLOBALS['pdo'] = $pdo = new StubPDO(); $GLOBALS['notes'] = []; $site = $late; $site[0]['name'] = 'site:draft-374'; $site[0]['tries'] = 0; $pdo->due = $site;
BatchRun::$fake = fn ($m, $u, $j) => str_contains($u, 'https://r/u') ? [200, $answers] : [200, $batchBody]; $paths1158 = []; BatchRun::$save = function ($p, $t, $m) use (&$paths1158) { $paths1158[] = $p; return ['ok' => false, 'error' => 'GitHub away']; };
BatchRun::tick($pdo);
$t($paths1158 && $paths1158[0] === 'research/ai-results/site-draft-374/a.md' && !preg_grep('/:/', $paths1158), "a 'site:' batch name saves under site-draft-374");
$t(!str_contains($pdo->sqls(), "status = 'failed'") && str_contains($pdo->sqls(), 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE)'), 'a row put back to sent is looked at again, not ended, on its first save trouble');
// #1488: a run out of time starts no new look; the rows it did not touch stay due (next_at not moved)
$many = [$due[0], array_merge($due[0], ['id' => 8, 'batch_id' => 'msgbatch_y']), array_merge($due[0], ['id' => 9, 'batch_id' => 'msgbatch_z'])];
$GLOBALS['pdo'] = $pdo = new StubPDO(); $pdo->due = $many; $looks = 0; BatchRun::$budget = 0.05;
BatchRun::$fake = function ($m, $u, $j) use (&$looks) { $looks++; usleep(120000); return [200, json_encode(['processing_status' => 'in_progress'])]; };
$o = BatchRun::tick($pdo); BatchRun::$budget = null;
$t($looks === 1 && str_contains(implode(' ', $o), 'Out of time'), 'a run past its budget looks at no further batch and says the rest waits (' . $looks . ' looks)');
@unlink($lib . '/BatchRun.php');
echo $fail ? "$fail failing\n" : "all passed\n"; exit($fail ? 1 : 0);
