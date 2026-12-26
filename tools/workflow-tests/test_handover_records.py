#!/usr/bin/env python3
"""tools/workflow-tests/test_handover_records.py — move 22886's Done-when (handover_records-test): a release whose zip ships a records file
(app/data/<name>-map.json) hands over its repo copy (releases/<name>-map.json, byte-equal) on the same PR, declared in the handover json's
"records", and release-send checks it and merges it with the release. Every other refusal stays as it was.
  python3 tools/workflow-tests/test_handover_records.py   (exit 0: no check failed)
"""
import io, json, os, subprocess, sys, tempfile, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'workflow-tests'))
import release_send as rs  # noqa: E402
import gates_test as gt  # noqa: E402

MAP = b'{"sources": {"staff": {}}}\n'
REC = 'releases/support-intake-map.json'
HO = {'ticket': 2530, 'note': 'Map, built on Sync: 2026-12-26 01:00 UTC', 'session': gt.B, 'records': [REC]}
ME = {'full_name': 'degraffics/traversence'}
PR = {'number': 7, 'head': {'ref': 'claude/2530-x', 'sha': '', 'repo': ME}, 'base': {'ref': 'main', 'repo': ME}}
PAIR = ('releases/handover/x-2530.zip', 'releases/handover/x-2530.json')


def files(*names, status='added'):
    return [{'filename': n, 'status': status} for n in names]


def zbytes(m=MAP):
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        z.writestr('release.json', json.dumps({'ticket': 2530}))
        if m is not None:
            z.writestr('app/data/support-intake-map.json', m)
    return b.getvalue()


def refusals(ho=HO, fs=None, zb=None, head=MAP):
    fs = files(*PAIR, REC) if fs is None else fs
    _, _, why = rs.handover_refusals(PR, fs, zbytes() if zb is None else zb, json.dumps(ho).encode(), lambda t: [], read_head=lambda p: head)
    return why


def sh(*a, cwd=None):
    env = dict(os.environ, GIT_AUTHOR_NAME='t', GIT_AUTHOR_EMAIL='t@t', GIT_COMMITTER_NAME='t', GIT_COMMITTER_EMAIL='t@t')
    return subprocess.run(a, cwd=cwd, check=True, capture_output=True, text=True, env=env).stdout.strip()


class Records(unittest.TestCase):
    def test_a_declared_byte_equal_records_file_rides(self):
        self.assertEqual(rs.handover_pair(files(*PAIR, REC), [REC]), ('x-2530', []))
        why = refusals()
        self.assertFalse(any('records' in w or REC in w for w in why), why)   # only the builder gate may speak (no moves here)

    def test_undeclared_it_is_refused_as_before(self):
        _, probs = rs.handover_pair(files(*PAIR, REC))
        self.assertTrue(any(p.startswith(REC + ':') for p in probs))
        self.assertTrue(any(w.startswith(REC + ':') for w in refusals(dict(HO, records=[]))))

    def test_not_byte_equal_or_not_in_the_zip_is_refused(self):
        self.assertTrue(any('not byte-equal' in w for w in refusals(head=MAP + b' ')))
        self.assertTrue(any('ships no app/data/support-intake-map.json' in w for w in refusals(zb=zbytes(None))))
        self.assertTrue(any('doesn\'t add or change it' in w for w in refusals(fs=files(*PAIR))))

    def test_only_map_files_under_releases_may_be_declared(self):
        for bad in ('releases/queue-moves.json', 'releases/checkouts.json', 'releases/rules.json', 'releases/inbox/x-map.json',
                    'tools/page-audit/x-map.json', 'app/data/support-intake-map.json', '.github/workflows/x-map.json'):
            self.assertTrue(rs.handover_pair(files(*PAIR, bad), rs.records_of({'records': [bad]}))[1], bad)
            self.assertTrue(any(w.startswith(bad + ':') for w in refusals(dict(HO, records=[bad]), files(*PAIR, bad))), bad)
            self.assertTrue(any('only a releases/<name>-map.json' in w for w in refusals(dict(HO, records=[REC, bad]))), bad)
        self.assertTrue(any('records is a list' in w for w in refusals(dict(HO, records=REC), files(*PAIR))))

    def test_the_other_refusals_stay(self):
        for bad in ('.github/workflows/release-send.yml', 'tools/page-audit/release_send.py', 'app/lib/X.php', 'releases/inbox/a.zip'):
            self.assertTrue(any(p.startswith(bad + ':') for p in rs.handover_pair(files(*PAIR, REC, bad), [REC])[1]), bad)


class DoneWhen(unittest.TestCase):
    def test_the_done_when_finds_this_file(self):
        import donewhen
        self.assertTrue(donewhen.test_found('handover_records-test', ['tools/workflow-tests/test_handover_records.py']))
        self.assertFalse(donewhen.test_found('handover_records-test', ['tools/workflow-tests/test_handover.py']))


class SentAndLaid(unittest.TestCase):
    """After release-send's own push (the pair replaced by its outputs), the records file is still the PR's and it's laid over main's tree."""

    def setUp(self):
        self.o = tempfile.mkdtemp(); sh('git', 'init', '-q', '--bare', '-b', 'main', self.o)
        self.c = os.path.join(tempfile.mkdtemp(), 'c'); sh('git', 'clone', '-q', self.o, self.c)
        os.makedirs(os.path.join(self.c, 'releases'))
        open(os.path.join(self.c, REC), 'wb').write(b'{"old": 1}\n')
        sh('git', 'add', '-A', cwd=self.c); sh('git', 'commit', '-qm', 'init', cwd=self.c); sh('git', 'push', '-q', 'origin', 'HEAD:main', cwd=self.c)
        sh('git', 'checkout', '-q', '-b', 'claude/2530-x', cwd=self.c)
        open(os.path.join(self.c, REC), 'wb').write(MAP)
        sh('git', 'add', '-A', cwd=self.c)
        sh('git', 'commit', '-qm', 'Release x-2530.zip: sent by release-send.yml for #2530\n\nHandover: ' + json.dumps(HO, sort_keys=True), cwd=self.c)
        self.head = sh('git', 'rev-parse', 'HEAD', cwd=self.c)
        sh('git', 'push', '-q', 'origin', 'claude/2530-x', cwd=self.c); sh('git', 'checkout', '-q', 'main', cwd=self.c)
        sh('git', 'fetch', '-q', 'origin', cwd=self.c)

    def test_a_sent_handover_keeps_its_declared_records_file(self):
        outs = files('releases/inbox/x-2530.zip', 'deliveries/x-2530.json', 'deliveries/README.md')
        stem, jb = rs.sent_handover(outs + files(REC, status='modified'), self.head, self.c)
        self.assertEqual((stem, json.loads(jb)['records']), ('x-2530', [REC]))
        self.assertIsNone(rs.sent_handover(outs + files('releases/other-map.json'), self.head, self.c))   # undeclared: never

    def test_the_records_file_is_laid_over_mains_tree_for_the_door(self):
        took = rs.overlay_tests(self.head, 2530, self.c, [REC])
        self.assertEqual(took, [REC])
        self.assertEqual(open(os.path.join(self.c, REC), 'rb').read(), MAP)
        sh('git', 'checkout', '-q', '--', REC, cwd=self.c)
        self.assertEqual(rs.overlay_tests(self.head, 2530, self.c), [])   # undeclared: main's copy stays


if __name__ == '__main__':
    unittest.main(verbosity=1)
