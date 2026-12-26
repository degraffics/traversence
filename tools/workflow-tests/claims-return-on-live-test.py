#!/usr/bin/env python3
"""tools/workflow-tests/claims-return-on-live-test.py — #2542, Done when "claims-return-on-live-test passes": when release-send's wake step sees a
release Live on the mirror (its synced files byte-equal), that release's file claims are given back on main at once (no hand release, no
twice-a-day release-live): every claim naming it, and its builder's claims with no release on its files; other releases' claims stay. A release
recorded Live earlier whose claims are still held gets them returned on the next run. Run against a real git repo standing in for main.
  python3 tools/workflow-tests/claims-return-on-live-test.py   (exit 0: no check failed)
"""
import hashlib, json, os, subprocess, sys, tempfile, types, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'workflow-tests'))
import release_send as rs  # noqa: E402
from test_live_wakes_next import BUILDER, CLAIMER, FILES, mirror_with, zip_of  # noqa: E402
from test_refusal_reaches_builder import FakeGH  # noqa: E402


def claim(session, path, release, why='release x'):
    return {'path': path, 'functions': [], 'kind': 'change', 'session': session, 'why': why, 'since': '2026-12-26T05:00:00Z',
            'expires': '2099-12-26T09:00:00Z', 'release': release, 'callers': {}}


CLAIMS = [claim(BUILDER, 'app/lib/SupportRun.php', 'live-1.zip'),
          claim(BUILDER, 'website/x.php', 'live-1'),
          claim(BUILDER, 'website/x.php', ''),                            # its builder's, no release, on its file: returned
          claim(BUILDER, 'website/other.php', ''),                        # its builder's, not its file: stays
          claim(CLAIMER, 'website/x.php', 'c-2600.zip', '#2600 · c')]     # another release's: stays


def git(cwd, *a):
    return subprocess.run(['git', '-C', cwd] + list(a), check=True, capture_output=True, text=True).stdout.strip()


class ReturnOnLive(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.origin = os.path.join(self.tmp, 'origin.git')
        self.docs = os.path.join(self.tmp, 'docs')
        subprocess.run(['git', 'init', '-q', '--bare', '-b', 'main', self.origin], check=True)
        subprocess.run(['git', 'init', '-q', '-b', 'main', self.docs], check=True)
        os.makedirs(os.path.join(self.docs, 'releases'))
        with open(os.path.join(self.docs, rs.CLAIMS), 'w') as f:
            json.dump({'claims': CLAIMS}, f, indent=1)
        g = lambda *a: git(self.docs, *a)
        g('add', '-A'); g('-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', 'claims')
        g('remote', 'add', 'origin', self.origin); g('push', '-q', 'origin', 'main'); g('fetch', '-q', 'origin')
        os.environ.pop('CHECKOUT_LOCAL', None)
        os.environ.update(GIT_AUTHOR_NAME='t', GIT_AUTHOR_EMAIL='t@t', GIT_COMMITTER_NAME='t', GIT_COMMITTER_EMAIL='t@t')
        self.zb = zip_of(FILES)
        self.zsha = hashlib.sha256(self.zb).hexdigest()
        self.saved = {k: getattr(rs, k) for k in ('main_moves', 'recorded', 'record', 'show', 'find_mirror', 'open_handovers')}
        self.records = []
        rs.main_moves = lambda cwd=None: [{'session': rs.WORKFLOW, 'id': 2543, 'record': {'kind': 'release', 'body':
                                           'Sent and merged by code (release-send): PR #2973 live-1.zip (sha256 %s): ok' % self.zsha}}]
        rs.recorded = lambda key, cwd=None: any(n.startswith(key) for _, _, n in self.records)
        rs.record = lambda t, kind, note, cwd=None: self.records.append((t, kind, note)) or True
        rs.show = lambda ref, path, cwd=None: self.zb if path.endswith('.zip') else json.dumps({'session': BUILDER}).encode()
        rs.open_handovers = lambda gh, cwd=None: []

    def tearDown(self):
        for k, v in self.saved.items():
            setattr(rs, k, v)

    def main_claims(self):
        git(self.docs, 'fetch', '-q', 'origin')
        return json.loads(git(self.docs, 'show', 'origin/main:' + rs.CLAIMS))['claims']

    def wake(self, mirror):
        rs.find_mirror = lambda cwd=None, given='': mirror
        rs.cmd_wake(types.SimpleNamespace(mirror=mirror), FakeGH(), cwd=self.docs)

    def test_not_live_returns_nothing(self):
        self.wake(mirror_with(dict(FILES, **{'app/lib/SupportRun.php': b'<?php // old\n'}), self.tmp))
        self.assertEqual(len(self.main_claims()), len(CLAIMS))

    def test_live_returns_its_claims_on_main(self):
        self.wake(mirror_with(FILES, self.tmp))
        left = self.main_claims()
        self.assertEqual([(c['session'], c['path'], c['release']) for c in left],
                         [(BUILDER, 'website/other.php', ''), (CLAIMER, 'website/x.php', 'c-2600.zip')])
        self.assertIn('Claims returned: 3.', self.records[0][2])
        self.assertIn('#2542', git(self.docs, 'log', '-1', '--format=%s', 'origin/main'))

    def test_recorded_live_earlier_still_returned(self):
        self.records.append((2543, 'result', 'release-send live %s: earlier' % self.zsha[:12]))
        self.wake(mirror_with(FILES, self.tmp))
        self.assertEqual(len(self.main_claims()), 2)
        self.assertEqual(len(self.records), 1)   # no second Live record
        head = git(self.docs, 'rev-parse', 'origin/main')
        self.wake(mirror_with(FILES, tempfile.mkdtemp()))   # nothing held: no new commit
        self.assertEqual(git(self.docs, 'rev-parse', 'origin/main'), head)


if __name__ == '__main__':
    unittest.main()
