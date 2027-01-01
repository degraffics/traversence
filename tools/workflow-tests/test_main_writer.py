#!/usr/bin/env python3
"""sm-main-writer-apps (support ticket #562, move 3425; the CTO's move 3229 (C)): every workflow job that pushes to main takes the
records-writer app's token once the repository variable RECORDS_WRITER_APP_ID is set, through .github/actions/main-writer, and
GITHUB_TOKEN exactly as today until then.

Checks: (1) every job holding contents: write is either a main writer (the environment expression and the main-writer step right after
its checkout of this repository) or on EXEMPT with its reason; (2) the expression is the one whose empty value runs the job with no
environment (proven by run 53133929488, 2027-01-01) and names records-writer only when the variable is set; (3) no job outside them
names records-writer (the key is for main writers only); (4) the action does nothing without the app id, mints only Contents write, and
a failed mint keeps GITHUB_TOKEN with a warning; (5) its credential script, run on a real git checkout holding checkout v4's
extraheader and v6's includeIf file, leaves git sending the app's header alone.
Run: python3 tools/workflow-tests/test_main_writer.py
"""
import base64, glob, os, subprocess, tempfile, unittest
import yaml

DOCS = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
ENV = "${{ vars.RECORDS_WRITER_APP_ID != '' && 'records-writer' || '' }}"
ACTION = os.path.join(DOCS, '.github', 'actions', 'main-writer', 'action.yml')
# jobs with contents: write that don't take the main-writer step, and why
EXEMPT = {
    ('records-fold.yml', 'fold'): 'records-fold keeps its own two jobs; its push token goes to its push alone (move 3229)',
    ('claude.yml', 'claude'): 'the Claude app\'s own assistant on issue comments: it reaches main through a PR, never the writer\'s key',
}
# the CTO's No-go (1), move 3485: a job that runs an agent never holds the records-writer token (its ticket text is prompt-injectable).
# sm-agent-job-split (move 3493; the CTO's Go 3609): release 1 put support-task's task and pm-run's triage, review and plan on contents:
# read; release 2 did the same for pm-task's task and pm-run's deliver (pm-run-deliver.yml). No agent job writes now
# (tools/workflow-tests/test_agent_job_split.py), so the set of writing agent jobs is empty and stays so.
AGENT_JOBS = set()
# the landers (the CTO's condition, move 3609): our code only, they push the agent's claude/* and pm-task-* branches and the handover
# branch with GITHUB_TOKEN, never main and never the writer's token, so they take no main-writer step
for _k in (('pm-task.yml', 'land'), ('pm-run-deliver.yml', 'deliver-land')):
    EXEMPT[_k] = 'a lander: claude/* and pm-task-* branches only, with GITHUB_TOKEN, never main and never the writer\'s key (move 3609)'


def workflows():
    for f in sorted(glob.glob(os.path.join(DOCS, '.github', 'workflows', '*.yml'))):
        with open(f) as fh:
            yield os.path.basename(f), yaml.safe_load(fh)


def writes(d, job):
    p = job.get('permissions', d.get('permissions')) or {}
    return isinstance(p, dict) and p.get('contents') == 'write'


def on(d):
    return d.get('on', d.get(True)) or {}


class MainWriter(unittest.TestCase):
    def test_every_main_writing_job_switches(self):
        seen = 0
        for name, d in workflows():
            for j, job in (d.get('jobs') or {}).items():
                if not writes(d, job):
                    continue
                if (name, j) in EXEMPT:
                    continue
                if job.get('uses'):   # a call of a reusable workflow (pm-run.yml plan): its permissions are a ceiling; its own jobs are checked
                    continue
                seen += 1
                self.assertEqual(job.get('environment'), ENV, '%s %s: the environment expression' % (name, j))
                steps = job.get('steps') or []
                k = [i for i, s in enumerate(steps) if s.get('uses') == './.github/actions/main-writer']
                self.assertEqual(len(k), 1, '%s %s: one main-writer step' % (name, j))
                k = k[0]
                prev = steps[k - 1] if k else {}
                self.assertIn('actions/checkout', str(prev.get('uses', '')), '%s %s: right after a checkout' % (name, j))
                self.assertFalse((prev.get('with') or {}).get('repository'), '%s %s: after this repository\'s checkout' % (name, j))
                self.assertIsNot((prev.get('with') or {}).get('persist-credentials'), False, '%s %s: a checkout that keeps a credential' % (name, j))
                self.assertFalse([s for s in steps[:k] if 'git push' in str(s.get('run', ''))], '%s %s: no push before it' % (name, j))
                w = steps[k].get('with') or {}
                self.assertEqual(w.get('app-id'), '${{ vars.RECORDS_WRITER_APP_ID }}')
                self.assertEqual(w.get('private-key'), '${{ secrets.RECORDS_WRITER_KEY }}')
                self.assertNotIn('pull_request', on(d), '%s: a main writer never runs on a PR (the environment is main only)' % name)
        self.assertGreaterEqual(seen, 20, 'the main-writing jobs without an agent, 2027-01-01: 20')

    def test_the_key_only_where_it_is_used(self):
        for name, d in workflows():
            for j, job in (d.get('jobs') or {}).items():
                txt = yaml.safe_dump(job)
                uses_key = 'RECORDS_WRITER_KEY' in txt
                in_env = 'records-writer' in str(job.get('environment', ''))
                if name == 'records-fold.yml':
                    continue
                self.assertEqual(uses_key, in_env, '%s %s: the key is read only in the records-writer environment' % (name, j))

    def test_default_read_is_safe(self):
        # the Founder's step 5 sets the repository's default workflow permissions to read: a job that declares none gets read only,
        # so it must need no more (today: queue-ping and release-ping, which only curl the site)
        for name, d in workflows():
            for j, job in (d.get('jobs') or {}).items():
                if 'permissions' in job or 'permissions' in d:
                    continue
                txt = yaml.safe_dump(job)
                for w in ('git push', 'gh ', 'GH_TOKEN', 'github.token', 'actions/checkout'):
                    self.assertNotIn(w, txt, '%s %s declares no permissions but uses %r' % (name, j, w))

    def test_no_agent_job_holds_the_key(self):
        found = set()
        for name, d in workflows():
            for j, job in (d.get('jobs') or {}).items():
                if not any('claude-code-action' in str(s.get('uses', '')) for s in job.get('steps') or []):
                    continue
                found.add((name, j))
                txt = yaml.safe_dump(job)
                self.assertNotIn('main-writer', txt, '%s %s runs an agent and takes main-writer' % (name, j))
                self.assertNotIn('RECORDS_WRITER', txt, '%s %s runs an agent and reads the writer\'s id or key' % (name, j))
                self.assertNotIn('records-writer', str(job.get('environment', '')), '%s %s runs an agent in the writer\'s environment' % (name, j))
        self.assertTrue(AGENT_JOBS <= found | {('claude.yml', 'claude')}, 'AGENT_JOBS names a job with no agent: %s' % (AGENT_JOBS - found))
        self.assertEqual({k for k in found if writes(dict(self._wf(k[0])), self._wf(k[0])['jobs'][k[1]])} - {('claude.yml', 'claude')}, AGENT_JOBS,
                         'every contents-write agent job is listed (and kept off the key)')

    def _wf(self, name):
        with open(os.path.join(DOCS, '.github', 'workflows', name)) as fh:
            return yaml.safe_load(fh)

    def test_exempt_are_real(self):
        found = {(n, j) for n, d in workflows() for j, job in (d.get('jobs') or {}).items() if writes(d, job)}
        for k in EXEMPT:
            self.assertIn(k, found, 'EXEMPT names a job that no longer writes: %s' % (k,))

    def test_the_action(self):
        with open(ACTION) as fh:
            a = yaml.safe_load(fh)
        steps = a['runs']['steps']
        self.assertEqual(a['runs']['using'], 'composite')
        for s in steps:
            self.assertEqual(s.get('if'), "inputs.app-id != ''", 'nothing runs without the app id: %s' % s.get('name'))
        mint = steps[0]
        self.assertTrue(mint['uses'].startswith('actions/create-github-app-token@'))
        self.assertTrue(mint.get('continue-on-error'), 'a failed mint never fails the job')
        self.assertEqual(mint['with'].get('permission-contents'), 'write')
        self.assertEqual(set(k for k in mint['with'] if k.startswith('permission-')), {'permission-contents'}, 'Contents write only')
        self.assertIn('::warning::', steps[1]['run'])
        self.assertIn('github.token', a['outputs']['token']['value'])

    def _script(self):
        with open(ACTION) as fh:
            return yaml.safe_load(fh)['runs']['steps'][1]['run']

    def _repo(self, tmp):
        r = os.path.join(tmp, 'repo')
        subprocess.run(['git', 'init', '-q', r], check=True)
        old = base64.b64encode(b'x-access-token:ghs_github_token').decode()
        subprocess.run(['git', '-C', r, 'config', '--local', 'http.https://github.com/.extraheader', 'AUTHORIZATION: basic ' + old], check=True)
        cred = os.path.join(tmp, 'git-credentials-v6.config')
        with open(cred, 'w') as fh:
            fh.write('[http "https://github.com/"]\n\textraheader = AUTHORIZATION: basic %s\n' % old)
        subprocess.run(['git', '-C', r, 'config', '--local', 'includeIf.gitdir:%s/.git.path' % r, cred], check=True)
        return r

    def _headers(self, r):
        p = subprocess.run(['git', '-C', r, 'config', '--get-all', 'http.https://github.com/.extraheader'], capture_output=True, text=True)
        return p.stdout.split('\n')[:-1]

    def test_credential_swap(self):
        with tempfile.TemporaryDirectory() as tmp:
            r = self._repo(tmp)
            self.assertEqual(len(self._headers(r)), 2, 'the fixture: v4\'s header and v6\'s included one')
            env = dict(os.environ, APP_TOKEN='ghs_app_token')
            p = subprocess.run(['bash', '-e', '-c', self._script()], cwd=r, env=env, capture_output=True, text=True)
            self.assertEqual(p.returncode, 0, p.stderr)
            want = 'AUTHORIZATION: basic ' + base64.b64encode(b'x-access-token:ghs_app_token').decode()
            self.assertEqual(self._headers(r), [want], 'git sends the app\'s header alone')

    def test_no_token_keeps_github_token(self):
        with tempfile.TemporaryDirectory() as tmp:
            r = self._repo(tmp)
            before = self._headers(r)
            env = dict(os.environ, APP_TOKEN='')
            p = subprocess.run(['bash', '-e', '-c', self._script()], cwd=r, env=env, capture_output=True, text=True)
            self.assertEqual(p.returncode, 0)
            self.assertIn('::warning::', p.stdout)
            self.assertEqual(self._headers(r), before, 'a failed mint changes nothing')


import datetime, sys
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import run_count  # noqa: E402


class LoopGuard(unittest.TestCase):
    # the CTO's condition (2), move 3485: an app's push starts workflows. Each push-triggered workflow, the paths it watches and the
    # paths its jobs write (read from the code 2027-01-01). Only release-send watches what it writes itself, and its guard skips that.
    WRITES = {
        'release-send.yml': {'releases/queue-moves.json', 'releases/support-moves.json', 'releases/checkouts.json', 'deliveries/'},
        'claims-on-live.yml': {'releases/checkouts.json'},
        'support-live-read.yml': {'releases/queue-moves.json', 'releases/support-moves.json'},
        'queue-ping.yml': set(), 'release-ping.yml': set(), 'site-test-setup.yml': set(),   # they only call the site, or only read
        'records-fold.yml': {'releases/queue-moves.json', 'releases/support-moves.json', 'releases/checkouts.json', 'releases/records-folded.json'},
    }

    def watched(self):
        out = {}
        for name, d in workflows():
            push = on(d).get('push') if isinstance(on(d), dict) else None
            if push is not None:
                out[name] = [p.replace('*.json', '') for p in (push or {}).get('paths', ['<all>'])]
        return out

    @staticmethod
    def hits(writes, paths):
        return any(w.startswith(p) or p.startswith(w) or p == '<all>' for w in writes for p in paths)

    def test_the_push_triggered_are_known(self):
        self.assertEqual(set(self.watched()), set(self.WRITES) - {'records-fold.yml'},
                         'a new push-triggered workflow: add it to WRITES and check its loop')

    def test_no_loop_but_release_sends_own_which_is_guarded(self):
        w = self.watched()
        selfloops = {n for n in w if self.hits(self.WRITES.get(n, set()), w[n])}
        self.assertEqual(selfloops, {'release-send.yml'})
        d = self._wf('release-send.yml')
        g = d['jobs']['loop-guard']
        run = ' '.join(str(s.get('run', '')) for s in g['steps'])
        self.assertIn('--self-author release-send', run)
        self.assertIn('loop-guard', str(d['jobs']['pick'].get('needs')))
        self.assertIn("needs.loop-guard.outputs.ok != 'false'", str(d['jobs']['pick'].get('if')))
        self.assertTrue(all(s.get('continue-on-error') for s in g['steps']), 'the guard never stops release-send')
        names = [l for l in yaml.safe_dump(d).split('\n') if 'user.name' in l]
        self.assertTrue(names and all('user.name "release-send"' in l or "user.name 'release-send'" in l or 'release-send' in l for l in names),
                        'its commits are authored "release-send", the name the guard matches')
        # a cycle between two workflows (each writes what the other watches) must pass through one whose guard counts: today the one is
        # release-send <-> support-live-read (release-send writes deliveries/, support-live-read records queue and support moves), cut by
        # release-send's count at run_count.LIMIT an hour
        guarded = {n for n in w if 'run_count.py' in yaml.safe_dump(self._wf(n))}
        for a in w:
            for b in w:
                if a < b and self.hits(self.WRITES.get(a, set()), w[b]) and self.hits(self.WRITES.get(b, set()), w[a]):
                    self.assertTrue({a, b} & guarded, 'an unguarded loop between %s and %s' % (a, b))

    def _wf(self, name):
        with open(os.path.join(DOCS, '.github', 'workflows', name)) as fh:
            return yaml.safe_load(fh)

    def test_verdict(self):
        v = run_count.verdict
        self.assertTrue(v('schedule', 'github-actions[bot]', '', 'release-send', 99)[0])
        self.assertTrue(v('workflow_dispatch', 'x[bot]', 'release-send', 'release-send', 99)[0])
        self.assertFalse(v('push', 'writer[bot]', 'release-send', 'release-send', 0)[0], 'its own push starts nothing')
        self.assertTrue(v('push', 'degraffics', 'Claude', 'release-send', 500)[0], 'a person\'s push is never counted (today unchanged)')
        self.assertTrue(v('push', 'writer[bot]', 'records-fold', 'release-send', run_count.LIMIT - 1)[0])
        self.assertFalse(v('push', 'writer[bot]', 'records-fold', 'release-send', run_count.LIMIT)[0], 'a bots\' loop is cut at the limit')

    def test_count(self):
        now = datetime.datetime(2027, 1, 1, 12, 0, tzinfo=datetime.timezone.utc)
        t = lambda m: (now - datetime.timedelta(minutes=m)).strftime('%Y-%m-%dT%H:%M:%SZ')
        runs = [{'event': 'push', 'created_at': t(5), 'triggering_actor': {'login': 'writer[bot]'}},
                {'event': 'push', 'created_at': t(50), 'actor': {'login': 'site[bot]'}},
                {'event': 'push', 'created_at': t(70), 'triggering_actor': {'login': 'writer[bot]'}},   # over the hour
                {'event': 'push', 'created_at': t(1), 'triggering_actor': {'login': 'degraffics'}},      # a person
                {'event': 'schedule', 'created_at': t(2), 'triggering_actor': {'login': 'github-actions[bot]'}},
                {'event': 'push', 'created_at': 'bad'}]
        self.assertEqual(run_count.count_bot_push_runs(runs, now), 2)

    def test_main_never_stops_on_no_answer(self):
        import io, contextlib, tempfile as tf
        with tf.NamedTemporaryFile('r+') as out, contextlib.redirect_stdout(io.StringIO()) as buf:
            orig = run_count.recent_runs
            run_count.recent_runs = lambda *a, **k: None
            try:
                run_count.main(['--workflow', 'release-send.yml', '--event', 'push', '--actor', 'w[bot]', '--head-author', 'x',
                                '--self-author', 'release-send', '--repo', 'o/r', '--out', out.name])
            finally:
                run_count.recent_runs = orig
            out.seek(0)
            self.assertEqual(out.read().strip(), 'ok=true')


if __name__ == '__main__':
    unittest.main()
