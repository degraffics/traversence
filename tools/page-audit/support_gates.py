#!/usr/bin/env python3
"""A release's gates read from its support ticket's thread, not the Work queue (Work #2334's first release, support key sm-work-2334;
decisions/0184 §1 and its Consequences' order of work, release-path fixes first; the ADR manager's limits, support move 489).

Jason, 2026-12-26 ~19:35 UTC: "You also need to stop using old work queue numbers, support queue numbers only." A release's release.json (and
its handover json) names its SUPPORT ticket; the gates (planning, adr, build, tier4, design) are recorded on that ticket's thread with

    support_move.py record decision (--ticket <support id> | --key <its key>) --gate planning|adr|build|tier4|design
                    --verdict go|nogo (design: approve|notpage|changes|reopen) [--sha <zip sha256 | PR head>] --role "<role>" --note "…"

and release_send.py (gates(), builder_problem(), retry_of()), merge_reviewed.py and `release_send.py preflight` read them here. This module
turns the thread's record moves into the shape gates() already reads ({n, id, session, at, record: {kind, body, role, gate, verdict, sha},
design: {kind}}), so the per-sha rule (#2625), the builder rule (#2578, move 22833) and each executive's own Tier 4 Go hold unchanged.

The switch (one release cycle, then support only): until GRACE_UNTIL a gate recorded on the Work queue (releases/queue-moves.json) before it
still counts beside the support thread (the thread's records order after the Work queue's, so a support No-go stops a Work Go). A Work ticket
in flight finds its support ticket by support_move.py new --work <id> (the key that move made). From GRACE_UNTIL on, only the support
thread counts, and a ticket whose gates sit only on the Work queue is refused with a pointer to support_move.py (pointer()).
Test: tools/workflow-tests/test_support_only_gates.py.
"""
import datetime, json, os, re, subprocess

SUPPORT = 'releases/support-moves.json'
NUMBERS = 'releases/support-numbers.json'   # written by the site (SupportQueue::publishNumbers; support key sm-key-number)
UTC = datetime.timezone.utc
# One release cycle (a day's batch, decisions/0179 rule 1) from the switch (2026-12-26 ~20:00 UTC): Work-queue gates stop counting here.
GRACE_UNTIL = datetime.datetime(2026, 12, 27, 20, 0, tzinfo=UTC)
OFFSET = 10 ** 7   # a support move's n, read after every Work-queue move (n < 10^7): the support thread's latest record wins
GATES = ('planning', 'adr', 'build', 'tier4')
DESIGN = ('approve', 'notpage', 'changes', 'reopen')
SESSION = re.compile(r'session_[A-Za-z0-9]{8,64}')
# Support move 1011: the session manager may void a start that names the wrong session (support_move.py record void); a handover adds the next one.
SESSION_MANAGER = ('session_01CXLi5i9BvotZMgLbweXvpN',)


def sess_id(s):
    """Pure: the session_… id in a session field ('Session (session_…)', 'cse_…'), else ''."""
    m = SESSION.search(str(s or '').replace('cse_', 'session_'))
    return m.group(0) if m else ''


def voided(smoves):
    """Pure (support move 1011): the n of every start a later void record takes back. A void counts only from the session the start
    names or the session manager, the same rule support_move.py add_void writes by, so a hand-edited void is ignored."""
    starts = {int(m.get('n') or 0): sess_id(m.get('session')) for m in smoves if m.get('event') == 'record' and m.get('kind') == 'start'}
    out = set()
    for m in smoves:
        if m.get('event') != 'record' or not m.get('voids'):
            continue
        try:
            t = int(m['voids'])
        except (TypeError, ValueError):
            continue
        who = sess_id(m.get('session'))
        if t in starts and who and (who == starts[t] or who in SESSION_MANAGER):
            out.add(t)
    return out


def now_utc():
    return datetime.datetime.now(UTC)


def in_grace(now=None):
    return (now or now_utc()) < GRACE_UNTIL


def at_of(m):
    try:
        return datetime.datetime.fromisoformat(str(m.get('at')).replace('Z', '+00:00'))
    except (ValueError, TypeError):
        return None


def digit_key(key):
    """Pure (support key sm-numeric-key, move 1147): an all-digit key is that ticket's number ('322' -> '322'), else ''. Records written as
    --key 322 before support_move.py turned it into --ticket (moves 1097, 1121, 1130, 1131) link to ticket 322 by it."""
    k = str(key or '').strip()
    return str(int(k)) if k.isdigit() and int(k) > 0 else ''


def ticket_of(m):
    """Pure: a move's ticket number as text: its ticket, else an all-digit key; '' when neither."""
    return str(m.get('ticket') or '') or digit_key(m.get('key'))


def linked(smoves, ticket, key='', work=True):
    """Pure: (ticket ids, keys) that name the same support ticket: the ticket's number, its key (given, or carried with the number on any move),
    and, during the switch (work=True), the keys of `support_move.py new --work <ticket>` (a Work ticket's support ticket)."""
    ids = {str(ticket)} if str(ticket or '').strip() not in ('', '0', 'None') else set()
    keys = {str(key).strip()} if str(key or '').strip() else set()
    if digit_key(key):
        ids.add(digit_key(key))
    for _ in range(2):   # a number and a key carried together link each other
        for m in smoves:
            t, k = str(m.get('ticket') or ''), str(m.get('key') or '').strip()
            if t and k and (t in ids or k in keys):
                ids.add(t); keys.add(k)
            if work and m.get('event') == 'new' and k and str(m.get('work') or '') in ids:
                keys.add(k)
    return ids, keys


def as_gate_move(m, tid):
    """Pure: a support record move in gates()' shape, on ticket tid."""
    rec = {'kind': m.get('kind'), 'body': str(m.get('note') or m.get('evidence') or ''), 'role': m.get('role') or ''}
    for f in ('gate', 'verdict', 'sha', 'tier4_roles', 'voids'):
        if m.get(f):
            rec[f] = m[f]
    out = {'n': OFFSET + int(m.get('n') or 0), 'id': tid, 'session': str(m.get('session') or ''), 'support_n': m.get('n'), 'record': rec}
    if m.get('at'):
        out['at'] = m['at']
    if m.get('gate') == 'design':   # DesignGate's verdict, as queue.py design wrote it
        out['design'] = {'kind': m.get('verdict')}
        del rec['gate']
    if m.get('tier4_roles'):
        out['tier4_roles'] = m['tier4_roles']
    return out


def thread(smoves, ticket, key='', now=None):
    """Pure: the support ticket's record moves (by its number or key) in gates()' shape, id = ticket, in move order."""
    ids, keys = linked(smoves, ticket, key, work=in_grace(now))
    gone = voided(smoves)   # support move 1011: a voided start is no one's start
    out = [as_gate_move(m, ticket) for m in smoves if m.get('event') == 'record' and int(m.get('n') or 0) not in gone
           and (ticket_of(m) in ids or str(m.get('key') or '').strip() in keys)]
    return sorted(out, key=lambda m: m['n'])


def all_records(smoves):
    """Pure: every support record move in gates()' shape, id = its ticket number (else the number its key is carried with, else the key)."""
    k2t = {}
    for m in smoves:
        if m.get('ticket') and m.get('key'):
            k2t[str(m['key']).strip()] = m['ticket']
    gone = voided(smoves)
    return [as_gate_move(m, m.get('ticket') or (int(digit_key(m.get('key'))) if digit_key(m.get('key')) else None) or k2t.get(str(m.get('key') or '').strip()) or m.get('key'))
            for m in smoves if m.get('event') == 'record' and int(m.get('n') or 0) not in gone]


def work_gate(m):
    return bool((m.get('record') or {}).get('gate') or m.get('design'))


def combine(work, support, now=None):
    """Pure: the moves gates() reads. During the switch the Work queue's moves recorded before GRACE_UNTIL, then the support thread's;
    after it, the support thread's only."""
    if not in_grace(now):
        return list(support)
    keep = [m for m in work if at_of(m) is None or at_of(m) < GRACE_UNTIL]
    return list(keep) + list(support)


def pointer(work, ticket, now=None):
    """Pure: '' during the switch or when the Work queue holds no gate on the ticket; else the refusal's pointer to the support thread."""
    if in_grace(now) or not any(work_gate(m) and str(m.get('id')) == str(ticket) for m in work):
        return ''
    return ('the gates on Work-queue #%s no longer count: since %s a release\'s gates are read from its support ticket only (Jason, 2026-12-26: '
            '"support queue numbers only"). Name the support ticket in release.json and the handover ("ticket": <support id>, "key": "<its key>"), '
            'then record each gate on it: python3 tools/page-audit/support_move.py record decision --ticket <support id> --gate '
            'planning|build|tier4|design --verdict go --sha <zip sha256> --role "<role>" --note "…" (find a Work ticket\'s support ticket: '
            'support_move.py find --work %s)' % (ticket, GRACE_UNTIL.strftime('%Y-%m-%d %H:%M UTC'), ticket))


def _main_json(cwd, path):
    r = subprocess.run(['git', 'show', 'origin/main:' + path], cwd=cwd, capture_output=True, text=True)
    try:
        if r.returncode == 0:
            return json.loads(r.stdout)
        return json.load(open(os.path.join(cwd, path)))
    except (ValueError, OSError, AttributeError, TypeError):
        return {}


def numbers(cwd):
    """Support key sm-key-number (move 577): the site's releases/support-numbers.json (SupportQueue::publishNumbers, written after each support
    move): [{id, no, status, key?, merged_into?}]; [] when it isn't on main yet."""
    d = _main_json(cwd, NUMBERS)
    t = d.get('tickets') if isinstance(d, dict) else None
    return [x for x in (t or []) if isinstance(x, dict) and str(x.get('id') or '').isdigit()]


def number_moves(nums):
    """Pure: each keyed ticket of the site's list as a link move {event: number, ticket, key}, the shape linked() joins a number and a key by."""
    return [{'event': 'number', 'ticket': int(x['id']), 'key': str(x['key'])} for x in nums if str(x.get('key') or '').strip()]


def key_number(nums, key):
    """Pure: the support ticket's id a key names in the site's list (None when the list doesn't name it)."""
    for x in nums:
        if str(x.get('key') or '').strip() == str(key or '').strip() and str(key or '').strip():
            return int(x['id'])
    return None


def read_main(cwd, path=SUPPORT):
    d = _main_json(cwd, path)
    moves = d.get('moves', []) if isinstance(d, dict) else []
    if path == SUPPORT and isinstance(moves, list):   # the numbers the site wrote back link each key to its ticket (no n: never applied, never a record)
        moves = list(moves) + number_moves(numbers(cwd))
    return moves if isinstance(moves, list) else []


def builder_problem(gate, maker, smoves, ticket, key=''):
    """Pure: the support twin of gate_roles.builder_problem: a planning, build or tier4 gate from the session that recorded the start on
    the support ticket is refused at record time."""
    if gate not in ('planning', 'build', 'tier4'):
        return ''
    me = SESSION.search(str(maker or '').replace('cse_', 'session_'))
    if not me:
        return ''
    for m in thread(smoves, ticket or '', key):
        if (m.get('record') or {}).get('kind') == 'start' and me.group(0) in str(m.get('session') or ''):
            return ('the %s gate is never the builder\'s: %s recorded the start on support ticket %s (move %s); another session records it'
                    % (gate, me.group(0), ticket or key, m.get('support_n')))
    return ''
