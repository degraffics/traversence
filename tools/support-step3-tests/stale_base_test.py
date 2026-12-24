#!/usr/bin/env python3
"""The door's stale-base check on a real shallow clone (ticket #2398): a handover is refused only when a later sync really changed one of its
files, or when that can't be shown. release-send.yml reads a shallow mirror, and test_package_gate.py stands in for sync_log, so nothing caught
that every later sync refused every handover. Here the real sync_log reads real clones of a small mirror, through problems(); where git must
fail, a stand-in `git` on PATH fails, never a stand-in log. No network. Run: python3 tools/support-step3-tests/stale_base_test.py"""
import os, shutil, subprocess, sys, tempfile, unittest

HERE = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
sys.path.insert(0, HERE)
import package_gate as pg  # noqa: E402

# donewhen.run_tests keeps GIT_CONFIG_COUNT but drops the keys it counts (their names read as secrets), and git then refuses every command: move 21484
for k in [k for k in os.environ if k.startswith('GIT_CONFIG')]:
    del os.environ[k]
GIT = shutil.which('git')
ENV = {**os.environ, 'GIT_CONFIG_GLOBAL': os.devnull, 'GIT_CONFIG_SYSTEM': os.devnull,
       'GIT_AUTHOR_NAME': 't', 'GIT_AUTHOR_EMAIL': 't@example.com', 'GIT_COMMITTER_NAME': 't', 'GIT_COMMITTER_EMAIL': 't@example.com'}
A, B, OLD, MOVED, ACCENT = 'app/lib/A.php', 'app/lib/B.php', 'app/lib/Old.php', 'app/lib/New.php', 'app/ui/faq/café.md'
NOT_LISTED = 'app/lib/OnlyInTheZip.php'   # a file the release adds: no commit has it
LONG = ''.join('line %d\n' % i for i in range(60))   # the same text under a new name: git sees a rename

# (the minute the sync names, the second its commit lands, {path: text, or None to delete})
SYNCS = [('10:00', 12, {A: 'a1', B: 'b1', OLD: LONG, ACCENT: 'c1'}),
         ('11:00', 5, {B: 'b2'}),
         ('12:00', 38, {B: 'b3'}),
         ('13:00', 9, {A: 'a2'}),
         ('14:00', 20, {OLD: None, MOVED: LONG}),
         ('15:00', 41, {ACCENT: 'c2'}),
         ('16:00', 3, {B: 'b4'})]


def git(cwd, *args, env=ENV):
    return subprocess.run([GIT, '-C', cwd, *args], check=True, capture_output=True, text=True, env=env).stdout


class StaleBase(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='stale-base-')
        cls.addClassCleanup(shutil.rmtree, cls.tmp, True)
        cls.full = os.path.join(cls.tmp, 'mirror')
        os.makedirs(cls.full)
        git(cls.full, 'init', '-q')
        for at, sec, files in SYNCS:
            for path, text in files.items():
                f = os.path.join(cls.full, path.replace('app/', 'sync-app/', 1))
                if text is None:
                    os.remove(f)
                else:
                    os.makedirs(os.path.dirname(f), exist_ok=True)
                    with open(f, 'w', encoding='utf-8') as h:
                        h.write(text)
            when = '2026-12-24T%s:%02d+00:00' % (at, sec)
            git(cls.full, 'add', '-A')
            git(cls.full, 'commit', '-q', '-m', 'Sync: 2026-12-24 %s UTC' % at, env={**ENV, 'GIT_AUTHOR_DATE': when, 'GIT_COMMITTER_DATE': when})
        cls.clones = {}

    def shallow(self, depth):
        if depth not in self.clones:
            to = os.path.join(self.tmp, 'depth-%d' % depth)
            subprocess.run([GIT, 'clone', '-q', '--depth', str(depth), 'file://' + self.full, to], check=True, capture_output=True, env=ENV)
            self.assertEqual(git(to, 'rev-parse', '--is-shallow-repository').strip(), 'true')
            self.assertEqual(len(git(to, 'log', '--format=%h').split()), depth)
            self.clones[depth] = to
        return self.clones[depth]

    def door(self, mirror, base, *files):
        plan = {'scope': ['app/'], 'tests': ['t.py'], 'evidence': 'the stale-base check on a real clone'}
        return pg.problems(plan, list(files), 'x. Built on Sync: 2026-12-24 %s UTC' % base, mirror, {'t.py'})

    def refused(self, r, *words):
        self.assertEqual(len(r), 1, r)
        self.assertTrue(r[0].startswith('stale base: '), r)
        for w in words:
            self.assertIn(w, r[0])

    def failing_git(self, when_args_hold, lines):
        """A `git` first on PATH that, for a command holding these words, prints only the first `lines` lines of the real answer and fails."""
        d = tempfile.mkdtemp(dir=self.tmp)
        f = os.path.join(d, 'git')
        with open(f, 'w') as h:
            h.write('#!/bin/sh\ncase "$*" in *"%s"*) "%s" "$@" | head -n %d; exit 128;; esac\nexec "%s" "$@"\n' % (when_args_hold, GIT, lines, GIT))
        os.chmod(f, 0o755)
        was = os.environ['PATH']
        self.addCleanup(os.environ.__setitem__, 'PATH', was)
        os.environ['PATH'] = d + os.pathsep + was

    # the false refusal
    def test_later_syncs_that_changed_none_of_its_files_let_it_go(self):
        self.assertEqual(self.door(self.shallow(6), '12:00', B.replace('B', 'C'), NOT_LISTED), [])
        self.assertEqual(self.door(self.shallow(6), '13:00', A), [])   # its file changed in the base itself, not since

    # what stays refused
    def test_a_later_sync_that_changed_its_file_refuses_it_by_name(self):
        self.refused(self.door(self.shallow(6), '12:00', A, NOT_LISTED), A, 'which this zip carries')

    def test_a_copy_that_does_not_reach_the_base_is_refused(self):
        self.refused(self.door(self.shallow(3), '12:00', NOT_LISTED), 'too shallow', 'git fetch --depth')

    def test_the_oldest_commit_of_such_a_copy_lists_every_file(self):
        self.refused(self.door(self.shallow(3), '12:00', A), A)   # git shows that commit as adding the whole tree: refused, by name

    def test_a_later_sync_that_moved_its_file_refuses_it(self):
        self.refused(self.door(self.shallow(6), '13:00', OLD), OLD, 'which this zip carries')

    def test_a_later_sync_that_changed_a_file_with_an_accent_refuses_it(self):
        self.refused(self.door(self.shallow(6), '14:00', ACCENT), ACCENT, 'which this zip carries')

    # when git fails, nothing is proven
    def test_a_listing_that_fails_partway_is_refused(self):
        self.failing_git('--name-only', 3)   # newest first: Sync 16:00 is read, Sync 13:00's change to A is lost
        commits, complete = pg.sync_log(self.shallow(6), pg.base_time('Built on Sync: 2026-12-24 12:00'))
        self.assertEqual([s for _t, s, _p in commits], ['Sync: 2026-12-24 16:00 UTC'])
        self.assertFalse(complete)
        self.refused(self.door(self.shallow(6), '12:00', A), 'too shallow')
        self.refused(self.door(self.full, '12:00', A), 'too shallow')

    def test_an_unanswered_question_about_the_base_is_refused(self):
        self.failing_git('--until', 1)
        self.refused(self.door(self.shallow(6), '12:00', NOT_LISTED), 'too shallow')

    def test_an_unanswered_question_about_the_depth_is_refused(self):
        self.failing_git('--is-shallow-repository', 1)
        self.refused(self.door(self.shallow(6), '12:00', NOT_LISTED), 'too shallow')

    # what already went, and still does
    def test_a_full_copy(self):
        self.assertEqual(self.door(self.full, '12:00', NOT_LISTED), [])
        self.refused(self.door(self.full, '12:00', A), A, 'which this zip carries')

    def test_no_later_sync(self):
        self.assertEqual(self.door(self.shallow(6), '16:00', B), [])   # B changed in the base's own sync, committed 3 s after its minute
        self.assertEqual(self.door(self.shallow(1), '16:00', B), [])   # depth 1 on the base: pm-task.yml, pm-run.yml, a session's clone


if __name__ == '__main__':
    unittest.main(argv=sys.argv[:1])   # donewhen.run_tests passes the app folder, which unittest would read as a test's name
