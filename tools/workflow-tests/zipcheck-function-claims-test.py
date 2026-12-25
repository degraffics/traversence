#!/usr/bin/env python3
"""The zip check's in-flight test reads claims by function (queue move 22634).

#2534's one line in SupportRun::fromGit was refused because #2523, #2525, #2529 and #2532 held claims on other functions of
SupportRun.php. A claim now holds a zip back only where the zip changes a function it names, where it claims the whole file,
or where the zip changes a line outside any function. The refusal says which.
Run: python3 tools/workflow-tests/zipcheck-function-claims-test.py
"""
import os, shutil, subprocess, sys, tempfile, unittest, zipfile

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
import zipcheck  # noqa: E402

RUN = 'app/lib/SupportRun.php'
LIVE = ("<?php\nclass SupportRun {\n    const LIMIT = 3;\n\n    /** Where the run's code came from. */\n"
        "    public static function fromGit($t) {\n        return 'git';\n    }\n\n"
        "    public static function onTask($t) {\n        return 'task';\n    }\n\n"
        "    public static function applyVerify($t) {\n        return 1;\n    }\n}\n")
ME, OTHER = 'session_me', 'session_other'


def claim(fns, release='support-other-2523.zip', session=OTHER):
    return {'path': RUN, 'functions': fns, 'kind': 'change', 'session': session, 'why': 'test', 'since': '2026-12-25T14:53:00Z',
            'expires': '2099-01-01T00:00:00Z', 'release': release, 'callers': {}}


class FunctionClaims(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.mkdtemp()
        self.docs = os.path.join(self.t, 'docs')
        os.makedirs(os.path.join(self.docs, 'deliveries'))
        subprocess.run(['git', 'init', '-q', self.docs], check=True)
        self.mirror = os.path.join(self.t, 'mirror')
        os.makedirs(os.path.join(self.mirror, 'sync-app', 'lib'))
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'SupportRun.php'), 'w').write(LIVE)

    def tearDown(self):
        shutil.rmtree(self.t, ignore_errors=True)

    def pending(self, new, claims):
        zp = os.path.join(self.t, 'support-site-share-2534.zip')
        with zipfile.ZipFile(zp, 'w') as z:
            z.writestr(RUN, new)
        return zipcheck.others_pending(self.docs, zp, set(), ME, claims={'claims': claims}, fetch=False, mirror=self.mirror)

    def test_different_functions_pass(self):
        """#2534's case: one line in fromGit, others' claims on onTask and applyVerify."""
        new = LIVE.replace("return 'git';", "return 'git ' . $t;")
        self.assertEqual(self.pending(new, [claim(['onTask']), claim(['applyVerify'], 'support-founder-answer-2529.zip')]), [])

    def test_the_same_function_refuses_and_names_it(self):
        new = LIVE.replace("return 'git';", "return 'git ' . $t;")
        got = self.pending(new, [claim(['onTask']), claim(['fromGit', 'onTask'], 'support-founder-answer-2529.zip')])
        self.assertEqual([(n, f) for n, f, _ in got], [('support-founder-answer-2529', [RUN])])
        self.assertIn('(fromGit)', got[0][2])

    def test_a_whole_file_claim_refuses(self):
        new = LIVE.replace("return 'git';", "return 'git ' . $t;")
        got = self.pending(new, [claim([])])
        self.assertEqual([n for n, _, _ in got], ['support-other-2523'])
        self.assertIn('(the whole file)', got[0][2])

    def test_a_top_of_file_change_refuses(self):
        new = LIVE.replace('const LIMIT = 3;', 'const LIMIT = 4;')
        got = self.pending(new, [claim(['onTask'])])
        self.assertEqual([n for n, _, _ in got], ['support-other-2523'])
        self.assertIn('(top)', got[0][2])

    def test_an_added_line_inside_a_claimed_function_refuses(self):
        new = LIVE.replace("        return 'task';\n", "        $t = trim($t);\n        return 'task';\n")
        self.assertEqual(zipcheck.touched(RUN, LIVE, new), {'onTask'})
        self.assertEqual(len(self.pending(new, [claim(['onTask'])])), 1)

    def test_a_comment_above_a_function_goes_with_it(self):
        new = LIVE.replace("/** Where the run's code came from. */", "/** Where the run's code came from, and when. */")
        self.assertEqual(zipcheck.touched(RUN, LIVE, new), {'fromGit'})
        self.assertEqual(self.pending(new, [claim(['onTask'])]), [])

    def test_a_new_function_clashes_only_with_a_claim_on_its_name(self):
        new = LIVE.replace('\n}\n', '\n\n    public static function share($t) {\n        return 0;\n    }\n}\n')
        self.assertEqual(zipcheck.touched(RUN, LIVE, new), {'share'})
        self.assertEqual(self.pending(new, [claim(['onTask'])]), [])
        self.assertEqual(len(self.pending(new, [claim(['share'])])), 1)

    def test_my_own_claims_and_no_mirror_as_before(self):
        new = LIVE.replace("return 'git';", "return 'git ' . $t;")
        self.assertEqual(self.pending(new, [claim(['fromGit'], session=ME)]), [])
        zp = os.path.join(self.t, 'support-site-share-2534.zip')
        got = zipcheck.others_pending(self.docs, zp, set(), ME, claims={'claims': [claim(['onTask'])]}, fetch=False)
        self.assertEqual([n for n, _, _ in got], ['support-other-2523'])   # without the mirror, any claim on the file holds it


if __name__ == '__main__':
    r = unittest.main(exit=False, verbosity=1).result
    sys.exit(0 if r.wasSuccessful() else 1)
