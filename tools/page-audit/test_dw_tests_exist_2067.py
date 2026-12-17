#!/usr/bin/env python3
"""#2067 r2j (the CEO, 2026-12-17): a Done when never names a test nobody writes. pm-run 50046986049 rewrote #2067's Done when at
11:58 UTC to name deciding_pm_r2e/r3/r4/r5 tests that didn't exist; every release for #2067 was then refused at send. queue.py done-when
(dw_check) now refuses a named test that isn't in the repo unless --adds names it as a file its release adds, live-only or not."""
import os, sys, tempfile, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import importlib.util
spec = importlib.util.spec_from_file_location('wq', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'queue.py'))
wq = importlib.util.module_from_spec(spec); spec.loader.exec_module(wq)

DW_2067 = ("deciding_pm_r2e-test passes (a repeated or watched-condition ticket names its event); deciding_pm_r3-test passes (a change "
           "to a ticket kicks the PM); each part shown on live by its own check after publish")


def tree(*files):
    t = tempfile.mkdtemp()
    for f in files:
        os.makedirs(os.path.dirname(os.path.join(t, f)), exist_ok=True); open(os.path.join(t, f), 'w').write('<?php\n')
    return t


def refused(text, live_only=None, adds=None, docs=None):
    try:
        wq.dw_check(text, live_only, adds, docs)
    except SystemExit as e:
        return str(e.code)
    return ''


class NamedTestsExist(unittest.TestCase):
    def test_2067s_rewrite_is_refused(self):
        out = refused(DW_2067, docs=tree('tools/deciding-pm-tests/deciding_pm_r2_db.php'))
        self.assertIn('not in the repo', out); self.assertIn('deciding_pm_r2e-test', out); self.assertIn('deciding_pm_r3-test', out)

    def test_live_only_does_not_excuse_it(self):
        self.assertIn('not in the repo', refused(DW_2067, live_only='only live shows it', docs=tree()))

    def test_tests_that_exist_pass(self):
        d = tree('tools/deciding-pm-tests/deciding_pm_r2e.php', 'tools/deciding-pm-tests/deciding_pm_r3.php')
        self.assertNotIn('not in the repo', refused(DW_2067, docs=d))

    def test_adds_names_the_files_its_release_adds(self):
        adds = 'tools/deciding-pm-tests/deciding_pm_r2e.php,tools/deciding-pm-tests/deciding_pm_r3.php'
        self.assertNotIn('not in the repo', refused(DW_2067, adds=adds, docs=tree()))
        self.assertIn('deciding_pm_r3-test', refused(DW_2067, adds='tools/deciding-pm-tests/deciding_pm_r2e.php', docs=tree()))

    def test_no_test_named_is_unchanged(self):
        self.assertEqual(refused("/admin/config/control shows 'Seen by'", docs=tree()), '')


if __name__ == '__main__':
    unittest.main()
