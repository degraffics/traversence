#!/usr/bin/env python3
"""tools/workflow-tests/test_gate_role_accepted.py — the gate_role_accepted test (move 22833's ticket).

A build Go recorded as --role release-qa (move 22813 on #2526) was taken by queue.py and ignored by release_send.py, so PR #2970 waited
an hour with no word to its builder. Now: release_send takes the slug, queue.py refuses at record time any role release_send won't take
(naming the accepted form), and a gate wait is told on the PR once per head and reason.
  python3 tools/workflow-tests/test_gate_role_accepted.py   (exit 0: no check failed)
"""
import os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(DOCS, 'tools', 'release-tests'))
import gate_roles  # noqa: E402
import queue as _stdlib_queue  # noqa: E402,F401  (keep the stdlib's name taken; ours is loaded by path below)
import importlib.util  # noqa: E402
import release_send as rs  # noqa: E402
import gates_test as gt  # noqa: E402

_spec = importlib.util.spec_from_file_location('tv_queue', os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'))
q = importlib.util.module_from_spec(_spec); _spec.loader.exec_module(q)
os.environ.pop('CLAUDE_CODE_REMOTE_SESSION_ID', None)   # who() compares --as with the running session; a test is none
os.environ.pop('QUEUE_AS', None)


class Args:
    def __init__(self, **k):
        self.__dict__.update(k)

    def __getattr__(self, name):
        return None


def rec(**k):
    return Args(**dict(dict(cmd='record', id='2526', arg='decision', note='Gate build: Go. Reviewed.', gate='build', verdict='go',
                            sha='a' * 64, as_='Release & QA (session_01CXLi5kdMP55av9FwGq3dpX)'), **k))


class TheRule(unittest.TestCase):
    def test_build_takes_the_name_and_the_slugs(self):
        for role in ('Release & QA', 'Release & QA Engineering Lead', 'Release and QA', 'release-qa', 'release-qa-lead', 'release_qa'):
            self.assertEqual(gate_roles.problem('build', role), '', role)

    def test_build_refuses_any_other_and_names_the_accepted_form(self):
        for role in ('', 'cto', 'project-manager', 'qa', 'release'):
            why = gate_roles.problem('build', role)
            self.assertIn('--role release-qa', why, role)

    def test_tier4_needs_a_role_and_planning_takes_any(self):
        self.assertIn('--role', gate_roles.problem('tier4', ''))
        self.assertEqual(gate_roles.problem('tier4', 'cto'), '')
        self.assertEqual(gate_roles.problem('planning', ''), '')


class ReleaseSendTakesTheSlug(unittest.TestCase):
    def test_a_build_go_recorded_as_release_qa_passes_the_gates(self):
        moves = gt.r2379()
        for m in moves:
            if (m.get('record') or {}).get('gate') == 'build':
                m['record']['role'] = 'release-qa'   # move 22813's form
        ok, missing = rs.gates(moves, 2379, gt.B, gt.Z, risky=True)
        self.assertTrue(ok, missing)

    def test_a_build_go_from_another_role_still_waits(self):
        moves = gt.r2379()
        for m in moves:
            if (m.get('record') or {}).get('gate') == 'build':
                m['record']['role'] = 'cto'
        ok, missing = rs.gates(moves, 2379, gt.B, gt.Z, risky=False)
        self.assertFalse(ok); self.assertTrue(any(x.startswith('build: its Go') for x in missing), missing)


    def test_a_build_go_from_the_builders_own_session_waits(self):   # move 22833's ticket, added by the PM: R3a, never the builder
        moves = gt.r2379()
        for m in moves:
            if (m.get('record') or {}).get('gate') == 'build':
                m['session'] = 'Release & QA (%s)' % gt.B
        ok, missing = rs.gates(moves, 2379, gt.B, gt.Z, risky=False)
        self.assertFalse(ok); self.assertTrue(any(x.startswith("build: recorded by the builder's own session") for x in missing), missing)


class QueueRefusesAtRecordTime(unittest.TestCase):
    def setUp(self):
        real = q.ticket_moves
        self.addCleanup(setattr, q, 'ticket_moves', real)
        q.ticket_moves = lambda t: []

    def test_the_slug_and_the_name_are_recorded(self):
        for role in ('release-qa', None):   # None: the role comes from --as, 'Release & QA'
            m = q.move_of(rec(role=role))
            self.assertEqual((m['record']['gate'], m['record']['verdict']), ('build', 'go'))

    def test_a_role_release_send_ignores_is_refused_naming_the_accepted_form(self):
        with self.assertRaises(SystemExit) as e:
            q.move_of(rec(role='cto'))
        self.assertIn('--role release-qa', str(e.exception)); self.assertIn('Not recorded', str(e.exception))

    def test_a_gate_from_the_tickets_builder_is_refused_at_record_time(self):
        start = {'n': 22800, 'id': 2526, 'session': 'Builder (session_01CXLi5kdMP55av9FwGq3dpX)', 'record': {'kind': 'start', 'body': 'x'}}
        real = q.ticket_moves
        self.addCleanup(setattr, q, 'ticket_moves', real)
        q.ticket_moves = lambda t: [start]
        for gate in ('build', 'planning', 'tier4'):
            with self.assertRaises(SystemExit) as e:   # move 22813's shape: a reviewer inside the builder's own session
                q.move_of(rec(gate=gate, role='release-qa' if gate == 'build' else 'cto'))
            self.assertIn("never the builder's", str(e.exception))
        other = rec(as_='Release & QA (session_01CXLi5m6NqGBnwvLYRogYX1)')
        self.assertEqual(q.move_of(other)['record']['gate'], 'build', 'another session records it')
        q.ticket_moves = lambda t: []
        self.assertEqual(q.move_of(rec())['record']['gate'], 'build')

    def test_a_planning_go_takes_any_role(self):
        self.assertEqual(q.move_of(rec(gate='planning', role='project-manager'))['record']['gate'], 'planning')


try:
    import importlib
    rsr = importlib.import_module('release-send-refusal-test')
except Exception:   # the file's name has hyphens: loaded by path
    _s = importlib.util.spec_from_file_location('rsr', os.path.join(DOCS, 'tools', 'release-tests', 'release-send-refusal-test.py'))
    rsr = importlib.util.module_from_spec(_s); _s.loader.exec_module(rsr)


class WaitIsToldOnThePR(rsr.Fixture):
    test_a_missing_start_record_is_told_on_the_pr_once_per_head = None

    def test_a_gate_wait_is_posted_once_per_head_and_reason(self):
        gh = rsr.CommentingGH([self.pr], self.fs)
        real = rs.gates
        rs.gates = lambda *a, **k: (False, ['build: its Go (move 22813) is recorded as \'x\', not the Release & QA Engineering Lead'])
        self.addCleanup(setattr, rs, 'gates', real)
        self.run_next(gh); self.run_next(gh)
        told = self.told(gh)
        self.assertEqual(len(told), 1, 'one comment for one head and reason, however many runs')
        self.assertIn('waits for', told[0]); self.assertIn('move 22813', told[0])   # #2558's wait (session_tell), told once
        self.assertIn(self.head[:12], told[0])
        self.assertEqual(self.recorded, [], 'a wait writes nothing on the ticket')

    def test_running_checks_are_not_posted(self):
        gh = rsr.CommentingGH([self.pr], self.fs, [{'name': 'smoke', 'status': 'queued'}])
        self.run_next(gh)
        self.assertEqual(self.told(gh), [])


for _n in [n for n in dir(rsr.Fixture) if n.startswith('test_')]:   # only this file's own cases run here
    if _n not in vars(WaitIsToldOnThePR):
        setattr(WaitIsToldOnThePR, _n, None)

if __name__ == '__main__':
    unittest.main()
