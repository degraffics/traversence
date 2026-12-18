"""Launch gate 3 (decisions/0181 §1): LaunchData's rule, the threshold from Thresholds, and 1A's towns by cluster slug (#714)."""
import json, os, re, subprocess, unittest
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
LIB = os.environ.get('LD_LIB') or os.path.join(ROOT, 'build', 'app', 'lib')
def php(code):
    r = subprocess.run(['php', '-r', code], capture_output=True, text=True)
    return r.returncode, r.stdout, r.stderr
@unittest.skipUnless(os.path.exists(os.path.join(LIB, 'LaunchData.php')), 'no build')
class Gate3(unittest.TestCase):
    def judge(self, *a):
        c, o, e = php("require '%s/LaunchData.php'; echo json_encode(LaunchData::judge(%s));" % (LIB, ','.join(a)))
        self.assertEqual(c, 0, e); return json.loads(o)
    def test_green(self):
        self.assertTrue(self.judge('3', "'live'", '72', 'true', 'false', '70')['green'])
    def test_each_red(self):
        for args, why in ((('0', "'live'", '80', 'true', 'false', '70'), 'no listings'), (('3', "'draft'", '80', 'true', 'false', '70'), 'guide not live'),
                          (('3', "'live'", '69', 'true', 'false', '70'), 'under 70'), (('3', "'live'", '80', 'false', 'false', '70'), 'person'),
                          (('3', "'live'", '80', 'true', 'true', '70'), 'no listings" note')):
            j = self.judge(*args); self.assertFalse(j['green']); self.assertIn(why, j['why'])
    def test_threshold_read_not_hardcoded(self):
        s = open(os.path.join(LIB, 'LaunchData.php'), encoding='utf-8').read()
        self.assertIn("Thresholds::get($pdo, 'launch_guide_score')", s)
        self.assertNotRegex(s, r'>= ?70|< ?70')
        t = open(os.path.join(LIB, 'Thresholds.php'), encoding='utf-8').read()
        self.assertRegex(t, r"'launch_guide_score' => \[[^\]]*'number', 70, 50, 100, 1")
    def test_towns_of_code_by_slug(self):
        g = open(os.path.join(LIB, 'Guides.php'), encoding='utf-8').read()
        self.assertIn("mc.slug LIKE ?", g); self.assertIn("'cluster-' . strtolower($code) . '-%'", g)
    def test_lints(self):
        for f in ('LaunchData.php', 'Thresholds.php', 'Guides.php'):
            self.assertEqual(subprocess.run(['php', '-l', os.path.join(LIB, f)], capture_output=True).returncode, 0)
if __name__ == '__main__': unittest.main()
