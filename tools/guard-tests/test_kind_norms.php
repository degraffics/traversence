<?php
// #1126 r7: the ticket-cost guard against each call kind's norm, not one flat $0.20 (Jason's Tier 5 "Yes", 2026-12-12; moves 10332, 10368).
// Runs FlowGuard.php against SQLite with stub neighbours, so it needs no MariaDB:  php tools/guard-tests/test_kind_norms.php <app root>
//   1. a kind's norm is its TaskCall::KINDS seed until NORM_MIN done calls are measured, then their median, never below the seed (#1201);
//   2. a ticket trips only above 2× the sum of its calls' kind norms (#1200's $3.32 over two calls is within it; $16 on one verify is not);
//   3. sweep() lifts a ticket-cost pause no longer over, records why on the ticket, its cause and #1211, and offers its next call;
//      a pause still over, a per-call trip and a loop trip stay;
//   5. #1222: a call's norm is the median cost per scope file of its kind's done calls times its ticket's scope files (a 4-file apply at
//      $0.59 passes, a 1-file one at $0.59 trips), the flat median when the scope names none; sweep() lifts a per-call pause within it.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/FlowGuard.php')) { fwrite(STDERR, "usage: php test_kind_norms.php <root>/app\n"); exit(2); }
$dir = sys_get_temp_dir() . '/kn-' . getmypid(); @mkdir($dir); copy($app . '/lib/FlowGuard.php', $dir . '/FlowGuard.php');
$stub = [
 'Database.php' => '',
 'Thresholds.php' => 'final class Thresholds { public static function get($p, $k) { return null; } }',
 'UsageMeter.php' => 'final class UsageMeter { public const COST = \'/\(cost \$([0-9]+(?:\.[0-9]+)?)\)/\'; public static function costOf(string $b): float { return preg_match_all(self::COST, $b, $m) ? (float) end($m[1]) : 0.0; } }',
 'GaugeTasks.php' => 'final class GaugeTasks { public static array $closed = []; public static function task($p, int $id) { return ["id" => $id, "cleared_at" => in_array($id, self::$closed, true) ? "x" : null, "undone_at" => null, "stage" => "building", "stage_at" => "1970-01-01 00:00:00"]; } }',
 'QueueDispatch.php' => 'final class QueueDispatch { public static array $rec = []; public static function record($p, int $id, string $by, string $kind, string $body, string $role) { self::$rec[] = [$id, $body]; } }',
 'TaskCall.php' => 'final class TaskCall { public static array $ready = []; public const KINDS = ' . var_export(['apply' => [40, 45, 7.50, ''], 'verify' => [15, 15, 2.50, ''], 'collect' => [20, 20, 3.50, ''], 'scope' => [25, 20, 3.50, '']], true) . '; public static function parseOutcome(string $b): ?array { return preg_match(\'/^Task call (\S+): (done|timeout|refused|failed|stale|asked)\b\s*(?:·\s*)?(.*)$/su\', trim($b), $m) ? [$m[1], $m[2], trim($m[3])] : null; } public static function onReady($p, array $t) { self::$ready[] = (int) $t["id"]; } public static function scopeOf(string $text): array { preg_match_all(\'#(?<![\\w/])((?:app|website|workers|trvgo|tools|releases|\\.github)/[\\w./-]+)#\', $text, $m); return array_slice(array_values(array_unique(array_map(fn ($p) => rtrim($p, \'.\'), $m[1]))), 0, 40); } }',
 'FlowMeasures.php' => 'final class FlowMeasures { public static function watch($p) {} }',
 'ControlLog.php' => 'final class ControlLog { public static function add(...$a) {} }',
];
foreach ($stub as $f => $c) file_put_contents($dir . '/' . $f, "<?php\n" . $c . "\n");
require $dir . '/FlowGuard.php'; require_once $dir . '/GaugeTasks.php'; require_once $dir . '/QueueDispatch.php'; require_once $dir . '/TaskCall.php';

$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE site_release_settings (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
$pdo->exec('CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, in_scope TEXT, build_brief TEXT, cleared_at TEXT)');
$pdo->exec('CREATE TABLE control_ticket_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INT, kind TEXT, session TEXT, body TEXT, at TEXT)');
$now = gmdate('Y-m-d H:i:s'); $n = 0;
$call = function (int $t, string $kind, string $status, float $usd) use ($pdo, $now, &$n) {
    $c = $t . '-' . (++$n);
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, kind, session, body, at) VALUES (?,?,?,?,?)')->execute([$t, 'decision', 'pm', 'Called a task session (' . $kind . ', call ' . $c . '); model opus, effort high', $now]);
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, kind, session, body, at) VALUES (?,?,?,?,?)')->execute([$t, 'outcome', 'PM task call (' . $c . ')', 'Task call ' . $c . ': ' . $status . ' · ok (cost $' . number_format($usd, 2, '.', '') . ')', $now]);
};
$put = fn (string $k, array $v) => $pdo->prepare('INSERT OR REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, json_encode($v)]);
$fails = 0; $ok = function (string $name, bool $c, $show = null) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c ? '' : ' ' . json_encode($show)) . "\n"; if (!$c) $fails++; };

// 1. seeds, then the measured median
FlowGuard::forget();
$ok('verify seeds at $2.50 with no data', FlowGuard::costNorm($pdo, 'verify') === 2.5);
$ok('apply seeds at $7.50', FlowGuard::costNorm($pdo, 'apply') === 7.5);
$ok('no known kind has no norm', FlowGuard::costNorm($pdo, '') === null && FlowGuard::costNorm($pdo, 'nope') === null);
foreach ([0.40, 0.50, 0.60, 0.70, 0.80] as $u) $call(900, 'collect', 'done', $u);
FlowGuard::forget();
// #1201: the seed is the floor of a measured norm: a cheap median ($0.60) never takes collect below its $3.50 seed
$ok('collect measured at $0.60 stays at its $3.50 seed (#1201)', abs((float) FlowGuard::costNorm($pdo, 'collect') - 3.50) < 1e-9, FlowGuard::costNorm($pdo, 'collect'));
foreach ([4.00, 5.00, 6.00, 7.00, 8.00] as $u) $call(901, 'scope', 'done', $u);
FlowGuard::forget();
$ok('scope measured above its seed: the median of 5 done calls ($6.00)', abs((float) FlowGuard::costNorm($pdo, 'scope') - 6.00) < 1e-9, FlowGuard::costNorm($pdo, 'scope'));

// 2. the trip line: 2× the sum of the calls' kind norms
$c = FlowGuard::ticketCost([['apply', 3.00], ['verify', 0.32]], ['apply' => 7.5, 'verify' => 2.5], 2.0);
$ok('#1200 shape: $3.32 over apply+verify is within 2×$10', !$c['over'] && abs($c['limit'] - 20.0) < 1e-9, $c);
$c = FlowGuard::ticketCost([['verify', 5.01]], ['verify' => 2.5], 2.0);
$ok('one verify at $5.01 is over 2×$2.50', $c['over'], $c);
$c = FlowGuard::ticketCost([['verify', 5.00]], ['verify' => 2.5], 2.0);
$ok('exactly 2× is not over', !$c['over'], $c);
$c = FlowGuard::ticketCost([['', 9.0]], ['' => null], 2.0);
$ok('a call of no known kind counts in neither: never trips alone', !$c['over'] && $c['calls'] === 0, $c);
$ok('the words name the kinds\' norms', str_starts_with(FlowGuard::ticketWhy(['total' => 6.0, 'norms' => 2.5, 'calls' => 1], 2.0), 'its calls together cost $6.00, more than 2× the $2.50 its 1 calls\' kind norms add up to'));

// 3. the sweep re-measures the ticket-cost pauses
$call(1200, 'apply', 'done', 3.00); $call(1200, 'verify', 'done', 0.32);
$call(10, 'verify', 'failed', 16.00);
$call(13, 'scope', 'done', 0.90);
$put('guard:t:1200', ['why' => 'its calls together cost $3.32, more than 2× the norm of $0.20 a done ticket', 'cause' => 1211, 'offender' => 1200, 'kind' => 'verify']);
$put('guard:t:10', ['why' => 'its calls together cost $16.00, more than 2× the norm of $0.20 a done ticket', 'cause' => 1301, 'offender' => 10, 'kind' => 'verify']);
$put('guard:t:13', ['why' => 'a scope call cost $0.90, more than 2× its kind\'s norm of $0.30 a done call (call x)', 'cause' => 1302, 'offender' => 13, 'kind' => 'scope']);
$put('guard:t:372', ['why' => 'a runaway loop: 9 apply calls on it', 'cause' => 1303, 'offender' => 372, 'kind' => 'apply']);
$put('guard:t:379', ['why' => 'its calls together cost $1.00, more than 2× the norm of $0.20 a done ticket', 'cause' => 1304, 'offender' => 379, 'kind' => 'apply']);
$call(379, 'apply', 'done', 1.00);
FlowGuard::forget(); QueueDispatch::$rec = []; TaskCall::$ready = [];
$lifted = FlowGuard::sweep($pdo);
$keys = array_keys(FlowGuard::all($pdo)); sort($lifted);
$ok('sweep lifts guard:t:1200 and guard:t:379', $lifted === ['guard:t:1200', 'guard:t:379'], $lifted);
$ok('guard:t:10 (still over), the per-call trip and the loop stay', in_array('guard:t:10', $keys, true) && in_array('guard:t:13', $keys, true) && in_array('guard:t:372', $keys, true) && !in_array('guard:t:1200', $keys, true), $keys);
$on = fn (int $t, string $start) => (bool) array_filter(QueueDispatch::$rec, fn ($r) => $r[0] === $t && str_starts_with($r[1], $start));
$ok('#1200 records why it was lifted', $on(1200, 'Guard rail lifted: re-measured under each call kind\'s norm (#1126 r7): its calls together cost $3.32, within 2× the $10.00'), QueueDispatch::$rec);
$ok('#1211 records both lifts, once each', count(array_filter(QueueDispatch::$rec, fn ($r) => $r[0] === 1211)) === 2 && $on(1211, 'Guard rail lifted on #1200') && $on(1211, 'Guard rail lifted on #379'));
$ok('#379\'s own cause #1304 records it too', $on(1304, 'Guard rail lifted on #379'));
$ok('the lifted tickets\' next calls are offered at once', (function () { $r = TaskCall::$ready; sort($r); return $r === [379, 1200]; })(), TaskCall::$ready);
$ok('a second sweep lifts nothing more', FlowGuard::sweep($pdo) === []);
$ok('a paused ticket\'s pausedWhy still pauses #10', str_starts_with(FlowGuard::pausedWhy($pdo, 10, 'apply'), FlowGuard::PAUSED));
$ok('#1200 runs again', FlowGuard::pausedWhy($pdo, 1200, 'apply') === '');

// 4. #1201: #1126's shape: a cheap measured norm ($0.21) and a $0.47 call stay within; a true outlier still trips; old calls before a lift don't count
foreach ([0.21, 0.21, 0.21, 0.21, 0.21] as $u) $call(902, 'apply', 'done', $u);
$call(1126, 'apply', 'done', 0.47);
FlowGuard::forget();
$ok('the apply median is measured cheap ($0.21) but floored at $7.50', FlowGuard::median([0.21, 0.21, 0.21, 0.21, 0.21]) === 0.21 && FlowGuard::costNorm($pdo, 'apply') === 7.5);
$ok('a call\'s norm leaves its own record out and keeps the seed floor', FlowGuard::normWithout(FlowGuard::outcomes($pdo), 'apply', '1126-' . $n, 7.5) === 7.5 && FlowGuard::normWithout([], 'apply', 'x', 7.5) === 7.5 && FlowGuard::normWithout([], 'x', 'x', null) === null);
$c = FlowGuard::ticketOver($pdo, 1126);
$ok('#1126: a $0.47 apply against a $0.21 measured norm is within (2×$7.50)', !$c['over'] && $c['calls'] === 1 && abs($c['limit'] - 15.0) < 1e-9, $c);
$call(1127, 'apply', 'done', 16.00);
FlowGuard::forget(); $c = FlowGuard::ticketOver($pdo, 1127);
$ok('a true outlier ($16 apply) still trips', $c['over'] && $c['dear'][1] === 16.0 && $c['dear'][2] === 7.5, $c);
$ok('the trip names the call and the norm used', str_contains(FlowGuard::ticketWhy($c, 2.0), 'the dearest, the apply call 1127-' . $n . ', cost $16.00 against its kind\'s norm of $7.50'), FlowGuard::ticketWhy($c, 2.0));
$pdo->prepare('INSERT INTO control_ticket_sessions (task_id, kind, session, body, at) VALUES (?,?,?,?,?)')->execute([1127, 'decision', FlowGuard::BY, 'Guard rail lifted: its ticket #1201 closed (x).', $now]);
$call(1127, 'apply', 'done', 0.50);
FlowGuard::forget(); $c = FlowGuard::ticketOver($pdo, 1127);
$ok('after a lifted pause only the newer calls count: not re-tripped by the old $16', !$c['over'] && $c['calls'] === 1 && abs($c['total'] - 0.50) < 1e-9, $c);

// 5. #1222: the per-file norm (#237's $0.59 apply, norm $0.26 flat)
$scope = fn (int $t, int $files) => $pdo->prepare('INSERT OR REPLACE INTO control_gauge_tasks (id, in_scope, build_brief) VALUES (?, ?, ?)')->execute([$t, implode(', ', array_map(fn ($i) => 'app/lib/F' . $i . '.php', range(1, $files))), 'Change in app/lib/F1.php only.']);
foreach ([950, 951, 952, 953, 954] as $t) { $scope($t, 2); $call($t, 'apply', 'done', 0.26); }
$scope(237, 4); $call(237, 'apply', 'done', 0.59); $c237 = '237-' . $n;
$scope(238, 1); $call(238, 'apply', 'done', 0.59); $c238 = '238-' . $n;
FlowGuard::forget(); $outs = FlowGuard::outcomes($pdo); $fo = FlowGuard::filesOf($pdo, [237, 238, 950, 902]);
$ok('scope files are counted from the ticket\'s scope and brief (each path once)', $fo === [237 => 4, 238 => 1, 950 => 2, 902 => 0], $fo);
$a = FlowGuard::scaledNorm($outs, 'apply', $c237, $fo + FlowGuard::filesOf($pdo, [951, 952, 953, 954]), 4, null);
$ok('a 4-file apply at $0.59 passes: norm 4 × $0.13 a file = $0.52, limit $1.04', abs($a['norm'] - 0.52) < 1e-9 && abs($a['per_file'] - 0.13) < 1e-9 && !(0.59 > 2 * $a['norm']), $a);
$b = FlowGuard::scaledNorm($outs, 'apply', $c238, FlowGuard::filesOf($pdo, [238, 950, 951, 952, 953, 954]), 1, null);
$ok('a 1-file apply at $0.59 still trips: norm $0.13, limit $0.26', abs($b['norm'] - 0.13) < 1e-9 && 0.59 > 2 * $b['norm'], $b);
$f = FlowGuard::scaledNorm($outs, 'apply', $c237, $fo, 0, null);
$ok('no scope files: the flat median a done call', $f['per_file'] === null && abs((float) $f['norm'] - (float) FlowGuard::normWithout($outs, 'apply', $c237, null)) < 1e-9, $f);
$ok('fewer than NORM_MIN calls with a file count: the flat median', FlowGuard::scaledNorm($outs, 'apply', $c237, [950 => 2, 237 => 4], 4, null)['per_file'] === null);
$ok('the seed stays the floor of a scaled norm (#1201)', abs((float) FlowGuard::scaledNorm($outs, 'apply', $c237, FlowGuard::filesOf($pdo, [950, 951, 952, 953, 954]), 4, 7.5)['norm'] - 7.5) < 1e-9);
$ok('costNorm scales the same way', abs((float) FlowGuard::costNorm($pdo, 'apply', 100) - 13.0) < 1e-9, FlowGuard::costNorm($pdo, 'apply', 100));
$ok('the words name the files and the per-file norm', FlowGuard::normWords($a) === ' (4 scope files at its kind\'s $0.13 a file)', FlowGuard::normWords($a));
$put('guard:t:237', ['why' => 'a apply call cost $0.59, more than 2× its kind\'s norm of $0.26 a done call (call ' . $c237 . ')', 'cause' => 1222, 'offender' => 237, 'kind' => 'apply']);
$scope(239, 1); $call(239, 'apply', 'done', 16.00); $c239 = '239-' . $n;
$put('guard:t:239', ['why' => 'a apply call cost $16.00, more than 2× its kind\'s norm of $0.26 a done call (call ' . $c239 . ')', 'cause' => 1305, 'offender' => 239, 'kind' => 'apply']);
FlowGuard::forget(); QueueDispatch::$rec = []; TaskCall::$ready = [];
$lifted = FlowGuard::sweep($pdo); $keys = array_keys(FlowGuard::all($pdo));
$ok('sweep lifts #237\'s per-call pause; a $16 1-file apply stays paused', in_array('guard:t:237', $lifted, true) && !in_array('guard:t:237', $keys, true) && in_array('guard:t:239', $keys, true), [$lifted, $keys]);
$ok('#1222 records the lift and "Escalation done"', $on(1222, 'Guard rail lifted on #237: re-measured under the per-file norm (#1222)') && (bool) array_filter(QueueDispatch::$rec, fn ($r) => $r[0] === 1222 && str_contains($r[1], 'Escalation done: ')), QueueDispatch::$rec);
$ok('#237 records why and its next call is offered', $on(237, 'Guard rail lifted: re-measured under the per-file norm') && in_array(237, TaskCall::$ready, true), [QueueDispatch::$rec, TaskCall::$ready]);
$ok('#237 runs again', FlowGuard::pausedWhy($pdo, 237, 'apply') === '');

array_map('unlink', glob($dir . '/*')); @rmdir($dir);
echo ($fails ? $fails . ' FAILED' : 'all passed') . "\n"; exit($fails ? 1 : 0);
