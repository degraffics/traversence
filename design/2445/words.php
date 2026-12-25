<?php
// #2445, the proposed words (design gate mockup): one function a line. mockup.php draws the pages and the emails with these; the README lists them.
// Every sentence about the 7-day close is in a function whose name starts with close7_, so it can be taken out without touching another line.
declare(strict_types=1);

const FW_KIND = 'Requester reply (Jason)';                 // SupportQueue::PENDING['founder']
const FW_REMIND_KIND = 'A decision still waiting for you'; // the notice's name in Notify's kinds (the email's footer shows it)

const FW_REMINDED = 'In his Pulse; email accepted by the mail server.';   // SupportQueue::deliveredWords()'s, said of him

/** What it waits on (pending_detail). $briefs: [['id' => 452, 'task' => 'Decision Brief to Jason: …'], …]; or, for an escalation's open question, $q. */
function fw_detail(array $briefs, string $q = ''): string
{
    if ($q !== '') return 'his ruling on the question: "' . $q . '"';
    $w = array_map(fn ($b) => 'task #' . $b['id'] . ' "' . $b['task'] . '"', $briefs); $last = array_pop($w);
    return count($briefs) > 1 ? 'his answers to the CEO\'s ' . count($briefs) . ' briefs, ' . implode(', ', $w) . ' and ' . $last : 'his answer to the CEO\'s brief, ' . $last;
}

/** The reason of the move into Pending, by the system. */
function fw_pend(): string { return 'nothing else on this ticket is unfinished, and nothing is approved until Jason answers'; }

/** The move back, by the system. It starts "The wait is over: " for this kind (live's "The action is done" would be untrue when a task is only added or withdrawn). */
function fw_over(string $how, string $who, int $task, string $to = '', bool $paused = true): string
{
    $order = $paused ? ' The ticket takes its place in the queue\'s order again.' : '';
    $w = ['ruling' => 'Jason answered the CEO\'s brief (task #' . $task . ') on his own login. The task runs again with his words' . ($paused ? ' when this ticket\'s turn comes.' : ' now.'),
        'ruling_q' => 'Jason answered the question on his own login, and the escalation is closed.',
        'run' => $who . ' ran the CEO\'s brief again (task #' . $task . '). ' . ($who === 'Jason' ? 'He' : 'Jason') . ' has recorded no ruling on it.',
        'done' => $who . ' finished the CEO\'s brief (task #' . $task . '). Jason has recorded no ruling on it.',
        'withdrawn' => $who . ' withdrew the CEO\'s brief (task #' . $task . '). Jason recorded no ruling on it, and nothing was approved.',
        'added' => $who . ' added a task, so there is work to do. The CEO\'s brief (task #' . $task . ') still has no answer from Jason.'][$how];
    return 'The wait is over: ' . $w . $order;
}

/** A ruling's thread line, after "Applied (page, {who}): ruling: ". $mark is set by the server from the login, never from a typed name. */
function fw_ruling(string $mark, string $by, string $iso, string $words, string $why, string $who, bool $waits = true, string $cite = ''): string
{
    $m = $mark === 'own' ? ', on his own login' : ($mark === 'own_other' ? ', recorded by Jason' : ', passed on by ' . $who);
    $end = $mark === 'own' ? '' : ($mark === 'own_other' ? '. Jason recorded it as someone else\'s words: it isn\'t his answer' : '. Kept on the ticket only: it isn\'t Jason\'s approval');
    return 'by ' . $by . ', ' . $iso . $m . ': "' . $words . '"' . ($cite !== '' ? ' (cite: ' . $cite . ')' : '') . ' (why: ' . $why . ')' . ($end !== '' ? $end . ($waits ? ', and the ticket still waits for his own ruling.' : '.') : '');
}

/** The greyed Run on a brief, and the greyed Status control. */
function fw_run_why(): string { return 'Only the CEO, the Project Manager and Jason (the Founder) can run the CEO\'s brief to Jason'; }
function fw_done_why(int $task): string { return '"The action is done" can\'t be used while the CEO\'s brief waits for Jason. The way on: Jason records his ruling on his own login, or task #' . $task . ' is run again or withdrawn'; }

/** The line under "Waiting on", and the 7-day one, its own paragraph. */
function fw_way(bool $founder, int $task): string { return $founder ? 'Your answer goes in Record ruling. The brief\'s task runs again with your words, and the ticket goes back into the queue.' : fw_done_why($task) . '.'; }
function close7_wait(): string { return 'With no answer in 7 days, this ticket closes with a note. Nothing is approved by that.'; }

/** Record ruling's note: on Jason's own login, on his login for someone else's words, and for anyone else. */
function fw_form_note(string $v, bool $closed = false): string
{
    return ['own' => $closed ? 'Recorded on your own login, this is your answer. The ticket is closed, so your words reach the brief\'s task once it is reopened.' : 'Recorded on your own login, this is your answer. The brief\'s task runs again with your words, and the ticket goes back into the queue.',
        'own_other' => 'Kept on the ticket as their words. It isn\'t your answer' . ($closed ? '.' : ', and the ticket still waits for you.'),
        'relay' => $closed ? 'This ticket closed with no answer from Jason. What you record here is kept with your name on it: it isn\'t his approval. Only a ruling on his own login answers the brief.' : 'This ticket waits for Jason\'s own ruling, recorded on his own login. What you record here is kept with your name on it: it isn\'t his approval, and the ticket still waits for him.'][$v];
}
function fw_form_why(int $task): string { return 'It answers the CEO\'s brief, task #' . $task; }

/** The 7-day close: the thread's reason (after "Closed: no reply: "), and the note on the Closed ticket, a sentence each. */
function close7_reason(int $task): string { return 'No answer came from Jason to the CEO\'s brief (task #' . $task . ') in 7 days. Nothing was approved. Reopen takes the ticket back to Diagnosing.'; }
function close7_note(array $b, bool $founder): array
{
    return ['Closed after 7 days: no answer came from Jason to the CEO\'s brief, task #' . $b['id'] . ' "' . $b['task'] . '". Nothing was approved.',
        'Reopen takes the ticket back to Diagnosing. If the brief still has no answer, the ticket waits for Jason again.',
        $founder ? 'You can still answer. Record ruling keeps your words, and they reach the brief\'s task once the ticket is reopened.' : 'Jason can still answer: a ruling he records on his own login is kept, and reaches the brief\'s task once the ticket is reopened.'];
}

/** The reminder's thread line, by the clock. $sent: FW_REMINDED, or the stated hold; '' when it failed, with $why. */
function fw_reminded(int $task, int $days, string $sent, string $why = ''): string
{
    return $sent !== '' ? 'Reminder sent to Jason: the CEO\'s brief (task #' . $task . ') has waited ' . $days . ' days for his answer. ' . $sent : 'The reminder to Jason was not delivered: ' . $why . '. It is tried again by itself.';
}
function close7_reminder_failed(): string { return ' The ticket doesn\'t close before a reminder is delivered.'; }

/** The CEO's question as the reminder quotes it: his own opening words are the reminder's too, so they aren't said twice. */
function fw_quote(string $nextStep): string { return trim((string) preg_replace(['/^Question to (Jason|the Founder)[^:]*:\s*/i', '/^Decision \(nothing changes on the site yet\)[:.…]*\s*/i'], '', $nextStep)); }

/** The one reminder: [subject, body before the button, the 7-day paragraph, the button]. $q: the quoted question; $by: who escalated it, for a Tier V question. */
function fw_mail(string $no, string $subject, string $q, int $days, string $by = ''): array
{
    $brief = $by === '';
    return ['Decide: ' . $subject . ' (reminder)',
        'Decision (nothing changes on the site yet): ' . ($brief ? 'the CEO\'s brief on ticket ' . $no . ' has waited ' . $days . ' days for your answer.' : 'ticket ' . $no . ' (Tier V) has waited ' . $days . ' days for your ruling.')
        . "\n\n" . ($brief ? 'The CEO asked: ' : 'The question, as ' . $by . ' escalated it: ') . '"' . $q . '"'
        . "\n\nTo answer, open the ticket and press Record ruling. " . ($brief ? 'The brief\'s task then runs again with your words' : 'Your ruling closes the question') . ', and the ticket goes back into the queue. A reply to this email can\'t answer it: only a ruling from your own login does.'
        . "\n\nNothing is approved until you answer. This is the only reminder.",
        close7_mail(), 'Answer on the ticket'];
}
function close7_mail(): string { return 'With no answer, the ticket closes with a note 7 days after it began to wait. Nothing is approved by that, and you can reopen it.'; }
