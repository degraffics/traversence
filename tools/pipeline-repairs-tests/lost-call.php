<?php
// tools/pipeline-repairs-tests/lost-call.php — #1136, item 2 (handoffs/pipeline-map-2026-12-11.md S4, order 11) on a real MariaDB:
// a task call with no outcome past its kind's minutes plus QueueDispatch::CADENCE_MIN is "call-lost": the machinery's, not counted,
// its claim returned, its kind started once more; a second lost call in a row is one help request (never a loop); an apply and a
// verify can be called again; an outcome that comes back late stands; an old lost call is marked and left to the next event.
//   php tools/pipeline-repairs-tests/lost-call.php <root>/app     (it resets lv_main; MariaDB, DB_USERNAME/DB_PASSWORD)
require __DIR__ . '/_bench.php';
$lostAt = fn (string $k) => (int) TaskCall::KINDS[$k][1] + QueueDispatch::CADENCE_MIN;

$t('call-lost is typed: in TaskCall::MACHINERY and Corrections::TYPES', in_array('call-lost', TaskCall::MACHINERY, true) && TaskCall::LOST === 'call-lost' && isset(Corrections::TYPES['call-lost']));
$t('the margin is an existing setting (QueueDispatch::CADENCE_MIN), the minutes the kind\'s own', $lostAt('verify') === 15 + 60 && $lostAt('apply') === 45 + 60);

// ---- a verify call that never came back
$add(10); $pdo->exec("UPDATE control_gauge_tasks SET stage_at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE id = 10");
$call(10, 'verify', '10-261211100000', $lostAt('verify') - 5);
// it started (#1136 r6: its start record came back), so it has its kind's minutes plus the margin; one that never started is lost sooner (below)
$startRec = function (int $id, string $c, int $ago) use ($pdo) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL ? MINUTE, ?, 'PM task call', 'start', 'start')")->execute([$id, $ago, TaskCall::AS_PREFIX . $c . ')']); };
$startRec(10, '10-261211100000', $lostAt('verify') - 6);
$sent = []; $l = QueueDispatch::lostCalls($pdo);
$t('inside its minutes plus the margin: not lost', $l === [] && $inc(10) === 0 && $sess(10) === TaskCall::AS_PREFIX . '10-261211100000)');
$t('… and it counts as the Confirmation\'s verify call', TaskCall::verifyCalledSince($pdo, 10, '2026-01-01 00:00:00') === true);
$ageCall(10, '10-261211100000', 6);
$l = QueueDispatch::sweep($pdo);
$t('past them, on the sweep: marked call-lost, an 0182 incident typed the machinery\'s', $inc(10, 'call-lost') === 1 && $inc(10) === 1 && TaskCall::isLost($pdo, 10, '10-261211100000'), $l);
$t('… not counted against the ticket, no help request', TaskCall::failures($pdo, 10) === 0 && $openQ(10, 'Help request%') === 0);
$t('… said on the ticket, and the verify started once more (one call sent)', $rec(10, 'Task call 10-261211100000 (verify) was lost:%starts once more now%') === 1 && $kindsSent(10) === ['verify'] && $cur(10) !== '' && $cur(10) !== '10-261211100000', [$kindsSent(10), $sess(10)]);
$t('… the lost call is not the Confirmation\'s verify call; its retry is', TaskCall::lostRuns($pdo, 10)['verify'] === 0 && TaskCall::verifyCalledSince($pdo, 10, '2026-01-01 00:00:00') === true);
$n0 = (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 10')->fetchColumn();
QueueDispatch::sweep($pdo); QueueDispatch::lostCalls($pdo);
$t('safe to run again: nothing more is written or sent', (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 10')->fetchColumn() === $n0 && $kindsSent(10) === ['verify']);

// ---- the retry is lost too: one help request, no third call
$c2 = $cur(10); $startRec(10, $c2, 1); $ageCall(10, $c2, $lostAt('verify') + 1);
QueueDispatch::sweep($pdo);
$t('the retry lost too: a second mark, still not the ticket\'s failure', $inc(10, 'call-lost') === 2 && TaskCall::failures($pdo, 10) === 0 && TaskCall::lostRuns($pdo, 10)['verify'] === 2);
$t('… one help request to the escalation flow, and no third call', $openQ(10, 'Help request (escalation): 2 verify calls in a row on this ticket were lost%') === 1 && $kindsSent(10) === ['verify'] && $sess(10) === '', [$kindsSent(10), $sess(10)]);
$t('… the Project Manager calls no more verify sessions on it until resolved', str_starts_with(TaskCall::decide(TaskCall::state($pdo, 10), true, 'session', 'verify'), 'escalated: 2 verify calls in a row came back with no outcome'));
QueueDispatch::sweep($pdo); QueueDispatch::sweep($pdo);
$t('… escalated once: later sweeps add no request and no call', $openQ(10, 'Help request (escalation)%') === 1 && $kindsSent(10) === ['verify'] && $inc(10, 'call-lost') === 2);
// GaugeTasks::advance's check: neither lost call counts, so onLive is asked; it says why once and that line counts (no loop)
$t('advance\'s check: two lost calls don\'t count as the verify call', TaskCall::verifyCalledSince($pdo, 10, '2026-01-01 00:00:00') === false);
TaskCall::onLive($pdo, 10); TaskCall::onLive($pdo, 10);
$t('… onLive refuses (escalated), says so once, and that line stands as the call for this Confirmation', $rec(10, 'Verify call not started: escalated: 2 verify calls in a row%') === 1 && TaskCall::verifyCalledSince($pdo, 10, '2026-01-01 00:00:00') === true && $kindsSent(10) === ['verify']);
// a session resolves it: the count starts again and the verify starts by itself (the existing resolution path)
sleep(1);   // a call's id carries its second: the next call is a new one
QueueDispatch::record($pdo, 10, 'Builder (session_01ABC)', 'result', 'Escalation done: the runner queue was stuck; cleared.', 'builder');
$t('a session\'s "Escalation done" answers the request and the verify starts by itself', $openQ(10, 'Help request%') === 0 && TaskCall::lostRuns($pdo, 10)['verify'] === 0 && $kindsSent(10) === ['verify', 'verify']);

// ---- an apply: the answer can be applied again
$add(20, ['stage' => 'building']); $draft(20);
$call(20, 'apply', '20-261211090000', $lostAt('apply') + 2);
$t('before: "this batch answer already had its task call"', TaskCall::decide(TaskCall::state($pdo, 20), true, 'session', 'apply') === 'this batch answer already had its task call');
$sent = []; QueueDispatch::lostCalls($pdo);
$s20 = TaskCall::state($pdo, 20);
$started = $kindsSent(20) === ['apply'];
$t('a lost apply: marked, claim returned or re-taken by its one retry, not counted', $inc(20, 'call-lost') === 1 && TaskCall::failures($pdo, 20) === 0 && ($started ? $cur(20) !== '20-261211090000' : $sess(20) === ''), [$sess(20), $kindsSent(20)]);
$t('… the apply started once more, or the ticket says why not (never silent)', $started || $rec(20, 'Apply call not started again after the lost call:%') === 1, $kindsSent(20));
if ($started) { $out(20, $sess(20), $cur(20), 'failed', 'RESULT: fail — tests failed'); }
$pdo->exec("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = 20 AND kind = 'question'");
$t('… the lost call doesn\'t count as the answer\'s task call (calls ≤ failures since the answer)', (int) TaskCall::state($pdo, 20)['calls'] <= (int) TaskCall::state($pdo, 20)['fails_since'] && TaskCall::decide(['asked' => 0, 'help' => 0, 'fails' => 0] + TaskCall::state($pdo, 20), true, 'session', 'apply') === '', TaskCall::state($pdo, 20));

// ---- an outcome that comes back late stands
$add(30, ['stage' => 'building']); $draft(30);
$as30 = $call(30, 'apply', '30-261211090000', $lostAt('apply') + 2);
TaskCall::onLost($pdo, 30, 'apply', '30-261211090000', $lostAt('apply') + 2, 45, 60, false);
$t('marked lost (no retry asked here)', TaskCall::isLost($pdo, 30, '30-261211090000') && (int) TaskCall::state($pdo, 30)['fails_since'] === 1);
$out(30, $as30, '30-261211090000', 'done', 'RESULT: pass — sent x.zip');
$t('its "done" comes back late: said on the ticket, the lost mark no longer counts', $rec(30, 'Task call 30-261211090000: its outcome came back late (done)%') === 1 && !TaskCall::isLost($pdo, 30, '30-261211090000') && TaskCall::lostMarked($pdo, 30, '30-261211090000'));
$t('… so the answer had its task call after all (not applied twice)', (int) TaskCall::state($pdo, 30)['fails_since'] === 0 && TaskCall::decide(TaskCall::state($pdo, 30), true, 'session', 'apply') === 'this batch answer already had its task call');
QueueDispatch::lostCalls($pdo);
$t('… and it is never marked again', $inc(30, 'call-lost') === 1);
$add(31, ['stage' => 'building']); $draft(31);
$as31 = $call(31, 'apply', '31-261211090000', $lostAt('apply') + 2);
TaskCall::onLost($pdo, 31, 'apply', '31-261211090000', $lostAt('apply') + 2, 45, 60, false);
$out(31, $as31, '31-261211090000', 'failed', 'RESULT: fail — tests failed');
$t('a late "failed": counted once as the ticket\'s failure (its own incident), not twice', (int) TaskCall::state($pdo, 31)['fails_since'] === 1 && TaskCall::failures($pdo, 31) === 1 && $openQ(31, 'Help request: task call 31-%') === 1);

// ---- a gate call and a collect call: not counted with their kind's failures
$add(40, ['stage' => 'planning', 'goal' => '', 'done_when' => '']);
$call(40, 'scope', '40-261211090000', $lostAt('scope') + 1);
$sent = []; QueueDispatch::lostCalls($pdo);
$t('a lost scope call: marked, not a scope failure, no help request', $inc(40, 'call-lost') === 1 && TaskCall::kindFailures($pdo, 40, 'scope') === 0 && $openQ(40, 'Help request%') === 0);
$t('… started once more while its gate still asks for it, or the ticket says why not', $kindsSent(40) === ['scope'] || $rec(40, 'Scope call not started again after the lost call:%') === 1, [$kindsSent(40), TaskCall::gateKind($pdo, GaugeTasks::task($pdo, 40))]);
$add(41, ['stage' => 'building']);
$call(41, 'collect', '41-261211090000', $lostAt('collect') + 1);
QueueDispatch::lostCalls($pdo);
$t('a lost collect call: marked, not a collect failure', $inc(41, 'call-lost') === 1 && TaskCall::collectFailures($pdo, 41) === 0);

// ---- #1136 r6: a call that never started (pm-task.yml off at 22:35 UTC: #222's and #224's apply calls held them for 105 minutes)
$add(60, ['stage' => 'building']); $call(60, 'apply', '60-261211223502', QueueDispatch::UNSTARTED_MIN - 2);
$sent = []; QueueDispatch::lostCalls($pdo);
$t('r6: nothing came back yet, inside UNSTARTED_MIN (20 minutes): not lost', $inc(60, 'call-lost') === 0 && $cur(60) === '60-261211223502');
$ageCall(60, '60-261211223502', 3); $sent = []; QueueDispatch::lostCalls($pdo);
$t('r6: not even its start came back after 20 minutes: lost now (not at 45 + 60), said as never started', $inc(60, 'call-lost') === 1 && $rec(60, 'Task call 60-261211223502 (apply) was lost: not even its start came back%') === 1, [$sent]);
$add(61, ['stage' => 'building']); $call(61, 'apply', '61-261211223502', QueueDispatch::UNSTARTED_MIN + 5); $startRec(61, '61-261211223502', QueueDispatch::UNSTARTED_MIN + 4);
$sent = []; QueueDispatch::lostCalls($pdo);
$t('r6: one whose start came back runs its 45 minutes plus the margin: not lost at 25', $inc(61, 'call-lost') === 0 && $cur(61) === '61-261211223502');

// ---- edges
$add(50); $as50 = $call(50, 'verify', '50-261211080000', 300); $out(50, $as50, '50-261211080000', 'done', 'RESULT: pass — shown');
$add(51); $call(51, 'verify', '51-261211070000', 400); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 51"); $call(51, 'verify', '51-261211120000', 5);
$add(52); $call(52, 'verify', '52-261210010000', PmCommand::STALL_MAX_MINUTES + 30);
$add(53); $call(53, 'verify', '53-261211080000', 300); $pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = 53");
$sent = []; QueueDispatch::lostCalls($pdo);
$t('a call with its outcome is never lost', $inc(50) === 0);
$t('only the ticket\'s latest call of a kind is looked at (an earlier one, called again since, is left)', $inc(51) === 0 && $sess(51) === TaskCall::AS_PREFIX . '51-261211120000)');
$t('a call lost longer ago than the stall time: marked and left to the next event, not retried here', $inc(52, 'call-lost') === 1 && $kindsSent(52) === [] && $sess(52) === '' && $rec(52, '%longer ago than the stall time%its next event starts the call it needs%') === 1);
$t('… and it no longer counts as the Confirmation\'s verify call', TaskCall::verifyCalledSince($pdo, 52, '2026-01-01 00:00:00') === false);
$t('a finished ticket\'s calls are left alone', $inc(53) === 0);
$add(54); $call(54, 'verify', '54-261211080000', 300); $sw('pm_task_calls', 'off');
$t('task calls switched off: nothing is marked or sent', QueueDispatch::lostCalls($pdo) === [] && $inc(54) === 0); $sw('pm_task_calls', 'on');
// a lost answer call is retried as the same question's answer call (questions.php covers answer calls)
$src = (string) file_get_contents($app . '/lib/QueueDispatch.php');
$t('the sweep runs it (the drain and every event): no timer of its own', str_contains($src, 'foreach (self::lostCalls($pdo) as $l) $out[] = $l;') && !preg_match('/lost_call\w*_tick/', $src));

echo "\nlost-call: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
