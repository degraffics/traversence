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

/** "A", "A and B", "A, B and C". */
function turn_list(array $w): string { $last = array_pop($w); return $w ? implode(', ', $w) . ' and ' . $last : (string) $last; }

/** What a Pending · Other ticket waits on: its TRV- number where "#12" or "12" can be read, else as typed. $no: fn(int $id): string, '' when it can't be read. */
function turn_detail(string $kind, string $detail, callable $no): string
{
    return $kind === 'ticket' && preg_match('/^#?(\d+)$/', $detail, $m) ? ($no((int) $m[1]) ?: $detail) : $detail;
}

/** 2. The next ticket's thread line. $ended: every ticket whose turn just ended (one, or each the pause file named). What a Pending one waits on stays on its own thread. */
function turn_yours(array $ended): string
{
    $w = $ended ? turn_list(array_map(fn ($t) => $t['no'] . '\'s turn is over (' . (($t['merged'] ?? '') === '' ? $t['status'] : turn_end($t)) . ')', $ended)) : 'The turn before it is over';
    return 'It is this ticket\'s turn. Any task that is ready runs by itself now. ' . $w . ', and this is next in the queue\'s order.';
}

/**
 * 3. paused()'s whole text: "paused: <why>. <whose turn>". It ends in a full stop. $nos: the TRV- numbers with the turn; null when they can't be read;
 * [] when the pause names none. $ticket: false when paused() is asked of no ticket (sweep's own check, never shown), so it never says "this ticket".
 */
function turn_paused(string $why, ?array $nos, bool $ticket = true): string
{
    $why = rtrim($why); $why = preg_match('/[?!…]$/u', $why) ? $why : rtrim($why, '. ') . '.';
    if ($nos === []) return 'paused: ' . $why . ' No ticket has a turn; tasks run again once a release names a ticket or ends the pause.';
    $who = $nos === null ? 'It is another ticket\'s turn' : (count($nos) === 1 ? 'It is ' . $nos[0] . '\'s turn' : 'It is the turn of ' . turn_list($nos));
    return 'paused: ' . $why . ' ' . $who . '; ' . ($ticket ? 'this ticket\'s tasks run by themselves when its turn comes.' : 'other tickets\' tasks run by themselves when their turn comes.');
}

/** 4. agentLine(), on a ticket that is not paused: a stored pause reason is never shown; with no other reason it says "starting", as it does today. */
function turn_reason(string $next): string
{
    return strpos($next, 'Queued: the support queue is paused') === 0 ? '' : (string) preg_replace('/^Queued:\s*/', '', $next);
}
