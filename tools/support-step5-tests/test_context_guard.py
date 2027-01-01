#!/usr/bin/env python3
"""Support move 1158 (sm-builder-context; R6, decisions/0183 §5): the builder context guard in support_move.py record.
Past 170k a session's start and a builder's build records are refused with the hand-off line; a gate's record never is; a builder passes
--context; a gate's No-go on a builder past 150k carries one hand-off line for the session manager in its own note (the site opens no task
from a record: move 1192).
    python3 tools/support-step5-tests/test_context_guard.py"""
import json, os, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
import support_move as sm  # noqa: E402
import context_guard as cg  # noqa: E402

fails = 0
B, B2, QA = 'session_BUILDER0001', 'session_BUILDER0002', 'session_REVIEWQA001'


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


def fresh():
    return {'moves': [{'n': 1, 'event': 'new', 'key': 'sm-x', 'subject': 's'}]}


HAND = 'hand off: write handoffs/sm-x-<release>.md and ask the session manager for a fresh builder'

# 1. the refusal
d = fresh()
ok('a builder start without --context is refused, saying to pass it', '--context <k>' in refused(lambda: sm.add_record(d, 'start', 'build', 'builder', B, key='sm-x')))
ok('a builder start at 40k goes', not refused(lambda: sm.add_record(d, 'start', 'build', 'builder', B, key='sm-x', context=40)))
ok('a later builder record with no --context uses its recorded 40k and goes', not refused(lambda: sm.add_record(d, 'files', 'files', 'Builder', B, key='sm-x')))
ok('at exactly 170k it still goes', not refused(lambda: sm.add_record(d, 'action', 'PR open', 'Builder', B, key='sm-x', context=170)))
for kind in ('start', 'decision', 'action', 'files', 'release'):
    r = refused(lambda: sm.add_record(d, kind, 'more', 'Builder', B, key='sm-x', context=171))
    ok('past 170k a builder %s is refused with the hand-off line' % kind, HAND in r and '171k' in r)
n0 = len(d['moves'])
ok('past 170k, recorded once, a later build record without --context is still refused (the session\'s latest)',
   d['moves'].append({'n': 99, 'event': 'record', 'kind': 'end', 'session': B, 'role': 'Builder', 'key': 'sm-x', 'context_k': 210}) is None
   and HAND in refused(lambda: sm.add_record(d, 'release', 'zip', 'Builder', B, key='sm-x')))
for kind in ('question', 'answer', 'result', 'end'):
    ok('past 170k a builder may still hand off with %s' % kind, not refused(lambda: sm.add_record(d, kind, 'handing off', 'Builder', B, key='sm-x', context=220)))
ok('past 170k any session\'s new start is refused', HAND in refused(lambda: sm.add_record(d, 'start', 'x', 'Session manager', 'session_SMANAGER01', key='sm-x', context=180)))
ok('a non-builder decision past 170k goes (only a builder\'s build records are guarded)', not refused(lambda: sm.add_record(d, 'decision', 'x', 'Project Manager', 'session_PMPMPMPM01', key='sm-x', context=300)))
ok('a non-builder needs no --context', not refused(lambda: sm.add_record(d, 'start', 'x', 'Release & QA', 'session_NOCTX00001', key='sm-x')))
ok('the refusal names the ticket when no key', 'handoffs/77-<release>.md' in cg.refusal([], 'start', 'Builder', B, 77, '', 200))

# a gate reviewer's decision is never refused, at any context
d = fresh()
sm.add_record(d, 'start', 'build', 'builder', B, key='sm-x', context=60)
ok('a gate reviewer\'s decision past 170k is never refused',
   not refused(lambda: sm.add_record(d, 'decision', 'reviewed', 'Release & QA', QA, key='sm-x', context=400, gate='build', verdict='go', sha='a' * 40)))
ok('the guard never reads a gate as build-type', cg.refusal(d['moves'], 'decision', 'Builder', B, 0, 'sm-x', 500, gate='build') == '')

# 2. the hand-off on a No-go
d = fresh()
sm.add_record(d, 'start', 'build', 'Builder', B, key='sm-x', context=90)
sm.add_record(d, 'release', 'zip sent', 'Builder', B, key='sm-x', context=140)
before = len(d['moves'])
sm.add_record(d, 'decision', 'tests fail', 'Release & QA', QA, key='sm-x', gate='build', verdict='nogo')
ok('a No-go on a builder at 140k (not past 150k): no hand-off, the builder goes another round', len(d['moves']) == before + 1)
sm.add_record(d, 'files', 'round two', 'Builder', B, key='sm-x', context=160)
before = len(d['moves'])
g = sm.add_record(d, 'decision', 'still failing', 'Release & QA', QA, key='sm-x', gate='build', verdict='nogo')
h = d['moves'][-1]
ok('a No-go on a builder at 160k: one move, the gate record itself (no separate record the site would show as a line only)', len(d['moves']) == before + 1 and h['n'] == g)
ok('the No-go\'s note keeps its gate words and ends with the hand-off line, naming the builder, its context and the hand-off file',
   h['note'].startswith('Gate build: No-go. still failing') and 'Hand-off for the session manager: builder %s is at 160k' % B in h['note']
   and 'handoffs/sm-x-<release>.md' in h['note'] and h['note'] == h['evidence'])
ok('the No-go names the builder it handed off', h['handoff_for'] == [B])
ok('the record carries no typed actions (the site reads actions only from a result)', 'actions' not in h)
ok('the No-go stays the gate\'s own record (session, role, gate, verdict)', h['session'] == QA and h['role'] == 'Release & QA' and h['gate'] == 'build' and h['verdict'] == 'nogo')
before = len(d['moves'])
sm.add_record(d, 'decision', 'again', 'Tier 4 executive', 'session_TIERFOURX1', key='sm-x', gate='tier4', verdict='nogo')
ok('a second No-go for the same builder opens no second hand-off', len(d['moves']) == before + 1 and 'Hand-off' not in d['moves'][-1]['note'] and 'handoff_for' not in d['moves'][-1])
before = len(d['moves'])
sm.add_record(d, 'decision', 'fine', 'Release & QA', QA, key='sm-x', gate='build', verdict='go', sha='b' * 40)
ok('a Go opens no hand-off', len(d['moves']) == before + 1)
ok('the No-go builder past 170k is now refused its next round', HAND in refused(lambda: sm.add_record(d, 'files', 'round three', 'Builder', B, key='sm-x', context=175)))
sm.add_record(d, 'start', 'fresh builder', 'Builder', B2, key='sm-x', context=15)
sm.add_record(d, 'decision', 'design changes', 'Designer', 'session_DESIGNER01', key='sm-x', gate='design', verdict='changes')
ok('a fresh builder at 15k is not handed off by a later design "changes"', not [m for m in d['moves'] if B2 in (m.get('handoff_for') or [])])

# by ticket number, linked to the key
d = {'moves': [{'n': 1, 'event': 'new', 'key': 'sm-y'}, {'n': 2, 'event': 'number', 'ticket': 55, 'key': 'sm-y'}]}
sm.add_record(d, 'start', 'build', 'Builder', B, key='sm-y', context=155)
sm.add_record(d, 'decision', 'no', 'Release & QA', QA, ticket=55, gate='build', verdict='nogo')
ok('a No-go by ticket number finds the builder who started by key', d['moves'][-1].get('handoff_for') == [B] and d['moves'][-1]['ticket'] == 55)

# the stated assumption's measure
moves = [{'n': 5, 'event': 'record', 'kind': 'start', 'role': 'Builder', 'session': B},
         {'n': 6, 'event': 'record', 'kind': 'start', 'role': 'Builder', 'session': B2, 'context_k': 10},
         {'n': 7, 'event': 'record', 'kind': 'end', 'role': 'Builder', 'session': B},
         {'n': 8, 'event': 'record', 'kind': 'decision', 'role': 'Release & QA', 'session': QA}]
ok('unmeasured(): builder build records with no context, after the given move', [m['n'] for m in cg.unmeasured(moves)] == [5] and cg.unmeasured(moves, 5) == [])

# the command line, on a local copy (nothing pushed)
with tempfile.TemporaryDirectory() as t:
    f = os.path.join(t, 'm.json')
    json.dump({'moves': [{'n': 1, 'event': 'new', 'key': 'sm-x'}]}, open(f, 'w'))
    env = dict(os.environ)
    old = sm.FILE
    sm.FILE = f
    try:
        r = refused(lambda: sm.send(lambda dd: sm.add_record(dd, 'start', 'b', 'builder', B, key='sm-x', context=190), 'x', local=True))
    finally:
        sm.FILE = old
    ok('send --local: refused past 170k, nothing written', HAND in r and len(json.load(open(f))['moves']) == 1)
cli = subprocess.run([sys.executable, os.path.join(HERE, '..', 'page-audit', 'support_move.py'), 'record', 'start', '--key', 'sm-x', '--note', 'b',
                      '--role', 'builder', '--session', B, '--context', '300', '--local'], capture_output=True, text=True,
                     env=dict(os.environ, CLAUDE_CODE_REMOTE_SESSION_ID=B))   # support move 1011: a start names the session running it
ok('the command line refuses it with the hand-off line', cli.returncode != 0 and 'hand off: write handoffs/sm-x-' in cli.stderr)

print('%d failed' % fails)


def test_all_checks_pass():
    """pytest's view of the checks above, run as the module loads (sm-main-tests-2: no sys.exit at collection)."""
    assert fails == 0, '%d failed' % fails


if __name__ == '__main__':
    sys.exit(1 if fails else 0)
