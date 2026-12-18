"""Part 4 of ticket #2276: a decision or CLAUDE.md change can't leave rules.json behind."""
import json, os, sys, unittest
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from test_rules_registry import sandbox, ROOT  # noqa: E402
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_drift as rd  # noqa: E402
import rules_registry as rr  # noqa: E402

UNCOVERED = 'decisions/0100-admin-ui-system.md'


class T(unittest.TestCase):
    def test_this_repo_is_clean_and_the_workflow_exists(self):
        self.assertEqual(rd.drift_errors([], ROOT), [])
        w = open(os.path.join(ROOT, '.github/workflows/rules-registry.yml')).read()
        self.assertIn("'decisions/**'", w); self.assertIn("'CLAUDE.md'", w); self.assertIn('rules_drift.py', w)

    def test_a_covered_decision_is_fine(self):
        self.assertEqual(rd.drift_errors(['decisions/0109-admin-engine.md', 'decisions/0114-navigation-where-and-what.md'], ROOT), [])

    def test_a_changed_decision_with_no_entry_is_refused(self):
        files = [f for f in os.listdir(os.path.join(ROOT, 'decisions')) if f.endswith('.md')]
        covered = {r['source']['file'] for r in rr.load(ROOT)['rules']}
        f = 'decisions/' + next(x for x in sorted(files) if 'decisions/' + x not in covered)
        e = rd.drift_errors([f], ROOT)
        self.assertTrue(e and f in e[0] and 'decisions_no_rule' in e[0])

    def test_recording_no_build_rule_with_a_reason_clears_it(self):
        d = sandbox()
        files = sorted(x for x in os.listdir(os.path.join(ROOT, 'decisions')) if x.endswith('.md'))
        f = 'decisions/' + files[0]
        os.makedirs(os.path.join(d, 'decisions'), exist_ok=True)
        open(os.path.join(d, f), 'w').write('x')
        reg = rr.load(d); reg['decisions_no_rule'] = {f: 'a status note, no build rule'}
        json.dump(reg, open(os.path.join(d, 'releases/rules.json'), 'w'))
        self.assertEqual(rd.drift_errors([f], d), [])
        reg['decisions_no_rule'] = {f: ' '}
        json.dump(reg, open(os.path.join(d, 'releases/rules.json'), 'w'))
        self.assertTrue(rd.drift_errors([f], d))

    def test_a_claude_rule_added_or_reworded_is_refused(self):
        d = sandbox()
        p = os.path.join(d, 'CLAUDE.md')
        t = open(p).read()
        open(p, 'w').write(t + '\n- **R99. New: every build:** x\n')
        self.assertTrue([e for e in rd.drift_errors(['CLAUDE.md'], d) if e.startswith('R99')])
        open(p, 'w').write(t.replace('The admin (decisions/0109): every build:', 'The admin, reworded: every build:'))
        self.assertTrue([e for e in rd.drift_errors(['CLAUDE.md'], d) if e.startswith('R14') and 'quote is not in' in e])


if __name__ == '__main__':
    unittest.main()
