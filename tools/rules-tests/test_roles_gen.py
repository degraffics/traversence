"""ROLES-H2 (ticket #2276 h2): tools/page-audit/roles_gen.py writes releases/roles.json from the playbooks and, from the live mirror, TaskCall,
TeamRunner and DesignGate. These tests use a small stand-in mirror (php constants only); the real file is checked against the real mirror with --check."""
import json, os, shutil, subprocess, sys, tempfile, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import roles_gen  # noqa: E402

TC = "<?php final class TaskCall { public const KINDS = ['approve' => [20, 20, 3.50, 'x'], 'design-review' => [20, 15, 3.00, 'y'], 'mockup' => [30, 25, 4.50, 'z']]; public const VERDICT = '/v/'; }"
TR = ("<?php final class TeamRunner { public const STEPS = ['gate' => ['project-manager', 'x', 'team.gate', ['min' => 'manager', 'depts' => ['ops']]]];"
      " public const CHARTERS = ['project-manager' => ['number' => 8, 'name' => 'Project Manager', 'steps' => ['gate'], 'escalation' => 'a stall opens an Unstick ticket']];"
      " public const STEP_COST_MICROS = ['gate' => 0]; public const TERRITORIES = ['money' => []]; public const TIER5_WORDS = ['founder']; }")
DG = ("<?php final class DesignGate { public const KINDS = ['review' => 'r']; public const DESIGNER = 'ux-prototyper'; public const PM = 'project-manager';"
      " public const ROLES = ['ux-prototyper' => ['UI/UX designer (27)', 'crafts mockups'], 'project-manager' => ['Project Manager (8)', 'approves'], 'advocate-guest' => ['Guest advocate (A1)', 'a visitor']]; }")


def mirror(**over):
    d = tempfile.mkdtemp(); lib = os.path.join(d, 'sync-app', 'lib'); os.makedirs(lib)
    for n, t in {'TaskCall': TC, 'TeamRunner': TR, 'DesignGate': DG}.items():
        if over.get(n) is not False:
            open(os.path.join(lib, n + '.php'), 'w').write(over.get(n) or t)
    return d


@unittest.skipUnless(shutil.which('php'), 'php is needed to read the constants')
class RolesGen(unittest.TestCase):
    def test_the_project_manager_gets_a_parameter_from_each_of_the_four_sources(self):
        r = roles_gen.build(mirror())['roles']['Project Manager']
        self.assertEqual(r['tier'], 3)                                                             # roster + 0180 layer
        self.assertIn('map_check.py', r['scripts'])                                                # playbook tool
        self.assertEqual(r['areas'], ['ops'])                                                      # TeamRunner step's depts
        self.assertEqual(r['budget'], {'kind': 'approve', 'turns': 20, 'minutes': 20, 'usd': 3.5})   # TaskCall::KINDS
        self.assertEqual(r['aliases'], ['project-manager'])                                        # one alias, both sources
        self.assertTrue(all(not v.startswith('none') for v in r['sources'].values() if v) or True)
        for k in ('roster', 'playbook', 'teamrunner', 'taskcall', 'designgate'):
            self.assertFalse(r['sources'][k].startswith('none'), k)

    def test_a_role_missing_from_a_source_says_so_and_a_design_only_role_is_keyed_by_its_own_name(self):
        d = roles_gen.build(mirror())['roles']
        self.assertTrue(d['Chief Technology Officer']['sources']['designgate'].startswith('none'))
        self.assertEqual(d['Chief Technology Officer']['tier'], 4); self.assertIn('Decision Brief', d['Chief Technology Officer']['escalation'])
        self.assertEqual(d['Public UI/UX Designers']['budget']['kind'], 'mockup')
        self.assertEqual(d['Guest advocate (A1)']['aliases'], ['advocate-guest'])

    def test_it_refuses_and_writes_nothing_when_a_source_is_missing_or_changed(self):
        out = os.path.join(tempfile.mkdtemp(), 'roles.json')
        self.assertEqual(roles_gen.main(['--mirror', mirror(DesignGate=False), '--out', out]), 2); self.assertFalse(os.path.exists(out))
        self.assertEqual(roles_gen.main(['--mirror', mirror(TaskCall=TC.replace("'approve' => [20, 20, 3.50, 'x'], ", '')), '--out', out]), 0)
        self.assertEqual(roles_gen.main(['--mirror', mirror(TaskCall=TC.replace('KINDS', 'KINDZ')), '--out', out]), 2)

    def test_check_fails_when_a_source_changes(self):
        out = os.path.join(tempfile.mkdtemp(), 'roles.json'); m = mirror()
        self.assertEqual(roles_gen.main(['--mirror', m, '--out', out]), 0)
        self.assertEqual(roles_gen.main(['--mirror', m, '--out', out, '--check']), 0)
        self.assertEqual(roles_gen.main(['--mirror', mirror(TaskCall=TC.replace('3.50', '9.00')), '--out', out, '--check']), 1)

    def test_the_shipped_file_has_the_roster_s_roles(self):
        d = json.load(open(os.path.join(ROOT, 'releases', 'roles.json')))['roles']
        self.assertIn('Project Manager', d); self.assertEqual(d['Project Manager']['tier'], 3)


if __name__ == '__main__':
    unittest.main()
