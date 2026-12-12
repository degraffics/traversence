<?php
// #1126 r9b (move 10835): a guard's cause ticket closes by itself once its pause no longer stands. r9 freed the cause tickets from the
// proving set's review; those whose pauses r7/r8 had lifted had nothing to do, so each call ended "asked" and was offered again (#1226).
//   1. lift() closes its cause ticket (Done by itself, recorded on it), never the offender; a cause already closed stays as it is;
//   2. sweep's staleCauses closes open cause tickets whose key is gone or names another ticket; one whose pause stands stays open;
//   3. undoClose reopens only a ticket this closed; a money guard's clear() is unchanged.
// Needs no MariaDB:  php tools/guard-tests/test_guard_close_r9b.php <app root>
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/FlowGuard.php')) { fwrite(STDERR, "usage: php test_guard_close_r9b.php <root>/app\n"); exit(2); }
$dir = sys_get_temp_dir() . '/gc-' . getmypid(); @mkdir($dir); copy($app . '/lib/FlowGuard.php', $dir . '/FlowGuard.php');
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

$pdo->exec("CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, source TEXT, cleared_at TEXT NULL, undone_at TEXT NULL, done_how TEXT DEFAULT '')");
$pdo->sqliteCreateFunction('UTC_TIMESTAMP', fn () => gmdate('Y-m-d H:i:s'), 0);
$tk = fn (int $id, string $src) => $pdo->prepare('INSERT INTO control_gauge_tasks (id, source) VALUES (?, ?)')->execute([$id, $src]);
$src = fn (string $k) => 'The system: a guard rail (' . $k . ', decisions/0183 §5)';
$row = fn (int $id) => $pdo->query('SELECT * FROM control_gauge_tasks WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$on = fn (int $t, string $s) => (bool) array_filter(QueueDispatch::$rec, fn ($r) => $r[0] === $t && str_contains($r[1], $s));
FlowGuard::forget();

// 1. lift closes its cause
$tk(1211, $src('guard:t:1200')); $tk(1200, 'Jason');
$put('guard:t:1200', ['why' => 'a verify call cost $9.00, more than 2× its kind\'s norm', 'cause' => 1211, 'offender' => 1200, 'kind' => 'verify']);
FlowGuard::lift($pdo, 'guard:t:1200', 're-measured');
$ok('lift closes the cause ticket #1211', $row(1211)['cleared_at'] !== null && str_starts_with((string) $row(1211)['done_how'], 'Done by itself: '), $row(1211));
$ok('… recorded on it, with its Undo', $on(1211, 'Done by itself: the pause it held (guard:t:1200) lifted') && $on(1211, 'undoClose'), QueueDispatch::$rec);
$ok('… never the offender', $row(1200)['cleared_at'] === null);
$tk(1300, $src('guard:t:30')); $pdo->exec("UPDATE control_gauge_tasks SET cleared_at = '2026-12-12 10:00:00', done_how = 'Done: Escalation done' WHERE id = 1300");
$put('guard:t:30', ['why' => 'x', 'cause' => 1300, 'offender' => 30, 'kind' => 'apply']);
FlowGuard::lift($pdo, 'guard:t:30', 'its ticket #1300 closed');
$ok('a cause closed already keeps its own done_how', $row(1300)['done_how'] === 'Done: Escalation done');

// 2. stale causes on the sweep
$tk(1226, $src('guard:t:10'));          // its pause lifted earlier (r8): nothing names it
$tk(1222, $src('guard:t:237'));         // its pause stands
$put('guard:t:237', ['why' => 'a apply call on #237 cost past its norm', 'cause' => 1222, 'offender' => 237, 'kind' => 'apply']);
$tk(1240, $src('guard:t:50'));          // the key now names a newer cause ticket
$put('guard:t:50', ['why' => 'a apply call cost past its norm', 'cause' => 1241, 'offender' => 50, 'kind' => 'apply']); $tk(1241, $src('guard:t:50'));
$tk(1250, $src('guard:k:mockup'));      // a kind pause gone
$tk(1260, 'Jason');                     // not a guard's
$closed = FlowGuard::staleCauses($pdo); sort($closed);
$ok('staleCauses closes #1226, #1240 and #1250', $closed === [1226, 1240, 1250], $closed);
$ok('… leaves #1222 (its pause stands), #1241 (named) and an ordinary ticket open', $row(1222)['cleared_at'] === null && $row(1241)['cleared_at'] === null && $row(1260)['cleared_at'] === null);
$ok('… says why on each', $on(1226, 'the pause it was opened for (guard:t:10) no longer stands'));
$ok('a second pass closes nothing', FlowGuard::staleCauses($pdo) === []);
$tk(1270, $src('guard:t:60'));
FlowGuard::sweep($pdo, false);
$ok('the sweep (drain, Live) runs it', $row(1270)['cleared_at'] !== null);

// 3. Undo
$ok('undoClose reopens #1226', FlowGuard::undoClose($pdo, 1226, 'e2e') && $row(1226)['cleared_at'] === null && $row(1226)['done_how'] === '');
$ok('… and never a ticket it didn\'t close', !FlowGuard::undoClose($pdo, 1300, 'e2e') && $row(1300)['cleared_at'] !== null);
$put('guard:m:floor', ['why' => 'the floor', 'cause' => 1280, 'offender' => 0, 'kind' => '']); $tk(1280, $src('guard:m:floor'));
FlowGuard::settle($pdo, 'guard:m:floor', 'the balance is above the floor');
$ok('a money guard\'s settle still closes its ticket as before', str_starts_with((string) $row(1280)['done_how'], 'Done by itself: the balance'));

echo ($fails ? $fails . ' FAILED' : 'all passed') . "\n"; exit($fails ? 1 : 0);
