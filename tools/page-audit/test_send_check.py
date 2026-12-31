#!/usr/bin/env python3
"""sm-send-check (support move 1169): `send.py --check` reports every problem the send would refuse, in one run.

Lesson (release #326 r3d2b2, 2026-12-31): send.py stopped at its first refusal, so the release took five person-approved runs, each
refused for one new reason (release.json's fields and the map; done_when's format; a PRE-STAGE test; the mirror behind and a table with
no staging class; a stale base). One zip here carries one of each kind, and a single --check run must name them all, exit non-zero, and
leave the mirror, the claims, the delivery log and the inbox as they were. A clean zip's --check passes.
Run: python3 tools/page-audit/test_send_check.py
"""
import json, os, subprocess, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
SEND = os.path.join(HERE, 'send.py')
sys.path.insert(0, HERE)
import checkout  # noqa: E402
import refusal_reasons  # noqa: E402

SESSION = 'session_01SendCheckFixture0000000'
NOTE = 'send --check fixture, built on Sync: 2026-12-25 10:00 UTC'
CLEAN = "<?php\nfinal class SendCheckFixture {\n    public static function one(): int { return 1; }\n}\n"
DATAMOVE = ("<?php\nfinal class DataMove\n{\n    public const GROUPS = [\n        4 => ['The data pipeline', ['crawl_jobs', 'ai_jobs'], true],\n"
            "    ];\n\n    public const STAY_MAIN = [];\n}\n")


def sh(*a, cwd, env=None):
    return subprocess.run(a, cwd=cwd, check=True, capture_output=True, text=True, env=env).stdout.strip()


def put(path, text):
    with open(path, 'w') as f:
        f.write(text)


def ls(path):
    return sorted(os.listdir(path)) if os.path.isdir(path) else []


def commit(repo, msg, when):
    env = dict(os.environ, GIT_AUTHOR_DATE=when, GIT_COMMITTER_DATE=when)
    sh('git', 'add', '-A', cwd=repo)
    sh('git', 'commit', '-qm', msg, cwd=repo, env=env)


def plan(**k):
    p = {'ticket': 'sm-send-check', 'title': 'send --check fixture', 'why': 'test_send_check.py', 'scope': ['app/lib/', 'app/migrations/'],
         'evidence': 'test_send_check.py: every problem in one run', 'switch': '',
         'proposals': [], 'changes': [{'what': 'a fixture', 'where': 'nowhere'}]}
    p.update(k)
    return {x: y for x, y in p.items() if y is not None}


class SendCheck(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='send-check-')
        bare = os.path.join(cls.tmp, 'live.git')
        sh('git', 'init', '-q', '--bare', '-b', 'main', bare, cwd=cls.tmp)
        work = os.path.join(cls.tmp, 'sync')   # the sync's side: it pushes each Sync commit
        sh('git', 'clone', '-q', bare, work, cwd=cls.tmp)
        for k, v in (('user.name', 't'), ('user.email', 't@example.invalid')):
            sh('git', 'config', k, v, cwd=work)
        sh('git', 'checkout', '-q', '-b', 'main', cwd=work)
        for d in ('sync-app/lib', 'sync-app/admin', 'sync-storage', 'sync-trvgo'):
            os.makedirs(os.path.join(work, d), exist_ok=True)
        put(os.path.join(work, 'sync-app/lib/Stale.php'), '<?php\n')
        put(os.path.join(work, 'sync-app/lib/staging-tables.php'), "<?php\nreturn ['users' => 'records'];\n")
        put(os.path.join(work, 'sync-app/admin/DataMove.php'), DATAMOVE)
        commit(work, 'Sync: 2026-12-25 09:00 UTC', '2026-12-25T09:00:00Z')
        put(os.path.join(work, 'sync-app/lib/Stale.php'), '<?php\n// changed live after the build\n')
        commit(work, 'Sync: 2026-12-25 11:00 UTC', '2026-12-25T11:00:00Z')
        sh('git', 'push', '-q', 'origin', 'main', cwd=work)
        m = cls.mirror = os.path.join(cls.tmp, 'mirror')   # the builder's mirror, cloned now: then the sync moves on without it
        sh('git', 'clone', '-q', bare, m, cwd=cls.tmp)
        put(os.path.join(work, 'sync-app/lib/Later.php'), '<?php\n')
        commit(work, 'Sync: 2026-12-25 12:00 UTC', '2026-12-25T12:00:00Z')
        sh('git', 'push', '-q', 'origin', 'main', cwd=work)
        cls.fresh = os.path.join(cls.tmp, 'fresh')   # a mirror at the newest sync, for the clean case
        sh('git', 'clone', '-q', bare, cls.fresh, cwd=cls.tmp)

    def zip(self, stem, p, files):
        zp = os.path.join(self.tmp, stem + '.zip')
        with zipfile.ZipFile(zp, 'w') as z:
            z.writestr('release.json', json.dumps(p))
            for n, t in files.items():
                z.writestr(n, t)
        return zp

    def check(self, zp, mirror, note=NOTE):
        fd, path = tempfile.mkstemp(dir=self.tmp); os.close(fd)
        env = {k: v for k, v in os.environ.items() if 'TOKEN' not in k and 'SECRET' not in k}
        env.update(CHECKOUT_LOCAL='1', **{refusal_reasons.ENV: path})
        p = subprocess.run([sys.executable, SEND, zp, '--mirror', mirror, '--note', note, '--session', SESSION, '--check'],
                           cwd=DOCS, env=env, capture_output=True, text=True, timeout=600)
        with open(path) as f:
            return p, {r['code'] for r in refusal_reasons.read(f.read())}

    def state(self, mirror):
        claims = os.path.join(DOCS, checkout.REL)
        with open(claims) if os.path.exists(claims) else open(os.devnull) as f:
            held = f.read()
        return (sh('git', 'rev-parse', 'HEAD', cwd=mirror), sh('git', 'status', '--porcelain', cwd=mirror), held,
                ls(os.path.join(DOCS, 'releases', 'inbox')), ls(os.path.join(DOCS, 'deliveries')), sh('git', 'status', '--porcelain', cwd=DOCS))

    def test_every_problem_in_one_run(self):
        p = plan(scope=None, tests=None, evidence=None,   # run 1: release.json's fields
                 done_when=[{'item': 'the page shows it', 'how': 'width 390'}])   # run 2: the map's format, not reach.py's
        zp = self.zip('send-check-many', p, {
            'app/lib/Stale.php': CLEAN,   # run 5: a later sync changed a file this zip carries (stale base)
            'app/migrations/2026-12-31_zone_naming.sql': 'CREATE TABLE zone_naming (id INT PRIMARY KEY);\n',   # run 4: no staging class (R14)
            'app/migrations/2026-12-31_ai.sql': 'ALTER TABLE ai_jobs ADD COLUMN x INT;\n',   # PRE-STAGE: a moved table (R34)
            'tools/stray.py': '',   # not a site path (R13)
        })
        before = self.state(self.mirror)
        r, codes = self.check(zp, self.mirror)
        out = r.stdout + r.stderr
        self.assertNotEqual(r.returncode, 0, out[-3000:])
        for code in ('no-scope', 'no-tests', 'missing-evidence', 'stale-base', 'done-when', 'not-site-path', 'wrong-database',
                     'stale-mirror', 'new-failure'):
            self.assertIn(code, codes, 'one --check run names %s; it said:\n%s' % (code, out[-4000:]))
        self.assertIn('zone_naming has no class in app/lib/staging-tables.php', out)
        self.assertIn('the mirror is behind', out)
        self.assertRegex(out, r'send\.py --check: \d+ problems')
        self.assertGreaterEqual(int(out.split("send.py --check: ")[1].split(" ")[0]), 10, "each door reason, refusal and zip-check BLOCK is its own problem")
        self.assertIn('Next:', out.split('send.py --check: ')[1], 'each problem says its fix')
        self.assertNotIn('unclaimed', codes, 'the claims the send would take are counted, in memory')
        self.assertEqual(self.state(self.mirror), before, 'nothing written: mirror, claims, inbox and delivery log as they were')

    def test_a_clean_zip_passes(self):
        zp = self.zip('send-check-clean', plan(tests=None, no_tests_reason='a fixture of test_send_check.py'), {'app/lib/SendCheckFixture.php': CLEAN})
        before = self.state(self.fresh)
        r, codes = self.check(zp, self.fresh, 'send --check fixture, built on Sync: 2026-12-25 12:00 UTC')
        self.assertEqual(r.returncode, 0, (r.stdout + r.stderr)[-3000:])
        self.assertIn('send.py --check: clean', r.stdout)
        self.assertEqual(self.state(self.fresh), before)


if __name__ == '__main__':
    unittest.main(argv=sys.argv[:1])
