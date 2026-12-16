<?php
// tools/queue-review-tests/queue_conditions_186_test.php — ticket #186: the stale conditions of the retired stage dispatch, cleared once
// with its Undo (QueueReview::cleanConditions → undoApply), on SQLite standing in for MySQL (a few statements rewritten; DbCopies stubbed:
// the copy-first is MySQL's own and is checked on a real database by the release's staging).
//   php queue_conditions_186_test.php <app folder: the live sync-app with this build's files over it>
// Checks: nothing while the stage dispatch still runs; the task calls' questions and help requests asked before the switch closed (after
// it, kept); their claims cleared; a Tier 5 hold the ADR manager found "already set" or "below Tier 5", or a Founder's ruling answered,
// no longer Tier 5 (an "open" one kept); on "already set", the questions asked before the verdict answered (later ones kept); closed
// tickets untouched; safe twice; the Undo puts every row back exactly; the counts on #186.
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
$pdo->exec("CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, kind TEXT DEFAULT 'fix', what TEXT DEFAULT '', stage TEXT DEFAULT 'planning', ticket TEXT DEFAULT 'work', session TEXT DEFAULT '', session_at TEXT NULL, hold TEXT DEFAULT '', tier INT NULL,
    cleared_at TEXT NULL, undone_at TEXT NULL, retired_at TEXT NULL, review_at TEXT NULL, review_why TEXT DEFAULT '', merged_into INT NULL, merged_at TEXT NULL, done_how TEXT DEFAULT '', at TEXT DEFAULT '2026-12-10 00:00:00')");
$pdo->exec("CREATE TABLE control_ticket_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, task_id INT, at TEXT, session TEXT DEFAULT '', role TEXT DEFAULT '', kind TEXT, body TEXT, answered_at TEXT NULL, context_k INT NULL, cost_usd REAL NULL, rule TEXT DEFAULT '', who_ref TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE control_queue_apply (id INTEGER PRIMARY KEY AUTOINCREMENT, plan TEXT, step TEXT, task_id INT NULL, act TEXT DEFAULT '', before_row TEXT NULL, result TEXT DEFAULT '', at TEXT, undone_at TEXT NULL, UNIQUE (plan, step))");
$pdo->exec("CREATE TABLE control_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT, tz TEXT, kind TEXT, proc TEXT, what TEXT, who TEXT, why TEXT)");
$pdo->exec("CREATE TABLE search_index_state (k TEXT PRIMARY KEY, v TEXT, v_long TEXT)");
foreach (['ControlLog', 'GaugeTasks', 'QueueReview', 'DecidingPm', 'DbCopies'] as $c) require_once "$tmp/lib/$c.php";
$f = 0; $ok = function (bool $b, string $w, $got = null) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . ($b || $got === null ? '' : ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n"; if (!$b) $f++; };
$T = fn (int $id, array $x = []) => $pdo->prepare('INSERT INTO control_gauge_tasks (id, ' . implode(', ', array_keys($x)) . ') VALUES (?' . str_repeat(', ?', count($x)) . ')')->execute(array_merge([$id], array_values($x)));
$R = fn (int $id, string $at, string $who, string $kind, string $body) => $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, at, session, kind, body) VALUES (?, ?, ?, ?, ?)')->execute([$id, $at, $who, $kind, $body]);
$adr = 'ADR manager check of the #2035 Tier 5 (handoffs/2035-tier5-briefs.md): ';
$T(1136, ['hold' => 'Still missing: a goal · Tier 5: a Founder ruling first (decisions/0180 §3)', 'tier' => 5]);
for ($i = 0; $i < 3; $i++) $R(1136, '2026-12-16 14:0' . $i . ':00', 'CEO (session_x)', 'question', 'Question ' . $i);
$R(1136, '2026-12-16 16:00:00', 'ADR manager (session_y)', 'decision', $adr . 'already set: decisions/0183 §3 and §11');
$R(1136, '2026-12-16 17:00:00', 'Builder (session_z)', 'question', 'A later question');
$T(2, ['session' => 'PM task call (2-261216140000)', 'session_at' => '2026-12-16 14:30:00']);
$R(2, '2026-12-16 14:10:00', 'PM task call (2-261216140000)', 'question', 'Help request: which table?');
$R(2, '2026-12-16 14:11:00', 'PM task call (2-261216140000)', 'question', 'Is the scope right?');
$T(3, ['session' => 'PM task call (verify-3-261216160000)', 'session_at' => '2026-12-16 16:00:00']);
$R(3, '2026-12-16 16:05:00', 'PM task call (verify-3-261216160000)', 'question', 'Help request: after the switch');
$T(1164, ['hold' => 'Tier 5: a Founder ruling first (decisions/0180 §3)', 'tier' => 5]); $R(1164, '2026-12-16 16:10:00', 'ADR manager (session_y)', 'decision', $adr . 'open: Brief 1a');
$T(749, ['hold' => 'Tier 5: a Founder ruling first (decisions/0180 §3)', 'tier' => 5]); $R(749, '2026-12-16 16:10:00', 'ADR manager (session_y)', 'decision', $adr . 'open: Brief 1b');
$R(749, '2026-12-16 17:45:00', 'CEO (session_c)', 'decision', 'Founder\'s ruling (Jason, 2026-12-16 ~17:45 UTC, Brief 1b): lift it');
$T(1321, ['hold' => 'Tier 5: a Founder ruling first (decisions/0180 §3)', 'tier' => 5]); $R(1321, '2026-12-16 16:10:00', 'ADR manager (session_y)', 'decision', $adr . 'below Tier 5: 0161 §6');
$T(9, ['cleared_at' => '2026-12-16 12:00:00', 'session' => 'PM task call (9-1)', 'session_at' => '2026-12-16 11:00:00']); $R(9, '2026-12-16 11:00:00', 'PM task call (9-1)', 'question', 'Help request: closed ticket');
$snap = fn () => [$pdo->query('SELECT id, session, session_at, hold, tier FROM control_gauge_tasks ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), $pdo->query("SELECT id, answered_at FROM control_ticket_sessions WHERE kind = 'question' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC)];
$before = $snap();

// the stage dispatch still runs: nothing
$ok(QueueReview::cleanConditions($pdo) === '' && $snap() == $before && DbCopies::$calls === [], 'the deciding PM off: nothing is touched, no copy made');
$pdo->exec("INSERT INTO search_index_state (k, v, v_long) VALUES ('deciding_pm', '', '{\"on\":true,\"key\":\"pm-2035-1\",\"at\":\"2026-12-16 15:00:00\",\"by\":\"CEO\"}')");
$line = QueueReview::cleanConditions($pdo);
$ok(count(DbCopies::$calls) === 1 && str_contains(DbCopies::$calls[0][1], 'control_gauge_tasks') && str_contains(DbCopies::$calls[0][1], 'control_ticket_sessions'), 'the tables are copied first');
$q = fn (int $id) => $pdo->query("SELECT body, answered_at IS NOT NULL AS a FROM control_ticket_sessions WHERE kind = 'question' AND task_id = $id ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
$t = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$ok($q(2) == ['Help request: which table?' => 1, 'Is the scope right?' => 1], 'a task call\'s help request and question asked before the switch: closed', $q(2));
$ok($t(2)['session'] === '' && $t(2)['session_at'] === null, 'its claim taken before the switch: cleared');
$ok($q(3) == ['Help request: after the switch' => 0] && $t(3)['session'] === 'PM task call (verify-3-261216160000)', 'a call after the switch (the PM\'s verify): kept, its claim too');
$ok($q(9) == ['Help request: closed ticket' => 0] && $t(9)['session'] === 'PM task call (9-1)', 'a closed ticket: untouched');
$ok((int) $t(1136)['tier'] === 2 && !str_contains($t(1136)['hold'], 'Tier 5') && $t(1136)['hold'] === 'Still missing: a goal', '#1136 "already set": no longer Tier 5, its other hold kept', $t(1136));
$ok($q(1136) == ['Question 0' => 1, 'Question 1' => 1, 'Question 2' => 1, 'A later question' => 0], '#1136: the questions before the ADR manager\'s verdict answered by it; a later one kept open', $q(1136));
$ok((int) $t(1321)['tier'] === 4 && $t(1321)['hold'] === '', '"below Tier 5": Tier 4, its Tier 5 hold cleared');
$ok((int) $t(749)['tier'] === 4 && $t(749)['hold'] === '', 'a Founder\'s ruling after an "open" verdict: settled, Tier 4');
$ok((int) $t(1164)['tier'] === 5 && str_contains($t(1164)['hold'], 'Tier 5'), 'an "open" verdict with no ruling yet: kept (a real brief, Needs Founder)');
$ok(str_contains($line, '4 tickets\' stale conditions cleared') && str_contains($line, '5 open questions closed (1 help requests)') && str_contains($line, '1 task-call claims cleared') && str_contains($line, '3 settled Tier 5'), 'its line counts each', $line);
$r186 = $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = 186 AND kind = 'result'")->fetchColumn();
$ok(is_string($r186) && str_contains($r186, 'undo-review 186 conditions-186'), 'the result recorded on #186 with its Undo');
$mid = $snap();
$ok(QueueReview::cleanConditions($pdo) === '' && $snap() == $mid && count(DbCopies::$calls) === 1, 'safe twice: run again, nothing changes');
$u = QueueReview::undoApply($pdo, QueueReview::COND_KEY, 'tester');
$ok(str_starts_with($u, 'Undone: ') && $snap() == $before, 'Undo: every ticket and question exactly as before', [$u, $snap()]);
$ok(QueueReview::cleanConditions($pdo) === '' && $snap() == $before, 'after its Undo it doesn\'t run again by itself');
// pure parts
$ok(QueueReview::settled([$adr . 'open: x', 'Founder\'s ruling (Jason): A']) === 'ruled' && QueueReview::settled([$adr . 'already set: y']) === 'already set' && QueueReview::settled([$adr . 'already set: y', $adr . 'open: z']) === '', 'settled(): the latest verdict counts');
$ok(QueueReview::holdWithoutTier5('Tier 5: a · Real money: b · Tier 5 · c') === 'Real money: b · c', 'holdWithoutTier5(): only the Tier 5 items go');
exec('rm -rf ' . escapeshellarg($tmp));
exit($f ? 1 : 0);
