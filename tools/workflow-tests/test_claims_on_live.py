#!/usr/bin/env python3
"""tools/workflow-tests/test_claims_on_live.py — support key sm-claims-on-live (moves 724, 1159): a release's claims are returned on its Live.

On 2026-12-31 the claims of place-funnel-r3d2a (#923) and place-funnel-r3d2b1 (#924) were still held hours after both were live and
byte-checked, and 'checkout.py release-live' said "Nothing to release": it read deliveries/ from the working copy, which a session's sparse
checkout doesn't hold, and some claims carry the release name with '.zip', some without. Now release-live reads main's delivery log through
git and matches a claim's release with or without '.zip', and claims-on-live.yml runs it on each "Delivery <name>: live (release #N,
byte-checked)" commit (release-live --push <before> <after>). Run against a real git repo standing in for main.
  python3 tools/workflow-tests/test_claims_on_live.py   (exit 0: no check failed)
"""
import json, os, subprocess, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import checkout as C  # noqa: E402

A, B = 'session_01BUILDERaxxxxxxxxxxxxxx', 'session_01BUILDERbxxxxxxxxxxxxxx'


def claim(session, path, release):
    return {'path': path, 'functions': [], 'kind': 'change', 'session': session, 'why': '#326 · x', 'since': '2026-12-31T04:00:00Z',
            'expires': '2099-12-31T09:00:00Z', 'release': release, 'callers': {}}


CLAIMS = [claim(A, 'app/lib/Community.php', 'place-funnel-r3d2a.zip'),
          claim(B, 'app/lib/PlaceScope.php', 'place-funnel-r3d2b1.zip'),
          claim(B, 'app/lib/PlaceScope.php', 'place-funnel-r3d2b1'),        # the same release without '.zip'
          claim(A, 'app/lib/Other.php', 'place-funnel-r3d2b2.zip')]       # not live: stays


def live(zipname, n):
    return {'zip': zipname, 'status': 'live', 'live_in': 'Release #%d (byte-checked by the site)' % n,
            'files': {'app/lib/x.php': {'sha256': 'a', 'live': True}}}


def git(cwd, *a):
    return subprocess.run(['git', '-C', cwd, '-c', 'user.name=t', '-c', 'user.email=t@t'] + list(a), check=True,
                          capture_output=True, text=True).stdout.strip()


class ClaimsOnLive(unittest.TestCase):
    def setUp(self):
        t = tempfile.mkdtemp()
        self.origin, seed, self.docs = os.path.join(t, 'o.git'), os.path.join(t, 'seed'), os.path.join(t, 'docs')
        subprocess.run(['git', 'init', '-q', '--bare', '-b', 'main', self.origin], check=True)
        subprocess.run(['git', 'init', '-q', '-b', 'main', seed], check=True)
        os.makedirs(os.path.join(seed, 'releases')); os.makedirs(os.path.join(seed, 'deliveries'))
        json.dump({'claims': CLAIMS, 'lapsed': []}, open(os.path.join(seed, 'releases', 'checkouts.json'), 'w'))
        open(os.path.join(seed, 'deliveries', 'README'), 'w').write('x')
        git(seed, 'add', '-A'); git(seed, 'commit', '-qm', 'seed')
        self.before = git(seed, 'rev-parse', 'HEAD')
        for stem, n in (('place-funnel-r3d2a', 923), ('place-funnel-r3d2b1', 924)):
            json.dump(live(stem + '.zip', n), open(os.path.join(seed, 'deliveries', stem + '.json'), 'w'))
            git(seed, 'add', '-A'); git(seed, 'commit', '-qm', 'Delivery %s: live (release #%d, byte-checked)' % (stem, n))
        git(seed, 'remote', 'add', 'origin', self.origin); git(seed, 'push', '-q', 'origin', 'main')
        self.after = git(seed, 'rev-parse', 'HEAD')
        # a session's sparse clone: no deliveries/ in its working copy
        subprocess.run(['git', 'clone', '-q', '--sparse', self.origin, self.docs], check=True, capture_output=True)
        git(self.docs, 'sparse-checkout', 'set', 'releases')
        self.assertFalse(os.path.exists(os.path.join(self.docs, 'deliveries')))

    def main_claims(self):
        git(self.docs, 'fetch', '-q', 'origin', 'main')
        return json.loads(git(self.docs, 'show', 'origin/main:releases/checkouts.json'))['claims']

    def test_sparse_checkout_reads_mains_delivery_log(self):
        lr = C.live_releases(self.docs)
        self.assertIn('place-funnel-r3d2a', lr); self.assertIn('place-funnel-r3d2b1.zip', lr)
        self.assertEqual(C.delivery_state('place-funnel-r3d2a.zip', self.docs)[0], 'live')

    def test_release_live_matches_with_or_without_zip(self):
        d = {'claims': [dict(c) for c in CLAIMS], 'lapsed': []}
        gone, _ = C.release_live(d, self.docs)
        self.assertEqual(sorted(c['release'] for c in gone), ['place-funnel-r3d2a.zip', 'place-funnel-r3d2b1', 'place-funnel-r3d2b1.zip'])
        self.assertEqual([c['release'] for c in d['claims']], ['place-funnel-r3d2b2.zip'])

    def test_live_commit_names(self):
        self.assertEqual(C.live_commit_names(['Delivery place-funnel-r3d2b1: live (release #924, byte-checked)\n\nbody',
                                              'Delivery x.zip: live (release #1, byte-checked)',
                                              'Release #924: place-funnel-r3d2b1.zip taken from the inbox onto staging',
                                              'Delivery y: sent']), ['place-funnel-r3d2b1', 'x'])

    def release_live(self, before, after):
        import types
        C.cmd_release_live(types.SimpleNamespace(push=[before, after]), docs=self.docs)

    def test_push_with_live_commits_returns_the_claims_on_main(self):
        self.release_live(self.before, self.after)
        self.assertEqual([c['release'] for c in self.main_claims()], ['place-funnel-r3d2b2.zip'])
        self.assertIn('claims of releases now live', git(self.docs, 'log', '-1', '--format=%s', 'origin/main'))

    def test_push_without_a_live_commit_changes_nothing(self):
        self.release_live(self.before, self.before)
        self.assertEqual(len(self.main_claims()), len(CLAIMS))

    def test_commit_text_alone_never_releases(self):   # Release & QA, move 1180
        seed = tempfile.mkdtemp()
        subprocess.run(['git', 'clone', '-q', self.origin, seed], check=True, capture_output=True)
        with open(os.path.join(seed, 'deliveries', 'place-funnel-r3d2b2.json'), 'w') as f:
            json.dump(dict(live('place-funnel-r3d2b2.zip', 925), status='sent'), f)
        git(seed, 'add', '-A'); git(seed, 'commit', '-qm', 'Delivery place-funnel-r3d2b2: live (release #925, byte-checked)')
        git(seed, 'push', '-q', 'origin', 'main')
        after = git(seed, 'rev-parse', 'HEAD')
        git(self.docs, 'fetch', '-q', 'origin', 'main')
        self.assertEqual(C.release_live({'claims': [dict(CLAIMS[3])], 'lapsed': []}, self.docs, only=['place-funnel-r3d2b2'])[0], [])
        self.release_live(self.after, after)
        self.assertIn('place-funnel-r3d2b2.zip', [c['release'] for c in self.main_claims()])

    def test_workflow_runs_it_on_the_deliveries_push(self):
        wf = open(os.path.join(DOCS, '.github', 'workflows', 'claims-on-live.yml')).read()
        self.assertIn("paths: ['deliveries/*.json']", wf)
        self.assertIn('checkout.py release-live --push', wf)


if __name__ == '__main__':
    unittest.main()
