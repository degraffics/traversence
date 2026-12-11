<?php
// tools/pipeline-repairs-tests/review-leak.php — #1136 release 3 (the CEO, 2026-12-11 ~20:10 UTC): the proving set leaked. After
// release #538 went live (19:31) and pm-task.yml came back (19:33), 40 task calls ($19) started outside the set (#81, #82, #193,
// #603, #696, #726, #1031 …). This reproduces it on a real MariaDB, end to end, with queue.py's own writer and the site's own reader:
//   1. the CEO's batch (547 review moves and a record, one commit, move 8618) written by queue.py over a file of 400 moves the site
//      has read: before this release queue.py cut the file to its last 400 as it wrote, so the first 148 reviews (every ticket below
//      #701 in the batch: #41, #81, #82, #193, #603, #696) never reached the site; GaugeTasks::fromGit applied the rest and said nothing.
//      Now every move of the last 6 hours stays, all 547 are applied, and a gap in the numbers is recorded as lost moves.
//   2. a ticket in #618's draft loop (#726, #769, #920, #1031, #1114: a draft out, a draft waiting, a plan set) was left running by a
//      proving review and stayed exempt for good, as the loop always has a step; a proving set now holds the draft loop too.
//   php tools/pipeline-repairs-tests/review-leak.php <root>/app     (it resets lv_main; MariaDB; python3 for queue.py)
require __DIR__ . '/_bench.php';
require_once $app . '/lib/QueueReview.php'; QueueReview::ensure($pdo);
$PS = 'Proving set (Jason, 2026-12-11): agents work only the 10 proving tickets (#10, #47, #51, #222, #224, #237, #367, #698, #708, #13) until they reach Done on live; this ticket waits. Undo: unreview.';
$SET = [10, 13, 47, 51, 222, 224, 237, 367, 698, 708, 1126, 1136];
$marked = fn (int $id) => $pdo->query("SELECT review_at FROM control_gauge_tasks WHERE id = $id")->fetchColumn() !== null;
$batch = function (int $id, string $status) use ($pdo) { $pdo->prepare("INSERT INTO ai_batches (ticket, name, status, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())")->execute([$id, 'site:draft-' . $id, $status]); };
$pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_git (n INT UNSIGNED NOT NULL PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NULL, session VARCHAR(80) NOT NULL DEFAULT '', result VARCHAR(400) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$queuePy = dirname(__DIR__) . '/page-audit/queue.py';

// queue.py's own add() over a file: $hours null = this release's trim; -1000 = the old trim (the newest 400 only: no move counts as recent)
$write = function (array $file, array $moves, ?int $hours) use ($queuePy): array {
    $in = tempnam(sys_get_temp_dir(), 'qm'); file_put_contents($in, json_encode(['file' => $file, 'moves' => $moves]));
    $py = 'import json,sys,importlib.util as u; s=u.spec_from_file_location("queue", sys.argv[1]); q=u.module_from_spec(s); sys.path.insert(0, __import__("os").path.dirname(sys.argv[1])); s.loader.exec_module(q)' . "\n"
        . 'h=sys.argv[3]' . "\n" . 'if h != "": q.KEEP_HOURS=int(h)' . "\n"
        . 'x=json.load(open(sys.argv[2])); d=x["file"]' . "\n" . '[q.add(d, dict(m)) for m in x["moves"]]' . "\n" . 'print(json.dumps(d))';
    $out = shell_exec('python3 -c ' . escapeshellarg($py) . ' ' . escapeshellarg($queuePy) . ' ' . escapeshellarg($in) . ' ' . escapeshellarg($hours === null ? '' : (string) $hours));
    @unlink($in); $d = json_decode((string) $out, true); if (!is_array($d)) { fwrite(STDERR, "queue.py add failed\n"); exit(1); }
    return $d;
};
// the file the site had read before the batch: moves 7671–8070, all applied
$old = []; for ($n = 7671; $n <= 8070; $n++) $old[] = ['session' => 'PM task call (733-1)', 'id' => 733, 'record' => ['kind' => 'end', 'body' => 'x'], 'n' => $n, 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600)];
$file0 = ['moves' => $old, 'last_n' => 7670];
// the open tickets: 547 outside the set (the batch's order, ascending, as the CEO's), the set, #1126 and #1136
// (the real batch: 148 tickets below #701, among them #41, #81, #82, #193, #603, #696; then 399 from #701 up)
$low = [41, 81, 82, 193, 603, 696]; for ($i = 250; count($low) < 148; $i++) if (!in_array($i, $SET, true) && !in_array($i, $low, true)) $low[] = $i;
sort($low); $ids = $low; for ($i = 701; count($ids) < 547; $i++) if (!in_array($i, $SET, true)) $ids[] = $i;
$reset = function () use ($pdo, $ids, $SET, $add) {
    $pdo->exec('DELETE FROM control_gauge_tasks'); $pdo->exec('DELETE FROM control_gauge_task_steps'); $pdo->exec('DELETE FROM control_gauge_task_git'); $pdo->exec('DELETE FROM ai_batches'); try { $pdo->exec('DELETE FROM control_log'); } catch (Throwable $x) {}
    foreach (array_merge($SET, $ids) as $id) $add($id, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
    $ins = $pdo->prepare("INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (?, UTC_TIMESTAMP(), 733, 'PM task call (733-1)', 'applied')");
    for ($n = 7671; $n <= 8070; $n++) $ins->execute([$n]);
};
$who = 'Session (session_01CXLi5i9BvotZMgLbweXvpN)';
$moves = array_map(fn ($id) => ['session' => $who, 'id' => $id, 'review' => $PS], $ids);
$moves[] = ['session' => $who, 'id' => 1136, 'record' => ['kind' => 'decision', 'body' => 'Founder decision: start the proving set.', 'role' => 'CEO']];
// the site's looks (50 moves each) until nothing is left
$pull = function (array $d) use ($pdo) { $all = []; for ($k = 0; $k < 30; $k++) { $l = GaugeTasks::fromGit($pdo, json_encode($d)); if (!$l) break; $all = array_merge($all, $l); } return $all; };
$sentFor = function (int $id) use ($pdo, &$sent) { $sent = []; $w = TaskCall::start($pdo, $id, 'scope'); $pdo->exec("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = $id"); return [$w, count($sent)]; };

// ---- 1a. the leak as it happened: the old trim (newest 400 only)
$reset();
$d = $write($file0, $moves, -1000);
$ns = array_column($d['moves'], 'n');
$t('the old trim: the batch\'s file holds only moves 8219–8618 (its first 148 cut as it was written)', min($ns) === 8219 && max($ns) === 8618 && count($ns) === 400, [min($ns), max($ns)]);
$lines = $pull($d);
$lost = array_filter([41, 81, 82, 193, 603, 696], fn ($id) => !$marked($id));
$t('… the site applied what it was given: #82, #81, #41, #193, #603, #696 were never paused (the leak)', count($lost) === 6 && $marked(726) && $marked(1031), array_values($lost));
[$w, $c] = $sentFor(82);
$t('… and no call starts on #82 now (#1136 r5: outside a proving set in force is held; at 19:4x UTC one started)', str_starts_with($w, 'under review (Proving set') && $c === 0, $w);
$gap = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_git WHERE n BETWEEN 8071 AND 8218 AND result LIKE '%refused: lost: trimmed%'")->fetchColumn();
$t('… now the site records the gap: moves 8071–8218, each a lost move, said in the log once', $gap === 148
    && (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Queue moves 8071–8218 were lost%'")->fetchColumn() === 1, $gap);
$pull($d);
$t('… once, not again at the next look', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Queue moves %were lost%'")->fetchColumn() === 1);

// ---- 1b. this release: every move of the last 6 hours stays
$reset();
$d = $write($file0, $moves, null);
$ns = array_column($d['moves'], 'n');
$t('queue.py keeps the whole batch (moves 8071–8618) and the 400 before it, all within 6 hours', min($ns) === 7671 && max($ns) === 8618, [min($ns), max($ns), count($ns)]);
$lines = $pull($d);
$open = array_filter($ids, fn ($id) => !$marked($id));
$t('the site applies all 547 reviews (50 a look): none left open outside the set', !$open && count($lines) === 548, [array_slice(array_values($open), 0, 10), count($lines)]);
$t('… the set, #1126 and #1136 run', !array_filter($SET, fn ($id) => $marked($id)));
foreach ([41, 81, 82, 193, 603, 696] as $id) { [$w, $c] = $sentFor($id); $t("… no call starts on #$id", str_starts_with($w, 'under review (Proving set') && $c === 0, $w); }
[$w, $c] = $sentFor(47);
$t('… a proving ticket (#47) starts', $w === '' && $c === 1, $w);
$t('… no move recorded lost', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_git WHERE result LIKE '%lost: trimmed%'")->fetchColumn() === 0);
// an old move still drops once it is past 6 hours and past the newest 400
$aged = array_map(fn ($m) => ['at' => gmdate('Y-m-d\TH:i:s\Z', time() - 7 * 3600)] + $m, $d['moves']);
$d2 = $write(['moves' => $aged, 'last_n' => $d['last_n'] ?? 0], [['session' => $who, 'id' => 47, 'record' => ['kind' => 'start', 'body' => 'x']]], null);
$t('… and moves older than 6 hours are trimmed to the newest 400 as before', count($d2['moves']) === 400 && max(array_column($d2['moves'], 'n')) === 8619 && (int) $d2['last_n'] === 8619, [count($d2['moves']), $d2['last_n'] ?? null]);

// ---- 2. the draft loop under a proving set (#726 a collect plan set, #1031 a draft waiting, #769 a batch draft out)
$reset();
$batch(769, 'sent'); $batch(1031, 'sent');
$d = $write($file0, [['session' => $who, 'id' => 769, 'review' => $PS], ['session' => $who, 'id' => 1031, 'review' => 'the queue review, #618']], null);
$pull($d);
$t('a proving review pauses a ticket in the draft loop (#769, its batch draft out)', $marked(769), $pdo->query('SELECT result FROM control_gauge_task_git WHERE task_id = 769')->fetchColumn());
[$w, $c] = $sentFor(769);
$t('… and its apply call is refused', str_starts_with($w, 'under review (Proving set') && $c === 0, $w);
$t('#618\'s own review still leaves the draft loop running (#1031 with its draft out)', !$marked(1031) && $sentFor(1031)[0] === '');
// the live state: a proving move that left a loop ticket running before this release ("not paused: in the draft loop: …")
$pdo->exec("UPDATE ai_batches SET status = 'ended' WHERE ticket = 1031"); $pdo->exec("UPDATE control_gauge_tasks SET review_why = '' WHERE id = 1031");
$pdo->exec("UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = " . $pdo->quote($PS) . " WHERE id = 300");   // the set in force
$batch(1031, 'sent');
$pdo->prepare("INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (9001, UTC_TIMESTAMP(), 1031, ?, 'Move 9001: not paused: in the draft loop: a draft out')")->execute([$who]);
[$w, $c] = $sentFor(1031);
$t('a ticket the set left running for the draft loop is held at its next call, its draft still out (#1031)', str_starts_with($w, 'under review (Proving set') && $c === 0 && $marked(1031), $w);

echo "\nreview-leak: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
