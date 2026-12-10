<?php
// tools/queue-review-tests/queue_review_apply_db.php — ticket #618 release 2 on a real MariaDB: the live app with this build's
// files over it.
//   php queue_review_apply_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The plan's own check; the duplicate check; a `new` move names its goal, isn't made twice, and issues with what it replaces;
// the apply: a copy first, Under review only while it runs, a group's ticket issued or its in-flight anchor kept (plan and
// drafts untouched), consolidated, done with its release, retired as History (never deleted), kept; open proposals and asks
// on closed tickets answered with their reason; repeated asks and stale claims on open ones; restocked with no agent step;
// safe twice (the same counts); Undo puts everything back (issued tickets withdrawn, kept); the moves (apply and undo).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/QueueReview.php")) { fwrite(STDERR, "usage: php queue_review_apply_db.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'PmCommand', 'DraftCheck', 'TeamRunner', 'TeamRoster'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qr2_test'); $pdo->exec('CREATE DATABASE qr2_test CHARACTER SET utf8mb4'); $pdo->exec('USE qr2_test');
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$mk = function (string $what, array $set = []) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); }
    return $id;
};
$row = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);

// the plan's own check
$ok(QueueReview::planProblems(['key' => '618-r2', 'ticket' => 618, 'review_move' => 1764, 'groups' => [['anchor' => 5, 'replaces' => [5, 6]]], 'done' => [['id' => 7, 'evidence' => 'Release #446 (live)']], 'retire' => [['id' => 8, 'why' => 'x']], 'keep' => [9]]) === [], 'a whole plan passes its check');
$bad = QueueReview::planProblems(['key' => 'x', 'ticket' => 0, 'groups' => [['title' => 'T', 'goal' => '', 'done_when' => 'd', 'replaces' => [1, 2]]], 'done' => [['id' => 2, 'evidence' => 'it looks done']], 'retire' => [['id' => 3, 'why' => '']], 'keep' => [1]]);
$ok(count($bad) >= 6, 'a plan without its key, ticket, review move, a goal, a cited release or a why, or naming a ticket twice, is refused (' . count($bad) . ' problems)');

// the duplicate check
$x1 = $mk('Fix the sign-in limiter');
$ok(QueueReview::norm('Fix the Sign-in   limiter!') === QueueReview::norm('fix the sign in limiter'), 'the same title, case, punctuation and spacing aside');
$ok(array_column(QueueReview::duplicates($pdo, 'FIX the sign in limiter.'), 0) === [$x1] && QueueReview::duplicates($pdo, 'Fix the sign-in limiter', $x1) === [], 'an open ticket with the same title is found (not itself)');
$ok(QueueReview::duplicates($pdo, 'Fix the sign-in limiter on orders') === [], 'a different title isn\'t a duplicate: no similarity number is guessed');

// the moves: a new ticket names its goal; not made twice; issued with the tickets it replaces
$o1 = $mk('Old one'); $o2 = $mk('Old two'); $o3 = $mk('Old in flight', ['stage' => 'building', 'rel' => 'x.zip']);
$mv = ['moves' => [
    ['n' => 1, 'session' => 'Builder (test)', 'new' => ['gauge' => 'area:records', 'what' => 'No goal here', 'why' => 'w']],
    ['n' => 2, 'session' => 'Builder (test)', 'new' => ['gauge' => 'area:other', 'what' => 'fix the sign in limiter!', 'why' => 'w', 'goal_words' => 'Launch gate 3']],
    ['n' => 3, 'session' => 'Builder (test)', 'new' => ['gauge' => 'area:records', 'what' => 'One ticket for the old ones', 'why' => 'w', 'goal_words' => 'Launch gate 3', 'replaces' => [$o1, $o2, $o3]]],
    ['n' => 4, 'session' => 'PM task call (1-1)', 'id' => $o1, 'apply_review' => ['path' => 'research/ai-results/x/apply.json', 'sha1' => str_repeat('a', 40)]],
    ['n' => 5, 'session' => 'Builder (test)', 'id' => 618, 'apply_review' => ['path' => '../etc/passwd', 'sha1' => 'x']],
]];
$l = GaugeTasks::fromGit($pdo, json_encode($mv));
$ok(str_contains($l[0], 'refused') && str_contains($l[0], 'names its goal'), 'a new ticket without its goal is refused');
$ok(str_contains($l[1], 'already task #' . $x1) && str_contains($l[1], 'duplicate'), 'the same title on another area: the open ticket stands, not made twice');
$nid = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE what = 'One ticket for the old ones'")->fetchColumn();
$ok($nid > 0 && (int) $row($o1)['merged_into'] === $nid && (int) $row($o2)['merged_into'] === $nid, 'a new ticket with replaces: each old one consolidated into it in the same move');
$ok($row($o3)['merged_into'] === null && str_contains($l[2], '#' . $o3 . ' kept (a release in flight)'), 'one with a release in flight is kept, with why');
$ok(str_contains($l[3], 'refused') && str_contains($l[4], 'refused'), 'a task call can\'t apply; an apply names its plan on main and its sha1');

// the apply
$pdo->exec('TRUNCATE control_gauge_tasks'); $pdo->exec('TRUNCATE control_ticket_sessions'); $pdo->exec('TRUNCATE team_runs');
$anchor = $mk('Anchor in flight'); QueueDispatch::record($pdo, $anchor, 'PM', 'decision', DraftCheck::PLAN . 'scope app/lib/X.php'); $pdo->exec("UPDATE control_gauge_tasks SET in_scope = 'app/lib/X.php' WHERE id = $anchor");
$a1 = $mk('Anchor\'s like one'); $a2 = $mk('Anchor\'s like two', ['session' => 'Builder (s1)', 'session_at' => gmdate('Y-m-d H:i:s')]);
$g1 = $mk('Group one A'); $g2 = $mk('Group one B'); $gx = $mk('Group one, a Resolution for Jason', ['ticket' => 'resolution', 'stage' => 'waiting']);
$d1 = $mk('Done already'); $d2 = $mk('Done but critical', ['level' => 'critical']);
$r1 = $mk('Not needed'); $k1 = $mk('Kept as it is', ['session' => 'Builder (old)', 'session_at' => '2026-12-01 00:00:00']);
$pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'project-manager', ?, 'gate', 'proposed', '{}')")->execute([$g1]);
QueueDispatch::record($pdo, $g2, 'PM', 'question', 'Help request: what is the scope?');
foreach ([1, 2] as $_) QueueDispatch::record($pdo, $k1, 'PM', 'question', 'Help request: same words');
foreach ([1, 2] as $_) $pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, state, proposal) VALUES (UTC_TIMESTAMP(), 'project-manager', ?, 'brief', 'proposed', '{\"a\":1}')")->execute([$k1]);
$before = array_map(fn ($id) => array_intersect_key($row($id), array_flip(['undone_at', 'cleared_at', 'done_how', 'merged_into', 'retired_at', 'review_at', 'session'])), [$anchor, $a1, $a2, $g1, $g2, $gx, $d1, $d2, $r1, $k1]);
$plan = ['key' => 'test-r2', 'ticket' => 618, 'review_move' => 1764,
    'groups' => [['anchor' => $anchor, 'replaces' => [$anchor, $a1, $a2]],
                 ['title' => 'Group one, consolidated', 'goal' => 'Launch gate 2', 'done_when' => 'It passes', 'brief' => 'Build it.', 'level' => 'urgent', 'tier' => 3, 'lane' => 'it-manager', 'lead' => $g1, 'due' => '2026-12-21', 'replaces' => [$g1, $g2, $gx]]],
    'done' => [['id' => $d1, 'evidence' => 'Release #446 (live)'], ['id' => $d2, 'evidence' => 'Release #452 (live)']],
    'retire' => [['id' => $r1, 'why' => 'Superseded by release #389']], 'keep' => [$k1]];
$res = QueueReview::apply($pdo, $plan, 'Builder (test)');
$t = $res['counts'];
$ok($t['new'] === 1 && $t['anchored'] === 1 && $t['consolidated'] === 4 && $t['done'] === 1 && $t['retired'] === 1, 'the counts: 1 new, 1 anchored, 4 consolidated, 1 done, 1 retired (' . QueueReview::words($t) . ')');
$ok($t['kept'] === 3, 'kept: the plan\'s one, the Resolution waiting for Jason, the Critical one (' . $t['kept'] . ')');
$new = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE what = 'Group one, consolidated'")->fetchColumn(); $n = $row($new);
$ok($new > 0 && $n['goal'] === 'Launch gate 2' && $n['done_when'] === 'It passes' && $n['level'] === 'urgent' && (int) $n['tier'] === 3 && (string) $n['due_on'] === '2026-12-21' && $n['gauge'] === 'area:records', 'the group\'s ticket issued with its goal, Done when, level, tier, due date and the lead\'s area');
$ok($n['lane'] === 'release-qa-lead', 'its lane: a retired lane goes to who holds it now (TeamRoster::RETIRED_LANES)');
$ok((int) $row($a1)['merged_into'] === $anchor && (int) $row($a2)['merged_into'] === $anchor && $row($anchor)['undone_at'] === null && $row($anchor)['in_scope'] === 'app/lib/X.php', 'the in-flight anchor keeps its plan; the like ones are consolidated into it');
$ok((int) $row($g1)['merged_into'] === $new && (int) $row($g2)['merged_into'] === $new && $row($gx)['merged_into'] === null, 'the group\'s old ones consolidated into the new one; the Resolution for Jason kept');
$ok($row($d1)['cleared_at'] !== null && str_contains($row($d1)['done_how'], 'Release #446') && $row($d2)['cleared_at'] === null, 'done with its cited release; a Critical one is kept running');
$ok($row($r1)['retired_at'] !== null && $row($r1)['undone_at'] !== null && str_starts_with($row($r1)['done_how'], 'Retired: '), 'retired, with why');
$ok((int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks WHERE review_at IS NOT NULL')->fetchColumn() === 0, 'Under review only while it ran: none left paused');
$ok((int) $pdo->query("SELECT COUNT(*) FROM team_runs WHERE task_id = $g1 AND settled_at IS NULL")->fetchColumn() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $g2 AND kind = 'question' AND answered_at IS NULL")->fetchColumn() === 0, 'a closed ticket\'s open proposal and ask closed');
$ok(str_contains((string) $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = $g2 AND kind = 'answer'")->fetchColumn(), 'consolidated into #' . $new), 'with its reason, on the ticket');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $k1 AND kind = 'question' AND answered_at IS NULL")->fetchColumn() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM team_runs WHERE task_id = $k1 AND settled_at IS NULL")->fetchColumn() === 1, 'a kept ticket\'s repeated ask and proposal: the older closed, one stays');
$ok($row($k1)['session'] === '' && (string) $row($a2)['session'] === '', 'a stale claim given back; a claim on a consolidated one cleared');
$ok($t['restocked'] === 2 && QueueReview::$applying === false, 'the group tickets restocked (their gate run, no agent step), and the flag down after');
$c0 = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
$res2 = QueueReview::apply($pdo, $plan, 'Builder (test)');
$ok($res2['counts'] == $t && (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $c0, 'safe twice: the same counts, no second ticket');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%tables are copied first%'")->fetchColumn() === 1, 'the copy first, once');

// Undo
$u = QueueReview::undoApply($pdo, 'test-r2', 'Builder (test)');
$after = array_map(fn ($id) => array_intersect_key($row($id), array_flip(['undone_at', 'cleared_at', 'done_how', 'merged_into', 'retired_at', 'review_at', 'session'])), [$anchor, $a1, $a2, $g1, $g2, $gx, $d1, $d2, $r1, $k1]);
if ($after !== $before) foreach ($after as $i => $a) if ($a !== $before[$i]) echo '   diff ' . $i . ': ' . json_encode($before[$i]) . ' -> ' . json_encode($a) . "\n";
$ok($after === $before, 'Undo: every ticket back as it stood (' . $u . ')');
$ok($row($new)['undone_at'] !== null && str_contains($row($new)['done_how'], 'Undo of the queue review'), 'the issued ticket withdrawn with the reason, kept');
$ok((int) $pdo->query("SELECT COUNT(*) FROM team_runs WHERE settled_at IS NULL")->fetchColumn() === 3 && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE kind = 'question' AND answered_at IS NULL")->fetchColumn() === 3, 'proposals and asks it closed are open again');
$ok(QueueReview::undoApply($pdo, 'test-r2', 'Builder (test)') === 'Nothing to undo.', 'Undo twice: nothing more');
$ok((int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $c0, 'nothing is ever deleted');

// the Team's pick honours Under review (its filter; the pick itself needs the roster, run on staging)
$src = (string) file_get_contents("$app/lib/TeamRunner.php");
$ok((bool) preg_match("/function pick\(.*?\['done', 'withdrawn', 'review'\]/s", $src), 'TeamRunner::pick leaves a ticket Under review alone (source: its filter names the state)');
$ok(str_contains((string) file_get_contents("$app/lib/QueueDispatch.php"), 'if (QueueReview::$applying) return $res;'), 'a dispatch during the apply runs no agent step (source)');

echo $f ? "\n$f failed\n" : "\nall passed\n";
exit($f ? 1 : 0);
