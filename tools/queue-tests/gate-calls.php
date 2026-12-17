<?php
// tools/queue-tests/gate-calls.php — ticket #628 release 3 (scope and approve calls; help plan G2) on a real MariaDB. Jason's ruling 3
// (move 1990): agents process any ticket under their role. A Planning ticket whose gate misses its goal, Done when or decision gets the
// Project Manager's scope call on its hold (the drain and every dispatch); only that running call may fill those fields from git; a
// done call that left them unfilled without a question fails, and failures go help request → escalation. A ticket held for its tier
// gets the tier's approve call; its verdict record "<role> Tier N review: pass|changes|tier 5 — …" is the approval, a help request,
// or the Founder's Decision Brief. Every step is by "PM task call (…", which StepLedger counts as (a) an agent's.
//   php tools/queue-tests/gate-calls.php <root>/app   (it resets lv_main; MariaDB, .env as chain_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php gate-calls.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'Switches', 'Corrections', 'PmCommand', 'StepLedger'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); Corrections::ensure($pdo); PmCommand::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'tier' => 'INT NULL', 'flag' => "VARCHAR(20) NOT NULL DEFAULT ''"] as $c => $d) if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$c'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'off');   // the Team's own steps aren't under test here: only the gate calls
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['goal' => '', 'done_when' => '', 'owner' => '', 'tier' => null, 'flag' => '', 'what' => 'Gate ticket ' . $id];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, in_scope, owner, session, at, tier, flag)
        VALUES (?, 'area:records', ?, ?, 'its words', 'test', 'fix', 'work', 'planning', ?, ?, '', ?, '', UTC_TIMESTAMP(), ?, ?)")
        ->execute([$id, 'w' . $id, $r['what'], $r['goal'], $r['done_when'], $r['owner'], $r['tier'], $r['flag']]);
};
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$openQ = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$n = 0; $git = function (array $m) use ($pdo, &$n) { $m['n'] = ++$n; return GaugeTasks::fromGit($pdo, json_encode(['moves' => [$m]]))[0] ?? ''; };
$outcome = function (int $id, string $status, string $line = 'RESULT: pass — done') use ($pdo, $row) { $as = (string) $row($id)['session']; $call = substr($as, 14, -1);
    QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': ' . $status . ' · ' . $line . ' · run: https://github.com/degraffics/traversence/actions/runs/1', 'task call'); return $call; };

// 0. pure: the kinds, the route, the gate kind, the stall pick, the verdict's words
$t('scope and approve are session tasks (TeamRunner::SESSION_TASKS)', TeamRunner::route('', false, 'scope') === 'session' && TeamRunner::route('', false, 'approve') === 'session' && isset(TaskCall::KINDS['scope'], TaskCall::KINDS['approve']));
$t('gateKindOf: a missing goal, Done when or decision → scope', TaskCall::gateKindOf(['a goal'], []) === 'scope' && TaskCall::gateKindOf(['a decision attached (or "No decision applies")'], []) === 'scope' && TaskCall::gateKindOf(['Done when'], ['Tier 3: x']) === 'scope');
$t('gateKindOf: only the owner or a design missing → no scope call (a design missing is the mockup call\'s, #628 R4)', TaskCall::gateKindOf(['someone to have it (Take it)'], []) === '' && TaskCall::gateKindOf(['someone to have it (Take it)', 'a mockup at 1280 and 390 from the UI/UX designer (27) (design before build)'], []) === 'mockup');
$t('gateKindOf: a Tier 3, Tier 4 or flag hold → approve; Tier 5 and real money → none', TaskCall::gateKindOf([], ['Tier 3: its lane manager triages it first']) === 'approve' && TaskCall::gateKindOf([], ['Tier 4 review: it touches x']) === 'approve'
    && TaskCall::gateKindOf([], ['Its words suggest money: a person checks the flag first']) === 'approve' && TaskCall::gateKindOf([], ['Tier 5: a Founder ruling first', 'Real money: …']) === '');
$t('stallKind: Planning with a gate to fill → scope before collect; a tier hold → approve after collect', TaskCall::stallKind('planning', false, true, 'scope')[0] === 'scope' && TaskCall::stallKind('planning', false, true, 'approve')[0] === 'collect' && TaskCall::stallKind('planning', false, false, 'approve')[0] === 'approve');
$t('stallKind: unchanged for the others', TaskCall::stallKind('confirmation', false, false, 'scope')[0] === 'verify' && TaskCall::stallKind('building', true, false)[0] === 'apply' && TaskCall::stallKind('planning', false, false)[0] === '');
$t('parseVerdict: "<role> Tier N review: pass — why"', TaskCall::parseVerdict('the Infrastructure Lead (its lane manager) Tier 3 review: pass — fits 0180 §1') === ['the Infrastructure Lead (its lane manager)', 3, 'pass', 'fits 0180 §1']
    && TaskCall::parseVerdict('CFO Tier 4 review: tier 5 - a money policy')[2] === 'tier 5' && TaskCall::parseVerdict('Tier 4 review: pass') === null && TaskCall::parseVerdict('X Tier 5 review: pass — no') === null);

// 1. a Planning ticket missing its goal, Done when and decision: its hold starts the PM's scope call, once a day
$add(701); $sent = [];
QueueDispatch::dispatch($pdo, 701, 'the queue\'s drain', '', false);
$r = $row(701);
$t('the hold starts a scope call (sent, recorded, the ticket held by it)', count($sent) === 1 && $sent[0]['kind'] === 'scope' && str_starts_with((string) $r['session'], TaskCall::AS_PREFIX) && $rec(701, 'Called a task session (scope, call %') === 1, [$sent, $r['session'] ?? null, $r['hold'] ?? null]);
$b = (string) ($sent[0]['brief'] ?? '');
$t('its brief: what the gate misses, the ADR check, the moves to record, one precise question else', str_contains($b, 'Its gate still needs: a goal, Done when, a decision attached') && str_contains($b, 'ADR manager') && str_contains($b, 'queue.py goal 701') && str_contains($b, 'queue.py done-when 701') && str_contains($b, 'queue.py adr 701') && str_contains($b, 'one question'), $b);
QueueDispatch::dispatch($pdo, 701, 'the queue\'s drain', '', false);
$t('a second hold event while it runs: no second call', count($sent) === 1);

// 2. only the running scope call fills its gate from git; any other call, and any other change, is refused
$as = (string) $row(701)['session'];
$l = $git(['id' => 701, 'session' => 'PM task call (999-1)', 'goal' => 'G']);
$t('another task call\'s goal move: refused', str_contains($l, 'refused') && trim((string) $row(701)['goal']) === '', $l);
$l = $git(['id' => 701, 'session' => $as, 'goal' => 'Launch Checklist: the queue moves itself (#191)', 'done_when' => 'gate_calls-test passes (#2067 r6b: a Done when its verifier can read)', 'adrs' => ['none']]);
$r = $row(701);
$t('its running scope call fills the goal, Done when and decision', !str_contains($l, 'refused') && $r['goal'] === 'Launch Checklist: the queue moves itself (#191)' && $r['done_when'] === 'gate_calls-test passes (#2067 r6b: a Done when its verifier can read)' && count(GaugeTasks::adrs($pdo, 701)) === 1, $l);
$l = $git(['id' => 701, 'session' => $as, 'stage' => 'building']);
$t('… but never moves its stage', str_contains($l, 'refused') && $row(701)['stage'] === 'planning', $l);
$l = $git(['id' => 701, 'session' => $as, 'approve' => 'ok']);
$t('… and never approves by a move (an approval is a verdict record)', str_contains($l, 'refused'), $l);
$l = $git(['id' => 701, 'session' => 'Builder (session_01X)', 'done_when' => 'a_session_writes_it-test passes']);
$t('a session may still set Done when from git', !str_contains($l, 'refused') && $row(701)['done_when'] === 'a_session_writes_it-test passes', $l);

// 3. the call ends done: the gate runs again at once; the PM's lock takes the empty owner; no failure counted
$outcome(701, 'done');
$r = $row(701);
$t('done with its gate filled: no failure, no help request, the owner is the PM (its lock), it leaves Planning', TaskCall::kindFailures($pdo, 701, 'scope') === 0 && $openQ(701, 'Help request%') === 0 && $r['owner'] === 'system · Project Manager' && $r['stage'] === 'building', [$r['stage'], $r['hold'], $r['owner']]);

// 4. a done scope call that left the gate unfilled and asked nothing is a failure; the second is the escalation; a question is a pass
$add(702); $sent = []; QueueDispatch::dispatch($pdo, 702, 'test', '', false);
$outcome(702, 'done');
$t('done, gate unfilled, no question: failed, an incident, a help request', TaskCall::kindFailures($pdo, 702, 'scope') === 1 && $openQ(702, 'Help request: task call %') === 1 && $rec(702, '%its gate still needs a goal%') >= 1);
$t('… and no further scope call while its help request is open', TaskCall::start($pdo, 702, 'scope') === 'waiting on the Project Manager\'s help request');
QueueDispatch::record($pdo, 702, 'Project Manager (session_01Y)', 'answer', 'Its words name the goals list: try again', 'Session');
$pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 702 AND body LIKE 'Called a task session (scope%' AND id = (SELECT id FROM (SELECT MIN(id) id FROM control_ticket_sessions WHERE task_id = 702 AND body LIKE 'Called a task session (scope%') x)");   // stand in for yesterday's call: once a day
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 2 DAY WHERE task_id = 702 AND body LIKE 'Called a task session (scope%'");
$w = TaskCall::start($pdo, 702, 'scope');
$t('an answer lets one fresh scope call start', $w === '', $w);
$outcome(702, 'failed', 'RESULT: fail — no words to go on');
$t('a failure after the resolution counts from it (the first again: a help request, no escalation)', TaskCall::kindFailures($pdo, 702, 'scope') === 1 && $openQ(702, 'Help request: task call %') === 1 && $openQ(702, 'Help request (escalation)%') === 0);
$add(703); QueueDispatch::dispatch($pdo, 703, 'test', '', false); $as3 = (string) $row(703)['session'];
QueueDispatch::record($pdo, 703, $as3, 'question', 'Which Launch Checklist item does it serve? Its words name none and decisions/0181 §2 lists none for a cache.', 'task call');
$outcome(703, 'done');
$t('done with one precise question asked: not a failure', TaskCall::kindFailures($pdo, 703, 'scope') === 0 && $openQ(703, 'Help request: task call%') === 0);

// 5. a Tier 3 ticket with its gate filled: its hold starts the approve call; the verdict "pass" is the approval
$add(711, ['goal' => 'g', 'done_when' => 'gate_calls-test passes', 'owner' => 'system · Project Manager', 'tier' => 3]); $pdo->exec("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (711, 'none', UTC_TIMESTAMP(), 't')");
$sent = []; QueueDispatch::dispatch($pdo, 711, 'test', '', false);
$t('a Tier 3 hold starts the approve call', count($sent) === 1 && $sent[0]['kind'] === 'approve' && str_contains((string) $sent[0]['brief'], 'Tier 3 review: pass|changes|tier 5') && str_contains((string) $sent[0]['brief'], 'Prior Ruling Check'), [$sent[0]['kind'] ?? null, $row(711)['hold']]);
$as = (string) $row(711)['session'];
QueueDispatch::record($pdo, 711, $as, 'decision', 'the lane manager Tier 3 review: pass — fits decisions/0180 §1 and 0182 §2; no earlier ruling against it', 'task call');
$t('the pass verdict is the approval (pm_approvals), recorded by the call', PmCommand::approved($pdo, 711) && $rec(711, 'Approved (Tier 3): the lane manager Tier 3 review: pass%') === 1);
$t('… and the ticket moves on from Planning', $row(711)['stage'] === 'building', [$row(711)['stage'], $row(711)['hold']]);
$outcome(711, 'done');
$t('… the call done with its verdict: no failure', TaskCall::kindFailures($pdo, 711, 'approve') === 0 && $openQ(711, 'Help request: task call%') === 0);
$t('StepLedger counts the call\'s approval as an agent\'s (a)', StepLedger::classify($as, '', 'answer', false) === 'agent', StepLedger::classify($as, '', 'answer', false));

// 6. changes → a help request; tier 5 → the Founder's Decision Brief; a verdict from a scope call or with no running call does nothing
$add(712, ['goal' => 'g', 'done_when' => 'gate_calls-test passes', 'owner' => 'system · Project Manager', 'tier' => 4]); $pdo->exec("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (712, 'none', UTC_TIMESTAMP(), 't')");
$sent = []; QueueDispatch::dispatch($pdo, 712, 'test', '', false); $as = (string) $row(712)['session'];
$t('a Tier 4 hold: the approve call as Tier 4', ($sent[0]['kind'] ?? '') === 'approve' && str_contains((string) $sent[0]['brief'], 'Tier 4'));
QueueDispatch::record($pdo, 712, $as, 'decision', 'the executive Tier 4 review: changes — its Done when names no check; 0180 §4 asks one', 'task call');
$t('changes: a help request naming them, no approval', $openQ(712, 'Help request: the executive\'s Tier 4 review asks changes%') === 1 && !PmCommand::approved($pdo, 712));
QueueDispatch::record($pdo, 712, $as, 'decision', 'the executive Tier 4 review: tier 5 — it sets a money policy no decision covers', 'task call');
$t('tier 5: the ticket is Tier 5 and its Decision Brief (a Resolution child) is open', (int) $row(712)['tier'] === 5 && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE parent_id = 712 AND ticket = 'resolution'")->fetchColumn() === 1);
$add(733, ['goal' => 'g', 'done_when' => 'gate_calls-test passes', 'owner' => 'system · Project Manager', 'tier' => 3]);
$t('a verdict by a call that isn\'t its approve call: nothing', TaskCall::verdict($pdo, 733, 'PM task call (733-x)', 'X Tier 3 review: pass — no') === '' && !PmCommand::approved($pdo, 733));
$outcome(712, 'done');
$t('an approve call done with its verdict recorded is no failure', TaskCall::kindFailures($pdo, 712, 'approve') === 0);

// 7. no running ceiling (#1014 move 5014), the switch, and the stall step
$pdo->exec("DELETE FROM control_ticket_sessions WHERE body LIKE 'Called a task session%'");
foreach ([1, 2, 3] as $i) QueueDispatch::record($pdo, 733, 'system · Project Manager', 'decision', 'Called a task session (scope, call 9' . $i . '-1): repository_dispatch pm-task', 'project-manager');
$add(734); $sent = [];
$w = TaskCall::onHeld($pdo, $row(734), []);
$t('three gate calls running: the next starts all the same (gate_calls_running_max removed, Jason 2026-12-11, #1014 move 5014)', $w === '' && ($sent[0]['kind'] ?? '') === 'scope', [$w, $sent]);
$pdo->exec("DELETE FROM control_ticket_sessions WHERE body LIKE 'Called a task session%' OR body LIKE 'Task call %'"); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 734"); $sent = [];
$sw('pm_task_calls', 'off'); $w = TaskCall::onHeld($pdo, $row(734), []);
$t('task calls switched off: none', $sent === [] && $w === 'task calls are switched off');
$sw('pm_task_calls', 'on');
$w = TaskCall::forStall($pdo, 734);
$t('the stall step picks the scope call at Planning (help plan G2)', $w === '' && ($sent[0]['kind'] ?? '') === 'scope', [$w, $sent]);

echo "gate-calls: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
