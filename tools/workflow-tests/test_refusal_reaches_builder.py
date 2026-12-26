#!/usr/bin/env python3
"""tools/workflow-tests/test_refusal_reaches_builder.py — #2558 (move 22917), Done when "refusal_reaches_builder-test passes": a refusal,
a wait and a merge of a handover are told on its PR addressed to the session its handover json names (which its PR subscription wakes),
once per head and reason.
  python3 tools/workflow-tests/test_refusal_reaches_builder.py   (exit 0: no check failed)
"""
import os, sys, types, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
import release_send as rs  # noqa: E402
import session_tell as st  # noqa: E402

S = 'session_01ABCDEFGHijklmnop'
HEAD = 'a' * 40


class FakeGH:
    def __init__(self, prs=()):
        self.posted, self.prs = {}, list(prs)

    def comments(self, n):
        return list(self.posted.get(n, []))

    def comment(self, n, body):
        self.posted.setdefault(n, []).append(body)
        return True

    def open_prs(self):
        return self.prs

    def files(self, n):
        return []

    def check_runs(self, sha):
        return []

    def dispatch(self, wf):
        pass


class Told(unittest.TestCase):
    def test_refusal_comment_names_the_builders_session(self):
        t = rs.told_text(rs.refusal_key(HEAD, 'x'), 7, 'why', S)
        self.assertIn('release-send → %s: refused' % S, t)
        self.assertIn('did not send this handover', t)
        self.assertNotIn('→', rs.told_text(rs.refusal_key(HEAD, 'x'), 7, 'why', 'not-a-session'))

    def test_told_once_per_key(self):
        gh = FakeGH()
        k = rs.refusal_key(HEAD, 'x')
        self.assertTrue(rs.tell_pr(gh, 7, k, 'why', S))
        self.assertFalse(rs.tell_pr(gh, 7, k, 'why', S))
        self.assertEqual(len(gh.posted[7]), 1)
        self.assertTrue(st.tell(gh, 7, S, 'merged', 'merged abc', 'merged'))
        self.assertFalse(st.tell(gh, 7, S, 'merged', 'merged abc', 'merged'))
        self.assertIn('release-send → %s: merged' % S, gh.posted[7][1])

    def test_a_comment_that_fails_never_fails_the_run(self):
        class Down(FakeGH):
            def comments(self, n):
                raise OSError('down')
        self.assertFalse(st.tell(Down(), 7, S, 'wait', 'k', 'x'))
        self.assertFalse(rs.tell_pr(Down(), 7, 'k', 'x', S))


class ThroughNext(unittest.TestCase):
    """cmd_next, with GitHub and the queue stood in: what each open handover's builder is told."""

    def setUp(self):
        self.saved = {k: getattr(rs, k) for k in ('candidate', 'recorded', 'record', 'main_moves', 'moves_history')}
        self.records = []
        rs.recorded = lambda key, cwd=None: False
        rs.record = lambda t, kind, note, cwd=None: self.records.append((t, kind, note)) or True
        rs.main_moves = lambda cwd=None: []
        rs.moves_history = lambda t, cwd=None, limit=300: []

    def tearDown(self):
        for k, v in self.saved.items():
            setattr(rs, k, v)

    def run_next(self, state, info):
        rs.candidate = lambda pr, gh, cwd=None, mirror='': (state, dict(info))
        gh = FakeGH([{'number': 7, 'head': {'sha': HEAD, 'ref': 'claude/x'}}])
        rs.cmd_next(types.SimpleNamespace(out='/nonexistent', mirror=''), gh)
        return gh

    def test_refused_reaches_the_builder(self):
        gh = self.run_next('refused', {'pr': 7, 'head': HEAD, 'stem': 'fix-2558', 'ticket': 2558, 'session': S, 'why': ['stale base']})
        self.assertEqual(len(gh.posted[7]), 1)
        self.assertIn(S, gh.posted[7][0])
        self.assertIn('stale base', gh.posted[7][0])
        self.assertEqual(self.records[0][:2], (2558, 'result'))

    def test_refused_with_no_ticket_still_reaches_the_builder(self):
        gh = self.run_next('refused', {'pr': 7, 'head': HEAD, 'stem': 'fix', 'session': S, 'why': ['two zips']})
        self.assertIn(S, gh.posted[7][0])

    def test_a_gate_wait_reaches_the_builder(self):
        gh = self.run_next('wait', {'pr': 7, 'head': HEAD, 'stem': 'fix-2558', 'ticket': 2558, 'session': S, 'gates': True,
                                    'why': ['build: no Go on this sha']})
        self.assertEqual(len(gh.posted[7]), 1)
        self.assertIn('release-send → %s: waiting' % S, gh.posted[7][0])
        self.assertIn('build: no Go', gh.posted[7][0])
        self.assertEqual(self.records, [])   # a wait is told on the PR only

    def test_checks_running_is_not_told(self):
        gh = self.run_next('wait', {'pr': 7, 'head': HEAD, 'stem': 'f', 'ticket': 2558, 'session': S, 'why': ['checks running']})
        self.assertEqual(gh.posted, {})

    def test_preflight_tells_the_builder_to_subscribe(self):
        self.assertIn('subscribe_pr_activity', rs.SUBSCRIBE)


if __name__ == '__main__':
    unittest.main()
