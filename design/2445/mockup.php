<?php
// #2445, design gate mockup: the real support ticket page (app/admin/support-ticket-console.php) with the proposed words and controls, SAMPLE DATA ONLY.
// Works on its own copy of the app: it changes that copy's page, engine labels and pause file. Never point it at the live mirror.
//   MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=t_design2445" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv php mockup.php <COPY of the site>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/'); $dsn = getenv('MYSQL_TEST_DSN') ?: '';
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '' || strpos($dsn, 't_design2445') === false) { fwrite(STDERR, "usage: MYSQL_TEST_DSN=…dbname=t_design2445 php mockup.php <copy>/app <out dir>\n"); exit(2); }
if (strpos((string) realpath($app), 'traverse-3way-sync') !== false) { fwrite(STDERR, "that is the live mirror: give a copy\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require __DIR__ . '/words.php';

// who is looking: 'staff' (no authority over the brief) or 'founder' (Jason on his own login): the real Access, given a sample staff row instead of a session
function mk_as(string $level): void
{
    foreach (['loaded' => true, 'staff' => ['status' => 'active', 'level' => $level, 'department' => 'svc', 'email' => '', 'role' => $level]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); }
}

/** The CEO's briefs to Jason still unfinished on these tasks (stands in for the plan's C2). */
function mk_briefs(array $tasks): array { return array_values(array_filter($tasks, fn ($k) => (string) $k['status'] === 'No-go' && (string) $k['agent'] === 'CEO' && strpos((string) $k['next_step'], 'Question to Jason') === 0)); }
/** The proposed "Waiting on" box, or the Closed note, above the request. */
function mk_box(array $t, string $wait, array $briefs, callable $e, callable $off): string
{
    $me = Access::isFounder(); $b = $briefs[0] ?? null; $tid = (int) ($b['id'] ?? 0);
    $rule = '<button class="st-b' . ($me ? ' fill' : '') . '" type="button" data-st="ruling">Record ruling</button>';
    if ((string) $t['status'] === 'Pending' && (string) $t['pending_kind'] === 'founder')
        return '<div class="st-waitl" id="st-wait"><p><b>' . $e($wait) . '</b></p><p id="st-way">' . $e(fw_way($me, $tid)) . '</p><p id="st-close7">' . $e(close7_wait()) . '</p>' . ($me ? '<div class="row">' . $rule . '</div>' : '') . '</div>';
    if ((string) $t['status'] === 'Closed' && $b) {
        $n = close7_note($b, $me);
        return '<div class="st-waitl" id="st-closed7">' . implode('', array_map(fn ($x, $i) => '<p>' . ($i ? '' : '<b>') . $e($x) . ($i ? '' : '</b>') . '</p>', $n, array_keys($n)))
            . '<div class="row"><button class="st-b' . ($me ? '' : ' fill') . '" type="button" data-st="reopen">Reopen</button>' . $rule . '</div></div>';
    }
    return $wait !== '' ? '<p class="st-waitl" id="st-wait">' . $e($wait) . '</p>' : '';
}

$patch = function (string $f, array $subs) use ($app) {
    $src = (string) file_get_contents($app . $f);
    foreach ($subs as [$was, $now]) { if (substr_count($src, $was) !== 1) { fwrite(STDERR, "$f: the live code has changed (or this copy is used already): $was\n"); exit(1); } $src = str_replace($was, $now, $src); }
    file_put_contents($app . $f, $src);
};
$patch('/lib/SupportQueue.php', [
    ["'date' => 'Scheduled date'];\n    public const TASK_STATUSES", "'date' => 'Scheduled date', 'founder' => 'Requester reply (Jason)'];\n    public const TASK_STATUSES"],
]);
$patch('/admin/support-ticket-console.php', [
    // the status in full: the phone's chip wraps, the control is wide enough
    [".st-mh .chip{max-width:9rem;overflow:hidden;text-overflow:ellipsis}", ".st-mh .chip{max-width:9.5rem;white-space:normal;text-align:center;border-radius:.7rem;line-height:1.25;padding:.15rem .55rem}"],
    ["padding:.3rem .5rem;max-width:16rem;min-height:34px}", "padding:.3rem .5rem;max-width:21rem;min-height:34px}.st-dd select[disabled]{opacity:.6;cursor:not-allowed}.st-waitl>p{margin:.15rem 0}.st-waitl .row{display:flex;gap:.5rem;margin:.5rem 0 .15rem;flex-wrap:wrap}.st-ynote{margin:.4rem 0 0;font-size:.8rem;color:var(--st-meta)}.st-rl .st-ynote{margin:0 0 .5rem;font-size:.86rem;color:var(--st-ink)}.st-rl [hidden]{display:none}.st .run-m{display:none}"],
    ["'@media (max-width:767px){.st-waitl{order:1;margin:0 3px}}'", "'@media (max-width:767px){.st-waitl{order:1;margin:0 3px}.st .run-m{display:inline-flex}.st-waitl .st-b{min-height:44px}}'"],
    // the Status control and the phone's Change status, greyed with the way on
    ["<select id=\"st-status\" data-st=\"status\"' . (\$moves ? '' : \$off('No status change is open from ' . \$stat))", "<select id=\"st-status\" data-st=\"status\"' . (\$moves ? '' : \$off(\$noMove))"],
    ["data-st=\"mvopen\"' . (\$moves ? '' : \$off('No status change is open from ' . \$stat))", "data-st=\"mvopen\"' . (\$moves ? '' : \$off(\$noMove))"],
    ["    \$moves = SupportQueue::moves(\$t);\n", "    \$moves = SupportQueue::moves(\$t); \$fw = mk_briefs(\$tasks); \$fwOn = (string) \$t['pending_kind'] === 'founder' && (string) \$t['status'] === 'Pending'; if (\$fwOn) \$moves = [];\n    \$noMove = \$fwOn ? fw_done_why((int) (\$fw[0]['id'] ?? 0)) : 'No status change is open from ' . \$stat;\n"],
    ["(\$wait !== '' ? '<p class=\"st-waitl\" id=\"st-wait\">' . \$e(\$wait) . '</p>' : '')", "mk_box(\$t, \$wait, \$fw, \$e, \$off)"],
    // no move to choose from, so no "(now)": the control fits beside Priority at 1280; Details says what it waits on once
    ["'<option value=\"\">' . \$e(\$stat) . ' (now)</option>'", "'<option value=\"\">' . \$e(\$stat) . (\$fwOn ? '' : ' (now)') . '</option>'"],
    ["((string) \$t['pending_detail'] !== '' ? '<br><small>'", "((string) \$t['pending_detail'] !== '' && !\$fwOn ? '<br><small>'"],
    // Pending's kinds a person can choose: never this one
    ["array_keys(SupportQueue::PENDING), SupportQueue::PENDING)) . '</select></div>'", "array_keys(array_diff_key(SupportQueue::PENDING, ['founder' => 1])), array_diff_key(SupportQueue::PENDING, ['founder' => 1]))) . '</select></div>'"],
    // Run on the brief: greyed with its reason; on the phone, where the Agent column is hidden, Run is in the task's fold
    ["\$run = (string) \$k['status'] === 'No-go' ? '<button class=\"st-b\" type=\"button\" data-st=\"trun\" data-tid=\"' . (int) \$k['id'] . '\" title=\"Run this task again\"", "\$noRun = mk_briefs([\$k]) && !Access::isFounder() ? fw_run_why() : ''; \$runB = fn (string \$c, string \$s = '') => '<button class=\"st-b' . \$c . '\" type=\"button\" data-st=\"trun\" data-tid=\"' . (int) \$k['id'] . '\"' . (\$noRun !== '' ? \$off(\$noRun) : ' title=\"Run this task again\"') . \$s . '>Run</button>';\n        \$run = (string) \$k['status'] === 'No-go' ? \$runB('', ' style=\"padding:.1rem .6rem;min-height:26px\"') : ''; \$was = (string) \$k['status'] === 'No-go' ? '<button class=\"st-b\" type=\"button\" data-st=\"trun\" data-tid=\"' . (int) \$k['id'] . '\" title=\"Run this task again\""],
    ["'<div class=\"row\"><button class=\"st-b\" type=\"button\" data-st=\"twd\"", "'<div class=\"row\">' . ((string) \$k['status'] === 'No-go' ? \$runB(' run-m') : '') . '<button class=\"st-b\" type=\"button\" data-st=\"twd\""],
    [">Withdraw task</button></div>' : '')", ">Withdraw task</button></div>' . (\$noRun !== '' ? '<p class=\"st-ynote\">Run is greyed: ' . \$e(lcfirst(\$noRun)) . '.</p>' : '') : '')"],
    // Record ruling: its note, and on Jason's own login whose words they are, with what the system knows filled in
    ["aria-label=\"Record a ruling\"><label for=\"rl-text\">Their words, quoted exactly</label>", "aria-label=\"Record a ruling\">' . (\$fw ? '<p class=\"st-ynote\" id=\"rl-note\" aria-live=\"polite\">' . \$e(fw_form_note(Access::isFounder() ? 'own' : 'relay', (string) \$t['status'] === 'Closed')) . '</p>' : '')\n        . (\$fw && Access::isFounder() ? '<label for=\"rl-whose\">Whose words are these?</label><select id=\"rl-whose\"><option value=\"own\">Mine: this is my answer</option><option value=\"own_other\">Someone else\\'s</option></select>' : '')\n        . '<label for=\"rl-text\" id=\"rl-textl\">' . (\$fw && Access::isFounder() ? 'Your answer, in your own words' : 'Their words, quoted exactly') . '</label>"],
    ["'<label for=\"rl-by\">Who said it</label><input id=\"rl-by\" autocomplete=\"off\" placeholder=\"Jason (the Founder)\">", "'<div id=\"rl-byw\"' . (\$fw && Access::isFounder() ? ' hidden' : '') . '><label for=\"rl-by\">Who said it</label><input id=\"rl-by\" autocomplete=\"off\" placeholder=\"Jason (the Founder)\"' . (\$fw && Access::isFounder() ? ' value=\"Jason (the Founder)\"' : '') . '></div>"],
    ["<label for=\"rl-cite\">Where it was said (optional: a move, a message, a decision)</label><input id=\"rl-cite\" autocomplete=\"off\">", "<div id=\"rl-citew\"' . (\$fw && Access::isFounder() ? ' hidden' : '') . '><label for=\"rl-cite\">Where it was said (optional: a move, a message, a decision)</label><input id=\"rl-cite\" autocomplete=\"off\"></div>"],
    ["<input id=\"rl-why\" autocomplete=\"off\" data-spell>'", "<input id=\"rl-why\" autocomplete=\"off\" data-spell' . (\$fw && Access::isFounder() ? ' value=\"' . \$e(fw_form_why((int) \$fw[0]['id'])) . '\"' : '') . '>'"],
    ["' title=\"Undo this: the old value comes back, and the Undo is its own line\"')", "' title=\"' . ((\$un['type'] ?? '') === 'ruling' ? 'Undo this: the words no longer go to the task, the ticket stays where it is, and the Undo is its own line' : 'Undo this: the old value comes back, and the Undo is its own line') . '\"')"],
    // the script: whose words, and Reopen (the engine's own reopen_same, with its reason asked in the site's panel)
    ["'function pad(x){", "'var wh=$(\"#rl-whose\"),FN=' . json_encode(['own' => fw_form_note('own', (string) \$t['status'] === 'Closed'), 'own_other' => fw_form_note('own_other', (string) \$t['status'] === 'Closed')]) . ';if(wh)wh.addEventListener(\"change\",function(){var o=wh.value===\"own\";$(\"#rl-note\").textContent=FN[wh.value];$(\"#rl-byw\").hidden=$(\"#rl-citew\").hidden=o;if(o)$(\"#rl-cite\").value=\"\";$(\"#rl-by\").placeholder=\"Their name or role\";$(\"#rl-by\").value=o?\"Jason (the Founder)\":\"\";$(\"#rl-textl\").textContent=o?\"Your answer, in your own words\":\"Their words, quoted exactly\";$(\"#rl-why\").value=o?' . json_encode(fw_form_why((int) (\$fw[0]['id'] ?? 0))) . ':\"\";});'\n        . '$$(\"[data-st=reopen]\").forEach(function(b){b.addEventListener(\"click\",function(){ask(\"Why reopen it? (kept on the thread)\",\"Reopen\",b).then(function(v){if(v===null||v===undefined)return;act(b,{act:\"move\",event:\"reopen_same\",reason:v},\"Reopened.\");});});});'\n        . 'function pad(x){"],
]);

require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/lib/FounderMail.php'; require_once $app . '/lib/Notify.php';
require_once $app . '/admin/Access.php'; mk_as('staff');
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'tv', getenv('MYSQL_TEST_PASS') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue'; $R = 'SupportRun'; $S::reset(); $S::$follow = false; $R::$staging = false;   // each step below is made on purpose, nothing follows by itself
$R::$sender = fn (string $ev, array $p) => '';                                                // nothing is sent anywhere
$js = realpath(dirname($app) . '/website/js');
$shell = fn (string $b) => '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:60px 16px 90px}@media(max-width:767px){.wrap{padding:60px 3px 90px}}</style><script src="file://' . $js . '/tv-time.js"></script><script src="file://' . $js . '/tv-ask.js"></script></head><body><div class="wrap">' . $b . '</div></body></html>';
$pf = $app . '/data/support-paused.json'; $file = json_decode((string) file_get_contents($pf), true);
file_put_contents($pf, json_encode(['allow' => [5]] + $file));

// ticket 5's shape: Critical, Tier IV, Evaluating, 14 tasks: 12 Done, 1 Withdrawn, and #452, the CEO's brief to Jason, No-go
$mk = function (int $id, string $no, string $subject, string $request, int $pri, int $tier) use ($pdo, $S) {
    $was = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => $subject, 'request' => $request, 'sent_by' => 'Sample staff', 'priority' => $pri, 'tier' => $tier], 'Sample staff');
    $pdo->prepare('UPDATE support_tickets SET id = ?, ticket_no = ? WHERE id = ?')->execute([$id, $no, $was]); $pdo->exec("UPDATE support_thread SET ticket_id = $id WHERE ticket_id = $was"); return $id;
};
$t5 = $mk(5, 'TRV-20261218-00005', 'Sample: write the support queue\'s playbooks', "Write a playbook for each of the nine categories.\nDone when: the draft covers all nine categories\nJason has approved the draft", 1, 4);
$mk(6, 'TRV-20260105-00002', 'Sample: the next ticket in the queue\'s order', "Sample.\nDone when: the sample item shows", 1, 3);
$S::apply($pdo, 5, 'picked_up', ['owner' => 'Project Manager'], 'the system'); $S::apply($pdo, 5, 'cause_found', ['reason' => 'the nine categories have no playbook'], 'Support agent');
$ins = $pdo->prepare('INSERT INTO support_tasks (id, ticket_id, at, task, action, agent, status, evidence, done_at, next_step) VALUES (?, 5, ?, ?, ?, ?, ?, ?, ?, ?)');
$names = ['Read what is already set', 'List the nine categories', 'Draft Issue in full', 'Draft Request', 'Draft Question', 'Draft Correction', 'Draft Account', 'Draft Billing', 'Draft Report', 'Draft Decision', 'Draft Alert', 'Check the draft'];
foreach ($names as $i => $n) $ins->execute([400 + $i, gmdate('Y-m-d H:i:s', strtotime('2026-12-18 17:00 UTC') + $i * 5400), 'Sample: ' . $n, 'task', $i % 3 ? 'Support agent' : 'Project Manager', 'Done', 'Sample evidence.', gmdate('Y-m-d H:i:s', strtotime('2026-12-18 18:00 UTC') + $i * 5400), '']);
$ins->execute([430, '2026-12-20 17:00:00', 'Sample: Draft a tenth category', 'task', 'Support agent', 'Withdrawn', '', '2026-12-20 18:00:00', 'Withdrawn: there are nine categories']);
$q = 'Decision (nothing changes on the site yet): approve the playbooks draft as the Done-when asks? Read claude-docs/support-queue-playbooks.md (all nine categories, Issue in full). Yes closes the ticket; or name what to change.';
$ins->execute([452, '2026-12-25 14:20:00', 'Decision Brief to Jason: approve the playbooks draft', 'decide', 'CEO', 'No-go', '', null, 'Question to Jason: ' . $q]);
$brief = ['id' => 452, 'task' => 'Decision Brief to Jason: approve the playbooks draft'];
$pdo->exec("UPDATE support_tickets SET at = '2026-12-18 16:30:00', due_at = '2026-12-18 23:59:59'"); $pdo->exec("UPDATE support_thread SET at = '2026-12-18 16:45:00'");

$mark = 0;
$step = function (string $utc) use ($pdo, &$mark) {   // the lines written since the last step happened at this moment
    $pdo->prepare('UPDATE support_thread SET at = ? WHERE id > ?')->execute([$utc, $mark]); $mark = (int) $pdo->query('SELECT MAX(id) FROM support_thread')->fetchColumn(); $pdo->prepare('UPDATE support_tickets SET status_at = ? WHERE id = 5')->execute([$utc]);
};
$mark = (int) $pdo->query('SELECT MAX(id) FROM support_thread')->fetchColumn();
$save = function (string $name, string $as) use ($pdo, $S, $out, $shell) { mk_as($as); file_put_contents("$out/$name.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, 5)))); mk_as('staff'); };
$snap = function () use ($pdo) { $o = []; foreach (['support_tickets', 'support_tasks', 'support_thread', 'site_release_settings'] as $t) $o[$t] = $pdo->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC); return $o; };
$back = function (array $o) use ($pdo) { foreach ($o as $t => $rows) { $pdo->exec("DELETE FROM $t"); foreach ($rows as $r) $pdo->prepare("INSERT INTO $t (" . implode(',', array_map(fn ($c) => "`$c`", array_keys($r))) . ') VALUES (' . implode(',', array_fill(0, count($r), '?')) . ')')->execute(array_values($r)); } };

// 1. the brief stops with its question, the ticket goes Pending, its turn passes on (the live apply(), passTurn() and their lines)
$S::line($pdo, 5, 'action', 'CEO', 'Applied (agent, CEO): question: task #452 stops: Question to Jason: ' . $q . ' No task is made: the answer is its Run, a change or its withdrawal.');
$step('2026-12-25 15:04:00');
$S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail([$brief]), 'reason' => fw_pend()], 'the system');
$step('2026-12-25 15:05:00');
$save('waiting', 'staff'); $save('waiting-jason', 'founder'); $wait = $S::waitingOn($pdo, $S::ticket($pdo, 5)); $s0 = $snap(); $m0 = $mark;

// 3a. a relayed ruling: recorded, moves nothing
$rule = function (string $who, string $body) use ($pdo, $S) { $l = $S::line($pdo, 5, 'action', $who, 'Applied (page, ' . $who . '): ruling: ' . $body); $pdo->prepare('UPDATE support_thread SET undo_data = ? WHERE id = ?')->execute(['{"type":"ruling"}', $l]); };
$rule('Sample staff', fw_ruling('relayed', 'Jason (the Founder)', '2026-12-26T17:30:00Z', 'Yes, go ahead with the draft.', 'he said it on a call', 'Sample staff'));
$step('2026-12-26 17:42:00'); $save('relayed', 'staff'); $back($s0); $mark = $m0;

// 5. the reminder's line, then 3b. his own ruling: the task is Queued again with his words, the ticket goes back into the order
$S::line($pdo, 5, 'action', 'the clock', fw_reminded(452, 2, FW_REMINDED), '', '', '', 1, '', '{"clock":"reminder"}'); $step('2026-12-27 15:10:00'); $s1 = $snap(); $m1 = $mark;
$rule('Jason', fw_ruling('own', 'Jason (the Founder)', '2026-12-28T16:20:00Z', 'Yes, I approve the draft. Name the reply times in Billing too.', fw_form_why(452), 'Jason')); $step('2026-12-28 16:21:00');
$S::line($pdo, 5, 'status', 'the system', fw_over('ruling', 'Jason', 452), 'Pending', 'Evaluating');   // apply() writes this from the event's words; the prefix is this kind's own
$pdo->exec("UPDATE support_tickets SET status = 'Evaluating', pending_kind = '', pending_detail = '', resume_status = '' WHERE id = 5"); $pdo->exec("UPDATE support_tasks SET status = 'Queued', next_step = '' WHERE id = 452");
$step('2026-12-28 16:21:30'); $save('answered', 'founder'); $back($s1); $mark = $m1;

// 4. seven days with no answer: Closed with its note
$S::line($pdo, 5, 'status', 'the clock', $S::EVENT_WORDS['closed_no_reply'] . ': ' . close7_reason(452), 'Pending', 'Closed');
$pdo->exec("UPDATE support_tickets SET status = 'Closed', pending_kind = '', pending_detail = '' WHERE id = 5"); $step('2027-01-01 15:10:00');
$save('closed', 'staff'); $save('closed-jason', 'founder');

// 5. the reminder as the site sends it: FounderMail::withButton's body, Notify::buttonOf's reading of it, and Notify::deliverEmail's own plain-text layout
$mail = function (string $name, array $m) use ($out) {
    [$title, $body, $close, $btn] = $m; $link = 'https://traversence.com/admin/dashboard/support/5#st-wait';
    [$mb, $label, $bl] = Notify::buttonOf(FounderMail::withButton($body . "\n\n" . $close, $btn, $link));
    $text = $title . "\n\n" . $mb . "\n\n" . $label . ': ' . $bl . "\n\n-- \n" . 'You get this email because of your choices for "' . FW_REMIND_KIND . '". Change them: https://traversence.com/admin/dashboard/comms' . "\nTraversence";
    $h = preg_replace('~https://[^\s<]+~', '<a href="$0">$0</a>', htmlspecialchars($text, ENT_NOQUOTES));
    file_put_contents("$out/$name.html", '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#fff;color:#202124;font:15px/1.5 system-ui,Arial,sans-serif}#mail{max-width:760px;margin:60px auto 0;padding:14px 18px 24px}h1{font-size:1.25rem;font-weight:500;margin:.2rem 0 .7rem;overflow-wrap:anywhere}.f{color:#5f6368;font-size:.85rem;border-bottom:1px solid #ddd;padding-bottom:.7rem;margin-bottom:.9rem}.t{white-space:pre-wrap;overflow-wrap:anywhere}a{color:#1a56c4}</style></head><body><div id="mail"><h1>' . htmlspecialchars($title) . ' · Traversence</h1><div class="f">From Traversence, to Jason</div><div class="t">' . $h . '</div></div></body></html>');
    return $text;
};
$e1 = $mail('email', fw_mail('TRV-20261218-00005', 'approve the playbooks draft', fw_quote('Question to Jason: ' . $q), 2));
$e2 = $mail('email-tier5', fw_mail('TRV-20261218-00005', 'which photos a business may post', 'may a business post photos of its customers without asking each of them?', 2, 'the Project Manager'));

// every state's words, for the README
$turnLine = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = 5 AND body LIKE 'Its turn is over%'")->fetchColumn();
$say = ['wait: ' . $wait, 'turn: ' . $turnLine, 'pend: ' . $pdo->query("SELECT body FROM support_thread WHERE ticket_id = 5 AND to_status = 'Pending'")->fetchColumn()];
foreach (['ruling', 'ruling_q', 'run', 'done', 'withdrawn', 'added'] as $h) $say[] = "over, $h: " . fw_over($h, 'the Project Manager', 452);
$say[] = 'own_other: ' . fw_ruling('own_other', 'the CEO', '2026-12-28T16:20:00Z', 'The draft is ready.', 'for the record', 'Jason');
$say[] = 'escalation: ' . fw_detail([], 'may a business post photos of its customers without asking each of them?');
$say[] = 'failed: ' . fw_reminded(452, 2, '', 'the mail server refused it') . close7_reminder_failed();
echo implode("\n", $say) . "\n\n--- email\n$e1\n\n--- email, Tier V\n$e2\n";
file_put_contents($pf, json_encode($file));
if (strpos($turnLine, 'Its turn is over (Pending: Requester reply (Jason)') !== 0) { fwrite(STDERR, "FAIL: the turn's line\n"); exit(1); }
