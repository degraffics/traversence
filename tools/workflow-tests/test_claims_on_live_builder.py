#!/usr/bin/env python3
"""tools/workflow-tests/test_claims_on_live_builder.py — support key sm-claims-on-live (move 3787): every claim of a release is returned the
moment its "Delivery <stem>: live" line exists, whatever its builder's state, its builder read from release-send's own commit.

Built from 2027-01-01's two real cases (releases/checkouts.json history):
  #963 stop-decide-566 (#566): session ..gzxo9i2hMHbnv2kbt claimed SupportQueue.php::derive (change) and SupportRun.php (add) at 12:34-12:36
    with no release, sent 12:48, live 12:48; release-live returned only the claims naming stop-decide-566.zip.
  #965 sm-queue-stalled-1111 (#572): session ..hC7mHXSQX8NKN9ra8 claimed SupportRun.php::inFlight and FAQ 0115 (change) at 13:43-13:44 with
    no release, sent 14:11, live 14:11; held until a hand release at 15:33.
Why: release-live's holder() finds a session's releases only in the Work queue's release moves (sent_by), which release-send never writes;
the wake read the zip from main's inbox (gone once the site takes it) and the builder from main's handover json (never on main: release-send's
commit removes it), so it saw no builder. Now both read release-send's commit ("Handover: {...session...}", the zip under releases/inbox/).
  python3 tools/workflow-tests/test_claims_on_live_builder.py   (exit 0: no check failed)
"""
import hashlib, json, os, subprocess, sys, tempfile, types, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'workflow-tests'))
import checkout as C  # noqa: E402
import release_send as rs  # noqa: E402
from test_live_wakes_next import mirror_with, zip_of  # noqa: E402
from test_refusal_reaches_builder import FakeGH  # noqa: E402

B963, B965 = 'session_01CXLi5gzxo9i2hMHbnv2kbt', 'session_01CXLi5hC7mHXSQX8NKN9ra8'
OTHER = 'session_01CXLi5k3xT11pe27JioNsbJ'
RUN, QUEUE, FAQ115 = 'app/lib/SupportRun.php', 'app/lib/SupportQueue.php', 'app/ui/faq/180-work-queue/0115-support-queue-six-at-once.md'
FAQ181 = 'app/ui/faq/180-work-queue/0181-support-stopped-task-question-answered.md'
CASES = {'stop-decide-566': (963, 566, B963, '2027-01-01 12:48 UTC', {RUN: b'<?php // 963\n', QUEUE: b'<?php // q\n', FAQ181: b'# 181\n'}),
         'sm-queue-stalled-1111': (965, 572, B965, '2027-01-01 14:11 UTC', {RUN: b'<?php // 965\n', FAQ115: b'# 115\n'})}


def claim(session, path, fns, kind, release, since, why):
    return {'path': path, 'functions': fns, 'kind': kind, 'session': session, 'why': why, 'since': since,
            'expires': '2027-01-01T17:43:14Z', 'release': release, 'callers': {}}


CLAIMS = [claim(B963, QUEUE, ['derive'], 'change', '', '2027-01-01T12:34:50Z', '#566 · derive'),          # returned (real)
          claim(B963, RUN, ['stopDecideFor'], 'add', '', '2027-01-01T12:36:11Z', '#566 · add'),          # returned (real)
          claim(B965, RUN, ['inFlight'], 'change', '', '2027-01-01T13:43:14Z', '#572 · inFlight'),       # returned (real)
          claim(B965, FAQ115, [], 'change', '', '2027-01-01T13:44:07Z', '#572 · FAQ 0115'),              # returned (real)
          claim(B965, RUN, ['BUILD_PLACE_MIN'], 'add', 'sm-queue-stalled-1111.zip', '2027-01-01T13:45:41Z', '#572'),  # its release: returned
          claim(B965, RUN, ['next'], 'change', '', '2027-01-01T14:30:00Z', '#580 · after the send'),     # taken after it was sent: stays
          claim(B965, 'app/lib/Else.php', [], 'change', '', '2027-01-01T13:40:00Z', '#572 · not its file'),  # not its file: stays
          claim(OTHER, QUEUE, ['x'], 'change', '', '2027-01-01T12:00:00Z', '#590 · another session')]    # another session: stays
STAY = [('#580 · after the send'), ('#572 · not its file'), ('#590 · another session')]


def git(cwd, *a, at=''):
    env = dict(os.environ, GIT_COMMITTER_DATE=at, GIT_AUTHOR_DATE=at) if at else None
    return subprocess.run(['git', '-C', cwd, '-c', 'user.name=t', '-c', 'user.email=t@t'] + list(a), check=True,
                          capture_output=True, text=True, env=env).stdout.strip()


def write(root, path, data):
    p = os.path.join(root, path)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, 'wb') as f:
        f.write(data if isinstance(data, bytes) else data.encode())


class BuilderClaimsOnLive(unittest.TestCase):
    """main as release-send and the site leave it: release-send's commit (handover pair -> inbox zip, Handover line), the site's "taken from
    the inbox" commit (zip gone) and its "Delivery <stem>: live" commit."""

    def setUp(self):
        C._SENT.clear(); C._DEEPENED.clear()
        t = tempfile.mkdtemp()
        self.tmp = t
        self.origin, self.seed, self.docs = os.path.join(t, 'o.git'), os.path.join(t, 'seed'), os.path.join(t, 'docs')
        subprocess.run(['git', 'init', '-q', '--bare', '-b', 'main', self.origin], check=True)
        subprocess.run(['git', 'init', '-q', '-b', 'main', self.seed], check=True)
        write(self.seed, C.REL, json.dumps({'claims': CLAIMS, 'lapsed': []}, indent=1))
        git(self.seed, 'add', '-A'); git(self.seed, 'commit', '-qm', 'claims')
        self.zips = {}
        for s, (n, ticket, who, sent, files) in CASES.items():
            zb = zip_of(files)
            self.zips[s] = zb
            write(self.seed, 'releases/handover/%s.zip' % s, zb)
            write(self.seed, 'releases/handover/%s.json' % s, json.dumps({'ticket': ticket, 'session': who, 'note': 'n'}))
            git(self.seed, 'add', '-A'); git(self.seed, 'commit', '-qm', 'Handover: %s' % s)
            os.makedirs(os.path.join(self.seed, 'releases', 'inbox'), exist_ok=True)
            git(self.seed, 'mv', 'releases/handover/%s.zip' % s, 'releases/inbox/%s.zip' % s)
            git(self.seed, 'rm', '-q', 'releases/handover/%s.json' % s)
            write(self.seed, 'deliveries/%s.json' % s, json.dumps({'zip': s + '.zip', 'status': 'sent', 'recorded': sent,
                                                                 'files': {p: {'sha256': 'x'} for p in files}}))
            git(self.seed, 'add', '-A')
            git(self.seed, 'commit', '-qm', 'Release %s.zip: sent by release-send.yml for #%d (handover sha256 %s)\n\nHandover: %s' % (
                s, ticket, hashlib.sha256(zb).hexdigest()[:16], json.dumps({'note': 'n', 'session': who, 'ticket': ticket}, sort_keys=True)),
                at=sent.replace(' UTC', ':00 +0000'))
            for i in range(3):   # the busy main between the send and the Live
                write(self.seed, 'releases/noise.txt', '%s %d' % (s, i)); git(self.seed, 'add', '-A'); git(self.seed, 'commit', '-qm', 'noise')
            git(self.seed, 'rm', '-q', 'releases/inbox/%s.zip' % s)
            git(self.seed, 'commit', '-qm', 'Release #%d: %s.zip taken from the inbox onto staging' % (n, s))
        self.before = git(self.seed, 'rev-parse', 'HEAD')
        for s, (n, ticket, who, sent, files) in CASES.items():
            write(self.seed, 'deliveries/%s.json' % s, json.dumps({'zip': s + '.zip', 'status': 'live', 'recorded': sent, 'live_in': 'Release #%d' % n,
                                                                 'files': {p: {'sha256': 'x', 'live': True} for p in files}}))
            git(self.seed, 'add', '-A'); git(self.seed, 'commit', '-qm', 'Delivery %s: live (release #%d, byte-checked)' % (s, n))
        self.after = git(self.seed, 'rev-parse', 'HEAD')
        git(self.seed, 'remote', 'add', 'origin', self.origin); git(self.seed, 'push', '-q', 'origin', 'main')
        subprocess.run(['git', 'clone', '-q', self.origin, self.docs], check=True, capture_output=True)
        os.environ.pop('CHECKOUT_LOCAL', None)
        os.environ.update(GIT_AUTHOR_NAME='t', GIT_AUTHOR_EMAIL='t@t', GIT_COMMITTER_NAME='t', GIT_COMMITTER_EMAIL='t@t')

    def main_claims(self):
        git(self.docs, 'fetch', '-q', 'origin', 'main')
        return json.loads(git(self.docs, 'show', 'origin/main:' + C.REL))['claims']

    def test_release_commit_names_the_builder(self):
        self.assertEqual(C.release_commit('sm-queue-stalled-1111.zip', self.docs)[1], B965)
        zsha = hashlib.sha256(self.zips['stop-decide-566']).hexdigest()
        self.assertEqual(C.release_commit('stop-decide-566', self.docs, zsha)[1], B963)
        self.assertEqual(C.release_commit('stop-decide-566', self.docs, 'f' * 64), ('', ''))   # another zip of that name
        self.assertEqual(C.release_commit('never-sent', self.docs), ('', ''))
        self.assertEqual(C.handover_session('x\n\nHandover: {"session": "%s", "ticket": 572}\n' % B965), B965)
        self.assertEqual(C.handover_session('Handover: not json'), '')

    def test_the_old_path_missed_them(self):   # the cause, kept as a check: holder() never saw release-send's sends
        self.assertEqual(C.sent_by(B965, self.docs), [])
        self.assertFalse(C.holder(CLAIMS[2], self.docs, run_state=lambda _r: None)[1].endswith('is Live and byte-checked'))

    def test_live_push_returns_every_claim_of_both_releases(self):
        C.cmd_release_live(types.SimpleNamespace(push=[self.before, self.after]), docs=self.docs)
        self.assertEqual(sorted(c['why'] for c in self.main_claims()), sorted(STAY))

    def test_shallow_clone_deepens_to_find_the_send(self):   # claims-on-live.yml fetches 50 commits; main is busier than that
        shallow = os.path.join(self.tmp, 'shallow')
        subprocess.run(['git', 'clone', '-q', '--depth', '2', 'file://' + self.origin, shallow], check=True, capture_output=True)
        self.assertEqual(git(shallow, 'rev-parse', '--is-shallow-repository'), 'true')
        self.assertEqual(C.release_commit('sm-queue-stalled-1111', shallow)[1], B965)

    def test_handover_json_of_the_parent_when_no_handover_line(self):
        git(self.seed, 'fetch', '-q', 'origin')
        write(self.seed, 'releases/handover/old-1.zip', b'old-1')
        write(self.seed, 'releases/handover/old-1.json', json.dumps({'session': B963}))
        git(self.seed, 'add', '-A'); git(self.seed, 'commit', '-qm', 'handover old-1')
        os.makedirs(os.path.join(self.seed, 'releases', 'inbox'), exist_ok=True)
        git(self.seed, 'mv', 'releases/handover/old-1.zip', 'releases/inbox/old-1.zip')
        git(self.seed, 'rm', '-q', 'releases/handover/old-1.json')
        git(self.seed, 'commit', '-qm', 'Release old-1.zip: sent by release-send.yml for #1 (handover sha256 %s)' % ('0' * 16))
        git(self.seed, 'push', '-q', 'origin', 'main'); git(self.docs, 'fetch', '-q', 'origin', 'main')
        self.assertEqual(C.release_commit('old-1', self.docs)[1], B963)

    def spoof_and_quote(self):
        """CTO Tier 4 No-go (move 3940): newer commits naming OTHER as the builder of both releases: one with release-send's exact subject
        that adds no inbox zip (a spoof), one that only quotes the subject (a revert), one that adds the inbox zip under a quoting subject."""
        git(self.seed, 'fetch', '-q', 'origin')
        for s, (n, ticket, who, sent, files) in CASES.items():
            subj = 'Release %s.zip: sent by release-send.yml for #%d (handover sha256 %s)' % (s, ticket, hashlib.sha256(self.zips[s]).hexdigest()[:16])
            line = '\n\nHandover: %s' % json.dumps({'session': OTHER, 'ticket': ticket}, sort_keys=True)
            git(self.seed, 'commit', '-q', '--allow-empty', '-m', subj + line)                      # the spoof: exact subject, no zip added
            git(self.seed, 'commit', '-q', '--allow-empty', '-m', 'Revert "%s"%s' % (subj, line))     # the quote
            write(self.seed, 'releases/inbox/%s.zip' % s, self.zips[s])
            git(self.seed, 'add', '-A'); git(self.seed, 'commit', '-qm', 'notes: %s%s' % (subj, line))   # adds the zip, subject not anchored
            git(self.seed, 'rm', '-q', 'releases/inbox/%s.zip' % s); git(self.seed, 'commit', '-qm', 'tidy')
        git(self.seed, 'push', '-q', 'origin', 'main'); git(self.docs, 'fetch', '-q', 'origin', 'main')

    def test_spoof_and_quoting_commits_are_not_the_send(self):
        self.spoof_and_quote()
        for s, (n, ticket, who, sent, files) in CASES.items():
            real = C.release_commit(s, self.docs)
            self.assertEqual(real[1], who)
            self.assertEqual(git(self.docs, 'log', '-1', '--format=%s', real[0]).split(' for #')[0], 'Release %s.zip: sent by release-send.yml' % s)
            C._SENT.clear()
            self.assertEqual(C.release_commit(s, self.docs, hashlib.sha256(self.zips[s]).hexdigest())[1], who)

    def test_spoof_cannot_release_another_sessions_claims(self):
        self.spoof_and_quote()
        C.cmd_release_live(types.SimpleNamespace(push=[self.before, self.after]), docs=self.docs)
        self.assertEqual(sorted(c['why'] for c in self.main_claims()), sorted(STAY))   # OTHER's claim on SupportQueue.php stays

    def test_wake_reads_the_zip_and_builder_from_the_merge_commit(self):   # move 2973 (sm-wake-nozip): the inbox zip is gone on main
        s = 'sm-queue-stalled-1111'
        zsha = hashlib.sha256(self.zips[s]).hexdigest()
        self.assertIsNone(rs.show('origin/main', rs.INBOX + s + '.zip', self.docs))
        self.assertIsNone(rs.show('origin/main', rs.HANDOVER + s + '.json', self.docs))
        self.assertEqual(rs.merged_zip(s, zsha, self.docs), (self.zips[s], B965, '2027-01-01T14:11:00Z'))
        saved = {k: getattr(rs, k) for k in ('main_moves', 'recorded', 'record', 'find_mirror', 'open_handovers')}
        records = []
        try:
            rs.main_moves = lambda cwd=None: [{'session': rs.WORKFLOW, 'id': 572, 'record': {'kind': 'release', 'body':
                                               'Sent and merged by code (release-send): PR #3600 %s.zip (sha256 %s): ok' % (s, zsha)}}]
            rs.recorded = lambda key, cwd=None: any(key in n for _, _, n in records)
            rs.record = lambda t, kind, note, cwd=None: records.append((t, kind, note)) or True
            rs.open_handovers = lambda gh, cwd=None: []
            m = mirror_with(CASES[s][4], self.tmp)
            rs.find_mirror = lambda cwd=None, given='': m
            gh = FakeGH()
            rs.cmd_wake(types.SimpleNamespace(mirror=m), gh, cwd=self.docs)
        finally:
            for k, v in saved.items():
                setattr(rs, k, v)
        self.assertEqual(records[0][0], 572)   # then the next in line on their own tickets (the claims still held on its files)
        self.assertIn(566, [t for t, _, _ in records[1:]])   # #963's builder still claims SupportRun.php: told it's next
        self.assertIn('is live', records[0][2])
        self.assertIn('Claims returned: 3.', records[0][2])   # its release's claim and its builder's two with no release
        self.assertIn('its builder %s' % B965, records[0][2])
        left = sorted(c['why'] for c in self.main_claims() if c['session'] == B965)
        self.assertEqual(left, ['#572 · not its file', '#580 · after the send'])   # its file, but taken after the send: stays

if __name__ == '__main__':
    unittest.main()
