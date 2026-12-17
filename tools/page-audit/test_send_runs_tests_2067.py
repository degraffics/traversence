#!/usr/bin/env python3
"""#2067 r2j (the senior CEO, 2026-12-17: "send.py refuses a zip whose ticket's named tests fail locally, so red work never reaches
staging; the staging gate stays as backstop"): send.guard runs the named tests as the staging look does (donewhen.run_tests: the live
mirror with the zip laid over it, no secrets) and refuses on a failure; a test that can't run here (no database) doesn't refuse.
Run: python3 -m pytest -q tools/page-audit/test_send_runs_tests_2067.py"""
import argparse, json, os, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)


def guard(tests, lib=True):
    import send
    t = tempfile.mkdtemp()
    for name, body in tests.items():
        p = os.path.join(t, 'tools', 'x-tests', name)
        os.makedirs(os.path.dirname(p), exist_ok=True); open(p, 'w').write(body)
    os.makedirs(os.path.join(t, 'mirror', 'sync-app', 'lib' if lib else 'admin'))
    plan = {'title': 't', 'why': 'w', 'ticket': 999999, 'done_when': [{'test': 'tools/x-tests/' + n, 'what': n} for n in tests]}
    z = os.path.join(t, 'runs-tests-never-sent.zip')
    with zipfile.ZipFile(z, 'w') as f:
        f.writestr('release.json', json.dumps(plan)); f.writestr('app/lib/Y.php', '<?php\n')
    old = send.DOCS; send.DOCS = t
    try:
        with zipfile.ZipFile(z) as f:
            send.guard(argparse.Namespace(mirror=os.path.join(t, 'mirror')), os.path.basename(z), plan, f)
    except SystemExit as e:
        return str(e.code)
    finally:
        send.DOCS = old
    return ''


class SendRunsNamedTests(unittest.TestCase):
    def test_a_failing_named_test_refuses(self):
        out = guard({'red.php': '<?php echo "FAIL the thing\\n"; exit(1);\n', 'green.php': '<?php exit(0);\n'})
        self.assertIn('Refused at PRE-STAGE', out)
        self.assertIn('its named tests fail here', out)
        self.assertIn('tools/x-tests/red.php', out)
        self.assertNotIn('green.php', out)

    def test_passing_tests_send(self):
        self.assertNotIn('named tests fail', guard({'green.php': '<?php exit(0);\n'}))

    def test_a_test_with_no_database_here_does_not_refuse(self):
        body = '<?php fwrite(STDERR, "PDOException: SQLSTATE[HY000] [2002] Connection refused\\n"); exit(255);\n'
        self.assertNotIn('named tests fail', guard({'db.php': body}))

    def test_no_live_lib_here_does_not_run_them(self):
        self.assertNotIn('named tests fail', guard({'red.php': '<?php exit(1);\n'}, lib=False))


if __name__ == '__main__':
    unittest.main()
