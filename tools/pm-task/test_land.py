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
        # --git-dir, never a bare repo found from its folder: git 2.56 on pm-task.yml's runner refuses that (safe.bareRepository=explicit),
        # which failed the chain test's 'landed' step inside call 51-261212003344 (#1136 r6)
        head = sh(self.tmp if hasattr(self, 'tmp') else os.path.dirname(self.origin), 'git', '--git-dir=' + self.origin, 'rev-parse', 'refs/heads/' + self.branch)
        return {'state': 'closed' if self.merged else 'open', 'merged': self.merged, 'mergeable': ok, 'head': {'sha': head}}

    def merge(self, n, sha):
        if sha != sh(self.tmp if hasattr(self, 'tmp') else os.path.dirname(self.origin), 'git', '--git-dir=' + self.origin, 'rev-parse', 'refs/heads/' + self.branch):
            return False, {'message': 'Head branch was modified. Review and try the merge again.'}   # GitHub merges only the head it is asked for
        w, ok = self._try()
        if not ok:
            shutil.rmtree(w); return False, {'message': 'Pull Request is not mergeable'}
        sh(w, 'git', 'push', '-q', 'origin', 'HEAD:main'); shutil.rmtree(w); self.merged = True
        return True, {'merged': True}

    def open_pr(self, branch, title, body):
        self.branch = branch; self.opened.append(branch); return True, {'number': self.n, 'head': {'ref': branch}}

    def ping(self):
        self.pings += 1


class LagGH(FakeGH):
    """GitHub's lag (#2448): after a push, its API answers with the head before it for `lag` more reads (and `merge_lag` merges)."""
    def __init__(self, origin, branch, lag=0, merge_lag=0):
        super().__init__(origin, branch)
        self.lag, self.merge_lag, self.seen, self.left, self.asked = lag, merge_lag, None, 0, []

    def pr(self, n):
        cur = super().pr(n)
        if self.seen and cur['head']['sha'] != self.seen['head']['sha'] and self.left < self.lag:
            self.left += 1
            return dict(self.seen)
        self.seen, self.left = cur, 0
        return cur

    def merge(self, n, sha):
        self.asked.append(sha)
        if self.merge_lag > 0:
            self.merge_lag -= 1
            return False, {'message': 'Head branch was modified. Review and try the merge again.'}
        return super().merge(n, sha)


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

    def test_a_push_right_after_a_pinned_rebuild_is_never_merged_or_keyed(self):
        # #2383 (CTO r6): land() pinned to the verified head uses the sha its own rebuild pushed, never a tip fetched afterwards
        self.branch(); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        verified = sh(self.job, 'git', 'rev-parse', 'HEAD')
        self.main_moves({'deliveries/other.json': REC % ('other.zip', '2026-12-10 16:40 UTC')})
        tmp, origin = self.tmp, self.origin

        real = land.rebuild

        def rebuild_then_intrude(*a, **k):   # someone pushes in the window right after the rebuild's own push
            why = real(*a, **k)
            w = os.path.join(tmp, 'intruder'); sh(tmp, 'git', 'clone', '-q', '-b', 'claude/task-21', origin, w)
            write(w, 'notes2.md', 'later\n'); commit(w, 'a later push'); sh(w, 'git', 'push', '-q', 'origin', 'claude/task-21')
            return why
        land.rebuild = rebuild_then_intrude
        self.addCleanup(setattr, land, 'rebuild', real)
        gh = FakeGH(self.origin, 'claude/task-21'); seen = []
        kinds = []
        ok, line = land.land('v21.zip', gh, self.job, expect=verified, pr_number=0, on_push=seen.append, kinds=kinds)
        self.assertEqual(kinds, [])   # someone else's push never passes by itself (#2448)
        self.assertFalse(ok, line); self.assertIn('head moved', line); self.assertFalse(gh.merged)
        intruder = sh(self.tmp, 'git', '--git-dir=' + self.origin, 'rev-parse', 'refs/heads/claude/task-21')
        self.assertEqual(len(seen), 1); self.assertNotEqual(seen[0], intruder)   # only the rebuild's own sha is reported

    def lagging(self, settle=120, **lag):
        """#2899's sequence: the outputs pushed and verified, main moves, land() rebuilds, and GitHub still shows the head before."""
        self.branch(); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        verified = sh(self.job, 'git', 'rev-parse', 'HEAD')
        self.main_moves({'deliveries/other.json': REC % ('other.zip', '2026-12-10 16:40 UTC')})
        for k, v in (('pause', lambda s: None), ('SETTLE_S', settle)):
            self.addCleanup(setattr, land, k, getattr(land, k)); setattr(land, k, v)
        gh, seen, kinds = LagGH(self.origin, 'claude/task-21', **lag), [], []
        ok, line = land.land('v21.zip', gh, self.job, expect=verified, on_push=seen.append, kinds=kinds)
        return gh, seen, kinds, ok, line

    def test_2899_a_stale_head_read_after_its_own_rebuild_is_read_again_and_merges(self):
        gh, seen, kinds, ok, line = self.lagging(lag=3)
        self.assertTrue(ok, line); self.assertEqual(len(seen), 1)   # one rebuild: a stale mergeable causes no second one
        self.assertEqual(gh.asked, [seen[0]]); self.assertEqual(kinds, [])
        sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
        import release_send
        self.assertTrue(release_send.own_head(seen[0], self.job))   # its subject is how release-send knows a spent retry's head

    def test_a_merge_that_lags_is_asked_again_at_the_same_sha_never_rebuilt(self):
        gh, seen, kinds, ok, line = self.lagging(merge_lag=2)
        self.assertTrue(ok, line); self.assertEqual(len(seen), 1); self.assertEqual(gh.asked, [seen[0]] * 3)

    def test_a_lag_that_outlasts_the_wait_is_not_merged_and_says_so_by_code(self):
        gh, seen, kinds, ok, line = self.lagging(settle=0, lag=10 ** 6)
        self.assertFalse(ok); self.assertEqual(kinds, ['stale-head']); self.assertEqual(gh.asked, []); self.assertFalse(gh.merged)
        self.assertIn(seen[0][:12], line)

    def test_a_merge_that_lags_past_the_wait_is_not_merged_and_says_so_by_code(self):
        gh, seen, kinds, ok, line = self.lagging(settle=0, merge_lag=10 ** 6)
        self.assertFalse(ok); self.assertEqual(kinds, ['stale-head']); self.assertEqual(set(gh.asked), {seen[0]}); self.assertFalse(gh.merged)
        self.assertIn('kept refusing the merge', line)

    def test_a_merge_refused_as_someone_pushes_is_never_asked_again_or_coded(self):
        self.addCleanup(setattr, LagGH, 'merge', LagGH.merge); real, test = LagGH.merge, self

        def pushed_meanwhile(s, n, sha):
            if not s.asked:
                w = os.path.join(test.tmp, 'intruder'); sh(test.tmp, 'git', 'clone', '-q', '-b', 'claude/task-21', test.origin, w)
                write(w, 'notes2.md', 'later\n'); commit(w, 'a later push'); sh(w, 'git', 'push', '-q', 'origin', 'claude/task-21')
            return real(s, n, sha)
        LagGH.merge = pushed_meanwhile
        gh, seen, kinds, ok, line = self.lagging()
        self.assertFalse(ok); self.assertIn('head moved', line); self.assertEqual((len(gh.asked), len(seen), kinds), (1, 1, []))

    def test_a_real_conflict_has_no_passing_code(self):
        self.branch(extra={'notes.md': 'mine\n'}); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        verified = sh(self.job, 'git', 'rev-parse', 'HEAD'); self.main_moves({'notes.md': 'theirs\n'}); kinds = []
        ok, line = land.land('v21.zip', LagGH(self.origin, 'claude/task-21'), self.job, expect=verified, kinds=kinds)
        self.assertFalse(ok); self.assertIn('real conflict', line); self.assertEqual(kinds, [])

    def test_a_conflict_that_appears_at_the_merge_has_no_passing_code(self):
        self.branch(extra={'notes.md': 'mine\n'}); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        verified, kinds, test = sh(self.job, 'git', 'rev-parse', 'HEAD'), [], self

        class Late(LagGH):
            def merge(self, n, sha):
                test.main_moves({'notes.md': 'theirs\n'})
                return super().merge(n, sha)
        ok, line = land.land('v21.zip', Late(self.origin, 'claude/task-21'), self.job, expect=verified, kinds=kinds)
        self.assertFalse(ok); self.assertIn('real conflict', line); self.assertEqual(kinds, [])

    def test_main_that_keeps_moving_is_coded_and_keeps_githubs_answer(self):
        self.addCleanup(setattr, LagGH, 'merge', LagGH.merge)
        LagGH.merge = lambda s, n, sha: (False, {'message': 'Pull Request is not mergeable'})
        gh, seen, kinds, ok, line = self.lagging()
        self.assertFalse(ok); self.assertEqual(kinds, ['main-moving']); self.assertIn('not mergeable', line)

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

    def test_committed_before_a_workflow_change_on_main_is_pushed_on_mains_tip(self):
        # #2067: the zip's branch carries main's older pm-run.yml; pushed as it is, GitHub refuses the App
        ToolsOnly.app_origin(self)
        self.branch()
        self.main_moves({'.github/workflows/pm-run.yml': 'v: 2\n'})
        gh = FakeGH(self.origin, '')
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line); self.assertEqual(gh.opened, ['claude/task-21'])
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:.github/workflows/pm-run.yml'), 'v: 2')

    def test_actions_may_not_open_prs_so_it_is_pushed_to_main(self):
        # #1136 r5, call 51-261211215001: "GitHub Actions is not permitted to create or approve pull requests"; main moved meanwhile
        self.branch(); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        self.main_moves({'deliveries/other.json': REC % ('other.zip', '2026-12-10 16:40 UTC')})
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        gh.open_pr = lambda *a: (False, {'message': 'GitHub Actions is not permitted to create or approve pull requests.'})
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line); self.assertIn('pushed directly', line); self.assertEqual(gh.pings, 1)
        readme = sh(self.job, 'git', 'show', 'origin/main:deliveries/README.md')
        self.assertIn('v21.zip', readme); self.assertIn('other.zip', readme)

    def test_no_pr_and_a_real_conflict_is_still_refused(self):
        self.branch(extra={'notes.md': 'b\n'}); sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        self.main_moves({'notes.md': 'c\n'})
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        gh.open_pr = lambda *a: (False, {'message': 'GitHub Actions is not permitted to create or approve pull requests.'})
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertFalse(ok); self.assertIn('real conflict', line); self.assertIn('could not be opened', line)
        self.assertEqual(land.on_main('v21.zip', self.job), '')

    def test_sent_but_never_committed_is_committed_and_landed(self):
        # #1032 (G33), call 711-261210221708: send.py wrote the zip and its record; nobody committed, pushed or opened a PR
        write(self.job, 'releases/inbox/v21.zip', 'zip')
        write(self.job, 'deliveries/v21.json', REC % ('v21.zip', '2026-12-10 16:31 UTC'))
        write(self.job, 'notes.md', 'unrelated edit\n')
        self.main_moves({'deliveries/other.json': REC % ('other.zip', '2026-12-10 16:40 UTC')})
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line); self.assertEqual(gh.opened, ['claude/v21'])
        self.assertNotEqual(land.on_main('v21.zip', self.job), '')
        self.assertIn('"v21.zip"', sh(self.job, 'git', 'show', 'origin/main:deliveries/v21.json'))
        readme = sh(self.job, 'git', 'show', 'origin/main:deliveries/README.md')
        self.assertIn('v21.zip', readme); self.assertIn('other.zip', readme)
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:notes.md'), 'a')   # only the zip and its record

    def test_sent_with_its_tests_lands_them_in_the_same_commit(self):
        # #2067 r2h, releases #677/#678: the builder wrote tools/scheduler-tests/critical-lines.php beside the zip and committed
        # neither; the zip landed alone and the staging look said "no such test in the repo"
        write(self.seed, 'tools/team-tests/old.php', 'old\n'); commit(self.seed, 'a test'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        sh(self.job, 'git', 'pull', '-q', 'origin', 'main')
        write(self.job, 'releases/inbox/v21.zip', 'zip')
        write(self.job, 'deliveries/v21.json', REC % ('v21.zip', '2026-12-10 16:31 UTC'))
        write(self.job, 'tools/scheduler-tests/critical-lines.php', '<?php exit(0);\n')
        write(self.job, 'tools/team-tests/old.php', 'changed\n')
        write(self.job, 'tools/page-audit/stray.py', 'x\n')   # not a test: stays out
        self.main_moves({'deliveries/other.json': REC % ('other.zip', '2026-12-10 16:40 UTC')})
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line)
        sha = land.on_main('v21.zip', self.job)
        files = sh(self.job, 'git', 'show', '--name-only', '--format=', sha).split()
        self.assertIn('tools/scheduler-tests/critical-lines.php', files); self.assertIn('tools/team-tests/old.php', files)
        self.assertNotIn('tools/page-audit/stray.py', files)
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:tools/team-tests/old.php'), 'changed')

    def test_sent_with_a_test_main_also_changed_is_refused(self):
        write(self.seed, 'tools/team-tests/old.php', 'old\n'); commit(self.seed, 'a test'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        sh(self.job, 'git', 'pull', '-q', 'origin', 'main')
        write(self.job, 'releases/inbox/v21.zip', 'zip')
        write(self.job, 'tools/team-tests/old.php', 'mine\n')
        self.main_moves({'tools/team-tests/old.php': 'theirs\n'})
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertFalse(ok); self.assertIn('tools/team-tests/old.php changed on main too', line)

    def zipped(self, cwd, name, rel):
        """A real release zip with its release.json (test_gate reads the ticket and the named tests from it)."""
        import io, json, zipfile
        b = io.BytesIO()
        with zipfile.ZipFile(b, 'w') as z:
            z.writestr('release.json', json.dumps(rel)); z.writestr('app/lib/X.php', '<?php\n')
        p = os.path.join(cwd, 'releases/inbox/' + name); os.makedirs(os.path.dirname(p), exist_ok=True)
        open(p, 'wb').write(b.getvalue())

    def requests_on_main(self, rows):
        import json
        self.main_moves({land.REQUESTS: json.dumps({'requests': rows})})
        sh(self.job, 'git', 'pull', '-q', 'origin', 'main')

    def test_a_named_test_not_in_the_commit_is_refused_and_nothing_lands(self):
        # #2067 r2i, release #677 (#614): release.json named tools/scheduler-tests/critical-lines.php; nobody wrote it into the commit
        self.zipped(self.job, 'v21.zip', {'ticket': 614, 'done_when': [{'test': 'tools/scheduler-tests/critical-lines.php', 'what': 'cron line back'}]})
        write(self.job, 'deliveries/v21.json', REC % ('v21.zip', '2026-12-10 16:31 UTC'))
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertFalse(ok); self.assertIn('tools/scheduler-tests/critical-lines.php (release.json)', line)
        self.assertIn('not in the commit being landed', line); self.assertEqual(gh.opened, [])
        self.assertEqual(land.on_main('v21.zip', self.job), '')

    def test_the_tickets_named_test_beside_the_zip_lands_and_without_it_is_refused(self):
        # the ticket's Done when says "<name>-test passes" (r2g's plan form): the commit must hold tools/<area>-tests/<name>.*
        self.requests_on_main([{'id': 614, 'done_when': "/admin/config/scheduler shows 'founder_mail_tick'; critical-lines-test passes"}])
        self.zipped(self.job, 'v21.zip', {'ticket': 614})
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertFalse(ok); self.assertIn('critical-lines-test (critical-lines-test passes)', line)
        sh(self.job, 'git', 'checkout', '-q', 'main'); sh(self.job, 'git', 'branch', '-D', 'claude/v21')
        write(self.job, 'tools/scheduler-tests/critical-lines.php', '<?php exit(0);\n')
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line)
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:tools/scheduler-tests/critical-lines.php'), '<?php exit(0);')

    def test_a_pr_whose_commit_lacks_the_named_test_is_refused_unmerged(self):
        self.requests_on_main([{'id': 193, 'done_when': 'tree-ruling-test passes'}])
        sh(self.job, 'git', 'checkout', '-q', '-b', 'claude/task-21')
        self.zipped(self.job, 'v21.zip', {'ticket': 193}); commit(self.job, 'send v21.zip')
        sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        gh = FakeGH(self.origin, 'claude/task-21')
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertFalse(ok); self.assertIn('PR #7', line); self.assertIn('tree-ruling-test', line); self.assertFalse(gh.merged)
        write(self.job, 'tools/team-tests/tree-ruling.php', '<?php exit(0);\n'); commit(self.job, 'its test')
        sh(self.job, 'git', 'push', '-q', 'origin', 'claude/task-21')
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line)

    def test_a_refused_zip_is_the_builders_result(self):
        # pm-run appends LAND_LINE to the result: "not landed on main: …" re-takes it with the why (triage.delivery)
        f = os.path.join(self.tmp, 'out.txt'); old = (land.land, land.GH, os.environ.get('GITHUB_OUTPUT'))
        land.land = lambda z, gh: (False, 'the branch claude/v21 it names tools/x-tests/y.php (release.json), which is not in the commit being landed')
        land.GH = lambda repo: None; os.environ['GITHUB_OUTPUT'] = f
        try:
            self.assertEqual(land.main(['v21.zip']), 1)
        finally:
            land.land, land.GH = old[0], old[1]
            if old[2] is None:
                os.environ.pop('GITHUB_OUTPUT', None)
            else:
                os.environ['GITHUB_OUTPUT'] = old[2]
        self.assertIn('line=not landed on main: the branch claude/v21 it names tools/x-tests/y.php', open(f).read())

    def test_sent_never_committed_and_no_pr_allowed_is_pushed_to_main(self):
        write(self.job, 'releases/inbox/v21.zip', 'zip')
        write(self.job, 'deliveries/v21.json', REC % ('v21.zip', '2026-12-10 16:31 UTC'))
        gh = FakeGH(self.origin, ''); gh.pr_for = lambda z: None
        gh.open_pr = lambda *a: (False, {'message': 'GitHub Actions is not permitted to create or approve pull requests.'})
        ok, line = land.land('v21.zip', gh, self.job)
        self.assertTrue(ok, line); self.assertIn('pushed directly', line)
        self.assertNotEqual(land.on_main('v21.zip', self.job), '')

    def test_nothing_anywhere(self):
        ok, line = land.land('v21.zip', FakeGH(self.origin, ''), self.job)
        self.assertFalse(ok); self.assertIn('no open PR', line); self.assertIn('working tree', line)
        self.assertFalse(land.land('../x', FakeGH(self.origin, ''), self.job)[0])


class ToolsOnly(unittest.TestCase):
    """#1136 (decisions/0182 §2.1–2.2, note of 2026-12-11): a tools-only call's branch pm-task-<call>, landed with no zip."""
    CALL = '1032-261211160000'

    def setUp(self):
        Land.setUp(self)

    def tearDown(self):
        shutil.rmtree(self.tmp)

    def work(self, files):
        sh(self.job, 'git', 'checkout', '-q', '-b', 'pm-task-' + self.CALL)
        for p, t in files.items():
            write(self.job, p, t)
        commit(self.job, '#1032: tooling')
        return sh(self.job, 'git', 'rev-parse', 'HEAD')

    def gh(self):
        g = FakeGH(self.origin, ''); g.pr_for_branch = lambda b: None
        return g

    def test_tooling_branch_lands_and_names_its_commit(self):
        tip = self.work({'tools/pm-task/x.py': 'print(1)\n', '.github/labeler.yml': 'a: b\n'})
        gh = self.gh()
        ok, line, found = land.land_branch(self.CALL, gh, self.job)
        self.assertTrue(ok, line); self.assertTrue(found)
        self.assertEqual(gh.opened, ['pm-task-' + self.CALL])
        self.assertIn('pm-task-%s is in main (%s' % (self.CALL, tip), line)
        self.assertTrue(land.in_main(tip, self.job))
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:tools/pm-task/x.py'), 'print(1)')
        # twice: already in main, nothing opened again
        gh2 = self.gh(); ok, line, _ = land.land_branch(self.CALL, gh2, self.job)
        self.assertTrue(ok); self.assertEqual(gh2.opened, [])

    def test_no_pr_allowed_merges_the_tooling_directly(self):
        tip = self.work({'tools/pm-task/x.py': 'print(1)\n'})
        Land.main_moves(self, {'notes.md': 'moved\n'})
        gh = self.gh(); gh.open_pr = lambda *a: (False, {'message': 'GitHub Actions is not permitted to create or approve pull requests.'})
        ok, line, found = land.land_branch(self.CALL, gh, self.job)
        self.assertTrue(ok, line); self.assertIn('merged directly', line); self.assertTrue(land.in_main(tip, self.job))

    def test_lost_races_to_main_are_retried_after_a_pause(self):
        # call 10-261212071225 (07:14 UTC): three back-to-back pushes all lost to queue moves ("main kept moving (3 tries)")
        tip = self.work({'tools/pm-task/x.py': 'print(1)\n'})
        hook = os.path.join(self.origin, 'hooks', 'pre-receive'); count = os.path.join(self.tmp, 'n')
        with open(hook, 'w') as f:
            f.write('#!/bin/sh\ngrep -q " refs/heads/main$" || exit 0\nn=$(cat %s 2>/dev/null || echo 0); echo $((n+1)) > %s\n[ "$n" -ge 4 ] || { echo rejected >&2; exit 1; }\n' % (count, count))
        os.chmod(hook, 0o755)
        waits = []; old = land.pause; land.pause = waits.append
        try:
            gh = self.gh(); gh.open_pr = lambda *a: (False, {'message': 'GitHub Actions is not permitted to create or approve pull requests.'})
            ok, line, found = land.land_branch(self.CALL, gh, self.job)
        finally:
            land.pause = old
        self.assertTrue(ok, line); self.assertIn('merged directly', line); self.assertTrue(land.in_main(tip, self.job))
        self.assertEqual(len(waits), 4); self.assertTrue(all(w > 0 for w in waits)); self.assertLess(sum(waits), 120)

    def test_a_site_or_other_file_is_refused_and_nothing_lands(self):
        tip = self.work({'tools/pm-task/x.py': 'print(1)\n', 'notes.md': 'changed\n', 'app/lib/X.php': '<?php\n'})
        gh = self.gh()
        ok, line, found = land.land_branch(self.CALL, gh, self.job)
        self.assertFalse(ok); self.assertTrue(found)
        self.assertIn('outside tools/, .github/ and workers/', line); self.assertIn('app/lib/X.php', line); self.assertIn('notes.md', line)
        self.assertEqual(gh.opened, []); self.assertFalse(land.in_main(tip, self.job))

    def test_a_pm_run_call_and_a_ticket_branch_land(self):
        # #2061 r2d: pm-run.yml's CALL is pm-<run>-<group>; #89's builder used pm-task-89: both are found and landed
        for call, branch in (('pm-49945618118-000', 'pm-task-pm-49945618118-000'), ('pm-49954902034-000', 'pm-task-89')):
            sh(self.job, 'git', 'checkout', '-q', 'main') if branch == 'pm-task-89' else None
            sh(self.job, 'git', 'checkout', '-q', '-b', branch)
            write(self.job, 'tools/pm-task/%s.py' % branch.replace('-', '_'), 'print(1)\n'); commit(self.job, branch)
            tip = sh(self.job, 'git', 'rev-parse', 'HEAD')
            b = next(b for b in land.call_branches(call, '89') if land.land_branch(call, self.gh(), self.job, branch=b)[2])
            self.assertEqual(b, branch); self.assertTrue(land.in_main(tip, self.job))

    def test_no_branch_is_not_found(self):
        ok, line, found = land.land_branch(self.CALL, self.gh(), self.job)
        self.assertFalse(ok); self.assertFalse(found)
        self.assertEqual(land.land_branch('x; rm', self.gh(), self.job)[2], False)

    def test_a_branch_that_does_not_merge_is_refused_never_rebuilt(self):
        write(self.seed, 'tools/pm-task/x.py', 'print(0)\n'); commit(self.seed, 'x'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        sh(self.job, 'git', 'pull', '-q', 'origin', 'main')
        tip = self.work({'tools/pm-task/x.py': 'print(1)\n'})
        write(self.seed, 'tools/pm-task/x.py', 'print(2)\n'); commit(self.seed, 'main moves'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        ok, line, found = land.land_branch(self.CALL, self.gh(), self.job)
        self.assertFalse(ok); self.assertIn('does not merge with main', line); self.assertFalse(land.in_main(tip, self.job))

    # #2067: GitHub refuses the App a ref whose workflow files differ from main's ("refusing to allow a GitHub App to create or update
    # workflow ... without `workflows` permission"): pm-run 49994301902's #201 branch was made before main changed pm-run.yml
    APP_HOOK = ('#!/bin/sh\nwhile read old new ref; do\n  [ "$ref" = refs/heads/main ] && continue\n'
                '  [ -n "$(git diff --name-only refs/heads/main $new -- .github/workflows)" ] || continue\n'
                '  echo "refusing to allow a GitHub App to create or update workflow \\`.github/workflows/pm-run.yml\\` without \\`workflows\\` permission" >&2; exit 1\n'
                'done\n')

    def app_origin(self):
        write(self.seed, '.github/workflows/pm-run.yml', 'v: 1\n'); commit(self.seed, 'wf v1'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        sh(self.job, 'git', 'pull', '-q', 'origin', 'main')
        hook = os.path.join(self.origin, 'hooks', 'pre-receive')
        with open(hook, 'w') as f:
            f.write(ToolsOnly.APP_HOOK)
        os.chmod(hook, 0o755)

    def test_a_workflow_changed_on_main_mid_run_lands_on_mains_tip(self):
        self.app_origin()
        self.work({'tools/pm-task/x.py': 'print(1)\n'})
        write(self.seed, '.github/workflows/pm-run.yml', 'v: 2\n'); commit(self.seed, 'wf v2 mid-run'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        # the old way (the branch pushed as it is) is refused exactly as on GitHub
        p = subprocess.run(['git', 'push', '-q', 'origin', 'HEAD:refs/heads/probe'], cwd=self.job, capture_output=True, text=True)
        self.assertNotEqual(p.returncode, 0); self.assertIn('refusing to allow a GitHub App', p.stderr)
        gh = self.gh()
        ok, line, found = land.land_branch(self.CALL, gh, self.job)
        self.assertTrue(ok, line); self.assertTrue(found)
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:tools/pm-task/x.py'), 'print(1)')
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:.github/workflows/pm-run.yml'), 'v: 2')   # main's, never put back
        sha = land.landed_line('pm-task-' + self.CALL, line).split('(')[1].split(',')[0]
        self.assertTrue(land.in_main(sha, self.job))

    def test_a_workflow_changed_on_main_with_no_pr_merges_directly(self):
        self.app_origin()
        self.work({'tools/pm-task/x.py': 'print(1)\n'})
        write(self.seed, '.github/workflows/pm-run.yml', 'v: 2\n'); commit(self.seed, 'wf v2 mid-run'); sh(self.seed, 'git', 'push', '-q', 'origin', 'HEAD:main')
        gh = self.gh(); gh.open_pr = lambda *a: (False, {'message': 'GitHub Actions is not permitted to create or approve pull requests.'})
        ok, line, found = land.land_branch(self.CALL, gh, self.job)
        self.assertTrue(ok, line); self.assertIn('merged directly', line)
        self.assertEqual(sh(self.job, 'git', 'show', 'origin/main:.github/workflows/pm-run.yml'), 'v: 2')

    def test_the_branchs_own_workflow_change_is_refused_with_why(self):
        self.app_origin()
        tip = self.work({'tools/pm-task/x.py': 'print(1)\n', '.github/workflows/pm-run.yml': 'v: mine\n'})
        gh = self.gh()
        ok, line, found = land.land_branch(self.CALL, gh, self.job)
        self.assertFalse(ok); self.assertTrue(found); self.assertIn('may not push a workflow file', line); self.assertNotIn('`', line)
        self.assertEqual(gh.opened, []); self.assertFalse(land.in_main(tip, self.job))

    def test_pure(self):
        self.assertEqual(land.call_branch('1032-261211160000'), 'pm-task-1032-261211160000')
        self.assertEqual(land.call_branch('main'), '')
        # #2061 r2d: a PM run group's call id, and pm-task-<ticket> for each ticket (#81's pm-task-pm-49945618118-000, #89's pm-task-89)
        self.assertEqual(land.call_branch('pm-49945618118-000'), 'pm-task-pm-49945618118-000')
        self.assertEqual(land.call_branch('pm-1-000'), '')
        self.assertEqual(land.call_branches('pm-49954902034-000', '89 151'), ['pm-task-pm-49954902034-000', 'pm-task-89', 'pm-task-151'])
        self.assertEqual(land.call_branches('', '89'), ['pm-task-89'])
        self.assertEqual(land.landed_line('pm-task-89', 'pm-task-89 is in main (4c87ddec5aa, PR #9)'), 'landed on main with no site release (4c87ddec5aa, branch pm-task-89)')
        self.assertEqual(land.landed_line('b', 'no commit'), '')
        self.assertEqual(land.outside(['tools/a.py', '.github/workflows/x.yml', 'toolsx/a', 'website/a.php']), ['toolsx/a', 'website/a.php'])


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
