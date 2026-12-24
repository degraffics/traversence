<?php
// tools/queue-tests/design-calls.php — ticket #628 release 4 (design calls; help plan G4) on a real MariaDB. DesignGate asks "a mockup at
// 1280 and 390 from the UI/UX designer (27)" and each named specialist's review of it, and until now no agent call made or reviewed one
// (63 tickets 'Waiting on design'). A page-changing Planning ticket whose scope is filled gets the designer's mockup call on its hold;
// only that running call may record the mockup from git; on its outcome the design-review call starts at once and reviews as each
// named specialist; "changes" start the next mockup, up to Thresholds design_rounds_max rounds, then one help request; every pass
// brings the PM's approval by rule. Failures go help request → escalation per kind. StepLedger counts each design step as (a).
//   php tools/queue-tests/design-calls.php <root>/app   (it resets lv_main; MariaDB, .env as chain_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php design-calls.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'Switches', 'Corrections', 'PmCommand', 'StepLedger', 'DesignGate'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); Corrections::ensure($pdo); PmCommand::ensure($pdo); DesignGate::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'tier' => 'INT NULL', 'flag' => "VARCHAR(20) NOT NULL DEFAULT ''"] as $c => $d) if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$c'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'off');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
// a page-changing ticket (its words name /faq.php) with its scope filled: only its design holds it
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['goal' => 'Launch Checklist: the FAQ answers it (#191)', 'done_when' => '/faq.php shows \'Can I\' at 1280 and 390', 'what' => 'Add the cancellation answer to /faq.php'];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, in_scope, owner, session, at, tier, flag)
        VALUES (?, 'area:records', ?, ?, 'its words', 'test', 'fix', 'work', 'planning', ?, ?, '', 'system · Project Manager', '', UTC_TIMESTAMP(), NULL, '')")
        ->execute([$id, 'w' . $id, $r['what'], $r['goal'], $r['done_when']]);
    $pdo->prepare("INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (?, '0057', UTC_TIMESTAMP(), 't')")->execute([$id]);
    // Planning's ADR check, as AdrCheck::record writes it (#2376: no mockup before it)
    QueueDispatch::insertRecord($pdo, $id, 'system · ADR check', 'decision', 'ADR check (the site\'s code index): already set: 0057 (the FAQ), decisions/0057.md.', 'ADR manager', ['at' => gmdate('Y-m-d H:i:s', time() - 60)]);
};
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$openQ = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$n = 0; $git = function (array $m) use ($pdo, &$n) { $m['n'] = ++$n; return GaugeTasks::fromGit($pdo, json_encode(['moves' => [$m]]))[0] ?? ''; };
$outcome = function (int $id, string $status, string $line = 'RESULT: pass — done') use ($pdo, $row) { $as = (string) $row($id)['session']; $call = substr($as, 14, -1);
    QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': ' . $status . ' · ' . $line . ' · run: https://github.com/degraffics/traversence/actions/runs/1', 'task call'); return $call; };
$recent = function (int $id) use ($pdo) { $pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 2 DAY WHERE task_id = $id AND body LIKE 'Called a task session%'"); };   // stand in for an earlier day's calls
$MOCK = 'a mockup at 1280 and 390 from the UI/UX designer (27) (design before build)';

// 0. pure: the kinds, their route, the gate kind, the stall pick, the rounds
$t('mockup and design-review are session tasks and gate kinds', TeamRunner::route('', false, 'mockup') === 'session' && TeamRunner::route('', false, 'design-review') === 'session' && isset(TaskCall::KINDS['mockup'], TaskCall::KINDS['design-review']) && in_array('design-review', TaskCall::GATE_KINDS, true));
$t('gateKindOf: scope first, then the mockup, then its reviews, then a tier hold', TaskCall::gateKindOf(['a goal', $MOCK], []) === 'scope' && TaskCall::gateKindOf([$MOCK, 'design approval from the Project Manager (8)'], ['Tier 3: x']) === 'mockup'
    && TaskCall::gateKindOf(['a new mockup with the changes the Editor (26) asked for: shorter'], []) === 'mockup' && TaskCall::gateKindOf(['a design review from the Editor (26)'], []) === 'design-review'
    && TaskCall::gateKindOf(['design approval from the Project Manager (8)'], ['Tier 3: x']) === 'approve' && TaskCall::gateKindOf(['design approval from the Project Manager (8)'], []) === '');
$t('stallKind: Planning with a design step → its call; collect still first', TaskCall::stallKind('planning', false, false, 'mockup')[0] === 'mockup' && TaskCall::stallKind('planning', false, false, 'design-review')[0] === 'design-review' && TaskCall::stallKind('planning', false, true, 'mockup')[0] === 'collect');
$t('roundsWord: a mockup call stops at design_rounds_max rounds; a review never', TaskCall::roundsWord('mockup', 2, 3) === '' && str_contains(TaskCall::roundsWord('mockup', 3, 3), 'design_rounds_max') && TaskCall::roundsWord('design-review', 9, 3) === '');
$t('designRoles: the names an ask lists', TaskCall::designRoles("/faq.php\nref\ncontent-editor|Editor (26)|words\ncognitive-load|Simplicity Guardian (15)|one screen") === 'Editor (26), Simplicity Guardian (15)');

// 1. the hold of a page-changing ticket with its scope filled starts the designer's mockup call
$add(801); $sent = [];
QueueDispatch::dispatch($pdo, 801, 'the queue\'s drain', '', false);
$r = $row(801);
$t('the design hold starts the mockup call (sent, recorded as the designer\'s, the ticket held by it)', count($sent) === 1 && $sent[0]['kind'] === 'mockup' && $sent[0]['read'] === 'design' && str_starts_with((string) $r['session'], TaskCall::AS_PREFIX) && $rec(801, 'Called a task session (mockup, call % as the UI/UX designer (27)%') === 1, [$sent, $r['hold'] ?? null]);
$b = (string) ($sent[0]['brief'] ?? '');
$t('its brief: the page, Done when, the renderer at 1280 and 390, the folder, the record, a question else', str_contains($b, '/faq.php') && str_contains($b, 'mockup_shot.mjs') && str_contains($b, 'design/mockups/801/') && str_contains($b, 'queue.py design 801 mockup') && str_contains($b, '-1280.png') && str_contains($b, '-390.png') && str_contains($b, 'precise question') && str_contains($b, 'R17'), $b);
QueueDispatch::dispatch($pdo, 801, 'the queue\'s drain', '', false);
$t('a second hold event while it runs: no second call', count($sent) === 1);

// 2. only the running mockup call records the mockup from git; a review from it, or a mockup from another call, is refused
$as = (string) $row(801)['session']; $call = substr($as, 14, -1);
$l = $git(['id' => 801, 'session' => 'PM task call (999-1)', 'design' => ['kind' => 'mockup', 'ref' => 'a-1280.png a-390.png']]);
$t('another call\'s mockup move: refused', str_contains($l, 'refused') && DesignGate::state($pdo, $row(801))['mockup'] === null, $l);
$l = $git(['id' => 801, 'session' => $as, 'design' => ['kind' => 'review', 'role' => 'content-editor', 'verdict' => 'pass']]);
$t('the mockup call\'s review move: refused', str_contains($l, 'refused'), $l);
$ref = "design/mockups/801/$call-1280.png design/mockups/801/$call-390.png design/mockups/801/$call.html";
$l = $git(['id' => 801, 'session' => $as, 'design' => ['kind' => 'mockup', 'ref' => $ref, 'note' => 'the answer added under Cancellations']]);
$s = DesignGate::state($pdo, $row(801));
$t('its running mockup call records the mockup (as the designer\'s)', !str_contains($l, 'refused') && $s['mockup'] && $s['mockup']['role'] === 'ux-prototyper' && $s['mockup']['who'] === $as, $l);
$t('… and never moves its stage', str_contains($git(['id' => 801, 'session' => $as, 'stage' => 'building']), 'refused') && $row(801)['stage'] === 'planning');

// 3. the mockup call ends done: the review call starts at once, as each named specialist
$sent = []; $outcome(801, 'done');
$t('done with its mockup: no failure, and the design-review call starts at once', TaskCall::kindFailures($pdo, 801, 'mockup') === 0 && count($sent) === 1 && $sent[0]['kind'] === 'design-review', [$sent, $row(801)['hold']]);
$b = (string) ($sent[0]['brief'] ?? ''); $named = array_keys($s['named']);
$t('its brief names the mockup and every named role with its slug', str_contains($b, $ref) && count(array_filter($named, fn ($k) => str_contains($b, '--role ' . $k))) === count($named) && in_array('content-editor', $named, true), [$named, $b]);
$t('the call is recorded as those roles', $rec(801, 'Called a task session (design-review, call % as %Editor (26)%') === 1);

// 4. its reviews: the running review call records them; one asks for changes → the next mockup call starts on its outcome
$as2 = (string) $row(801)['session'];
$l = $git(['id' => 801, 'session' => $as2, 'design' => ['kind' => 'mockup', 'ref' => 'x-1280 x-390']]);
$t('the review call\'s mockup move: refused', str_contains($l, 'refused'), $l);
$adrNote = "The cancellation answer: 0057\nIts place in the FAQ: faq.md#can-i-cancel";   // #2376: the ADR manager names what sets each behaviour
foreach ($named as $k) $git(['id' => 801, 'session' => $as2, 'design' => $k === 'adr-manager' ? ['kind' => 'review', 'role' => $k, 'verdict' => 'pass', 'note' => $adrNote] : ($k === 'content-editor' ? ['kind' => 'review', 'role' => $k, 'verdict' => 'changes', 'note' => 'The answer reads at grade 12: shorten it'] : ['kind' => 'review', 'role' => $k, 'verdict' => 'pass', 'note' => 'checked'])]);
$s = DesignGate::state($pdo, $row(801));
$t('every role reviewed; the Editor\'s changes are what is missing now', count($s['reviews']) === count($named) && str_starts_with($s['missing'][0] ?? '', 'a new mockup with the changes the Editor (26)'), $s['missing']);
$sent = []; $outcome(801, 'done');
$t('the review call done: no failure; the next mockup call starts at once with the changes', TaskCall::kindFailures($pdo, 801, 'design-review') === 0 && ($sent[0]['kind'] ?? '') === 'mockup' && str_contains((string) $sent[0]['brief'], 'shorten it'), $sent);

// 5. the second mockup, every role passes: the PM's approval by rule, and the ticket leaves Planning
$as3 = (string) $row(801)['session']; $c3 = substr($as3, 14, -1);
$git(['id' => 801, 'session' => $as3, 'design' => ['kind' => 'mockup', 'ref' => "design/mockups/801/$c3-1280.png design/mockups/801/$c3-390.png"]]);
$sent = []; $outcome(801, 'done'); $as4 = (string) $row(801)['session'];
$t('the second mockup asks every role again', ($sent[0]['kind'] ?? '') === 'design-review' && count(DesignGate::state($pdo, $row(801))['reviews']) === 0);
foreach ($named as $k) $git(['id' => 801, 'session' => $as4, 'design' => ['kind' => 'review', 'role' => $k, 'verdict' => 'pass', 'note' => $k === 'adr-manager' ? $adrNote : 'checked at 1280 and 390']]);
$s = DesignGate::state($pdo, $row(801));
$t('every role passed: approved by the PM (system)', $s['approved'] && $s['approved']['who'] === 'system · Project Manager' && $s['missing'] === [], $s['missing']);
$outcome(801, 'done');
$t('… the call done, and the ticket leaves Planning', TaskCall::kindFailures($pdo, 801, 'design-review') === 0 && $row(801)['stage'] === 'building', [$row(801)['stage'], $row(801)['hold']]);

// 6. StepLedger counts the design steps as the agent's (a)
$rep = StepLedger::report($pdo);
$st = (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = 801 AND kind IN ('mockup','review','approve')")->fetchColumn();
$t('StepLedger reads the design records as steps, every one (a)', $st >= 2 + 2 * count($named) && $rep['totals']['substitution'] === 0 && $rep['totals']['agent'] >= $st && str_contains($rep['source'], 'control_design_reviews'), [$st, $rep['totals']]);

// 7. a done mockup call with no mockup and no question fails; the second is the escalation; a precise question is a pass
$add(802); $sent = []; QueueDispatch::dispatch($pdo, 802, 'test', '', false);
$outcome(802, 'done');
$t('done, no mockup, no question: failed, an incident, a help request', TaskCall::kindFailures($pdo, 802, 'mockup') === 1 && $openQ(802, 'Help request: task call %') === 1 && $rec(802, '%no mockup recorded%') >= 1);
$t('… and no further mockup call while its help request is open', TaskCall::start($pdo, 802, 'mockup') === 'waiting on the Project Manager\'s help request');
QueueDispatch::record($pdo, 802, 'Project Manager (session_01Y)', 'answer', 'The page is the FAQ: draw it', 'Session');
$recent(802); $sent = []; QueueDispatch::dispatch($pdo, 802, 'test', '', false);
$t('an answer: one fresh mockup call', ($sent[0]['kind'] ?? '') === 'mockup');
$outcome(802, 'failed', 'RESULT: fail — the renderer failed');
$t('a failure after the resolution is the first again', TaskCall::kindFailures($pdo, 802, 'mockup') === 1 && $openQ(802, 'Help request (escalation)%') === 0);
$add(803, ['what' => 'Cache the tag cards on /tag/ pages', 'done_when' => 'Hidden things leave the cache within a minute']); $sent = []; QueueDispatch::dispatch($pdo, 803, 'test', '', false); $as = (string) $row(803)['session'];
QueueDispatch::record($pdo, 803, $as, 'question', 'Design: no page changes what a person sees: the cache serves the same card (its words, Done when); the Project Manager decides (queue.py design 803 notpage --note …)', 'task call');
$outcome(803, 'asked', 'RESULT: question — no page changes');
$t('ended on one precise question ("asked", help plan G17): not a failure, no help request, its result said', TaskCall::kindFailures($pdo, 803, 'mockup') === 0 && $openQ(803, 'Help request%') === 0 && $rec(803, 'Task call % (mockup) ended on its question%') === 1);
// #1136 (pipeline map 2026-12-11, orders 8 and 9): its words name a page path (/tag/), so code doesn't say "no page"; the question goes to the
// role with authority at its tier at once (an answer call), and no mockup call starts while it is open (tools/pipeline-repairs-tests/questions.php)
$t('… its question goes to its tier\'s role (an answer call), and no mockup call starts meanwhile', in_array('approve', array_column($sent, 'kind'), true) && $openQ(803, 'Design: no page changes%') === 1 && TaskCall::start($pdo, 803, 'mockup') !== '' && (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = 803 AND kind = 'notpage'")->fetchColumn() === 0, TaskCall::start($pdo, 803, 'mockup'));
// two failures since the last resolution: the escalation
$add(804); QueueDispatch::dispatch($pdo, 804, 'test', '', false); $outcome(804, 'failed', 'RESULT: fail — a');
QueueDispatch::record($pdo, 804, 'Project Manager (session_01Y)', 'answer', 'try again', 'Session'); $pdo->exec("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = 804");
$pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = 804 AND kind = 'answer'");   // a person's or the system's answer is no resolution: the count stays
$recent(804); QueueDispatch::dispatch($pdo, 804, 'test', '', false); $outcome(804, 'failed', 'RESULT: fail — b');
$t('two failed mockup calls since the last resolution: the escalation help request', TaskCall::kindFailures($pdo, 804, 'mockup') === 2 && $openQ(804, 'Help request (escalation)%') === 1);

// 8. the rounds: after design_rounds_max mockups sent back, no mockup call; one help request
$add(805); foreach ([1, 2, 3] as $i) $pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, ref, who) VALUES (805, UTC_TIMESTAMP() - INTERVAL 1 DAY, 'mockup', 'ux-prototyper', 'r-1280 r-390', 'PM task call (805-$i)')")->execute();
$pdo->prepare("INSERT INTO control_design_reviews (task_id, at, kind, role, verdict, note, who) VALUES (805, UTC_TIMESTAMP() - INTERVAL 1 DAY, 'review', 'content-editor', 'changes', 'still long', 'PM task call (805-r)')")->execute();
DesignGate::records($pdo, 0); $r5 = $row(805);
$sent = []; $w = TaskCall::onHeld($pdo, $r5, []);
$t('three rounds of changes: no mockup call, one help request (Thresholds design_rounds_max)', $sent === [] && str_contains($w, 'design_rounds_max') && $openQ(805, 'Help request: design rounds%') === 1, $w);
TaskCall::onHeld($pdo, $r5, []);
$t('… asked once, not again', $openQ(805, 'Help request: design rounds%') === 1);

// 9. a ticket that changes no page asks for no design call; a scope gap comes first
$add(806, ['what' => 'Count the batch\'s spend in the ledger', 'done_when' => 'The ledger row matches the API invoice']); $sent = []; QueueDispatch::dispatch($pdo, 806, 'test', '', false);
$t('no page: no design call', !in_array('mockup', array_column($sent, 'kind'), true) && !in_array('design-review', array_column($sent, 'kind'), true), $sent);
$add(807, ['goal' => '']); $sent = []; QueueDispatch::dispatch($pdo, 807, 'test', '', false);
$t('a page ticket missing its goal: the scope call, not the mockup (the mockup is drawn from Done when)', ($sent[0]['kind'] ?? '') === 'scope', $sent);

// 10. the stall step picks the design call
$add(808); $w = TaskCall::forStall($pdo, 808); $sent2 = $sent;
$t('the stall step picks the mockup call at Planning (help plan G4)', $w === '' && (end($sent)['kind'] ?? '') === 'mockup', [$w, end($sent)]);

echo "design-calls: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
