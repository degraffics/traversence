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
