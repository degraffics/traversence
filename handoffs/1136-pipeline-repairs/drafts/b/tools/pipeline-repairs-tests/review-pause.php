<?php
// tools/pipeline-repairs-tests/review-pause.php — the CEO's check of 2026-12-11 (#618, QueueReview; #1136) on a real MariaDB: no agent
// task call of any kind starts on a ticket under review, through every door (the one choke point is TaskCall::start): the gate's
// hold, Ready, Live/resume, the stall route, the collect ask, a lost call's retry, a question's answer call. A lost call and an
// open question on a paused ticket wait with it (nothing written), and are taken on the first sweep after the review. Nothing here
// ends a review: the sweep, the lost-call rule and the answerer leave review_at as it is.
//   php tools/pipeline-repairs-tests/review-pause.php <root>/app     (it resets lv_main; MariaDB)
require __DIR__ . '/_bench.php';
require_once $app . '/lib/QueueReview.php'; QueueReview::ensure($pdo);
$pause = function (int $id) use ($pdo) { $pdo->prepare("UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = 'queue review r3' WHERE id = ?")->execute([$id]); };
$unpause = function (int $id) use ($pdo) { $pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id = ?")->execute([$id]); };
$marked = fn (int $id) => $pdo->query("SELECT review_at FROM control_gauge_tasks WHERE id = $id")->fetchColumn() !== null;
$n = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id")->fetchColumn();

// ---- the choke point: every kind, at a stage where it would otherwise start
$add(200, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]); $pause(200);
$add(201, ['stage' => 'building']); $draft(201); $pause(201);
$t('the bench tickets are paused (QueueReview::paused)', QueueReview::paused(GaugeTasks::task($pdo, 200)) && QueueReview::paused(GaugeTasks::task($pdo, 201)));
$sent = []; $w = [];
foreach (['scope', 'approve', 'mockup', 'design-review'] as $k) $w[$k] = TaskCall::start($pdo, 200, $k);
foreach (['apply', 'collect', 'verify'] as $k) $w[$k] = TaskCall::start($pdo, 201, $k);
$t('TaskCall::start refuses every kind on a ticket under review, saying so', count(array_filter($w, fn ($x) => str_starts_with($x, 'under review (queue review r3): no task call starts'))) === 7 && $sent === [], $w);
$t('… and takes no claim', $sess(200) === '' && $sess(201) === '');
// every door
$t('the gate\'s hold (onHeld), Ready (onReady), the stall route (forStall), resume, the lost call\'s retry (again): all refused', str_starts_with(TaskCall::onHeld($pdo, GaugeTasks::task($pdo, 200), ['Tier 3: x']), 'under review')
    && str_starts_with(TaskCall::onReady($pdo, GaugeTasks::task($pdo, 201)), 'under review') && str_starts_with(TaskCall::forStall($pdo, 200), 'under review')
    && str_starts_with(TaskCall::resume($pdo, 201), 'under review') && str_starts_with(TaskCall::again($pdo, 201, 'apply'), 'under review') && $sent === [],
    [TaskCall::onHeld($pdo, GaugeTasks::task($pdo, 200), ['Tier 3: x']), TaskCall::onReady($pdo, GaugeTasks::task($pdo, 201)), TaskCall::forStall($pdo, 200), TaskCall::resume($pdo, 201)]);
$d = QueueDispatch::dispatch($pdo, 200, $pm, '', true);
$t('the dispatch (its gate run) leaves it where it is, as before (QueueDispatch::gateRun)', ($d['state'] ?? '') === 'review' && $sent === []);
// a fetched batch answer or a draft's approval lands on a paused ticket (onRecord → onReady): no call
QueueDispatch::record($pdo, 201, $pm, 'result', "Batch msgbatch_9 ended.\nOutput: research/ai-results/site-draft-201/draft-201.md.", 'project-manager');
QueueDispatch::record($pdo, 201, 'Builder (session_01R)', 'result', 'Escalation done: cleared.', 'builder');
$t('a batch answer and a session\'s resolution recorded on it (onRecord): still no call', $sent === [] && $sess(201) === '');

// ---- a lost call on a paused ticket: nothing written, nothing started; taken after the review
$add(202, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$call(202, 'scope', '202-261211090000', 200); $pause(202); $n202 = $n(202);
$sent = []; QueueDispatch::sweep($pdo); QueueDispatch::lostCalls($pdo);
$t('a lost call on a ticket under review: no mark, no record, no retry', $n(202) === $n202 && $inc(202) === 0 && $sent === []);
// ---- an open question on a paused ticket: not answered by code, no answer call
$add(203, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$as = $call(203, 'scope', '203-261211100000'); $pause(203);
$ask(203, $as, 'Which Launch Checklist item does it tick (R5)?'); $out(203, $as, '203-261211100000', 'asked', 'R5');
QueueDispatch::sweep($pdo); TaskCall::answerOpen($pdo, 203);
$t('an open question on a ticket under review waits with it: no code answer, no answer call', $openQ(203, 'Which Launch Checklist%') === 1 && $rec(203, 'Question #%') === 0 && $sent === []);
$add(204, ['stage' => 'planning', 'what' => 'Audit: a report', 'in_scope' => 'app/lib/Audit.php']);
$as = $call(204, 'mockup', '204-261211100000'); $pause(204);
$ask(204, $as, 'Design: it changes no page a person sees, nothing to draw; the Project Manager decides (queue.py design 204 notpage --note …)'); $out(204, $as, '204-261211100000', 'asked', 'no page');
$t('… nor a no-page record by code', (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = 204 AND kind = 'notpage'")->fetchColumn() === 0);

// ---- nothing here ends a review, however often it runs
for ($i = 0; $i < 3; $i++) { QueueDispatch::sweep($pdo); QueueDispatch::lostCalls($pdo); TaskCall::answerSweep($pdo); }
$t('the sweep, the lost-call rule and the answerer never un-review a ticket', $marked(200) && $marked(201) && $marked(202) && $marked(203) && $marked(204) && $sent === []);
$src = (string) file_get_contents($app . '/lib/TaskCall.php') . (string) file_get_contents($app . '/lib/DesignGate.php');
preg_match('/public static function lostCalls\(.*?\n    }\n/s', (string) file_get_contents($app . '/lib/QueueDispatch.php'), $lc); preg_match('/public static function sweep\(.*?\n    }\n/s', (string) file_get_contents($app . '/lib/QueueDispatch.php'), $sp);
$t('… none of them writes review_at or calls QueueReview\'s unpause', !preg_match('/review_at\s*=|QueueReview::(?:unpause|resume|pause)\(/', $src . ($lc[0] ?? '') . ($sp[0] ?? '')));

// ---- after the review: the first sweep takes what waited
$unpause(202); $unpause(203); $sent = []; QueueDispatch::sweep($pdo);
$t('after the review the sweep marks the lost call and answers the question', $inc(202, 'call-lost') === 1 && $rec(203, 'Question #% answered by code%') === 1);

// ---- an exempt ticket (QueueReview::exemptRow: Critical, or a release in flight) is not paused: its calls run
$add(205); $pause(205);
$t('a ticket at Confirmation is exempt from the pause (a release in flight): its verify call starts', !QueueReview::paused(GaugeTasks::task($pdo, 205)) && TaskCall::start($pdo, 205, 'verify') === '');

echo "\nreview-pause: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
