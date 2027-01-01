#!/usr/bin/env python3
"""tools/workflow-tests/test_live_wakes_next.py — move 23040, Done when "live_wakes_next-test passes": a release release-send merged is
read as Live once its synced files are byte-equal on the live mirror, and that wakes its builder and every release next in line (a handover
PR sharing a file or naming it in allow_pending, and a claim on one of its files) on their PRs, once; a claim with no PR gets its ticket's record.
  python3 tools/workflow-tests/test_live_wakes_next.py   (exit 0: no check failed)
"""
import hashlib, io, json, os, subprocess, sys, tempfile, types, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'workflow-tests'))
import release_send as rs  # noqa: E402
import session_tell as st  # noqa: E402
from test_refusal_reaches_builder import FakeGH  # noqa: E402

BUILDER, NEXT, CLAIMER = 'session_01Builder000000', 'session_01Next00000000', 'session_01Claimer00000'
FILES = {'app/lib/SupportRun.php': b'<?php // new\n', 'website/x.php': b'<?php echo 1;\n'}


def zip_of(files):
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        z.writestr('release.json', json.dumps({'ticket': 2543}))
        for n, d in files.items():
            z.writestr(n, d)
    return b.getvalue()


def mirror_with(files, tmp):
    m = os.path.join(tmp, 'mirror')
    os.makedirs(m)
    g = lambda *a: subprocess.run(['git', '-C', m] + list(a), check=True, capture_output=True)
    g('init', '-q')
    for n, d in files.items():
        p = os.path.join(m, st.mirror_path(n))
        os.makedirs(os.path.dirname(p), exist_ok=True)
        with open(p, 'wb') as f:
            f.write(d)
    g('add', '-A')
    g('-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', 'Sync: 2026-12-26 05:17 UTC')
    return m


class Pure(unittest.TestCase):
    def test_paths_and_blobs(self):
        self.assertEqual(st.mirror_path('app/lib/A.php'), 'sync-app/lib/A.php')
        self.assertEqual(st.mirror_path('website/a.php'), 'sync-storage/a.php')
        self.assertEqual(st.mirror_path('release.json'), '')
        self.assertEqual(st.mirror_path('app/storage/x'), '')
        with tempfile.NamedTemporaryFile() as f:
            f.write(b'hello\n'); f.flush()
            want = subprocess.run(['git', 'hash-object', f.name], capture_output=True, text=True).stdout.strip()
        self.assertEqual(st.blob_sha(b'hello\n'), want)

    def test_live_only_when_every_file_matches(self):
        blobs = st.zip_blobs(zip_of(FILES))
        self.assertEqual(set(blobs), set(FILES))
        tree = {st.mirror_path(n): b for n, b in blobs.items()}
        self.assertTrue(st.is_live(blobs, tree))
        tree['sync-app/lib/SupportRun.php'] = '0' * 40
        self.assertFalse(st.is_live(blobs, tree))
        self.assertFalse(st.is_live({}, {}))

    def test_merged_releases_read_from_its_own_records(self):
        z = 'f' * 64
        moves = [{'session': rs.WORKFLOW, 'id': 2543, 'record': {'kind': 'release', 'body': 'Sent and merged by code (release-send): PR #2973 '
                  'support-visibility-1b-2543.zip (sha256 %s): merged' % z}},
                 {'session': 'Session (x)', 'id': 1, 'record': {'kind': 'release', 'body': 'Sent and merged by code (release-send): PR #1 a.zip (sha256 %s)' % z}},
                 {'session': rs.WORKFLOW, 'id': 2, 'record': {'kind': 'result', 'body': 'not merged'}}]
        self.assertEqual(st.merged_releases(moves, rs.WORKFLOW), [{'ticket': 2543, 'pr': 2973, 'stem': 'support-visibility-1b-2543', 'zsha': z}])

    def test_next_in_line(self):
        hs = [{'pr': 2981, 'stem': 'support-founder-steps-2537', 'session': NEXT, 'ticket': 2537, 'names': ['app/lib/SupportRun.php']},
              {'pr': 2990, 'stem': 'other', 'session': 'session_01Other0000000', 'ticket': 9, 'names': ['app/lib/Else.php']},
              {'pr': 2991, 'stem': 'pend', 'session': 'session_01Pend00000000', 'ticket': 8, 'names': [], 'allow_pending': 'a, live-1'},
              {'pr': 2973, 'stem': 'live-1', 'session': BUILDER, 'ticket': 2543, 'names': list(FILES)}]
        claims = [{'path': 'website/x.php', 'session': CLAIMER, 'release': 'c-2600.zip', 'why': '#2600 · c'},
                  {'path': 'app/lib/SupportRun.php', 'session': NEXT, 'release': 'support-founder-steps-2537.zip', 'why': '#2537'},
                  {'path': 'website/x.php', 'session': BUILDER, 'release': 'live-1.zip', 'why': '#2543'}]
        got = st.next_in_line('live-1', list(FILES), hs, claims)
        self.assertEqual([(g['session'], g['pr'], g['ticket']) for g in got],
                         [(NEXT, 2981, 2537), ('session_01Pend00000000', 2991, 8), (CLAIMER, None, 2600)])


class Wake(unittest.TestCase):
    """cmd_wake end to end with a real git mirror and GitHub and the queue stood in."""

    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.zb = zip_of(FILES)
        self.zsha = hashlib.sha256(self.zb).hexdigest()
        self.saved = {k: getattr(rs, k) for k in ('main_moves', 'recorded', 'record', 'show', '_claims_at', 'find_mirror', 'open_handovers')}
        self.records, self.keys = [], set()
        rs.main_moves = lambda cwd=None: [{'session': rs.WORKFLOW, 'id': 2543, 'record': {'kind': 'release', 'body':
                                           'Sent and merged by code (release-send): PR #2973 live-1.zip (sha256 %s): ok' % self.zsha}}]
        rs.recorded = lambda key, cwd=None: any(n.startswith(key) for _, _, n in self.records)
        rs.record = lambda t, kind, note, cwd=None: self.records.append((t, kind, note)) or True
        rs.show = lambda ref, path, cwd=None: self.zb if path.endswith('.zip') else json.dumps({'session': BUILDER}).encode()
        rs._claims_at = lambda ref, cwd: {'claims': [{'path': 'website/x.php', 'session': CLAIMER, 'release': 'c-2600.zip', 'why': '#2600 · c'}]}
        rs.open_handovers = lambda gh, cwd=None: [{'pr': 2981, 'stem': 'support-founder-steps-2537', 'session': NEXT, 'ticket': 2537,
                                                   'names': ['app/lib/SupportRun.php'], 'allow_pending': ''}]

    def tearDown(self):
        for k, v in self.saved.items():
            setattr(rs, k, v)

    def wake(self, mirror):
        rs.find_mirror = lambda cwd=None, given='': mirror
        gh = FakeGH()
        rs.cmd_wake(types.SimpleNamespace(mirror=mirror), gh)
        return gh

    def test_not_live_tells_no_one(self):
        gh = self.wake(mirror_with(dict(FILES, **{'app/lib/SupportRun.php': b'<?php // old\n'}), self.tmp))
        self.assertEqual((gh.posted, self.records), ({}, []))

    def test_live_wakes_builder_and_next_once(self):
        m = mirror_with(FILES, self.tmp)
        gh = self.wake(m)
        self.assertIn('release-send → %s: live' % BUILDER, gh.posted[2973][0])
        self.assertIn('release-send → %s: live: your turn' % NEXT, gh.posted[2981][0])
        self.assertIn('2026-12-26 05:17 UTC', gh.posted[2981][0])
        self.assertIn('SupportRun.php', gh.posted[2981][0])
        tickets = [t for t, _, _ in self.records]
        self.assertEqual(tickets, [2543, 2600])   # the live ticket's record, then the claim with no PR on its own ticket
        self.assertIn(CLAIMER, self.records[1][2])
        again = self.wake(m)   # recorded: never told twice
        self.assertEqual((again.posted, len(self.records)), ({}, 2))

    def test_missing_zip_skips_it_and_wakes_the_rest(self):   # sm-wake-nozip: show() gives None for a zip gone from the inbox
        gone = 'a' * 64
        rs.main_moves = lambda cwd=None: [{'session': rs.WORKFLOW, 'id': 2540, 'record': {'kind': 'release', 'body':
                                           'Sent and merged by code (release-send): PR #2970 gone-1.zip (sha256 %s): ok' % gone}},
                                          {'session': rs.WORKFLOW, 'id': 2543, 'record': {'kind': 'release', 'body':
                                           'Sent and merged by code (release-send): PR #2973 live-1.zip (sha256 %s): ok' % self.zsha}}]
        rs.show = lambda ref, path, cwd=None: (None if 'gone-1' in path else self.zb) if path.endswith('.zip') else json.dumps({'session': BUILDER}).encode()
        gh = self.wake(mirror_with(FILES, self.tmp))
        self.assertIn('release-send → %s: live' % BUILDER, gh.posted[2973][0])
        self.assertNotIn(2970, gh.posted)


if __name__ == '__main__':
    unittest.main()
