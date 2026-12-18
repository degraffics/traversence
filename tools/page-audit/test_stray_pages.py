#!/usr/bin/env python3
"""Tests for the stray-page audit (#695): stray-pages.py.   python3 tools/page-audit/test_stray_pages.py"""
import importlib.util, os, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
spec = importlib.util.spec_from_file_location('stray_pages', os.path.join(HERE, 'stray-pages.py'))
sp = importlib.util.module_from_spec(spec)
spec.loader.exec_module(sp)

PAGE = "<?php tv_page_start(); ?><html>x</html>"
FWD = "<?php header('Location: /new.php'); exit;"


class T(unittest.TestCase):
    def kinds(self, files, reg):
        return sorted((r[0], r[1]) for r in sp.audit_pages(files, reg))

    def test_clean_site_has_nothing(self):
        files = {'website/a.php': PAGE, 'website/b.php': PAGE + ' /a.php'}
        self.assertEqual(self.kinds(files, '`/a.php` `/b.php`'), [('orphan', '/b.php')])

    def test_stray_unreached_is_retired(self):
        r = sp.audit_pages({'website/x.php': PAGE}, '')
        self.assertEqual(r[0][0], 'stray')
        self.assertIn('retire', r[0][4])

    def test_stray_linked_is_folded_in(self):
        r = sp.audit_pages({'website/x.php': PAGE, 'website/y.php': PAGE + '/x.php'}, '/y.php')
        self.assertEqual([x for x in r if x[0] == 'stray'][0][4], 'fold into pages.md as live')

    def test_forward_is_duplicate(self):
        r = self.kinds({'website/old.php': FWD, 'website/m.php': PAGE + '/old.php'}, '/old.php /m.php')
        self.assertIn(('duplicate', '/old.php'), r)

    def test_same_name_is_duplicate(self):
        r = self.kinds({'website/a/list.php': PAGE, 'website/b/list.php': PAGE}, '/a/list.php /b/list.php')
        self.assertEqual([k for k, _ in r].count('duplicate'), 2)

    def test_rewrite_and_menu_are_reached(self):
        files = {'website/admin/api.php': PAGE, 'website/m.php': PAGE, 'app/ui/header.php': '<a href="/m.php">'}
        self.assertEqual([r for r in sp.audit_pages(files, '/admin/api.php /m.php') if r[0] == 'orphan'], [])

    def test_report_and_empty(self):
        self.assertIn('None.', sp.report([], 'now'))
        self.assertIn('| `/x.php`', sp.report([('stray', '/x.php', 'website/x.php', 'e', 'c')], 'now'))

    def test_main_runs_on_empty_mirror(self):
        with tempfile.TemporaryDirectory() as d, tempfile.TemporaryDirectory() as o:
            out = os.path.join(o, 'r.md')
            sys.argv = ['x', '--mirror', d, '--docs', d, '--out', out]
            sp.main()
            with open(out) as fh:
                self.assertIn('# Stray-page audit', fh.read())


if __name__ == '__main__':
    unittest.main()
