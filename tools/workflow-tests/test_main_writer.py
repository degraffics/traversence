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
        self.assertGreaterEqual(seen, 26, 'the main-writing jobs, 2027-01-01: 26')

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


if __name__ == '__main__':
    unittest.main()
