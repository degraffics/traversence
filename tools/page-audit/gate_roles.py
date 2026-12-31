#!/usr/bin/env python3
"""tools/page-audit/gate_roles.py — the one rule for which --role a stage gate's Go may carry (#22833's ticket).

release_send.gates() takes a Go only from the role here, and queue.py's `record … --gate` refuses at record time a role it won't take,
naming the accepted form, so a Go is never recorded and then silently ignored (move 22813, role release-qa, sat an hour on PR #2970).
Test: tools/workflow-tests/test_gate_role_accepted.py.
"""
import re

# 'Release & QA', 'Release and QA', 'Release & QA Engineering Lead' and the lane slugs 'release-qa', 'release-qa-lead'
RELEASE_QA = re.compile(r'release[\s_-]*(?:&|and)?[\s_-]*qa', re.I)

ACCEPTED = {
    'build': "--role release-qa (or 'Release & QA'): the Release & QA Engineering Lead",
    'tier4': '--role <the executive>: cto, cio, cfo, …',
}


def problem(gate, role):
    """Pure: '' when release_send takes a Go on this gate from this role, else why not and the accepted form."""
    role = str(role or '').strip()
    if gate == 'build' and not RELEASE_QA.search(role):
        return 'the build gate is the Release & QA Engineering Lead\'s, recorded as %r; use %s' % (role or 'no role', ACCEPTED['build'])
    if gate == 'tier4' and not role:
        return 'the tier4 gate names its executive; use %s' % ACCEPTED['tier4']
    return ''


SESSION = re.compile(r'session_[A-Za-z0-9]{8,64}')


def voided(moves):
    """Pure (support move 1011): the support n of each start (gates() shape) a void record takes back, counted only from the session the
    start names or the session manager (support_gates.voided's rule, for moves already in gates() shape)."""
    from support_gates import SESSION_MANAGER, sess_id
    starts = {str(m.get('support_n')): sess_id(m.get('session')) for m in moves
              if m.get('support_n') and (m.get('record') or {}).get('kind') == 'start'}
    out = set()
    for m in moves:
        t = str((m.get('record') or {}).get('voids') or '')
        who = sess_id(m.get('session'))
        if t in starts and who and (who == starts[t] or who in SESSION_MANAGER):
            out.add(t)
    return out


def builder_problem(gate, maker, moves, ticket):
    """Pure (the PM's addition to move 22833's ticket; R3a): '' unless a planning, build or tier4 gate is being recorded by the ticket's
    builder, the session that recorded a start on it (release_send.builder_problem's rule), which release_send would never count."""
    if gate not in ('planning', 'build', 'tier4'):
        return ''
    me = SESSION.search(str(maker or '').replace('cse_', 'session_'))
    if not me:
        return ''
    gone = voided(moves)   # support move 1011
    for m in moves:
        if m.get('support_n') and str(m['support_n']) in gone:
            continue
        if str(m.get('id')) == str(ticket) and (m.get('record') or {}).get('kind') == 'start' and me.group(0) in str(m.get('session') or ''):
            return ('the %s gate is never the builder\'s: %s recorded the start on #%s (move %s); another session records it' % (
                gate, me.group(0), ticket, m.get('n')))
    return ''
