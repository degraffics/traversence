<?php
// #2445, the FIRST release's own words (queue moves 21970, 21975, 21976). With the functions of words.php it shares (the README's section 1 names them), this is all of the first release.
// No closing date, no reminder, no Ask the Project Manager, and nothing about who may Run or Withdraw. Nothing here is built on a task's title: the question is quoted.
// $b: the briefs he can answer, [['id' => 503, 'task' => …, 'q' => its question, 'had' => true once he has answered it and its task hasn't started], …]; [] is a Tier V question, $q.
declare(strict_types=1);

/** The box, only while the ticket is Pending for him, a paragraph each: [class, words]. {link} is the ticket's own address. */
function fw1_box(array $b, string $q, bool $jason, bool $turn): array
{
    $many = count($b) > 1; $ask = $b ? array_map(fn ($x) => ['q', 'Task #' . $x['id'] . ', the CEO asks: ' . fw_in(fw_quote($x['q']))], $b) : [['q', 'The question: ' . fw_in(fw_quote($q))]];
    $runs = !$b ? ($jason ? 'Your' : 'His') . ' ruling closes the question.' : ($many ? ($jason ? 'You answer' : 'He answers') . ' one brief at a time, and only that brief\'s task' : 'The brief\'s task') . ' then runs with ' . ($jason ? 'your' : 'his') . ' words ' . fw_when($turn) . '.';
    return array_merge([['hd', $jason ? 'This ticket waits for your answer. Nothing is approved until you record it here.' : 'This ticket waits for Jason\'s answer. Nothing is approved until he records it here.']], $ask, $jason
        ? [['', 'Answer on this page, with Record ruling. ' . $runs], ['', FW_NO_REPLY . ' This page: {link}']]
        : [['', 'Only Jason can answer, with Record ruling on his own login, on this page: {link}. ' . $runs], ['', FW_NO_REPLY]], [['sm', fw_status_why($jason)]]);
}
/** The form on his own login. A brief he has answered can be answered again until its task starts. */
function fw1_had(array $x): string { return !empty($x['had']) ? 'You have answered this. A new answer replaces it, until the task starts.' : ''; }
/** $boxed: the box above has already said when the task runs. */
function fw1_note(array $b, bool $turn, bool $boxed): string
{
    if (!$b) return 'Recorded on your own login, this is your answer.' . ($boxed ? '' : ' It closes the question.');
    $n = count(array_filter($b, fn ($x) => empty($x['had'])));
    return 'Recorded on your own login, this is your answer.' . ($boxed ? '' : (count($b) > 1 ? ' Only that brief\'s task runs with your words, ' . fw_when($turn) . '.' : ' The brief\'s task then runs with your words ' . fw_when($turn) . '.')) . (count($b) > 1 && $n === count($b) ? ' The ticket then waits for your answer to the other' . ($n > 2 ? 's' : '') . '.' : '');
}
/** Undo on a ruling from his own login: greyed for everyone, him included, with this reason beside it. $brief: false for a Tier V question. */
function fw1_undo_why(bool $jason, bool $brief, bool $started = false): string
{
    if ($started) return $jason ? 'Your own ruling can\'t be undone yet, and its task has already started with your words.' : 'Jason\'s own ruling can\'t be undone yet, and its task has already started with his words.';
    return $jason ? 'Your own ruling can\'t be undone yet. To change your answer, record a new ruling' . ($brief ? ' on the same brief before its task starts.' : ' on this ticket.')
        : 'Jason\'s own ruling can\'t be undone yet. To change his answer, he records a new ruling' . ($brief ? ' on the same brief before its task starts.' : ' on this ticket.');
}
/** Beside the status once the wait is over and the ticket is Escalated again: live's line would name the Tier IV executive and quote "The wait is over…" as the question. $words: the task runs with Jason's words. */
function fw1_escalated(int $task, bool $words, bool $turn): string { return 'Waiting on: task #' . $task . ', which runs' . ($words ? ' with Jason\'s words ' : ' ') . fw_when($turn); }
/** The line when a new answer replaces the one before it. */
function fw1_again(int $task, bool $turn): string { return 'Jason answered the CEO\'s brief (task #' . $task . ') again on his own login. This answer replaces the one before it, and the task runs with it ' . fw_when($turn) . '.'; }
/** What the server answers when it refuses. The first two also grey the page's own control, as its title. */
const FW1_REFUSED = [
    'the action is done' => '"The action is done" can\'t be used while this ticket waits for Jason: only his ruling, on his own login, answers it.',
    'the higher tier acted, at Tier V with his question open' => '"The higher tier acted" can\'t be used while a Tier V question is open: only Jason\'s ruling, on his own login, closes it.',
    'two briefs, none chosen' => 'Choose which brief you are answering.',
    'a brief that isn\'t open on this ticket' => 'That brief isn\'t waiting for an answer on this ticket. Reload the page and choose again.',
    'a new answer after the task has started' => 'This task has already started with your earlier answer, so this one was not recorded. Your words are still in the box: add a task to change what was done.',
];
