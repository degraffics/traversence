<?php
// tools/queue-review-tests/queue_dues_186_test.php — ticket #186 release 2 (Jason, 2026-12-16, move 13476: "we don't create arbitrary dates and
// due"; the CEO's order on #186, move 13976): the due dates the system invented, cleared once with its Undo (QueueReview::cleanDues →
// undoApply), on SQLite standing in for MySQL (as queue_conditions_186_test.php; DbCopies stubbed).
//   php queue_dues_186_test.php <app folder: the live sync-app with this build's files over it>
// Checks: a date a task call set, or one no History line accounts for, cleared (Due → Routine); a date a person or role set kept with its
// setter (its reason to come); one with its setter already, closed tickets and tickets without a date untouched; safe twice; the Undo
// puts every row back exactly; the counts on #186.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/QueueReview.php")) { fwrite(STDERR, "usage: php queue_conditions_186_test.php <app folder>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/c186-' . getmypid(); @mkdir("$tmp/lib", 0777, true);
$cp = function (string $from, string $to) use (&$cp): void { @mkdir($to, 0777, true); foreach (scandir($from) as $n) { if ($n[0] === '.') continue; is_dir("$from/$n") ? $cp("$from/$n", "$to/$n") : copy("$from/$n", "$to/$n"); } };
$cp("$app/lib", "$tmp/lib");
file_put_contents("$tmp/lib/DbCopies.php", "<?php final class DbCopies { public static array \$calls = []; public static function before(PDO \$pdo, string \$f, string \$sql, string \$c): array { self::\$calls[] = [\$f, \$sql]; return ['id' => 'copy-test', 'tables' => [], 'skipped' => [], 'error' => '']; } }\n");
final class LitePDO extends PDO {
    public static function sql(string $s): string {
        if (preg_match('/^\s*(CREATE TABLE IF NOT EXISTS|ALTER TABLE)/i', $s)) return 'SELECT 1';
        $s = preg_replace("/SHOW COLUMNS FROM (\w+) LIKE '(\w+)'/i", "SELECT name AS Field FROM pragma_table_info('$1') WHERE name = '$2'", $s);
        $s = preg_replace('/SHOW COLUMNS FROM (\w+)/i', "SELECT name AS Field FROM pragma_table_info('$1')", $s);
        $s = preg_replace("/SHOW TABLES LIKE '(\w+)'/i", "SELECT name FROM sqlite_master WHERE type = 'table' AND name = '$1'", $s);
        $s = str_replace('UTC_TIMESTAMP()', "datetime('now')", $s);
        return str_replace('ON DUPLICATE KEY UPDATE result = VALUES(result)', 'ON CONFLICT(plan, step) DO UPDATE SET result = excluded.result', $s);
    }
    #[\ReturnTypeWillChange] public function prepare($s, $o = []) { return parent::prepare(self::sql($s), $o); }
    #[\ReturnTypeWillChange] public function query($s, $m = null, ...$a) { return $m === null ? parent::query(self::sql($s)) : parent::query(self::sql($s), $m, ...$a); }
    #[\ReturnTypeWillChange] public function exec($s) { return parent::exec(self::sql($s)); }
}
$pdo = new LitePDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, kind TEXT DEFAULT 'fix', what TEXT DEFAULT '', gauge TEXT DEFAULT 'area:records', stage TEXT DEFAULT 'planning', ticket TEXT DEFAULT 'work', session TEXT DEFAULT '', session_at TEXT NULL, hold TEXT DEFAULT '', tier INT NULL,
    cleared_at TEXT NULL, undone_at TEXT NULL, retired_at TEXT NULL, review_at TEXT NULL, review_why TEXT DEFAULT '', merged_into INT NULL, merged_at TEXT NULL, done_how TEXT DEFAULT '', at TEXT DEFAULT '2026-12-10 00:00:00',
    due_on TEXT NULL, due_by TEXT DEFAULT '', due_why TEXT DEFAULT '', level TEXT DEFAULT '', priority INT NULL, level_at TEXT NULL, priority_was INT NULL, asked_by TEXT DEFAULT '', expedited_at TEXT NULL, expedited_why TEXT DEFAULT '', parent_id INT NULL, owner TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE control_ticket_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INT, at TEXT, session TEXT DEFAULT '', role TEXT DEFAULT '', kind TEXT, body TEXT, answered_at TEXT NULL, context_k INT NULL, cost_usd REAL NULL, rule TEXT DEFAULT '', who_ref TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE control_queue_apply (id INTEGER PRIMARY KEY AUTOINCREMENT, plan TEXT, step TEXT, task_id INT NULL, act TEXT DEFAULT '', before_row TEXT NULL, result TEXT DEFAULT '', at TEXT, undone_at TEXT NULL, UNIQUE (plan, step))");
$pdo->exec("CREATE TABLE control_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT, tz TEXT, kind TEXT, proc TEXT, what TEXT, who TEXT, why TEXT)");
$pdo->exec("CREATE TABLE search_index_state (k TEXT PRIMARY KEY, v TEXT, v_long TEXT)");
foreach (['ControlLog', 'GaugeTasks', 'QueueReview', 'DecidingPm', 'DbCopies'] as $c) require_once "$tmp/lib/$c.php";
$f = 0; $ok = function (bool $b, string $w, $got = null) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . ($b || $got === null ? '' : ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; if (!$b) $f++; };
$T = fn (int $id, array $x = []) => $pdo->prepare('INSERT INTO control_gauge_tasks (id, ' . implode(', ', array_keys($x)) . ') VALUES (?' . str_repeat(', ?', count($x)) . ')')->execute(array_merge([$id], array_values($x)));
$L = fn (int $id, string $who, string $what) => $pdo->prepare("INSERT INTO control_log (at, kind, what, who) VALUES ('2026-12-10 10:00:00', 'control', ?, ?)")->execute(['Task #' . $id . ' edited: ' . $what, $who]);
$T(1, ['due_on' => '2026-12-12', 'level' => 'due', 'priority' => 3]); $L(1, 'PM task call (1-261210)', 'due not set → 2026-12-12');
$T(2, ['due_on' => '2026-12-14', 'level' => 'due', 'priority' => 3]);   // nothing says who set it
$T(3, ['due_on' => '2026-12-20', 'level' => 'routine', 'priority' => 4]); $L(3, 'CEO (session_c)', 'goal "" → "x"; due not set → 2026-12-20');
$T(13, ['due_on' => '2026-12-21']); $L(13, 'PM task call (13-1)', 'due not set → 2026-12-11'); $L(13, 'Jason', 'due 2026-12-11 → 2026-12-21');
$T(4, ['due_on' => '2026-12-22', 'due_by' => 'Jason', 'due_why' => 'the launch']);
$T(5, ['due_on' => '2026-12-09', 'cleared_at' => '2026-12-15 00:00:00']); $L(5, 'PM task call (5-1)', 'due not set → 2026-12-09');
$T(6, ['what' => 'no date']);
$T(80, ['what' => 'Goal: 1A has guides', 'owner' => 'Editorial Director', 'due_on' => '2027-01-15', 'cleared_at' => '2026-12-01 00:00:00']); $T(7, ['due_on' => '2027-01-15', 'parent_id' => 80, 'level' => 'due', 'priority' => 3]);   // a seed's date from its goal, no History line
$snap = fn () => $pdo->query('SELECT id, due_on, due_by, due_why, level, priority FROM control_gauge_tasks ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$before = $snap();
$line = QueueReview::cleanDues($pdo); $s = array_column($snap(), null, 'id');
$ok(str_starts_with($line, '2 invented due dates cleared, 3 set by a person or role kept'), 'its counts', $line);
$ok($s[1]['due_on'] === null && $s[1]['level'] === 'routine' && (int) $s[1]['priority'] === 4, 'set by a task call: cleared, Due → Routine', $s[1]);
$ok($s[2]['due_on'] === null && $s[2]['level'] === 'routine', 'no History line accounts for it: cleared', $s[2]);
$ok($s[3]['due_on'] === '2026-12-20' && $s[3]['due_by'] === 'CEO (session_c)' && $s[3]['due_why'] === '' && $s[3]['level'] === 'routine', 'set by a role: kept with its setter, its reason to come', $s[3]);
$ok($s[7]['due_on'] === '2027-01-15' && $s[7]['due_by'] === 'goal #80 (Editorial Director)' && str_starts_with($s[7]['due_why'], 'the due date of its goal #80') && QueueTruth::dueSet($s[7]), 'a date its goal carries: kept, its goal\'s owner and the goal as the reason (a real due date)', $s[7]);
$ok($s[13]['due_on'] === '2026-12-21' && $s[13]['due_by'] === 'Jason', 'the last line that set this date counts (Jason over the task call)', $s[13]);
$ok($s[4] == array_column($before, null, 'id')[4] && $s[5] == array_column($before, null, 'id')[5] && $s[6] == array_column($before, null, 'id')[6], 'one with its setter, a closed ticket and one without a date: untouched');
$ok(count(DbCopies::$calls) === 1, 'the table copied first, once');
$ok(QueueReview::cleanDues($pdo) === '' && $snap() == array_values($s), 'safe twice: the second read changes nothing');
$rec = $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = 186 AND kind = 'result'")->fetchColumn();
$ok(is_string($rec) && str_contains($rec, 'dues-186') && str_contains($rec, '#1, #2, #3, #7, #13') && str_contains($rec, 'Undo: queue.py undo-review 186 dues-186'), 'the counts and the Undo recorded on #186', $rec);
$ok(str_contains((string) $pdo->query("SELECT what FROM control_log WHERE what LIKE 'Task #1: due%'")->fetchColumn(), 'move 13476'), 'each ticket\'s History says why, citing Jason\'s ruling');
QueueReview::undoApply($pdo, QueueReview::DUE_KEY, 'test');
$ok($snap() == $before, 'the Undo puts every row back exactly');
$ok(QueueReview::cleanDues($pdo) === '', 'after its Undo it doesn\'t run again by itself');
echo $f ? "$f FAILED\n" : "all passed\n"; exit($f ? 1 : 0);
