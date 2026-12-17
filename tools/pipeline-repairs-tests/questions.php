<?php
// tools/pipeline-repairs-tests/questions.php — #1136, item 1 (handoffs/pipeline-map-2026-12-11.md S6, orders 8 and 9; CLAUDE.md R20;
// Jason, 2026-12-11, #1136 move 7899) on a real MariaDB: a planning step's question is answered at once: by code where the answer is
// set (a mockup step's "changes no page" with no page path in the ticket's words: the PM's notpage, Undo by "page"; the R5 link
// question: "already set", #628 move 1990 (3)); else by the role with authority at the ticket's tier (an approve call in answer mode);
// a Tier 5 ticket's question, or an answer of "tier 5", is the Founder's Decision Brief. An answered question holds no next call.
//   php tools/pipeline-repairs-tests/questions.php <root>/app     (it resets lv_main; MariaDB, DB_USERNAME/DB_PASSWORD)
require __DIR__ . '/_bench.php';
$answered = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NOT NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$qid = fn (int $id, string $like) => (int) $pdo->query("SELECT id FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND body LIKE " . $pdo->quote($like) . " ORDER BY id DESC LIMIT 1")->fetchColumn();
$r5 = 'Which Launch Checklist item, live harm or revenue/money goal does parking blocked tickets and planning 2-3 in parallel tick (R5)? Nothing set names one; the PM (8) answers, otherwise it is logged, not built.';

// ---- the families, on real questions (releases/queue-moves.json, 2026-12-11)
$t('family: the R5 link question alone is code\'s', TaskCall::questionFamily($r5, 'scope') === 'r5' && TaskCall::questionFamily('Which Launch Checklist item (or live harm) does #838/#988 tick (R5)? Not stated on the ticket nor in decisions/; the Tier 4 executive owning system health/alarms decides.', 'scope') === 'r5');
$t('… with a second question beside it, the role\'s (code answers only what is set)', TaskCall::questionFamily('Which Launch Checklist item (R5) does #894 tick, or is it logged, not built? Also, #894\'s stall asks for a 1280/390 mockup, but no decision names a page change for an alarm fix: the Project Manager decides whether to waive design (design 894 notpage).', 'scope') === 'role'
    && TaskCall::questionFamily('Which Launch Checklist item, if any, does W9 (Landmarks and places on demand) tick, and what exactly is the alarm on #841 (which check failed)?', 'scope') === 'role'
    && TaskCall::questionFamily('Two gaps. (1) Which Launch Checklist item or live harm does the Like checks alarm serve (R5)? (2) The ticket says it needs a 1280/390 mockup.', 'scope') === 'role');
$np = 'Design: #798\'s Done when is a markdown report in site-audit/results plus a fold/archive/keep line per flagged page; it changes no page a person sees and adds no screen, so there is nothing to draw; the Project Manager decides (queue.py design 798 notpage --note …)';
$t('family: a mockup step\'s "changes no page" is the no-page rule\'s; the same words from a scope step are the role\'s', TaskCall::questionFamily($np, 'mockup') === 'nopage' && TaskCall::questionFamily($np, 'scope') === 'role'
    && TaskCall::questionFamily('Design: no page changes. Done when is the Privacy & 0066 Guard (25) check; the Project Manager decides (queue.py design 967 notpage --note …)', 'mockup') === 'nopage');
$t('… a mockup step that can\'t settle what to draw, and any other question, are the role\'s', TaskCall::questionFamily('Design: the Done when names two layouts; which one is drawn? the Project Manager decides (queue.py design 5 notpage --note …)', 'mockup') === 'role' && TaskCall::questionFamily('CFO to confirm: is the cover counted once across all owners or per owner?', 'collect') === 'role');
$t('the R5 answer quotes the ruling and names its source', str_contains(TaskCall::R5_SET, '#628 move 1990 (3)') && str_contains(TaskCall::R5_SET, '"Agents process any ticket under their role and responsibility; no queue filter (launch-only or otherwise) limits what they take."'));

// ---- (b) the R5 link question: answered by code, the next scope call the same day
$add(84, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$sent = []; $as = $call(84, 'scope', '84-261211100000'); $ask(84, $as, $r5); $out(84, $as, '84-261211100000', 'asked', 'Which Launch Checklist item');
$t('R5: answered at once by code, "already set" with its source; only that question is closed', $answered(84, 'Which Launch Checklist%') === 1 && $rec(84, 'Question #% answered by code (the ADR manager%already set: Jason\'s ruling of 2026-12-10, #628 move 1990 (3)%') === 1);
$t('… no failure, no help request, no answer call, nothing for the Founder', $inc(84) === 0 && $openQ(84, 'Help request%') === 0 && !in_array('approve', $kindsSent(84), true) && $rec(84, 'Approval asked of the Founder%') === 0);
$t('… the question no longer holds the gate: the next scope call started the same day', TaskCall::state($pdo, 84)['asked'] === 0 && $kindsSent(84) === ['scope'] && $cur(84) !== '', $kindsSent(84));
$t('… and its brief carries the answer, so it is not asked again', str_contains($lastBrief(84), 'Answered on this ticket already (build on it; never ask it again): Question #') && str_contains($lastBrief(84), 'move 1990 (3)'));
// asked again all the same: code doesn't answer the same thing twice (never a loop); the role with authority does, and no third scope call that day
sleep(1); $c2 = $cur(84); $as2 = $sess(84); $ask(84, $as2, 'Which Launch Checklist item does it tick (R5)?'); $out(84, $as2, $c2, 'asked', 'R5 again');
$t('R5 asked again on the same ticket: not answered by code twice; it goes to its tier\'s role (an answer call)', $rec(84, 'Question #% answered by code%') === 1 && $kindsSent(84) === ['scope', 'approve'] && $rec(84, 'Question #% goes to the Project Manager (8)%(Tier 2)%') === 1, $kindsSent(84));

// ---- (c) the role with authority answers: Tiers 1-2 the Project Manager
$add(86, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$sent = []; $as = $call(86, 'scope', '86-261211100000'); $ask(86, $as, 'Which response time counts at 10,000 rows? Not set in decisions/0145; who decides it?'); $out(86, $as, '86-261211100000', 'asked', 'response time');
$q86 = $qid(86, 'Which response time%'); $ac = $cur(86); $aas = $sess(86);
$t('a Tier 2 ticket\'s question: an approve call in answer mode, as the Project Manager', $kindsSent(86) === ['approve'] && $rec(86, 'Called a task session (approve, call ' . $ac . ')% as the Project Manager (8)%, Tier 2, to answer question #' . $q86 . ' (asked by its scope call)%') === 1 && TaskCall::answerOf($pdo, 86, $ac) === $q86, $kindsSent(86));
$b = $lastBrief(86);
$t('… its brief: the question, the ADR manager\'s check, the answer within the role\'s authority, tier 5 only for a Founder ruling', str_contains($b, '3a. The question (what this answer call is for)') && str_contains($b, 'Which response time counts at 10,000 rows?') && str_contains($b, 'Tier 2 answer: <the answer, with its citations>') && str_contains($b, 'answer: tier 5 — ') && str_contains($b, '#1136 move 7899') && !str_contains($b, '3a. The review'));
$t('… while it runs the question is open and holds the next scope call; nothing went to the Founder', $openQ(86, 'Which response time%') === 1 && str_contains(TaskCall::decide(TaskCall::state($pdo, 86), true, 'session', 'scope'), 'open question') && $rec(86, 'Approval asked of the Founder%') === 0);
QueueDispatch::record($pdo, 86, $aas, 'decision', 'the Project Manager (8) (Tiers 1-2 are the Project Manager\'s, CLAUDE.md R20) Tier 2 answer: already set: decisions/0145 §3 gives 2 seconds for an admin list; use it.', 'task call');
$t('its answer record closes the question and is said on the ticket', $answered(86, 'Which response time%') === 1 && $rec(86, 'Question #' . $q86 . ' answered by the Project Manager (8)%(Tier 2), within its authority: already set: decisions/0145 §3%') === 1);
$sent = []; sleep(1); $out(86, $aas, $ac, 'done', 'RESULT: pass — answered');
$t('when the answer call ends: no failure, and the next scope call starts (once more that day)', $inc(86) === 0 && $openQ(86, 'Help request%') === 0 && $kindsSent(86) === ['scope'] && str_contains($lastBrief(86), 'decisions/0145 §3'), $kindsSent(86));
// that scope call asks again the same day: the answer comes, but no third scope call that day (one more call, never a loop)
$c3 = $cur(86); $as3 = $sess(86); $ask(86, $as3, 'And at 100,000 rows: which time counts?'); $sent = []; sleep(1); $out(86, $as3, $c3, 'asked', 'again');
$a2 = $sess(86); $c4 = $cur(86);
QueueDispatch::record($pdo, 86, $a2, 'decision', 'the Project Manager (8) (Tiers 1-2 are the Project Manager\'s, CLAUDE.md R20) Tier 2 answer: the same 2 seconds.', 'task call'); sleep(1); $out(86, $a2, $c4, 'done', 'RESULT: pass — answered');
$t('a second question the same day is answered too, but a third scope call waits for the day\'s cap', $kindsSent(86) === ['approve'] && $openQ(86, 'And at 100,000%') === 0 && $sess(86) === '', [$kindsSent(86), $sess(86)]);

// ---- Tier 3: the lane manager (as the approve call's reviewer)
$add(87, ['stage' => 'building', 'tier' => 3]);
$sent = []; $as = $call(87, 'collect', '87-261211100000'); $ask(87, $as, 'It touches no site file: its fix is in tools/ only. Who routes it?'); $out(87, $as, '87-261211100000', 'asked', 'no site file');
$t('a Tier 3 ticket\'s collect question at Building: an answer call as its lane manager, Tier 3', $kindsSent(87) === ['approve'] && $rec(87, 'Called a task session (approve, call %lane manager%, Tier 3, to answer question #%(asked by its collect call)%') === 1, [$kindsSent(87), $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = 87 ORDER BY id DESC LIMIT 1")->fetchColumn()]);
// the answer call ends with no answer recorded: the existing failure path (an incident and the PM's help request), never a silent hold
$ac = $cur(87); $aas = $sess(87); $out(87, $aas, $ac, 'done', 'RESULT: pass — looked');
$t('an answer call that recorded no answer is failed on its evidence: an incident and a help request', $inc(87) === 1 && $openQ(87, 'Help request: task call ' . $ac . '%') === 1 && $rec(87, '%no answer recorded%') >= 1);

// ---- "tier 5" from the answering role: the Founder's Decision Brief, the only question that reaches him
$add(88, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$sent = []; $as = $call(88, 'scope', '88-261211100000'); $ask(88, $as, 'Jason must set the date the search lock lifts (decisions/0181 §4: "Lifting it is Jason\'s call alone"); it is not recorded.'); $out(88, $as, '88-261211100000', 'asked', 'the date');
$ac = $cur(88); $aas = $sess(88);
$t('a question that names the Founder on a Tier 2 ticket still goes to its tier\'s role first, not to him', $kindsSent(88) === ['approve'] && $rec(88, 'Approval asked of the Founder%') === 0);
QueueDispatch::record($pdo, 88, $aas, 'decision', 'the Project Manager (8) (Tiers 1-2 are the Project Manager\'s, CLAUDE.md R20) Tier 2 answer: tier 5 — decisions/0181 §4 keeps the lock-lift date the Founder\'s alone and no decision sets it.', 'task call');
$b88 = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE ticket = 'resolution' AND parent_id = 88")->fetchColumn();
$t('its answer "tier 5": the ticket is Tier 5, the Founder is asked with a Decision Brief, the question stays open for him', (int) $pdo->query('SELECT tier FROM control_gauge_tasks WHERE id = 88')->fetchColumn() === 5 && $rec(88, 'Approval asked of the Founder (a Decision Brief) (Tier 5): its open question needs a Founder ruling%') === 1 && $b88 === 1 && $openQ(88, 'Jason must set the date%') === 1 && $rec(88, 'Question #% goes to the Founder (Tier 5)%') === 1, $b88);
$sent = []; $out(88, $aas, $ac, 'done', 'RESULT: pass — tier 5');
$t('… the call ends clean, and no scope call starts while the Founder\'s question is open (a Tier 5 hold)', $inc(88) === 0 && !in_array('scope', $kindsSent(88), true));

// ---- a Tier 5 ticket's question: the brief at once, never a code answer or a role's
$add(589, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 5]);
$sent = []; $as = $call(589, 'scope', '589-261211100000'); $ask(589, $as, 'Which is right for Order #12, the invoice $1,111.14 or the lines $809.10? Neither is set in decisions/.'); $out(589, $as, '589-261211100000', 'asked', 'order 12');
$t('a Tier 5 ticket\'s question: the Founder\'s Decision Brief, no answer call, no code answer', $kindsSent(589) === [] && $rec(589, 'Question #% goes to the Founder: the ticket is Tier 5%') === 1 && $rec(589, 'Approval asked of the Founder%its scope step asks what only a Founder ruling settles%') === 1 && $rec(589, 'Question #% answered%') === 0 && $openQ(589, 'Which is right for Order #12%') === 1
    && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE ticket = 'resolution' AND parent_id = 589")->fetchColumn() === 1);
QueueDispatch::sweep($pdo); TaskCall::answerOpen($pdo, 589);
$t('… routed once: the sweep adds nothing', $rec(589, 'Question #% goes to the Founder%') === 1 && $rec(589, 'Approval asked of the Founder%its scope step asks%') === 1);

// ---- (a) "changes no page": the Project Manager's notpage by code, only when the words name no page path
$add(798, ['stage' => 'planning', 'what' => 'Audit: a report of the flagged screens', 'in_scope' => 'app/lib/Audit.php', 'done_when' => 'a markdown report in site-audit/results']);
$t('before: no page path in its words', DesignGate::paths(DesignGate::words(GaugeTasks::task($pdo, 798))) === [] && DesignGate::noPageWhy($pdo, GaugeTasks::task($pdo, 798)) === '');
$sent = []; $as = $call(798, 'mockup', '798-261211100000'); $ask(798, $as, $np); $out(798, $as, '798-261211100000', 'asked', 'no page');
$n798 = $pdo->query("SELECT role, who, note FROM control_design_reviews WHERE task_id = 798 AND kind = 'notpage'")->fetchAll(PDO::FETCH_ASSOC);
$t('a mockup call ends on "no page", no page path: notpage recorded as the Project Manager\'s, with the designer\'s reason and its Undo', count($n798) === 1 && $n798[0]['role'] === DesignGate::PM && $n798[0]['who'] === 'system · Project Manager' && str_contains((string) $n798[0]['note'], 'it changes no page a person sees') && str_contains((string) $n798[0]['note'], 'Undo: queue.py design 798 page'), $n798);
$t('… the question is closed and said on the ticket with its source; no failure, no answer call', $answered(798, 'Design: #798%') === 1 && $rec(798, 'Question #% answered by code, as the Project Manager\'s (decisions/0180\'s note of 2026-12-03%order 8)%') === 1 && $inc(798) === 0 && !in_array('approve', $kindsSent(798), true) && !in_array('mockup', $kindsSent(798), true));
$t('… the design gate no longer holds it', DesignGate::state($pdo, GaugeTasks::task($pdo, 798))['page'] === false && DesignGate::missing($pdo, GaugeTasks::task($pdo, 798)) === []);
DesignGate::record($pdo, 798, 'page', '', 'Design reviewer (session_01XYZ)', '', 'It does change the audit page.');
$t('its way back: the "page" record undoes it, and code never writes over that say', DesignGate::state($pdo, GaugeTasks::task($pdo, 798))['page'] === true && str_contains(DesignGate::noPageWhy($pdo, GaugeTasks::task($pdo, 798)), 'recorded as changing a page') && str_contains(DesignGate::noPageByRule($pdo, 798, $np), 'recorded as changing a page'));
// the words name a page path: not code's; its tier's role answers
$add(799, ['stage' => 'planning', 'what' => 'Thresholds page: fix the row at /admin/config/thresholds', 'in_scope' => 'app/admin/sections.php', 'tier' => 2]);
$sent = []; $as = $call(799, 'mockup', '799-261211100000'); $ask(799, $as, 'Design: it changes no page a person sees, nothing to draw; the Project Manager decides (queue.py design 799 notpage --note …)'); $out(799, $as, '799-261211100000', 'asked', 'no page');
$t('a page path in its words: no notpage by code; the question goes to its tier\'s role', (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = 799 AND kind = 'notpage'")->fetchColumn() === 0 && $kindsSent(799) === ['approve'] && $openQ(799, 'Design: it changes no page%') === 1 && str_contains(DesignGate::noPageWhy($pdo, GaugeTasks::task($pdo, 799)), '/admin/config/thresholds'), $kindsSent(799));
// a mockup call that can't settle what to draw (not a no-page question): the role's
$add(797, ['stage' => 'planning', 'what' => 'Audit: a report of the flagged screens', 'in_scope' => 'app/lib/Audit.php', 'tier' => 2]);
$sent = []; $as = $call(797, 'mockup', '797-261211100000'); $ask(797, $as, 'Design: the Done when names two layouts; which one is drawn? the Project Manager decides (queue.py design 797 notpage --note …)'); $out(797, $as, '797-261211100000', 'asked', 'which');
$t('a mockup step\'s other question is never read as "no page"', (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = 797 AND kind = 'notpage'")->fetchColumn() === 0 && $kindsSent(797) === ['approve']);

// ---- the sweep: a question still open (asked before this was built) is answered on the existing tick
$sent = [];   // every record is an event, and every event runs the sweep: the records below already carry it
$add(90, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$as = $call(90, 'scope', '90-261210100000'); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 90");
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (90, UTC_TIMESTAMP() - INTERVAL 1 DAY, ?, 'task call', 'question', ?)")->execute([$as, $r5]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (90, UTC_TIMESTAMP() - INTERVAL 1 DAY, ?, 'task call', 'outcome', 'Task call 90-261210100000: asked · x')")->execute([$as]);
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE task_id = 90");
$add(91, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
$as91 = $call(91, 'scope', '91-261210100000'); $pdo->exec("UPDATE control_gauge_tasks SET session = 'Builder (session_01HOLD)' WHERE id = 91");
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (91, UTC_TIMESTAMP(), ?, 'task call', 'question', ?)")->execute([$as91, $r5]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (91, UTC_TIMESTAMP(), ?, 'task call', 'outcome', 'Task call 91-261210100000: asked · x')")->execute([$as91]);
$add(92, ['stage' => 'building']); $as92 = $call(92, 'apply', '92-261211100000'); $pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 92");
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (92, UTC_TIMESTAMP(), ?, 'task call', 'question', 'The draft is wrong: which?')")->execute([$as92]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (92, UTC_TIMESTAMP(), ?, 'task call', 'outcome', 'Task call 92-261211100000: failed · x')")->execute([$as92]);
QueueDispatch::sweep($pdo);
$t('the sweep answers a question left open: the R5 answer by code, and the next scope call (a new day)', $answered(90, 'Which Launch Checklist%') === 1 && $kindsSent(90) === ['scope'] && $rec(90, 'Question #% answered by code (the ADR manager%') === 1, $kindsSent(90));
$t('… a ticket a session holds is left until it is free; an apply call\'s question is not a planning step\'s', $openQ(91, 'Which Launch Checklist%') === 1 && $rec(91, 'Question #%') === 0 && $rec(92, 'Question #%') === 0 && $kindsSent(92) === []);

// ---- an answer call on a ticket with an open help request (#1136 held it; #2067 r2e-d: never)
$add(93, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
QueueDispatch::record($pdo, 93, $pm, 'question', 'Help request: task call 93-0 ended (failed) and is not retried (decisions/0182 §2.4).', 'project-manager');
$as = $call(93, 'scope', '93-261211100000'); $ask(93, $as, 'Which table holds it? Not set.'); $sent = []; $out(93, $as, '93-261211100000', 'asked', 'table');
QueueDispatch::sweep($pdo); TaskCall::answerOpen($pdo, 93);
// #2067 r2e-d: a help request no longer holds an answer call (the answer call only answers its question; #43 and #1159 sat unrouted
// behind one, "waiting on the Project Manager's help request", every sweep): it starts at once and the help request stays open for its session
$t('an open help request never holds an answer call: the sweep starts it at once, the help request stays open', $kindsSent(93) === ['approve'] && $rec(93, 'Question #%: answer call not started%') === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 93 AND body LIKE 'Help request%' AND answered_at IS NULL")->fetchColumn() === 1, $kindsSent(93));

// ---- question rounds: after Thresholds design_rounds_max answered rounds, one help request instead of another answer call
$add(94, ['stage' => 'planning', 'goal' => '', 'done_when' => '', 'tier' => 2]);
for ($i = 1; $i <= TaskCall::DESIGN_ROUNDS; $i++) QueueDispatch::record($pdo, 94, $pm, 'decision', 'Question #' . (9000 + $i) . ' answered by the Project Manager (8) (Tier 2), within its authority: x', 'project-manager');
$as = $call(94, 'scope', '94-261211100000'); $ask(94, $as, 'And which column? Not set.'); $sent = []; $out(94, $as, '94-261211100000', 'asked', 'column');
QueueDispatch::sweep($pdo);
$t('after that many answered rounds the next question is one help request, not another call (never a loop)', $kindsSent(94) === [] && $openQ(94, 'Help request: question rounds:%') === 1 && $rec(94, 'Question #% goes to the escalation flow\'s help request%') === 1);

// ---- words stay true
$sb = TaskCall::briefFrom(['id' => 84, 'what' => 'x', 'goal' => '', 'done_when' => ''], 'scope', null, [], '84-1', TaskCall::AS_PREFIX . '84-1)', "a goal\n");
$t('the briefs and the wait no longer say "the role it names answers it"', !str_contains($sb, 'the role it names answers it') && str_contains($sb, 'answered by code where the answer is set, else by the role with authority at its tier') && !str_contains(TaskCall::decide(['asked' => 1], true, 'session', 'scope'), 'the role it names'));
$t('a review\'s approve brief is unchanged by answer mode', str_contains(TaskCall::briefFrom(['id' => 1, 'what' => 'x'], 'approve', null, [], '1-1', TaskCall::AS_PREFIX . '1-1)', "3\nthe IT manager\nTier 3: x"), '3a. The review (what this approve call is for)'));
$t('parseReply reads an answer and refuses a review', TaskCall::parseReply('the CFO Tier 4 answer: per owner, as now.') === ['the CFO', 4, 'per owner, as now.'] && TaskCall::parseReply('the CFO Tier 4 review: pass — fine') === null);

echo "\nquestions: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
