#!/usr/bin/env python3
"""playbook_check.py (ticket #2272; decisions/0184 §8). Run: python3 tools/playbook-tests/test_playbook_check.py"""
import copy, json, os, sys, unittest

ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import playbook_check as pc  # noqa: E402

DOC = pc.load(os.path.join(ROOT, 'releases', 'support-queue-playbooks.json'))


def refused(mut):
    d = copy.deepcopy(DOC)
    mut(d['playbooks'][0]['steps'])
    return pc.check(d)[0]


class T(unittest.TestCase):
    def test_shipped_playbook_passes_and_lists_gaps(self):
        errs, gaps, unchecked = pc.check(DOC)
        self.assertEqual(errs, [])
        self.assertEqual(len(gaps), 5)
        self.assertTrue(any('data-correction' in g.lower() for g in gaps))
        self.assertTrue(any('hub audit check' in g.lower() for g in gaps))
        self.assertEqual(len(unchecked), 2)

    def test_no_tool_refused(self):
        self.assertTrue(any('no tool' in e for e in refused(lambda s: s[0].pop('tool'))))

    def test_tool_not_in_registry_refused(self):
        def m(s): s[10]['tool'] = {'kind': 'live_read', 'ref': 'nonesuch'}
        self.assertTrue(any('nonesuch' in e for e in refused(m)))

    def test_missing_repo_tool_refused(self):
        def m(s): s[3]['tool'] = {'kind': 'repo_tool', 'ref': 'tools/page-audit/nope.py'}
        self.assertTrue(any('nope.py' in e for e in refused(m)))

    def test_no_output_check_refused(self):
        self.assertTrue(any('no output check' in e for e in refused(lambda s: s[1].pop('output'))))
        def m(s): s[1]['output']['evidence'] = 'trust me'
        self.assertTrue(any('no output check' in e for e in refused(m)))

    def test_no_time_refused(self):
        self.assertTrue(any('no time allowed' in e for e in refused(lambda s: s[2].pop('time'))))
        def m(s): del s[2]['time']['U']
        self.assertTrue(any('no time allowed for U' in e for e in refused(m)))

    def test_time_over_status_allowance_refused(self):
        def m(s): s[0]['time']['C'] = 99
        self.assertTrue(any('exceeds Diagnosing allowance' in e for e in refused(m)))

    def test_status_total_over_allowance_refused(self):
        def m(s):
            s[0]['time']['C'] = 8
            s[1]['time']['C'] = 8
        self.assertTrue(any('total' in e and 'Diagnosing' in e for e in refused(m)))

    def test_action_not_in_catalogue_refused(self):
        def m(s): s[0]['action'] = 'invent'
        self.assertTrue(any('not in the catalogue' in e for e in refused(m)))

    def test_owner_not_on_roster_refused(self):
        def m(s): s[1]['owner']['role'] = 'Magic Agent'
        self.assertTrue(any('not on the roster' in e for e in refused(m)))

    def test_owner_number_must_match_roster(self):
        def m(s): s[4]['owner']['number'] = 9
        self.assertTrue(any('does not match the roster' in e for e in refused(m)))

    def test_escalation_rules_required(self):
        def m(s): s[0]['on_time_exceeded'] = {'action': 'ignore', 'detail': 'x'}
        self.assertTrue(any('on_time_exceeded' in e for e in refused(m)))
        def n(s): s[0].pop('on_no_go')
        self.assertTrue(any('on_no_go' in e for e in refused(n)))

    def test_code_only_matches_owner(self):
        def m(s): s[0]['code_only'] = False
        self.assertTrue(any('code_only' in e for e in refused(m)))

    def test_depends_on_must_be_earlier(self):
        def m(s): s[0]['depends_on'] = ['issue.v2']
        self.assertTrue(any('not an earlier step' in e for e in refused(m)))

    def test_plan_steps_need_reuse_search(self):
        plans = [i for i, s in enumerate(DOC['playbooks'][0]['steps']) if s['action'] == 'plan']
        self.assertTrue(plans)
        for i in plans:
            def m(s, i=i): s[i]['inputs'].remove(pc.REUSE_IN)
            self.assertTrue(any('reuse search as an input' in e for e in refused(m)))
            def n(s, i=i): s[i]['output']['fields'].remove(pc.REUSE_OUT)
            self.assertTrue(any('reuse[]' in e for e in refused(n)))

    def test_hub_example_steps_are_present(self):
        ids = [s['id'] for s in DOC['playbooks'][0]['steps']]
        self.assertEqual(ids, ['issue.d1', 'issue.d2', 'issue.d3', 'issue.e1', 'issue.e2', 'issue.r0', 'issue.r1', 'issue.r2', 'issue.r3', 'issue.v1', 'issue.v2'])


if __name__ == '__main__':
    unittest.main()
