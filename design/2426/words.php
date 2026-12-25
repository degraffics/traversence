<?php
// #2426, the proposed words (design gate mockup): one function a line. mockup.php draws the page with these; the README's table is their output.
// $ended / $end: ['no' => 'TRV-…', 'status' => 'Resolved|Closed|Pending', 'merged' => 'TRV-…' or '', 'kind' => SupportQueue::PENDING's label, 'detail' => what it waits on]
declare(strict_types=1);

/** The turn's real end, in brackets. Merged comes first: a merged ticket keeps its old status. */
function turn_end(array $t): string
{
    if (($t['merged'] ?? '') !== '') return 'merged into ' . $t['merged'];
    if ($t['status'] === 'Pending') return 'Pending: ' . ($t['kind'] ?: 'a named action') . ($t['detail'] !== '' ? ', ' . rtrim(mb_strimwidth($t['detail'], 0, 200, '…'), '. ') : '');
    return $t['status'];
}

/** 1. The finished ticket's thread line. */
function turn_over(array $t, string $next): string
{
    $after = ($t['merged'] ?? '') !== '' ? '' : ($t['status'] === 'Pending' ? ' Once it resumes, it takes its place in the queue\'s order again.' : ' If it is reopened, it takes its place in the queue\'s order again.');
    return 'Its turn is over (' . turn_end($t) . '). Next: ' . $next . '.' . $after;
}

/** 2. The next ticket's thread line. $ended: every ticket whose turn just ended (one, or each the pause file named). What a Pending one waits on stays on its own thread. */
function turn_yours(array $ended): string
{
    $w = implode(' and ', array_map(fn ($t) => $t['no'] . '\'s turn is over (' . (($t['merged'] ?? '') === '' ? $t['status'] : turn_end($t)) . ')', $ended)) ?: 'The turn before it is over';
    return 'It is this ticket\'s turn. ' . $w . ', and this is next in the queue\'s order: Critical first, then highest tier, then soonest due, then oldest (Pending tickets are passed over). Its tasks can run now.';
}

/** 3. What follows "the support queue is paused: <why>" on a held ticket's Queued task. $nos: the TRV- numbers with the turn; null when they can't be read; [] when the pause names none. */
function turn_held(?array $nos): string
{
    if ($nos === null) return ' (it is another ticket\'s turn; only tasks on the ticket with the turn can run)';
    if (!$nos) return ' (no ticket has a turn, so no tasks run)';
    return count($nos) === 1 ? ' (it is ' . $nos[0] . '\'s turn; only its tasks can run)' : ' (it is the turn of ' . implode(' and ', $nos) . '; only their tasks can run)';
}
