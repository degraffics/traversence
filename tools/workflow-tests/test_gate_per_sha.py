#!/usr/bin/env python3
"""tools/workflow-tests/test_gate_per_sha.py — #2625 Done-when: a zip's build Go and a PR head's build Go on one ticket both hold.

Incident (#2622, move 23311): gates() took the latest build record per ticket, so #3017's Go on its PR head replaced #3015's zip Go,
and docs PRs #3018 and #3021 on #2372 each needed the one slot. Now gates() takes the latest build (and tier4) record on the zip's sha,
and merge_reviewed.review_problem the latest on the PR's head: a No-go on the same sha still wins, a Go on another sha never counts.
  python3 tools/workflow-tests/test_gate_per_sha.py   (exit 0: no check failed)
"""
import os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import release_send as rs  # noqa: E402
import merge_reviewed as mr  # noqa: E402

B = 'session_01BUILDERxxxxxxxxxxxxxxx'
PM = 'session_01PMxxxxxxxxxxxxxxxxxxxx'
QA = 'session_01QAxxxxxxxxxxxxxxxxxxxx'
CTO = 'session_01CTOxxxxxxxxxxxxxxxxxxx'
Z, Z2, HEAD = 'a' * 64, 'c' * 64, 'b' * 40
QAR = 'Release & QA Engineering Lead'
T = 2622


def g(n, sess, gate, verdict, sha=None, role=None):
    r = {'kind': 'decision', 'gate': gate, 'verdict': verdict, 'body': 'x'}
    if sha:
        r['sha'] = sha
    if role:
        r['role'] = role
    return {'n': n, 'id': T, 'session': 'Session (%s)' % sess, 'record': r}


def base():
    return [g(1, PM, 'planning', 'go'), {'n': 2, 'id': T, 'session': 'x', 'design': {'kind': 'notpage'}},
            {'n': 3, 'id': T, 'session': 'Builder (%s)' % B, 'record': {'kind': 'start', 'body': 'x'}}]


class GatePerSha(unittest.TestCase):
    def test_zip_go_then_pr_head_go_keeps_both(self):
        moves = base() + [g(4, QA, 'build', 'go', Z, QAR), g(5, QA, 'build', 'go', HEAD, QAR)]
        self.assertEqual(rs.gates(moves, T, B, Z, False), (True, []))          # release-send sends the zip
        self.assertEqual(mr.review_problem(moves, T, HEAD, {B}), '')          # and merges the PR

    def test_pr_head_go_then_zip_go_keeps_both(self):
        moves = base() + [g(4, QA, 'build', 'go', HEAD, QAR), g(5, QA, 'build', 'go', Z, QAR)]
        self.assertEqual(rs.gates(moves, T, B, Z, False), (True, []))
        self.assertEqual(mr.review_problem(moves, T, HEAD, {B}), '')

    def test_a_no_go_on_the_same_sha_still_wins(self):
        moves = base() + [g(4, QA, 'build', 'go', Z, QAR), g(5, QA, 'build', 'go', HEAD, QAR), g(6, QA, 'build', 'nogo', Z, QAR)]
        ok, missing = rs.gates(moves, T, B, Z, False)
        self.assertFalse(ok)
        self.assertIn('No-go (move 6)', ' '.join(missing))
        self.assertEqual(mr.review_problem(moves, T, HEAD, {B}), '')          # the PR's own Go is untouched
        moves.append(g(7, QA, 'build', 'nogo', HEAD, QAR))
        self.assertIn('No-go (move 7)', mr.review_problem(moves, T, HEAD, {B}))

    def test_a_no_go_with_no_sha_still_stops_the_zip(self):
        moves = base() + [g(4, QA, 'build', 'go', Z, QAR), g(5, QA, 'build', 'nogo', None, QAR)]
        self.assertFalse(rs.gates(moves, T, B, Z, False)[0])

    def test_a_go_on_another_sha_never_counts(self):
        moves = base() + [g(4, QA, 'build', 'go', HEAD, QAR)]
        ok, missing = rs.gates(moves, T, B, Z, False)
        self.assertFalse(ok)
        self.assertIn('not this zip', ' '.join(missing))
        moves = base() + [g(4, QA, 'build', 'go', Z2, QAR)]                     # an earlier zip's Go never approves a later one
        self.assertFalse(rs.gates(moves, T, B, Z, False)[0])
        self.assertIn('no Release & QA Go on head', mr.review_problem(base() + [g(4, QA, 'build', 'go', Z, QAR)], T, HEAD, {B}))

    def test_tier4_holds_per_sha_too(self):
        moves = base() + [g(4, QA, 'build', 'go', Z, QAR), g(5, CTO, 'tier4', 'go', Z, 'cto'), g(6, CTO, 'tier4', 'go', HEAD, 'cto')]
        self.assertEqual(rs.gates(moves, T, B, Z, True), (True, []))
        self.assertEqual(rs.gates(moves, T, B, Z, True, roles=('cto',)), (True, []))
        moves.append(g(7, CTO, 'tier4', 'nogo', Z, 'cto'))
        self.assertFalse(rs.gates(moves, T, B, Z, True)[0])
        self.assertFalse(rs.gates(moves, T, B, Z, True, roles=('cto',))[0])


if __name__ == '__main__':
    unittest.main(verbosity=2)
