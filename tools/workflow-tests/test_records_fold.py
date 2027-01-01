#!/usr/bin/env python3
"""tools/workflow-tests/test_records_fold.py — support key sm-records-off-main (move 2666; handoffs/sm-records-off-main.md, option C).

The sessions' records (support_move.py, queue.py, checkout.py) go as request files on the `records` branch, and records_fold.py
(records-fold.yml, as github-actions) lands each on main: in order, n taken on main, one commit per move with its trailer, the
session's moment kept, the marker alongside, safe twice, a fold-time refusal recorded on its ticket. With the switch off, and in
Actions, a record still goes straight to main. Run against a bare repository standing in for GitHub.
  python3 tools/workflow-tests/test_records_fold.py   (exit 0: no check failed)
"""
import json, os, shutil, subprocess, sys, tempfile, time, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'session-hooks'))
import records  # noqa: E402

S1, S2 = 'session_01RECORDSaaaaaaaaaaaaaaa', 'session_01RECORDSbbbbbbbbbbbbbbb'
KEY = 'sm-records-test'


def sh(*a, cwd=None, env=None, check=True):
    r = subprocess.run(list(a), cwd=cwd, env=env, capture_output=True, text=True)
    if check and r.returncode != 0:
        raise AssertionError('%s: %s %s' % (' '.join(a[:4]), r.stdout, r.stderr))
    return r


def put(path, obj):
    with open(path, 'w') as f:
        json.dump(obj, f)


def clean_env(**kw):
    e = {k: v for k, v in os.environ.items() if k not in ('GITHUB_ACTIONS', 'CLAUDE_CODE_REMOTE_SESSION_ID', 'CHECKOUT_SESSION', 'QUEUE_AS',
                                                           'TV_RECORDS_FOLD', 'TV_FOLD_HEAD', 'TV_RECORD_AT', 'CHECKOUT_LOCAL', 'FOLD_PUSH_TOKEN')}
    e.update({k: v for k, v in kw.items() if v is not None})
    return e


class Fold(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='records-fold-test-')
        self.bare = os.path.join(self.tmp, 'remote.git')
        sh('git', 'init', '-q', '--bare', '-b', 'main', self.bare)
        seed = os.path.join(self.tmp, 'seed')
        os.makedirs(os.path.join(seed, 'releases'))
        shutil.copytree(os.path.join(DOCS, 'tools', 'page-audit'), os.path.join(seed, 'tools', 'page-audit'),
                        ignore=shutil.ignore_patterns('__pycache__', '*.zip'))
        put(os.path.join(seed, 'releases', 'support-moves.json'), {'moves': []})
        put(os.path.join(seed, 'releases', 'rules.json'), {'session_hooks': {'records_fold': False}})
        for a in (['init', '-q', '-b', 'main'], ['add', '-A'], ['-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-qm', 'seed'],
                  ['push', '-q', self.bare, 'main']):
            sh('git', *a, cwd=seed)
        self.s = self.clone('session')
        self.f = self.clone('fold')

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def clone(self, name):
        d = os.path.join(self.tmp, name)
        sh('git', 'clone', '-q', self.bare, d)
        sh('git', '-C', d, 'config', 'user.name', name)
        sh('git', '-C', d, 'config', 'user.email', name + '@t')
        return d

    def record(self, session, note, wait='0', fold_on='1', kind='decision', extra=(), popen=False, actions=None):
        args = [sys.executable, os.path.join(self.s, 'tools', 'page-audit', 'support_move.py'), 'record', kind, '--key', KEY,
                '--role', 'Builder' if kind == 'start' else 'CTO', '--note', note] + list(extra)
        if kind == 'start':
            args += ['--context', '10']
        env = clean_env(CLAUDE_CODE_REMOTE_SESSION_ID=session, TV_RECORDS_FOLD=fold_on, TV_RECORDS_WAIT=wait, GITHUB_ACTIONS=actions)
        if popen:
            return subprocess.Popen(args, cwd=self.s, env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        return subprocess.run(args, cwd=self.s, env=env, capture_output=True, text=True)

    def fold(self):
        r = sh(sys.executable, os.path.join(self.f, 'tools', 'page-audit', 'records_fold.py'), '--docs', self.f, cwd=self.f, env=clean_env())
        return int(r.stdout.strip().split()[-1])

    def main_moves(self):
        sh('git', '-C', self.f, 'fetch', '-q', 'origin', 'main')
        return json.loads(sh('git', '-C', self.f, 'show', 'origin/main:releases/support-moves.json').stdout)['moves']

    def main_log(self):
        return sh('git', '-C', self.f, 'log', '--format=%s|%b', 'origin/main').stdout

    def test_mode(self):
        self.assertEqual(records.mode(self.s, {'TV_FOLD_HEAD': 'refs/fold/head', 'GITHUB_ACTIONS': 'true'}), 'fold')
        self.assertEqual(records.mode(self.s, {'GITHUB_ACTIONS': 'true', 'TV_RECORDS_FOLD': '1'}), 'main')   # Actions: always main
        self.assertEqual(records.mode(self.s, {}), 'main')                                                     # the switch is off
        self.assertEqual(records.mode(self.s, {'TV_RECORDS_FOLD': '1'}), 'records')
        put(os.path.join(self.s, 'releases', 'rules.json'), {'session_hooks': {'records_fold': True}})
        sh('git', '-C', self.s, 'commit', '-qam', 'on'); sh('git', '-C', self.s, 'push', '-q', 'origin', 'main')
        sh('git', '-C', self.s, 'fetch', '-q', 'origin', 'main')
        self.assertEqual(records.mode(self.s, {}), 'records')                                                  # read on origin/main
        self.assertEqual(records.mode(self.s, {'TV_RECORDS_FOLD': '0'}), 'main')

    def test_switch_off_and_actions_push_to_main(self):
        r = self.record(S1, 'straight to main', fold_on=None)
        self.assertEqual(r.returncode, 0, r.stderr); self.assertIn('move 1', r.stdout)
        r = self.record(S1, 'from Actions', fold_on='1', actions='true')
        self.assertEqual(r.returncode, 0, r.stderr); self.assertIn('move 2', r.stdout)
        self.assertEqual([m['note'] for m in self.main_moves()], ['straight to main', 'from Actions'])
        self.assertNotIn('records', sh('git', 'ls-remote', '--heads', self.bare).stdout)   # no request was made

    def test_request_waits_for_the_fold(self):
        p = self.record(S1, 'the proving request', wait='60', popen=True)
        time.sleep(1.0)
        for _ in range(40):   # the request reaches the records branch, then the fold lands it
            if 'records' in sh('git', 'ls-remote', '--heads', self.bare).stdout:
                break
            time.sleep(0.5)
        self.assertEqual(self.fold(), 1)
        out, err = p.communicate(timeout=90)
        self.assertEqual(p.returncode, 0, err)
        self.assertIn('move 1', out)   # the real n, read back from the marker
        m = self.main_moves()
        self.assertEqual([(x['n'], x['note'], x['session']) for x in m], [(1, 'the proving request', S1)])
        self.assertEqual(self.main_moves()[0]['role'], 'CTO')

    def test_order_n_moment_trailer_marker_and_twice(self):
        r1 = self.record(S1, 'first'); time.sleep(1.1)
        r2 = self.record(S2, 'second')
        for r in (r1, r2):
            self.assertEqual(r.returncode, 0, r.stderr); self.assertIn('queued ', r.stdout)
        # main moved meanwhile (Actions or the site): the fold still takes n on main's copy
        self.assertIn('move 1', self.record(S1, 'an Actions move', actions='true').stdout)
        tip = sh('git', '-C', self.f, 'ls-remote', 'origin', 'refs/heads/records').stdout.split()[0]
        self.assertEqual(self.fold(), 2)
        m = self.main_moves()
        self.assertEqual([(x['n'], x['note']) for x in m], [(1, 'an Actions move'), (2, 'first'), (3, 'second')])
        mk = records.marker(self.f)
        self.assertEqual(mk['last'], tip)
        self.assertEqual([e['session'] for e in mk['folded']], [S1, S2])
        self.assertEqual([e['results'] for e in mk['folded']], [[2], [3]])
        for e, x in zip(mk['folded'], m[1:]):
            self.assertEqual(x['at'], e['at'])   # the session's moment, not the fold's
        log = sh('git', '-C', self.f, 'log', '--format=%H %s', 'origin/main', '-3').stdout.splitlines()
        self.assertTrue(all('Support move: decision record' in l for l in log[:2]), log)   # one commit per move, the message kept
        body = sh('git', '-C', self.f, 'log', '-1', '--format=%B', 'origin/main').stdout
        self.assertIn('Records-Request: %s#1' % mk['folded'][1]['id'], body)
        files = sh('git', '-C', self.f, 'show', '--name-only', '--format=', 'origin/main').stdout.split()
        self.assertEqual(sorted(files), ['releases/records-folded.json', 'releases/support-moves.json'])   # the marker rides along
        head = sh('git', '-C', self.f, 'rev-parse', 'origin/main').stdout.strip()
        self.assertEqual(self.fold(), 0)   # safe twice
        sh('git', '-C', self.f, 'fetch', '-q', 'origin', 'main')
        self.assertEqual(sh('git', '-C', self.f, 'rev-parse', 'origin/main').stdout.strip(), head)

    def test_dry_run_refuses_at_once(self):
        r = self.record(S1, '')   # no note: support_move refuses in the dry run, before any request
        self.assertNotEqual(r.returncode, 0)
        self.assertIn('refused', r.stderr)
        self.assertNotIn('records', sh('git', 'ls-remote', '--heads', self.bare).stdout)

    def push_raw(self, req):
        records.push_request(req, self.s)   # a request as any writer could push it, valid or not

    def test_refused_at_fold_is_recorded_on_its_ticket(self):
        base = {'session': S1, 'at': '2027-01-01T10:00:00Z', 'env': {'CLAUDE_CODE_REMOTE_SESSION_ID': S1}, 'msg': 'x'}
        self.push_raw(dict(base, id='20270101T100000Z-aaaaaa', tool='tools/page-audit/support_move.py',
                           argv=['record', 'decision', '--key', KEY, '--role', 'CTO', '--note', '']))
        self.push_raw(dict(base, id='20270101T100001Z-bbbbbb', tool='tools/page-audit/send.py', argv=['x']))
        self.assertEqual(self.fold(), 2)
        mk = records.marker(self.f)
        self.assertEqual([bool(e.get('refused')) for e in mk['folded']], [True, True])
        self.assertIn('is not one of', mk['folded'][1]['refused'])
        m = self.main_moves()
        self.assertEqual([x['role'] for x in m], ['Records fold', 'Records fold'])
        self.assertTrue(all(x.get('key') == KEY for x in m[:1]))
        self.assertEqual(m[1]['key'], 'sm-records-off-main')   # no ticket named: the fold's own ticket
        self.assertIn('20270101T100000Z-aaaaaa', m[0]['note'])

    def test_schema(self):
        sp = records.schema_problem
        self.assertEqual(sp('tools/page-audit/support_move.py', ['record', 'decision', '--key', 'k', '--note=x', '--role', 'CTO']), '')
        self.assertEqual(sp('tools/page-audit/support_move.py', ['record', 'void', '--move', '3', '--reason', 'r']), '')
        self.assertEqual(sp('tools/page-audit/queue.py', ['record', '12', 'start', '--note', 'n', '--take']), '')
        self.assertEqual(sp('tools/page-audit/checkout.py', ['claim', 'app/a.php', 'app/b.php', '--change', '--why', 'w', '--mirror', '/m']), '')
        self.assertIn('not one of', sp('tools/page-audit/send.py', []))
        self.assertIn('command', sp('tools/page-audit/support_move.py', ['find', '--key', 'k']))          # read-only: not folded
        self.assertIn('command', sp('tools/page-audit/checkout.py', ['release-live', '--push', 'a', 'b']))  # Actions' own
        self.assertIn('command', sp('tools/page-audit/queue.py', ['batch', '/etc/passwd']))   # reads a runner file (R&Q, move 3287)
        # sm-queue-switch-fold (move 3423): switch is folded, but only as switch 1126 front-off|front-on, with only --as
        self.assertEqual(sp('tools/page-audit/queue.py', ['switch', '1126', 'front-off']), '')
        self.assertEqual(sp('tools/page-audit/queue.py', ['switch', '#1126', 'front-on', '--as', 'CEO (%s)' % S1]), '')
        self.assertIn('word', sp('tools/page-audit/queue.py', ['switch', '1126', 'open']))     # retired (#2035): wrote proving-set.json
        self.assertIn('word', sp('tools/page-audit/queue.py', ['switch', '1126', 'undo']))
        self.assertIn('word', sp('tools/page-audit/queue.py', ['switch', '12', 'front-off']))
        self.assertIn('exactly', sp('tools/page-audit/queue.py', ['switch', '1126']))
        self.assertIn('word', sp('tools/page-audit/queue.py', ['switch', '1126', 'front-off', 'x']))
        self.assertIn('--note', sp('tools/page-audit/queue.py', ['switch', '1126', 'front-off', '--note', 'n']))
        self.assertIn('--local', sp('tools/page-audit/support_move.py', ['record', 'decision', '--local']))
        self.assertIn('--exec', sp('tools/page-audit/queue.py', ['record', '1', '--exec', 'x']))
        self.assertIn('no value', sp('tools/page-audit/support_move.py', ['record', 'decision', '--note']))
        self.assertIn('at most', sp('tools/page-audit/support_move.py', ['record', 'decision', 'extra']))
        self.assertIn('short flag', sp('tools/page-audit/queue.py', ['record', '1', '-x']))

    def switch(self, act, fold_on='1', actions=None):
        return subprocess.run([sys.executable, os.path.join(self.s, 'tools', 'page-audit', 'queue.py'), 'switch', '1126', act],
                              cwd=self.s, capture_output=True, text=True,
                              env=clean_env(CLAUDE_CODE_REMOTE_SESSION_ID=S1, TV_RECORDS_FOLD=fold_on, TV_RECORDS_WAIT='0', GITHUB_ACTIONS=actions))

    def queue_moves(self):
        sh('git', '-C', self.f, 'fetch', '-q', 'origin', 'main')
        r = sh('git', '-C', self.f, 'show', 'origin/main:releases/queue-moves.json', check=False)
        return json.loads(r.stdout)['moves'] if r.returncode == 0 else []

    def test_switch_goes_through_the_fold(self):
        # sm-queue-switch-fold (move 3423): with the fold on, a session's switch is a request, never a push to main
        main0 = sh('git', 'ls-remote', self.bare, 'refs/heads/main').stdout.split()[0]
        r = self.switch('front-off')
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn('queued ', r.stdout)
        self.assertEqual(sh('git', 'ls-remote', self.bare, 'refs/heads/main').stdout.split()[0], main0)   # main untouched by the session
        self.assertEqual(self.fold(), 1)
        m = self.queue_moves()
        self.assertEqual([(x['id'], x['flow_switch'], x['session']) for x in m], [(1126, 'front-off', 'Session (%s)' % S1)])
        files = sh('git', '-C', self.f, 'show', '--name-only', '--format=', 'origin/main').stdout.split()
        self.assertEqual(sorted(files), ['releases/queue-moves.json', 'releases/records-folded.json'])   # no proving-set.json
        self.assertIn('Queue: Session (%s) switch 1126 front-off' % S1, self.main_log())               # the message kept
        r = self.switch('open')   # retired: refused at once, nothing queued
        self.assertNotEqual(r.returncode, 0)
        self.assertIn('retired', r.stderr)

    def test_switch_off_and_actions_still_straight_to_main(self):
        for fold_on, actions in ((None, None), ('1', 'true')):
            r = self.switch('front-on', fold_on=fold_on, actions=actions)
            self.assertEqual(r.returncode, 0, r.stderr)
            self.assertIn('on main', r.stdout)
        self.assertEqual([x['flow_switch'] for x in self.queue_moves()], ['front-on', 'front-on'])
        self.assertNotIn('records', sh('git', 'ls-remote', '--heads', self.bare).stdout)

    def test_session_refuses_a_command_off_the_schema(self):
        tool = os.path.join(self.s, 'tools', 'page-audit', 'checkout.py')
        with self.assertRaises(SystemExit) as e:   # Actions' own command, from a session: refused before any request is made
            records.new_request(self.s, 'm', argv=[tool, 'release-live', '--push', 'a', 'b'])
        self.assertIn("can't record through the fold", str(e.exception))
        req = records.new_request(self.s, 'm', argv=[tool, 'renew'], env={'CLAUDE_CODE_REMOTE_SESSION_ID': S1})
        self.assertEqual((req['tool'], req['argv'], req['session']), ('tools/page-audit/checkout.py', ['renew'], S1))

    def test_mirror_is_the_folds_own(self):
        base = {'session': S1, 'at': '2027-01-01T10:00:00Z', 'env': {'CLAUDE_CODE_REMOTE_SESSION_ID': S1}, 'msg': 'x',
                'tool': 'tools/page-audit/checkout.py'}
        self.push_raw(dict(base, id='20270101T100000Z-cccccc', argv=['claim', 'app/lib/X.php', '--add', '--why', 'w', '--mirror', '/home/s/m']))
        import records_fold
        sh('git', '-C', self.f, 'fetch', '-q', 'origin', '+refs/heads/records:refs/remotes/origin/records')
        self.assertTrue(records_fold.needs_mirror(self.f))
        os.environ.pop('FOLD_MIRROR', None)
        self.assertIn('live mirror', records_fold.problem(dict(base, id='20270101T100000Z-cccccc', argv=['claim', 'a', '--mirror', '/m'])))
        os.environ['FOLD_MIRROR'] = self.tmp
        try:
            self.assertEqual(records_fold.argv_here(['claim', 'a', '--mirror', '/m', '--mirror=/n']),
                             ['claim', 'a', '--mirror', self.tmp, '--mirror=' + self.tmp])
        finally:
            os.environ.pop('FOLD_MIRROR', None)

    def test_path_limit_refuses_and_the_batch_goes_on(self):
        # main's code misbehaving: a record whose note says TOUCH-OTHER also writes README.md (the CTO's No-go, move 3278)
        ck = os.path.join(self.s, 'tools', 'page-audit', 'checkout.py')
        with open(ck) as f:
            src = f.read()
        old = "        return res, {REL: json.dumps(d, indent=1) + '\\n'}\n"
        self.assertIn(old, src)
        src = src.replace(old, "        extra = {'README.md': 'x\\n'} if 'TOUCH-OTHER' in json.dumps(d) else {}\n"
                               "        return res, dict({REL: json.dumps(d, indent=1) + '\\n'}, **extra)\n")
        with open(ck, 'w') as f:
            f.write(src)
        sh('git', '-C', self.s, 'commit', '-qam', 'misbehave'); sh('git', '-C', self.s, 'push', '-q', 'origin', 'main')
        sh('git', '-C', self.f, 'pull', '-q', 'origin', 'main')
        for note in ('before', 'TOUCH-OTHER', 'after'):
            self.assertIn('queued', self.record(S1, note).stdout)
            time.sleep(1.1)
        self.assertEqual(self.fold(), 3)
        m = self.main_moves()
        self.assertEqual([x['note'] for x in m[:1] + m[2:]], ['before', 'after'])
        self.assertEqual(m[1]['role'], 'Records fold')   # the refusal, on its ticket
        self.assertIn('the fold lands only', m[1]['note'])
        self.assertEqual(m[1]['key'], KEY)
        self.assertNotIn('TOUCH-OTHER', json.dumps([x for x in m if x['role'] != 'Records fold']))
        self.assertNotEqual(sh('git', '-C', self.f, 'show', 'origin/main:README.md', check=False).returncode, 0)   # nothing else landed
        names = sh('git', '-C', self.f, 'log', '--format=', '--name-only', 'origin/main~3..origin/main').stdout.split()
        self.assertTrue(set(names) <= set(records.LANDS), names)
        self.assertTrue(records.marker(self.f)['folded'][1].get('refused'))

    def test_off_paths_catches_any_other_commit(self):
        import records_fold
        sh('git', '-C', self.f, 'update-ref', records_fold.HEAD, 'origin/main')
        base = sh('git', '-C', self.f, 'rev-parse', 'origin/main').stdout.strip()
        tree = records.tree_with(base, {'tools/page-audit/x.py': 'x', 'releases/queue-moves.json': '{}'}, self.f)
        c = sh('git', '-C', self.f, 'commit-tree', tree, '-p', base, '-m', 'x').stdout.strip()
        sh('git', '-C', self.f, 'update-ref', records_fold.HEAD, c)
        self.assertEqual(records_fold.off_paths(self.f, base), ['tools/page-audit/x.py'])

    def test_record_at_only_in_a_fold(self):
        os.environ['TV_RECORD_AT'] = '2020-01-01T00:00:00Z'
        try:
            self.assertNotEqual(records.now().year, 2020)   # R&Q move 3287: a session can't set its own moment
            os.environ['TV_FOLD_HEAD'] = 'refs/fold/head'
            self.assertEqual(records.now().year, 2020)
        finally:
            os.environ.pop('TV_RECORD_AT', None); os.environ.pop('TV_FOLD_HEAD', None)

    def test_stop_hook_counts_a_pending_request(self):
        r = self.record(S1, 'pending')
        self.assertIn('queued', r.stdout)
        got = records.pending_for(self.s, S1)
        self.assertEqual(len(got), 1)
        self.assertLess(abs(got[0] - time.time()), 120)
        self.assertEqual(records.pending_for(self.s, S2), [])
        import align
        self.assertTrue(align.pending_since(self.s, S1, time.time() - 60))
        self.assertFalse(align.pending_since(self.s, S1, time.time() + 600))


    def test_request_dispatches_the_fold_on_main(self):
        """The proving request (moves 3374, 3386): a push to records starts nothing, so the tool dispatches records-fold.yml on main."""
        calls = []

        class R:
            def __init__(self, rc, err=''):
                self.returncode, self.stdout, self.stderr = rc, '', err

        self.assertTrue(records.dispatch(self.s, repo='o/r', run=lambda cmd, **kw: calls.append(cmd) or R(0)))
        self.assertEqual(calls, [['gh', 'api', '-X', 'POST', 'repos/o/r/actions/workflows/records-fold.yml/dispatches', '-f', 'ref=main']])
        self.assertFalse(records.dispatch(self.s, repo='o/r', run=lambda cmd, **kw: R(1, 'HTTP 403')))   # a warning, never an exit

        def boom(cmd, **kw):
            raise OSError('no gh')
        self.assertFalse(records.dispatch(self.s, repo='o/r', run=boom))
        self.assertFalse(records.dispatch(self.s, run=lambda cmd, **kw: calls.append(cmd) or R(0)))   # origin here is not GitHub
        self.assertEqual(len(calls), 1)
        for url, want in (('https://github.com/degraffics/traversence', 'degraffics/traversence'),
                          ('git@github.com:degraffics/traversence.git', 'degraffics/traversence'),
                          ('http://local_proxy@127.0.0.1:1234/git/degraffics/traversence', 'degraffics/traversence'),
                          (self.bare, '')):
            sh('git', '-C', self.s, 'remote', 'set-url', 'origin', url)
            self.assertEqual(records.github_repo(self.s), want, url)
        sh('git', '-C', self.s, 'remote', 'set-url', 'origin', self.bare)
        # request(): one dispatch, right after the request is pushed, and only then
        order, saved = [], (records.push_request, records.dispatch, records.wait, dict(records._state))
        try:
            records._state.update({'id': None, 'k': 0})
            records.push_request = lambda req, docs: order.append('push')
            records.dispatch = lambda docs: order.append('dispatch')
            records.wait = lambda rid, k, docs: (order.append('wait') or (True, {'n': 7}))
            sh('git', '-C', self.s, 'fetch', '-q', 'origin', 'main')
            build = lambda base: ({'n': 7}, {'releases/support-moves.json': '{"moves": [7]}\n'})
            argv0 = os.path.join(self.s, 'tools', 'page-audit', 'support_move.py')
            old_argv, sys.argv = sys.argv, [argv0, 'record', 'action', '--key', KEY, '--note', 'x']
            try:
                self.assertEqual(records.request(build, 'msg', self.s), {'n': 7})
                self.assertEqual(records.request(build, 'msg', self.s), {'n': 7})   # a second move of the same command
            finally:
                sys.argv = old_argv
            self.assertEqual(order, ['push', 'dispatch', 'wait', 'wait'])
        finally:
            records.push_request, records.dispatch, records.wait = saved[:3]
            records._state.clear(); records._state.update(saved[3])

    def test_workflow_has_no_push_trigger(self):
        """A push to records could never start the fold (the workflow isn't in the branch's tree), so main's copy is dispatched."""
        wf = open(os.path.join(DOCS, '.github', 'workflows', 'records-fold.yml')).read()
        on = wf.split('\non:\n', 1)[1].split('\npermissions:', 1)[0]
        self.assertIn('workflow_dispatch:', on)
        self.assertNotIn('push:', on)

if __name__ == '__main__':
    unittest.main(verbosity=1)
