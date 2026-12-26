#!/usr/bin/env python3
"""tools/release-tests/map-path-parity-test.py — #2624's Done-when: the same release.json gets the same map answer from
`release_send.py preflight` and from release-send.

preflight runs send.py in the builder's working tree (every branch file present); release-send's door runs it in main's tree with only
what overlay_tests() lays over. Cart R3a-2a's release.json named handoffs/2372-r3a2a-map.json: preflight passed, release-send refused
it (map/no-file, record 23306 on #2372), because the overlay took only handoffs/<ticket>-map.json. Now one rule (map_check.MAP_RULE,
map_path_ok) decides both: a split release's handoffs/<ticket>-<part>-map.json is laid over and passes; any other name is refused by
send.py with the same words in both trees.
  python3 tools/release-tests/map-path-parity-test.py   (exit 0: no check failed)
"""
import os, shutil, subprocess, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, PA)
import map_check  # noqa: E402
import release_send as rs  # noqa: E402
import send  # noqa: E402

MAP = b'{"ticket": 2372, "path": [], "data": [], "reuse": [], "new": [], "done_when": []}\n'
PART = 'handoffs/2372-r3a2a-map.json'


def sh(*a, cwd=None):
    return subprocess.run(a, cwd=cwd, check=True, capture_output=True, text=True).stdout.strip()


class Rule(unittest.TestCase):
    def test_the_rule(self):
        for ok in ('handoffs/2372-map.json', PART, 'handoffs/2372-r3a-2b-map.json'):
            self.assertTrue(map_check.map_path_ok(ok, 2372), ok)
            self.assertTrue(map_check.map_path_ok(ok, '2372'), ok)
        for bad in ('handoffs/9999-map.json', 'handoffs/23720-map.json', 'handoffs/2372-map.json.bak', 'handoffs/2372-R3a-map.json',
                    'handoffs/sub/2372-map.json', '../handoffs/2372-map.json', 'releases/2372-map.json', 'handoffs/2372-notes.json',
                    'handoffs/2372--map.json', ''):
            self.assertFalse(map_check.map_path_ok(bad, 2372), bad)
        self.assertFalse(map_check.map_path_ok('handoffs/2372-map.json', None))
        self.assertFalse(map_check.map_path_ok('handoffs/2372-map.json', ''))

    def test_both_tools_read_the_one_rule(self):
        for f, call in (('release_send.py', 'map_check.map_path_ok(n, ticket)'), ('send.py', "map_check.map_path_ok(named, plan.get('ticket'))")):
            with open(os.path.join(PA, f)) as fh:
                self.assertIn(call, fh.read(), f)


class Parity(unittest.TestCase):
    """The builder's tree (preflight) and main's tree after overlay_tests (release-send): send.map_problems answers alike."""
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='mapparity-')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        o = os.path.join(self.tmp, 'o.git'); sh('git', 'init', '-q', '--bare', '-b', 'main', o)
        self.main = os.path.join(self.tmp, 'main'); sh('git', 'clone', '-q', o, self.main)
        for k, v in (('user.name', 't'), ('user.email', 't@example.invalid')):
            sh('git', 'config', k, v, cwd=self.main)
        os.makedirs(os.path.join(self.main, 'handoffs'))
        with open(os.path.join(self.main, 'handoffs', 'README.md'), 'w') as f:
            f.write('x\n')
        sh('git', 'add', '-A', cwd=self.main); sh('git', 'commit', '-qm', 'init', cwd=self.main); sh('git', 'push', '-q', 'origin', 'HEAD:main', cwd=self.main)
        self.branch = os.path.join(self.tmp, 'branch'); sh('git', 'clone', '-q', o, self.branch)
        for k, v in (('user.name', 't'), ('user.email', 't@example.invalid')):
            sh('git', 'config', k, v, cwd=self.branch)
        sh('git', 'checkout', '-q', '-b', 'claude/2372-r3a2a', cwd=self.branch)
        for n in (PART, 'handoffs/9999-map.json', 'handoffs/sub/2372-map.json'):
            os.makedirs(os.path.dirname(os.path.join(self.branch, n)), exist_ok=True)
            with open(os.path.join(self.branch, n), 'wb') as f:
                f.write(MAP)
        sh('git', 'add', '-A', cwd=self.branch); sh('git', 'commit', '-qm', 'R3a-2a', cwd=self.branch)
        sh('git', 'push', '-q', 'origin', 'claude/2372-r3a2a', cwd=self.branch)
        self.head = sh('git', 'rev-parse', 'HEAD', cwd=self.branch)
        sh('git', 'fetch', '-q', 'origin', cwd=self.main)
        self.took = rs.overlay_tests(self.head, 2372, self.main)
        saved = (send.DOCS, send.map_check.check, send.rules_check.check)
        send.map_check.check = lambda *a, **k: (True, [])   # the map's content is map_check's own tests'; here only its path
        send.rules_check.check = lambda *a, **k: (True, [], [])
        self.addCleanup(lambda: (setattr(send, 'DOCS', saved[0]), setattr(send.map_check, 'check', saved[1]), setattr(send.rules_check, 'check', saved[2])))

    def answer(self, tree, named):
        send.DOCS = tree
        return send.map_problems({'ticket': 2372, 'map': named}, ['app/ui/x.php'], None, self.tmp)

    def test_release_send_lays_over_a_split_releases_map_and_nothing_else(self):
        self.assertEqual(self.took, [PART])

    def test_the_same_release_json_gets_the_same_answer(self):
        for named in (PART, 'handoffs/2372-map.json', 'handoffs/9999-map.json', 'handoffs/sub/2372-map.json', '../x-map.json'):
            with self.subTest(map=named):
                pre, door = self.answer(self.branch, named), self.answer(self.main, named)
                self.assertEqual(pre, door, 'preflight and release-send give the same words')
                if named == PART:
                    self.assertEqual(pre, [], 'a split release\'s own map passes both')
                else:
                    self.assertEqual(len(pre), 1)
                    self.assertIn(map_check.MAP_RULE, pre[0], 'the refusal states the one rule')


if __name__ == '__main__':
    unittest.main(argv=sys.argv[:1])
