<?php
// tools/pipeline-repairs-tests/session-records.php — #1136, Jason's ruling of 2026-12-11 (move 7967; CLAUDE.md R0, "Sessions mirror
// the agents") on a real MariaDB: a session's records on a ticket, under a role that names a call kind, are read by the same outcome
// and learning code as a task call's: its question is answered by the same answerer and holds the same next call; its outcome
// record is handled as that call's (done, asked, or a failure: an 0182 incident and the help request, counted with that kind's
// failures). A session record with no such role, and every real task call's record, mean what they did. No cost is read here.
//   php tools/pipeline-repairs-tests/session-records.php <root>/app [queue.py]    (it resets lv_main; MariaDB)
require __DIR__ . '/_bench.php';
$S = 'Session (session_01MIRRORabc)';

$t('actsAs: a role that names a call kind', TaskCall::actsAs('apply') === 'apply' && TaskCall::actsAs('Project Manager · scope') === 'scope' && TaskCall::actsAs('Release & QA (verify)') === 'verify' && TaskCall::actsAs('UI/UX designer: mockup') === 'mockup' && TaskCall::actsAs('specialists design-review') === 'design-review');
$t('… and one that doesn\'t (every record written before this)', TaskCall::actsAs('') === '' && TaskCall::actsAs('Session') === '' && TaskCall::actsAs('CEO') === '' && TaskCall::actsAs('A7 builder') === '' && TaskCall::actsAs('PM task call') === '' && TaskCall::actsAs('task call') === '' && TaskCall::actsAs('reapply') === '');
$t('parseSessionOutcome: an outcome\'s words, with or without its kind', TaskCall::parseSessionOutcome('failed · tests red') === ['failed', 'tests red'] && TaskCall::parseSessionOutcome('verify: done · shown on the page') === ['done', 'shown on the page'] && TaskCall::parseSessionOutcome('We looked at it and it seems fine') === null);

// ---- a session's question under the scope role: the same answerer, the same hold
$add(100, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$sent = []; QueueDispatch::record($pdo, 100, $S, 'question', 'Which response time counts at 10,000 rows? Not set in decisions/0145.', 'scope');
$t('a session\'s question under the scope role is the ticket\'s open planning question', count(TaskCall::openAsked($pdo, 100)) === 1 && TaskCall::openAsked($pdo, 100)[0]['by_session'] === true && TaskCall::state($pdo, 100)['asked'] === 1);
QueueDispatch::record($pdo, 100, $S, 'outcome', 'asked · the response time is not set', 'scope');
$t('its "asked" outcome: its result as a scope call\'s (no incident, no help request), said on the ticket', $inc(100) === 0 && $openQ(100, 'Help request%') === 0 && $rec(100, $S . ' (scope) ended on its question%') === 1);
$t('… and the same answerer takes it: an answer call as the Project Manager (Tier 2)', $kindsSent(100) === ['approve'] && $rec(100, 'Called a task session (approve, call %to answer question #% (asked by its scope session)%') === 1, $kindsSent(100));
// the R5 question from a session: answered by code, like a call's
$add(101, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$sent = []; QueueDispatch::record($pdo, 101, $S, 'question', 'Which Launch Checklist item does it tick (R5)?', 'Project Manager · scope'); QueueDispatch::sweep($pdo);
$t('a session\'s R5 question is answered by code on the sweep, "already set"', $rec(101, 'Question #% answered by code (the ADR manager%move 1990 (3)%') === 1 && $openQ(101, 'Which Launch Checklist%') === 0);
// a session's question with no such role is left as it was (not held, not routed)
$add(102, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$sent = []; QueueDispatch::record($pdo, 102, $S, 'question', 'Which Launch Checklist item does it tick (R5)?', ''); QueueDispatch::record($pdo, 102, 'CEO (session_01CEO)', 'question', 'Is this the right owner?', 'CEO'); QueueDispatch::sweep($pdo);
$t('a session\'s question under no call kind\'s role means what it did: not the planning step\'s, not routed', TaskCall::state($pdo, 102)['asked'] === 0 && $rec(102, 'Question #%') === 0 && $openQ(102, '%') === 2 && !in_array('approve', $kindsSent(102), true));

// ---- a session's failed outcome under the verify role: an incident, the help request, counted with the verify failures
$add(110);
$pdo->prepare('UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = 110')->execute([$S]);
QueueDispatch::record($pdo, 110, $S, 'start', 'verify: reading the live page', 'verify');
QueueDispatch::record($pdo, 110, $S, 'outcome', 'failed · the page still shows the old total', 'verify');
$i110 = $pdo->query("SELECT rule, who_ref, role, etype FROM control_ticket_sessions WHERE task_id = 110 AND kind = 'incident'")->fetchAll(PDO::FETCH_ASSOC);
$t('a session\'s failed verify: one 0182 incident naming the session, its role column "session · verify"', count($i110) === 1 && $i110[0]['rule'] === '0182' && $i110[0]['who_ref'] === $S && $i110[0]['role'] === 'session · verify', $i110);
$t('… the PM\'s help request, and it counts with the ticket\'s apply and verify failures', $openQ(110, 'Help request: task call by a session (' . $S . ', under the verify role) ended (failed)%') === 1 && TaskCall::failures($pdo, 110) === 1);
$t('… its claim is returned, as a call\'s is on its outcome', $sess(110) === '');
$pdo->exec("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = 110 AND kind = 'question'");
QueueDispatch::record($pdo, 110, $S, 'outcome', 'verify: failed · still the old total', 'verify');
$t('a second since the last resolution: the escalation flow\'s help request, and no more calls on it', TaskCall::failures($pdo, 110) === 2 && $openQ(110, 'Help request (escalation): 2 verify calls%') === 1 && str_starts_with(TaskCall::decide(TaskCall::state($pdo, 110), true, 'session', 'verify'), 'escalated'));
// the machinery's failure is typed and not counted, as a call's
$add(111);
QueueDispatch::record($pdo, 111, $S, 'outcome', 'failed · the live site could not be read by the job', 'verify');
$t('a session\'s machinery failure is typed (site-unreachable) and not counted', $inc(111, 'site-unreachable') === 1 && TaskCall::failures($pdo, 111) === 0);
// a gate kind and collect count with their own kind
$add(112, ['stage' => 'planning']);
QueueDispatch::record($pdo, 112, $S, 'outcome', 'refused · nothing to scope', 'scope');
$add(113, ['stage' => 'building']);
QueueDispatch::record($pdo, 113, $S, 'outcome', 'failed · the mirror names no such class', 'collect');
$t('a session\'s scope failure counts with scope failures, a collect\'s with collect failures, neither with apply and verify', TaskCall::kindFailures($pdo, 112, 'scope') === 1 && TaskCall::kindFailures($pdo, 112, 'approve') === 0 && TaskCall::failures($pdo, 112) === 0 && TaskCall::collectFailures($pdo, 113) === 1 && TaskCall::failures($pdo, 113) === 0);

// ---- done, and records that are not an outcome under a role
$add(120, ['stage' => 'planning']);
$pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = 120')->execute([$S]);
QueueDispatch::record($pdo, 120, $S, 'outcome', 'done · goal, Done when and decisions filled', 'scope');
$t('a session\'s done under the scope role: no incident, its claim returned, and the gate runs again (its next gate step may start)', $inc(120) === 0 && $sess(120) !== $S && $openQ(120, 'Help request%') === 0, $sess(120));
$add(121);
$pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = 121')->execute([$S]);
QueueDispatch::record($pdo, 121, $S, 'outcome', 'failed · tests red', '');
QueueDispatch::record($pdo, 121, 'A7 builder (session_01B)', 'outcome', 'failed · tests red', 'A7 builder');
QueueDispatch::record($pdo, 121, $S, 'outcome', 'The release went out and the page looks right.', 'verify');
$t('a session\'s outcome under no call kind\'s role, or not in an outcome\'s words, means what it did: no incident, the claim kept', $inc(121) === 0 && $sess(121) === $S && $openQ(121, 'Help request%') === 0 && TaskCall::failures($pdo, 121) === 0);

// ---- a real task call's records are unchanged, and no cost is read
$add(130);
$as = $call(130, 'verify', '130-261211100000'); $out(130, $as, '130-261211100000', 'failed', 'RESULT: fail — not shown (cost $0.40)');
$i130 = $pdo->query("SELECT who_ref, role FROM control_ticket_sessions WHERE task_id = 130 AND kind = 'incident'")->fetchAll(PDO::FETCH_ASSOC);
$t('a task call\'s failure is as it was: its incident names the call, counted once', count($i130) === 1 && $i130[0]['who_ref'] === $as && !str_starts_with((string) $i130[0]['role'], 'session · ') && TaskCall::failures($pdo, 130) === 1 && $openQ(130, 'Help request: task call 130-%') === 1);
QueueDispatch::record($pdo, 110, $S, 'end', 'handed off', 'verify', ['cost_usd' => 4.2, 'context_k' => 80]);
$src = (string) file_get_contents($app . '/lib/TaskCall.php'); preg_match('/public static function sessionOutcome\(.*?\n    }\n/s', $src, $fn);
$t('a session\'s cost stays its hand-off record\'s (the ticket\'s spend): the mirror reads and writes no cost', !str_contains($fn[0] ?? 'cost', 'cost') && QueueDispatch::spend($pdo, 110)['usd'] === 4.2 && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE session <> " . $pdo->quote($S) . " AND cost_usd IS NOT NULL")->fetchColumn() === 0);

// ---- queue.py: a session gives the role it acts as (--role), else the role in --as
$qp = $argv[2] ?? '';
if (!is_file($qp)) echo "  --  queue.py not given: its --role check is skipped\n";
else { $q = (string) file_get_contents($qp);
    $t('queue.py record takes --role "<role or call kind>", else the role in --as', str_contains($q, "'role': ((a.role or '').strip() or (a.as_ or '').split(' (')[0])[:80]") && str_contains($q, "'--role'")); }

echo "\nsession-records: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
