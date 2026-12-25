<?php
// #2456 release 2a, the proposed words (design gate mockup): the one reminder Jason gets when a ticket has waited 2 days for his answer. One function a line; mockup.php draws the pages with these; the README lists them by state.
// It uses fw_in, fw_quote, fw_what, fw_list and fw_when of design/2445/words.php (release 1), unchanged.
// $b: the one brief this reminder is about, ['id' => 503, 'q' => its question], or [] for a Tier V question with no brief. $since, $until, $when: a moment as 2026-12-25T15:04:30Z, which the thread draws in the reader's own zone.
// $why: the route's own reason. $pulse: its Pulse route is "delivered". Every line is by the clock unless it says otherwise.
declare(strict_types=1);

const FR_KIND = 'A decision still waiting for you';
const FR_KIND_SAYS = 'One reminder for each question on a support ticket that has waited 2 days for your answer, with the link to answer on (decisions/0184 §2).';
const FR_KIND_EMAIL = 'This one always comes by email: a ticket is waiting for you.';   // live's reason, "it's about your account's safety", isn't true of it
const FR_BUTTON = 'Answer on the ticket';
const FR_ONLY = 'The site sends no other reminder for this question.';
const FR_SENT = 'In his Pulse; email accepted by the mail server.';

function fr_what(array $b): string { return fw_what($b ? [$b] : []); }
function fr_stop(string $s): string { return rtrim(trim($s), '. '); }
function fr_pulse(bool $pulse): string { return $pulse ? ' It is in his Pulse.' : ''; }

// ---- 1. the email ----

/** The question's first sentence, without what is in brackets: a subject never quotes a task's title (#503's says "never sent to Jason"). */
function fr_subject(string $q): string
{
    $w = trim((string) preg_replace('/\s*\([^)]*\)/u', '', fw_quote($q)));
    return 'Decide: ' . mb_strimwidth(preg_match('/^.*?[?.](?=\s|$)/us', $w, $m) ? $m[0] : $w, 0, 130, '…') . ' (reminder)';
}
/** [subject, body]; the button is FR_BUTTON. $since is written out with its zone (an email can't draw the site's time element). $others: the task ids of his other waiting briefs. $turn: this ticket has the turn. */
function fr_mail(string $no, array $b, string $q, string $since, string $by = '', array $others = [], bool $turn = false): array
{
    return [fr_subject($b['q'] ?? $q), 'Decision (nothing changes on the site yet): a question on ticket ' . $no . ' has waited for your answer since ' . $since . '.'
        . "\n\n" . ($b ? 'The CEO asks: ' : 'Only you can decide it (Tier V). The question, as ' . $by . ' escalated it: ') . fw_in(fw_quote($b['q'] ?? $q))
        . "\n\nAnswer on the ticket, on your own login, with Record ruling. " . ($b ? 'The brief\'s task then runs with your words' . ($turn ? '.' : ' when the ticket\'s turn comes.') : 'Your ruling closes the question.') . ' A reply to this email moves nothing.'
        . ($others ? "\n\nThe ticket also waits for your answer to task" . (count($others) > 1 ? 's ' : ' ') . fw_list($others) . (count($others) > 1 ? '. Each has its own reminder.' : '. It has its own reminder.') : '')
        . "\n\nNothing is approved until you record your answer there. This is the only reminder for this question."];
}

// ---- 2. the thread's lines ----

/** Delivered, the first time. */
function fr_sent(array $b, string $since): string { return 'Reminder sent to Jason: ' . fr_what($b) . ' has waited for his ' . ($b ? 'answer' : 'ruling') . ' since ' . $since . '. ' . FR_SENT . ' ' . FR_ONLY; }
/** Held by message control: not delivered yet. $second: it is the resend that is held. */
function fr_held(array $b, string $why, string $until, bool $pulse = true, bool $second = false): string
{
    return 'The reminder to Jason about ' . fr_what($b) . ($second ? ' was sent once more, and it' : '') . ' is not delivered yet: its email is held (' . fr_stop($why) . ').' . fr_pulse($pulse)
        . ' The site tries the email again by itself until ' . $until . '. If it still hasn\'t gone then, the CEO gets a task to tell him another way.';
}
/** …and it went. */
function fr_held_sent(array $b): string { return 'The held reminder to Jason about ' . fr_what($b) . ' has now gone. ' . FR_SENT . ' ' . FR_ONLY; }
/** The first send failed. */
function fr_failed(array $b, string $why, bool $pulse = true): string
{
    return 'The reminder to Jason about ' . fr_what($b) . ' was not delivered: its email failed (' . fr_stop($why) . ').' . fr_pulse($pulse) . ' The site sends it once more. If that isn\'t delivered either, the CEO gets a task to tell him another way.';
}
/** …and the second was delivered. */
function fr_resent(array $b): string { return 'The reminder to Jason about ' . fr_what($b) . ' was sent once more, and this one was delivered. ' . FR_SENT . ' ' . FR_ONLY; }
/** Not delivered, for good: the CEO's task. $how: 'failed' (twice), 'held' (past $allowed, e.g. "30 minutes"), 'never' (a stated hold, no email route, no Founder login: it can't go). */
function fr_undelivered(array $b, string $how, string $why, int $task, bool $pulse = true, string $allowed = ''): string
{
    return 'The reminder to Jason about ' . fr_what($b) . ' was not delivered: ' . ['failed' => 'its email failed twice', 'held' => 'its email was still held after ' . $allowed . ', the time allowed', 'never' => 'its email can\'t go'][$how] . ' (' . fr_stop($why) . ').' . fr_pulse($pulse)
        . ' The site doesn\'t try it again. The CEO has task #' . $task . ', to tell him another way.';
}
/** The CEO's task is Done, by chat or Microsoft 365: the task's evidence, and the line. $how: "in chat", "by Microsoft 365 email". */
function fr_told(array $b, string $how, string $when, string $ref): string
{
    return 'The CEO told Jason ' . $how . ', ' . $when . ', that ' . fr_what($b) . ' waits for him. Reference: ' . fr_stop($ref) . ' (by the CEO\'s record; not checked by code). He was told; this is not his answer.';
}
/** …or by a message in releases/batch.json: code has read its delivery. */
function fr_told_message(array $b, string $id, string $when): string
{
    return 'The CEO told Jason by a message the site sent, ' . $when . ', that ' . fr_what($b) . ' waits for him. Reference: message ' . $id . '. ' . FR_SENT . ' He was told; this is not his answer.';
}
/** The CEO's reminder by hand (releases/batch.json), delivered: it is the one reminder. */
function fr_hand(array $b, string $since, string $id): string
{
    return 'Reminder sent to Jason by the CEO, by hand (message ' . $id . '): ' . fr_what($b) . ' has waited for his ' . ($b ? 'answer' : 'ruling') . ' since ' . $since . '. ' . FR_SENT . ' It counts as the one reminder: ' . lcfirst(FR_ONLY);
}
/** …not delivered (expired, held or failed): it doesn't count. */
function fr_hand_not(array $b, string $id, string $why): string
{
    return 'The CEO\'s reminder by hand to Jason (message ' . $id . ') was not delivered: ' . fr_stop($why) . '. It doesn\'t count, so the site sends its own reminder about ' . fr_what($b) . '.';
}
/** By the system, if he answers while the CEO's task is still open (a gap in the plan: README, "Open"). */
function fr_moot(array $b, int $task): string { return 'Jason answered ' . fr_what($b) . ' on his own login, so nobody has to tell him about it any more. Task #' . $task . ' is withdrawn.'; }

// ---- 3. the CEO's task ----

/** Its text (400 characters at most, SupportQueue::addTask): the name, a colon, what it asks. */
function fr_task(array $b, string $link): string
{
    return 'Tell Jason another way: the site\'s reminder about ' . fr_what($b) . ' was not delivered. Tell him it waits for his answer on ' . $link . ', in chat, by Microsoft 365 email or by a message in releases/batch.json. Then finish this task with how, when (UTC) and a reference (a link or the message id). A reply to you approves nothing.';
}
/** Beside its greyed Withdraw, and the server's answer, for everyone but Jason. */
const FR_TASK_OFF = 'Only Jason (the Founder) can withdraw this task while his reminder is undelivered. The CEO finishes it by telling him.';
/** Done refused. $missing: any of 'how', 'when', 'ref'. */
function fr_need(array $missing): string
{
    $w = array_map(fn ($m) => ['how' => 'how Jason was told', 'when' => 'when (date and time, UTC)', 'ref' => 'a reference (a link or the message id)'][$m], $missing); $last = array_pop($w);
    return 'Not marked Done: give ' . ($w ? implode(', ', $w) . ' and ' : '') . $last . '.';
}
function fr_need_sent(string $id, string $why): string { return 'Not marked Done: message ' . $id . ' has not been delivered to Jason (' . fr_stop($why) . '). Finish this task once it is, or tell him another way.'; }
const FR_NOT_CEO = 'Only the CEO can finish this task: the CEO tells Jason, then records how, when and a reference.';
