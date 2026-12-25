<?php
// #2456 release 2a, design gate mockup: the one reminder to Jason, on the real support ticket page as release 1 (#2445) will ship it. SAMPLE DATA ONLY; nothing is sent.
// Called by run.sh: php mockup.php <COPY of the site>/app <out dir> <design/2445's folder>. It runs 2445's mockup.php up to its first scenario (its patches to the copy, its sample ticket 5 and helpers), then draws its own states.
declare(strict_types=1);
$r1 = rtrim($argv[3] ?? '', '/'); $src = (string) @file_get_contents($r1 . '/mockup.php'); $cut = strpos($src, '// 1. the brief stops with its question');
if ($cut === false) { fwrite(STDERR, "design/2445's mockup.php has changed: its first scenario isn't where it was\n"); exit(1); }
file_put_contents($r1 . '/base.php', substr($src, 0, $cut)); require $r1 . '/base.php'; require __DIR__ . '/words.php'; require_once $app . '/lib/Mailer.php';

// this release's own changes to the copy: the notice kind; the CEO's task keeps its Withdraw for Jason alone, and says why
$n0 = (string) file_get_contents($app . '/lib/Notify.php');   // Notify is loaded already, so the settings row is drawn in a process of its own, below
$at = "        'founder.critical' => ["; if (substr_count($n0, $at) !== 1) { fwrite(STDERR, "Notify.php has changed\n"); exit(1); }
file_put_contents($app . '/lib/Notify.php', str_replace($at, "        'founder.reminder' => [" . var_export(FR_KIND, true) . ', ' . var_export(FR_KIND_SAYS, true) . ", 'urgent', 'staff', 'Team', true, false, 'system', ''],\n" . $at, $n0));
$qs = 'Question to Jason (via the CEO, Decision Brief, Tier 5): Decision (nothing changes on the site yet): approve the playbooks draft (claude-docs/support-queue-playbooks.md, releases/support-queue-playbooks.json, both in main) as the Done-when asks? Yes closes the ticket; or name what to change.';
$b5 = ['id' => 503, 'task' => '', 'q' => $qs]; $b4 = ['id' => 452, 'task' => '', 'q' => 'Question to Jason: ' . $q2];   // #452's question is made different here, so the two reminders can be told apart
/** Withdraw on the page as drawn: greyed for staff on the CEO's task, with the reason beside it. */
$off = fn (string $h): string => (string) preg_replace_callback('~(<tr class="trow">(?:(?!</tr>).)*The CEO tells Jason another way(?:(?!</tr>).)*</tr><tr class="tdet" hidden>)((?:(?!</tr>).)*)~s', function ($m) {
    $why = htmlspecialchars(FR_TASK_OFF, ENT_QUOTES);
    return $m[1] . preg_replace('~(<button class="st-b" type="button" data-st="twd" data-tid="\d+")[^>]*>Withdraw task</button></div>~', '$1 disabled title="' . $why . '">Withdraw task</button></div><p class="st-ynote">' . $why . '</p>', $m[2]);
}, $h);
/** On the phone the row shows a task's first line only: the fold gives this one's words whole. Under them, at both widths, when it runs, the id a message needs, and what to do if he answers the CEO. */
$key = 'support-remind:5:503:812';
$whole = fn (string $h, string $note): string => (string) preg_replace_callback('~(<span class="dash"> - </span>)(The CEO tells Jason another way(?:(?!</span>).)*)(</span></td>(?:(?!</tr>).)*</tr><tr class="tdet" hidden><td colspan="5">)~s', fn ($m) => $m[1] . mk_links($m[2]) . $m[3] . '<p class="tk-only-m"><b>Task</b> ' . mk_links($m[2]) . '</p>' . ($note === '' ? '' : '<p class="tk-note">' . htmlspecialchars($note, ENT_QUOTES) . '</p>'), $h);
$F = ['first' => 1]; $put = function (string $name, string $as = 'staff', array $m = [], int $id = 5) use ($save, $out, $off, $whole, $F, $pdo, $S, $turn, $key, $b5) { $save($name, $as, $m + $F, $id); $h = (string) file_get_contents("$out/$name.html"); $h = $whole($as === 'staff' ? $off($h) : $h, empty($m['task']) ? '' : fr_task_note($id === 5 ? $b5 : [], $m['key'] ?? $key, $turn($id)));
    // this task's own line, in place of live's (which would name the Tier IV executive) and release 1's fw1_escalated
    if (!empty($m['task'])) { $w = htmlspecialchars($S::waitingOn($pdo, $S::ticket($pdo, $id)), ENT_QUOTES); if (substr_count($h, $w) < 1) { fwrite(STDERR, "$name: no waiting line\n"); exit(1); } $h = str_replace($w, htmlspecialchars(fr_top($m['task'], $turn($id), false, $as === 'founder'), ENT_QUOTES), $h); }
    file_put_contents("$out/$name.html", str_replace('</head>', '<style>.st .tk-note{overflow-wrap:anywhere;margin:.35rem 0}.st .tk-b a{color:inherit;overflow-wrap:anywhere;word-break:break-word}@media (min-width:768px){.st .tk-only-m{display:none}}</style></head>', $h)); };
$clock = function (string $words, int $ok, int $id = 5, string $who = 'the clock') use ($pdo, $S) { $S::line($pdo, $id, 'action', $who, $words, '', '', '', $ok, '', '{"clock":"founder_reminder"}'); };
$iso = fn (string $utc): string => str_replace(' ', 'T', $utc) . 'Z';

// ticket 5 as it is once release 1 is live: Critical, Escalated at Tier IV, Pending for Jason on task #503 (#452 withdrawn as the same question)
$pdo->exec("UPDATE support_tickets SET status = 'Escalated', resume_status = 'Evaluating' WHERE id = 5");
$pdo->prepare("UPDATE support_tasks SET next_step = ?, task = 'Decision Brief to Jason: the reply times' WHERE id = 452")->execute([$b4['q']]);
$ins->execute([503, '2026-12-25 14:45:00', 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier IV: decided here, never sent to Jason), record the answer, and the work goes on.', 'decide', 'CEO', 'No-go', '', null, $qs]);
$S::line($pdo, 5, 'action', 'CEO', 'Applied (agent, CEO): question: task #503 stops: ' . $qs . ' No task is made: the answer is its Run, a change or its withdrawal.'); $step('2026-12-25 15:04:30');
$pend = function (array $bs, string $at) use ($pdo, $S, $step) { $S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail($bs), 'reason' => fw_pend($bs)], 'the system'); $step($at); };
$asked = $iso('2026-12-25 15:04:30'); $asked4 = $iso('2026-12-25 14:20:00'); $s00 = $snap();

// #503's email, from the ticket as it stands: [how many briefs wait for him, the email]
$m503 = function () use ($pdo, $S): array { $q = $pdo->query("SELECT id, next_step FROM support_tasks WHERE ticket_id = 5 AND status = 'No-go' AND next_step LIKE 'Question to Jason%'")->fetchAll(PDO::FETCH_KEY_PAIR); return [count($q), fr_mail((string) $S::ticket($pdo, 5)['ticket_no'], ['id' => 503, 'q' => $q[503]], '', '{since}')]; };
// 2 briefs: one reminder each
$pend([$b4, $b5], '2026-12-25 15:05:00'); $clock(fr_sent($b4, $asked4), 1); $step('2026-12-27 14:25:00'); $clock(fr_sent($b5, $asked), 1); $step('2026-12-27 15:05:10'); $put('thread-two'); $two = $m503(); $back($s00);

$pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: no longer needed' WHERE id = 452"); $pend([$b5], '2026-12-25 15:05:00'); $s0 = $snap(); $one = $m503();
if ($two[0] !== 2 || $one[0] !== 1 || $two[1] !== $one[1] || substr_count($one[1][1], "\n\n") !== 2) { fwrite(STDERR, "FAIL: #503's email isn't the same three paragraphs when another question waits\n"); exit(1); } echo "PASS #503's email is the same, three paragraphs, with 1 and with 2 questions waiting\n";
// sent
$clock(fr_sent($b5, $asked), 1); $step('2026-12-27 15:05:10'); $put('thread-sent'); $back($s0);
// held, and it goes 20 minutes later
$pause = 'Paused by message control: this kind'; $refuse = 'the mail server refused it: 451 try again later';
$clock(fr_held($b5, $pause, $iso('2026-12-27 15:35:10')), 0); $step('2026-12-27 15:05:10'); $put('thread-held'); $sH = $snap();
$clock(fr_held_sent($b5), 1); $step('2026-12-27 15:25:10'); $put('thread-held-sent'); $back($sH);
// …or stays held past 30 minutes: the CEO's task. 504 is its number here.
$ceo = function (string $line, string $at) use ($pdo, $S, $clock, $step, $b5, $turn) {
    $clock($line, 0); $tn = $S::addTask($pdo, 5, fr_task($b5, fw_link(5)), 'task', 'CEO', 'the system'); $pdo->exec("UPDATE support_tasks SET id = 504, at = '$at' WHERE id = $tn");
    $S::line($pdo, 5, 'status', 'the system', fw_over('added', 'the system', [$b5], $turn(5), [], 504), 'Pending', 'Escalated'); $pdo->exec("UPDATE support_tickets SET status = 'Escalated', pending_kind = '', pending_detail = '', resume_status = 'Evaluating' WHERE id = 5"); $step($at);
};
$ceo(fr_undelivered($b5, 'held', $pause, 504, true, '30 minutes'), '2026-12-27 15:35:20'); $put('thread-held-task', 'staff', ['task' => 504]); $back($s0);
// failed, sent once more, delivered
$clock(fr_failed($b5, $refuse), 0); $step('2026-12-27 15:05:10'); $put('thread-failed'); $sF = $snap();
$clock(fr_resent($b5), 1); $step('2026-12-27 15:06:10'); $put('thread-resent'); $back($sF);
// …or fails twice: the CEO's task
$ceo(fr_undelivered($b5, 'failed', $refuse, 504), '2026-12-27 15:06:20'); $put('thread-task', 'staff', ['task' => 504]); $put('ceo-task', 'staff', ['task' => 504]); $put('ceo-task-jason', 'founder', ['task' => 504]); $sT = $snap();
// the task done: by the CEO's record; or by a message whose delivery the code reads; then it waits again (each line by the live applier)
$done = function (string $ev, string $at, string $name) use ($pdo, $S, $R, $step, $pend, $put, $b5) {
    $r = $R::applyActions($pdo, 5, [['type' => 'task_done', 'task_id' => 504, 'evidence' => $ev]], 'CEO', 'agent'); if (empty($r[0]['ok'])) { fwrite(STDERR, 'the applier refused: ' . json_encode($r) . "\n"); exit(1); }
    $S::line($pdo, 5, 'action', 'the system', $ev); $step($at); $pdo->prepare('UPDATE support_tasks SET done_at = ? WHERE id = 504')->execute([$at]); $pend([$b5], $at); $put($name);
};
$told = fr_told($b5, 'in chat', $iso('2026-12-27 16:10:00'), 'https://claude.ai/code/session_sample'); $mid = $key . '-told';
$done($told, '2026-12-27 16:12:00', 'thread-told'); $back($sT);
$toldM = fr_told_message($b5, $mid, $iso('2026-12-27 16:10:00')); $done($toldM, '2026-12-27 16:12:00', 'thread-told-message'); $back($s0);
// he answers, or the CEO withdraws the brief, while the CEO's task is open: the site withdraws that task, right after; then the CEO's late result on it
$gone = function (string $how, string $at, string $name) use ($pdo, $S, $step, $put, $b5) { $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: no longer needed' WHERE id = 504"); $S::line($pdo, 5, 'action', 'the system', fr_moot($b5, 504, $how)); $step($at); $put($name); };
$back($sT); $rule('Jason', fw_ruling('own', $by, '2026-12-27T15:40:00Z', 'Change one thing first: name the reply times in Billing.', fw_form_why([$b5]), 'Jason'), 'own', 503); $S::line($pdo, 5, 'action', 'the system', fw_answered_open([$b5], $turn(5))); $pdo->exec("UPDATE support_tasks SET status = 'Queued', next_step = '' WHERE id = 503"); $gone('answered', '2026-12-27 15:40:10', 'thread-moot');
$S::line($pdo, 5, 'action', 'the system', fr_late(504, 'told in chat, ' . $iso('2026-12-27 15:38:00') . ', https://claude.ai/code/session_sample')); $step('2026-12-27 15:43:00'); $put('thread-late');
$back($sT); $S::line($pdo, 5, 'action', 'CEO', 'Applied (agent, CEO): task_withdraw: task #503 (Answer the escalation): the draft is being rewritten, so there is nothing to ask yet (was: No-go)'); $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: the draft is being rewritten' WHERE id = 503"); $gone('withdrawn', '2026-12-27 15:40:10', 'thread-moot-withdrawn'); $back($s0);
// the CEO's reminder by hand, before the site's: delivered, it is the one; held, the site takes it over; expired, the site sends its own; written after the site's, it is skipped
$clock(fr_hand($b5, $asked, $key), 1); $step('2026-12-27 15:05:10'); $put('thread-hand'); $back($s0);
$clock(fr_held($b5, $pause, $iso('2026-12-27 15:35:10'), true, false, $key), 0); $step('2026-12-27 15:05:10'); $put('thread-hand-held'); $back($s0);
$clock(fr_hand_expired($b5, $key), 0); $step('2026-12-27 15:05:10'); $clock(fr_sent($b5, $asked), 1); $step('2026-12-27 15:05:20'); $put('thread-hand-expired'); $back($s0);
$clock(fr_sent($b5, $asked), 1); $step('2026-12-27 15:05:10'); $clock(fr_skipped($key, 'has'), 0); $step('2026-12-27 15:20:10'); $put('thread-hand-skipped'); $back($s0);

// a Tier V question with no brief: ticket 7, its own turn over too
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'date' WHERE id = 5"); file_put_contents($pf, json_encode(['allow' => [7]] + $file)); $m7 = ['q' => $qt, 'by' => 'the Project Manager'];
$S::apply($pdo, 7, 'picked_up', ['owner' => 'Project Manager'], 'the system'); $S::apply($pdo, 7, 'cause_found', ['reason' => 'no rule is set'], 'Support agent'); $step('2026-12-22 16:00:00');
$S::apply($pdo, 7, 'escalate', ['reason' => $qt], 'Project Manager'); $step('2026-12-22 17:00:00');
$S::apply($pdo, 7, 'pend', ['kind' => 'founder', 'detail' => fw_detail([], $qt), 'reason' => fw_pend()], 'the system'); $step('2026-12-22 17:31:00');
$clock(fr_sent([], $iso('2026-12-22 17:00:00')), 1, 7); $step('2026-12-24 17:00:10'); $s7 = $snap(); $put('thread-tier5', 'staff', $m7, 7); $back($s7);
// …and the CEO's task there: its fold says other words, because there is no brief to withdraw
$tn = $S::addTask($pdo, 7, fr_task([], fw_link(7)), 'task', 'CEO', 'the system'); $pdo->exec("UPDATE support_tasks SET id = 505, at = '2026-12-24 17:01:20' WHERE id = $tn"); $pdo->exec("UPDATE support_tickets SET status = 'Escalated', pending_kind = '', pending_detail = '', resume_status = 'Evaluating' WHERE id = 7");
$put('ceo-task-tier5', 'staff', ['task' => 505, 'key' => 'support-remind:7:0:640'] + $m7, 7);

// the emails: FounderMail::withButton's body, Notify::buttonOf's reading of it, the plain-text part in Notify::deliverEmail's own layout (printed, not a shot), and the branded card by the draft's own Mailer::card (run.sh takes it from handoffs/2456-draft.patch)
$zone = function (string $utc): string { $d = new DateTime($utc . ' UTC'); $d->setTimezone(new DateTimeZone('America/Phoenix')); return $d->format('M j, Y, g:i A T'); };
$mail = function (string $name, array $m, int $id) use ($out) {
    [$title, $body] = $m; $sent = FounderMail::withButton($body, FR_BUTTON, fw_link($id)); if (mb_strlen($sent) > 1800 || mb_strlen($title) > 200) { fwrite(STDERR, "$name is too long for Notify or batch.json\n"); exit(1); }
    [$mb, $label, $bl] = Notify::buttonOf($sent);
    $text = $title . "\n\n" . $mb . "\n\n" . $label . ': ' . $bl . "\n\n-- \n" . FR_FOOTER . ' ' . FR_FOOTER_MORE . ': ' . FR_FOOTER_URL . "\nTraversence";
    $card = Mailer::card($title, $mb, $label, $bl, FR_FOOTER, FR_FOOTER_MORE, FR_FOOTER_URL); if ($card === '') { fwrite(STDERR, "$name: Mailer::card drew nothing\n"); exit(1); }
    file_put_contents("$out/$name.html", '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0"><div id="mail">' . $card . '</div></body></html>');
    return $text;
};
$no5 = 'TRV-20261218-00005';
$mails = ['email' => $mail('email', fr_mail($no5, $b5, '', $zone('2026-12-25 15:04:30')), 5), 'email-tier5' => $mail('email-tier5', fr_mail('TRV-20261221-00004', [], $qt, $zone('2026-12-22 17:00:00'), 'the Project Manager'), 7)];

// the notice settings, from the real Notify::settings (its own process: this one loaded Notify before the kind was added) and the real setting's page
$g = $out . '/settings.php'; file_put_contents($g, '<?php putenv("TV_TEST=1"); require ' . var_export($app . '/lib/Notify.php', true) . '; $p = new PDO(getenv("MYSQL_TEST_DSN"), "tv", "tv", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); echo json_encode(["ok" => true, "csrf" => "x"] + Notify::settings($p, 1, ["staff"]));');
$j = json_decode((string) shell_exec('php ' . escapeshellarg($g)), true); if (!is_array($j) || !in_array('founder.reminder', array_column($j['kinds'], 'kind'), true)) { fwrite(STDERR, "the settings didn't list the kind\n"); exit(1); }
$live = ''; foreach ($j['kinds'] as &$k) if ($k['kind'] === 'founder.reminder') { $live = (string) $k['email_fixed']; $k['email_fixed'] = FR_KIND_EMAIL; } unset($k); $j['ready'] = true;   // the copy has no comms tables: that only hides live's "not yet" line
require_once $app . '/ui/comms-setting.php';
file_put_contents("$out/settings.html", $shell('<script>window.fetch=function(){return Promise.resolve({json:function(){return Promise.resolve(' . json_encode($j) . ')}})}</script><div style="background:#F6F1E4;padding:12px;border-radius:8px">' . str_replace('text-xs', '', tv_comms_setting('staff')) . '</div>'));

// every line in every state, for the README and the checks
$tn = fn (bool $x) => $x ? 'pulse' : 'no pulse'; $say = [];
foreach (['brief' => $b5, 'Tier V' => []] as $w => $b) {
    $say["sent, $w"] = fr_sent($b, '{since}'); $say["held, $w"] = fr_held($b, '{why}', '{until}'); $say["held, resend, $w"] = fr_held($b, '{why}', '{until}', true, true); $say["held, gone, $w"] = fr_held_sent($b); $say["failed, $w"] = fr_failed($b, '{why}'); $say["resent, $w"] = fr_resent($b);
    foreach (['failed', 'held', 'never'] as $h) $say["undelivered, $h, $w"] = fr_undelivered($b, $h, '{why}', 504, true, '{time}'); $say["never, no Pulse, $w"] = fr_undelivered($b, 'never', 'there is no Founder login to write to', 504, false);
    $say["told, $w"] = fr_told($b, 'in chat', '{when}', '{ref}'); $say["told, M365, $w"] = fr_told($b, 'by Microsoft 365 email', '{when}', '{ref}'); $say["told, message, $w"] = fr_told_message($b, '{id}', '{when}'); $say["hand, $w"] = fr_hand($b, '{since}', '{id}'); $say["hand, held, $w"] = fr_held($b, '{why}', '{until}', true, false, '{id}'); $say["hand, failed, $w"] = fr_failed($b, '{why}', true, '{id}'); $say["hand, expired, $w"] = fr_hand_expired($b, '{id}');
    foreach ($b ? ['answered', 'withdrawn', 'merged', 'closed'] : ['answered', 'merged', 'closed'] as $h) $say["moot, $h, $w"] = fr_moot($b, 504, $h, '{no}');
    foreach (['waits for the turn' => [false, false], 'has the turn' => [true, false], 'running' => [false, true]] as $k => [$x, $y]) $say["fold, $k, $w"] = fr_task_note($b, '{key}', $x, $y);
    $t = fr_task($b ? ['id' => 99999] + $b : [], fw_link(99999)); if (mb_strlen($t) > 400) { fwrite(STDERR, 'the task is ' . mb_strlen($t) . " characters\n"); exit(1); } $say["task, $w (" . mb_strlen($t) . ')'] = $t;
}
$say['refused, nothing given'] = fr_need(['how', 'when', 'ref']); $say['refused, no reference'] = fr_need(['ref']); $say['refused, message'] = fr_need_sent('{id}', '{why}'); $say['refused, not the CEO'] = FR_NOT_CEO; $say['withdraw, staff'] = FR_TASK_OFF; $say['live settings line'] = $live;
$say['refused, the reminder\'s own id'] = fr_need_told('{key}', '{key}'); foreach (['has', 'over', 'none'] as $h) $say["skipped, $h"] = fr_skipped('{id}', $h); $say['undo, the task is back'] = fr_back(504); $say['undo refused'] = FR_NO_UNDO; $say['late result'] = fr_late(504, '{what the CEO recorded}'); $say['late result, nothing recorded'] = fr_late(504, '');
foreach (['waits for the turn' => [false, false], 'has the turn' => [true, false], 'running' => [false, true]] as $k => [$x, $y]) $say["top, $k"] = fr_top(504, $x, $y); $say['top, his login'] = fr_top(504, false, false, true); $say['top, other work open'] = fr_top(504, false, false, false, false);
foreach (['brief' => fr_mail('{no}', $b5, '', '{since}'), 'Tier V' => fr_mail('{no}', [], $qt, '{since}', 'the Project Manager')] as $w => $m) { [$pt, $pb] = fr_push($m); $say["push, $w"] = $pt . ' / ' . $pb; if (!str_starts_with($pb, 'Decision (nothing changes on the site yet)') || preg_match('~https?:|Record ruling|has waited~', $pb)) { fwrite(STDERR, "FAIL: the push isn't the subject and the first paragraph\n"); exit(1); } } $say['footer'] = FR_FOOTER . ' [' . FR_FOOTER_MORE . ']';
foreach ($say as $k => $v) echo "$k: $v\n"; foreach ($mails as $k => $v) echo "\n--- $k\n$v\n";
file_put_contents($pf, json_encode($file));
// no closing date, no close, no approval in his name, in any new word
foreach (array_diff_key($say, ['live settings line' => 1]) + $mails + ['kind' => FR_KIND_SAYS] as $k => $v) if (preg_match('/7 days|closes? (on|by)|closing|will close|Jason (has )?approved|you (have )?approved/i', str_replace('Yes closes the ticket', '', $v), $x)) { fwrite(STDERR, "FAIL: \"$x[0]\" in $k\n"); exit(1); }
foreach (['email', 'email-tier5'] as $k) if (substr_count($mails[$k], 'This is the only reminder for this question.') !== 1 || substr_count($mails[$k], 'A reply to this email moves nothing and approves nothing.') !== 1) { fwrite(STDERR, "FAIL: $k lacks a fixed sentence\n"); exit(1); }
