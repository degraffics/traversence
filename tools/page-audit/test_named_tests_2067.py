#!/usr/bin/env python3
"""#2067 r2i: a release is refused, at send and at landing, when a test its checks will run isn't beside it.

Lesson (releases #677 for #614 and #678 for #193, 2026-12-17): release.json named tools/scheduler-tests/critical-lines.php and
tools/team-tests/tree-ruling.php; neither was ever committed, the zips landed alone, and both withdrew on staging with "no such
test in the repo". donewhen.missing_tests now names such a test before anything is sent (send.py) or landed (land.py).
Run: python3 tools/page-audit/test_named_tests_2067.py
"""
import argparse, json, os, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import donewhen  # noqa: E402

FILES = {'tools/scheduler-tests/critical-lines.php', 'tools/team-tests/tree-ruling.php', 'tools/piece3-tests/donewhen-2067.test.mjs'}


class Pure(unittest.TestCase):
    def test_admin_page_clause_read_as_executive(self):
        # #2090: an admin page's words are the Executive's to see; every other account's sign-in page isn't a miss
        items = donewhen.parse("(1) /admin/config/control shows 'Report' with the sections 'Objectives', 'Done'; /listing/x shows 'Open now'", {}, {})
        whos = {(c['page'], c['shows']): c['who'] for it in items for c in it['checks']}
        self.assertEqual(whos[('/admin/config/control', 'Done')], 'executive')
        self.assertEqual(whos[('/listing/x', 'Open now')], '')

    def test_named_from_the_done_when_and_release_json(self):
        dw = "/admin/config/scheduler shows 'founder_mail_tick'; critical-lines-test passes; tools/team-tests/tree-ruling.php passes"
        got = donewhen.named_tests(dw, {'done_when': [{'test': 'tools/x-tests/y.php'}, {'page': '/a', 'shows': 'b'}]})
        self.assertEqual([s for s, _ in got], ['critical-lines-test', 'tools/team-tests/tree-ruling.php', 'tools/x-tests/y.php'])
        self.assertEqual(got[-1][1], 'release.json')
        self.assertEqual(donewhen.named_tests("/admin/x shows 'y'; the email arrives", {}), [])

    def test_found_by_name_path_or_folder(self):
        f = donewhen.test_found
        self.assertTrue(f('critical-lines-test', FILES))          # the name less its -test
        self.assertTrue(f('donewhen-2067-test', FILES))           # a .test.mjs file
        self.assertTrue(f('team-tests', FILES))                   # "team-tests passes": the folder
        self.assertTrue(f('tools/team-tests/tree-ruling.php', FILES))
        self.assertFalse(f('tree-ruling-test', {'tools/page-audit/tree-ruling.php'}))   # not under tools/*-tests/
        self.assertFalse(f('tools/team-tests/other.php', FILES))
        self.assertFalse(f('paid-ledger-test', FILES))

    def test_missing_says_which(self):
        miss = donewhen.missing_tests('tree-ruling-test passes; paid-ledger-test passes', {'done_when': [{'test': 'tools/scheduler-tests/gone.php'}]}, FILES)
        self.assertEqual(miss, ['paid-ledger-test (paid-ledger-test passes)', 'tools/scheduler-tests/gone.php (release.json)'])
        self.assertIn('are not in the commit being landed', donewhen.missing_why(miss))
        self.assertEqual(donewhen.missing_tests('', {}, set()), [])


class CannotRun(unittest.TestCase):
    """#679 (run 50045208264): one-dialog.cjs died on require('playwright'); the verdict said only "exit 1: …  Node.js v20.20.2"
    and the release withdrew. A test the check can't run is unrun (a person looks), never a block."""
    OUT679 = ("node:internal/modules/cjs/loader:1228\n  throw err;\n  ^\n\nError: Cannot find module 'playwright'\nRequire stack:\n"
              "- /home/runner/work/traversence/traversence/tools/pulse-tests/one-dialog.cjs\n    at Module._resolveFilename (node:internal/modules/cjs/loader:1225:15)\n"
              "  code: 'MODULE_NOT_FOUND',\n}\n\nNode.js v20.20.2")

    def test_reads(self):
        self.assertEqual(donewhen.cannot_run(self.OUT679), 'playwright is not installed where the check runs')
        self.assertIn('ModuleNotFoundError', 'ModuleNotFoundError: ' + donewhen.cannot_run("ModuleNotFoundError: No module named 'pymysql'"))
        self.assertIn('pymysql', donewhen.cannot_run("ModuleNotFoundError: No module named 'pymysql'"))
        self.assertIn('invalid URL', donewhen.cannot_run('page.goto: Protocol error (Page.navigate): Cannot navigate to invalid URL'))
        self.assertEqual(donewhen.cannot_run('FAIL 390: no dialog on screen\n\n10 passed, 2 failed'), '')
        self.assertEqual(donewhen.first_error(self.OUT679), "Error: Cannot find module 'playwright'")

    def test_run(self):
        t = tempfile.mkdtemp(); os.makedirs(os.path.join(t, 'tools', 'x-tests')); os.makedirs(os.path.join(t, 'mirror', 'sync-app'))
        with open(os.path.join(t, 'tools', 'x-tests', 'needs.py'), 'w') as f:
            f.write('import not_here_2067\n')
        with open(os.path.join(t, 'tools', 'x-tests', 'fails.py'), 'w') as f:
            f.write('import sys\nprint("FAIL one")\nraise AssertionError("the case is a dialog")\n')
        r = donewhen.run_tests([{'test': 'tools/x-tests/needs.py', 'what': 'w'}, {'test': 'tools/x-tests/fails.py', 'what': 'w'}],
                               os.path.join(t, 'mirror'), '', docs=t)
        self.assertIsNone(r[0]['ok']); self.assertIn('could not run in the release check: not_here_2067', r[0]['why'])
        self.assertIs(r[1]['ok'], False); self.assertIn('AssertionError: the case is a dialog', r[1]['why'])


class SendRefuses(unittest.TestCase):
    def guard(self, plan, have):
        """send.guard in-process on a zip with this release.json; DOCS points at a tree holding `have` (nothing claimed or sent)."""
        import send
        t = tempfile.mkdtemp()
        for p in have:
            os.makedirs(os.path.dirname(os.path.join(t, p)), exist_ok=True); open(os.path.join(t, p), 'w').write('<?php exit(0);\n')
        os.makedirs(os.path.join(t, 'mirror'))
        z = os.path.join(t, 'named-test-never-sent.zip')
        with zipfile.ZipFile(z, 'w') as f:
            f.writestr('release.json', json.dumps(plan)); f.writestr('app/lib/X.php', '<?php\n')
        old = send.DOCS
        send.DOCS = t
        try:
            with zipfile.ZipFile(z) as f:
                send.guard(argparse.Namespace(mirror=os.path.join(t, 'mirror')), os.path.basename(z), plan, f)
        except SystemExit as e:
            return str(e.code)
        finally:
            send.DOCS = old
        return ''

    def test_a_named_test_missing_is_refused_at_prestage(self):
        plan = {'title': 't', 'why': 'w', 'ticket': 999999, 'done_when': [{'test': 'tools/scheduler-tests/critical-lines.php', 'what': 'x'}]}
        out = self.guard(plan, [])
        self.assertIn('Refused at PRE-STAGE', out); self.assertIn('tools/scheduler-tests/critical-lines.php (release.json)', out)
        self.assertIn('in this working tree', out)
        self.assertNotIn('critical-lines', self.guard(plan, ['tools/scheduler-tests/critical-lines.php']))


if __name__ == '__main__':
    unittest.main()
