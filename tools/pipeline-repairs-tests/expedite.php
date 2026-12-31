<?php
// tools/pipeline-repairs-tests/expedite.php: ticket #1136 (pipeline repairs), item 6: the expedite flag. An expedited ticket is
// taken next, ahead of the queue's order, set only with the Founder's recorded direction cited (the CEO with the Founder,
// 2026-12-11, on queue move 7895's suggestion). On a real MariaDB, with the live app and this build's files over it.
//   php expedite.php <live sync-app> <build folder> [<another build folder> …]   (DB_HOST, DB_USERNAME, DB_PASSWORD; database pr6_test)
// The migration runs twice, add-only; the order (QueueTruth::sortKey: the Team's pick, lanes and drafts; the drain; the export
// for sessions) puts an expedited ticket before an older Critical one; two expedited keep the order they were expedited in;
// the flag needs its citation (who and where), is refused for a task call, a closed ticket and an unknown one; its level, tier
// and gate are unchanged; clearing it (the Undo) puts it back in the order; queue.py writes and refuses the same.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $builds = array_map(fn ($b) => rtrim($b, '/'), array_slice($argv, 2));
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php expedite.php <live sync-app> <build root>...', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
foreach ($builds as $b) tv_args_guard('php expedite.php <live sync-app> <build root>...', ['build root' => [$b, 'app']]);
if (!is_file("$app/lib/GaugeTasks.php") || !$builds || !array_filter($builds, fn ($b) => is_file("$b/app/lib/QueueTruth.php"))) { fwrite(STDERR, "usage: php expedite.php <live sync-app> <build folder> [<build folder> …]\n"); exit(2); }
$S = sys_get_temp_dir() . '/pr6-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
foreach ($builds as $b) exec('cp -r ' . escapeshellarg("$b/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS pr6_test'); $root->exec('CREATE DATABASE pr6_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=pr6_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $show = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; if (!$p && $show !== null) echo '       ' . json_encode($show) . "\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$index = "| Num | Title | Status | Replaced by | Notes |\n|---|---|---|---|---|\n| 0179 | [0179: Work queue tickets and the release batch](0179-batch.md) | Accepted |  | 0 |\n";
DocsRepo::$fake = function ($m, $url, $json) use ($index) {
    if ($m === 'GET' && str_ends_with($url, '/releases/checkouts.json')) return [200, '{"claims":[]}'];
    if ($m === 'GET' && str_ends_with($url, '/decisions/index.md')) return [200, $index];
    return [404, '{"message":"Not Found"}'];
};
$r = new ReflectionClass('DocsRepo'); if ($r->hasMethod('dir')) { $m = $r->getMethod('dir'); $m->setAccessible(true); foreach (glob($m->invoke(null) . '/*.txt') ?: [] as $f) @unlink($f); }
$pdo = Database::connection();
foreach (['GaugeTasks', 'ControlLog', 'QueueTruth', 'QueueDispatch', 'PmCommand', 'TeamRunner', 'TicketIntake'] as $c) require_once "$S/app/lib/$c.php";
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); TicketIntake::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
$CITE = 'Jason, 2026-12-11, queue move 7899';

// 1. the migration: twice, add-only (before QueueTruth::ensure adds the same)
$mig = ''; foreach ($builds as $b) if (is_file("$b/app/migrations/2026-12-11-pipeline-repairs-1136-expedite.sql")) $mig = "$b/app/migrations/2026-12-11-pipeline-repairs-1136-expedite.sql";
$sql = $mig !== '' ? (string) file_get_contents($mig) : '';
$t('the expedite migration is in the build', $sql !== '');
$cols = fn () => (string) $pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'pr6_test' AND TABLE_NAME = 'control_gauge_tasks'")->fetchColumn();
$t('before it, the ticket has no expedite columns', !str_contains($cols(), 'expedited_at'));
foreach ([1, 2] as $run) { $e = ''; try { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); } catch (Throwable $x) { $e = $x->getMessage(); } $t("the migration runs (run $run)" . ($e ? ": $e" : ''), $e === ''); }
$t('the ticket has expedited_at and expedited_why', str_contains($cols(), 'expedited_at') && str_contains($cols(), 'expedited_why'));
$t('it changes no rows and is Bluehost-safe (no UPDATE, DELETE, DROP; no DELIMITER, procedure or IF NOT EXISTS inside ALTER; R34)',
    !preg_match('/\b(UPDATE|DELETE|DROP|TRUNCATE|MODIFY|DELIMITER|PROCEDURE)\b|ALTER TABLE[^;]*IF NOT EXISTS/i', preg_replace('/^--.*$/m', '', $sql)));
QueueTruth::ensure($pdo);
$t('QueueTruth::ensure after it changes nothing (and adds the same where it hasn\'t run)', substr_count($cols(), 'expedited_') === 2);

// 2. the order, pure (QueueTruth::sortKey)
$now = (int) strtotime('2026-12-11 16:00:00 UTC'); $ago = fn (int $s) => gmdate('Y-m-d H:i:s', $now - $s);
$row = fn (array $x) => $x + ['id' => 1, 'at' => $ago(3600), 'stage' => 'planning', 'ticket' => 'work', 'cleared_at' => null, 'undone_at' => null, 'due_on' => null, 'level' => '', 'level_at' => null, 'priority' => null, 'expedited_at' => null, 'expedited_why' => ''];
$q = [$row(['id' => 1, 'level' => 'critical', 'level_at' => $ago(86400), 'at' => $ago(90000)]), $row(['id' => 2, 'level' => 'urgent', 'level_at' => $ago(7200)]),
    $row(['id' => 3, 'level' => 'routine', 'at' => $ago(600), 'expedited_at' => $ago(60), 'expedited_why' => $CITE]), $row(['id' => 4, 'level' => 'due', 'due_on' => '2026-12-01']),
    $row(['id' => 5, 'level' => 'routine', 'at' => $ago(300), 'expedited_at' => $ago(120), 'expedited_why' => $CITE])];
$ids = fn (array $a) => array_map(fn ($x) => (int) $x['id'], $a);
$t('an expedited Routine ticket is before an older Critical one; two expedited in the order they were expedited', $ids(QueueTruth::order($q, $now, 7)) === [5, 3, 1, 2, 4], $ids(QueueTruth::order($q, $now, 7)));
$t('without the flag the order is as before (#609): Critical, Urgent, Due, Routine', $ids(QueueTruth::order(array_map(fn ($x) => ['expedited_at' => null] + $x, $q), $now, 7)) === [1, 2, 4, 3, 5]);
$t('a row from before the column (no expedited_at key) sorts as before', QueueTruth::sortKey(array_diff_key($q[0], ['expedited_at' => 1, 'expedited_why' => 1]), $now, 7)[0] === 0 && !QueueTruth::expedited(['id' => 9]));
$t('an expedited ticket keeps its level, late and stalled flags (the order only)', QueueTruth::level($q[2]) === 'routine' && QueueTruth::stallMinutes(QueueTruth::level($q[2])) === null);
// a list rotated after it was ordered (the drafts' turn): the expedited one is first again, the rest keep their turn
$rot = TeamRunner::rotate(QueueTruth::order($q, $now, 7), 1);
$t('the drafts\' turn (rotate) would put it behind; ahead() puts expedited first, the rest in their turn', $ids($rot) === [2, 4, 5, 3, 1] && $ids(QueueTruth::ahead($rot)) === [5, 3, 2, 4, 1], [$ids($rot), $ids(QueueTruth::ahead($rot))]);
$t('TeamRunner::draftBatch takes its turn through ahead()', (bool) preg_match('/\$want = QueueTruth::ahead\(self::rotate\(\$want, \$after\)\);/', (string) file_get_contents("$S/app/lib/TeamRunner.php")));

// 3. on the database: set by a git move with its citation; taken before an older Critical one
$mk = function (string $what, string $level = '') use ($pdo) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1); if ($level !== '') QueueTruth::set($pdo, $id, $level, 'tester'); return $id; };
$crit = $mk('Site down on the orders page', 'critical'); $pdo->exec("UPDATE control_gauge_tasks SET at = at - INTERVAL 2 DAY, level_at = level_at - INTERVAL 2 DAY WHERE id = $crit");
$urg = $mk('Today\'s fix', 'urgent'); $rt = $mk('A routine tidy'); $rt2 = $mk('Another routine tidy');
$open = fn () => array_values(array_filter(GaugeTasks::queue($pdo), fn ($x) => !in_array($x['state'], ['done', 'withdrawn'], true)));
$t('before: the Team\'s order starts with the Critical one', $ids(TeamRunner::order($open(), $pdo))[0] === $crit, $ids(TeamRunner::order($open(), $pdo)));
$mailBefore = (int) ($pdo->query("SHOW TABLES LIKE 'founder_mail_sent'")->fetchColumn() ? $pdo->query('SELECT COUNT(*) FROM founder_mail_sent')->fetchColumn() : 0);
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'CEO (session_C)', 'id' => $rt, 'expedite' => $CITE]]]));
$R = GaugeTasks::task($pdo, $rt);
$t('a git move expedites it, with the citation kept on the ticket', str_contains(implode(' ', $lines), 'Expedited: taken next') && (string) $R['expedited_at'] !== '' && $R['expedited_why'] === $CITE, $lines);
$t('… its History cites the Founder\'s recorded direction', (bool) array_filter(GaugeTasks::history($pdo, $rt), fn ($h) => str_contains((string) $h['what'], 'expedited: taken next, ahead of the queue\'s order') && str_contains((string) $h['what'], $CITE)));
$t('… its level, priority number and tier are unchanged (no Critical, nobody emailed)', $R['level'] === 'routine' && (int) $R['priority'] === 4 && $R['tier'] === GaugeTasks::task($pdo, $rt2)['tier']
    && (int) ($pdo->query("SHOW TABLES LIKE 'founder_mail_sent'")->fetchColumn() ? $pdo->query('SELECT COUNT(*) FROM founder_mail_sent')->fetchColumn() : 0) === $mailBefore);
$t('… its next step ran now (the event, R38): the Project Manager has it, at its gate', (string) $R['owner'] === QueueDispatch::pm($pdo) && (string) $R['hold_at'] !== '', [$R['owner'], $R['hold_at']]);
$t('… no gate is skipped: it is still at Planning, held for what it misses', $R['stage'] === 'planning' && str_contains((string) $R['hold'], 'Still missing'), $R['hold']);
$ord = $ids(TeamRunner::order($open(), $pdo));
$t('the Team\'s order (pick, lanes, drafts): the expedited ticket first, then the older Critical one', $ord[0] === $rt && $ord[1] === $crit, $ord);
$rep = GaugeTasks::report($pdo); $by = []; foreach ($rep['requests'] as $x) $by[$x['id']] = $x;
$t('report() exports it for the sessions: expedited_utc and its citation; \'\' on the others', ($by[$rt]['expedited_utc'] ?? '') !== '' && str_ends_with($by[$rt]['expedited_utc'], 'Z') && ($by[$rt]['expedited_why'] ?? '') === $CITE && ($by[$crit]['expedited_utc'] ?? 'x') === '', $by[$rt] ?? null);

// 4. the drain's order (40 a run): the newest ticket, expedited, is inside the run, ahead of 40 older Urgent ones
$pdo->exec("UPDATE control_gauge_tasks SET hold_at = UTC_TIMESTAMP() WHERE kind = 'fix'");   // everything so far was checked just now
$old = []; for ($i = 1; $i <= 40; $i++) $old[] = $mk('An urgent ticket ' . $i, 'urgent');
$pdo->exec('UPDATE control_gauge_tasks SET at = at - INTERVAL 1 DAY, level_at = level_at - INTERVAL 1 DAY, hold_at = NULL, owner = \'\' WHERE id IN (' . implode(',', $old) . ')');
$late = $mk('The newest ticket, expedited'); QueueTruth::expedite($pdo, $late, $CITE, 'CEO (session_C)');
$pdo->exec("UPDATE control_gauge_tasks SET hold_at = NULL, hold = '', owner = '' WHERE id = $late");   // as if its hourly check were due
$pdo->exec("UPDATE control_gauge_tasks SET hold = '' WHERE id IN (" . implode(',', $old) . ')');
QueueDispatch::drain($pdo);
$checked = fn (int $id) => (string) $pdo->query("SELECT COALESCE(hold_at, '') FROM control_gauge_tasks WHERE id = $id")->fetchColumn() !== '';
$n = count(array_filter($old, $checked));
$t('the drain checks the expedited ticket first: it is in the run of 40, and one of the 40 older Urgent ones waits for the next', $checked($late) && $n === 39, [$checked($late), $n]);
$pdo->exec("UPDATE control_gauge_tasks SET hold_at = UTC_TIMESTAMP() WHERE id IN (" . implode(',', $old) . ") OR id = $late");
$pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP() WHERE id IN (" . implode(',', $old) . ") OR id = $late");   // out of the way

// 5. refusals: no citation, half a citation, a task call, a closed ticket, an unknown one
$e = $throws(fn () => QueueTruth::expedite($pdo, $rt2, 'the CEO wants it today', 'CEO (session_C)'));
$t('a citation that names neither the Founder nor where it is recorded is refused, with why', str_contains($e, 'cites the Founder\'s recorded direction') && !QueueTruth::expedited(GaugeTasks::task($pdo, $rt2)), $e);
$t('… naming him but not where it is recorded is refused', str_contains($throws(fn () => QueueTruth::expedite($pdo, $rt2, 'Jason said so', 'x')), 'where it is recorded'));
$t('… naming where but not him is refused', str_contains($throws(fn () => QueueTruth::expedite($pdo, $rt2, 'queue move 7899', 'x')), 'cites the Founder'));
foreach (['Jason, 2026-12-11, queue move 7899', 'the Founder, decisions/0182 note', 'Founder ruling of 2026-12-11'] as $c) { $x = $mk('Cite ' . md5($c)); $t('a citation "' . $c . '" is taken', str_contains(QueueTruth::expedite($pdo, $x, $c, 'CEO (session_C)'), 'Expedited')); $pdo->exec("UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP() WHERE id = $x"); }
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'PM task call (7-261211160000)', 'id' => $rt2, 'expedite' => $CITE]]]));
$t('a task call never expedites a ticket (decisions/0182 §2.5, R0)', !QueueTruth::expedited(GaugeTasks::task($pdo, $rt2)) && str_contains(implode(' ', $lines), 'a task call never'), $lines);
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 3, 'session' => 'CEO (session_C)', 'id' => $rt2, 'expedite' => 'please']]]));
$t('a git move without the citation is refused, kept with its reason, and changes nothing', !QueueTruth::expedited(GaugeTasks::task($pdo, $rt2)) && str_contains((string) $pdo->query('SELECT result FROM control_gauge_task_git WHERE n = 3')->fetchColumn(), 'cites the Founder'), $lines);
$done = $mk('A closed one'); GaugeTasks::withdraw($pdo, $done, 'not needed', 'tester');
$t('a closed ticket isn\'t expedited', str_contains($throws(fn () => QueueTruth::expedite($pdo, $done, $CITE, 'x')), 'only an open ticket'));
$t('an unknown ticket is refused', str_contains($throws(fn () => QueueTruth::expedite($pdo, 999999, $CITE, 'x')), 'isn\'t there'));

// 6. edge cases: again, a changed citation, a second expedited ticket
$at = (string) GaugeTasks::task($pdo, $rt)['expedited_at'];
$t('expediting it again with the same citation changes nothing', QueueTruth::expedite($pdo, $rt, $CITE, 'CEO (session_C)') === 'It\'s expedited already.');
sleep(1);
$say = QueueTruth::expedite($pdo, $rt, $CITE . ' (and move 7895)', 'CEO (session_C)'); $R = GaugeTasks::task($pdo, $rt);
$t('a changed citation is kept, and its place among the expedited stays', str_contains($say, 'citation is changed') && (string) $R['expedited_at'] === $at && str_ends_with((string) $R['expedited_why'], '(and move 7895)'));
QueueTruth::expedite($pdo, $rt2, $CITE, 'CEO (session_C)');
$ord = $ids(TeamRunner::order($open(), $pdo));
$t('two expedited: the one expedited first is first, both before the Critical one', array_slice($ord, 0, 3) === [$rt, $rt2, $crit], $ord);

// 7. un-expedite (the Undo): back in the queue's order
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 4, 'session' => 'CEO (session_C)', 'id' => $rt, 'expedite' => ''], ['n' => 5, 'session' => 'CEO (session_C)', 'id' => $rt2, 'expedite' => '']]]));
$R = GaugeTasks::task($pdo, $rt);
$t('an empty citation clears it (the Undo)', str_contains(implode(' ', $lines), 'No longer expedited') && $R['expedited_at'] === null && $R['expedited_why'] === '', $lines);
$t('… its History says so, with what it cited', (bool) array_filter(GaugeTasks::history($pdo, $rt), fn ($h) => str_contains((string) $h['what'], 'no longer expedited: back in the queue\'s order') && str_contains((string) $h['what'], 'move 7899')));
$ord = $ids(TeamRunner::order($open(), $pdo));
$t('… the order is the queue\'s again: Critical, Urgent, then the Routine ones oldest first', $ord === [$crit, $urg, $rt, $rt2], $ord);
$t('… clearing one that isn\'t expedited says so and changes nothing', QueueTruth::expedite($pdo, $rt, '', 'x') === 'It isn\'t expedited.');
$t('… report() no longer exports it as expedited', (array_values(array_filter(GaugeTasks::report($pdo)['requests'], fn ($x) => $x['id'] === $rt))[0]['expedited_utc'] ?? 'x') === '');

// 8. a new ticket expedited in the same move (queue.py new … --expedite): the session way, then the flag
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 6, 'session' => 'CEO (session_C)', 'new' => ['gauge' => 'area:issues', 'what' => 'Wrap the history line', 'why' => 'x', 'type' => 'issue', 'words' => 'On /admin/config/control the history line is cut short; it should wrap instead.', 'adrs' => '0179'], 'expedite' => $CITE]]]));
$nw = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE what = 'Wrap the history line'")->fetchColumn();
$t('a new ticket and its expedite in one move: made the session way, then taken next', $nw > 0 && QueueTruth::expedited(GaugeTasks::task($pdo, $nw)) && $ids(TeamRunner::order($open(), $pdo))[0] === $nw, $lines);

// 9. queue.py: the same move, the same refusal (no git: move_of only)
$qp = ''; foreach ($builds as $b) if (is_file("$b/tools/page-audit/queue.py")) $qp = "$b/tools/page-audit/queue.py";
$docs = getenv('TRAVERSENCE_DOCS') ?: '/home/user/traversence';
if ($qp === '' || !is_dir("$docs/tools/page-audit")) $t('queue.py is in the build and the governance repo is here (set TRAVERSENCE_DOCS): not run', false);
else {
    $tmp = "$S/qp"; @mkdir($tmp); foreach (glob("$docs/tools/page-audit/*.py") as $f) copy($f, "$tmp/" . basename($f)); copy($qp, "$tmp/queue.py");
    $py = 'import sys, json, argparse; sys.path.insert(0, ' . json_encode($tmp) . '); import queue as q' . "\n"
        . 'import ticket; ticket.check = lambda *a, **k: ""' . "\n"   // no ticket file on the bench
        . 'ns = lambda **k: argparse.Namespace(**dict(dict(as_="CEO (session_C)", what=None, why=None, gauge=None, goal=None, source=None, priority=None, asked_by=None, due=None, done_when=None, type=None, words=None, ref=None, replaces=None, take=False, expedite=None, note=None, local=True, arg=None, id=None), **k))' . "\n"
        . 'out = {}' . "\n"
        . 'out["set"] = q.move_of(ns(cmd="expedite", id="1136", arg="Jason, 2026-12-11, queue move 7899"))' . "\n"
        . 'out["clear"] = q.move_of(ns(cmd="expedite", id="1136", arg="none"))' . "\n"
        . 'out["new"] = q.move_of(ns(cmd="new", gauge="area:issues", what="A", why="B", goal="G", expedite="the Founder, decisions/0182 note"))' . "\n"
        . 'try:' . "\n" . '    q.move_of(ns(cmd="expedite", id="1136", arg="because it is late")); out["bad"] = "taken"' . "\n" . 'except SystemExit as e:' . "\n" . '    out["bad"] = str(e)' . "\n"
        . 'print(json.dumps(out))';
    file_put_contents("$tmp/t.py", $py); $o = []; exec('cd ' . escapeshellarg($tmp) . ' && python3 t.py 2>&1', $o, $rc); $j = json_decode((string) end($o), true) ?: [];
    $t('queue.py expedite <id> "<citation>" writes the move', $rc === 0 && ($j['set']['expedite'] ?? '') === 'Jason, 2026-12-11, queue move 7899' && (int) ($j['set']['id'] ?? 0) === 1136, $o);
    $t('queue.py expedite <id> none writes the Undo', array_key_exists('expedite', $j['clear'] ?? []) && $j['clear']['expedite'] === '');
    $t('queue.py new … --expedite carries it beside the new ticket', ($j['new']['expedite'] ?? '') === 'the Founder, decisions/0182 note' && isset($j['new']['new']));
    $t('queue.py refuses an expedite with no citation, before anything is written', str_contains((string) ($j['bad'] ?? ''), 'cites the Founder'), $j['bad'] ?? null);
}

// 10. the files parse, in PHP 8.0's words
foreach (['QueueTruth', 'QueueDispatch', 'TeamRunner', 'GaugeTasks'] as $f) { $o = []; exec('php -l ' . escapeshellarg("$S/app/lib/$f.php") . ' 2>&1', $o, $rc); $t("$f.php parses", $rc === 0, $o); }
$t('PHP 8.0 only in QueueTruth.php: no readonly, enum, never or first-class callable', !preg_match('/\breadonly\b|^\s*enum\s+\w+|\):\s*never\b|\w\(\.\.\.\)/m', (string) file_get_contents("$S/app/lib/QueueTruth.php")));

exec('rm -rf ' . escapeshellarg($S));
echo "\nexpedite: $ok passed, $bad failed\n"; exit($bad ? 1 : 0);
