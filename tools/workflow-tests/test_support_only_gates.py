#!/usr/bin/env python3
"""tools/workflow-tests/test_support_only_gates.py — support move 476 (sm-support-only-gates): a release's gates live on its SUPPORT ticket.

Jason, 2026-12-26 ~19:35 UTC: "You also need to stop using old work queue numbers, support queue numbers only." Done when: a release names
its support ticket; release-send finds its gates on that ticket's thread; queue.py refuses new records with a pointer to support_move.py; a
release gated only on support sends, and one gated only on the Work queue after the switch is refused with a pointer.
  python3 tools/workflow-tests/test_support_only_gates.py   (exit 0: no check failed)
"""
import datetime, os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import release_send as rs  # noqa: E402
import merge_reviewed as mr  # noqa: E402
import support_gates as sg  # noqa: E402
import support_move as sm  # noqa: E402
import importlib.util  # noqa: E402

_spec = importlib.util.spec_from_file_location('work_queue', os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'))
wq = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(wq)

B = 'session_01BUILDERxxxxxxxxxxxxxxx'
PM = 'session_01PMxxxxxxxxxxxxxxxxxxxx'
QA = 'session_01QAxxxxxxxxxxxxxxxxxxxx'
Z, OTHER, HEAD = 'a' * 64, 'c' * 64, 'b' * 40
QAR = 'Release & QA Engineering Lead'
T = 512   # a support ticket's number
W = 2534  # a Work-queue ticket's number
DURING = sg.GRACE_UNTIL - datetime.timedelta(hours=2)
AFTER = sg.GRACE_UNTIL + datetime.timedelta(minutes=1)
AT = DURING.strftime('%Y-%m-%dT%H:%M:%SZ')


def rec(d, kind, sess, role, ticket=T, key='', **gate):
    ctx = {'context': 40} if 'uilder' in role and not gate.get('gate') else {}   # support move 1158: a builder passes its context
    return sm.add_record(d, kind, 'note for %s' % kind, role, sess, ticket, key, now=DURING, **ctx, **gate)


def gated(ticket=T, key=''):
    """A support thread: the builder's start, the PM's planning Go, design notpage, Release & QA's build Go on zip Z."""
    d = {'moves': []}
    rec(d, 'start', B, 'Builder (x)', ticket, key)
    rec(d, 'decision', PM, 'Project Manager', ticket, key, gate='planning', verdict='go')
    rec(d, 'decision', PM, 'Project Manager', ticket, key, gate='design', verdict='notpage')
    rec(d, 'decision', QA, QAR, ticket, key, gate='build', verdict='go', sha=Z)
    return d['moves']


def work_gated(ticket=W):
    """The same gates, recorded on the Work queue (queue.py's shape) before the switch."""
    def r(n, sess, kind, **x):
        return {'n': n, 'id': ticket, 'at': AT, 'session': 'R (%s)' % sess, 'record': dict({'kind': kind, 'body': 'x'}, **x)}
    return [r(1, B, 'start'), r(2, PM, 'decision', gate='planning', verdict='go', role='Project Manager'),
            {'n': 3, 'id': ticket, 'at': AT, 'session': 'D (%s)' % PM, 'design': {'kind': 'notpage'}},
            r(4, QA, 'decision', gate='build', verdict='go', sha=Z, role=QAR)]


class Base(unittest.TestCase):
    def setUp(self):
        self.saved = (sg.read_main, rs.work_history)
        self.support, self.work = [], []
        sg.read_main = lambda cwd, path=sg.SUPPORT: list(self.support)
        rs.work_history = lambda t, cwd=None, limit=300: [m for m in self.work if str(m.get('id')) == str(t)]

    def tearDown(self):
        sg.read_main, rs.work_history = self.saved

    def send_state(self, ticket, now, key=''):
        """What release-send decides before checks: the builder rule, then the gates."""
        moves = rs.moves_history(ticket, '.', key=key, now=now)
        why = rs.builder_problem(moves, ticket, B)
        if why:
            return 'refused', [why]
        ok, missing = rs.gates(moves, ticket, B, Z, False)
        return ('ready' if ok else 'wait'), missing


class SupportOnly(Base):
    def test_gated_only_on_support_sends(self):
        self.support = gated()
        for now in (DURING, AFTER):
            self.assertEqual(self.send_state(T, now), ('ready', []))

    def test_work_only_gates_after_the_switch_are_refused_with_a_pointer(self):
        self.work = work_gated()
        state, why = self.send_state(W, AFTER)
        self.assertEqual(state, 'refused')
        self.assertIn('no longer count', why[0])
        self.assertIn('support_move.py record decision --ticket <support id>', why[0])

    def test_work_only_gates_count_during_the_switch(self):
        self.work = work_gated()
        self.assertEqual(self.send_state(W, DURING), ('ready', []))

    def test_work_gate_recorded_after_the_switch_never_counts(self):
        late = work_gated()
        late[-1]['at'] = AFTER.strftime('%Y-%m-%dT%H:%M:%SZ')
        self.work = late
        state, missing = self.send_state(W, DURING)
        self.assertEqual(state, 'wait')
        self.assertTrue(any(m.startswith('build:') for m in missing), missing)

    def test_a_support_nogo_stops_a_work_go_during_the_switch(self):
        self.work = work_gated()
        d = {'moves': []}
        sm.add_record(d, 'decision', 'stop', QAR, QA, W, gate='build', verdict='nogo', now=DURING)
        self.support = d['moves']
        state, missing = self.send_state(W, DURING)
        self.assertEqual(state, 'wait')
        self.assertTrue(any('No-go' in m for m in missing), missing)

    def test_work_ticket_finds_its_support_ticket_by_the_work_link(self):
        d = {'moves': []}
        sm.add_new(d, 'Old work', 'r', 'machinery', 'config/control', 'PM', PM, key='sm-old', work=W)
        self.support = d['moves'] + gated(ticket=0, key='sm-old')
        self.assertEqual(self.send_state(W, DURING), ('ready', []))   # during the switch the --work link carries it
        self.assertEqual(self.send_state(W, AFTER)[0], 'refused')     # after it, a support number (or its key) only
        self.assertEqual(self.send_state(T, AFTER, key='sm-old'), ('ready', []))
        self.assertEqual(sm.find(d, work=W), [(None, 'sm-old')])

    def test_records_by_key_count_once_the_number_is_carried_with_it(self):
        d = {'moves': gated(ticket=0, key='sm-k')}
        sm.add_record(d, 'result', 'its number shows', 'PM', PM, T, 'sm-k', now=DURING)
        self.support = d['moves']
        self.assertEqual(self.send_state(T, AFTER), ('ready', []))

    def test_per_sha_rule_holds_on_the_support_thread(self):   # #2625
        d = {'moves': gated()}
        rec(d, 'decision', QA, QAR, gate='build', verdict='go', sha=HEAD)   # a docs PR's Go on its head, same ticket
        self.support = d['moves']
        self.assertEqual(self.send_state(T, AFTER), ('ready', []))
        rec(d, 'decision', QA, QAR, gate='build', verdict='go', sha=OTHER)
        self.support = d['moves']
        ok, _ = rs.gates(rs.moves_history(T, '.', now=AFTER), T, B, OTHER, False)
        self.assertTrue(ok)

    def test_gate_from_the_builder_is_refused_at_record_time(self):   # #2578, move 22833
        d = {'moves': []}
        rec(d, 'start', B, 'Builder (x)')
        with self.assertRaises(SystemExit) as e:
            rec(d, 'decision', B, QAR, gate='build', verdict='go', sha=Z)
        self.assertIn('never the builder', str(e.exception))

    def test_gate_form_refusals(self):
        d = {'moves': []}
        for kw, word in ((dict(gate='build', verdict='go'), 'cites the zip'), (dict(gate='build', verdict='go', sha=Z), 'Release & QA'),
                         (dict(gate='nope', verdict='go'), 'a gate is recorded as'), (dict(gate='design', verdict='go'), 'approve')):
            with self.assertRaises(SystemExit) as e:
                sm.add_record(d, 'decision', 'n', 'Project Manager', PM, T, **kw)
            self.assertIn(word, str(e.exception))
        n = sm.add_record(d, 'decision', 'n', 'Project Manager', PM, T, gate='planning', verdict='go')
        m = d['moves'][-1]
        self.assertEqual((m['n'], m['gate'], m['verdict']), (n, 'planning', 'go'))
        self.assertTrue(m['note'].startswith('Gate planning: Go.') and m['at'].endswith('Z'))

    def test_release_send_records_on_the_support_ticket(self):
        self.support = gated()
        self.assertEqual(rs.record_target(T, '.', now=AFTER), ('support', T, ''))
        self.assertEqual(rs.record_target('sm-k', '.', now=AFTER), ('support', 0, 'sm-k'))
        self.support, self.work = [], work_gated()
        self.assertEqual(rs.record_target(W, '.', now=DURING), ('work', W, ''))   # an in-flight Work ticket, no link yet
        self.assertEqual(rs.record_target(W, '.', now=AFTER), ('support', W, ''))

    def test_merge_reviewed_reads_the_support_thread_by_key(self):
        self.assertEqual(mr.ticket_of('claude/support-only-gates', 'x\nSupport ticket: sm-support-only-gates\n'), 'sm-support-only-gates')
        d = {'moves': []}
        sm.add_record(d, 'start', 'go', 'Builder', B, 0, 'sm-pr', context=30, now=DURING)
        sm.add_record(d, 'decision', 'ok', QAR, QA, 0, 'sm-pr', gate='build', verdict='go', sha=HEAD, now=DURING)
        self.support = d['moves']
        moves = rs.moves_history('sm-pr', '.', now=AFTER)
        self.assertEqual(mr.review_problem(moves, 'sm-pr', HEAD, mr.author_sessions('', '', moves, 'sm-pr')), '')


class StopHook(unittest.TestCase):
    def test_a_support_record_lets_the_session_end(self):   # align.py stop reads releases/support-moves.json too
        sys.path.insert(0, os.path.join(DOCS, 'tools', 'session-hooks'))
        import align
        d = {'moves': []}
        sm.add_record(d, 'result', 'done', 'Builder', B, T, now=DURING)
        self.assertEqual(len(align.recorded_since(d['moves'], B, DURING.timestamp() - 5)), 1)
        self.assertEqual(align.recorded_since(d['moves'], B, DURING.timestamp() + 60), [])


class WorkQueueRefuses(unittest.TestCase):
    def test_session_records_and_any_gate_are_refused_with_a_pointer(self):
        self.assertIn('support_move.py record', wq.support_only('record', env={}))
        self.assertIn('support_move.py record decision', wq.support_only('record', gate='build', env={'GITHUB_ACTIONS': 'true'}))
        self.assertIn('--gate', wq.support_only('design', env={'GITHUB_ACTIONS': 'true'}))
        self.assertEqual(wq.support_only('record', env={'GITHUB_ACTIONS': 'true'}), '')   # the workflows' run records, until their own move
        self.assertEqual(wq.support_only('list', env={}), '')


if __name__ == '__main__':
    unittest.main()
