"""Guides go in rings (decisions/0181 E1): the zone (tier 3), the clusters (4), then the towns (5)."""
import os, re, subprocess, sys, unittest
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
def src(p):
    for base in (os.path.join(ROOT, 'build'), os.path.join(ROOT, 'traverse-3way-sync', 'sync-app', '..')):
        f = os.path.join(base, p)
        if os.path.exists(f): return open(f, encoding='utf-8').read()
    raise unittest.SkipTest(p)
class Rings(unittest.TestCase):
    def test_ring_order(self):
        g = src('app/lib/Guides.php') if os.path.exists(os.path.join(ROOT, 'build/app/lib/Guides.php')) else src('traverse-3way-sync/sync-app/lib/Guides.php')
        self.assertIn('foreach ([3, 4, 5] as $ring)', g)
        self.assertIn('if ($open) break;', g)
        self.assertIn('$ring !== 3 && $c < $minListings', g)   # the zone skips the listings test
        self.assertIn('$autoTiers[] = 3;', g)
        self.assertIsNotNone(re.search(r"'auto_tiers'\) \?\? \[3, 4, 5\]|\['auto_tiers'\] \?\? \[3, 4, 5\]", g))
    def test_template_default(self):
        p = os.path.join(ROOT, 'build/app/lib/ContentTemplates.php')
        if not os.path.exists(p): self.skipTest('no build')
        t = open(p, encoding='utf-8').read()
        self.assertIn("'auto_tiers' => [3, 4, 5]", t)
    def test_php_lints(self):
        for f in ('Guides.php', 'ContentTemplates.php'):
            p = os.path.join(ROOT, 'build/app/lib', f)
            if os.path.exists(p):
                self.assertEqual(subprocess.run(['php', '-l', p], capture_output=True).returncode, 0)
if __name__ == '__main__': unittest.main()
