<?php
// #2456 release 2a, the proposed words (design gate mockup): the one reminder Jason gets when a ticket has waited 2 days for his answer. One function a line; mockup.php draws the pages with these; the README lists them by state.
// It uses fw_in, fw_quote, fw_what, fw_list and fw_when of design/2445/words.php (release 1), unchanged.
// $b: the one brief this reminder is about, ['id' => 503, 'q' => its question], or [] for a Tier V question with no brief. $since, $until, $when: a moment as 2026-12-25T15:04:30Z, which the thread draws in the reader's own zone.
// $key: the reminder's own key (support-remind:<ticket>:<brief>:<asked line>). $why: the route's own reason. $pulse: its Pulse route is "delivered". Every line is by the clock unless it says otherwise.
declare(strict_types=1);

const FR_KIND = 'A decision still waiting for you';
const FR_KIND_SAYS = 'One reminder for each question on a support ticket that has waited 2 days for your answer, with the link to answer on (decisions/0184 §2).';
const FR_KIND_EMAIL = 'Only Jason (the Founder) gets this one. It always comes by email, because it is sent only when a ticket waits for his answer.';   // every staff login sees the row; live's reason, "it's about your account's safety", isn't true of it
const FR_BUTTON = 'Answer on the ticket';
const FR_ONLY = 'The site sends no other reminder unless he is asked again.';
const FR_SENT = 'In his Pulse; email accepted by the mail server.';

function fr_what(array $b): string { return fw_what($b ? [$b] : []); }
function fr_stop(string $s): string { return rtrim(trim($s), '. '); }
function fr_pulse(bool $pulse): string { return $pulse ? ' The reminder is in his Pulse, but only its email counts as delivery.' : ''; }

// ---- 1. the email ----

/** The question's first sentence; what is in brackets shows as (…), as fw_short does: a condition isn't dropped silently, and a task's title (#503's says "never sent to Jason") is never his subject. */
function fr_subject(string $q): string
{
    $w = (string) preg_replace('/\([^)]*\)/u', '(…)', fw_quote($q));
    return 'Decide: ' . mb_strimwidth(preg_match('/^.*?[?.](?=\s|$)/us', $w, $m) ? $m[0] : $w, 0, 130, '…') . ' (reminder)';
}
/** [subject, body]; the button is FR_BUTTON. $since is written out with its zone (an email can't draw the site's time element). $by: who escalated it (Tier V). Three paragraphs, the same whatever else waits on the ticket (move 22054). */
function fr_mail(string $no, array $b, string $q, string $since, string $by = ''): array
{
    $ask = fw_in(fw_quote($b['q'] ?? $q));
    return [fr_subject($b['q'] ?? $q), 'Decision (nothing changes on the site yet): ' . ($b ? 'the CEO asks, ' . $ask : 'only you can decide this (Tier V). ' . mb_strtoupper(mb_substr($by, 0, 1)) . mb_substr($by, 1) . ' escalated it: ' . $ask)
        . "\n\nIt has waited for your answer on ticket " . $no . ' since ' . $since . '. This is the only reminder for this question.'
        . "\n\nAnswer on the ticket, on your own login, with Record ruling. A reply to this email moves nothing and approves nothing."];
}
/** [title, body] of the push, this kind only: the subject and the first paragraph, not live's first 240 characters. */
function fr_push(array $mail): array { return [$mail[0], explode("\n\n", $mail[1])[0]]; }
/** The footer, this kind only: live's says "because of your choices", and his email can't be turned off. In the card its last words are a link and no address shows; the plain-text part spells the address out. */
const FR_FOOTER = 'You get this email because a question on a support ticket has waited at least 2 days for your answer. This kind always comes by email.';
const FR_FOOTER_MORE = 'Change its push';
const FR_FOOTER_URL = 'https://traversence.com/admin/dashboard/comms';

// ---- 2. the thread's lines ----

/** Delivered, the first time. */
function fr_sent(array $b, string $since): string { return 'Reminder sent to Jason: ' . fr_what($b) . ' has waited for his ' . ($b ? 'answer' : 'ruling') . ' since ' . $since . '. ' . FR_SENT . ' ' . FR_ONLY; }
/** How a held or failed line opens. $hand: the message id of the reminder the CEO sent by hand, which the site has taken over; '' for the site's own. */
function fr_open(array $b, string $hand): string { return $hand === '' ? 'The reminder to Jason about ' . fr_what($b) : 'The reminder the CEO sent Jason by hand (message ' . $hand . ') about ' . fr_what($b); }
/** Held by message control: not delivered yet. $second: it is the resend that is held. */
function fr_held(array $b, string $why, string $until, bool $pulse = true, bool $second = false, string $hand = ''): string
{
    return fr_open($b, $hand) . ($second ? ' was due to go once more, by email only, and it' : '') . ' is not delivered yet: its email is held (' . fr_stop($why) . ').' . fr_pulse($pulse)
        . ' The site tries the email again by itself until ' . $until . '. If it still hasn\'t gone then and the question still waits for him, the CEO gets a task to tell him another way.';
}
/** …and it went. */
function fr_held_sent(array $b): string { return 'The held reminder to Jason about ' . fr_what($b) . ' has now gone. ' . FR_SENT . ' ' . FR_ONLY; }
/** The first send failed. */
function fr_failed(array $b, string $why, bool $pulse = true, string $hand = ''): string
{
    return fr_open($b, $hand) . ' was not delivered: its email failed (' . fr_stop($why) . ').' . fr_pulse($pulse) . ' If the question still waits for him, the site sends the email once more. If that isn\'t delivered either, the CEO gets a task to tell him another way.';
}
/** …and the second was delivered: the email alone, on the same message (one Pulse message, no second push). */
function fr_resent(array $b): string { return 'The email of the reminder to Jason about ' . fr_what($b) . ' was sent once more, and this time it was delivered. ' . FR_SENT . ' ' . FR_ONLY; }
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
/** …or it expired before it went (held or failed: fr_held and fr_failed, with $hand). */
function fr_hand_expired(array $b, string $id): string { return 'The reminder the CEO wrote for Jason by hand (message ' . $id . ') was never sent: it expired. If the question still waits for him, the site sends its own reminder about ' . fr_what($b) . '.'; }
/** By the site, right after the question is answered or ends another way while the CEO's task is open. $how: 'answered', 'withdrawn' (a brief only), 'merged' (into $no), 'closed'. Only the first says he answered. */
function fr_moot(array $b, int $task, string $how = 'answered', string $no = ''): string
{
    $w = fr_what($b); $named = ', so nobody has to tell Jason about ' . $w . ' any more.';
    return 'Task #' . $task . ' is withdrawn: ' . ['answered' => 'Jason answered ' . $w . ' on his own login, so nobody has to tell him about it any more.', 'withdrawn' => $w . ' was withdrawn, so nobody has to tell Jason about it any more.',
        'merged' => 'the ticket was merged into ' . $no . $named, 'closed' => 'the ticket was closed' . $named][$how];
}
/** By the site: an Undo of what ended the question brings the CEO's task back, while the reminder is undelivered. */
function fr_back(int $task): string { return 'The question waits for Jason again, and his reminder is still not delivered. The CEO has task #' . $task . ', to tell him another way.'; }
/** Undo of the site's own withdrawal, refused once he has answered. */
const FR_NO_UNDO = 'This can\'t be undone: Jason has answered, so nobody has to tell him.';
/** The CEO's late result on a task the site has withdrawn. $rec: what the CEO recorded (how, when and a reference; or, when the CEO didn't tell him, the CEO's own words); '' if nothing. */
function fr_late(int $task, string $rec): string { return 'The CEO\'s result on task #' . $task . ' came after the task was withdrawn. It changed nothing.' . (trim($rec) === '' ? '' : ' The CEO recorded: ' . trim($rec)); }
/** A message by hand the site skipped, once each. $why: 'has' (the reminder's id, and the question has its reminder), 'over' (the reminder's id or a -told one, and the question no longer waits), 'none' (a mistyped id, or an earlier asking's; -told ids too). */
function fr_skipped(string $id, string $why): string
{
    return 'The message ' . $id . ' the CEO wrote for Jason was not sent: ' . ['has' => 'this question already has its reminder', 'over' => 'the question no longer waits for him', 'none' => 'its id is not for any question waiting on this ticket now'][$why] . '.';
}

// ---- 3. the CEO's task ----

/** Its text (400 characters at most, SupportQueue::addTask): the name, a colon, what it asks. */
function fr_task(array $b, string $link): string
{
    return 'The CEO tells Jason another way: the reminder about ' . fr_what($b) . ' wasn\'t delivered. In chat, by Microsoft 365 email or in releases/batch.json, say it waits for his answer, given only on the ticket: ' . $link . '. Finish this task with how, when (UTC) and a reference (a link or message id). A reply to you approves nothing.';
}
/** Under it, in the task's fold, while it is open. $turn: this ticket has the turn. $running: the CEO's run has started. */
function fr_task_note(array $b, string $key, bool $turn = false, bool $running = false): string
{
    return ($running ? 'It is running now.' : ($turn ? 'It runs now.' : 'It runs when this ticket\'s turn comes. The CEO can finish it sooner.')) . ' A message in releases/batch.json needs the id ' . $key . '-told.'
        . ($b ? ' If Jason answers the CEO, the CEO records his words as passed on, withdraws the brief and doesn\'t ask him again.' : ' If Jason answers the CEO, the CEO records his words as passed on and doesn\'t ask him again. The question stays open on the ticket.');
}
/** What the page's top says it waits on, while this task is open. $alone: no other task is open and no other question waits. On Jason's own login it never says nobody else needs to act: he can still answer. */
function fr_top(int $task, bool $turn = false, bool $running = false, bool $jason = false, bool $alone = true): string
{
    return 'Waiting on: the CEO, to tell Jason another way that a question waits for his answer (task #' . $task . ', which ' . ($running ? 'is running now' : 'runs ' . fw_when($turn)) . ').' . ($alone && !$jason ? ' Nobody else needs to do anything.' : '');
}
/** Beside its greyed Withdraw, and the server's answer, for everyone but Jason. */
const FR_TASK_OFF = 'Only Jason (the Founder) can withdraw this task while his reminder is undelivered. The CEO finishes it by telling him; if the question is answered first, the site withdraws it.';
/** Done refused. $missing: any of 'how', 'when', 'ref'. */
function fr_need(array $missing): string
{
    $w = array_map(fn ($m) => ['how' => 'how Jason was told', 'when' => 'when (date and time, UTC)', 'ref' => 'a reference (a link or the message id)'][$m], $missing); $last = array_pop($w);
    return 'Not marked Done: give ' . ($w ? implode(', ', $w) . ' and ' : '') . $last . '.';
}
function fr_need_sent(string $id, string $why): string { return 'Not marked Done: message ' . $id . ' has not been delivered to Jason (' . fr_stop($why) . '). Finish this task once it is, or tell him another way.'; }
/** A message put in releases/batch.json with the reminder's own id: the site skipped it. (An id the site did try, held or failed, gets fr_need_sent.) */
function fr_need_told(string $id, string $key): string { return 'Not marked Done: message ' . $id . ' was not sent, because that is the reminder\'s own id. Send it again with the id ' . $key . '-told, or tell him another way.'; }
const FR_NOT_CEO = 'Only the CEO can finish this task: the CEO tells Jason, then records how, when and a reference.';
