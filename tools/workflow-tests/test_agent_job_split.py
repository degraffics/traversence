#!/usr/bin/env python3
"""tools/workflow-tests/test_agent_job_split.py — support key sm-agent-job-split (move 3493; the CTO's Go, move 3609), release 1.

An agent job holds contents: read only and writes its records as requests (records.py's 'out' way, TV_RECORDS_OUT); a pusher job of our
code folds them into main (records_fold.py --from-dir): each checked against records.SCHEMA and the job's --allow list, rerun with main's
code, one commit per move. Checks:
  (1) the workflows: every job that runs claude-code-action holds contents: read only (release 2's two landers excepted, a list that
      only shrinks), keeps no credential, gives the action the read-only token, sets TV_RECORDS_OUT, pushes nothing and hands off to a
      pusher job of the same workflow that runs no agent and folds with an allow list;
  (2) in 'out' the agent job pushes nothing: main is unchanged, one request is written, a refusal in the dry run writes none;
  (3) a malformed, off-schema, off-allowlist or misnamed request is refused by the pusher, recorded on its ticket, and nothing else lands;
  (4) each command these jobs use lands the same move through the request as it does straight to main today (all but the moment and n:
      the same n here, as both start from the same main), in order, and folding twice lands nothing more.
  (5) release 2 (the landers): pm-task's task and pm-run's deliver are agent jobs like the rest; their landers (our code, GITHUB_TOKEN)
      push only claude/* and pm-task-* branches, refuse a bundle that moves main or any other ref, never push to main, and hand a release
      over on a claude/ PR (releases/handover/<stem>.zip and .json); plan-out's plan-pool write is bounded (the CTO, move 3609).
Run against bare repositories standing in for GitHub:  python3 tools/workflow-tests/test_agent_job_split.py
"""
import glob, json, os, shutil, subprocess, sys, tempfile, unittest
import yaml

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
WFS = os.path.join(DOCS, '.github', 'workflows')
# release 2 (the landers: pm-task's task and pm-run's deliver, with the bundle transport for land.py and the CTO's condition in move 3609)
RELEASE_2 = set()   # release 2 is built: no agent job writes (the list only shrank)
OUT = '/tmp/tv-records-out'
ACTION_TOKEN = '${{ github.token }}'


def sh(*a, cwd=None, env=None, check=True):
    r = subprocess.run(list(a), cwd=cwd, env=env, capture_output=True, text=True)
    if check and r.returncode != 0:
        raise AssertionError('%s: %s %s' % (' '.join(a[:4]), r.stdout, r.stderr))
    return r


def workflows():
    for f in sorted(glob.glob(os.path.join(WFS, '*.yml'))):
        with open(f) as fh:
            yield os.path.basename(f), yaml.safe_load(fh)


def agent_steps(job):
    return [s for s in job.get('steps') or [] if 'anthropics/claude-code-action' in str(s.get('uses', ''))]


class Workflows(unittest.TestCase):
    def test_agent_jobs_hold_read_only(self):
        found = set()
        for name, d in workflows():
            jobs = d.get('jobs') or {}
            for j, job in jobs.items():
                if not agent_steps(job) or (name, j) == ('claude.yml', 'claude'):
                    continue
                found.add((name, j))
                if (name, j) in RELEASE_2:
                    continue
                w = '%s %s' % (name, j)
                self.assertEqual(job.get('permissions'), {'contents': 'read'}, w + ': contents read, nothing else (no id-token, actions, pull-requests)')
                self.assertNotIn('environment', job, w + ': never the records-writer environment')
                txt = yaml.safe_dump(job)
                for bad in ('main-writer', 'RECORDS_WRITER', 'git push', 'GH_TOKEN', '--commit', '--push'):
                    self.assertNotIn(bad, txt, '%s: %s in an agent job' % (w, bad))
                self.assertEqual((job.get('env') or {}).get('TV_RECORDS_OUT'), OUT, w + ': its records go out as requests')
                for s in job.get('steps') or []:
                    if 'actions/checkout' in str(s.get('uses', '')):
                        self.assertIs((s.get('with') or {}).get('persist-credentials'), False, w + ': a checkout keeps no credential')
                for s in agent_steps(job):
                    self.assertEqual((s.get('with') or {}).get('github_token'), ACTION_TOKEN, w + ': the action gets the read-only token')
                hand = [s for s in job['steps'] if s.get('uses') == './.github/actions/agent-handoff']
                self.assertEqual(len(hand), 1, w + ': one hand-off')
                self.assertEqual(str(hand[0].get('if')), 'always()', w + ': handed off even when the agent failed')
                art = hand[0]['with']['name']
                lands = [(k, x) for k, x in jobs.items() for s in x.get('steps') or []
                         if s.get('uses') == './.github/actions/agent-land' and s['with']['name'] == art]
                self.assertEqual(len(lands), 1, w + ': one pusher job folds its hand-off')
                k, x = lands[0]
                self.assertFalse(agent_steps(x), '%s: its pusher %s runs no agent' % (w, k))
                needs = x.get('needs') if isinstance(x.get('needs'), list) else [x.get('needs')]
                self.assertIn(j, needs, '%s: its pusher %s runs after it' % (w, k))
                allow = [s for s in x['steps'] if s.get('uses') == './.github/actions/agent-land'][0]['with']['allow']
                allow = (d.get('env') or {}).get('ALLOW', '') if allow == '${{ env.ALLOW }}' else allow
                self.assertTrue(allow and 'support_move.py:*' not in allow and 'queue.py:*' not in allow and 'checkout.py' not in allow
                                and 'support_move.py:record' not in allow, '%s: an allow list (%r)' % (k, allow))
                land = [s for s in x['steps'] if s.get('uses') == './.github/actions/agent-land'][0]['with']
                if allow != 'none:none':
                    self.assertTrue(str(land.get('bind', '')).startswith('${{ steps.'), '%s: its own identity, bound (R&Q, move 3693)' % k)
        self.assertEqual({k for k in found if k in RELEASE_2}, RELEASE_2, 'release 2 names only jobs that still run an agent')
        self.assertGreaterEqual(len(found - RELEASE_2), 4, 'support-task task, pm-run triage and review, pm-run-plan plan')

    def test_release_2_is_the_only_writing_agent_left(self):
        left = {(n, j) for n, d in workflows() for j, job in (d.get('jobs') or {}).items()
                if agent_steps(job) and (n, j) != ('claude.yml', 'claude') and ((job.get('permissions') or {}).get('contents') == 'write')}
        self.assertEqual(left, RELEASE_2)

    def test_ordered_groups_run_whole(self):
        d = yaml.safe_load(open(os.path.join(WFS, 'pm-run.yml')).read())
        plan = d['jobs']['plan']
        self.assertEqual(plan.get('uses'), './.github/workflows/pm-run-plan.yml')
        self.assertEqual(plan['strategy']['max-parallel'], 1, 'one plan group (its three jobs) at a time, as before')
        self.assertEqual(plan.get('secrets'), 'inherit')
        p = yaml.safe_load(open(os.path.join(WFS, 'pm-run-plan.yml')).read())
        self.assertIn('workflow_call', p.get('on', p.get(True)))
        self.assertEqual(p['jobs']['plan']['needs'], 'plan-start')
        self.assertEqual(p['jobs']['plan-land']['needs'], ['plan-start', 'plan'])
        deliver = d['jobs']['deliver']   # release 2: one deliver group's four jobs at a time, as the one job was
        self.assertEqual(deliver.get('uses'), './.github/workflows/pm-run-deliver.yml')
        self.assertEqual(deliver['strategy']['max-parallel'], 1)
        self.assertEqual(deliver.get('secrets'), 'inherit')
        g = yaml.safe_load(open(os.path.join(WFS, 'pm-run-deliver.yml')).read())
        self.assertIn('workflow_call', g.get('on', g.get(True)))
        self.assertEqual(g['jobs']['deliver']['needs'], 'deliver-start')
        self.assertEqual(g['jobs']['deliver-land']['needs'], ['deliver-start', 'deliver'])
        self.assertEqual(g['jobs']['deliver-report']['needs'], ['deliver-start', 'deliver', 'deliver-land'])

    def test_the_landers_write_no_main(self):
        # the CTO's condition (move 3609): the lander of our code pushes the agent's branches and the handover with GITHUB_TOKEN only
        for wf, j, agent in (('pm-task.yml', 'land', 'task'), ('pm-run-deliver.yml', 'deliver-land', 'deliver')):
            d = yaml.safe_load(open(os.path.join(WFS, wf)).read())
            job = d['jobs'][j]
            txt = yaml.safe_dump(job)
            self.assertFalse(agent_steps(job), wf + ': the lander runs no agent')
            self.assertEqual(job['permissions'], {'contents': 'write', 'pull-requests': 'write'}, wf)
            self.assertNotIn('environment', job, wf + ': never the records-writer environment')
            for bad in ('main-writer', 'RECORDS_WRITER', 'git push', 'land.py --from-call', 'records_fold', './.github/actions/agent-land'):
                self.assertNotIn(bad, txt, '%s %s: %s' % (wf, j, bad))
            self.assertIn('tools/pm-task/handoff_land.py', txt)
            needs = job['needs'] if isinstance(job['needs'], list) else [job['needs']]
            self.assertIn(agent, needs)
            # the agent job hands its work over as data, and never names land.py (it lands nothing)
            a = yaml.safe_dump(d['jobs'][agent])
            self.assertIn('git bundle create', a)
            self.assertNotIn('land.py', a)
        self.assertNotIn('land.py --from-call', open(os.path.join(WFS, 'pm-run.yml')).read())


def clean_env(**kw):
    e = {k: v for k, v in os.environ.items() if not k.startswith(('GITHUB_', 'TV_', 'QUEUE_', 'CHECKOUT_', 'FOLD_')) and k not in ('AS', 'PM_AS', 'CLAUDE_CODE_REMOTE_SESSION_ID')}
    e.update({k: v for k, v in kw.items() if v is not None})
    return e


class Pusher(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='agent-split-test-')
        seed = os.path.join(self.tmp, 'seed')
        os.makedirs(os.path.join(seed, 'releases'))
        shutil.copytree(os.path.join(DOCS, 'tools', 'page-audit'), os.path.join(seed, 'tools', 'page-audit'),
                        ignore=shutil.ignore_patterns('__pycache__', '*.zip'))
        for f, body in (('support-moves.json', {'moves': []}), ('queue-moves.json', {'moves': []}), ('checkouts.json', {'claims': []}),
                        ('rules.json', {'session_hooks': {'records_fold': False}})):
            with open(os.path.join(seed, 'releases', f), 'w') as fh:
                json.dump(body, fh)
        for a in (['init', '-q', '-b', 'main'], ['add', '-A'], ['-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-qm', 'seed']):
            sh('git', *a, cwd=seed)
        self.seed = seed
        self.out = os.path.join(self.tmp, 'out')

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def repo(self, name):
        bare = os.path.join(self.tmp, name + '.git')
        sh('git', 'init', '-q', '--bare', '-b', 'main', bare)
        sh('git', 'push', '-q', bare, 'main', cwd=self.seed)
        d = os.path.join(self.tmp, name)
        sh('git', 'clone', '-q', bare, d)
        sh('git', '-C', d, 'config', 'user.name', name)
        sh('git', '-C', d, 'config', 'user.email', name + '@t')
        return bare, d

    def run_tool(self, d, argv, out=None, **env):
        base = dict(GITHUB_ACTIONS='true', GITHUB_WORKFLOW='PM run', GITHUB_RUN_ID='4242', QUEUE_AS='Project Manager (pm-run 4242)')
        base.update(env)
        e = clean_env(**base)
        if out:
            e['TV_RECORDS_OUT'] = out
        return subprocess.run([sys.executable, os.path.join(d, 'tools', 'page-audit', argv[0])] + argv[1:], cwd=d, env=e,
                              capture_output=True, text=True)

    BIND = {'--session': ['st-11-1', 'st-12-1', 'st-13-1'], '--ticket': ['5'], '@task': ['11', '12', '13'], '@work': ['2035'],
            '--as': ['Builder (pm-run 4242, group 1)', 'Project Manager (pm-run 4242)'], '--role': ['project-manager']}

    def push_dir(self, d, folder, allow, bind=None, check=True):
        e = clean_env(GITHUB_ACTIONS='true', GITHUB_WORKFLOW='PM run', GITHUB_RUN_ID='4242', QUEUE_AS='Project Manager (pm-run 4242)',
                      FOLD_BIND=json.dumps(self.BIND if bind is None else bind) if bind != {} else None)
        if not check:
            return subprocess.run([sys.executable, os.path.join(d, 'tools', 'page-audit', 'records_fold.py'), '--docs', d, '--from-dir', folder,
                                   '--allow', allow], cwd=d, env=e, capture_output=True, text=True)
        r = sh(sys.executable, os.path.join(d, 'tools', 'page-audit', 'records_fold.py'), '--docs', d, '--from-dir', folder, '--allow', allow,
               cwd=d, env=e)
        last = r.stdout.strip().splitlines()[-1].split()
        return int(last[1]), int(last[3]), r.stdout

    def moves(self, d, f='support-moves.json'):
        sh('git', '-C', d, 'fetch', '-q', 'origin', 'main')
        return json.loads(sh('git', '-C', d, 'show', 'origin/main:releases/' + f).stdout)['moves']

    COMMANDS = [
        ['support_move.py', 'result', '11', '--ticket', '5', '--outcome', 'done', '--evidence', 'checked the thread; the ruling stands', '--session', 'st-11-1'],
        ['run_record.py', 'record', '2035', 'decision', '--note', 'PM plan (#2035): route: agent, because capacity'],
        ['run_record.py', 'record', '2035', 'result', '--as', 'Builder (pm-run 4242, group 1)', '--note', 'PM delivery run 4242: done'],
        ['support_move.py', 'cannot', '12', '--ticket', '5', '--why', 'the packet names no file to read', '--session', 'st-12-1'],
        ['support_move.py', '13', '--ticket', '5', '--evidence', 'the done form: checked', '--session', 'st-13-1'],
    ]
    ALLOW = 'support_move.py:result,support_move.py:cannot,support_move.py:done,run_record.py:record,queue.py:done-when'

    @staticmethod
    def same(m):
        return {k: v for k, v in m.items() if k != 'at'}

    def test_records_land_as_today(self):
        _, today = self.repo('today')
        for argv in self.COMMANDS:
            if argv[:2] == ['support_move.py', 'cannot']:
                argv = argv + ['--push']   # today's committed form of a cannot (the plain form wrote a local file a read-only job can't push)
            if argv[1].isdigit():         # the done form, today: its local file's move, committed
                sh('git', '-C', today, 'pull', '-q', '--ff-only', 'origin', 'main')
                r = self.run_tool(today, argv)
                self.assertEqual(r.returncode, 0, r.stderr)
                sh('git', '-C', today, 'commit', '-qam', 'done form'); sh('git', '-C', today, 'push', '-q', 'origin', 'HEAD:main')
                continue
            r = self.run_tool(today, argv)
            self.assertEqual(r.returncode, 0, r.stderr)
        _, agent = self.repo('agent')
        heads = sh('git', 'ls-remote', os.path.join(self.tmp, 'agent.git')).stdout
        for argv in self.COMMANDS:
            r = self.run_tool(agent, argv, out=self.out)
            self.assertEqual(r.returncode, 0, r.stderr)
            self.assertIn('queued ', r.stdout)
        self.assertEqual(sh('git', 'ls-remote', os.path.join(self.tmp, 'agent.git')).stdout, heads, 'the agent job pushed nothing')
        self.assertEqual(len(os.listdir(self.out)), len(self.COMMANDS))
        _, pusher = self.repo_clone('agent', 'pusher')
        n, bad, _ = self.push_dir(pusher, self.out, self.ALLOW)
        self.assertEqual((n, bad), (len(self.COMMANDS), 0))
        a, b = self.moves(today), self.moves(pusher)
        self.assertEqual([self.same(m) for m in b], [self.same(m) for m in a], 'the same moves, in the same order')
        log = sh('git', '-C', pusher, 'log', '--format=%b', 'origin/main').stdout
        self.assertEqual(log.count('Records-Request: '), len(self.COMMANDS), 'one commit per move, each with its trailer')
        self.assertEqual(self.push_dir(pusher, self.out, self.ALLOW)[:2], (0, 0), 'safe twice')
        self.assertEqual(len(self.moves(pusher)), len(a))

    def repo_clone(self, bare_name, name):
        d = os.path.join(self.tmp, name)
        sh('git', 'clone', '-q', os.path.join(self.tmp, bare_name + '.git'), d)
        sh('git', '-C', d, 'config', 'user.name', name); sh('git', '-C', d, 'config', 'user.email', name + '@t')
        return None, d

    def test_a_dry_run_refusal_writes_no_request(self):
        _, agent = self.repo('agent')
        r = self.run_tool(agent, ['support_move.py', 'result', '11', '--ticket', '5', '--outcome', 'done', '--evidence', '', '--session', 's'], out=self.out)
        self.assertNotEqual(r.returncode, 0)
        self.assertFalse(os.path.isdir(self.out) and os.listdir(self.out))

    def test_the_pusher_refuses(self):
        _, agent = self.repo('agent')
        self.assertEqual(self.run_tool(agent, self.COMMANDS[0], out=self.out).returncode, 0)
        good = os.listdir(self.out)[0]
        req = json.load(open(os.path.join(self.out, good)))

        def put(seq, body, name=None, raw=None):
            r = dict(req, seq=seq, id='20270101T000%03dZ-abcdef' % seq, **body)
            with open(os.path.join(self.out, name or '%04d-%s.json' % (seq, r['id'])), 'w') as f:
                f.write(raw if raw is not None else json.dumps(r))
        put(2, {'tool': 'tools/page-audit/support_move.py', 'argv': ['new', '--subject', 'x', '--key', 'sm-x']})          # off the allow list
        put(3, {'tool': 'tools/page-audit/queue.py', 'argv': ['batch', '/etc/passwd']})                                  # off the schema
        put(4, {'argv': 'result 11 --ticket 5'})                                                                          # not a list of words
        put(5, {}, raw='{not json')                                                                                       # malformed
        put(6, {}, name='0006-evil.json')                                                                                 # not its seq and id
        put(7, {'tool': 'tools/pm-task/land.py', 'argv': ['--from-call']})                                                # not a record tool
        put(8, {'argv': ['result', '11', '--ticket', '5', '--outcome', 'done', '--evidence', 'e', '--session', 's', '--local']})   # an off-schema flag
        _, pusher = self.repo_clone('agent', 'pusher')
        n, bad, out = self.push_dir(pusher, self.out, 'support_move.py:result')
        self.assertEqual((n, bad), (1, 7), out)
        ms = self.moves(pusher)
        self.assertEqual(ms[0]['event'], 'result')
        refusals = ms[1:]
        self.assertEqual(len(refusals), 7)
        for m in refusals:
            self.assertEqual((m['event'], m['kind'], m['role']), ('record', 'decision', 'Records fold'))
            self.assertIn('was refused when folded into main', m['note'])
        notes = ' '.join(m['note'] for m in refusals)
        for why in ('its --allow list', 'not one the fold takes', 'not a list of words', 'not a request', 'not its seq and id',
                    'the tool is not one of', 'the flag --local'):
            self.assertIn(why, notes)
        self.assertEqual(self.moves(pusher, 'queue-moves.json'), [], 'nothing else landed')
        changed = sh('git', '-C', pusher, 'diff', '--name-only', 'origin/main~%d' % (1 + 7), 'origin/main').stdout.split()
        self.assertEqual(set(changed), {'releases/support-moves.json'})

    def test_who_is_the_pushers_not_the_requests(self):
        _, agent = self.repo('agent')
        self.assertEqual(self.run_tool(agent, self.COMMANDS[1], out=self.out, QUEUE_AS='CEO (forged)').returncode, 0)
        f = os.path.join(self.out, os.listdir(self.out)[0])
        r = json.load(open(f)); r['env'] = {'QUEUE_AS': 'CEO (forged)'}; json.dump(r, open(f, 'w'))
        _, pusher = self.repo_clone('agent', 'pusher')
        self.assertEqual(self.push_dir(pusher, self.out, self.ALLOW)[:2], (1, 0))
        m = [x for x in self.moves(pusher) if x.get('event') == 'record'][-1]
        self.assertEqual((m['role'], m['session'], m['as']), ('Project Manager', 'pm-run 4242', 'Project Manager (pm-run 4242)'))

    def test_identity_is_the_jobs_own(self):
        """R&Q's No-go 3693: a request may name only the job's own identity; a gate never comes from an agent job."""
        _, agent = self.repo('agent')
        os.makedirs(self.out)
        base = {'tool': 'tools/page-audit/support_move.py', 'session': 'agent', 'at': '2027-01-01T00:00:00Z', 'env': {}, 'msg': 'm'}
        forged = [
            ['record', 'decision', '--key', 'sm-x', '--gate', 'tier4', '--verdict', 'go', '--sha', 'ab' * 20, '--role', 'CTO', '--session', 'session_forged', '--note', 'x'],
            ['result', '11', '--ticket', '5', '--outcome', 'done', '--evidence', 'e', '--session', 'session_forged'],
            ['result', '99', '--ticket', '5', '--outcome', 'done', '--evidence', 'e', '--session', 'st-11-1'],
            ['result', '11', '--ticket', '77', '--outcome', 'done', '--evidence', 'e', '--session', 'st-11-1'],
            ['99', '--ticket', '5', '--evidence', 'e', '--session', 'st-11-1'],
            ['cannot', '12', '--ticket', '5', '--why', 'a long enough reason', '--session=session_forged'],
        ]
        rr = [('tools/page-audit/run_record.py', ['record', '2035', 'decision', '--as', 'CEO (forged)', '--note', 'x']),
              ('tools/page-audit/run_record.py', ['record', '2035', 'decision', '--role', 'cfo', '--note', 'x']),
              ('tools/page-audit/run_record.py', ['record', '1234', 'decision', '--note', 'x']),
              ('tools/page-audit/queue.py', ['done-when', '1234', 'x']),
              ('tools/page-audit/run_record.py', ['record', '2035', 'decision', '--note', 'the one that lands'])]
        allow = 'support_move.py:result,support_move.py:cannot,support_move.py:done,support_move.py:record,run_record.py:record,queue.py:done-when'
        reqs = [dict(base, argv=a) for a in forged] + [dict(base, tool=t, argv=a) for t, a in rr]
        for i, r in enumerate(reqs, 1):
            r = dict(r, seq=i, id='20270101T000%03dZ-abcdef' % i)
            json.dump(r, open(os.path.join(self.out, '%04d-%s.json' % (i, r['id'])), 'w'))
        _, pusher = self.repo_clone('agent', 'pusher')
        n, bad, out = self.push_dir(pusher, self.out, allow)
        self.assertEqual((n, bad), (1, len(reqs) - 1), out)
        notes = ' '.join(m['note'] for m in self.moves(pusher) if m.get('role') == 'Records fold')
        for why in ('it names --gate', 'its --session is not this job', 'its task (99)', 'its --ticket is not', 'its task (99)',
                    'its --as is not', 'its --role is not', 'its Work ticket (1234)'):
            self.assertIn(why, notes)
        self.assertFalse([m for m in self.moves(pusher) if m.get('gate')], 'no gate landed')
        self.assertEqual([m['note'] for m in self.moves(pusher) if m.get('event') == 'record' and m.get('role') != 'Records fold'], ['the one that lands'])

    def test_an_allow_list_needs_its_identity(self):
        _, pusher = self.repo('pusher')
        os.makedirs(self.out)
        r = self.push_dir(pusher, self.out, self.ALLOW, bind={}, check=False)
        self.assertNotEqual(r.returncode, 0)
        self.assertIn('needs FOLD_BIND', r.stdout + r.stderr)
        self.assertEqual(self.push_dir(pusher, self.out, 'none:none', bind={})[:2], (0, 0), 'none:none needs none')



class Lander(unittest.TestCase):
    """tools/pm-task/handoff_land.py: the bundle is untrusted; main is never written; a release goes out as a handover PR."""
    def setUp(self):
        sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
        import handoff_land
        self.hl = handoff_land
        self.tmp = tempfile.mkdtemp(prefix='lander-test-')
        self.origin = os.path.join(self.tmp, 'origin.git')
        sh('git', 'init', '-q', '--bare', '-b', 'main', self.origin)
        seed = os.path.join(self.tmp, 'seed')
        sh('git', 'init', '-q', '-b', 'main', seed)
        self.g(seed, 'config', 'user.email', 't@t'); self.g(seed, 'config', 'user.name', 't')
        os.makedirs(os.path.join(seed, 'tools', 'x-tests'))
        open(os.path.join(seed, 'README.md'), 'w').write('r\n')
        self.g(seed, 'add', '.'); self.g(seed, 'commit', '-q', '-m', 'seed'); self.g(seed, 'remote', 'add', 'origin', self.origin)
        self.g(seed, 'push', '-q', 'origin', 'main')
        self.main0 = self.g(self.origin, 'rev-parse', 'main')
        # the agent's clone and the lander's clone
        self.agent = os.path.join(self.tmp, 'agent'); sh('git', 'clone', '-q', self.origin, self.agent)
        self.lander = os.path.join(self.tmp, 'lander'); sh('git', 'clone', '-q', self.origin, self.lander)
        for c in (self.agent, self.lander):
            self.g(c, 'config', 'user.email', 't@t'); self.g(c, 'config', 'user.name', 't')
        self.hand = os.path.join(self.tmp, 'hand'); os.makedirs(os.path.join(self.hand, 'files', 'lander'))
        self.gh = FakeGH()

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def g(self, cwd, *a):
        return sh('git', *a, cwd=cwd).stdout.strip()

    def commit(self, branch, files, on='origin/main'):
        self.g(self.agent, 'checkout', '-q', '-B', branch, on)
        for p, data in files.items():
            os.makedirs(os.path.dirname(os.path.join(self.agent, p)) or self.agent, exist_ok=True)
            open(os.path.join(self.agent, p), 'wb').write(data if isinstance(data, bytes) else data.encode())
        self.g(self.agent, 'add', '.'); self.g(self.agent, 'commit', '-q', '-m', 'agent ' + branch)

    def bundle(self, *refs):
        sh('git', 'bundle', 'create', os.path.join(self.hand, 'files', 'lander', 'lander.bundle'), *refs, '--not', '--remotes=origin', cwd=self.agent)

    def zipfile_bytes(self, team_ticket=43, ticket=3776):
        import io, zipfile
        b = io.BytesIO()
        with zipfile.ZipFile(b, 'w') as z:
            z.writestr('release.json', json.dumps({'ticket': ticket, 'team_ticket': team_ticket}))
            z.writestr('app/lib/X.php', '<?php // never run')
        return b.getvalue()

    def record(self, stem):
        return json.dumps({'zip': stem + '.zip', 'note': 'X fixed; built on Sync: 2027-01-01 12:00 UTC. Sent through git (releases/inbox).'})

    def run_it(self, tickets=('43',), support='3776'):
        return self.hl.run(self.hand, list(tickets), '43-270101120000', self.gh, cwd=self.lander, run_url='https://run', support=support)

    def heads(self):
        return dict(reversed(l.split('\t')) for l in self.g(self.origin, 'for-each-ref', '--format=%(objectname)\t%(refname)').splitlines())

    def test_a_bundle_that_moves_main_or_another_ref_is_refused_whole(self):
        self.commit('pm-task-43-270101120000', {'tools/a.py': 'x = 1\n'})
        self.commit('main', {'tools/b.py': 'x = 2\n'})
        self.bundle('refs/heads/pm-task-43-270101120000', 'refs/heads/main')
        ok, f = self.run_it()
        self.assertFalse(ok)
        self.assertIn('refs/heads/main', f['why'])
        self.assertEqual(set(self.heads()), {'refs/heads/main'}, 'nothing of it is pushed, the good branch neither')
        self.assertEqual(self.g(self.origin, 'rev-parse', 'main'), self.main0)
        self.assertEqual(self.gh.opened, [])
        for ref in ('refs/heads/release/x', 'refs/tags/v1', 'HEAD', 'refs/heads/claude/../main', 'refs/heads/pm-taskX', 'refs/remotes/origin/main',
                    'refs/heads/claude/x.lock', 'refs/heads/claude/a@{1}'):
            self.assertTrue(self.hl.bundle_problem([('0' * 40, ref)]), ref)
        for ref in ('refs/heads/claude/x', 'refs/heads/pm-task-43-270101120000', 'refs/heads/claude/a/b-1.2'):
            self.assertEqual(self.hl.bundle_problem([('0' * 40, ref)]), '', ref)

    def test_push_refuses_every_other_destination(self):
        for b in ('main', 'release/x', '../main', 'claude/../../main'):
            with self.assertRaises(RuntimeError):
                self.hl.push(self.main0, b, cwd=self.lander)
        self.assertEqual(self.g(self.origin, 'rev-parse', 'main'), self.main0)

    def test_a_tools_branch_is_pushed_and_opened_for_review_never_merged(self):
        self.commit('pm-task-43-270101120000', {'tools/a.py': 'x = 1\n'})
        self.bundle('refs/heads/pm-task-43-270101120000')
        ok, f = self.run_it()
        self.assertTrue(ok, f)
        self.assertIn('refs/heads/pm-task-43-270101120000', self.heads())
        self.assertEqual(self.g(self.origin, 'rev-parse', 'main'), self.main0, 'main is untouched')
        self.assertEqual([b for b, _ in self.gh.opened], ['pm-task-43-270101120000'])
        self.assertEqual(self.gh.merged, [])
        self.assertIn('handed over for review: PR #', f['line'])

    def test_a_branch_outside_tooling_or_a_workflow_is_refused(self):
        for files in ({'app/lib/X.php': 'x'}, {'.github/workflows/x.yml': 'x'}, {'.github/actions/agent-land/action.yml': 'x'}):
            self.commit('claude/x', files)
            shutil.rmtree(os.path.join(self.hand, 'files', 'lander')); os.makedirs(os.path.join(self.hand, 'files', 'lander'))
            self.bundle('refs/heads/claude/x')
            ok, f = self.run_it()
            self.assertFalse(ok, files)
            self.assertNotIn('refs/heads/claude/x', self.heads())
        self.assertEqual(self.gh.opened, [])

    def test_a_release_goes_out_as_a_handover_pr(self):
        zb = self.zipfile_bytes()
        self.commit('claude/fix-43', {'releases/inbox/fix-43.zip': zb, 'deliveries/fix-43.json': self.record('fix-43'),
                                      'tools/x-tests/test_fix.py': 'assert True\n', 'app/lib/X.php': 'never pushed'})
        self.bundle('refs/heads/claude/fix-43')
        ok, f = self.run_it()
        self.assertTrue(ok, f)
        h = self.heads()
        self.assertNotIn('refs/heads/claude/fix-43', h, 'the agent\'s release branch itself is never pushed')
        self.assertIn('refs/heads/claude/handover-fix-43', h)
        self.assertEqual(self.g(self.origin, 'rev-parse', 'main'), self.main0, 'main is untouched')
        tip = h['refs/heads/claude/handover-fix-43']
        self.assertEqual(self.g(self.origin, 'rev-parse', tip + '^'), self.main0, 'made from main')
        names = sorted(self.g(self.origin, 'diff', '--name-only', self.main0, tip).splitlines())
        self.assertEqual(names, ['releases/handover/fix-43.json', 'releases/handover/fix-43.zip', 'tools/x-tests/test_fix.py'])
        self.assertEqual(subprocess.run(['git', 'show', tip + ':releases/handover/fix-43.zip'], cwd=self.origin, capture_output=True).stdout, zb)
        ho = json.loads(self.g(self.origin, 'show', tip + ':releases/handover/fix-43.json'))
        self.assertEqual(ho, {'ticket': 3776, 'note': 'X fixed; built on Sync: 2027-01-01 12:00 UTC.', 'session': 'session_call43270101120000', 'team_ticket': 43})
        sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
        import release_send
        self.assertTrue(release_send.SESSION.fullmatch(ho['session']) and release_send.NOTE_END.search(ho['note']))
        self.assertEqual([b for b, _ in self.gh.opened], ['claude/handover-fix-43'])
        self.assertEqual(self.gh.merged, [])
        self.assertEqual(f['zip'], 'fix-43.zip')

    def test_an_uncommitted_zip_goes_out_the_same_way(self):
        for p, data in (('releases/inbox/fix-43.zip', self.zipfile_bytes()), ('deliveries/fix-43.json', self.record('fix-43')),
                        ('tools/x-tests/t.php', '<?php')):
            full = os.path.join(self.hand, 'files', p); os.makedirs(os.path.dirname(full), exist_ok=True)
            open(full, 'wb').write(data if isinstance(data, bytes) else data.encode())
        ok, f = self.run_it()
        self.assertTrue(ok, f)
        self.assertIn('refs/heads/claude/handover-fix-43', self.heads())
        self.assertEqual(self.g(self.origin, 'rev-parse', 'main'), self.main0)

    def test_a_release_for_another_ticket_or_without_its_sync_is_refused(self):
        for zb, rec in ((self.zipfile_bytes(team_ticket=99), self.record('fix-43')),
                        (self.zipfile_bytes(), json.dumps({'note': 'no sync time'}))):
            for p, data in (('releases/inbox/fix-43.zip', zb), ('deliveries/fix-43.json', rec)):
                full = os.path.join(self.hand, 'files', p); os.makedirs(os.path.dirname(full), exist_ok=True)
                open(full, 'wb').write(data if isinstance(data, bytes) else data.encode())
            ok, f = self.run_it()
            self.assertFalse(ok)
            self.assertIn('not landed on main', f['line'])
        self.assertEqual(set(self.heads()), {'refs/heads/main'})
        self.assertEqual(self.gh.opened, [])

    def test_the_zip_names_the_calls_support_ticket_or_is_refused(self):
        for p, data in (('releases/inbox/fix-43.zip', self.zipfile_bytes()), ('deliveries/fix-43.json', self.record('fix-43'))):
            full = os.path.join(self.hand, 'files', p); os.makedirs(os.path.dirname(full), exist_ok=True)
            open(full, 'wb').write(data if isinstance(data, bytes) else data.encode())
        for support in ('9999', ''):   # another ticket, or none found (no start recorded)
            ok, f = self.run_it(support=support)
            self.assertFalse(ok, support)
        self.assertEqual(set(self.heads()), {'refs/heads/main'})

    def test_an_agent_handover_passes_release_sends_gates_as_a_sessions_does(self):
        # the PM's condition on PR #3167: the call's start, recorded from the dispatch on its support ticket before the agent, makes
        # release-send's builder check pass; planning and build from other sessions then send it, exactly as for a session's handover
        sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
        import release_send, support_move, support_gates
        zb = self.zipfile_bytes()
        call = '43-270101120000'
        d = {'moves': [{'n': 1, 'event': 'new', 'key': 'fix-43', 'work': 43, 'subject': 'x', 'ticket': 3776}]}
        self.assertEqual(self.hl.support_ticket(d['moves'], ['12', '43']), '3776', 'the support ticket linked to the call\'s Work ticket')
        self.assertEqual(self.hl.support_ticket(d['moves'], ['12']), '', 'none linked: no start, and its handover is refused')
        argv = self.hl.start_argv('3776', call)
        self.assertEqual(argv[argv.index('--session') + 1], self.hl.call_session(call))
        self.assertEqual(argv[argv.index('--self') + 1], self.hl.call_session(call))
        self.assertEqual(argv[argv.index('--ticket') + 1], '3776')
        ho, why = self.hl.handover_json(zb, 'X; built on Sync: 2027-01-01 12:00 UTC.', ['43'], call, '3776')
        self.assertEqual(why, '')
        jb = json.dumps(ho).encode()
        files = [{'filename': 'releases/handover/fix-43.zip', 'status': 'added'}, {'filename': 'releases/handover/fix-43.json', 'status': 'added'}]
        pr = {'head': {'ref': 'claude/handover-fix-43', 'repo': {'full_name': 'degraffics/traversence'}},
              'base': {'ref': 'main', 'repo': {'full_name': 'degraffics/traversence'}}}
        # the records as support_move.py writes them: the call's start (start_argv's fields), then two reviewers' Gos on the zip's sha
        import hashlib
        zsha = hashlib.sha256(zb).hexdigest()
        support_move.add_record(d, 'start', 'Agent call starts the build', 'Builder (agent call)', ho['session'], ticket=3776, context=0)
        moves = lambda t, *k: support_gates.combine([], support_gates.thread(d['moves'], t, *k))
        stem, facts, why = release_send.handover_refusals(pr, files, zb, jb, moves)
        self.assertEqual(why, [], 'the builder check passes on the call\'s own start')
        d_no = {'moves': [m for m in d['moves'] if m.get('kind') != 'start']}
        _, _, why_no = release_send.handover_refusals(pr, files, zb, jb, lambda t, *k: support_gates.combine([], support_gates.thread(d_no['moves'], t, *k)))
        self.assertTrue(why_no and 'recorded no start' in why_no[0], 'without it the handover is refused (the gap this closes)')
        ok, missing = release_send.gates(moves(3776), 3776, ho['session'], zsha, False)
        self.assertFalse(ok, 'no gate yet')
        support_move.add_record(d, 'decision', 'Planning Go', 'Project Manager', 'session_01CXLi5i9BvotZMgLbweXvpN', ticket=3776, gate='planning', verdict='go')
        support_move.add_record(d, 'decision', 'Not a page', 'Designer', 'session_01CXLi5jmUGSCgTQAoBy1ToE', ticket=3776, gate='design', verdict='notpage')
        support_move.add_record(d, 'decision', 'Build Go', 'Release & QA', 'session_01CXLi5kGXkuVLqVuTKoSUNE', ticket=3776, gate='build', verdict='go', sha=zsha)
        ok, missing = release_send.gates(moves(3776), 3776, ho['session'], zsha, False)
        self.assertTrue(ok, missing)

    def test_nothing_handed_over_is_no_failure(self):
        ok, f = self.run_it()
        self.assertTrue(ok)
        self.assertEqual(f['why'], 'nothing to hand over')


class FakeGH:
    def __init__(self):
        self.opened, self.merged, self.n = [], [], 100

    def pr_for_branch(self, branch):
        return next(({'number': n} for b, n in self.opened if b == branch), None)

    def open_pr(self, branch, title, body):
        self.n += 1
        self.opened.append((branch, self.n))
        return True, {'number': self.n}

    def merge(self, n, sha):
        self.merged.append(n)
        return True, {}


class PlanOut(unittest.TestCase):
    """The CTO's note: plan-out reads an agent's execution file in the pusher, so what it writes is bounded."""
    def test_plan_pool_write_is_bounded(self):
        import datetime
        sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-run'))
        import triage
        now = datetime.datetime(2027, 1, 1, 12, 0, tzinfo=datetime.timezone.utc)
        far = [{'type': 'rate_limit_event', 'rate_limit_info': {'status': 'rejected', 'resetsAt': 4102444800}},
               {'type': 'result', 'is_error': True, 'result': 'x'}]
        st, out, why = triage.plan_out_state(far, 'r' * 500, 's' * 500, now=now)
        self.assertTrue(out)
        self.assertEqual(st['until'], '2027-01-01T20:00:00Z', 'at most PLAN_OUT_MAX_HOURS ahead')
        self.assertEqual(set(st), {'out', 'since', 'until', 'why', 'run', 'step', 'source'})
        self.assertLessEqual(len(st['why']), 200)
        self.assertLessEqual(len(st['run']), 40); self.assertLessEqual(len(st['step']), 40)
        for bad in (1e300, float('inf'), True, -5):
            st, out, _ = triage.plan_out_state([{'type': 'rate_limit_event', 'rate_limit_info': {'status': 'rejected', 'resetsAt': bad}}], 1, 'plan', now=now)
            self.assertTrue(out)
            self.assertEqual(st['until'], '2027-01-01T13:00:00Z', repr(bad))

if __name__ == '__main__':
    unittest.main()
