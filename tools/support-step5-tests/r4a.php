<?php
// Support queue step 5, r4a: Diagnostic, Escalate, add task / task done, Mark Done, and the four fixes from the #791 check (addTaskAll skips, link in one
// transaction, a reason for unmerge and link, the builder can't verify). Real SupportQueue on MariaDB.
//   MYSQL_TEST_DSN=… php r4a.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php r4a.php <site root>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; SupportQueue::$follow = false;   // r5t: this test walks one engine move at a time; r5t.php tests the status following the work
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$mk = fn (string $subj, array $o = []) => $S::open($pdo, $o + ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subj, 'request' => 'What happened', 'sent_by' => 'T', 'priority' => 4, 'tier' => 1], 'Code');
$status = fn (int $i) => (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $i")->fetchColumn();
$tierOf = fn (int $i) => (int) $pdo->query("SELECT tier FROM support_tickets WHERE id = $i")->fetchColumn();
$thread = fn (int $i) => $S::thread($pdo, $i);
$tn = fn (int $i) => count($S::thread($pdo, $i));
$lastOf = function (int $i) use ($S, $pdo) { $t = $S::thread($pdo, $i); return end($t); };
$has = fn (array $rows, string $needle) => count(array_filter($rows, fn ($r) => strpos((string) $r['body'], $needle) !== false)) > 0;
$refuses = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $x) { return $x->getMessage(); } };
$to = function (int $i, string $st) use ($S, $pdo) {   // walk a ticket to a status through the engine
    $path = ['Diagnosing' => [['picked_up', ['owner' => 'Maria']]], 'Evaluating' => [['picked_up', ['owner' => 'Maria']], ['cause_found', []]]];
    foreach ($path[$st] ?? [] as [$ev, $c]) $S::apply($pdo, $i, $ev, $c + ['reason' => 'step'], 'Walker');
};

// ---- fix 1: addTaskAll skips merged and Closed tickets, says so per ticket, throws on an unknown id ------------------------------------------
$keep = $mk('Keeper'); $a = $mk('Open A'); $b = $mk('Open B'); $dup = $mk('A duplicate'); $cl = $mk('Closed one');
$S::merge($pdo, $dup, $keep, 'Maria', '', 'same');
$to($cl, 'Diagnosing'); $S::apply($pdo, $cl, 'closed_set', ['reason' => 'r', 'cite' => 'decisions/0184'], 'Maria');
$tc = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn(); $tl = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn();
$c0 = $tc(); $l0 = $tl();
$r = $S::addTaskAll($pdo, [$a, $dup, $b, $cl], 'Check the hours', 'task', 'Support agent', 'Maria');
$ok('addTaskAll: a merged and a Closed ticket are skipped inside the library, each named with its reason; the open ones get the task', is_array($r) && $r['added'] === 2 && count($r['skipped']) === 2 && strpos(json_encode($r['skipped']), 'merged into') !== false && strpos(json_encode($r['skipped']), 'closed') !== false && $tc() === $c0 + 2 && $tl() === $l0 + 2, $r);
$ok('addTaskAll: no task and no thread line on the skipped tickets', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id IN ($dup, $cl)")->fetchColumn() === 0 && !$has($thread($dup), 'Task added') && !$has($thread($cl), 'Task added'));
$c1 = $tc(); $l1 = $tl();
$ok('addTaskAll: an unknown id fails them all, nothing written', $refuses(fn () => $S::addTaskAll($pdo, [$a, 999999], 'x', 'task', 'A', 'M')) === 'No ticket #999999.' && $tc() === $c1 && $tl() === $l1);
$r = $S::addTaskAll($pdo, [$dup, $cl], 'Nothing', 'task', 'A', 'M');
$ok('addTaskAll: all skipped is not an error: added 0, both reported', $r['added'] === 0 && count($r['skipped']) === 2 && $tc() === $c1);
$ok('addTask on a merged or a Closed ticket is refused by the library too', strpos($refuses(fn () => $S::addTask($pdo, $dup, 't', 'task', 'A', 'M')), 'merged into another ticket') !== false && strpos($refuses(fn () => $S::addTask($pdo, $cl, 't', 'task', 'A', 'M')), 'closed') !== false);

// ---- fix 2: link "wait on" is one transaction ---------------------------------------------------------------------------------------------
$W = $mk('Waiter'); $T = $mk('Target'); $to($W, 'Evaluating'); $S::addTask($pdo, $W, 'a task', 'task', 'A', 'A'); $S::apply($pdo, $W, 'tasks_set', ['reason' => 'x'], 'Maria');   // Resolving
$wn = $tn($W); $tnn = $tn($T);
$pdo->exec('RENAME TABLE support_ticket_links TO support_ticket_links_x');
$m = $refuses(fn () => $S::link($pdo, $W, [$T], 'wait', 'Maria', '', 'its fix comes first'));
$pdo->exec('RENAME TABLE support_ticket_links_x TO support_ticket_links');
$ok('link wait: a failed link insert rolls the move back: the ticket is still Resolving, no Pending, no thread line on either ticket', $m !== '' && $status($W) === 'Resolving' && $tn($W) === $wn && $tn($T) === $tnn && !$pdo->inTransaction(), $m);
$logN = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $W AND to_status = 'Pending'")->fetchColumn();
$say = $S::link($pdo, $W, [$T], 'wait', 'Maria', '', 'its fix comes first');
$ok('link wait: success moves to Pending · Other ticket and writes the link, and the reason is on both tickets\' threads', strpos($say, 'Waiting on') === 0 && $status($W) === 'Pending' && (int) $pdo->query("SELECT COUNT(*) FROM support_ticket_links WHERE ticket_id = $W AND other_id = $T AND kind = 'waits_on' AND removed_at IS NULL")->fetchColumn() === 1 && $has($thread($W), 'its fix comes first') && $has($thread($T), 'its fix comes first') && $logN === 0);
$ok('link wait: it still resumes by itself when the other closes (after() runs after the commit)', (function () use ($S, $pdo, $T, $W, $status, $to) { $to($T, 'Diagnosing'); $S::apply($pdo, $T, 'closed_set', ['reason' => 'done', 'cite' => 'decisions/0184'], 'Maria'); return $status($W) === 'Resolving'; })());

// ---- fix 3: a reason for unmerge and link ------------------------------------------------------------------------------------------------
$k2 = $mk('Keeper 2'); $d2 = $mk('Dup 2'); $S::merge($pdo, $d2, $k2, 'Maria', '', 'same');
$m1 = $refuses(fn () => $S::unmerge($pdo, $d2, 'Maria')); $m2 = $refuses(fn () => $S::unmerge($pdo, $d2, 'Maria', '', '   '));
$ok('unmerge: no reason is refused ("Say why"), and it stays merged', strpos($m1, 'Say why') === 0 && strpos($m2, 'Say why') === 0 && $S::ticket($pdo, $d2)['merged_into'] !== null);
$S::unmerge($pdo, $d2, 'Maria', '', 'merged by mistake');
$ok('unmerge: with a reason it restores, and the reason is on both tickets\' threads (who, what, why)', $S::ticket($pdo, $d2)['merged_into'] === null && $has($thread($d2), 'Merge undone') && $has($thread($d2), 'merged by mistake') && $has($thread($k2), 'merged by mistake') && (string) $lastOf($d2)['agent'] === 'Maria');
$x = $mk('Link X'); $y = $mk('Link Y'); $before = $tn($x);
$ok('link: no reason is refused for a group and for a wait, nothing written', strpos($refuses(fn () => $S::link($pdo, $x, [$y], 'group', 'M')), 'Say why') === 0 && strpos($refuses(fn () => $S::link($pdo, $x, [$y], 'wait', 'M')), 'Say why') === 0 && $tn($x) === $before);
$S::link($pdo, $x, [$y], 'group', 'Maria', '', 'same customer');
$ok('link group: the reason is on both threads', $has($thread($x), 'same customer') && $has($thread($y), 'same customer'));

// ---- add task / task done ----------------------------------------------------------------------------------------------------------------
$tk = $mk('Task flow'); $to($tk, 'Evaluating');
$t1 = $S::addTask($pdo, $tk, 'Find the page', 'task', 'Support agent', 'Maria'); $t2 = $S::addTask($pdo, $tk, 'Fix the page', 'task', 'Support agent', 'Maria');
$ok('task done: needs evidence; refused empty; refused for a task on another ticket; done with evidence writes the line with the proof', $refuses(fn () => $S::taskDone($pdo, $t1, '  ', 'Maria')) !== '' && strpos($refuses(fn () => $S::taskDone($pdo, $t1, 'ok', 'Maria', '', $a)), 'isn\'t on this ticket') !== false && $S::taskDone($pdo, $t1, 'read /admin/x: shows Y', 'Maria', '', $tk) === 'Done.' && (string) $lastOf($tk)['evidence'] === 'read /admin/x: shows Y');
$ok('task done twice is refused', strpos($refuses(fn () => $S::taskDone($pdo, $t1, 'again', 'Maria')), 'already done') !== false);

// ---- Mark Done -----------------------------------------------------------------------------------------------------------------------------
$S::apply($pdo, $tk, 'tasks_set', ['reason' => 'x'], 'Maria'); $tkRow = fn () => $S::ticket($pdo, $tk);
$ok('Mark Done: while a task is open its why reads "1 task not done" (the button\'s title) and the engine refuses', $S::markDoneWhy($pdo, $tkRow()) === '1 task not done' && strpos($refuses(fn () => $S::markDone($pdo, $tk, 'Maria')), '1 of 2 task') !== false && $status($tk) === 'Resolving');
$S::taskDone($pdo, $t2, 'checked live', 'Maria');
$ok('Mark Done: with every task done the why is empty; it moves Resolving → Verifying and the thread shows who and when', $S::markDoneWhy($pdo, $tkRow()) === '' && $S::markDone($pdo, $tk, 'Maria') === 'Moved: Resolving → Verifying.' && $status($tk) === 'Verifying' && (string) $lastOf($tk)['agent'] === 'Maria' && (string) $lastOf($tk)['at'] !== '' && (string) $lastOf($tk)['to_status'] === 'Verifying');
$ok('Mark Done: outside Resolving it says so', strpos($S::markDoneWhy($pdo, $S::ticket($pdo, $mk('Fresh'))), 'for a ticket in Resolving; it is in Incoming') !== false);

// ---- Verifying is by the fixed procedure: the one who did the work can't verify -------------------------------------------------------------
$S::line($pdo, $tk, 'reply', 'Maria', 'Fixed', '', '', '', 1, 'email and inbox');
$items = [['item' => 'page', 'go' => true, 'evidence' => 'read']];
$v1 = $refuses(fn () => $S::apply($pdo, $tk, 'verify_pass', ['items' => $items], 'Maria'));   // Maria is the owner and marked it done
$v2 = $refuses(fn () => $S::apply($pdo, $tk, 'verify_fail', ['reason' => 'gap'], 'maria'));
$ok('verify: the owner / whoever marked it done can\'t verify (pass or fail), case aside; nothing changes', strpos($v1, 'can\'t verify') !== false && strpos($v2, 'can\'t verify') !== false && $status($tk) === 'Verifying');
$r = $S::apply($pdo, $tk, 'verify_pass', ['items' => $items], 'Independent checker');
$ok('verify: another session or role can', $r['to'] === 'Resolved');

// ---- Escalate ------------------------------------------------------------------------------------------------------------------------------
$e = $mk('Escalate me', ['priority' => 1, 'tier' => 3]); $to($e, 'Evaluating'); $en = $tn($e);
$ok('escalate: no reason is refused, nothing written', strpos($refuses(fn () => $S::escalate($pdo, $e, '  ', 'Maria')), 'Say why') === 0 && $status($e) === 'Evaluating' && $tn($e) === $en);
$say = $S::escalate($pdo, $e, 'needs the tier IV executive: money is touched', 'Maria', 'America/Phoenix'); $rows = $thread($e);
$ok('escalate: Critical III → Critical IV, status Escalated (remembering Evaluating), one status line with the reason and one route line', $say === 'Escalated to Critical IV.' && $status($e) === 'Escalated' && $tierOf($e) === 4 && (string) $S::ticket($pdo, $e)['resume_status'] === 'Evaluating' && $tn($e) === $en + 2 && strpos($rows[count($rows) - 2]['body'], 'money is touched') !== false && strpos((string) end($rows)['body'], 'Escalation route: backoffice/orders, Critical III → Critical IV') !== false && (string) end($rows)['evidence'] !== '', $say);
$ok('escalate: the higher tier acting returns it to where it was', $S::apply($pdo, $e, 'higher_tier_acted', ['reason' => 'cleared'], 'Exec')['to'] === 'Evaluating');
$e5 = $mk('Top', ['tier' => 5]); $to($e5, 'Diagnosing');
$ok('escalate: at Tier V it is refused (Jason decides), and from Incoming / Pending it is refused with the place, nothing written', strpos($refuses(fn () => $S::escalate($pdo, $e5, 'x', 'M')), 'Tier V') !== false && $S::escalateWhy($S::ticket($pdo, $e5)) === 'It is already at Tier V: Jason decides' && strpos($S::escalateWhy($S::ticket($pdo, $mk('New one'))), 'can\'t be escalated') !== false && strpos($refuses(fn () => $S::escalate($pdo, $mk('New two'), 'x', 'M')), 'can\'t take') !== false);
$e6 = $mk('Atomic', ['tier' => 2]); $to($e6, 'Diagnosing'); $before = $tn($e6);
$pdo->exec('RENAME TABLE support_thread TO support_thread_x'); $pdo->exec('CREATE TABLE support_thread (id INT)');
$m = $refuses(fn () => $S::escalate($pdo, $e6, 'because', 'M'));
$pdo->exec('DROP TABLE support_thread'); $pdo->exec('RENAME TABLE support_thread_x TO support_thread');
$ok('escalate: one transaction: a failure writing the thread leaves tier and status as they were', $m !== '' && $status($e6) === 'Diagnosing' && $tierOf($e6) === 2 && $tn($e6) === $before && !$pdo->inTransaction(), $m);

// ---- Diagnostic ------------------------------------------------------------------------------------------------------------------------------
$g = $mk('Where do I change my listing hours', ['area' => 'backoffice/orders']); $gn = $tn($g);
$setSeam = fn (array $t) => ['answer' => 'set', 'line' => 'already set: 0184 (Support queue), decisions/0184-support-queue.md §2', 'by' => 'code', 'src' => ['decisions/0184-support-queue.md']];
$r1 = $S::diagnose($pdo, $g, 'Support agent', 'America/Phoenix', $setSeam); $rows = $thread($g); $first = array_slice($rows, $gn);
$ok('Diagnostic: two thread lines — the ADR check ("already set: decisions/0184 …") and the duplicate check — each with an evidence record', $r1['run'] === 1 && count($first) === 2 && strpos($first[0]['body'], 'Diagnostic run 1: ADR check (Go): already set: 0184') !== false && strpos($first[1]['body'], 'duplicate check (Go)') !== false && in_array('decisions/0184-support-queue.md', (array) (json_decode((string) $first[0]['evidence'], true)['sources'] ?? []), true) && strpos((string) $first[1]['evidence'], 'open tickets in the same area') !== false, $first);
$ok('Diagnostic: it moves nothing and changes no field', $status($g) === 'Incoming' && $tierOf($g) === 1);
$firstBodies = array_map(fn ($r) => [$r['id'], $r['body'], $r['evidence']], $first);
$r2 = $S::diagnose($pdo, $g, 'Support agent', '', fn (array $t) => ['answer' => 'open', 'line' => 'open: nothing set covers it', 'by' => 'code', 'src' => []]); $all = $thread($g);
$ok('Diagnostic: pressing again adds a second run (run 2), never edits the first lines', $r2['run'] === 2 && count($all) === $gn + 4 && array_map(fn ($r) => [$r['id'], $r['body'], $r['evidence']], array_slice($all, $gn, 2)) === $firstBodies && strpos($all[$gn + 2]['body'], 'Diagnostic run 2: ADR check (Go): open:') === 0);
$ok('Diagnostic: an ADR answer "ask" goes on as open, named for the ADR manager at Planning (Jason, 2026-12-19: blocked is not progress)', strpos($S::diagnose($pdo, $g, 'A', '', fn (array $t) => ['answer' => 'ask', 'line' => 'for the ADR manager: Tier 4', 'by' => 'code', 'src' => []])['adr'], 'Go: open, for the ADR manager at Planning') !== false);
$q = $tn($g); $rc = $S::diagnose($pdo, $g, 'A', '', function (array $t) { throw new RuntimeException('GitHub could not be read'); });
$ok('Diagnostic: a check that can\'t be made is "couldn\'t check", not a failure: the duplicate check still runs, nothing moves', strpos($rc['adr'], '(couldn\'t check): GitHub could not be read') !== false && $tn($g) === $q + 2 && $status($g) === 'Incoming' && $rc['go'] === false);
$dA = $mk('Listing hours not saving', ['area' => 'backoffice/products']); $dB = $mk('Listing hours not saving', ['area' => 'backoffice/products']); $dC = $mk('Something unrelated at all', ['area' => 'backoffice/products']);
$rd = $S::diagnose($pdo, $dA, 'A', '', $setSeam);
$ok('Diagnostic: a duplicate check finds the open ticket of the same area and subject (and not the unrelated one), a No-go naming it', strpos($rd['dup'], 'No-go: possible duplicate of ' . $S::ticket($pdo, $dB)['ticket_no']) !== false && strpos($rd['dup'], $S::ticket($pdo, $dC)['ticket_no']) === false && $rd['go'] === false, $rd);
$ok('Diagnostic: refused for a Closed or a merged ticket, in words', strpos($refuses(fn () => $S::diagnose($pdo, $cl, 'A', '', $setSeam)), 'Closed') !== false && strpos($refuses(fn () => $S::diagnose($pdo, $dup, 'A', '', $setSeam)), 'merged into another ticket') !== false && $S::diagnoseWhy($S::ticket($pdo, $cl)) !== '' && $S::diagnoseWhy($S::ticket($pdo, $g)) === '');
// the real ADR check code path (no seam) on this tree: it answers or says it couldn't check; it never throws, never moves the ticket
$gz = $mk('A subject with nothing like it zzqx'); $q = $tn($gz);
$rr = $S::diagnose($pdo, $gz, 'A');
$ok('Diagnostic with the real ADR check: two lines are written and the status is untouched (an answer, or "couldn\'t check" where GitHub can\'t be read)', $tn($gz) === $q + 2 && $status($gz) === 'Incoming' && preg_match('/ADR check \((Go|No-go[^)]*|couldn\'t check)\)/', $rr['adr']) === 1, $rr);
$ok('no browser dialogs or PHP 8.1 syntax in the new library code', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/lib/SupportQueue.php')));
// ---- pages for r4a.mjs (Chromium at 1280 and 390) -----------------------------------------------------------------------------------------
if (($argv[2] ?? '') !== '') {
    $out = rtrim($argv[2], '/'); @mkdir($out, 0777, true);
    require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
    $shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:1rem}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
    $pg = fn (int $i) => $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $i)));
    $mkRes = function (string $subj, int $open) use ($S, $pdo, $mk, $to) {   // a Critical III ticket in Resolving with 2 tasks, $open of them open
        $i = $mk($subj, ['priority' => 1, 'tier' => 3, 'subject' => $subj]); $to($i, 'Evaluating');
        $t1 = $S::addTask($pdo, $i, 'Find the page that edits hours', 'task', 'Support agent', 'Support agent'); $t2 = $S::addTask($pdo, $i, 'Fix the hours form and read it live', 'task', 'Support agent', 'Support agent');
        $S::apply($pdo, $i, 'tasks_set', ['reason' => 'x'], 'Support agent');
        if ($open < 2) $S::taskDone($pdo, $t1, 'seen', 'Support agent'); if ($open < 1) $S::taskDone($pdo, $t2, 'seen', 'Support agent');
        $S::diagnose($pdo, $i, 'Support agent', '', fn ($t) => ['answer' => 'open', 'line' => 'open: nothing set covers it', 'by' => 'code', 'src' => []]);
        return $i;
    };
    file_put_contents("$out/r4a-open.html", $pg($mkRes('Hours form open tasks', 1)));
    file_put_contents("$out/r4a-all.html", $pg($mkRes('Hours form all done', 0)));
    $cz = $mk('A closed one'); $to($cz, 'Diagnosing'); $S::apply($pdo, $cz, 'closed_set', ['reason' => 'r', 'cite' => 'decisions/0184'], 'Maria'); file_put_contents("$out/r4a-closed.html", $pg($cz));
    file_put_contents("$out/r4a-one.html", $pg($mk('A fresh one')));
}
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
