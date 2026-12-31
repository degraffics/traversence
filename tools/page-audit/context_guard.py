#!/usr/bin/env python3
"""The builder context guard (support move 1158, sm-builder-context; R6, decisions/0183 §5): a builder hands off at a handoff point before
it runs long, by code, never by its own judgment.

Why: on 2026-12-31 four of five builders ran to 300-510k context ($11-25 each), because each gate No-go sent the same builder back for
another round; a builder told to stop at 150k stopped at 169k for $2.57. 0183 §5's guard rail (a call costing over 2x its kind's norm
pauses only that call) is applied here where support_move.py records, so it pauses only that session.

1. refusal(): past REFUSE_K (170k), a session's new 'start', and a builder's build-type record (BUILD_KINDS), are refused with the hand-off
   line. A gate's record (--gate) is never refused, nor the kinds a builder hands off with (question, answer, result, end).
2. handoff_task(): when a gate records a No-go on a builder's release and that builder is past NOGO_K (150k), the No-go's own record
   carries the hand-off (one per builder session and ticket): its note ends with the hand-off line, so the ticket's thread line says it,
   and the record names the builder in handoff_for.
   Why in the No-go's line and not a task of its own (Release & QA, move 1192): the site applies a 'record' move through
   SupportRun::onSessionRecord as a thread line only; typed actions (task_add) are read only from a 'result' move (applyResult ->
   applyActions), and a result answers an existing site task (task id on that ticket), which a gate's No-go record has none of. So no
   path in releases/support-moves.json opens a task from a record; the session manager reads the hand-off line on the thread.

Where the context comes from: the session API (claude-code-remote get_session, external_metadata.context_usage) is a tool of the session
itself, not reachable from the shell support_move.py runs in, and it read 0 used tokens at a session's start. So the context is the value
the session passes (--context <k>, from get_session or the app's meter), else the latest one that session recorded. A builder's build-type
record with neither is refused: builders must pass it.
Stated assumption, measured: a builder's --context is its true context. unmeasured() lists builder records that carry none (zero once this
is live; `support_move.py context-check` prints it), and the session manager's own reading (R6: it checks every working session's usage)
is the comparison when it records a session's context with --context on that session's ticket.
"""
import re

REFUSE_K = 170    # thousands of tokens: past it, no new start and no build-type record (R6's 200k, less the room a hand-off takes)
NOGO_K = 150      # past it, a gate's No-go on the builder's release opens a fresh builder, not another round
BUILD_KINDS = ('start', 'decision', 'action', 'files', 'release')   # a builder's building records; never: question, answer, result, end
NOGO_VERDICTS = ('nogo', 'changes')   # a gate's No-go; design's "changes" sends the release back the same way
HANDOFF_ROLE = 'Session manager'


def is_builder(role):
    return bool(re.search(r'\bbuilder\b', str(role or ''), re.I))


def _ses(s):
    return str(s or '').strip().replace('cse_', 'session_')


def recorded(moves, session):
    """Pure: the latest context (k) a session recorded on any move, else None."""
    s, best = _ses(session), None
    if not s:
        return None
    for m in moves or []:
        if _ses(m.get('session')) == s and m.get('context_k') is not None:
            if best is None or int(m.get('n') or 0) >= best[0]:
                best = (int(m.get('n') or 0), int(m['context_k']))
    return best[1] if best else None


def context_of(moves, session, passed=None):
    """Pure: (k, source): the value passed, else the session's latest recorded one, else (None, '')."""
    if passed is not None:
        return int(passed), 'passed'
    r = recorded(moves, session)
    return (r, 'recorded') if r is not None else (None, '')


def handoff_file(ticket, key, release=''):
    return 'handoffs/%s-%s.md' % (str(key or ticket or '<ticket>').strip(), str(release or '<release>').strip())


def handoff_line(ticket, key, release=''):
    return 'hand off: write %s and ask the session manager for a fresh builder' % handoff_file(ticket, key, release)


def refusal(moves, kind, role, session, ticket=0, key='', context=None, gate=''):
    """Pure: '' when the record may go, else the refusal. A gate's record never refused."""
    if str(gate or '').strip():
        return ''
    builder = is_builder(role)
    if kind != 'start' and not (builder and kind in BUILD_KINDS):
        return ''
    k, _ = context_of(moves, session, context)
    if k is None:
        return ('a builder passes its context: --context <k> (thousands of tokens, from get_session\'s context_usage or the app\'s meter); '
                'past %dk its build records are refused (R6, support move 1158)' % REFUSE_K) if builder else ''
    if k > REFUSE_K:
        return ('%s is at %dk context, past %dk: %s' % (_ses(session) or 'this session', k, REFUSE_K, handoff_line(ticket, key)))
    return ''


def thread_records(moves, ticket=0, key=''):
    """Pure: the flat record moves on one support ticket (its number and key linked as support_gates.linked links them)."""
    import support_gates
    ids, keys = support_gates.linked(moves or [], ticket or '', key)
    return [m for m in moves or [] if m.get('event') == 'record'
            and (support_gates.ticket_of(m) in ids or str(m.get('key') or '').strip() in keys)]


def builders(moves, ticket=0, key=''):
    """Pure: the sessions that recorded a builder's start on the ticket, in order."""
    out = []
    for m in thread_records(moves, ticket, key):
        s = _ses(m.get('session'))
        if m.get('kind') == 'start' and is_builder(m.get('role')) and s and s not in out:
            out.append(s)
    return out


def handed_off(m):
    """Pure: the builder sessions a record already handed off (handoff_for: one id, or a list)."""
    h = m.get('handoff_for')
    return [_ses(x) for x in (h if isinstance(h, list) else [h]) if x]


def handoff_task(moves, ticket=0, key='', verdict=''):
    """Pure: [(builder session, hand-off sentence)] for each builder on the ticket past NOGO_K, after a gate's No-go; [] otherwise.
    One per builder session and ticket. The caller puts the sentences at the end of the No-go's own note (its thread line on the site)
    and the builders in its handoff_for: the site opens no task from a record (see the module's note)."""
    if str(verdict or '') not in NOGO_VERDICTS:
        return []
    done = {b for m in thread_records(moves, ticket, key) for b in handed_off(m)}
    out = []
    for b in builders(moves, ticket, key):
        k = recorded(moves, b)
        if k is None or k <= NOGO_K or b in done:
            continue
        out.append((b, 'Hand-off for the %s: builder %s is at %dk context, past %dk, so no further round from that session: it writes '
                       '%s and the %s starts a fresh builder from it.' % (HANDOFF_ROLE.lower(), b, k, NOGO_K, handoff_file(ticket, key), HANDOFF_ROLE.lower())))
    return out


def unmeasured(moves, since_n=0):
    """Pure: builder records of a build kind, after move since_n, that carry no context (the stated assumption's measure: zero once
    builders pass it)."""
    return [m for m in moves or [] if m.get('event') == 'record' and int(m.get('n') or 0) > int(since_n or 0) and is_builder(m.get('role')) and m.get('kind') in BUILD_KINDS
            and m.get('context_k') is None and not m.get('gate')]
