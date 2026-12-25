<?php
// #2263 r5t: the status follows the work. On entering a working status the category's playbook steps are pulled onto the ticket (once, in order of their
// dependencies, conditional steps only when a person adds them); the status is derived on every task, release and Verify event; Escalated lasts only while
// its named question is open; the clock's time allowed counts the last activity; a manual Add task sits under ⋯. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php r5t.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'comms_messages', 'comms_route', 'comms_prefs', 'comms_quiet', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); $S = 'SupportQueue';
$area = SupportQueue::areas()[0];
$calls = []; SupportRun::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$mk = function (string $subj, string $cat, array $o = []) use ($S, $pdo, $area) { $id = $S::open($pdo, $o + ['channel' => 'Customer', 'category' => $cat, 'area' => $area, 'subject' => $subj, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 1], 'test'); if (method_exists('SupportQueue', 'access')) $pdo->exec('UPDATE support_tickets SET visibility = \'staff\' WHERE id = ' . (int) $id); return $id; };   // #2525: a member's ticket is restricted from its first save; this test reads the runners, so it is opened to staff (as the PM would)
$row = fn (int $i) => $S::ticket($pdo, $i);
$st = fn (int $i) => (string) $row($i)['status'];
$tasks = fn (int $i) => $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $i ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$tk = fn (int $i, string $like) => (function () use ($pdo, $i, $like) { $q = $pdo->prepare('SELECT * FROM support_tasks WHERE ticket_id = ? AND task LIKE ? ORDER BY id LIMIT 1'); $q->execute([$i, $like]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; })();
$done = function (int $i, string $like, string $ev = 'checked: proof') use ($pdo, $S, $tk) { $t = $tk($i, $like); if (!$t) throw new RuntimeException('no task ' . $like); $S::taskDone($pdo, (int) $t['id'], $ev, 'a session'); };
$thread = fn (int $i) => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $i ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'maria.member@example.com', 'Maria Member')");
$delivered = fn () => ['pulse' => 'delivered', 'email' => 'sent', 'detail' => '', 'mid' => 0];

// 0. the playbooks and the steps as the engine reads them
$steps = SupportIntake::stepsFor('Request'); $byId = []; foreach ($steps as $s) $byId[$s['id']] = $s;
$ok('the nine categories have playbooks in the data file the site reads', count(array_filter(SupportQueue::CATEGORIES, fn ($c) => SupportIntake::stepsFor($c) !== [])) === 9);
$ok('a step has its status, words, action, agent, condition and dependencies', isset($byId['request.r3']) && $byId['request.r3']['status'] === 'Resolving' && $byId['request.r3']['condition'] !== '' && $byId['request.r4']['deps'] === ['request.r3'] && $byId['request.d1']['agent'] !== '', $byId['request.r3'] ?? null);
$ok('tasksFor still makes only the Diagnosing steps (the intake door is unchanged)', count(SupportIntake::tasksFor('Question', [])) === 3);

// 1. a Question walks Incoming → Resolved by its work
$q = $mk('How do I change my email?', 'Question'); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 2263 WHERE id = $q");
$ok('a new ticket stays Incoming until work starts', $st($q) === 'Incoming');
$S::addTask($pdo, $q, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$ok('its first task done by code picks it up: Diagnosing, the owner named', $st($q) === 'Diagnosing' && (string) $row($q)['assigned'] === 'Project Manager', $row($q));
$ok('on entering Diagnosing the playbook\'s steps were pulled: the ADR check done by code, the answer step sent to a session (Queued until its run confirms its start; #2263 A2)', ($a = $tk($q, 'ADR and duplicate check%')) && $a['status'] === 'Done' && ($b = $tk($q, 'Find the answer%')) && $b['status'] === 'Queued' && (string) $b['call_id'] !== '' && count($calls) === 1, [$a ?? null, $b ?? null]);
$ok('the next step waits for the one it depends on (Confirm category, step 3, is not loaded yet)', $tk($q, 'Confirm category and area (Diagnose%') === null);
$n0 = count($tasks($q)); $S::load($pdo, $q); $S::load($pdo, $q);
$ok('loading again adds nothing (idempotent by the task\'s words)', count($tasks($q)) === $n0);
$done($q, 'Find the answer%');
$ok('the answer step done: step 3 is pulled, done by code, every Diagnosing task is Done, so the ticket is in Evaluating with its step sent (Queued until its start is confirmed)', $st($q) === 'Evaluating' && ($e = $tk($q, 'Set the task%')) && $e['status'] === 'Queued' && (string) $e['call_id'] !== '', array_map(fn ($k) => [$k['task'], $k['status']], $tasks($q)));
$done($q, 'Set the task%');
$ok('the planning step done: tasks set, Resolving, its reply step pulled', $st($q) === 'Resolving' && ($r = $tk($q, 'Reply: the answer%')) !== null, $st($q));
$r = $tk($q, 'Reply: the answer%');
$ok('the reply step says plainly it has no reply yet (No-go, its one question names why), not Done', $r['status'] === 'No-go' && strpos((string) $r['next_step'], 'No-go: no reply text is written yet') === 0 && strpos((string) $r['next_step'], ' · Question to Project Manager: ') !== false, $r);
$res = $S::reply($pdo, $q, 'You change it in Settings, Account.', 'Customer Support', '', $delivered);
$ok('a delivered reply finishes the reply step by itself and the ticket goes on to Verifying with its steps', $res['delivered'] === true && $st($q) === 'Verifying' && $tk($q, 'Verify:%') !== null, [$st($q), array_map(fn ($k) => [$k['task'], $k['status']], $tasks($q))]);
$ok('the delivered-reply step is done by code at once (a reply is already on the thread)', ($d = $tk($q, 'Delivered reply%')) === null || $d['status'] === 'Done', $d);
$ok('it is not Resolved by the work alone: Verify has not read it', $st($q) === 'Verifying');
$ok('the thread says why each status moved, by the system, not by a person', count(array_filter($thread($q), fn ($l) => $l['kind'] === 'status' && $l['to_status'] === 'Evaluating' && strpos((string) $l['body'], 'Every diagnosing task is done') !== false)) === 1);

// 2. Verify Go (through the moves file) finishes the verify step and the ticket is Resolved, by a verifier that is not the builder
$mv = fn (array $m) => SupportRun::fromGit($pdo, json_encode(['moves' => [$m]]));
$out = $mv(['n' => 1, 'event' => 'verify', 'work' => 2263, 'go' => true, 'evidence' => 'Support live read: Go, every page read', 'session' => 'support-live-read (workflow run 1)']);
$ok('a Verify Go on the Work ticket finishes the verify tasks and the ticket is Resolved', $st($q) === 'Resolved' && count($out) === 1 && strpos($out[0], 'applied') !== false, [$st($q), $out]);
$ok('verify_pass carries the Done-when items with their evidence', (function () use ($thread, $q) { foreach ($thread($q) as $l) if ($l['to_status'] === 'Resolved') return strpos((string) $l['evidence'], 'Support live read: Go') !== false; return false; })());
$ok('the same move is never applied twice', $mv(['n' => 1, 'event' => 'verify', 'work' => 2263, 'go' => true, 'evidence' => 'x', 'session' => 's']) === []);

// 3. Verify No-go sends a Verifying ticket back to Resolving; nothing moves it forward again until a new task is done
$v = $mk('Verify fails', 'Question', ['sender_uid' => 7]); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 2264 WHERE id = $v");
$S::addTask($pdo, $v, 'Confirm category and area', 'diagnose', 'Project Manager', 'test'); $done($v, 'Find the answer%'); $done($v, 'Set the task%'); $S::reply($pdo, $v, 'Here is the answer.', 'Customer Support', '', $delivered);
$ok('a second ticket reaches Verifying', $st($v) === 'Verifying', $st($v));
$mv(['n' => 2, 'event' => 'verify', 'work' => 2264, 'go' => false, 'evidence' => 'Support live read: No-go, "Settings" not on the page', 'session' => 'support-live-read (workflow run 2)']);
$ok('a No-go sends it back to Resolving with the reason on the thread', $st($v) === 'Resolving' && count(array_filter($thread($v), fn ($l) => $l['to_status'] === 'Resolving' && strpos((string) $l['body'], 'not on the page') !== false)) === 1, $st($v));
$ok('it does not go straight to Verifying again (it needs the task that fixes it)', $S::phaseWhy($pdo, $row($v)) !== '' && strpos($S::phaseWhy($pdo, $row($v)), 'Add a task') !== false, $S::phaseWhy($pdo, $row($v)));
$S::addTask($pdo, $v, 'Correct the Settings page text', 'task', 'Build & QA Sessions', 'a person');
$ok('a task added by hand (⋯ Add a task) is part of the work: with it done the ticket goes to Verifying', $st($v) === 'Resolving', $st($v));
$done($v, 'Correct the Settings%');
$ok('...and it does', $st($v) === 'Verifying', $st($v));
$out = $mv(['n' => 3, 'event' => 'verify', 'work' => 2264, 'go' => true, 'evidence' => 'Support live read: Go', 'session' => 'support-live-read (workflow run 3)']);
$ok('the second Verify Go resolves it', $st($v) === 'Resolved', [$st($v), $out]);

// 4. a step with a condition is never pulled by itself
$rq = $mk('Please change my plan', 'Request');
$S::addTask($pdo, $rq, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$ok('a Request: Diagnosing, and no conditional step is among its tasks', $st($rq) === 'Diagnosing' && !array_filter($tasks($rq), fn ($k) => strpos($k['task'], 'Direct upload') === 0 || strpos($k['task'], 'Change the setting') === 0 || strpos($k['task'], 'Build the change') === 0));
$done($rq, 'Understand what is asked%'); $done($rq, 'Prior Ruling Check%'); $done($rq, 'Scope, Done-when%');
$ok('through planning to Resolving with none of the conditional steps applying', $st($rq) === 'Resolving', array_map(fn ($k) => [$k['task'], $k['status']], $tasks($rq)));
$ok('Resolving with no step that applies waits, and says what to do (it is not skipped to Verifying)', $st($rq) === 'Resolving' && strpos($S::phaseWhy($pdo, $row($rq)), 'Add a task') !== false, $S::phaseWhy($pdo, $row($rq)));
$S::addTask($pdo, $rq, 'Change the setting through its admin module', 'task', 'Project Manager', 'a person'); $done($rq, 'Change the setting%');
$ok('the task a person adds is done: now Verifying', $st($rq) === 'Verifying', $st($rq));

// 5. a release going live finishes the release task
$rl = $mk('Release it', 'Issue', ['sender_uid' => 7]); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 2265 WHERE id = $rl");
$S::addTask($pdo, $rl, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$ok('an Issue enters Diagnosing', $st($rl) === 'Diagnosing');
$pdo->exec("UPDATE support_tickets SET status = 'Resolving', status_at = UTC_TIMESTAMP() WHERE id = $rl"); $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'x' WHERE ticket_id = $rl");
$S::addTask($pdo, $rl, 'Package, release and byte check of the fix', 'release', 'Release & QA Engineering Lead', 'test');
$rt = $tk($rl, 'Package, release%');
$ok('a release task waits for the Live event (Queued, says so; #2263 A2)', $rt['status'] === 'Queued' && strpos((string) $rt['next_step'], 'waiting for') === 0, $rt);
$out = $mv(['n' => 4, 'event' => 'release_live', 'work' => 2265, 'evidence' => 'Delivery r5t is live and byte-checked', 'session' => 'support-live-read (workflow run 4)']);
$ok('the Live event finishes it', $tk($rl, 'Package, release%')['status'] === 'Done' && strpos($out[0] ?? '', 'applied: ') !== false, $out);
$ok('the Live event alone does not move it on while the playbook\'s other Resolving steps are open: they were pulled, the build one running or stopped with its one question (no dead end; #2263 A2)', $st($rl) === 'Resolving' && ($f = $tk($rl, 'Fix the cause%')) !== null && ($f['status'] === 'Running' || ($f['status'] === 'No-go' && strpos((string) $f['next_step'], ' · Question to ') !== false)), array_map(fn ($k) => [$k['task'], $k['status'], $k['next_step']], $tasks($rl)));
$out = $mv(['n' => 5, 'event' => 'verify', 'work' => 9999, 'go' => true, 'evidence' => 'x', 'session' => 'sv']);
$ok('a Verify on a Work ticket no support ticket is made from says so and moves nothing', strpos($out[0] ?? '', 'no open support ticket is linked') !== false, $out);
$out = $mv(['n' => 6, 'event' => 'verify', 'work' => 2265, 'go' => true, 'evidence' => '', 'session' => 'sv']);
$ok('a move with no evidence is refused', strpos($out[0] ?? '', 'refused') !== false, $out);

// 6. Escalated lasts while its named question is open
$es = $mk('Escalate me', 'Question'); $S::addTask($pdo, $es, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$S::escalate($pdo, $es, 'Needs the executive to say which plan applies', 'Maria');
$ok('escalating names the question and who is asked, on the status line', $st($es) === 'Escalated' && (function () use ($thread, $es) { foreach (array_reverse($thread($es)) as $l) if ($l['to_status'] === 'Escalated') return strpos((string) $l['evidence'], '"question":"open"') !== false && strpos((string) $l['evidence'], '"to":"the Project Manager"') !== false; return false; })());   // Tier II waits on the Project Manager (Jason, 2026-12-24, #2263 move 20666)
$ok('Waiting on: the role at its tier and the question, beside its status (never Jason below Tier V)', $S::waitingOn($pdo, $row($es)) === 'Waiting on: The Project Manager, Needs the executive to say which plan applies' && $S::roleAt(3) === 'the CEO' && strpos($S::roleAt(4), 'Tier IV executive') !== false && strpos($S::roleAt(5), 'Jason (the Founder)') === 0 && strpos($S::roleAt(4) . $S::roleAt(3) . $S::roleAt(2) . $S::roleAt(1), 'Jason') === false && $S::waitingOn($pdo, ['status' => 'Resolving', 'id' => $es, 'tier' => 2]) === '', $S::waitingOn($pdo, $row($es)));
$ok('the question is open', $S::questionOpen($pdo, $row($es)));
$done($es, 'Find the answer%');
$ok('a task finishing does not take it out of Escalated', $st($es) === 'Escalated', $st($es));
$S::apply($pdo, $es, 'higher_tier_acted', ['reason' => 'The executive answered: the Pro plan'], 'the tier II executive');
$ok('the answer ends it: back in the status it was in, then the work goes on to Evaluating', $st($es) === 'Evaluating' || $st($es) === 'Resolving', $st($es));
$ok('the question is closed', !$S::questionOpen($pdo, $row($es)));
$old = $mk('Escalated before questions were kept', 'Question'); $pdo->exec("UPDATE support_tickets SET status = 'Escalated', resume_status = 'Diagnosing', tier = 2 WHERE id = $old");
$S::addTask($pdo, $old, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$ok('an escalation with no question kept (tier below V) is not held: the work goes on', $st($old) !== 'Escalated', $st($old));
$five = $mk('Tier V', 'Question'); $pdo->exec("UPDATE support_tickets SET status = 'Escalated', resume_status = 'Resolving', tier = 5 WHERE id = $five");
$ok('a Tier V one with none kept stays: it is Jason\'s', $S::questionOpen($pdo, $row($five)) && $S::derive($pdo, $five) === [] && $st($five) === 'Escalated');

// 7. the clock counts the last activity
$cl = $mk('Busy', 'Question', ['priority' => 2]); $S::addTask($pdo, $cl, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$old = gmdate('Y-m-d H:i:s', time() - 100 * 60);
$pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $cl"); $pdo->exec("UPDATE support_thread SET at = '$old' WHERE ticket_id = $cl"); $pdo->exec("UPDATE support_tasks SET done_at = '$old', at = '$old' WHERE ticket_id = $cl");
$pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = 'waiting for the requester (test)' WHERE ticket_id = $cl AND status IN ('Queued', 'Running')");   // #2385: nothing happening means waiting, no call under way (a call sent and not yet started is work: SupportQueue::working)
$S::tick($pdo);
$ok('past its 60 minutes in Diagnosing with nothing happening, the clock escalates it', $st($cl) === 'Escalated', $st($cl));
// 7b. Jason, 2026-12-19: a time-only escalation holds while nothing moves, and lets go once the work has moved since (no task No-go)
$ok('a time-only escalation with nothing done since holds', !$S::timeOnly($pdo, $row($cl)) && $S::derive($pdo, $cl) === [] && $st($cl) === 'Escalated', $st($cl));
$S::addTask($pdo, $cl, 'Look again', 'diagnose', 'Project Manager', 'test');
$pdo->exec("UPDATE support_tasks SET status = 'No-go' WHERE ticket_id = $cl AND task = 'Look again'");
$ok('it still holds while a task is No-go (a real obstacle)', !$S::timeOnly($pdo, $row($cl)) && $st($cl) === 'Escalated', $st($cl));
$pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE ticket_id = $cl AND task = 'Look again'");
$S::derive($pdo, $cl);
$ok('once a task is done after it entered Escalated and none is No-go, the work goes on (back where it was)', $st($cl) !== 'Escalated', $st($cl));
$bz = $mk('Working', 'Question', ['priority' => 2]); $S::addTask($pdo, $bz, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $bz"); $pdo->exec("UPDATE support_thread SET at = '$old' WHERE ticket_id = $bz"); $pdo->exec("UPDATE support_tasks SET at = '$old' WHERE ticket_id = $bz"); $pdo->exec("UPDATE support_tasks SET done_at = UTC_TIMESTAMP() WHERE ticket_id = $bz AND status = 'Done' LIMIT 1");
$S::tick($pdo);
$ok('the same age with a task done a moment ago is not escalated (time counts from the last activity)', $st($bz) !== 'Escalated', $st($bz));

// 8. the catch-up and the switch
$cu = $mk('Missed its event', 'Question'); $S::$follow = false; $S::addTask($pdo, $cu, 'Confirm category and area', 'diagnose', 'Project Manager', 'test'); $S::$follow = true;
$ok('with the switch off nothing follows (Incoming with a Done task)', $st($cu) === 'Incoming');
$moved = $S::deriveAll($pdo);
$ok('the clock\'s catch-up moves it on', $moved >= 1 && $st($cu) === 'Diagnosing', [$moved, $st($cu)]);
$ok('a Resolved or Closed ticket is never derived', $S::derive($pdo, $q) === [] && $st($q) === 'Resolved');

// 9. the page and the clock's script
$con = (string) file_get_contents($app . '/admin/support-ticket-console.php');
$ok('Add a task is folded under ⋯ on the tasks bar, not a "+" button', strpos($con, 'data-st="tmore"') !== false && strpos($con, 'id="st-tm"') !== false && strpos($con, '>+</button>') === false && strpos($con, 'Add a task</button>') !== false);
$ok('the menu closes on Esc and outside click (R24)', strpos($con, 'ev.key==="Escape"&&!tm.hidden') !== false && strpos($con, 'tm.contains(ev.target)') !== false);
$sc = (string) file_get_contents($app . '/scripts/support_tick.php');
$ok('the clock\'s script runs the catch-up, recorded on failure', strpos($sc, 'SupportQueue::deriveAll') !== false && strpos($sc, 'Following the work stopped') !== false);
foreach (['lib/SupportQueue.php', 'lib/SupportIntake.php', 'lib/SupportRun.php', 'admin/support-ticket-console.php', 'scripts/support_tick.php'] as $f) $ok($f . ' is clean PHP 8.0', (function () use ($app, $f) { exec('php -l ' . escapeshellarg($app . '/' . $f) . ' 2>&1', $o, $rc); return $rc === 0; })());
$pl = json_decode((string) file_get_contents($app . '/data/support-queue-playbooks.json'), true);
$ok('the site\'s playbook data is the merged nine-category file', count((array) ($pl['playbooks'] ?? [])) === 9);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
