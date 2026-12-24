<?php
// #2377 (queue move 20815 item 3), written by the Release & QA Engineering Lead at Build: the Verify-by-code paths no_session_verify.php
// doesn't reach, on the real SupportQueue/SupportRun with MariaDB and GitHub stood in: (h) the reader's workflow off: one "Verify waits" line,
// sent once it is back; (i) a No-go: back to Resolving, a later reply doesn't resolve it, round 2's Go does; (j) the Done-when changed after a
// Go that came before the reply: the old Go never resolves it; (k) changed while a call is under way; (l) the queue paused (as live is):
// entry still sends one Verify and no session verify task; (m) the lost-call alarm clears on Verify now. Run it on a copy, never the server's app
// (it moves <app>/data/support-paused.json aside and puts it back).
//   MYSQL_TEST_DSN=… php tools/support-step5-tests/verify_by_code_paths.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 1200)) . "\n"; if (!$c) $fails++; };
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$pdo = new PDO(getenv('MYSQL_TEST_DSN'), getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
SupportQueue::reset(); $S::ensure($pdo);
$sent = []; $runner = 'active';
$R::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };
$R::$runnerState = function (string $file) use (&$runner): ?string { return $runner; };
$R::$replySender = fn ($p, $t, $title, $body, $thing) => ['pulse' => 'delivered', 'email' => 'held', 'detail' => 'quiet hours (test)'];   // #2393: the Reply step's runner drafts it at the Go; held here, so these cases deliver it by hand as before (the drafted reply's own cases: reply_step.php)
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$verifies = function (int $id) use (&$sent) { return count(array_filter($sent, fn ($s) => $s[0] === 'support-verify' && (int) ($s[1]['ticket'] ?? 0) === $id)); };
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$st = fn (int $id) => (string) $S::ticket($pdo, $id)['status'];
$DW = "/admin/config/directupload · #du-ticket shows the ticket number as text (tools/x/page.php: the ticket number is text)\n#du-claims row shows tag bad (tools/x/page.mjs: tag bad)";
$mk = function (string $subj, ?string $dw) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => 7, 'priority' => 2, 'tier' => 1], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), 'release #837 live, byte-checked')")->execute([$id]);
    $pdo->prepare("UPDATE support_tickets SET status = 'Resolving', done_when = ? WHERE id = ?")->execute([$dw, $id]);
    return $id;
};
$toVerifying = function (int $id) use ($pdo, $S) { try { $S::apply($pdo, $id, 'all_tasks_done', ['reason' => 'Every task is done'], 'the system (test)'); } catch (RuntimeException $x) { return $x->getMessage(); } return ''; };
$moveN = 0;
$back = function (int $id, string $call, array $vs, string $dw) use ($pdo, $R, &$moveN) {
    $its = []; foreach (array_values($R::verifyItems($dw)) as $k => $it) $its[] = ['n' => $k + 1, 'item' => $it, 'verdict' => $vs[$k], 'evidence' => $vs[$k] === 'Go' ? 'PASS read by code' : ($vs[$k] === 'No-go' ? 'FAIL tag bad missing' : 'not read')];
    $moveN++; return $R::fromGit($pdo, json_encode(['moves' => [['n' => 9100 + $moveN, 'event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/x/actions/runs/1', 'items' => $its, 'evidence' => 'items', 'session' => 'support-live-read (workflow run 1)']]]));
};
$callOf = function (int $id) use (&$sent) { $c = ''; foreach ($sent as $x) if ($x[0] === 'support-verify' && (int) ($x[1]['ticket'] ?? 0) === $id) $c = (string) $x[1]['call']; return $c; };
$deliver = function (int $id) use ($pdo, $S) {
    $S::line($pdo, $id, 'reply', 'Customer Support Specialists', 'Thanks: it is built and live.', '', '', '', 1, 'pulse');
    foreach ($pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $id AND action = 'reply' AND status <> 'Done'")->fetchAll(PDO::FETCH_COLUMN) as $k) $S::taskDone($pdo, (int) $k, 'reply delivered', 'Customer Support Specialists');
};
try {
    // (h) the runner off at entry: said once, nothing sent; on again: the catch-up sends it once
    $h = $mk('Runner off', $DW); $sent = []; $runner = 'disabled_manually';
    $toVerifying($h); $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock');
    $ok('(h) runner off: no Verify sent, one "Verify waits" line', $verifies($h) === 0 && $lines($h, 'Verify waits:%') === 1 && $st($h) === 'Verifying', [$verifies($h), $lines($h, 'Verify waits:%'), array_slice($S::thread($pdo, $h), -3)]);
    $runner = 'active'; $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock');
    $ok('(h) runner on again: the catch-up sends this round\'s Verify, once', $verifies($h) === 1, $verifies($h));
    // (i) a No-go result: back to Resolving with a task; the reply's delivery doesn't resolve it; the next Verifying round sends a fresh Verify
    $i = $mk('No-go', $DW); $sent = [];
    $toVerifying($i); $r = $back($i, $callOf($i), ['Go', 'No-go'], $DW);
    $ok('(i) No-go: the ticket goes back to Resolving', $st($i) === 'Resolving', [$st($i), $r, array_slice($S::thread($pdo, $i), -4)]);
    $deliver($i); $S::deriveAll($pdo, 'the clock');
    $ok('(i) a reply delivered after a No-go does not resolve it', $st($i) !== 'Resolved', $st($i));
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'fixed' WHERE ticket_id = $i AND status <> 'Done'");
    $before = $verifies($i); $w = $toVerifying($i); if ($w !== '') { $S::deriveAll($pdo, 'the clock'); }
    $ok('(i) back in Verifying (round 2): one fresh Verify by code for the new round', $st($i) === 'Verifying' && $verifies($i) === $before + 1, [$w, $st($i), $before, $verifies($i)]);
    $S::deriveAll($pdo, 'the clock');
    $ok('(i) round 2: and only one', $verifies($i) === $before + 1, $verifies($i));
    $r = $back($i, $callOf($i), ['Go', 'Go'], $DW);
    $ok('(i) round 2 Go with the reply already delivered (round 1): Resolved', $st($i) === 'Resolved', [$st($i), $r]);
    // (j) the Done-when changed after a Go-before-reply: the old Go must not pass it; the new Done-when gets its own Verify
    $j = $mk('Done-when changed mid-round', $DW); $sent = [];
    $toVerifying($j); $back($j, $callOf($j), ['Go', 'Go'], $DW);
    $DW2 = $DW . "\n#du-claims row shows tag good (tools/x/page.mjs: tag good)";
    $res = $R::applyActions($pdo, $j, [['type' => 'set_field', 'field' => 'done_when', 'value' => $DW2, 'cite' => 'test ruling', 'why' => 'test']], 'Project Manager', 'code');
    $ok('(j) the Done-when change sends a Verify for the new Done-when', $verifies($j) === 2, [$verifies($j), $res]);
    $deliver($j);
    $ok('(j) the reply delivered: the old round\'s Go does not pass it (still Verifying)', $st($j) === 'Verifying', [$st($j), array_slice($S::thread($pdo, $j), -4)]);
    $S::deriveAll($pdo, 'the clock'); $R::nextSteps($pdo);
    $ok('(j) and no third Verify from the catch-up', $verifies($j) === 2, $verifies($j));
    $back($j, $callOf($j), ['Go', 'Go', 'Go'], $DW2);
    $ok('(j) the new Done-when all Go, reply delivered: Resolved', $st($j) === 'Resolved', [$st($j), array_slice($S::thread($pdo, $j), -3)]);
    // (k) the Done-when changed while this round's call is still under way: kept as evidence, the new one sent when its results come
    $k = $mk('Done-when changed under way', $DW); $sent = [];
    $toVerifying($k); $c1 = $callOf($k);
    $DW3 = $DW . "\n#du-claims row shows tag new (tools/x/page.mjs: tag new)";
    $R::applyActions($pdo, $k, [['type' => 'set_field', 'field' => 'done_when', 'value' => $DW3, 'cite' => 'test ruling', 'why' => 'test']], 'Project Manager', 'code');
    $ok('(k) Done-when changed while call 1 is under way: no second Verify yet', $verifies($k) === 1, $verifies($k));
    $back($k, $c1, ['Go', 'Go'], $DW); $deliver($k); $S::deriveAll($pdo, 'the clock');
    $ok('(k) call 1 comes back all Go on the old Done-when, reply delivered: not Resolved, and the new Done-when\'s Verify is sent', $st($k) === 'Verifying' && $verifies($k) === 2, [$st($k), $verifies($k), array_slice($S::thread($pdo, $k), -4)]);
    // (m) the lost-call stop's alarm clears once a Verify starts again, and a Go after that with the reply delivered resolves it
    $age = function (int $id) use ($pdo) { $pdo->exec("UPDATE support_thread SET at = DATE_SUB(at, INTERVAL 3 HOUR) WHERE ticket_id = $id AND body LIKE 'Verify sent by %'"); };
    $m = $mk('Lost twice then fixed', $DW); $sent = [];
    $toVerifying($m); $age($m); $S::deriveAll($pdo, 'the clock'); $age($m); $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock');
    $ok('(m) lost twice: alarm open, 2 Verifies', ControlAlarms::openOf($pdo, 'support:verify:' . $m) !== null && $verifies($m) === 2, [$verifies($m)]);
    $R::verifyNow($pdo, $m, 'Project Manager', 'fixed'); $S::deriveAll($pdo, 'the clock');
    $ok('(m) Verify now: the lost-call alarm clears on the next look, and no extra Verify', ControlAlarms::openOf($pdo, 'support:verify:' . $m) === null && $verifies($m) === 3, [$verifies($m)]);
    $deliver($m); $back($m, $callOf($m), ['Go', 'Go'], $DW);
    $ok('(m) its Go with the reply delivered: Resolved', $st($m) === 'Resolved', [$st($m), array_slice($S::thread($pdo, $m), -3)]);
    // (l) the queue paused (as live is): Verify by code still runs at entry
    file_put_contents($pf, '{"why":"QA: paused","allow":[]}');
    SupportQueue::reset();
    $l = $mk('Paused', $DW); $sent = [];
    $toVerifying($l); $S::deriveAll($pdo, 'the clock');
    $ok('(l) with the queue paused, entry still sends one Verify by code and no session verify task', $verifies($l) === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $l AND action='verify' AND task NOT LIKE 'Read Done-when item %'")->fetchColumn() === 0, [$verifies($l), array_slice($S::thread($pdo, $l), -3)]);
    @unlink($pf);
} catch (Throwable $x) { $ok('no throw', false, $x->getMessage() . ' @' . $x->getFile() . ':' . $x->getLine()); }
finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
