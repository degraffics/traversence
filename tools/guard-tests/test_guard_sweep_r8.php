<?php
// #1126 r8: a ticket-cost pause no longer waits on a call's outcome to be re-measured (the calls it held were the only thing that swept it;
// live read 2026-12-12 18:42: guard:t:1200 and nine more stayed after #589 went live). Under move 10574 (Jason's Tier 5 "Yes").
//   1. pausedWhy re-measures a "its calls together cost" pause before refusing: lifted when no longer over, recorded on the cause and #1211;
//      one still over, a per-call trip and a loop trip still refuse;
//   2. a release's Live event (ReleaseWatch::onLive, live only, before its once-per-release check) and the queue's drain (first) sweep.
// Needs no MariaDB:  php tools/guard-tests/test_guard_sweep_r8.php <app root>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/FlowGuard.php')) { fwrite(STDERR, "usage: php test_guard_sweep_r8.php <root>/app\n"); exit(2); }
$dir = sys_get_temp_dir() . '/gs-' . getmypid(); @mkdir($dir); copy($app . '/lib/FlowGuard.php', $dir . '/FlowGuard.php');
$stub = [
 'Database.php' => '',
 'Thresholds.php' => 'final class Thresholds { public static function get($p, $k) { return null; } }',
 'UsageMeter.php' => 'final class UsageMeter { public const COST = \'/\(cost \$([0-9]+(?:\.[0-9]+)?)\)/\'; public static function costOf(string $b): float { return preg_match_all(self::COST, $b, $m) ? (float) end($m[1]) : 0.0; } }',
 'GaugeTasks.php' => 'final class GaugeTasks { public static array $closed = []; public static function task($p, int $id) { return ["id" => $id, "cleared_at" => in_array($id, self::$closed, true) ? "x" : null, "undone_at" => null, "stage" => "building", "stage_at" => "1970-01-01 00:00:00"]; } }',
 'QueueDispatch.php' => 'final class QueueDispatch { public static array $rec = []; public static function record($p, int $id, string $by, string $kind, string $body, string $role) { self::$rec[] = [$id, $body]; } }',
 'TaskCall.php' => 'final class TaskCall { public static array $ready = []; public const KINDS = ' . var_export(['apply' => [40, 45, 7.50, ''], 'verify' => [15, 15, 2.50, ''], 'collect' => [20, 20, 3.50, ''], 'scope' => [25, 20, 3.50, '']], true) . '; public static function parseOutcome(string $b): ?array { return preg_match(\'/^Task call (\S+): (done|timeout|refused|failed|stale|asked)\b\s*(?:·\s*)?(.*)$/su\', trim($b), $m) ? [$m[1], $m[2], trim($m[3])] : null; } public static function onReady($p, array $t) { self::$ready[] = (int) $t["id"]; } }',
 'FlowMeasures.php' => 'final class FlowMeasures { public static int $w = 0; public static function watch($p) { self::$w++; } }',
 'ControlLog.php' => 'final class ControlLog { public static function add(...$a) {} }',
];
foreach ($stub as $f => $c) file_put_contents($dir . '/' . $f, "<?php\n" . $c . "\n");
require $dir . '/FlowGuard.php'; require_once $dir . '/GaugeTasks.php'; require_once $dir . '/QueueDispatch.php'; require_once $dir . '/TaskCall.php';

$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE site_release_settings (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
$pdo->exec('CREATE TABLE control_ticket_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INT, kind TEXT, session TEXT, body TEXT, at TEXT)');
$now = gmdate('Y-m-d H:i:s'); $n = 0;
$call = function (int $t, string $kind, string $status, float $usd) use ($pdo, $now, &$n) {
    $c = $t . '-' . (++$n);
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, kind, session, body, at) VALUES (?,?,?,?,?)')->execute([$t, 'decision', 'pm', 'Called a task session (' . $kind . ', call ' . $c . '); model opus, effort high', $now]);
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, kind, session, body, at) VALUES (?,?,?,?,?)')->execute([$t, 'outcome', 'PM task call (' . $c . ')', 'Task call ' . $c . ': ' . $status . ' · ok (cost $' . number_format($usd, 2, '.', '') . ')', $now]);
};
$put = fn (string $k, array $v) => $pdo->prepare('INSERT OR REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, json_encode($v)]);
$fails = 0; $ok = function (string $name, bool $c, $show = null) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c ? '' : ' ' . json_encode($show)) . "\n"; if (!$c) $fails++; };

// 1. the pause re-measures itself
FlowGuard::forget();
$call(1200, 'apply', 'done', 3.00); $call(1200, 'verify', 'done', 0.32);
$call(10, 'verify', 'done', 16.00);
$put('guard:t:1200', ['why' => 'its calls together cost $3.32, more than 2× the norm of $0.20 a done ticket', 'cause' => 1211, 'offender' => 1200, 'kind' => 'verify']);
$put('guard:t:10', ['why' => 'its calls together cost $16.00, more than 2× the norm of $0.20 a done ticket', 'cause' => 1301, 'offender' => 10, 'kind' => 'verify']);
$put('guard:t:13', ['why' => 'a scope call cost $0.90, more than 2× its kind\'s norm of $0.30 a done call (call x)', 'cause' => 1302, 'offender' => 13, 'kind' => 'scope']);
$put('guard:t:372', ['why' => 'a runaway loop: 9 apply calls on it', 'cause' => 1303, 'offender' => 372, 'kind' => 'apply']);
$ok('#1200 starts: its pause re-measured and lifted at the start', FlowGuard::pausedWhy($pdo, 1200, 'verify') === '');
$ok('guard:t:1200 is gone', FlowGuard::get($pdo, 'guard:t:1200') === null);
$on = fn (int $t, string $s) => (bool) array_filter(QueueDispatch::$rec, fn ($r) => $r[0] === $t && str_contains($r[1], $s));
$ok('#1200 records why', $on(1200, 'Guard rail lifted: re-measured under each call kind\'s norm'), QueueDispatch::$rec);
$ok('#1211 records the lift once', count(array_filter(QueueDispatch::$rec, fn ($r) => $r[0] === 1211)) === 1 && $on(1211, 'Guard rail lifted on #1200'));
$ok('the start offers no call itself (no recursion)', TaskCall::$ready === [], TaskCall::$ready);
$ok('#10, still over, is refused', str_starts_with(FlowGuard::pausedWhy($pdo, 10, 'verify'), FlowGuard::PAUSED) && FlowGuard::get($pdo, 'guard:t:10') !== null);
$ok('a per-call trip is refused', str_starts_with(FlowGuard::pausedWhy($pdo, 13, 'scope'), FlowGuard::PAUSED));
$ok('a loop trip is refused', str_starts_with(FlowGuard::pausedWhy($pdo, 372, 'apply'), FlowGuard::PAUSED));
GaugeTasks::$closed = [1302];
$ok('a closed cause still lifts at the start', FlowGuard::pausedWhy($pdo, 13, 'scope') === '' && FlowGuard::get($pdo, 'guard:t:13') === null);
$ok('sweep and remeasure agree: nothing more to lift', FlowGuard::remeasure($pdo) === []);

require_once $dir . '/FlowMeasures.php'; FlowMeasures::$w = 0; FlowGuard::sweep($pdo, false);
$ok('the Live event\'s and the drain\'s sweep leave the measures to their own events', FlowMeasures::$w === 0);
FlowGuard::sweep($pdo); $ok('a call outcome\'s sweep still watches the measures', FlowMeasures::$w === 1);

// 2. the events that sweep (source: the hooks sit where the event passes, each guarded so it never breaks its caller)
$src = fn (string $f) => (string) file_get_contents($app . '/lib/' . $f);
$body = function (string $s, string $fn) { $a = strpos($s, 'function ' . $fn . '('); if ($a === false) return ''; $b = strpos($s, "\n    }\n", $a); return substr($s, $a, $b - $a); };
$live = $body($src('ReleaseWatch.php'), 'onLive');
$ok('ReleaseWatch::onLive sweeps', str_contains($live, 'FlowGuard::sweep($pdo, false)'));
$ok('… on live only, before the once-per-release return', strpos($live, 'self::staging()') < strpos($live, 'FlowGuard::sweep') && strpos($live, 'FlowGuard::sweep') < strpos($live, 'once per release'));
$ok('… inside a try', (bool) preg_match('/try \{[^\n]*FlowGuard::sweep\(\$pdo, false\);[^\n]*\} catch \(Throwable/', $live));
$drain = $body($src('QueueDispatch.php'), 'drain');
$ok('QueueDispatch::drain sweeps, before the Delayed resume', str_contains($drain, 'FlowGuard::sweep($pdo, false)') && strpos($drain, 'FlowGuard::sweep') < strpos($drain, 'resumeDelayed'));
$ok('TaskCall still sweeps on a call\'s outcome', str_contains($src('TaskCall.php'), 'FlowGuard::sweep($pdo);'));

echo ($fails ? $fails . ' FAILED' : 'all passed') . "\n"; exit($fails ? 1 : 0);
