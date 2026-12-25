<?php
// #2445, the proposed words (design gate mockup, round 3): one function a line or a box. mockup.php draws the pages and the emails with these; the README lists them.
// Every sentence about the 7-day close is in a function whose name starts with close7_, so it can be taken out without touching another line.
// $b: the CEO's briefs still waiting, [['id' => 452, 'task' => 'Decision Brief to Jason: …', 'q' => his question], …]. [] means a Tier V question with no brief task: $q is that question.
// $turn: this ticket has the turn (SupportRun::paused($ticketId, $pdo) === ''), whether or not the queue is paused.
// The first release: words-first.php, with fw_link to fw_pend, FW_NO_REPLY, fw_status_why, fw_add_note, fw_form_note (another's words), fw_form_why, fw_ruling and fw_over from here. Everything else here is the second release.
declare(strict_types=1);

const FW_KIND = 'Requester reply (Jason)';                 // SupportQueue::PENDING['founder']
const FW_REMIND_KIND = 'A decision still waiting for you'; // the notice's name in Notify's kinds (the email's footer shows it)
const FW_REMINDED = 'In his Pulse; email accepted by the mail server.';   // SupportQueue::deliveredWords()'s, said of him
const FW_THREE = 'the CEO, the Project Manager and Jason (the Founder)';

function fw_link(int $ticket): string { return 'https://traversence.com/admin/dashboard/support/' . $ticket . '#st-wait'; }
/** One text quoted inside another: its own double quotes become single ones. */
function fw_in(string $s): string { return '"' . str_replace('"', '\'', $s) . '"'; }
function fw_stop(string $s): string { return rtrim(trim($s), '.'); }
/** The brief's own name, without the opening every one of them has. */
function fw_name(string $task): string { return (string) preg_replace('/^Decision Brief to (Jason|the Founder):\s*/i', '', $task); }
/** The CEO's question as he reads it: "Question to Jason:" and the opening the page or the email already says are left off. */
function fw_quote(string $nextStep): string { $w = trim((string) preg_replace(['/^Question to (Jason|the Founder)[^:]*:\s*/i', '/^Decision \(nothing changes on the site yet\)[:.…]*\s*/i'], '', $nextStep)); return mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1); }
/** The question up to its first question mark or full stop, for a line that is cut at 200 characters; what is in brackets becomes (…). */
function fw_short(string $q): string { $w = (string) preg_replace('/\([^)]*\)/u', '(…)', fw_quote($q)); return mb_strimwidth(preg_match('/^.*?[?.](?=\s|$)/us', $w, $m) ? $m[0] : $w, 0, 120, '…'); }
/** "the CEO's brief (task #452)", "the CEO's 2 briefs (tasks #452 and #460)", "the question on this ticket". */
function fw_what(array $b): string
{
    if (!$b) return 'the question on this ticket';
    $n = array_map(fn ($x) => '#' . $x['id'], $b); $last = array_pop($n);
    return $n ? 'the CEO\'s ' . count($b) . ' briefs (tasks ' . implode(', ', $n) . ' and ' . $last . ')' : 'the CEO\'s brief (task ' . $last . ')';
}
/** "#452", "#452 and #460", "#452, #460 and #470". */
function fw_list(array $ids): string { $n = array_map(fn ($i) => '#' . $i, $ids); $last = array_pop($n); return ($n ? implode(', ', $n) . ' and ' : '') . $last; }
function fw_when(bool $turn): string { return $turn ? 'now' : 'when this ticket\'s turn comes'; }

/** What it waits on (pending_detail; live cuts the shown line at 200 characters, so several briefs give their numbers only). */
function fw_detail(array $b, string $q = ''): string
{
    if (!$b) return 'his ruling on the question: ' . fw_in(fw_quote($q));
    return count($b) > 1 ? 'his answers to ' . fw_what($b) : 'his answer to the CEO\'s brief, task #' . $b[0]['id'] . ': ' . fw_in(fw_short($b[0]['q']));
}
/** The reason of the move into Pending, by the system. Several briefs are quoted here, one is in fw_detail(). */
function fw_pend(array $b = []): string { return 'nothing else on this ticket is unfinished, and nothing is approved without Jason\'s own answer' . (count($b) > 1 ? '. ' . implode('. ', array_map(fn ($x) => 'Task #' . $x['id'] . ' asks: ' . fw_in(fw_short($x['q'])), $b)) : ''); }

// ---- the box: while the ticket waits (Pending), and in any other open status while he hasn't answered ----

const FW_NO_REPLY = 'A reply to an email moves nothing.';
/** Staff: who can answer, and what they can do. */
function fw_box_staff(array $b): string
{
    return 'Only Jason can answer this, with Record ruling on his own login. ' . ($b ? 'If ' . (count($b) > 1 ? 'a brief' : 'the brief') . ' must change or isn\'t needed, press Ask the Project Manager.' : 'If you need anything else on this ticket, press Ask the Project Manager.');
}
/** Jason: the question, a line a brief (a Tier V question is in the line above already). */
function fw_box_asks(array $b): array { return array_map(fn ($x) => (count($b) > 1 ? 'Task #' . $x['id'] . ', the CEO asks: ' : 'The CEO asks: ') . fw_in(fw_quote($x['q'])), $b); }
function fw_box_jason(array $b, bool $turn, bool $open = false): string
{
    return ($open ? 'You can answer now, with Record ruling. ' : 'Answer here, with Record ruling. ')
        . (!$b ? 'Your ruling closes the question. ' : (count($b) > 1 ? 'You answer one brief at a time. ' : 'The brief\'s task then runs with your words' . ($turn ? '. ' : ' ' . fw_when(false) . '. '))) . FW_NO_REPLY;
}
/** Not Pending, and he hasn't answered: what still needs him, and what the ticket works on first. */
function fw_open_head(array $b, string $q, bool $jason): string
{
    $by = $jason ? 'your' : 'Jason\'s';
    if (!$b) return 'The question on this ticket still needs ' . $by . ' ruling: ' . fw_in(fw_quote($q));
    return count($b) > 1 ? ucfirst(fw_what($b)) . ' still need ' . $by . ' answers.' : 'The CEO\'s brief, task #' . $b[0]['id'] . ' ' . fw_in(fw_name($b[0]['task'])) . ', still needs ' . $by . ' answer.';
}
function fw_open_work(array $ids, bool $running, bool $turn, bool $jason): string
{
    if (!$ids) return '';
    $w = 'task' . (count($ids) > 1 ? 's ' : ' ') . fw_list($ids);
    return 'This ticket ' . ($running ? 'is working ' . $w . ' now.' : 'works ' . $w . ' first' . ($turn ? '.' : ', when its turn comes.')) . ' It then waits for ' . ($jason ? 'you' : 'Jason') . '.';
}
function fw_open_staff(array $b): string
{
    return 'Only Jason can answer, with Record ruling on his own login. He can do that now.' . ($b ? ' If ' . (count($b) > 1 ? 'a brief' : 'the brief') . ' must change or isn\'t needed, press Ask the Project Manager.' : ' If you need anything else on this ticket, press Ask the Project Manager.');
}
/** Why Status is greyed (Pending only): in the box, and the control's title. */
function fw_status_why(bool $jason): string { return 'Status is greyed while this ticket waits for ' . ($jason ? 'you' : 'Jason') . ': nobody can mark it done.'; }
function close7_wait(bool $jason, string $date): string { return 'With no ruling from ' . ($jason ? 'you' : 'him') . ', this ticket closes on ' . $date . ' at the earliest. Nothing is approved by that.'; }

/** Ask the Project Manager: its form's note, what the page says when it is done, and the line it writes. */
function fw_ask_note(array $b, bool $turn): string { return 'This adds a task for the Project Manager. It runs ' . fw_when($turn) . '. The ticket then waits for Jason again' . ($b ? ', unless the brief was withdrawn.' : '.'); }
const FW_ASKED = 'Added as a task for the Project Manager.';
function fw_ask_line(int $task): string { return 'asked the Project Manager, task #' . $task; }
/** Add a task, while he hasn't answered. */
function fw_add_note(bool $turn): string { return 'The ticket works this task ' . fw_when($turn) . ', then waits for Jason again.'; }
/** …and in both forms, its own sentence. */
function close7_restart(): string { return 'The 7 days then start again.'; }

// ---- the greyed controls on a brief ----
function fw_run_why(): string { return 'Only ' . FW_THREE . ' can run or withdraw the CEO\'s brief to Jason. If it must change or isn\'t needed, press Ask the Project Manager, above.'; }
/** After he has answered, for everyone but him, until the task is Done. */
const FW_ANSWERED_WD = 'Jason has answered this brief. Withdrawing it would drop the answer.';
const FW_ANSWERED_RUN = 'Only ' . FW_THREE . ' can run this task again.';
/** Tier V's own "Answer the escalation" task: nobody withdraws it. */
const FW_TIER5_WD = 'Nobody can withdraw this task: only Jason\'s ruling, on his own login, closes a Tier V question.';
function fw_undo_wd_why(): string { return 'Only ' . FW_THREE . ' can undo the withdrawal of a brief to Jason.'; }
const FW_CLOSED_WHY = 'It is closed: reopen it first';   // live's own words
const FW_CLOSED_FOLD = 'Run and Withdraw task are greyed: the ticket is closed. Reopen it first.';
const FW_UNDO_OWN_WHY = 'Only Jason can undo his own ruling.';
/** Undo on his own ruling: what the panel says after "Why undo it? (kept on the thread)", and the line it writes. Another ruling's Undo keeps live's words. */
const FW_UNDO_ASK = 'Why undo it? (kept on the thread) The question waits for you again. Work already done with your words is not undone.';
function close7_undo(): string { return ' The ticket stays Closed.'; }
/** $done: tasks already Done with his words. $new: the CEO's task that holds the question again, where none could go back. */
function fw_undone(array $b, string $why, array $done = [], int $new = 0): string
{
    return 'Jason took his ruling back (why: ' . fw_stop($why) . '). ' . ucfirst(fw_what($b)) . ' waits for him again' . ($new ? ', in task #' . $new : '') . '.' . ($done ? ' Work already done with his words is not undone: task' . (count($done) > 1 ? 's ' : ' ') . fw_list($done) . '.' : '');
}

// ---- Record ruling ----
function fw_form_note(string $v, array $b, bool $turn): string
{
    return ['own' => 'Recorded on your own login, this is your answer. ' . (!$b ? 'It closes the question.' : (count($b) > 1 ? 'Only that brief\'s task runs with your words, ' . ($turn ? 'now' : fw_when(false)) . '. The ticket then waits for your answer to the other' . (count($b) > 2 ? 's' : '') . '.' : 'The brief\'s task then runs with your words' . ($turn ? '.' : ' ' . fw_when(false) . '.'))),
        'own_other' => 'Kept on the ticket as their words. It isn\'t your answer, and the ticket still needs your own ruling.',
        'relay' => 'Only Jason\'s own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: {link}. What you record here is kept with your name on it: it isn\'t his approval, and the ticket still needs his own ruling.'][$v];
}
/** The same notes on the Closed ticket. */
function close7_form_note(string $v, array $b, bool $answered = false): string
{
    if ($answered && $v === 'relay') return 'Jason has already recorded his ruling on his own login. What you record here is kept with your name on it: it isn\'t his approval.';
    return ['own' => 'Recorded on your own login, this is your answer. The ticket is closed: press Reopen after it, and ' . ($b ? 'the brief\'s task runs with your words.' : 'the CEO gets your words.'),
        'own_other' => 'Kept on the ticket as their words. It isn\'t your answer.',
        'relay' => 'Only Jason\'s own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: {link}. Then press Reopen. What you record here is kept with your name on it: it isn\'t his approval.'][$v];
}
/** Why it is recorded: filled in by the server for his own answer, never asked. */
function fw_form_why(array $b, int $task = 0): string { return $b ? 'It answers the CEO\'s brief, task #' . ($task ?: $b[0]['id']) : 'It answers the question on this ticket'; }

/**
 * A ruling's thread line, after "Applied (page, {who}): ruling: ". $mark is set by the server from the login, never from a typed name. His words are kept exactly as typed, here and in the run's packet.
 * $state: 'waits' (he hasn't answered), 'closed' (Closed, and he hasn't), 'answered' (he has). The CEO's own relay never asks for him again (C5: he is never asked twice).
 */
function fw_ruling(string $mark, string $by, string $iso, string $words, string $why, string $who, string $link = '', string $state = 'waits', string $cite = ''): string
{
    $m = $mark === 'own' ? ', on his own login' : ($mark === 'own_other' ? ', recorded by Jason' : ', passed on by ' . $who); $still = $state === 'waits' ? ', and the ticket still waits for his own ruling.' : '.';
    $end = $mark === 'own' ? '' : ($mark === 'own_other' ? '. Jason recorded it as someone else\'s words: it isn\'t his answer' . $still
        : '. Kept on the ticket: it isn\'t Jason\'s approval' . ($who === 'the CEO' ? ' on this ticket.' : $still . ($state === 'answered' ? '' : ' If this is Jason\'s answer, ask him to record it himself: ' . $link)));
    return 'by ' . $by . ', ' . $iso . $m . ': "' . $words . '"' . ($cite !== '' ? ' (cite: ' . $cite . ')' : '') . ' (why: ' . fw_stop($why) . ')' . $end;
}
/** …and the end of his own when the ticket is Closed. */
function close7_ruling_end(): string { return '. The ticket is closed: Reopen puts his words to use.'; }

// ---- the wait ends ----

/** The move back, by the system. It starts "The wait is over", never live's "The action is done": a task only added or withdrawn is nothing done. $left: the briefs still waiting after it. */
function fw_over(string $how, string $who, array $b, bool $turn, array $left = [], int $task = 0): string
{
    $W = mb_strtoupper(mb_substr($who, 0, 1)) . mb_substr($who, 1); $one = 'the CEO\'s brief (task #' . ($b[0]['id'] ?? 0) . ')'; $order = $turn ? '' : ' The ticket takes its place in the queue\'s order again.';
    $none = 'Since the CEO last asked, ' . ($who === 'Jason' ? 'he' : 'Jason') . ' has recorded no ruling on it on his own login';
    $now = !$left && !in_array($how, ['asked', 'added'], true) ? 'The wait is over: ' : 'The wait is over for now: ';
    return $now . ['ruling' => 'Jason answered ' . $one . ' on his own login. Its task runs with his words ' . fw_when($turn) . '.' . ($left ? ' The ticket then waits for his answer to ' . (count($left) > 1 ? 'the others' : 'task #' . $left[0]['id']) . '.' : ''),
        'ruling_q' => 'Jason answered the question on his own login, and it is closed.' . $order,
        'run' => $W . ' pressed Run on ' . $one . '. It runs ' . fw_when($turn) . '. ' . $none . '.',
        'withdrawn' => $W . ' withdrew ' . ($who === 'the CEO' ? 'the brief to Jason (task #' . ($b[0]['id'] ?? 0) . ')' : $one) . '. ' . $none . ', and nothing was approved in his name.' . $order,
        'asked' => $W . ' asked the Project Manager (task #' . $task . '). That task runs ' . fw_when($turn) . '. The ticket then waits for Jason again' . ($b ? ', unless the brief was withdrawn.' : '.'),
        'added' => $W . ' added a task (#' . $task . '). It runs ' . fw_when($turn) . '. The ticket then waits for Jason again.'][$how];
}

/** He answers while another task is open (the ticket isn't Pending, so no status moves): the system's line. */
function fw_answered_open(array $b, bool $turn): string { return $b ? 'Jason answered the CEO\'s brief (task #' . $b[0]['id'] . ') on his own login. Its task runs with his words ' . fw_when($turn) . '.' : 'Jason answered the question on his own login, and it is closed.'; }

// ---- the 7-day close ----

/** The thread's reason, after "Closed: no reply: ". */
function close7_reason(array $b): string { return 'Jason recorded no ruling on his own login in 7 days for ' . fw_what($b) . '. Nothing was approved. Reopen takes the ticket back to Diagnosing.'; }
/** The box on the Closed ticket, a paragraph each; the first is bold. {link} is the ticket's own address. */
function close7_box(array $b, string $q, bool $jason): array
{
    $was = !$b ? 'It waited for ' . ($jason ? 'your' : 'his') . ' ruling on the question: ' . fw_in(fw_quote($q)) : (count($b) > 1 ? 'It waited for ' . ($jason ? 'your' : 'his') . ' answers to ' . fw_what($b) . '.' : 'It waited for ' . ($jason ? 'your' : 'his') . ' answer to the CEO\'s brief, task #' . $b[0]['id'] . ' ' . fw_in(fw_name($b[0]['task'])) . '.');
    $use = $b ? (count($b) > 1 ? 'each answered brief\'s task runs with ' : 'the brief\'s task runs with ') : 'the CEO gets ';
    return array_merge(['Closed after 7 days: ' . ($jason ? 'you' : 'Jason') . ' recorded no ruling on ' . ($jason ? 'your' : 'his') . ' own login in that time. Nothing was approved.', $was], $jason ? fw_box_asks($b) : [],
        [$jason ? 'You can still answer. Press Record ruling first, then Reopen: ' . $use . 'your words.' : 'Jason can still answer. He records his ruling on his own login first: {link}. Then press Reopen: ' . $use . 'his words.',
        'Reopened without ' . ($jason ? 'your' : 'his') . ' ruling, the ticket goes back to Diagnosing and waits for ' . ($jason ? 'you' : 'him') . ' again.']);
}
/** …after he has recorded his ruling on it. $b: the briefs he answered. $left: those he has not. */
function close7_answered(array $b, string $when, bool $jason, array $left = [], bool $turn = false): array
{
    $h = $jason ? 'your' : 'his'; $many = count($b) > 1;
    return ['Closed after 7 days with no ruling. ' . ($jason ? 'You have' : 'Jason has') . ' recorded ' . $h . ' ruling' . ($many ? 's' : '') . ' since, on ' . $h . ' own login: ' . $when . '.',
        'Press Reopen to put ' . $h . ' words to use. The ticket goes back to Diagnosing, and ' . (!$b ? 'a task for the CEO runs' : ($many ? 'the briefs\' tasks (' . fw_list(array_column($b, 'id')) . ') run' : 'the brief\'s task (#' . $b[0]['id'] . ') runs')) . ' with ' . $h . ' words' . ($turn ? '.' : ' when the ticket\'s turn comes.')
        . ($left ? ' The ticket then waits for ' . $h . ' answer to ' . (count($left) > 1 ? 'the others' : 'task #' . $left[0]['id']) . '.' : '')];
}

/** Reopen (C5b), only on a ticket closed with no ruling from Jason: its own reason, never live's "The same problem was reported again", which stays on every other ticket; then what the system does with his ruling, or without one. */
function fw_reopened(string $why): string { return 'Reopened: ' . $why; }
function fw_reopened_ruling(array $b, bool $turn): string { return (count($b) > 1 ? 'Jason\'s rulings go to ' : 'Jason\'s ruling goes to ') . fw_what($b) . (count($b) > 1 ? '. Their tasks run' : '. Its task runs') . ' with his words ' . fw_when($turn) . '.'; }
/** Tier V with no brief task: code adds the CEO's task, once. */
function fw_reopened_q(int $task, bool $ruled, bool $turn): string { return $ruled ? 'The CEO\'s task #' . $task . ' carries Jason\'s ruling on the question. It runs with his words ' . fw_when($turn) . '.' : 'Jason has recorded no ruling on the question on his own login. The CEO asks him again with task #' . $task . ', which runs ' . fw_when($turn) . '. The ticket then waits for Jason again.'; }

// ---- the one reminder a brief ----

/** Its thread line, by the clock. $sent: FW_REMINDED, or the stated hold; '' when it failed, with $why. */
function fw_reminded(array $b, int $days, string $sent, string $why = ''): string
{
    return $sent !== '' ? 'Reminder sent to Jason: ' . fw_what($b) . ' has waited ' . $days . ' days for his ' . ($b ? 'answer' : 'ruling') . '. ' . $sent : 'The reminder to Jason was not delivered: ' . fw_stop($why) . '. It is tried again by itself.';
}
function close7_reminder_failed(): string { return ' The ticket doesn\'t close before a reminder is delivered.'; }

/** [subject, body before the button, the 7-day paragraph, the button]. $b: the one brief it is about, or [] with $q and $by, who escalated it. $others: other briefs waiting on the same ticket. $date: written out, with its zone. */
function fw_mail(string $no, string $subject, array $b, string $q, int $days, string $date, string $by = '', array $others = [], bool $turn = false): array
{
    return ['Decide: ' . $subject . ' (reminder)',
        'Decision (nothing changes on the site yet): ' . ($b ? 'the CEO\'s brief on ticket ' . $no . ' has waited ' . $days . ' days for your answer.' : 'ticket ' . $no . ' (Tier V) has waited ' . $days . ' days for your ruling.')
        . "\n\n" . ($b ? 'The CEO asks: ' . fw_in(fw_quote($b[0]['q'])) : 'The question, as ' . $by . ' escalated it: ' . fw_in(fw_quote($q)))
        . "\n\nAnswer on the ticket, with Record ruling. " . ($b ? 'The brief\'s task then runs with your words' . ($turn ? '.' : ' when the ticket\'s turn comes.') : 'Your ruling closes the question.') . ' A reply to this email moves nothing.'
        . ($others ? "\n\nThe ticket also waits for your answer to task" . (count($others) > 1 ? 's ' : ' ') . fw_list(array_column($others, 'id')) . (count($others) > 1 ? ', which each have their own reminder.' : ', which has its own reminder.') : '')
        . "\n\nNothing is approved without your own answer. This is the only reminder" . ($b ? ' for this brief.' : '.'),
        close7_mail($date), 'Answer on the ticket'];
}
function close7_mail(string $date): string { return 'With no ruling from you, the ticket closes on ' . $date . ' at the earliest. Nothing is approved by that, and you can reopen it.'; }

// ---- what the server answers when a greyed control is asked for directly ----
const FW_REFUSED = [
    'the action is done' => '"The action is done" can\'t be used while this ticket waits for Jason: only his ruling, on his own login, answers it.',
    'the higher tier acted (Tier V)' => '"The higher tier acted" can\'t be used on a Tier V question: only Jason\'s ruling, on his own login, closes it.',
    'merge' => 'Only ' . FW_THREE . ' can merge away a ticket that waits for Jason.',
    'finish the brief' => 'This brief can\'t be marked Done while it waits for Jason: only his ruling, on his own login, answers it.',
    'withdraw or merge, after he answered' => FW_ANSWERED_WD,
    'withdraw "Answer the escalation" (Tier V)' => FW_TIER5_WD,
    'undo his ruling, from Verifying on' => 'This ruling can\'t be undone once the ticket is Verifying, Resolved or closed after that. Record a new ruling instead.',
    'a late result, after his Undo' => 'Not applied: Jason took back the ruling this run used.',
    'closed, no reply' => 'Only the clock closes a ticket that waits for Jason.',
    'no brief chosen' => 'Choose which brief you are answering.',
];
