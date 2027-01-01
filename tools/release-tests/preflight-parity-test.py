#!/usr/bin/env python3
"""tools/release-tests/preflight-parity-test.py — #2540's Done-when (plan handoffs/2540-plan.md): `release_send.py preflight` refuses what
release-send refuses. #2959 (failure-no-ticket), #2960 (stale-base), #2523 and #2534 (a named test missing from the repo) and the three
of handoffs/2523-build.md were each refused only after the push: preflight stopped before send.py.
(a) By source: every refusal send.py can make before its claims sits on the path `--check-only` runs (send.py's own AST), and only
    the named zip-check, delivery-log and inbox steps come after it.
(b) By fixture: for each refusal named in the tickets, a zip that send.py refuses as release-send's send job runs it is refused by
    preflight's send_check() with the same code; a clean zip passes; no mirror is a refusal.
  python3 tools/release-tests/preflight-parity-test.py   (exit 0: no check failed)
"""
import ast, json, os, subprocess, sys, tempfile, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, PA)
import release_send as rs  # noqa: E402
import refusal_reasons  # noqa: E402

SEND = os.path.join(PA, 'send.py')
SESSION = 'session_01CXLi5ji879ZqHpkgHpz3Qa'
NOTE = 'Parity fixture, built on Sync: 2026-12-25 10:00 UTC'
TEST = 'tools/release-tests/preflight-parity-test.py'
LIB = 'app/lib/ParityFixture.php'
CLEAN = "<?php\nfinal class ParityFixture {\n    public static function one(): int { return 1; }\n}\n"
LOG_ONLY = ("<?php\nfinal class ParityFixture {\n    public static function one(): int {\n        try { return self::two(); }\n"
            "        catch (\\Throwable $e) { error_log('parity fixture failed: ' . $e->getMessage()); return 0; }\n    }\n"
            "    private static function two(): int { return 2; }\n}\n")
# the steps at or after send.py's claims: the zip check holds claims (zipcheck's own codes), then the delivery log and the inbox
AFTER = {'take_claims', 'fence_check', 'delivery-log', 'name-used/inbox', 'zipcheck'}


def plan(**k):
    p = {'ticket': 2540, 'title': 'Parity fixture', 'why': 'preflight-parity-test.py', 'scope': ['app/lib/'], 'tests': [TEST],
         'evidence': 'preflight-parity-test.py: the fixture zip for each refusal code', 'switch': '', 'proposals': []}
    p.update(k)
    return {x: y for x, y in p.items() if y is not None}


def sh(*a, cwd):
    return subprocess.run(a, cwd=cwd, check=True, capture_output=True, text=True).stdout.strip()


class Source(unittest.TestCase):
    """(a): the check-only stop comes after every refusal send.py makes before its claims."""
    def test_every_refusal_before_the_claims_is_on_the_check_only_path(self):
        tree = ast.parse(open(SEND).read())
        main = next(f for f in tree.body if isinstance(f, ast.FunctionDef) and f.name == 'main')
        stop = next(n.lineno for n in ast.walk(main) if isinstance(n, ast.If) and 'check_only' in ast.unparse(n.test) and 'door_only' not in ast.unparse(n.test))
        claims = next(n.lineno for n in ast.walk(main) if isinstance(n, ast.Call) and ast.unparse(n.func) == 'take_claims')
        self.assertLess(stop, claims, 'check-only stops before the claims')
        calls = [(n.lineno, ast.unparse(n.func)) for n in ast.walk(main) if isinstance(n, ast.Call)]
        for must in ('guard', 'pipeline_check', 'door_problems', 'ticket_rule.check', 'more_refused'):
            self.assertTrue([ln for ln, f in calls if f == must and ln < stop], '%s runs before the check-only stop' % must)
        door = next(f for f in tree.body if isinstance(f, ast.FunctionDef) and f.name == 'door_problems')   # sm-preflight-send-drift: the one door
        inner = {ast.unparse(n.func) for n in ast.walk(door) if isinstance(n, ast.Call)}
        for must in ('package_gate.problems', 'map_problems', 'failure_problems'):
            self.assertIn(must, inner, '%s is in the door both paths reach' % must)
        after = sorted({f for ln, f in calls if ln > stop and f in ('take_claims', 'fence_check', 'refuse', 'subprocess.call')})
        self.assertEqual(after, ['fence_check', 'refuse', 'subprocess.call', 'take_claims'])
        late = [ast.unparse(n.args[1]) for n in ast.walk(main) if isinstance(n, ast.Call) and ast.unparse(n.func) == 'refuse' and n.lineno > stop]
        self.assertEqual(sorted(late), ["'delivery-log'", "'name-used'", 'CODED'], 'only the zip check, the delivery log and the inbox come after')

    def test_the_hook_keeps_the_pre_door_checks_only(self):
        self.assertIn('fetch=False, door=False', open(os.path.join(DOCS, 'tools', 'session-hooks', 'align.py')).read())   # ADR condition 3

    def test_preflight_and_the_send_job_give_send_py_the_same_flags(self):
        src = open(os.path.join(PA, 'release_send.py')).read()
        self.assertEqual(src.count('+ send_args(ho)'), 3, 'cmd_send, door and send_check build send.py\'s flags in one place')
        ho = {'note': NOTE, 'session': SESSION, 'drops': 'x', 'callers_checked': 'y', 'allow_pending': 'z.zip', 'team_ticket': 5}
        self.assertEqual(rs.send_args(ho), ['--note', NOTE, '--session', SESSION, '--drops', 'x', '--callers-checked', 'y', '--allow-pending', 'z.zip', '--team-ticket', '5'])


class Fixtures(unittest.TestCase):
    """(b): send.py as release-send's send job runs it, and preflight's send_check, on the same zip."""
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='parity-')
        m = cls.mirror = os.path.join(cls.tmp, 'mirror')
        os.makedirs(os.path.join(m, 'sync-app', 'lib')); os.makedirs(os.path.join(m, 'sync-storage')); os.makedirs(os.path.join(m, 'sync-trvgo'))
        open(os.path.join(m, 'sync-app', 'lib', 'Other.php'), 'w').write('<?php\n')
        sh('git', 'init', '-q', cwd=m)
        for k, v in (('user.name', 't'), ('user.email', 't@example.invalid')):
            sh('git', 'config', k, v, cwd=m)
        env = dict(os.environ, GIT_AUTHOR_DATE='2026-12-25T09:00:00Z', GIT_COMMITTER_DATE='2026-12-25T09:00:00Z')
        sh('git', 'add', '-A', cwd=m); subprocess.run(['git', 'commit', '-qm', 'Sync: 2026-12-25 09:00 UTC'], cwd=m, env=env, check=True)
        open(os.path.join(m, 'sync-app', 'lib', 'Stale.php'), 'w').write('<?php\n// changed live after the build\n')
        env = dict(os.environ, GIT_AUTHOR_DATE='2026-12-25T11:00:00Z', GIT_COMMITTER_DATE='2026-12-25T11:00:00Z')
        sh('git', 'add', '-A', cwd=m); subprocess.run(['git', 'commit', '-qm', 'Sync: 2026-12-25 11:00 UTC'], cwd=m, env=env, check=True)

    def zip(self, stem, p, files):
        zp = os.path.join(self.tmp, stem + '.zip')
        with zipfile.ZipFile(zp, 'w') as z:
            z.writestr('release.json', p if isinstance(p, str) else json.dumps(p))
            for n, t in files.items():
                z.writestr(n, t)
        return zp

    def send_job(self, zp, note):
        """send.py as release-send.yml's send job runs it (cmd_send: CHECKOUT_LOCAL, no token): its exit code and its refusal codes."""
        fd, path = tempfile.mkstemp(dir=self.tmp); os.close(fd)
        env = {k: v for k, v in os.environ.items() if 'TOKEN' not in k and 'SECRET' not in k}
        env.update(CHECKOUT_LOCAL='1', **{refusal_reasons.ENV: path})
        p = subprocess.run([sys.executable, SEND, zp, '--mirror', self.mirror] + rs.send_args({'note': note, 'session': SESSION}),
                           cwd=DOCS, env=env, capture_output=True, text=True)
        return p.returncode, {r['code'] for r in refusal_reasons.read(open(path).read())}

    def preflight(self, zp, note):
        return rs.send_check(os.path.basename(zp)[:-4], open(zp, 'rb').read(), {'note': note, 'session': SESSION}, self.mirror, DOCS)

    CASES = (   # (code, release.json, files, note): each refusal the tickets name, and the door's others before the claims
        ('failure-no-ticket', plan(), {LIB: LOG_ONLY}, NOTE),                         # cart R1, PR #2959
        ('stale-base', plan(), {'app/lib/Stale.php': CLEAN}, NOTE),                  # #2532, PR #2960
        ('missing-tests', plan(tests=['tools/release-tests/no-such-test.py']), {LIB: CLEAN}, NOTE),   # #2523, #2534
        ('no-sync-time', plan(), {LIB: CLEAN}, 'Parity fixture, built on Sync: YYYY-MM-DD HH:MM UTC'),   # handoffs/2523-build.md 1
        ('ticket', plan(ticket=None), {LIB: CLEAN}, NOTE),
        ('release-json', '{not json', {LIB: CLEAN}, NOTE),
        ('no-scope', plan(scope=None), {LIB: CLEAN}, NOTE),
        ('out-of-scope', plan(scope=['app/lib/Only.php']), {LIB: CLEAN}, NOTE),
        ('no-tests', plan(tests=None), {LIB: CLEAN}, NOTE),
        ('missing-evidence', plan(evidence=None), {LIB: CLEAN}, NOTE),
        ('removals', plan(removes=['app/lib/Gone.php']), {LIB: CLEAN}, NOTE),
        ('not-site-path', plan(scope=['app/lib/', 'tools/']), {LIB: CLEAN, 'tools/x.py': ''}, NOTE),
        ('switch', plan(switch='no_such_switch_2540'), {LIB: CLEAN}, NOTE),
    )

    @unittest.skipIf(os.environ.get('TV_SEND_CHECK_NESTED'), 'run as a named test by an outer send.py --check (sm-send-check): its cases ran there')
    def test_each_refusal_of_the_send_job_is_preflights_too(self):
        for i, (code, p, files, note) in enumerate(self.CASES):
            with self.subTest(code=code):
                zp = self.zip('parity-%d' % i, p, files)
                rc, codes = self.send_job(zp, note)
                self.assertNotEqual(rc, 0, 'the send job refuses it'); self.assertIn(code, codes)
                why = self.preflight(zp, note)
                self.assertEqual(len(why), 1); self.assertIn(code, why[0].split(':')[0], 'preflight names the same code')
                self.assertIn('send.py --check: ', why[0], 'preflight gives send.py --check\'s whole list (sm-send-check)')

    @unittest.skipIf(os.environ.get('PARITY_NESTED'), 'run by the clean case\'s own named-test step: not again inside it')
    def test_a_clean_zip_passes_preflight(self):
        os.environ['PARITY_NESTED'] = '1'   # send.py runs this file as the ticket's named test: the run inside skips this case
        self.addCleanup(os.environ.pop, 'PARITY_NESTED', None)
        self.assertEqual(self.preflight(self.zip('parity-clean', plan(), {LIB: CLEAN}), NOTE), [])
        self.assertEqual(sh('git', 'status', '--porcelain', cwd=self.mirror), '', 'the mirror is never changed')

    def test_no_mirror_is_a_refusal_never_a_pass(self):
        self.assertEqual(rs.find_mirror(self.tmp, os.path.join(self.tmp, 'none')) if not os.environ.get('TV_MIRROR') else '', '')
        self.assertIn('not a pass', rs.NO_MIRROR)
        self.assertEqual(rs.find_mirror(DOCS, self.mirror), self.mirror)

    def test_check_only_never_goes_with_door_only(self):
        p = subprocess.run([sys.executable, SEND, self.zip('parity-door', plan(), {LIB: CLEAN}), '--mirror', self.mirror, '--note', NOTE,
                            '--check-only', '--door-only'], cwd=DOCS, capture_output=True, text=True, env=dict(os.environ, GITHUB_ACTIONS='true'))
        self.assertNotEqual(p.returncode, 0); self.assertIn('never goes with --door-only', p.stderr)


if __name__ == '__main__':
    unittest.main(argv=sys.argv[:1])   # send.py's named-test step passes its own arguments
