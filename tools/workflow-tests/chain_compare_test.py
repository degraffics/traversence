#!/usr/bin/env python3
"""#2423 and #2405: what the release check answers from the chain test's two runs, with the zip and on live alone (donewhen.py chain_compare()), what
send.py keeps of it as reasons, and what a session's re-run prints. The chain test here is a made-up script: no PHP and no database are used.

    python3 tools/workflow-tests/chain_compare_test.py
"""
import contextlib, io, json, os, re, shutil, subprocess, sys, tempfile, unittest, zipfile
from unittest import mock

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import donewhen, refusal_reasons as rr, send  # noqa: E402

FILE = 'app/lib/TaskCall.php'
A, B, C = '[plan] a', '[verify] b', '[landed] c'


def run(ok=(), fail=(), skip=(), end=True, rc=None, count=None):
    """What a made-up run prints and its exit code, as the first line of the file it reads."""
    lines = ['  ok  ' + x for x in ok] + ['FAIL  %s — got' % x for x in fail] + ["skip  %s — pytest isn't on this machine" % x for x in skip]
    n = len(fail) if count is None else count
    if end:
        lines.append('e2e chain: 1/2 steps pass, %d check%s failed%s' % (n, '' if n == 1 else 's', ', %d skipped' % len(skip) if skip else ''))
    return {'out': lines, 'rc': (1 if fail else 0) if rc is None else rc}


CANNOT = {'out': ["cannot run: the test database didn't answer"], 'rc': 3}
FATAL = {'out': [], 'rc': 255}


class Table(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.t, True)
        os.makedirs(os.path.join(self.t, 'bin'))
        php = os.path.join(self.t, 'bin', 'php')
        with open(php, 'w') as f:
            f.write('#!%s\nimport json, sys\nd = json.load(open(sys.argv[2] + "/lib/TaskCall.php"))\nprint("\\n".join(d["out"]))\nsys.exit(d["rc"])\n' % sys.executable)
        os.chmod(php, 0o755)
        env = {k: v for k, v in os.environ.items() if not re.match(r'DB_|MYSQL_|BENCH_|TV_', k)}
        p = mock.patch.dict(os.environ, dict(env, PATH=os.path.join(self.t, 'bin') + os.pathsep + os.environ['PATH']), clear=True)
        p.start()
        self.addCleanup(p.stop)

    def compare(self, mine, live):
        """chain_compare's answer, and the reasons send.py's pipeline_check keeps for the same zip."""
        lib = os.path.join(self.t, 'm', 'sync-app', 'lib')
        os.makedirs(lib, exist_ok=True)
        with open(os.path.join(lib, 'TaskCall.php'), 'w') as f:
            json.dump(live, f)
        zp = os.path.join(self.t, 'x.zip')
        with zipfile.ZipFile(zp, 'w') as z:
            z.writestr('release.json', '{"ticket": 2423}')
            z.writestr(FILE, json.dumps(mine))
        mirror, told = os.path.join(self.t, 'm'), os.path.join(self.t, 'told')
        open(told, 'w').close()
        r = donewhen.chain_compare(zp, mirror, {FILE}, os.path.join(DOCS, rr.CHAIN_TEST))
        with mock.patch.dict(os.environ, TV_REFUSALS=told), contextlib.redirect_stdout(io.StringIO()):
            why = send.pipeline_check(zp, mirror)
        self.assertEqual(why, r['why'])
        self.assertEqual(bool(why), r['ok'] is not True)   # anything but a pass sends nothing
        with open(told) as f:
            self.reasons = rr.read(f.read())
        self.zip, self.mirror = zp, mirror
        return r

    def names_nothing(self, r):
        self.assertEqual((r['new'], r['missing'], r['skipped']), ([], [], []))

    def test_both_whole(self):
        self.assertIs(self.compare(run([A, B]), run([A, B]))['ok'], True)
        r = self.compare(run([A], [B]), run([A], [B]))   # live fails it too
        self.assertIs(r['ok'], True)
        self.assertIn("(not this zip's): " + B, '\n'.join(r['say']))
        r = self.compare(run([], [A, B]), run([A], [B]))
        self.assertEqual((r['ok'], r['new']), (False, [A]))
        self.assertIn('new with this zip: ' + A, r['why'])

    def test_a_check_that_vanished_is_refused_by_name(self):
        for mine in (run([A]), run([], [A])):   # also when the zip's run passes
            r = self.compare(mine, run([B], [A]))
            self.assertEqual((r['ok'], r['new'], r['missing']), (False, [], [B]))
            self.assertIn('missing with this zip: ' + B, r['why'])
            self.assertEqual([(x['code'], x.get('how'), x['check']) for x in self.reasons], [('chain-test/fails', 'missing', B)])

    def test_a_check_skipped_only_with_the_zip_is_refused_and_one_skipped_on_live_too_is_said(self):
        r = self.compare(run([A], skip=[C]), run([A, C]))
        self.assertEqual((r['ok'], r['new'], r['skipped']), (False, [], [C]))
        self.assertEqual([x.get('how') for x in self.reasons], ['skipped'])
        r = self.compare(run([A], skip=[C]), run([A], skip=[C]))
        self.assertIs(r['ok'], True)
        self.assertIn('Skipped', '\n'.join(r['say']))
        self.assertIn(C, '\n'.join(r['say']))

    def test_the_zip_stops_it(self):
        for mine in (run([A], [B], end=False), run([A, B], end=False, rc=0), FATAL, CANNOT, run([A], [B], rc=255), run([A], [B], count=0), run([A], [B], rc=0)):
            r = self.compare(mine, run([A], [B]))   # #2405: it named only a check that live fails too
            self.assertIs(r['ok'], False, mine)
            self.names_nothing(r)
            self.assertTrue(r['end'])
            self.assertEqual([(x['code'], x['check']) for x in self.reasons], [('chain-test/fails', rr.NONE_NAMED)])

    def test_live_cannot_be_looked_at_so_nothing_is_called_new(self):
        for live in (FATAL, CANNOT, run([A], end=False)):
            for mine in (FATAL, CANNOT, run([A], [B]), run([A, B], skip=[C]), run([A], end=False)):
                r = self.compare(mine, live)
                self.assertIsNone(r['ok'], (mine, live))
                self.names_nothing(r)
                self.assertIn('could not run: on live without this zip it ', r['why'])
                self.assertEqual([x['code'] for x in self.reasons], ['chain-test/not-run'])

    def test_a_clean_zip_passes_a_stopped_live_and_the_log_says_how_far_it_compared(self):
        r = self.compare(run([A, B]), run([A], end=False, rc=255))
        self.assertIs(r['ok'], True)
        self.assertIn('Compared in part: on live without this zip the chain test stops after "%s"' % A, '\n'.join(r['say']))
        r = self.compare(run([B]), run([A], end=False, rc=255))
        self.assertEqual((r['ok'], r['missing']), (False, [A]))

    def test_the_command_names_each_kind_in_its_own_words(self):
        self.compare(run([], [A], skip=[C]), run([A, B, C]))
        out = io.StringIO()
        with contextlib.redirect_stdout(out), mock.patch.dict(os.environ, GITHUB_ACTIONS=''):
            rc = donewhen.main(['tests', '--zip', self.zip, '--mirror', self.mirror, '--test', rr.CHAIN_TEST])
        last = out.getvalue().split('== Result')[1]
        self.assertEqual(rc, 1)
        for line in ('  New failing check: ' + A, '  Missing with this zip: ' + B, '  Skipped with this zip: ' + C):
            self.assertIn(line + '\n', last)
        self.assertEqual(last.count('New failing check'), 1)
        self.assertEqual({k: v + ': ' for k, v in rr.HOW.items()}, donewhen.GONE)


    def test_a_pass_says_how_many_checks_were_skipped(self):
        self.compare(run([A], skip=[C]), run([A], skip=[C]))
        out = io.StringIO()
        with contextlib.redirect_stdout(out), mock.patch.dict(os.environ, GITHUB_ACTIONS=''):
            rc = donewhen.main(['tests', '--zip', self.zip, '--mirror', self.mirror, '--test', rr.CHAIN_TEST])
        self.assertEqual(rc, 0)
        self.assertIn('  passes\n  1 check was skipped, with the zip and on live: ', out.getvalue().split('== Result')[1])


class Read(unittest.TestCase):
    def test_only_the_tests_own_last_line_proves_it_finished(self):
        good, last = '  ok  %s\n' % A, 'e2e chain: 1/1 steps pass, 0 checks failed'
        self.assertTrue(donewhen.chain_read(0, good + last + '\n')['whole'])
        for out in (good + last + '\nPHP Fatal error: x\n', good + last + ', and more\n', good + 'x ' + last + '\n', good, last.replace('0', '1', 1), ''):
            self.assertFalse(donewhen.chain_read(0, out)['whole'], out)

    def test_cannot_run_is_believed_only_with_its_own_exit_code(self):
        out = "cannot run: the test database didn't answer\n"
        self.assertEqual(donewhen.chain_read(3, out)['end'], out.strip())
        for rc in (0, 1, 2, 255):
            self.assertEqual(donewhen.chain_read(rc, out)['end'], 'stops before its first check (exit %d)' % rc)


class Limit(unittest.TestCase):
    def test_only_the_listed_test_gets_longer_and_the_message_names_the_limit_it_had(self):
        self.assertEqual(donewhen.LONGER, {'tools/batch-tests/chain_repeat_test.py': 300})
        t = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, t, True)
        names = ['tools/batch-tests/chain_repeat_test.py', 'tools/x-tests/chain_repeat_test.py']
        for n in names:
            os.makedirs(os.path.dirname(os.path.join(t, n)))
            open(os.path.join(t, n), 'w').close()
        had = []

        def slow(cmd, cwd, env, timeout, **k):   # sm-release-test-sandbox: a named test runs through sandbox.run, with its limit
            had.append(timeout)
            raise subprocess.TimeoutExpired(cmd, timeout)
        with mock.patch.object(donewhen.sandbox, 'run', slow):
            got = donewhen.run_tests([{'test': n, 'what': ''} for n in names], t, '', docs=t)
        self.assertEqual(had, [300, 120])
        self.assertEqual([r['why'] for r in got], ['timed out after 300 s', 'timed out after 120 s'])

    def test_the_ticket_record_names_no_120_seconds_for_it(self):
        rel = dict(stem='x-2423', pr=1, ticket=2423, key='k', rc=1, me='session_x', flags=[])
        for tests, says in ((['tools/x-tests/a.py'], '120-second limit'), (['tools/x-tests/a.py', 'tools/batch-tests/chain_repeat_test.py'], 'time limit')):
            self.assertIn(', its %s included:' % says, str(rr.render([dict(code='named-test', test=n) for n in tests], rel)))


class Words(unittest.TestCase):
    def test_the_ticket_record_names_each_kind(self):
        rel = dict(stem='x-2423', pr=1, ticket=2423, key='k', rc=1, me='session_x', flags=[])
        rec = rr.render([dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=A), dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=B, how='missing'),
                         dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=C, how='skipped')], rel)
        for line in ('New failing check: ' + A, 'Missing with this zip: ' + B, 'Skipped with this zip: ' + C):
            self.assertIn(line + '\n', str(rec))
        gone = [dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=B, how='missing')]
        rec, log = str(rr.render(gone, rel)), '\n'.join(rr.log_lines(gone, rel))
        self.assertIn('Not sent: the end-to-end chain test doesn\'t run every check with this zip.', rec)
        self.assertIn('correct what keeps each check listed from running and passing', rec)
        self.assertIn('If the command marks none: ', rec)   # a tool that wasn't found may not be the zip's doing
        mixed = str(rr.render([dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=A)] + gone, rel))
        self.assertIn('Not sent: the end-to-end chain test fails with this zip.', mixed)
        self.assertIn('marks each check that newly fails, is missing or is skipped:', rec)
        self.assertIn(', missing with this zip: ' + B, log)
        self.assertIn(', skipped with this zip: ' + C, '\n'.join(rr.log_lines([dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=C, how='skipped')], rel)))
        for words in (rec, log):
            self.assertNotIn('failing check', words.replace('checks that fail on live', ''))   # nothing failed
        self.assertNotIn('how', rr.read(json.dumps(dict(code='chain-test/fails', test=rr.CHAIN_TEST, check=A, how='x')))[0])   # a word of its own only

    def test_the_real_tests_skip_and_last_line_are_the_ones_read_here(self):
        with open(os.path.join(DOCS, rr.CHAIN_TEST), encoding='utf-8') as f:
            src = f.read()
        self.assertIn('echo "skip  [$step] $n — $lacks isn\'t on this machine\\n"', src)
        self.assertIn('echo "\\ne2e chain: "', src)
        lacks = set(re.findall(r"\? '' : '(\w{2,})'|\? '(Node)'", src))
        names = {x or y for x, y in lacks}
        self.assertEqual(names, {'pytest', 'Python', 'Node', 'Playwright'})
        for n in names:   # a skip must never make a failed run read as one that couldn't run
            self.assertEqual(donewhen.cannot_run("skip  [landed] x — %s isn't on this machine" % n), '')


if __name__ == '__main__':
    unittest.main(argv=sys.argv[:1])   # run_tests adds the laid-out app's folder, which isn't a test's name
