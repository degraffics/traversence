<?php
// batch-feeder-test (#2033 r3, Done when item h): "from the moment it is live, batch jobs for #2030's classification, Planning tickets'
// ADR checks and ready Building tickets' drafts run continuously until the promotional balance reads 0 (no waiting dates: work starts
// at once, R38)". BatchFeeder (the site): thinking-only kinds and drafts go by the Batch lane first while the promotional balance lasts
// (TaskCall's flow, TeamRunner's draft with no fast draft: the site's AI pool is never drawn), a batch's end and the drain start the next
// submit (events, never a timer), at most IN_FLIGHT out, within the month's limit, and ONE hold line at $0, said once on #2033.
// health.php's claude_capacity carries batch_first for pm-run's triage (tools/pm-run/test_batch_first_2033.py).
// Fails on the live copy before r3 (no BatchFeeder.php). No database, no network.
// Run: php tools/batch-tests/batch_feeder_test.php [mirror sync-app root] (default: ../traverse-3way-sync/sync-app)
declare(strict_types=1);
$root = rtrim($argv[1] ?? __DIR__ . '/../../../traverse-3way-sync/sync-app', '/') . '/lib/';
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
if (!is_file($root . 'BatchFeeder.php')) { $t(false, 'app/lib/BatchFeeder.php exists (the Batch feeder, item h)'); echo "1 failed\n"; exit(1); }

$lib = sys_get_temp_dir() . '/batchfeeder-test-' . getmypid() . '/lib';
@mkdir($lib, 0777, true);
copy($root . 'BatchFeeder.php', $lib . '/BatchFeeder.php');
file_put_contents($lib . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } }');
file_put_contents($lib . '/BatchRun.php', '<?php final class BatchRun { public static function holdLine($p): string { return $GLOBALS["hold"] ?? ""; } public static function monthMicros($p): int { return (int) (($GLOBALS["month"] ?? 25.02) * 1e6); } public static function limitUsd($p): float { return 69.0; } }');
file_put_contents($lib . '/ApiBalance.php', '<?php final class ApiBalance { public static function report($p): array { return $GLOBALS["bal"]; } public static function stopWhy($p): string { return $GLOBALS["stop"] ?? ""; } }');
file_put_contents($lib . '/AiClient.php', '<?php final class AiClient { public static function claudeKey(): string { return "k"; } }');
file_put_contents($lib . '/SearchIndex.php', '<?php final class SearchIndex { public static function state($p, string $k): string { return $GLOBALS["state"][$k] ?? ""; } public static function setState($p, string $k, string $v): void { $GLOBALS["state"][$k] = $v; } }');
file_put_contents($lib . '/QueueDispatch.php', '<?php final class QueueDispatch { public static function record(PDO $p, int $id, string $s, string $k, string $b, string $r = "", array $x = []): int { $GLOBALS["notes"][] = [$id, $k, $b]; return 1; } }');
file_put_contents($lib . '/TeamRunner.php', '<?php final class TeamRunner { public static function onPlan(PDO $p, int $id): string { $GLOBALS["drafts"][] = $id; $GLOBALS["out"]++; return ""; } }');
file_put_contents($lib . '/GaugeTasks.php', '<?php final class GaugeTasks { public static function gate(PDO $p, array $r): array { return $r["miss"]; } }');
file_put_contents($lib . '/TaskCall.php', '<?php final class TaskCall { public static function gateKindOf(array $m, array $h): string { return in_array("Done when", $m, true) ? "scope" : ""; }
  public static function start(PDO $p, int $id, string $k): string { $GLOBALS["scopes"][] = [$id, $k]; $GLOBALS["out"]++; return ""; } }');

class StubStmt extends PDOStatement { public $v; public function __construct() {} public function fetchColumn($c = 0): mixed { return $this->v; } public function fetchAll($m = 0, ...$a): array { return $this->v; } }
class StubPDO extends PDO {
    public array $log = [];
    public function __construct() {}
    #[\ReturnTypeWillChange] public function query($sql, $m = null, ...$a) {
        $this->log[] = $sql; $s = new StubStmt();
        if (str_contains($sql, 'COUNT(*)')) $s->v = $GLOBALS['out'];
        elseif (str_contains($sql, "stage = 'building'")) $s->v = $GLOBALS['building'];
        else $s->v = $GLOBALS['planning'];
        return $s;
    }
}
require $lib . '/BatchFeeder.php';
$pdo = new StubPDO();
$fresh = function (array $bal, string $hold = '', float $month = 25.02) {
    BatchFeeder::reset(); $GLOBALS['bal'] = $bal; $GLOBALS['hold'] = $hold; $GLOBALS['month'] = $month; $GLOBALS['notes'] = [];
    $GLOBALS['drafts'] = []; $GLOBALS['scopes'] = []; $GLOBALS['out'] = 0; BatchFeeder::$balance = null;
};
$promo = ['known' => true, 'promo_left' => 44.10, 'promo_expired' => false];

// 1. the Batch lane goes first while the promotional balance lasts, for the three kinds (scope: the ADR check; approve; drafts)
$fresh($promo); $GLOBALS['state'] = [];
$t(BatchFeeder::why($pdo) === '', 'with promotional credit left, the month under its limit and no Batch hold, the lane goes first');
$t(BatchFeeder::first($pdo, 'scope') && BatchFeeder::first($pdo, 'approve') && BatchFeeder::first($pdo, 'draft'), 'scope (the ADR manager\'s check), approve and drafts go by the Batch lane first');
$t(!BatchFeeder::first($pdo, 'apply') && !BatchFeeder::first($pdo, 'verify'), 'a step that needs a builder\'s tools (apply, verify) never does');
$c = BatchFeeder::capacity($pdo);
$t($c['batch_first'] === true && str_contains($c['batch_first_why'], 'promotional balance lasts'), 'claude_capacity carries batch_first for pm-run\'s triage (#2030\'s classification)');
$t(count($GLOBALS['notes']) === 1 && $GLOBALS['notes'][0][0] === 2033 && str_contains($GLOBALS['notes'][0][2], 'Batch first'), 'going first is said once on #2033');

// 2. events start the next submit at once: drafts of ready Building tickets first, then Planning tickets missing their scope
$fresh($promo); $GLOBALS['building'] = [101, 102]; $GLOBALS['planning'] = [['id' => 201, 'miss' => ['Done when']], ['id' => 202, 'miss' => []], ['id' => 203, 'miss' => ['Done when']]];
$l = BatchFeeder::feed($pdo, 'batch msgbatch_x ended');
$t($GLOBALS['drafts'] === [101, 102] && $GLOBALS['scopes'] === [[201, 'scope']], 'a batch\'s end feeds up to IN_FLIGHT (3): two drafts, then one scope call; a planned ticket (#202) is skipped');
$t(count($l) === 3 && str_contains($l[0], 'msgbatch_x ended'), 'each submit is a line naming the event that started it');
$fresh($promo); $GLOBALS['out'] = 3; $GLOBALS['building'] = [101];
$t(BatchFeeder::feed($pdo, 'x') === [] && $GLOBALS['drafts'] === [], 'with IN_FLIGHT batches out, nothing more is sent: the next end starts the next');
$t(!preg_grep('/sleep|cron|INTERVAL \d+ MINUTE/i', [file_get_contents($root . 'BatchFeeder.php')]), 'no timer of its own: no sleep, no cadence');

// 3. it stops at the promotional balance reading 0, with ONE hold line, said once
$fresh(['known' => true, 'promo_left' => 0.0, 'promo_expired' => false]); $GLOBALS['building'] = [101];
$w = BatchFeeder::why($pdo);
$t(str_contains($w, 'promotional balance reads $0.00') && !BatchFeeder::first($pdo, 'scope') && !BatchFeeder::first($pdo, 'draft'), 'at $0 the lane stops going first: thinking steps use the plan pool again');
$t(BatchFeeder::feed($pdo, 'x') === [] && $GLOBALS['drafts'] === [], 'at $0 nothing is fed');
BatchFeeder::reset(); BatchFeeder::why($pdo); BatchFeeder::reset(); BatchFeeder::why($pdo);
$t(count($GLOBALS['notes']) === 1 && str_contains($GLOBALS['notes'][0][2], '$0.00'), 'one hold line on #2033, not one a read');
$t(BatchFeeder::capacity($pdo)['batch_first'] === false, 'claude_capacity says batch_first false at $0');
$fresh(['known' => false]);
$t(str_contains(BatchFeeder::why($pdo), 'no Console reading'), 'no balance reading: it holds with the reason');

// 4. it stays within the month's limit (batch_month_usd under the Console limit) and the Batch API's own hold
$fresh($promo, '', 67.5);
$t(str_contains(BatchFeeder::why($pdo), 'under their limit ($69.00'), 'within $2 of the month\'s limit it holds (BatchRun::limitUsd)');
$fresh($promo, 'Not sent: the Batch API refused at 2026-12-17 10:00 UTC with its usage limit');
$t(str_contains(BatchFeeder::why($pdo), 'refused') && !BatchFeeder::first($pdo, 'scope'), 'the Batch API\'s usage hold holds it (one line, BatchRun::holdLine)');

// 5. wired into the paths that exist (the live copies)
$src = fn (string $f) => (string) @file_get_contents($root . $f);
$t(str_contains($src('TaskCall.php'), "BatchFeeder::first(\$pdo, \$kind)) \$lane = 'batch'") && str_contains($src('TaskCall.php'), "if (\$lane !== 'batch' && (\$cap = UsageMeter::capacityWhy"), 'TaskCall: a scope or approve call takes the Batch lane first though the plan pool is free');
$t(str_contains($src('TeamRunner.php'), "BatchFeeder::first(\$pdo, 'draft')") && str_contains($src('TeamRunner.php'), "\$first ? 'Not sent fast: "), 'TeamRunner: a draft goes by the Batch lane, never the fast lane (the site\'s AI pool, #2144)');
$t(str_contains($src('BatchRun.php'), "BatchFeeder::feed(\$pdo, 'batch ' . \$bid . ' ended')"), 'BatchRun::tick: a batch\'s end feeds the next');
$t(str_contains($src('QueueDispatch.php'), "BatchFeeder::feed(\$pdo, 'the drain found the Batch lane idle')"), 'the drain is the backstop when the lane is idle');
$t(str_contains($src('DecidingPm.php'), 'BatchFeeder::capacity($pdo)'), 'DecidingPm::capacity (health.php) carries batch_first');
foreach (['BatchFeeder.php', 'TaskCall.php', 'TeamRunner.php', 'BatchRun.php', 'QueueDispatch.php', 'DecidingPm.php'] as $f) {
    exec('php -l ' . escapeshellarg($root . $f) . ' 2>&1', $o, $rc); if ($rc !== 0) $t(false, $f . ' parses');
}

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
