"""land.py (#628): an apply's release reaches main or the call says why. A local bare origin stands in for GitHub's git; FakeGH for its API.

The case it replays: call 21-261210163003's PR #2175 conflicted on the generated deliveries/README.md because main moved meanwhile.
"""
import os, shutil, subprocess, sys, tempfile, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import land

ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))


def sh(cwd, *a):
    return subprocess.run(list(a), cwd=cwd, check=True, capture_output=True, text=True).stdout.strip()


def write(cwd, path, text):
    p = os.path.join(cwd, path); os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, 'w') as f:
        f.write(text)


def commit(cwd, msg):
    sh(cwd, 'git', 'add', '-A'); sh(cwd, 'git', '-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', msg)


REC = '{"zip": "%s", "built_on": "x", "recorded": "%s", "note": "n", "status": "pending", "live_in": "", "files": {}}'


class FakeGH:
    """Merges like GitHub: a PR merges when its branch merges into main without conflict."""
    def __init__(self, origin, branch, n=7):
        self.origin, self.branch, self.n, self.merged, self.pings, self.opened = origin, branch, n, False, 0, []

    def pr_for(self, zipname):
        return {'number': self.n, 'head': {'ref': self.branch}} if self.branch else None

    def _try(self):
        w = tempfile.mkdtemp()
        sh(w, 'git', 'clone', '-q', self.origin, '.')
        sh(w, 'git', 'fetch', '-q', 'origin', self.branch)
        p = subprocess.run(['git', '-c', 'user.name=t', '-c', 'user.email=t@t', 'merge', '-q', '--no-edit', 'origin/' + self.branch], cwd=w, capture_output=True)
        return w, p.returncode == 0

    def pr(self, n):
        w, ok = self._try(); shutil.rmtree(w)
        head = sh(self.origin, 'git', 'rev-parse', 'refs/heads/' + self.branch)
        return {'state': 'closed' if self.merged else 'open', 'merged': self.merged, 'mergeable': ok, 'head': {'sha': head}}

    def merge(self, n, sha):
        w, ok = self._try()
        if not ok:
            shutil.rmtree(w); return False, {'message': 'Pull Request is not mergeable'}
        sh(w, 'git', 'push', '-q', 'origin', 'HEAD:main'); shutil.rmtree(w); self.merged = True
        return True, {'merged': True}

    def open_pr(self, branch, title, body):
        self.branch = branch; self.opened.append(branch); return True, {'number': self.n, 'head': {'ref': branch}}

    def ping(self):
        self.pings += 1


class Land(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.origin = os.path.join(self.tmp, 'origin.git'); sh(self.tmp, 'git', 'init', '-q', '--bare', '-b', 'main', self.origin)
        self.seed = os.path.join(self.tmp, 'seed'); sh(self.tmp, 'git', 'clone', '-q', self.origin, self.seed)
        shutil.copytree(os.path.join(ROOT, 'tools', 'page-audit'), os.path.join(self.seed, 'tools', 'page-audit'),
                        ignore=shutil.ignore_patterns('*-tests', '__pycache__', 'node_modules'))
        write(self.seed, 'deliveries/old.json', REC % ('old.zip', '2026-12-10 10:00 UTC'))
        write(self.seed, 'releases/inbox/README.md', 'inbox\n'); write(self.seed, 'notes.md', 'a\n')
        sh(self.seed, sys.executable, '-c', 'import sys; sys.path.insert(0, "tools/page-audit"); import deliveries; deliveries.write_readme()')
        commit(self.seed, 'seed'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        self.job = os.path.join(self.tmp, 'job'); sh(self.tmp, 'git', 'clone', '-q', self.origin, self.job)

    def tearDown(self):
        shutil.rmtree(self.tmp)

    def branch(self, name='claude/task-21', zipname='v21.zip', extra=None):
        sh(self.job, 'git', 'checkout', '-q', '-b', name)
        write(self.job, 'releases/inbox/' + zipname, 'zip')
        write(self.job, 'deliveries/%s.json' % zipname[:-4], REC % (zipname, '2026-12-10 16:31 UTC'))
        for p, t in (extra or {}).items():
            write(self.job, p, t)
        sh(self.job, sys.executable, '-c', 'import sys; sys.path.insert(0, "tools/page-audit"); import deliveries; deliveries.write_readme()')
        commit(self.job, 'send ' + zipname)

    def main_moves(self, files):
        sh(self.seed, 'git', 'pull', '-q', 'origin', 'main')
        for p, t in files.items():
            write(self.seed, p, t)
        sh(self.seed, sys.executable, '-c', 'import sys; sys.path.insert(0, "tools/page-audit"); import deliveries; deliveries.write_readme()')
        commit(self.seed, 'main moves'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')

    def test_clean_pr_merges_and_pings(self):
        self.branch(); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        gh = FakeGH(self.origin, 'claude/task-21')
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line); self.assertIn('PR #7', line); self.assertEqual(gh.pings, 1)

    def test_conflict_on_generated_readme_is_rebuilt(self):
        # #2175: main got another delivery meanwhile, so both sides rewrote deliveries/README.md
        self.branch(); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        self.main_moves({'deliveries/other.json': REC % ('other.zip', '2026-12-10 16:40 UTC')})
        gh = FakeGH(self.origin, 'claude/task-21')
        self.assertFalse(gh.pr(7)['mergeable'])
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line)
        sh(self.job, 'git', 'fetch', '-q', 'origin', 'main')
        readme = sh(self.job, 'git', 'show', 'origin/main:deliveries/README.md')
        self.assertIn('v21.zip', readme); self.assertIn('other.zip', readme); self.assertIn('old.zip', readme)
        self.assertNotIn('<<<<<<<', readme)

    def test_conflict_on_another_delivery_record_keeps_mains(self):
        # the session's deliveries.py verify rewrote old.json; main's verify did too: main's copy is kept
        self.branch(extra={'deliveries/old.json': REC.replace('pending', 'live') % ('old.zip', '2026-12-10 10:00 UTC')})
        sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        self.main_moves({'deliveries/old.json': REC.replace('pending', 'partial') % ('old.zip', '2026-12-10 10:00 UTC')})
        ok, line = land.land('v21.zip', FakeGH(self.origin, 'claude/task-21'), self.job)
        self.assertTrue(ok, line)
        self.assertIn('partial', sh(self.job, 'git', 'show', 'origin/main:deliveries/old.json'))

    def test_real_conflict_is_refused_with_why(self):
        self.branch(extra={'notes.md': 'b\n'}); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        self.main_moves({'notes.md': 'c\n'})
        ok, line = land.land('v21.zip', FakeGH(self.origin, 'claude/task-21'), self.job)
        self.assertFalse(ok); self.assertIn('real conflict', line); self.assertIn('notes.md', line)
        self.assertEqual(land.on_main('v21.zip', self.job), '')

    def test_already_on_main_and_taken_from_the_inbox(self):
        # the site deletes the zip from the inbox once it takes it: main's history is the proof
        self.branch(); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21:main')
        self.main_moves({}); sh(self.seed, 'git', 'rm', '-q', 'releases/inbox/v21.zip'); commit(self.seed, 'taken'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        ok, line = land.land('v21.zip', FakeGH(self.origin, ''), self.job)
        self.assertTrue(ok, line); self.assertIn('is in main', line)

    def test_committed_but_no_pr_opens_one(self):
        self.branch()
        gh = FakeGH(self.origin, '')
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line); self.assertEqual(gh.opened, ['claude/task-21'])

    def test_nothing_anywhere(self):
        ok, line = land.land('v21.zip', FakeGH(self.origin, ''), self.job)
        self.assertFalse(ok); self.assertIn('no open PR', line)
        self.assertFalse(land.land('../x', FakeGH(self.origin, ''), self.job)[0])


class Pure(unittest.TestCase):
    def test_generated(self):
        self.assertTrue(land.generated('deliveries/README.md', 'v21'))
        self.assertTrue(land.generated('deliveries/other.json', 'v21'))
        self.assertFalse(land.generated('deliveries/v21.json', 'v21'))
        self.assertFalse(land.generated('deliveries/releases/501.json', 'v21'))
        self.assertFalse(land.generated('releases/inbox/v21.zip', 'v21'))

    def test_call_zip(self):
        moves = {'moves': [{'session': 'PM task call (21-261210163003)', 'record': {'kind': 'release', 'body': 'a.zip'}},
                           {'session': 'PM task call (21-261210163003)', 'release': 'vendor-default-category-21.zip'},
                           {'session': 'PM task call (4-261210163002)', 'release': 'other.zip'}]}
        self.assertEqual(land.call_zip(moves, 'PM task call (21-261210163003)'), 'vendor-default-category-21.zip')
        self.assertEqual(land.call_zip(moves, 'PM task call (9-1)'), '')


if __name__ == '__main__':
    unittest.main()
