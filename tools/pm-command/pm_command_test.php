<?php
declare(strict_types=1);
// The ticket's Done when: P1 idle 1 h flagged; Tier 3 plan requested, chased and moved on approval; Live without byte-check flagged;
// spend refused past a limit. Stubs stand in for ControlLog, QueueDispatch and GaugeTasks; StubPDO answers PmCommand's own SQL.

final class ControlLog { public static array $lines = []; public static function add(PDO $p, string $k, string $a, string $what, string $who = '', string $why = '', string $tz = ''): void { self::$lines[] = $what; } }
final class QueueDispatch {
    public const BY = 'system · the queue'; public static array $calls = [];
    public static function record(PDO $p, int $id, string $s, string $k, string $b, string $role = '', array $x = []): int { self::$calls[] = ['record', $id, $k]; return 1; }
    public static function incident(PDO $p, int $id, string $rule, string $who, string $what, string $ev, string $act, string $by = self::BY, string $role = ''): int { self::$calls[] = ['incident', $id, $rule, $what]; return 1; }
    public static function dispatch(PDO $p, int $id, string $by, string $tz = '', bool $take = true): array { self::$calls[] = ['dispatch', $id]; return ['state' => 'ready', 'hold' => '', 'message' => '']; }
    public static function records(PDO $p, int $id): array { return []; }
}
final class GaugeTasks { public static array $rows = []; public static function task(PDO $p, int $id): ?array { return self::$rows[$id] ?? null; } }

final class StubStmt {
    public array $args = [];
    public function __construct(public string $q, private StubPDO $db) {}
    public function execute(array $a = []): bool { $this->args = $a; $this->db->log[] = [$this->q, $a]; return true; }
    public function fetchColumn() { return str_contains($this->q, 'SUM(usd)') ? $this->db->sum : 0; }
    public function fetch($m = null) { return str_contains($this->q, 'FROM pm_approvals') ? ($this->db->approvals[$this->args[0] ?? 0] ?? false) : false; }
    public function fetchAll($m = null): array { return []; }
}
final class StubPDO extends PDO {
    public float $sum = 0.0; public array $log = []; public array $approvals = [];
    public function __construct() {}
    #[\ReturnTypeWillChange] public function exec($q) { return 0; }
    #[\ReturnTypeWillChange] public function prepare($q, $o = []) { return new StubStmt($q, $this); }
}

require __DIR__ . '/../lib/PmCommand.php';

$fail = 0; $ok = function (bool $c, string $name) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$c) $fail++; };
$now = gmmktime(12, 0, 0, 12, 4, 2026); $ago = fn (int $min) => gmdate('Y-m-d H:i:s', $now - $min * 60);

// P1 idle 1 h flagged (and not before); P2 4 h; everything else 12 h at most
$t = ['id' => 1, 'stage' => 'building', 'priority' => 1, 'stage_at' => $ago(60), 'at' => $ago(600), 'rel' => ''];
$ok(isset(PmCommand::mismatches($t, [], $now)['stall']), 'P1 idle 1 hour is flagged');
$ok(!isset(PmCommand::mismatches(['stage_at' => $ago(59)] + $t, [], $now)['stall']), 'P1 idle 59 minutes is not');
$ok(PmCommand::stallMinutes(2) === 240 && PmCommand::stallMinutes(3) === 720 && PmCommand::stallMinutes(null) === 720, 'P2 4 h, others 12 h');
$ok(!isset(PmCommand::mismatches($t, [['at' => $ago(10), 'kind' => 'files', 'body' => 'x', 'session' => 'builder']], $now)['stall']), 'a session record is activity');
$ok(isset(PmCommand::mismatches($t, [['at' => $ago(10), 'kind' => 'question', 'body' => 'x', 'session' => PmCommand::BY]], $now)['stall']), 'the PM\'s own record is not');

// Tier 3: requested, chased, moved on approval
$ok(PmCommand::approvalNext(3, null, $now, 2) === 'ask', 'Tier 3 with no approval: ask');
$asked = ['asked_at' => $ago(30), 'chased_at' => null, 'approved_at' => null, 'acted_at' => null];
$ok(PmCommand::approvalNext(3, $asked, $now, 2) === 'wait', 'asked 30 min ago at P2: wait');
$ok(PmCommand::approvalNext(3, ['asked_at' => $ago(241)] + $asked, $now, 2) === 'chase', 'asked past its stall window: chase');
$ok(PmCommand::approvalNext(3, ['asked_at' => $ago(500), 'chased_at' => $ago(10)] + $asked, $now, 2) === 'wait', 'chased 10 min ago: wait');
$ok(PmCommand::approvalNext(3, ['approved_at' => $ago(0)] + $asked, $now, 2) === 'act', 'approval recorded: act at once');
$ok(PmCommand::approvalNext(3, ['approved_at' => $ago(1), 'acted_at' => $ago(0)] + $asked, $now, 2) === 'none', 'acted: nothing more');
$ok(PmCommand::approvalNext(2, null, $now, 2) === 'none', 'Tier 2: the PM approves itself');

// Live without byte-check flagged; with one, not
$live = ['id' => 2, 'stage' => 'confirmation', 'priority' => 2, 'stage_at' => $ago(6), 'at' => $ago(100), 'rel' => 'x.zip'];
$ok(isset(PmCommand::mismatches($live, [], $now)['live-no-bytecheck']), 'Live without a byte-check is flagged');
$ok(!isset(PmCommand::mismatches($live, [['at' => $ago(3), 'kind' => 'result', 'body' => 'byte-check passed: 14 files match', 'session' => 'verify']], $now)['live-no-bytecheck']), 'a byte-check clears it');
$ok(isset(PmCommand::mismatches(['stage' => 'building'] + $live, [['at' => $ago(6), 'kind' => 'result', 'body' => 'Batch b1 ended 2026-12-04', 'session' => 'Batch (b1)']], $now)['answer-not-applied']), 'a batch answer not applied is flagged');

// spend refused past a limit, counted inside it
$pdo = new StubPDO(); $pdo->sum = 49.0;
[$a] = PmCommand::spend($pdo, 924, 'batch', 2.0, 'Batch (b1)');
$ok($a === false && end($pdo->log)[1][5] === 1, 'batch $2 past $49 of $50: refused and kept as refused');
$ok((bool) array_filter(QueueDispatch::$calls, fn ($c) => $c[0] === 'incident' && $c[2] === '0182'), 'the refusal is an incident under 0182');
[$b] = PmCommand::spend($pdo, 924, 'batch', 0.5, 'Batch (b1)');
$ok($b === true && end($pdo->log)[1][5] === 0, 'batch $0.50 inside the limit: counted');
[$c] = PmCommand::spend($pdo, 924, 'session', 1.0, 'task call', '', 0.0);
$ok($c === false, 'a session with no cap set: refused');

// #373 condition 1: Undo for approve, until its plan is acted on; refused at Tier 5, past Planning, or once acted on
$pdo = new StubPDO(); $open = ['cleared_at' => null, 'undone_at' => null, 'stage' => 'planning', 'tier' => 3, 'parent_id' => null];
$refused = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
GaugeTasks::$rows = [10 => ['ticket' => 'other'] + $open, 11 => ['tier' => 5] + $open, 12 => ['stage' => 'building'] + $open, 13 => $open, 14 => $open];
$pdo->approvals = [10 => ['approved_at' => '2026-12-12 10:00:00', 'acted_at' => null], 13 => ['approved_at' => '2026-12-12 10:00:00', 'acted_at' => '2026-12-12 10:05:00'], 12 => ['approved_at' => '2026-12-12 10:00:00', 'acted_at' => null]];
$ok(str_contains($refused(fn () => PmCommand::unapprove($pdo, 11, 'cfo')), 'Tier 5'), 'unapprove: refused at Tier 5');
$ok(str_contains($refused(fn () => PmCommand::unapprove($pdo, 12, 'cfo')), 'past Planning'), 'unapprove: refused past Planning');
$ok(str_contains($refused(fn () => PmCommand::unapprove($pdo, 13, 'cfo')), 'already acted on'), 'unapprove: refused once acted on');
$ok(str_contains($refused(fn () => PmCommand::unapprove($pdo, 14, 'cfo')), 'no approval of its own'), 'unapprove: refused with no approval of its own');
$ok(str_contains($refused(fn () => PmCommand::unapprove($pdo, 10, ' ')), 'Who undoes'), 'unapprove: refused with no name');
QueueDispatch::$calls = []; $n = count($pdo->log);
try { PmCommand::unapprove($pdo, 10, 'cfo'); } catch (Throwable $e) { echo 'unapprove threw: ' . $e->getMessage() . "\n"; $fail++; }
$ok((bool) array_filter(array_slice($pdo->log, $n), fn ($l) => str_contains($l[0], 'SET approved_at = NULL')), 'unapprove at Planning: approved_at is cleared');
$ok((bool) array_filter(QueueDispatch::$calls, fn ($c) => $c[0] === 'record' && $c[1] === 10), 'unapprove at Planning: recorded on the ticket');

// #373 condition 2: R3a never extends a Tier 5 ruling: a parent's approval satisfies a child below Tier 5 only
GaugeTasks::$rows = [20 => ['tier' => 3, 'parent_id' => 21] + $open, 21 => ['tier' => 4, 'parent_id' => null] + $open, 22 => ['tier' => 5, 'parent_id' => 21] + $open];
$pdo->approvals = [21 => ['approved_at' => '2026-12-12 10:00:00']];
$ok(PmCommand::approved($pdo, 20) === true, 'a parent\'s approval covers its Tier 3 child');
$ok(PmCommand::approved($pdo, 22) === false, 'a parent\'s approval never covers a Tier 5 child');
$pdo->approvals[22] = ['approved_at' => '2026-12-12 11:00:00'];
$ok(PmCommand::approved($pdo, 22) === true, 'a Tier 5 ticket is approved by its own Founder-answered row');

echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
