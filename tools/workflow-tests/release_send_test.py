#!/usr/bin/env python3
"""tools/workflow-tests/release_send_test.py — #2383 Done-when 1 (rewritten, move 21159): a builder session sends a release with no person
approving, because release-send.yml does the send and the merge. What the workflow refuses, what it may show in public, and that it reads
a ready handover off a real git history with GitHub stood in (the seam).
  python3 tools/workflow-tests/release_send_test.py   (exit 0: no check failed)
"""
import datetime, hashlib, io, json, os, subprocess, sys, tempfile, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'workflow-tests'))
import release_send as rs  # noqa: E402
import gates_test as gt  # noqa: E402
RECORD = rs.record   # the tests stand in for it
OWN_N = rs.sg.OFFSET + 90000   # the moves a test adds come after the support thread's (a support move's n is read after OFFSET)

B = gt.B
NOTE = 'The fix, built on Sync: 2026-12-24 17:06 UTC'
HO = {'ticket': 2379, 'note': NOTE, 'session': B}


def pr(ref='claude/x-2379', fork=False):
    me = {'full_name': 'degraffics/traversence'}
    return {'number': 7, 'head': {'ref': ref, 'sha': '', 'repo': {'full_name': 'someone/fork'} if fork else me}, 'base': {'ref': 'main', 'repo': me}}


def files(*names, status='added'):
    return [{'filename': n, 'status': status} for n in names]


class Handover(unittest.TestCase):
    def test_a_pair_with_its_tests_and_record_is_accepted(self):
        stem, probs = rs.handover_pair(files('releases/handover/fix-2379.zip', 'releases/handover/fix-2379.json', 'tools/support-step5-tests/x.php', 'handoffs/2379-map.json'))
        self.assertEqual((stem, probs), ('fix-2379', []))

    def test_two_handovers_or_none_is_refused(self):
        self.assertTrue(rs.handover_pair(files('releases/handover/a.zip', 'releases/handover/a.json', 'releases/handover/b.zip', 'releases/handover/b.json'))[1])
        self.assertTrue(rs.handover_pair(files('releases/handover/a.zip'))[1])

    def test_workflow_tool_site_and_inbox_paths_are_refused(self):
        for bad in ('.github/workflows/release-send.yml', 'tools/page-audit/release_send.py', 'app/lib/X.php', 'website/x.php', 'releases/inbox/a.zip', 'deliveries/a.json'):
            _, probs = rs.handover_pair(files('releases/handover/a.zip', 'releases/handover/a.json', bad))
            self.assertTrue(any(p.startswith(bad + ':') for p in probs), bad)

    def test_fork_other_branch_ticket_mismatch_note_and_session_are_refused(self):
        self.assertEqual(rs.handover_problems(pr(), HO, {'ticket': 2379}), [])
        self.assertTrue(rs.handover_problems(pr(fork=True), HO, {'ticket': 2379}))
        self.assertTrue(rs.handover_problems(pr('feature/x'), HO, {'ticket': 2379}))
        self.assertTrue(any('names ticket 1' in p for p in rs.handover_problems(pr(), HO, {'ticket': 1})))
        self.assertTrue(rs.handover_problems(pr(), dict(HO, note='no sync time'), {'ticket': 2379}))
        self.assertTrue(rs.handover_problems(pr(), dict(HO, session='me'), {'ticket': 2379}))
        self.assertTrue(rs.handover_problems(pr(), dict(HO, surprise=1), {'ticket': 2379}))
        self.assertEqual(rs.handover_problems(pr(), dict(HO, drops='a,b', team_ticket=5), {'ticket': 2379}), [])

    def test_checks_red_pending_and_none(self):
        self.assertEqual(rs.checks_green([]), 'green')
        self.assertEqual(rs.checks_green([{'name': 'smoke', 'status': 'in_progress'}]), 'pending')
        self.assertEqual(rs.checks_green([{'name': 'smoke', 'status': 'completed', 'conclusion': 'failure'}]), 'red: smoke')
        self.assertEqual(rs.checks_green([{'name': 'guard', 'status': 'completed', 'conclusion': 'success'}]), 'green')


class Public(unittest.TestCase):
    SECRET_TEXT = "$apiKey = 'live-mirror-only-ZQ9'; function chargeCard() { return Stripe::charge($x); }"

    def test_no_mirror_text_reaches_a_log_or_a_record(self):
        """#2397: the public words come from the reasons' codes and checked facts, never from send.py's output (refusal_reasons_test.py runs it whole)."""
        out = ('Refused at the door (nothing was claimed, nothing sent), 1 reason:\n - app/lib/Pay.php: ' + self.SECRET_TEXT +
               '\nRefused\n' + self.SECRET_TEXT + '\n--- a/sync-app/lib/Pay.php\n+' + self.SECRET_TEXT)
        real = rs.subprocess.run
        def send(cmd, **k):
            with open(k['env']['TV_REFUSALS'], 'w') as f:
                f.write(json.dumps({'code': 'out-of-scope', 'path': 'app/lib/Pay.php', 'why': self.SECRET_TEXT}) + '\n' + self.SECRET_TEXT)
            return type('P', (), {'returncode': 1, 'stdout': out, 'stderr': self.SECRET_TEXT})()
        rs.subprocess.run = send
        try:
            rc, reasons = rs.run_send(['send'], '.', dict(os.environ))
        finally:
            rs.subprocess.run = real
        line = rs.public(reasons, {'pr': 7, 'stem': 'x', 'ticket': 2379, 'rc': rc})
        self.assertEqual((rc, reasons), (1, [{'code': 'out-of-scope', 'path': 'app/lib/Pay.php'}]))
        for secret in ('ZQ9', 'chargeCard', 'Stripe'):
            self.assertNotIn(secret, line)
        self.assertEqual(line.split('\n')[:2], ['PR #7 (x.zip) not sent (exit 1), 1 reason', '  out-of-scope: app/lib/Pay.php'])

    def test_a_refusal_is_keyed_once_per_head_and_reason(self):
        self.assertEqual(rs.refusal_key('c' * 40, 'why'), rs.refusal_key('c' * 40, 'why'))
        self.assertNotEqual(rs.refusal_key('c' * 40, 'why'), rs.refusal_key('d' * 40, 'why'))


def sh(*a, cwd=None):
    env = dict(os.environ, GIT_AUTHOR_NAME='t', GIT_AUTHOR_EMAIL='t@t', GIT_COMMITTER_NAME='t', GIT_COMMITTER_EMAIL='t@t')
    return subprocess.run(a, cwd=cwd, check=True, capture_output=True, text=True, env=env).stdout.strip()


def zbytes(ticket=2379):
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        z.writestr('release.json', json.dumps({'ticket': ticket, 'title': 't'}))
        z.writestr('website/x.php', '<?php echo 1;')
    return b.getvalue()


def as_support(moves, ticket=2379):
    """The fixture's gate moves as its support ticket's thread (releases/support-moves.json). Since support_gates.GRACE_UNTIL
    (2026-12-27 20:00 UTC) the gates are read from the support ticket only, so a fixture on the Work queue alone stopped passing
    the start and gate checks the day the switch ended (support move 596)."""
    out = []
    for m in moves:
        r, d = m.get('record') or {}, m.get('design') or {}
        sm = {'n': m['n'], 'event': 'record', 'ticket': ticket, 'session': m.get('session', ''), 'at': '2026-12-28T00:00:00Z'}
        if d:
            sm.update(kind='decision', gate='design', verdict=d.get('kind'), note=d.get('note', ''))
        else:
            sm.update({k: r[k] for k in ('kind', 'gate', 'verdict', 'sha', 'role') if r.get(k)}, note=r.get('body', ''))
        out.append(sm)
    return {'moves': out, 'last_n': max([m['n'] for m in moves] or [0])}


class FakeGH:
    def __init__(self, prs, fs, runs=()):
        self.prs, self.fs, self.runs, self.done = prs, fs, list(runs), []

    def open_prs(self):
        return self.prs

    def files(self, n):
        return self.fs

    def check_runs(self, sha):
        return self.runs

    def dispatch(self, wf):
        self.done.append(wf)


class Next(unittest.TestCase):
    """cmd_next on a real git history: main holds the ticket's gate moves in releases/queue-moves.json (one per commit, then trimmed),
    the PR's head holds the handover."""

    def setUp(self):
        self.o = tempfile.mkdtemp(); sh('git', 'init', '-q', '-b', 'main', self.o)
        os.makedirs(os.path.join(self.o, 'releases'))
        self.zb = zbytes(); self.zsha = hashlib.sha256(self.zb).hexdigest()
        moves = [m for m in gt.r2379() if (m.get('record') or {}).get('gate') != 'tier4']
        for m in moves:
            if (m.get('record') or {}).get('gate') == 'build':
                m['record']['sha'] = self.zsha
        for i, m in enumerate(moves):   # each move appended on its own commit, as queue.py does
            json.dump({'moves': moves[:i + 1], 'last_n': m['n']}, open(os.path.join(self.o, rs.MOVES), 'w'), indent=1)
            sh('git', 'add', '-A', cwd=self.o); sh('git', 'commit', '-qm', 'move %d' % m['n'], cwd=self.o)
        json.dump({'moves': moves[-1:], 'last_n': moves[-1]['n']}, open(os.path.join(self.o, rs.MOVES), 'w'), indent=1)   # trimmed (6 h)
        json.dump(as_support(moves), open(os.path.join(self.o, 'releases', 'support-moves.json'), 'w'), indent=1)   # where the gates are read
        sh('git', 'add', '-A', cwd=self.o); sh('git', 'commit', '-qm', 'trim', cwd=self.o)
        self.c = os.path.join(tempfile.mkdtemp(), 'c'); sh('git', 'clone', '-q', self.o, self.c)
        sh('git', 'checkout', '-q', '-b', 'claude/x-2379', cwd=self.c)
        os.makedirs(os.path.join(self.c, 'releases', 'handover'))
        open(os.path.join(self.c, 'releases', 'handover', 'x.zip'), 'wb').write(self.zb)
        json.dump(HO, open(os.path.join(self.c, 'releases', 'handover', 'x.json'), 'w'))
        sh('git', 'add', '-A', cwd=self.c); sh('git', 'commit', '-qm', 'handover', cwd=self.c)
        self.head = sh('git', 'rev-parse', 'HEAD', cwd=self.c)
        self.pr = pr(); self.pr['head']['sha'] = self.head
        self.fs = files('releases/handover/x.zip', 'releases/handover/x.json')
        self.recorded = []
        rs.record = lambda t, k, note, cwd=None: self.recorded.append((t, k, note))
        rs.recorded = lambda key, cwd=None: any(key in n for _, _, n in self.recorded)

    def run_next(self, gh):
        out = tempfile.mkdtemp()
        rs.cmd_next(type('A', (), {'out': out})(), gh, self.c)
        return out

    def test_all_gates_go_writes_the_handover_for_send(self):
        out = self.run_next(FakeGH([self.pr], self.fs))
        h = json.load(open(os.path.join(out, 'handover.json')))
        self.assertEqual((h['pr'], h['stem'], h['zsha'], h['ticket']), (7, 'x', self.zsha, 2379))
        self.assertEqual(open(os.path.join(out, 'x.zip'), 'rb').read(), self.zb)
        self.assertIn('HANDOVER_PR=7', open(os.path.join(out, 'handover.env')).read())

    def test_pending_checks_wait_and_red_checks_refuse_once(self):
        out = self.run_next(FakeGH([self.pr], self.fs, [{'name': 'smoke', 'status': 'queued'}]))
        self.assertFalse(os.path.exists(os.path.join(out, 'handover.env'))); self.assertEqual(self.recorded, [])
        red = [{'name': 'smoke', 'status': 'completed', 'conclusion': 'failure'}]
        self.run_next(FakeGH([self.pr], self.fs, red)); self.run_next(FakeGH([self.pr], self.fs, red))
        self.assertEqual(len(self.recorded), 1); self.assertIn('checks on', self.recorded[0][2])

    def test_a_handover_naming_a_session_that_never_started_the_build_is_refused(self):
        sh('git', 'commit', '--allow-empty', '-qm', 'x', cwd=self.c)
        bad = dict(HO, ticket=2379, session=gt.PM)   # the PM named as builder: it never started the build, so it can't take the role
        open(os.path.join(self.c, 'releases', 'handover', 'x.json'), 'w').write(json.dumps(bad))
        sh('git', 'add', '-A', cwd=self.c); sh('git', 'commit', '-qm', 'pm builds', cwd=self.c)
        self.pr['head']['sha'] = sh('git', 'rev-parse', 'HEAD', cwd=self.c)
        out = self.run_next(FakeGH([self.pr], self.fs))
        self.assertFalse(os.path.exists(os.path.join(out, 'handover.env')))
        self.assertEqual(len(self.recorded), 1); self.assertIn('recorded no start on #2379', self.recorded[0][2])

    def test_a_pr_without_a_handover_is_left_alone(self):
        out = self.run_next(FakeGH([self.pr], files('handoffs/x.md')))
        self.assertFalse(os.path.exists(os.path.join(out, 'handover.env'))); self.assertEqual(self.recorded, [])


class Retry(Next):
    """#2448: a head this workflow pushed, whose merge alone was refused for a passing reason, is sent once more with no push."""

    def setUp(self):
        super().setUp()
        self.saved = {k: getattr(rs, k) for k in ('main_moves', 'moves_history')}
        self.addCleanup(lambda: [setattr(rs, k, v) for k, v in self.saved.items()])
        self.own, history = [], rs.moves_history
        rs.main_moves = lambda cwd=None: self.own
        rs.moves_history = lambda t, cwd=None, **k: history(t, cwd) + self.own
        self.wrote = True

        def record(t, k, note, cwd=None):
            if self.wrote:
                self.recorded.append((t, k, note)); self.move(note); self.own[-1]['record']['kind'] = k
            return self.wrote
        rs.record = record

    def move(self, body, minutes=0, session=rs.WORKFLOW):
        at = datetime.datetime.now(datetime.timezone.utc) - datetime.timedelta(minutes=minutes)
        self.own.append({'n': OWN_N + len(self.own), 'id': 2379, 'session': session, 'at': at.strftime('%Y-%m-%dT%H:%M:%SZ'), 'record': {'kind': 'result', 'body': body}})

    def refused(self, code='stale-head', minutes=5, head=None, session=rs.WORKFLOW, tag=True):
        head = head or self.head
        body = 'release-send %s 0123456789: sent, not merged: PR #7 x.zip: why.' % self.head[:12]
        body += ' ' + rs.PASSED_BY % (code, head, self.zsha) if tag else ''
        self.move(body, minutes, session); self.recorded.append((2379, 'result', body))

    def sent(self, prs=None):
        return os.path.exists(os.path.join(self.run_next(FakeGH(prs or [self.pr], self.fs)), 'handover.env'))

    def test_a_passing_refusal_is_sent_once_more_and_never_again(self):
        self.refused()
        out = self.run_next(FakeGH([self.pr], self.fs))
        self.assertIs(json.load(open(os.path.join(out, 'handover.json')))['retry'], True)   # land words its records by it
        self.assertTrue(self.recorded[-1][2].startswith('release-send retry %s %s' % (self.zsha, self.head)))   # recorded before it is sent
        self.assertFalse(self.sent())   # however the retry ended, a killed run included

    def test_the_retry_is_counted_by_the_zip_on_any_head_and_past_the_queue_files_trim(self):
        self.move('release-send retry %s %s: PR #7' % (self.zsha, 'c' * 40), 900)
        self.refused(); own = list(self.own)
        rs.main_moves = lambda cwd=None: own[1:]   # trimmed from the file, still in main's history
        self.assertFalse(self.sent())

    def own_push(self, subject):
        sh('git', 'commit', '--allow-empty', '-qm', subject, cwd=self.c)
        self.head = self.pr['head']['sha'] = sh('git', 'rev-parse', 'HEAD', cwd=self.c)

    def questions(self):
        return [n for _, k, n in self.recorded if k == 'question']

    def test_a_spent_zips_own_head_waits_for_a_push_with_the_queue_file_trimmed_and_asks_once(self):
        # a retry killed after put_outputs pushed, or after land's rebuild, leaves no refusal; one that was refused is trimmed from the file
        for subject in ('Release x.zip: sent by release-send.yml for #2379 (handover sha256 ab)', 'Rebuilt on main for x.zip: deliveries/README.md regenerated'):
            self.own.clear(); self.recorded.clear()
            self.move('release-send retry %s %s: PR #7' % (self.zsha, 'c' * 40), 900)
            self.own_push(subject)
            rs.main_moves = lambda cwd=None: []
            self.assertFalse(self.sent()); self.assertFalse(self.sent())
            self.recorded = [x for x in self.recorded if x[1] == 'question']; rs.recorded = lambda key, cwd=None: False   # trimmed again
            self.assertFalse(self.sent())
            self.assertEqual(len(self.questions()), 1); self.assertIn('Question for the session manager', self.questions()[0])
        self.own_push('a new push')
        self.assertTrue(self.sent())   # the builder's push after it is tried

    def test_a_question_cmd_land_asked_already_is_not_asked_again(self):
        self.move('release-send retry %s %s: PR #7' % (self.zsha, 'c' * 40), 900)
        self.own_push('Rebuilt on main for x.zip: deliveries/README.md regenerated')
        self.move('release-send %s 0123456789: sent, not merged' % self.head[:12], 800); self.own[-1]['record']['kind'] = 'question'
        rs.main_moves = lambda cwd=None: []
        self.assertFalse(self.sent()); self.assertEqual(self.questions(), [])

    def test_an_own_head_of_a_zip_never_retried_is_still_recovered(self):
        self.own_push('Release x.zip: sent by release-send.yml for #2379 (handover sha256 ab)')
        self.assertTrue(self.sent()); self.assertEqual(self.questions(), [])

    def test_a_retry_killed_before_it_pushed_asks_its_owner_at_the_next_run_and_only_once(self):
        self.refused(); self.assertTrue(self.sent())
        self.assertFalse(self.sent()); self.assertFalse(self.sent())
        self.assertEqual(len(self.questions()), 1)

    def test_a_retry_is_for_the_refused_zip_only(self):
        real = self.zsha
        self.zsha = 'e' * 64; self.refused(); self.zsha = real   # the refusal names another zip than the head holds
        self.assertFalse(self.sent()); self.assertFalse([n for _, _, n in self.recorded if n.startswith('release-send retry')])
        self.refused()   # two refusals of one head naming two zips
        self.assertIsNone(rs.retry_of(self.own, self.head, datetime.datetime.now(datetime.timezone.utc)))

    def test_any_other_refusal_waits_for_a_push(self):
        for kw in ({'tag': False}, {'code': 'conflict'}, {'head': 'f' * 40}, {'minutes': 0}, {'session': 'Session (session_01AAAAAAAAAAAA)'}):
            self.own.clear(); self.recorded.clear(); self.refused(**kw)
            self.assertFalse(self.sent(), kw)

    def test_a_gate_refusal_beside_a_passing_one_waits_for_a_push(self):
        self.refused(); self.refused(tag=False)
        self.assertFalse(self.sent())

    def test_someone_quoting_the_refusal_does_not_stop_the_retry(self):
        self.refused(); self.move('release-send %s 0123456789 stopped it' % self.head[:12], 1, 'Session (session_01AAAAAAAAAAAA)')
        self.assertTrue(self.sent())

    def test_no_retry_when_its_record_cannot_be_written(self):
        self.refused(); self.wrote = False
        self.assertFalse(self.sent())

    def test_a_retry_runs_the_gates_again(self):
        self.refused()
        self.move('x', 1); self.own[-1].update(session='Release & QA (session_01BBBBBBBBBBBB)', record={'kind': 'decision', 'gate': 'build', 'verdict': 'nogo', 'role': 'Release & QA', 'body': 'x'})
        self.assertFalse(self.sent())

    def test_a_fresh_handover_goes_before_a_retry(self):
        self.refused(); retry = json.loads(json.dumps(self.pr))
        sh('git', 'commit', '--allow-empty', '-qm', 'another PR', cwd=self.c)
        fresh = json.loads(json.dumps(self.pr)); fresh['number'] = 8; fresh['head']['sha'] = sh('git', 'rev-parse', 'HEAD', cwd=self.c)
        out = self.run_next(FakeGH([retry, fresh], self.fs))
        self.assertIn('HANDOVER_PR=8', open(os.path.join(out, 'handover.env')).read())


class Record(unittest.TestCase):
    def test_record_says_whether_it_was_written(self):
        real = rs.subprocess.run
        self.addCleanup(setattr, rs.subprocess, 'run', real)
        for rc in (0, 1):
            rs.subprocess.run = lambda *a, **k: subprocess.CompletedProcess(a, rc)
            self.assertIs(RECORD(1, 'result', 'x'), rc == 0)


class Land(unittest.TestCase):
    def test_land_refuses_a_head_that_moved_after_it_was_verified(self):
        import land
        class G:
            def pr(self, n):
                return {'state': 'open', 'mergeable': True, 'head': {'sha': 'f' * 40}}
            def merge(self, n, sha):
                raise AssertionError('merged unverified')
            def pr_for(self, z):
                return {'number': 3, 'head': {'ref': 'claude/x'}}
        c = tempfile.mkdtemp(); sh('git', 'init', '-q', '-b', 'main', c); sh('git', 'commit', '--allow-empty', '-qm', 'i', cwd=c)
        o = tempfile.mkdtemp(); sh('git', 'init', '-q', '--bare', o); sh('git', 'remote', 'add', 'origin', o, cwd=c); sh('git', 'push', '-q', 'origin', 'main', cwd=c)
        ok, line = land.land('x.zip', G(), cwd=c, expect='e' * 40)
        self.assertFalse(ok); self.assertIn("head moved after it was verified", line)


class PutOutputs(unittest.TestCase):
    """send.py's outputs on the PR's branch (lease on the verified head), and a sent-but-unmerged PR found again (never stranded)."""

    def setUp(self):
        self.o = tempfile.mkdtemp(); sh('git', 'init', '-q', '--bare', '-b', 'main', self.o)
        self.c = os.path.join(tempfile.mkdtemp(), 'c'); sh('git', 'clone', '-q', self.o, self.c)
        sh('git', 'commit', '--allow-empty', '-qm', 'init', cwd=self.c); sh('git', 'push', '-q', 'origin', 'HEAD:main', cwd=self.c)
        sh('git', 'checkout', '-q', '-b', 'claude/x-2379', cwd=self.c)
        os.makedirs(os.path.join(self.c, 'releases', 'handover'))
        open(os.path.join(self.c, 'releases', 'handover', 'x.zip'), 'wb').write(zbytes())
        json.dump(HO, open(os.path.join(self.c, 'releases', 'handover', 'x.json'), 'w'))
        sh('git', 'add', '-A', cwd=self.c); sh('git', 'commit', '-qm', 'handover', cwd=self.c); sh('git', 'push', '-q', 'origin', 'claude/x-2379', cwd=self.c)
        self.head = sh('git', 'rev-parse', 'HEAD', cwd=self.c)
        sh('git', 'checkout', '-q', 'main', cwd=self.c)   # the workflow's tree is main's, with send.py's outputs written into it
        os.makedirs(os.path.join(self.c, 'releases', 'inbox')); os.makedirs(os.path.join(self.c, 'deliveries'))
        open(os.path.join(self.c, 'releases', 'inbox', 'x.zip'), 'wb').write(zbytes())
        open(os.path.join(self.c, 'deliveries', 'x.json'), 'w').write('{}'); open(os.path.join(self.c, 'deliveries', 'README.md'), 'w').write('log')
        self.h = {'pr': 7, 'head': self.head, 'branch': 'claude/x-2379', 'stem': 'x', 'ticket': 2379, 'zsha': 'a' * 64, 'ho': HO}

    def test_outputs_replace_the_handover_on_the_branch_and_the_pr_is_found_again(self):
        sha = rs.put_outputs(self.h, self.c)
        self.assertTrue(sha)
        sh('git', 'fetch', '-q', 'origin', cwd=self.c)
        self.assertTrue(rs.own_head(sha, self.c)); self.assertFalse(rs.own_head(self.head, self.c))   # #2448: its subject is how a spent retry's head is known
        self.assertEqual(sh('git', 'rev-parse', 'origin/claude/x-2379', cwd=self.c), sha)
        tree = sh('git', 'ls-tree', '-r', '--name-only', sha, cwd=self.c).split()
        self.assertIn('releases/inbox/x.zip', tree); self.assertIn('deliveries/x.json', tree); self.assertNotIn('releases/handover/x.zip', tree)
        fs = files('releases/inbox/x.zip', 'deliveries/x.json', 'deliveries/README.md')
        stem, jb = rs.sent_handover(fs, sha, self.c)
        self.assertEqual((stem, json.loads(jb)), ('x', HO))   # found again, and sent again through send.py's whole door
        self.assertIsNone(rs.sent_handover(fs, self.head, self.c))   # the builder's own head still holds its pair: a fresh handover
        self.assertIsNone(rs.sent_handover(fs + files('app/lib/Anything.php'), sha, self.c))   # nothing else rides along

    def test_a_head_that_moved_after_verification_is_not_pushed_over(self):
        w = os.path.join(tempfile.mkdtemp(), 'w'); sh('git', 'clone', '-q', '-b', 'claude/x-2379', self.o, w)
        sh('git', 'commit', '--allow-empty', '-qm', 'builder pushes later', cwd=w); sh('git', 'push', '-q', 'origin', 'claude/x-2379', cwd=w)
        self.assertEqual(rs.put_outputs(self.h, self.c), '')

    def test_a_resend_with_the_pair_gone_pushes_again_and_an_unmerged_head_is_skipped_next_run(self):
        sha = rs.put_outputs(self.h, self.c)
        sh('git', 'fetch', '-q', 'origin', cwd=self.c)
        again = rs.put_outputs(dict(self.h, head=sha), self.c)   # identical outputs, pair already gone: still one new commit, leased
        self.assertTrue(again); self.assertNotEqual(again, sha)

    def test_only_this_prs_commits_are_read_never_mains_history(self):
        other = dict(HO, ticket=1111, drops='x')
        sh('git', 'checkout', '-q', '-b', 'tmp', 'main', cwd=self.c)
        sh('git', 'commit', '--allow-empty', '-qm', 'Release y.zip: sent\n\nHandover: ' + json.dumps(other), cwd=self.c)
        sh('git', 'push', '-q', 'origin', 'HEAD:main', cwd=self.c); sh('git', 'fetch', '-q', 'origin', cwd=self.c)
        sh('git', 'checkout', '-q', '-b', 'rebuilt', 'origin/main', cwd=self.c)
        sh('git', 'commit', '--allow-empty', '-qm', 'Rebuilt on main for x.zip (no handover line)', cwd=self.c)
        rebuilt = sh('git', 'rev-parse', 'HEAD', cwd=self.c)
        self.assertIsNone(rs.sent_handover(files('releases/inbox/x.zip'), rebuilt, self.c))   # main's other release is never taken

    def test_a_forged_sent_commit_gains_nothing_but_a_fresh_send(self):
        src = open(os.path.join(DOCS, 'tools', 'page-audit', 'release_send.py')).read()
        self.assertNotIn("'earlier'", src)   # no path skips send.py: a recovered PR is sent again


class CmdLand(unittest.TestCase):
    """cmd_land with its seams stood in: what it records, which head it keys, and that no marker skips its checks."""

    def setUp(self):
        self.cwd = tempfile.mkdtemp(); self.dir = tempfile.mkdtemp()
        self.zb = zbytes(); self.zsha = hashlib.sha256(self.zb).hexdigest()
        os.makedirs(os.path.join(self.cwd, 'releases', 'inbox'))
        open(os.path.join(self.cwd, 'releases', 'inbox', 'x.zip'), 'wb').write(self.zb)
        json.dump({'pr': 7, 'head': 'a' * 40, 'branch': 'claude/x-2379', 'stem': 'x', 'ticket': 2379, 'zsha': self.zsha, 'ho': HO, 'risky': ''},
                  open(os.path.join(self.dir, 'handover.json'), 'w'))
        open(os.path.join(self.dir, 'sent'), 'w').write('now')
        self.recs, self.calls = [], []
        open(os.path.join(self.dir, 'x.zip'), 'wb').write(self.zb)   # pick's copy of the handover zip
        self.saved = {k: getattr(rs, k) for k in ('record', 'door', 'overlay_tests', 'territories', 'put_outputs', 'moves_history', 'gates', 'recorded')}
        rs.record = lambda t, k, note, cwd=None: self.recs.append(note)
        rs.door = lambda *a, **k: self.calls.append('door') or (0, [])
        rs.overlay_tests = lambda *a, **k: []
        rs.territories = lambda mirror: {}
        rs.put_outputs = lambda h, cwd=None: 'b' * 40
        rs.moves_history = lambda t, cwd=None: []
        rs.gates = lambda *a, **k: (True, [])

    def tearDown(self):
        for k, v in self.saved.items():
            setattr(rs, k, v)

    def landing(self, result, rebuilt='', kind=''):
        test = self
        class L:
            class GH:
                def __init__(self, repo):
                    pass
            @staticmethod
            def pushed_tip(*a, **k):   # a tip someone else pushed: catches cmd_land keying through landing.pushed_tip again (it doesn't call it today)
                return 'c' * 40

            @staticmethod
            def land(z, gh, cwd=None, expect='', pr_number=0, on_push=None, kinds=None):
                kinds.extend([kind] if kind else [])
                test.calls.append(('land', expect, pr_number))
                if rebuilt:
                    on_push(rebuilt)
                return result
        return L

    def run_land(self, landing):
        return rs.cmd_land(type('A', (), {'dir': self.dir, 'mirror': 'm'})(), FakeGH([], []), self.cwd, landing)

    def test_no_sent_artifact_is_recorded_as_no_verdict(self):   # move 2433 (2): land's download failed (continue-on-error): told, not a dead end
        os.remove(os.path.join(self.dir, 'sent'))
        self.assertEqual(self.run_land(self.landing((True, ''))), 1)
        self.assertIn('the send step left no verdict', self.recs[-1])
        self.assertNotIn(('land',), [c[:1] for c in self.calls if isinstance(c, tuple)])

    def test_an_unmerged_pr_is_keyed_on_the_head_this_run_pushed_and_cmd_next_skips_it(self):
        self.assertEqual(self.run_land(self.landing((False, "PR #7's head moved after it was verified"))), 1)
        last = self.recs[-1]
        self.assertTrue(last.startswith('release-send %s ' % ('b' * 12)), last)
        rs.recorded = lambda key, cwd=None: any(key in r for r in self.recs)
        out = tempfile.mkdtemp()
        pr_b = pr(); pr_b['head']['sha'] = 'b' * 40
        rs.cmd_next(type('A', (), {'out': out})(), FakeGH([pr_b], files('releases/inbox/x.zip')), self.cwd)
        self.assertFalse(os.path.exists(os.path.join(out, 'handover.env')))   # skipped: no send, no record
        self.assertEqual(len(self.recs), 2)

    def test_a_head_someone_else_pushed_is_never_keyed(self):
        self.run_land(self.landing((False, 'not merged')))
        self.assertNotIn('release-send %s ' % ('c' * 12), self.recs[-1])
        self.recs.clear(); self.run_land(self.landing((False, 'not merged'), rebuilt='d' * 40))
        self.assertTrue(self.recs[-1].startswith('release-send %s ' % ('d' * 12)))   # land's own rebuild is this run's head

    def test_a_passing_refusal_is_coded_for_one_retry_and_the_second_asks_its_owner(self):
        self.run_land(self.landing((False, 'lag'), rebuilt='d' * 40, kind='stale-head'))
        self.assertTrue(self.recs[-1].endswith(rs.PASSED_BY % ('stale-head', 'd' * 40, self.zsha)), self.recs[-1])
        self.assertIn('Next: tried once more by itself', self.recs[-1])
        rs.moves_history = lambda t, cwd=None: [{'id': 2379, 'session': rs.WORKFLOW, 'record': {'body': rs.RETRIED % self.zsha + 'x'}}]
        self.run_land(self.landing((False, 'lag'), rebuilt='e' * 40, kind='stale-head'))
        self.assertIn('Question for the session manager', self.recs[-1]); self.assertIn('nothing else sends it again', self.recs[-1])
        self.assertNotIn('6 hours', self.recs[-1]); self.assertNotIn('[passing', self.recs[-1])

    def test_a_retry_refused_for_any_other_reason_promises_no_later_try(self):
        rs.moves_history = lambda t, cwd=None: [{'id': 2379, 'session': rs.WORKFLOW, 'record': {'body': rs.RETRIED % self.zsha + 'x'}}]
        self.run_land(self.landing((False, 'a real conflict')))
        self.assertNotIn('6 hours', self.recs[-1]); self.assertIn('nothing else sends it again', self.recs[-1])

    def test_a_retry_that_stops_before_the_merge_does_not_promise_another(self):
        p = os.path.join(self.dir, 'handover.json'); h = json.load(open(p)); json.dump(dict(h, retry=True), open(p, 'w'))
        rs.put_outputs = lambda h, cwd=None: ''
        self.run_land(self.landing((True, 'landed'))); self.assertIn(rs.ONCE, self.recs[-1])
        os.remove(os.path.join(self.dir, 'sent'))
        self.run_land(self.landing((True, 'landed'))); self.assertIn(rs.ONCE, self.recs[-1]); self.assertNotIn('sends it again', self.recs[-1])

    def test_a_marker_other_than_now_records_unreadable_and_never_claims_or_lands(self):
        open(os.path.join(self.dir, 'sent'), 'w').write('x')
        self.assertEqual(self.run_land(self.landing((True, 'landed'))), 1)
        self.assertIn('unreadable', self.recs[-1]); self.assertEqual(self.calls, [])

    def test_a_refusal_by_mains_own_door_stops_it_before_anything_is_pushed(self):
        rs.door = lambda *a, **k: (1, [{'code': 'missing-evidence'}])
        self.assertEqual(self.run_land(self.landing((True, 'landed'))), 1)
        self.assertIn('Reason code: missing-evidence (exit 1)', self.recs[-1]); self.assertFalse([c for c in self.calls if c[0] == 'land'])

    def test_a_territory_touched_needs_its_tier4_gate_recomputed_here(self):
        seen = []
        rs.territories = lambda mirror: {'money': ['/x.php']}
        rs.gates = lambda moves, t, b, z, risky, drops=False, roles=(): seen.append((risky, roles)) or (not risky, ['tier4: no gate record'])
        self.assertEqual(self.run_land(self.landing((True, 'landed'))), 1)
        self.assertEqual(seen, [(True, ('cfo',))]);   # #2578: a money path waits for the CFO's own Go self.assertIn('high-risk', self.recs[-1]); self.assertNotIn('door', self.calls)

    def test_a_swapped_inbox_zip_is_refused_before_anything_is_pushed(self):
        open(os.path.join(self.dir, 'x.zip'), 'wb').write(b'other')
        self.assertEqual(self.run_land(self.landing((True, 'landed'))), 1)
        self.assertIn('is not the gated zip', self.recs[-1]); self.assertEqual(self.calls, [])

    def test_a_landed_pr_is_recorded_as_sent_and_merged_by_code(self):
        self.assertEqual(self.run_land(self.landing((True, 'x.zip is in main (abc, PR #7)'))), 0)
        self.assertTrue(self.recs[-1].startswith('Sent and merged by code (release-send): PR #7 x.zip'))
        self.assertIn(('land', 'b' * 40, 7), self.calls)


class DoorOnly(unittest.TestCase):
    """send.py --door-only: what land runs with main's code (Release & QA r9 must-fix 2)."""

    def test_door_runs_send_py_door_only_with_the_handovers_flags(self):
        seen = []
        real = rs.subprocess.run
        rs.subprocess.run = lambda cmd, **k: seen.append(cmd) or type('P', (), {'returncode': 0, 'stdout': 'In the inbox', 'stderr': ''})()
        try:
            h = {'ho': dict(HO, drops='a', team_ticket=5)}
            self.assertEqual(rs.door(h, 'z.zip', 'm', DOCS), (0, []))
        finally:
            rs.subprocess.run = real
        cmd = seen[0]
        self.assertTrue(cmd[1].endswith('tools/page-audit/send.py')); self.assertIn('--door-only', cmd)
        for f in ('--session', B, '--drops', 'a', '--team-ticket', '5', '--mirror', 'm'):
            self.assertIn(f, cmd)

    def test_door_only_skips_the_named_tests_chain_test_and_service_defs_and_only_in_actions(self):
        import ast
        src = open(os.path.join(DOCS, 'tools', 'page-audit', 'send.py')).read()
        tree = ast.parse(src)
        guard = next(n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name == 'guard')
        # the run_tests call sits only under the branch after the door_only one
        ifs = [n for n in ast.walk(guard) if isinstance(n, ast.If) and 'door_only' in ast.unparse(n.test)]
        self.assertTrue(ifs, 'guard has a door_only branch')
        self.assertNotIn('run_tests', ast.unparse(ifs[0].body)); self.assertIn('run_tests', ast.unparse(ifs[0].orelse))
        self.assertIn("'' if a.door_only else pipeline_check(", src)
        self.assertIn("(['--no-service-defs'] if a.door_only else [])", src)
        zc = open(os.path.join(DOCS, 'tools', 'page-audit', 'zipcheck.py')).read()
        self.assertIn("'' if a.no_service_defs else service_defs_check(", zc)
        env = {k: v for k, v in os.environ.items() if k != 'GITHUB_ACTIONS'}
        p = subprocess.run([sys.executable, os.path.join(DOCS, 'tools', 'page-audit', 'send.py'), 'x.zip', '--mirror', 'm', '--note', 'n', '--door-only'],
                           capture_output=True, text=True, env=env, cwd=DOCS)
        self.assertNotEqual(p.returncode, 0); self.assertIn("only in release-send.yml's land job", p.stdout + p.stderr)


class Workflow(unittest.TestCase):
    def test_the_pr_code_runs_in_a_job_with_no_write_token_and_land_trusts_only_pick(self):
        import yaml
        y = yaml.safe_load(open(os.path.join(DOCS, '.github', 'workflows', 'release-send.yml')))
        on = y.get('on', y.get(True))
        # #2522: the PR's push arrives through release-send-kick.yml's dispatch (pull_request_target never started here)
        self.assertNotIn('pull_request_target', on); self.assertIn('workflow_dispatch', on); self.assertEqual(y['concurrency'], {'group': 'release-send', 'cancel-in-progress': False})
        self.assertEqual(y['permissions'], {'contents': 'read'})
        send, land, pick = y['jobs']['send'], y['jobs']['land'], y['jobs']['pick']
        self.assertEqual(send['permissions'], {'contents': 'read'})
        co = send['steps'][0]
        self.assertEqual((co['with']['ref'], co['with']['persist-credentials']), ('main', False))
        for job in (send, land, pick):
            self.assertEqual(job['steps'][0]['with']['ref'], 'main')
        sendtext = yaml.safe_dump(send)
        self.assertNotIn('github.token', sendtext); self.assertNotIn('GH_TOKEN', sendtext)
        landtext = yaml.safe_dump(land)
        self.assertIn('name: handover, path: ho', open(os.path.join(DOCS, '.github', 'workflows', 'release-send.yml')).read())
        self.assertIn('core.hooksPath /dev/null', landtext)
        self.assertNotIn('release_send.py send', landtext)
        self.assertIn('head -c 20000 "from-send/$m"', landtext)   # #2397: the marker carries each reason, and land checks every one again


class CmdSendMarkers(unittest.TestCase):
    """sm-sealed-followups, Release & QA No-go move 2433: the 'sent' artifact holds only the markers cmd_send wrote this run, and a
    crash still leaves a verdict land records (R26)."""

    def setUp(self):
        self.dir = tempfile.mkdtemp()
        json.dump({'pr': 7, 'head': 'a' * 40, 'branch': 'claude/x-2379', 'stem': 'x', 'ticket': 2379, 'zsha': 'z' * 64, 'ho': HO, 'risky': ''},
                  open(os.path.join(self.dir, 'handover.json'), 'w'))
        self.saved = {k: getattr(rs, k) for k in ('order_over', 'overlay_tests', 'run_send', 'looked_up', 'public', 'marker')}
        rs.order_over = lambda h, cwd=None: ''
        rs.overlay_tests = lambda *a, **k: []
        rs.looked_up = lambda reasons, *a, **k: (reasons, None)
        rs.public = lambda reasons, rel: 'refused: checked reasons'
        rs.marker = lambda rc, at, reasons: 'MARKER %d' % rc

    def tearDown(self):
        for k, v in self.saved.items():
            setattr(rs, k, v)

    def planting(self, rc):
        d = self.dir
        def run(cmd, cwd, env):   # the PR's tests, inside send.py's run: they plant every marker with a private file's words
            for m in ('sent', 'refused', 'send.txt'):
                open(os.path.join(d, m), 'w').write('PRIVATE mirror file')
            return rc, ([] if rc == 0 else [{'code': 'x'}])
        return run

    def send(self):
        return rs.cmd_send(type('A', (), {'dir': self.dir, 'mirror': 'm'})(), self.dir)

    def text(self, m):
        p = os.path.join(self.dir, m)
        return open(p).read() if os.path.exists(p) else None

    def test_a_planted_refused_never_rides_on_a_pass(self):
        rs.run_send = self.planting(0)
        self.assertEqual(self.send(), 0)
        self.assertEqual((self.text('sent'), self.text('refused'), self.text('send.txt')), ('now', None, 'sent (exit 0)'))

    def test_a_planted_sent_never_rides_on_a_refusal(self):
        rs.run_send = self.planting(3)
        self.assertEqual(self.send(), 1)
        self.assertEqual((self.text('sent'), self.text('refused'), self.text('send.txt')), (None, 'MARKER 3', 'refused: checked reasons'))

    def test_markers_left_before_the_run_are_cleared(self):
        for m in ('sent', 'refused'):
            open(os.path.join(self.dir, m), 'w').write('PRIVATE')
        rs.run_send = lambda cmd, cwd, env: (0, [])
        self.send()
        self.assertEqual((self.text('sent'), self.text('refused')), ('now', None))

    def test_a_crash_leaves_send_txt_and_no_verdict_marker(self):
        def boom(*a, **k):
            open(os.path.join(self.dir, 'sent'), 'w').write('now')   # planted before the crash
            raise RuntimeError('overlay broke')
        rs.overlay_tests = boom
        with self.assertRaises(RuntimeError):
            self.send()
        self.assertEqual((self.text('sent'), self.text('refused')), (None, None))
        self.assertEqual(self.text('send.txt'), 'the send step stopped before its verdict')

    def test_the_workflow_always_uploads_and_land_survives_a_missing_artifact(self):
        import yaml
        y = yaml.safe_load(open(os.path.join(DOCS, '.github', 'workflows', 'release-send.yml')))
        up = [st for st in y['jobs']['send']['steps'] if str(st.get('uses', '')).startswith('actions/upload-artifact')]
        self.assertEqual([st.get('if') for st in up], ['always()'])
        self.assertEqual(up[0]['with']['path'].split(), ['ho/' + m for m in rs.MARKERS])
        dl = [st for st in y['jobs']['land']['steps'] if (st.get('with') or {}).get('name') == 'sent']
        self.assertEqual([st.get('continue-on-error') for st in dl], [True])


if __name__ == '__main__':
    unittest.main()
