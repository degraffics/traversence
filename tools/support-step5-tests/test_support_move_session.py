#!/usr/bin/env python3
"""The session door (Jason, 2026-12-24): support_move.py new (a session's request as a support ticket, through SupportIntake::receive('session'))
and support_move.py record (its records on that ticket: start, decision, action with links, end with its cost), their refusals, and queue.py's
note that its new opens or links its support ticket.
    python3 tools/support-step5-tests/test_support_move_session.py"""
import json, os, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
import support_move as sm  # noqa: E402

fails = 0


def ok(name, cond):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name)
    fails += 0 if cond else 1


def refused(fn):
    try:
        fn()
    except SystemExit as e:
        return str(e)
    return ''


d = {'moves': [{'n': 7, 'task': 1, 'ticket': 1, 'event': 'task_done', 'evidence': 'x', 'session': 's'}]}
n, k = sm.add_new(d, 'Ticket the  playbook fix', 'Ticket the playbook fix (Jason, 2026-12-24)', 'process', 'config/workflows', 'Session manager', 'session_SM',
                  done_when='the three items', asked_by='Jason', links=['https://github.com/degraffics/traversence/pull/2839', ' '])
m = d['moves'][-1]
ok('new: the next n, event new, its key, the fields the session map reads', n == 8 and m['event'] == 'new' and m['key'] == k and k.startswith('ses-')
   and m['subject'] == 'Ticket the playbook fix' and m['category'] == 'process' and m['area'] == 'config/workflows' and m['asked_by'] == 'Jason' and m['done_when'] == 'the three items')
ok('new: the links kept (blank ones dropped), the evidence names the session and role', m['links'] == ['https://github.com/degraffics/traversence/pull/2839'] and 'session_SM' in m['evidence'] and 'Session manager' in m['evidence'])
ok('new: no tier or priority given, none sent (the site flags them needs mapping)', 'tier' not in m and 'priority' not in m)
ok('new: the same session and subject give the same key (a move sent twice is one ticket)', sm.session_key('session_SM', 'Ticket the playbook fix') == k and sm.session_key('session_SM', 'Another') != k)
n2, k2 = sm.add_new(d, 'Other', 'r', 'Issue', 'dashboard/support', 'Builder', 'session_B', tier=2, priority=3, key='my-key')
sm.add_new(d, 'About Work', 'r', 'process', 'config/workflows', 'R', 'session_W', work=2373)
ok('new --work: the Work ticket it is about is sent', d['moves'][-1]['work'] == 2373 and 'work' not in d['moves'][-2])
d['moves'].pop()
ok('new: an own key, tier and priority are sent as given', k2 == 'my-key' and d['moves'][-1]['tier'] == 2 and d['moves'][-1]['priority'] == 3)
ok('#2380: refused for a session: --tier 5 (Tier V only by escalation) and --priority 1 (Critical only on evidence), each with its reason',
   'Tier V only by escalation' in refused(lambda: sm.add_new(d, 's', 'r', 'Issue', 'a/b', 'R', 's', tier=5))
   and 'Critical only on evidence' in refused(lambda: sm.add_new(d, 's', 'r', 'Issue', 'a/b', 'R', 's', priority=1))
   and not refused(lambda: sm.add_new(d, 's4', 'r', 'Issue', 'dashboard/support', 'R', 's', tier=4, priority=2)))
d['moves'].pop()
ok('refused: no subject or request', 'subject' in refused(lambda: sm.add_new(d, ' ', 'r', 'Issue', 'a/b', 'R', 's')))
ok('refused: no role or session', 'role' in refused(lambda: sm.add_new(d, 's', 'r', 'Issue', 'a/b', '', 's')))
ok('refused: a category word the map has no rule for', 'category' in refused(lambda: sm.add_new(d, 's', 'r', 'misc', 'a/b', 'R', 's')))
ok('refused: an area that is not module/section', 'area' in refused(lambda: sm.add_new(d, 's', 'r', 'Issue', 'Config', 'R', 's')))
ok('refused: a tier or priority out of range', 'tier' in refused(lambda: sm.add_new(d, 's', 'r', 'Issue', 'a/b', 'R', 's', tier=6)) and 'priority' in refused(lambda: sm.add_new(d, 's', 'r', 'Issue', 'a/b', 'R', 's', priority=0)))
before = len(d['moves'])
r = sm.add_record(d, 'action', 'Queue move 20716; PR #2839 in main', 'Session manager', 'session_SM', key=k, links=['https://github.com/degraffics/traversence/pull/2839', 'queue move 20716'])
m = d['moves'][-1]
ok('record: by key, with its kind, note, role, session and links', r == 10 and (m['event'] == 'record' and m['kind'] == 'action' and m['key'] == k and 'ticket' not in m and len(m['links']) == 2 and m['evidence']))
sm.add_record(d, 'end', 'Handed off', 'Session manager', 'session_SM', ticket=12, context=120, cost=4.567)
m = d['moves'][-1]
ok('record end: by ticket id, its context and cost (rounded to cents)', m['ticket'] == 12 and m['context_k'] == 120 and m['cost_usd'] == 4.57)
ok('refused: an unknown kind', 'record is one of' in refused(lambda: sm.add_record(d, 'gossip', 'x', 'R', 's', ticket=1)))
ok('refused: no note', 'note' in refused(lambda: sm.add_record(d, 'start', ' ', 'R', 's', ticket=1)))
ok('refused: no ticket and no key', 'ticket' in refused(lambda: sm.add_record(d, 'start', 'x', 'R', 's')))
ok('refused: no role', 'role' in refused(lambda: sm.add_record(d, 'start', 'x', '', 's', ticket=1)))
ok('the record kinds are the site\'s (SupportIntake::RECORD_KINDS)', set(sm.RECORD_KINDS) == {'start', 'decision', 'question', 'answer', 'action', 'files', 'release', 'result', 'end'})
ok('nothing is added by a refusal', len(d['moves']) == before + 2)

# the command line, with --local on a copy of the file (nothing pushed)
with tempfile.TemporaryDirectory() as t:
    f = os.path.join(t, 'm.json')
    json.dump({'moves': []}, open(f, 'w'))
    old = sm.FILE
    sm.FILE = f
    try:
        sm.send(lambda dd: sm.add_new(dd, 'S', 'R', 'machinery', 'dashboard/support', 'Builder', 'session_B'), 'x', local=True)
        sm.send(lambda dd: sm.add_record(dd, 'start', 'begun', 'Builder', 'session_B', key=sm.session_key('session_B', 'S'), context=12), 'x', local=True)
    finally:
        sm.FILE = old
    got = json.load(open(f))['moves']
    ok('send --local writes the new move and its record, in order', [x['event'] for x in got] == ['new', 'record'] and got[1]['key'] == got[0]['key'] and got[1]['n'] == 2)
cli = subprocess.run([sys.executable, os.path.join(HERE, '..', 'page-audit', 'support_move.py'), 'record', 'gossip', '--ticket', '1', '--note', 'x', '--role', 'R', '--session', 's', '--local'], capture_output=True, text=True)
ok('the command line refuses an unknown record kind before anything is written', cli.returncode != 0 and 'invalid choice' in cli.stderr)
q = open(os.path.join(HERE, '..', 'page-audit', 'queue.py'), encoding='utf-8').read()
ok('queue.py new says the site opens or links its support ticket (SupportIntake::linkWork)', 'SupportIntake::linkWork' in q)
doc = open(os.path.join(HERE, '..', 'page-audit', 'support_move.py'), encoding='utf-8').read()
ok('support_move.py documents the session door (new and record)', 'support_move.py new --subject' in doc and 'support_move.py record (--ticket <id> | --key <key>)' in doc)
print('\n%d failed' % fails if fails else '\nall pass')


def test_all_checks_pass():
    """pytest's view of the checks above, run as the module loads (sm-main-tests-2: no sys.exit at collection)."""
    assert fails == 0, '%d failed' % fails


if __name__ == '__main__':
    sys.exit(1 if fails else 0)
