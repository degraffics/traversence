<?php
// #2445, the proposed words (design gate mockup, round 2): one function a line or a box. mockup.php draws the pages and the emails with these; the README lists them.
// Every sentence about the 7-day close is in a function whose name starts with close7_, so it can be taken out without touching another line.
// $b: the CEO's briefs still waiting, [['id' => 452, 'task' => 'Decision Brief to Jason: …', 'q' => his question], …]. [] means a Tier V question with no brief task: $q is that question.
// $turn: this ticket has the turn (SupportRun::paused($ticketId, $pdo) === ''), whether or not the queue is paused.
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
/** "the CEO's brief (task #452)", "the CEO's 2 briefs (tasks #452 and #460)", "the question on this ticket". */
function fw_what(array $b): string
{
    if (!$b) return 'the question on this ticket';
    $n = array_map(fn ($x) => '#' . $x['id'], $b); $last = array_pop($n);
    return $n ? 'the CEO\'s ' . count($b) . ' briefs (tasks ' . implode(', ', $n) . ' and ' . $last . ')' : 'the CEO\'s brief (task ' . $last . ')';
}
function fw_when(bool $turn): string { return $turn ? 'now' : 'when this ticket\'s turn comes'; }

/** What it waits on (pending_detail; live cuts the shown line at 200 characters, so several briefs give their numbers only). */
function fw_detail(array $b, string $q = ''): string
{
    if (!$b) return 'his ruling on the question: ' . fw_in($q);
    return count($b) > 1 ? 'his answers to ' . fw_what($b) : 'his answer to the CEO\'s brief, task #' . $b[0]['id'] . ' ' . fw_in(fw_name($b[0]['task']));
}
/** The reason of the move into Pending, by the system. */
function fw_pend(): string { return 'nothing else on this ticket is unfinished, and nothing is approved without Jason\'s own answer'; }

// ---- the waiting box ----

/** Staff: who can answer, and what they can do. */
function fw_box_staff(array $b): string { return 'Only Jason can answer this, with Record ruling on his own login. ' . ($b ? 'If ' . (count($b) > 1 ? 'a brief' : 'the brief') . ' must change or isn\'t needed, press Ask the Project Manager.' : 'If you need anything else on this ticket, press Ask the Project Manager.'); }
/** Jason: the question, a line a brief (a Tier V question is in the line above already). */
function fw_box_asks(array $b): array { return array_map(fn ($x) => (count($b) > 1 ? 'Task #' . $x['id'] . ', the CEO asks: ' : 'The CEO asks: ') . fw_in(fw_quote($x['q'])), $b); }
function fw_box_jason(array $b, bool $turn): string
{
    return 'Answer here, with Record ruling. A reply to an email moves nothing. '
        . (!$b ? 'Your ruling closes the question.' : (count($b) > 1 ? 'You answer one brief at a time.' : 'The brief\'s task then runs with your words' . ($turn ? '.' : ' ' . fw_when(false) . '.')));
}
/** Why Status is greyed: in the box, and the control's title. */
function fw_status_why(bool $jason): string { return 'Status is greyed until ' . ($jason ? 'you answer' : 'he answers') . ': nobody can mark this done while it waits.'; }
function close7_wait(bool $jason, string $date): string { return 'With no ruling from ' . ($jason ? 'you' : 'him') . ', this ticket closes on ' . $date . ' at the earliest. Nothing is approved by that.'; }

/** Ask the Project Manager: its form's note, and the lines it writes. */
function fw_ask_note(array $b, bool $turn): string { return 'This adds a task for the Project Manager. It runs ' . fw_when($turn) . '. The ticket then waits for Jason again' . ($b ? ', unless the brief was withdrawn.' : '.'); }
function fw_ask_line(int $task): string { return 'asked the Project Manager, task #' . $task; }
/** Add a task, while it waits. */
function fw_add_note(bool $turn): string { return 'The ticket works this task ' . fw_when($turn) . ', then waits for Jason again.'; }

// ---- the greyed controls on a brief ----
function fw_run_why(bool $box): string { return 'Only ' . FW_THREE . ' can run or withdraw the CEO\'s brief to Jason' . ($box ? '. If it must change or isn\'t needed, press Ask the Project Manager, above' : ''); }
function fw_undo_wd_why(): string { return 'Only ' . FW_THREE . ' can undo the withdrawal of a brief to Jason'; }
const FW_CLOSED_WHY = 'It is closed: reopen it first';   // live's own words
const FW_CLOSED_FOLD = 'Run and Withdraw task are greyed: the ticket is closed. Reopen it first.';
const FW_UNDO_OWN_WHY = 'Only Jason can undo his own ruling';
/** The panel's question, for a ruling. */
function fw_undo_ask(bool $own): string { return 'Why undo it? ' . ($own ? 'Your' : 'The') . ' words no longer go to any run that hasn\'t started, and the ticket stays where it is. (kept on the thread)'; }

// ---- Record ruling ----
function fw_form_note(string $v, array $b, bool $turn): string
{
    return ['own' => 'Recorded on your own login, this is your answer. ' . (!$b ? 'It closes the question.' : (count($b) > 1 ? 'Only that brief\'s task runs with your words, ' . ($turn ? 'now' : fw_when(false)) . '. The ticket then waits for your answer to the other.' : 'The brief\'s task then runs with your words' . ($turn ? '.' : ' ' . fw_when(false) . '.'))),
        'own_other' => 'Kept on the ticket as their words. It isn\'t your answer, and the ticket still waits for you.',
        'relay' => 'Only Jason\'s own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: {link}. What you record here is kept with your name on it: it isn\'t his approval, and the ticket still waits for him.'][$v];
}
/** The same notes on the Closed ticket. */
function close7_form_note(string $v, array $b): string
{
    return ['own' => 'Recorded on your own login, this is your answer. The ticket is closed: press Reopen after it, and ' . ($b ? 'the brief\'s task runs with your words.' : 'the CEO gets your words.'),
        'own_other' => 'Kept on the ticket as their words. It isn\'t your answer.',
        'relay' => 'Only Jason\'s own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: {link}. Then press Reopen. What you record here is kept with your name on it: it isn\'t his approval.'][$v];
}
/** Why it is recorded: filled in by the server for his own answer, never asked. */
function fw_form_why(array $b, int $task = 0): string { return $b ? 'It answers the CEO\'s brief, task #' . ($task ?: $b[0]['id']) : 'It answers the question on this ticket'; }

/** A ruling's thread line, after "Applied (page, {who}): ruling: ". $mark is set by the server from the login, never from a typed name. */
function fw_ruling(string $mark, string $by, string $iso, string $words, string $why, string $who, string $link = '', bool $waits = true, string $cite = ''): string
{
    $m = $mark === 'own' ? ', on his own login' : ($mark === 'own_other' ? ', recorded by Jason' : ', passed on by ' . $who);
    $end = $mark === 'own' ? '' : ($mark === 'own_other' ? '. Jason recorded it as someone else\'s words: it isn\'t his answer' . ($waits ? ', and the ticket still waits for his own ruling.' : '.')
        : '. Kept on the ticket: it isn\'t Jason\'s approval' . ($waits ? ', and the ticket still waits for his own ruling' : '') . '. Ask him to record it himself: ' . $link);
    return 'by ' . $by . ', ' . $iso . $m . ': ' . fw_in($words) . ($cite !== '' ? ' (cite: ' . $cite . ')' : '') . ' (why: ' . fw_stop($why) . ')' . $end;
}
/** …and the end of his own when the ticket is Closed. */
function close7_ruling_end(): string { return '. The ticket is closed: Reopen puts his words to use.'; }

// ---- the wait ends ----

/** The move back, by the system. It starts "The wait is over", never live's "The action is done": a task only added or withdrawn is nothing done. $left: the briefs still waiting after it. */
function fw_over(string $how, string $who, array $b, bool $turn, array $left = [], int $task = 0): string
{
    $W = mb_strtoupper(mb_substr($who, 0, 1)) . mb_substr($who, 1); $one = 'the CEO\'s brief (task #' . ($b[0]['id'] ?? 0) . ')'; $order = $turn ? '' : ' The ticket takes its place in the queue\'s order again.';
    $none = ($who === 'Jason' ? 'He' : 'Jason') . ' has recorded no ruling on it on his own login since the CEO last asked';
    $now = !$left && !in_array($how, ['asked', 'added'], true) ? 'The wait is over: ' : 'The wait is over for now: ';
    return $now . ['ruling' => 'Jason answered ' . $one . ' on his own login. Its task runs with his words ' . fw_when($turn) . '.' . ($left ? ' The ticket then waits for his answer to ' . (count($left) > 1 ? 'the others' : 'task #' . $left[0]['id']) . '.' : ''),
        'ruling_q' => 'Jason answered the question on his own login, and it is closed.' . $order,
        'run' => $W . ' pressed Run on ' . $one . '. It runs ' . fw_when($turn) . '. ' . $none . '.',
        'withdrawn' => $W . ' withdrew ' . ($who === 'the CEO' ? 'the brief to Jason (task #' . ($b[0]['id'] ?? 0) . ')' : $one) . '. ' . $none . ', and nothing was approved in his name.' . $order,
        'asked' => $W . ' asked the Project Manager (task #' . $task . '). That task runs ' . fw_when($turn) . '. The ticket then waits for Jason again' . ($b ? ', unless the brief was withdrawn.' : '.'),
        'added' => $W . ' added a task (#' . $task . '). It runs ' . fw_when($turn) . '. The ticket then waits for Jason again.'][$how];
}

// ---- the 7-day close ----

/** The thread's reason, after "Closed: no reply: ". */
function close7_reason(array $b): string { return 'Jason recorded no ruling on his own login in 7 days for ' . fw_what($b) . '. Nothing was approved. Reopen takes the ticket back to Diagnosing.'; }
/** The box on the Closed ticket, a paragraph each; the first is bold. {link} is the ticket's own address. */
function close7_box(array $b, string $q, bool $jason): array
{
    $was = !$b ? 'It waited for ' . ($jason ? 'your' : 'his') . ' ruling on the question: ' . fw_in($q) : (count($b) > 1 ? 'It waited for ' . ($jason ? 'your' : 'his') . ' answers to ' . fw_what($b) . '.' : 'It waited for ' . ($jason ? 'your' : 'his') . ' answer to the CEO\'s brief, task #' . $b[0]['id'] . ' ' . fw_in(fw_name($b[0]['task'])) . '.');
    $use = $b ? (count($b) > 1 ? 'each answered brief\'s task runs with ' : 'the brief\'s task runs with ') : 'the CEO gets ';
    return array_merge(['Closed after 7 days: ' . ($jason ? 'you' : 'Jason') . ' recorded no ruling on ' . ($jason ? 'your' : 'his') . ' own login. Nothing was approved.', $was], $jason ? fw_box_asks($b) : [],
        [$jason ? 'You can still answer. Press Record ruling first, then Reopen: ' . $use . 'your words.' : 'Jason can still answer. He records his ruling on his own login first: {link}. Then press Reopen: ' . $use . 'his words.',
        'Reopened without ' . ($jason ? 'your' : 'his') . ' ruling, the ticket goes back to Diagnosing and waits for ' . ($jason ? 'you' : 'him') . ' again.']);
}
/** …after he has recorded his ruling on it. $left: the briefs he has not answered. */
function close7_answered(array $b, string $when, bool $jason, array $left = []): array
{
    $h = $jason ? 'your' : 'his';
    return ['Closed after 7 days with no ruling. ' . ($jason ? 'You have' : 'Jason has') . ' recorded ' . $h . ' ruling since, on ' . $h . ' own login: ' . $when . '.',
        'Press Reopen to put ' . $h . ' words to use. The ticket goes back to Diagnosing, and ' . ($b ? 'the brief\'s task (#' . $b[0]['id'] . ')' : 'a task for the CEO') . ' runs with ' . $h . ' words when the ticket\'s turn comes.'
        . ($left ? ' The ticket then waits for ' . $h . ' answer to ' . (count($left) > 1 ? 'the others' : 'task #' . $left[0]['id']) . '.' : '')];
}

/** Reopen (C5b): its own reason, never live's "The same problem was reported again"; then what the system does with his ruling, or without one. */
function fw_reopened(string $why): string { return 'Reopened: ' . $why; }
function fw_reopened_ruling(array $b, bool $turn): string { return 'Jason\'s ruling goes to ' . fw_what($b) . '. Its task runs with his words ' . fw_when($turn) . '.'; }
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
function fw_mail(string $no, string $subject, array $b, string $q, int $days, string $date, string $by = '', array $others = []): array
{
    return ['Decide: ' . $subject . ' (reminder)',
        'Decision (nothing changes on the site yet): ' . ($b ? 'the CEO\'s brief on ticket ' . $no . ' has waited ' . $days . ' days for your answer.' : 'ticket ' . $no . ' (Tier V) has waited ' . $days . ' days for your ruling.')
        . "\n\n" . ($b ? 'The CEO asks: ' . fw_in(fw_quote($b[0]['q'])) : 'The question, as ' . $by . ' escalated it: ' . fw_in(fw_quote($q)))
        . "\n\nAnswer on the ticket, with Record ruling. A reply to this email moves nothing. " . ($b ? 'The brief\'s task then runs with your words when the ticket\'s turn comes.' : 'Your ruling closes the question.')
        . ($others ? "\n\nThe ticket also waits for your answer to task #" . implode(' and task #', array_column($others, 'id')) . ', which has its own reminder.' : '')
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
    'closed, no reply' => 'Only the clock closes a ticket that waits for Jason.',
    'no brief chosen' => 'Choose which brief you are answering.',
];
