<?php
// #2537 (support queue release 5b): Jason's steps on the ticket page, Review, Decide, Done. support-founder-page-test (with founder_page.mjs, the browser half).
// On his own login a ticket waiting for him shows his steps, one block per thing asked: Review (the question in its own words, "Why it's yours" from the
// record, the lateness once), Decide (nothing chosen; Approve needs no typing; Change something needs words), Done; it opens at the first step he hasn't
// marked, with no fragment. The page's own sends are the server's: the ruling body it posts approves only from his login; marks make no thread line.
// Ask again and Withdraw sit inside the question, for Jason only on the page (#2583, PM 23135: the CEO and the PM act through their tasks), greyed with the reason for anyone else.
// Rulings: moves 22166, 22184, 22186 (1)(2), 22191, 22274, 21931 (1); 2529 r2 (ADR conditions, 22483). Real classes on MariaDB, SAMPLE DATA.
//   php founder_page.php <site root copy>/app [<pages out dir>]    (FR_TZ=UTC runs it in UTC; the default is live's zone, America/Phoenix)
//   node founder_page.mjs <pages out dir> [<shots dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php founder_page.php <site root copy>/app [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['/admin/widgets.php', '/admin/support-ticket-console.php', '/admin/Access.php', '/lib/SupportQueue.php', '/lib/SupportRun.php', '/lib/SupportIntake.php'] as $f) require_once $app . $f;
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!method_exists($S, 'founderWait')) { echo "FAIL a wait on Jason never passes the turn: SupportQueue::founderWait is missing\n"; exit(1); }
$R::$staging = false; $R::$runnerState = fn (string $f): ?string => 'active';
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
/** Who is signed in: the real Access, given a staff row instead of a session. */
require_once __DIR__ . '/founder_login.php';   // #2481: the Founder signs in on his own account, found by its id
$as = function (string $level) use ($pdo) { foreach (['loaded' => true, 'staff' => ($level === 'founder' ? tv_founder_account($pdo, 900001) : []) + ['status' => 'active', 'level' => $level, 'department' => 'svc', 'email' => '', 'role' => $level]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
if (($argv[2] ?? '') === 'child') { while (microtime(true) < (float) $argv[3]) usleep(200); $S::derive($pdo, (int) $argv[4]); exit(0); }

$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 900) : '') . "\n"; if (!$c) $fails++; };
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$pause = function (?array $allow) use ($pf) { if ($allow === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['why' => 'test: one ticket at a time', 'since' => '2026-12-25T00:00:00Z', 'allow' => $allow])); };
$fresh = function () use ($pdo, $S, &$sent, $pause, $as) { foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t); $S::reset(); $S::ensure($pdo); $sent = []; $pause(null); $as('staff'); $S::$follow = true; };
/** A ticket at rest in $status, no tasks. $esc: the open question that Escalated it. */
$mk = function (string $status, int $tier = 4, string $esc = '', string $resume = '') use ($pdo, $S) {
    $resume = $resume ?: (in_array($status, $S::PHASES, true) ? $status : 'Evaluating');
    $was = $S::$follow; $S::$follow = false;
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => 'Sample', 'request' => "Sample.\nDone when: the page answers", 'sent_by' => 'Sample staff', 'priority' => 2, 'tier' => $tier], 'Code');
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); $S::line($pdo, $id, 'status', 'the system', 'Sample move', $resume === 'Diagnosing' ? 'Incoming' : 'Diagnosing', $resume);
    foreach (SupportIntake::stepsFor('Request') as $x) if ($x['part'] !== '' && $x['condition'] === '' && array_search($x['status'], $S::PHASES, true) <= array_search($resume, $S::PHASES, true)) { $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, evidence, done_at) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, 'Done', '', '', 'Sample evidence', '2026-12-24 00:00:00')")->execute([$id, $x['part'], $x['action'], $x['agent']]); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $x['part']); }   // its playbook's steps so far are done
    $pdo->exec("UPDATE support_tickets SET status = '$status', tier = $tier, due_at = '2027-01-10 00:00:00', assigned = 'Project Manager', resume_status = '" . ($status === 'Escalated' ? $resume : '') . "' WHERE id = $id");
    if ($status === 'Escalated') $S::line($pdo, $id, 'status', 'the Project Manager', 'Escalated: ' . $esc . ' (now tier ' . $S::TIERS[$tier] . ')', $resume, 'Escalated', '', null, '', '{"question":"open","to":"x"}');
    $S::$follow = $was; return $id;
};
$task = function (int $id, string $words, string $agent = 'Support agent', string $st = 'Done', string $action = 'task') use ($pdo, $S) {
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, evidence, done_at) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, '', '', ?, ?)")->execute([$id, $words, $action, $agent, $st, $st === 'Done' ? 'Sample evidence' : '', $st === 'Done' ? gmdate('Y-m-d H:i:s') : null]);
    $t = (int) $pdo->lastInsertId(); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $words); return $t;
};
$ask = fn (int $id, int $t, string $q, string $to = 'Jason', string $who = 'CEO') => $R::applyActions($pdo, $id, [['type' => 'question', 'task_id' => $t, 'to' => $to, 'question' => $q]], $who, 'agent');
$act = fn (int $id, array $a, string $who = 'Sample staff', string $src = 'page') => $R::applyActions($pdo, $id, [$a], $who, $src)[0];
$rule = function (int $id, string $text, $brief = null) use ($act, $as) { $as('founder'); $r = $act($id, ['type' => 'ruling', 'mine' => 1, 'text' => $text] + ($brief === null ? [] : ['brief' => $brief]), 'Jason'); $as('staff'); return $r; };
$tk = fn (int $id) => $S::ticket($pdo, $id); $k = fn (int $t) => $R::task($pdo, $t);
$is = fn (int $id) => $tk($id)['status'] . ($tk($id)['pending_kind'] !== '' ? ' · ' . $tk($id)['pending_kind'] : '');
$lines = fn (int $id, string $like = '%') => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$count = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
$ANS = 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier IV: decided here, never sent to Jason), record the answer, and the work goes on.';
$ANS5 = 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier V: a Founder ruling, sent to Jason as a Decision Brief)';
$Q = 'Decision (nothing changes on the site yet): approve the draft as the Done-when asks? Yes closes the ticket; or name what to change.';
/** Ticket 5's shape: Escalated at Tier IV by the clock, two briefs asking Jason. [ticket, first brief, the answer task's brief] */
$five = function (int $tier = 4) use ($mk, $task, $ask, $ANS, $Q, $S) { $S::$follow = false; $id = $mk('Escalated', $tier, 'which draft'); $task($id, 'Draft it'); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $b = $task($id, $ANS, 'CEO', 'Running', 'decide'); $ask($id, $a, $Q); $S::$follow = true; $ask($id, $b, 'Decision (nothing changes on the site yet): approve the second draft?', 'Jason (via the CEO, Decision Brief, Tier 5)'); return [$id, $a, $b]; };
$packetOf = fn (int $t) => implode("\n", $R::packet($pdo, $k($t))['ticket']['rulings']);
date_default_timezone_set(getenv('FR_TZ') ?: 'America/Phoenix');   // live's zone (move 22162)
$mine = fn (int $id, array $a) => $act($id, ['type' => 'ruling', 'mine' => 1] + $a, 'Jason');
$asJ = function (callable $f) use ($as) { $as('founder'); try { return $f(); } finally { $as('staff'); } };
/** Why it was refused ('' when it wasn't): a thrown reason, or the one applier's refused line with its prefix taken off. */
$try = function (callable $f) { try { $r = $f(); return is_array($r) && isset($r['ok']) && !$r['ok'] ? (string) preg_replace('/^Refused \([^)]*\): [a-z_]+: /', '', (string) $r['line']) : ''; } catch (Throwable $x) { return $x->getMessage(); } };
$undoOf = fn (int $line) => json_decode((string) $pdo->query("SELECT undo_data FROM support_thread WHERE id = $line")->fetchColumn(), true) ?: [];
$revs = fn (int $id, string $st = '') => $count("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $id AND task LIKE 'Revise the Decision Brief%'" . ($st !== '' ? " AND status = '$st'" : " AND status <> 'Withdrawn'"));
$revId = fn (int $id) => (int) $pdo->query("SELECT MAX(id) FROM support_tasks WHERE ticket_id = $id AND task LIKE 'Revise the Decision Brief%'")->fetchColumn();
$nLines = fn (int $id) => $count("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id");
/** A Tier IV ticket waiting on one CEO brief. [ticket, brief task] */
$brief = function () use ($mk, $task, $ask, $Q, $S, $pdo) { $S::$follow = false; $id = $mk('Escalated', 4, 'which draft'); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $S::$follow = true; $ask($id, $a, $Q); $S::derive($pdo, $id); return [$id, $a]; };
/** A Tier V ticket whose question waits for Jason. */
$tier5 = function () use ($mk, $task, $ANS5, $S, $pdo) { $S::$follow = false; $id = $mk('Escalated', 5, 'may a business post photos of its customers?'); $task($id, $ANS5, 'CEO', 'Done', 'decide'); $S::$follow = true; $S::derive($pdo, $id); return $id; };
$waits = fn (int $id) => $is($id) === 'Pending · ' . $S::FOUNDER_KIND;
/** A CEO brief still asks him: its task No-go with his question, and it is among what he can answer. */
$asks = fn (int $id, int $a) => $k($a)['status'] === 'No-go' && (bool) array_filter($R::founderAsks($pdo, $tk($id)), fn ($x) => $x['id'] === $a && !$x['had']);
$out = rtrim($argv[2] ?? '', '/');
$page = function (int $id, string $level) use ($pdo, $as, $tk) { $as($level); $h = tv_support_ticket_page($pdo, $tk($id)); $as('staff'); return $h; };
/** Signed in as a staff row with this role (the Project Manager, the CEO), not the Founder. */
$asRole = function (string $role) { foreach (['loaded' => true, 'staff' => ['id' => 77, 'user_id' => 77, 'status' => 'active', 'level' => 'staff', 'department' => 'svc', 'email' => '', 'role' => $role, 'title' => '']] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
$pageAs = function (int $id, string $role) use ($pdo, $asRole, $as, $tk) { $asRole($role); $h = tv_support_ticket_page($pdo, $tk($id)); $as('staff'); return $h; };
$js = realpath(dirname($app) . '/website/js');
$save = function (string $name, string $html) use ($out, $js) { if ($out === '') return; @mkdir($out, 0777, true); file_put_contents("$out/$name.html", '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>.tv-ask-lb{--tv-canvas:#E4DCC5;--tv-card-a:#F6F1E4;--tv-card-b:#F6F1E4;--tv-ink:#2A1D14}body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:20px 16px 90px}@media(max-width:767px){.wrap{padding:20px 3px 90px}}</style><script src="file://' . $js . '/tv-time.js"></script><script src="file://' . $js . '/tv-ask.js"></script><script src="file://' . $js . '/tv-act.js"></script></head><body><div class="wrap">' . $html . '</div></body></html>'); };
$text = fn (string $h) => html_entity_decode(preg_replace('/\s+/', ' ', strip_tags(preg_replace(['~<(style|script)\b.*?</\1>~s', '~<(?:/p|/h2|/li|/b|/button|/legend|/summary|br)\b[^>]*>~'], ['', ' $0'], $h))), ENT_QUOTES | ENT_HTML5);
/** The steps' blocks in a page: [line, brief, start] each. */
$blocks = function (string $h): array { preg_match_all('~<section class="fs-one" data-fs-one data-line="(\d+)" data-brief="(\d+)" data-start="(\w+)"~', $h, $m, PREG_SET_ORDER); return array_map(fn ($x) => [(int) $x[1], (int) $x[2], $x[3]], $m); };
$box = function (string $h): string { $a = strpos($h, 'id="st-wait"'); if ($a === false) return ''; $b = strpos($h, '</script></div>', $a); return substr($h, $a, ($b === false ? 4000 : $b - $a)); };
$login = 900001;
$fresh0 = $fresh; $fresh = function () use ($fresh0, $pdo) { $fresh0(); $pdo->exec('DROP TABLE IF EXISTS support_brief_marks'); };   // his marks go with the sample tickets
/** A Tier IV ticket at Resolving whose one unfinished task is the CEO's brief to Jason: Pending for him. [ticket, brief task] */
$brief = function () use ($mk, $task, $ask, $Q, $S, $pdo) { $S::$follow = false; $id = $mk('Resolving', 4); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $S::$follow = true; $ask($id, $a, $Q); $S::derive($pdo, $id); return [$id, $a]; };

try {
    // ---- 1. one CEO brief waiting for him: his steps, from Review ---------------------------------------------------------------------------
    $fresh(); [$id, $a] = $brief(); $x = $R::founderAsks($pdo, $tk($id));
    $ok('1. the ticket waits for him (the set-up)', $waits($id) && $asks($id, $a), [$is($id), $x]);
    $h = $page($id, 'founder'); $t = $text($h); $bl = $blocks($h); $save('jason-review', $h);
    $ok('1. his login: one block, its question line and brief, opening at Review (no fragment needed)', count($bl) === 1 && $bl[0] === [(int) $x[0]['line'], $a, 'review'], $bl);
    $ok('1. the steps read Review, Decide, Done; Done is off until his answer is sent', preg_match('~data-fs-go="review".*?Review.*?data-fs-go="decide".*?Decide.*?data-fs-go="done" disabled[^>]*>.*?Done~s', $h) === 1, $box($h));
    $ok('1. Review: what the CEO asks, in its own words, and the kind of question', strpos($t, 'Approval, asked by the CEO in task #' . $a . ':') !== false && strpos($t, 'What the CEO asks Approve the draft as the Done-when asks?') !== false && strpos($t, 'Decision: nothing changes on the site yet') !== false, mb_substr($t, (int) mb_strpos($t, 'Approval, asked'), 900));
    $ql = $pdo->query('SELECT agent, at FROM support_thread WHERE id = ' . (int) $x[0]['line'])->fetch(PDO::FETCH_ASSOC);
    $ok('1. "Why it\'s yours" from the record: the brief, who wrote that line, when, and its number (22191)', strpos($t, 'Why it\'s yours: The CEO\'s brief, task #' . $a . ', asks for your answer: ' . $ql['agent'] . ' wrote that on ' . gmdate('n/j/y g:i A', (int) strtotime($ql['at'] . ' UTC')) . ' UTC (thread line #' . $x[0]['line'] . ').') !== false, mb_substr($t, (int) mb_strpos($t, 'Why it'), 300));
    $ok('1. Decide: nothing chosen; both choices; the undo line; Send greyed with its reason; Back to the review', !preg_match('~type="radio"[^>]*checked~', $box($h)) && strpos($t, 'Approve It stands as asked. The brief\'s task then runs with your answer now.') !== false && strpos($t, 'Change something Say what.') !== false
        && strpos($t, 'This can\'t be undone here yet. You can answer again until the work starts; your latest answer counts.') !== false && preg_match('~data-fs="send" aria-disabled="true" data-why="Choose Approve or Change something first\.">Send my answer~', $h) === 1 && strpos($t, 'Back to the review') !== false, $box($h));
    $ok('1. his words: Change something has its box, 1,500 at most, with spell check (R25)', preg_match('~<textarea id="fs' . $id . '-0-t" maxlength="1500" data-spell~', $h) === 1, $box($h));
    $ok('1. the old box and its Record ruling button are gone from his steps; Record ruling stays under Actions', strpos($box($h), 'data-st="ruling"') === false && strpos($box($h), 'This ticket waits for your answer.') === false && strpos($h, 'data-st="rlapply"') !== false, $box($h));
    $ok('1. his own line says "your", never a guessed pronoun (PM\'s design condition 1)', strpos($t, 'Waiting for you: your answer to the CEO\'s brief, task #' . $a) !== false && strpos($t, 'Waiting for you: his') === false, mb_substr($t, (int) mb_strpos($t, 'Waiting for'), 200));
    $ok('1. "Decision: nothing changes on the site yet" once in his steps (condition 3)', substr_count($text($box($h)), 'Decision: nothing changes on the site yet') === 1, $text($box($h)));
    $ok('1. staff still read "his answer" (the line is about Jason, not to him)', strpos($text($page($id, 'staff')), 'you: your') === false);
    $ok('1. no lateness line before the due date', strpos($t, 'days late') === false && strpos($t, 'You were asked ') !== false, mb_substr($t, 0, 600));
    $pdo->exec("UPDATE support_tickets SET due_at = DATE_SUB(UTC_DATE(), INTERVAL 6 DAY) WHERE id = $id"); $t6 = $text($page($id, 'founder'));
    $ok('1. late: "This ticket is 6 days late. You were asked <when>." once (22274)', substr_count($t6, 'This ticket is 6 days late. You were asked ') === 1, mb_substr($t6, (int) mb_strpos($t6, 'This ticket is'), 200));
    $pdo->exec("UPDATE support_tickets SET due_at = '2027-01-10 00:00:00' WHERE id = $id");

    // ---- 2. marks: his view only, no thread line, approve nothing; the page opens at Decide after Review ----------------------------------------
    $n0 = $nLines($id); $asJ(fn () => $S::markBrief($pdo, $id, (int) $x[0]['line'], 'review', $login));
    $h = $page($id, 'founder'); $save('jason-decide', $h); $bl = $blocks($h);
    $ok('2. after Review is marked, his page opens at Decide', $bl && $bl[0][2] === 'decide', $bl);
    $ok('2. a mark adds no thread line and approves nothing', $nLines($id) === $n0 && $waits($id) && $asks($id, $a), [$nLines($id), $n0, $is($id)]);
    $ok('2. another login\'s page never reads his marks', $blocks($page($id, 'staff')) === [], $blocks($page($id, 'staff')));
    $ok('2. a mark from any other login is refused', $try(fn () => $S::markBrief($pdo, $id, (int) $x[0]['line'], 'review', 5)) !== '');

    // ---- 3. the bodies the page sends are the server's own: Approve with no words, from his login only --------------------------------------
    $body = ['type' => 'ruling', 'mine' => 1, 'choice' => 'approve', 'text' => '', 'brief' => (string) $a];   // as founder_page.mjs reads it from the page
    $ok('3. the same body from another login approves nothing (#2481)', $try(fn () => $act($id, $body, 'Sample staff')) !== '' && $waits($id), [$is($id)]);
    $asRole('Project Manager'); $pm = $try(fn () => $act($id, $body, 'Project Manager')); $as('staff');
    $ok('3. … nor from the Project Manager', $pm !== '' && $waits($id), [$pm, $is($id)]);
    $r = $asJ(fn () => $act($id, $body, 'Jason'));
    $ok('3. from his login: recorded, quoting what it approves; the ticket leaves Pending; the brief\'s task runs', $r['ok'] && strpos($r['line'], 'Approve, as asked: "Approve the draft as the Done-when asks?') !== false && !$waits($id) && $k($a)['status'] !== 'No-go', [$r, $is($id), $k($a)['status']]);
    $ok('3. answered: no steps on his page now (the wait is over)', $blocks($page($id, 'founder')) === [], $box($page($id, 'founder')));

    // ---- 4. a Tier V question: Change something makes exactly one CEO task ------------------------------------------------------------------------
    $fresh(); $id = $tier5(); $h = $page($id, 'founder'); $t = $text($h); $bl = $blocks($h); $save('jason-tier5', $h);
    $ok('4. Tier V: one block, the question, "Why it\'s yours" names the escalation', count($bl) === 1 && $bl[0][1] === 0 && strpos($t, 'Founder ruling (Tier V), asked by') !== false && strpos($t, 'The question May a business post photos of its customers?') !== false && strpos($t, 'Why it\'s yours: This ticket is at Tier V, a Founder ruling:') !== false && strpos($t, 'Approve It stands as asked. Your ruling closes the question.') !== false, mb_substr($t, (int) mb_strpos($t, 'Founder ruling'), 900));
    $ok('4. no Ask again or Withdraw on the ticket\'s own question (it has no task to withdraw)', strpos($h, 'data-fs-q=') === false, $box($h));
    $chg = ['type' => 'ruling', 'mine' => 1, 'choice' => 'change', 'text' => '', 'brief' => '0'];
    $ok('4. Change with no words is refused, nothing recorded', $try(fn () => $asJ(fn () => $act($id, $chg, 'Jason'))) === 'Write what to change first. Nothing was recorded.' && $waits($id), $try(fn () => $asJ(fn () => $act($id, $chg, 'Jason'))));
    $ok('4. over 1,500 characters is refused', strpos($try(fn () => $asJ(fn () => $act($id, ['text' => str_repeat('a', 1501)] + $chg, 'Jason'))), 'over 1,500 characters') !== false);
    $r = $asJ(fn () => $act($id, ['text' => 'Only photos the customer agreed to, in writing.'] + $chg, 'Jason'));
    $ok('4. Change with words: sent, and exactly one CEO task with his words named', $r['ok'] && $r['say'] === 'Your changes are sent. The CEO revises the brief, and it comes back to you as a new question.' && $revs($id) === 1, [$r, $revs($id)]);

    // ---- 5. two things asked at once ------------------------------------------------------------------------------------------------------
    $fresh(); [$id, $a, $b] = $five(); $S::derive($pdo, $id); $h = $page($id, 'founder'); $t = $text($h); $bl = $blocks($h); $save('jason-two', $h);
    $ok('5. two asks: two blocks, each its own brief, and the line that says so', count($bl) === 2 && $bl[0][1] === $a && $bl[1][1] === $b && strpos($t, 'This ticket asks you 2 things. Each has its own answer; nothing is approved until you answer it here.') !== false, [$bl, $is($id)]);
    $ok('5. … each with its own choice names (one press answers one)', preg_match_all('~name="fs' . $id . '-(\d)-c" value="approve"~', $h, $mm) === 2 && $mm[1] === ['0', '1'], $mm);

    // ---- 6. the staff view and the question's own fold (move 21931 (1)) ------------------------------------------------------------------------
    $fresh(); [$id, $a] = $brief();
    $hs = $page($id, 'staff'); $ts = $text($hs); $save('staff', $hs);
    $ok('6. staff: no steps; the box says only Jason answers, signed in as himself', $blocks($hs) === [] && strpos($ts, 'This ticket waits for Jason\'s answer.') !== false && strpos($ts, 'Only Jason can answer, with Record ruling on his own login.') !== false, mb_substr($ts, (int) mb_strpos($ts, 'This ticket waits'), 600));
    $why = 'Only Jason withdraws a question asked of him, or asks it again, on this page; the CEO and the Project Manager do it through their own tasks.';
    $ok('6. staff: Ask again and Withdraw are inside the question, greyed with the reason (R23)', preg_match('~data-fs="again"[^>]*aria-disabled="true" data-why="' . preg_quote($why, '~') . '"~', $hs) === 1 && preg_match('~data-fs="withdraw"[^>]*aria-disabled="true" data-why="' . preg_quote($why, '~') . '"~', $hs) === 1 && strpos($ts, 'This question: Ask again or Withdraw it') !== false, $box($hs));
    $hp = $page($id, 'founder'); $save('pm', $hp);   // #2583: on the page, Jason's own login is the one that may (the file keeps its name for the browser half)
    $ok('6. Jason: Withdraw is open; Ask again is greyed, since he hasn\'t answered yet', preg_match('~data-fs="withdraw" data-task="' . $a . '">~', $hp) === 1 && preg_match('~data-fs="again"[^>]*aria-disabled="true" data-why="Jason hasn&#039;t answered this yet~', $hp) === 1, $box($hp));
    $asRole('general'); $w1 = $R::founderActorWhy(); $asRole('manager'); $w2 = $R::founderActorWhy(); $asRole('admin'); $w3 = $R::founderActorWhy(); $as('founder'); $w4 = $R::founderActorWhy(); $as('staff');
    $asRole('manager'); $mw = $R::mayWithdrawBrief($pdo, $k($a)); $as('staff');
    $ok('6. the one check: staff logins (general, manager, admin) refused; Jason allowed; withdraw reads the same', $w1 . '.' === $why && $w2 === $w1 && $w3 === $w1 && $w4 === '' && $mw === $w1, [$w1, $w2, $w3, $w4, $mw]);
    $api = (string) file_get_contents(dirname($app) . '/website/api/support.php');
    $ok('6. the api\'s door asks it before an Ask again (a question to Jason on a CEO task)', preg_match("~=== 'question'.*?isCeo.*?asksFounder.*?SupportRun::founderActorWhy\(\)\) !== ''\) Response::error~s", $api) === 1);
    $as('founder'); $r = $act($id, ['type' => 'task_withdraw', 'task_id' => $a, 'reason' => 'Asked twice'], 'Jason'); $as('staff');
    $ok('6. Withdraw the question, by Jason through the one applier: done, with Undo on its line', $r['ok'] && $k($a)['status'] === 'Withdrawn', [$r, $k($a)['status']]);

    // ---- 7. answered but not started: Ask again offered to those who may; his page shows no steps until he is asked again -----------------------
    $fresh(); [$id, $a] = $brief(); $asJ(fn () => $act($id, ['type' => 'ruling', 'mine' => 1, 'choice' => 'approve', 'text' => '', 'brief' => (string) $a], 'Jason'));
    $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '' WHERE id = $a");
    $ok('7. (the set-up) answered, its task not started', (bool) array_filter($R::founderAsks($pdo, $tk($id)), fn ($y) => $y['id'] === $a && $y['had']), $R::founderAsks($pdo, $tk($id)));
    $ask($id, $a, 'Decision (nothing changes on the site yet): approve the revised draft?', 'Jason', 'CEO'); $S::derive($pdo, $id); $h = $page($id, 'founder'); $bl = $blocks($h);
    $ok('7. asked again: his steps are back, from Review, on the new question line', count($bl) === 1 && $bl[0][1] === $a && $bl[0][2] === 'review' && strpos($text($h), 'Approve the revised draft?') !== false, [$bl, $is($id)]);
} catch (Throwable $x) { $ok('the test ran to its end', false, get_class($x) . ': ' . $x->getMessage() . ' at ' . basename($x->getFile()) . ':' . $x->getLine()); }
finally { if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf); }
echo $fails ? "$fails of $n FAILED\n" : "all $n passed (support-founder-page-test, server half)\n"; exit($fails ? 1 : 0);
