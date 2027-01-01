#!/usr/bin/env python3
"""tools/liveread-artifact-tests/test_every_upload_sealed.py — sm-liveread-artifact (support move 1236, round 2; No-go moves 1239/1240):
the repository is public, so any signed-in GitHub user can download any run's artifact. Every actions/upload-artifact step in every
workflow and action goes through .github/actions/sealed-upload (sealed to LIVE_READ_KEY), or is on ALLOWED below with its written
reason that it holds nothing private; every download of a sealed artifact goes through .github/actions/sealed-download. The two
actions' own scripts are run here: a tree sealed by one comes back out of the other exactly as a plain artifact laid it out.
  python3 tools/liveread-artifact-tests/test_every_upload_sealed.py   (needs bash, tar, openssl, PyYAML)
"""
import glob, os, subprocess, tempfile, unittest

import yaml

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
GH = os.path.join(DOCS, '.github')
UP = './.github/actions/sealed-upload'
WRAPS = ('./.github/actions/agent-handoff', './.github/actions/agent-land')   # sm-agent-job-split: each seals or opens with the key it is given
WRAP_FILES = ('.github/actions/agent-handoff/action.yml', '.github/actions/agent-land/action.yml')
DOWN = './.github/actions/sealed-download'
KEY = '${{ secrets.LIVE_READ_KEY }}'

# (file, artifact name) -> why it holds nothing private. Add one only with a reason a reviewer can check.
ALLOWED = {
    ('.github/workflows/release-send.yml', 'handover'):
        "pick's three named files (NAMED below): the release zip as committed in the PR's head (the public repository) and "
        "handover.json/.env, facts about that public PR (number, head, branch, stem, ticket, zip sha), written by release_send.py "
        "cmd_next with main's code before any PR code runs",
    ('.github/workflows/release-send.yml', 'sent'):
        "the send job's three named markers (NAMED below: sent, refused, send.txt), which release_send.py cmd_send writes as public "
        "lines only (#2397: facts looked up with main's code; send.py's own reasons file stays outside ho/, run_send); never the whole "
        "ho/ folder, which the PR's tests can write into. The job does hold a secret: MIRROR_READ_TOKEN, used only by its setup step's "
        "mirror checkout (persist-credentials false, so never left in .git) and dropped from the tests' environment (cmd_send pops "
        "every TOKEN/SECRET variable); it is not sealed because sealing there would hand LIVE_READ_KEY to code no person reviewed",
    ('.github/actions/sealed-upload/action.yml', '${{ inputs.name }}'):
        'the sealed-upload action itself: it uploads only the encrypted .tgz.enc it just wrote',
}


# (file, artifact name) -> the exact paths an allowlisted upload may take (sm-sealed-followups): a folder would carry whatever else
# landed there, such as a file a PR's tests wrote. Every ALLOWED upload in a workflow is listed here.
NAMED = {
    ('.github/workflows/release-send.yml', 'handover'): ['ho/*.zip', 'ho/handover.json', 'ho/handover.env'],
    ('.github/workflows/release-send.yml', 'sent'): ['ho/sent', 'ho/refused', 'ho/send.txt'],
}


def files():
    return sorted(glob.glob(os.path.join(GH, 'workflows', '*.yml')) + glob.glob(os.path.join(GH, 'workflows', '*.yaml'))
                  + glob.glob(os.path.join(GH, 'actions', '*', 'action.yml')) + glob.glob(os.path.join(GH, 'actions', '*', 'action.yaml')))


def steps(path):
    with open(path, encoding='utf-8') as f:
        y = yaml.safe_load(f) or {}
    if 'runs' in y:
        yield from (y['runs'].get('steps') or [])
    for job in (y.get('jobs') or {}).values():
        yield from (job.get('steps') or [])


def rel(path):
    return os.path.relpath(path, DOCS)


class EveryUpload(unittest.TestCase):
    def test_every_upload_is_sealed_or_allowed_with_a_reason(self):
        bad, seen = [], set()
        for p in files():
            for st in steps(p):
                uses = str(st.get('uses') or '')
                w = st.get('with') or {}
                if uses.startswith('actions/upload-artifact'):
                    k = (rel(p), str(w.get('name', '')))
                    if k in ALLOWED:
                        seen.add(k)
                    else:
                        bad.append('%s: upload-artifact %r (step %r) is neither sealed nor allowed' % (k[0], k[1], st.get('name')))
                elif uses in (UP, DOWN) or uses in WRAPS:
                    # sm-agent-job-split: an action that wraps the two (agent-handoff, agent-land) passes its own key input on; its callers pass the key
                    wrapped = rel(p) in WRAP_FILES and str(w.get('key', '')) == '${{ inputs.key }}'
                    if str(w.get('key', '')) != KEY and not wrapped:
                        bad.append('%s: %s %r without key %s' % (rel(p), uses, w.get('name') or w.get('pattern'), KEY))
        self.assertEqual(bad, [], '\n'.join(bad))
        self.assertEqual(sorted(set(ALLOWED) - seen), [], 'an allowlisted upload no longer exists: take it off ALLOWED')
        for k, why in ALLOWED.items():
            self.assertGreater(len(why), 40, k)

    def test_an_allowed_upload_takes_named_files_only(self):   # sm-sealed-followups (2): never a folder
        got = {}
        for p in files():
            for st in steps(p):
                if str(st.get('uses') or '').startswith('actions/upload-artifact'):
                    w = st.get('with') or {}
                    got[(rel(p), str(w.get('name', '')))] = [x.strip() for x in str(w.get('path', '')).splitlines() if x.strip()]
        for k in ALLOWED:
            if k[0].startswith('.github/workflows/'):
                self.assertIn(k, NAMED, '%s %r: an allowed upload names its files in NAMED' % k)
        for k, want in NAMED.items():
            self.assertEqual(got.get(k), want, '%s %r uploads other paths than its named files' % k)
            for x in want:
                self.assertFalse(x.endswith('/') or '**' in x, '%s %r: %s is a folder' % (k[0], k[1], x))

    def test_release_send_land_reads_only_named_markers(self):   # the sent artifact carries every file land takes from it
        y = yaml.safe_load(open(os.path.join(GH, 'workflows', 'release-send.yml'), encoding='utf-8'))
        land = '\n'.join(str(st.get('run') or '') for st in y['jobs']['land']['steps'])
        self.assertIn('for m in sent refused;', land)
        for m in ('sent', 'refused'):
            self.assertIn('ho/' + m, NAMED[('.github/workflows/release-send.yml', 'sent')])

    def test_the_sent_reason_tells_the_truth_about_its_secret(self):   # sm-sealed-followups (1)
        why = ALLOWED[('.github/workflows/release-send.yml', 'sent')]
        self.assertNotIn('holds no secret', why)
        self.assertIn('MIRROR_READ_TOKEN', why)
        y = yaml.safe_load(open(os.path.join(GH, 'workflows', 'release-send.yml'), encoding='utf-8'))
        send = yaml.safe_dump(y['jobs']['send'])
        self.assertIn('secrets.MIRROR_READ_TOKEN', send)   # the reason's claim: the secret is in the job, at its setup step only
        self.assertEqual(send.count('secrets.'), 1)
        rs = open(os.path.join(DOCS, 'tools', 'page-audit', 'release_send.py'), encoding='utf-8').read()
        self.assertIn("re.search(r'TOKEN|SECRET', k)", rs)   # and cmd_send drops it from the tests' environment

    def test_a_sealed_artifact_is_never_read_with_a_plain_download(self):
        bad = []
        for p in glob.glob(os.path.join(GH, 'workflows', '*.yml')):
            sealed_names = set()
            for st in steps(p):
                if st.get('uses') == UP:
                    sealed_names.add(str(st['with']['name']).split('${{')[0])
            for st in steps(p):
                w = st.get('with') or {}
                if str(st.get('uses') or '').startswith('actions/download-artifact'):
                    n = str(w.get('name') or w.get('pattern') or '').split('${{')[0].rstrip('*')
                    if any(s.startswith(n) or n.startswith(s) for s in sealed_names if s and n):
                        bad.append('%s: download-artifact %r reads a sealed artifact (use %s)' % (rel(p), n, DOWN))
        self.assertEqual(bad, [], '\n'.join(bad))

    def test_the_named_workflows_are_sealed(self):   # the No-go's list (moves 1239/1240)
        want = {'pm-run.yml': ['batches', 'groups', 'plans', 'verdicts-', 'review'], 'pm-run-deliver.yml': ['pm-deliver-'],   # sm-agent-job-split r2
                'beforeafter.yml': ['ba-before-', 'ba-after-'], 'site-checks.yml': ['screenshots'], 'search-probe.yml': ['layout-shots'],
                'live-read.yml': [], 'pm-task.yml': []}
        for wf, names in want.items():
            got = {str(st['with']['name']).split('${{')[0] for st in steps(os.path.join(GH, 'workflows', wf)) if st.get('uses') == UP}
            self.assertTrue(got, wf)
            for n in names:
                self.assertIn(n, got, wf)


def run_script(script, env, cwd):
    out = os.path.join(cwd, 'gh_output')
    open(out, 'a').close()
    p = subprocess.run(['bash', '-eo', 'pipefail', '-c', script], cwd=cwd, env=dict(os.environ, GITHUB_OUTPUT=out, **env),
                       capture_output=True, text=True, timeout=60)
    with open(out) as f:
        return p, f.read()


def action_steps(name):
    with open(os.path.join(GH, 'actions', name, 'action.yml'), encoding='utf-8') as f:
        return yaml.safe_load(f)['runs']['steps']


class RoundTrip(unittest.TestCase):
    """sealed-upload's seal step, then sealed-download's open step: the same tree a plain upload and download gave."""

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(); self.w = self.tmp.name
        self.rt = os.path.join(self.w, 'rt'); os.makedirs(self.rt)

    def tearDown(self):
        self.tmp.cleanup()

    def write(self, p, s='x'):
        p = os.path.join(self.w, p); os.makedirs(os.path.dirname(p), exist_ok=True)
        with open(p, 'w') as f:
            f.write(s)

    def seal(self, name, paths, key='k3y'):
        p, out = run_script(action_steps('sealed-upload')[0]['run'], dict(LIVE_READ_KEY=key, PATHS=paths, NAME=name, RUNNER_TEMP=self.rt), self.w)
        self.assertEqual(p.returncode, 0, p.stderr)
        return out

    def open_into(self, dest, key='k3y'):
        dl = os.path.join(self.w, 'dl'); os.makedirs(dl, exist_ok=True)
        for f in os.listdir(os.path.join(self.rt, 'sealed')):   # as download-artifact (a pattern) lays them: one folder per artifact
            os.makedirs(os.path.join(dl, f), exist_ok=True)
            os.replace(os.path.join(self.rt, 'sealed', f), os.path.join(dl, f, f))
        return run_script(action_steps('sealed-download')[2]['run'], dict(LIVE_READ_KEY=key, DL=dl, OUT=os.path.join(self.w, dest)), self.w)[0]

    def tree(self, d):
        d = os.path.join(self.w, d)
        return sorted(os.path.relpath(os.path.join(r, f), d) for r, _, fs in os.walk(d) for f in fs)

    def test_a_folder_comes_back_as_its_contents(self):   # pm-run: path batches/ -> download path batches -> batches/b1.json
        self.write('batches/b1.json', 'Private ticket text'); self.write('batches/b2.json')
        self.assertIn('ok=1', self.seal('batches', 'batches/\n'))
        with open(os.path.join(self.rt, 'sealed', 'batches.tgz.enc'), 'rb') as f:
            self.assertNotIn(b'Private', f.read())
        p = self.open_into('got')
        self.assertEqual(p.returncode, 0, p.stderr)
        self.assertEqual(self.tree('got'), ['b1.json', 'b2.json'])

    def test_several_paths_keep_their_folders(self):   # beforeafter: ba-*.json and ba-shots/ -> before/ba-held.json, before/ba-shots/before/
        self.write('ba-before-1.json'); self.write('ba-held.json'); self.write('ba-shots/before/home-390.png')
        self.seal('ba-before-7', 'ba-before-1.json\nba-held.json\nba-missing.json\nba-shots/\n')
        self.assertEqual(self.open_into('before').returncode, 0)
        self.assertEqual(self.tree('before'), ['ba-before-1.json', 'ba-held.json', 'ba-shots/before/home-390.png'])

    def test_a_pattern_merges_every_artifact(self):   # verdicts-* merged into verdicts/
        self.write('verdicts/b1.json'); self.seal('verdicts-1', 'verdicts/')
        os.remove(os.path.join(self.w, 'verdicts', 'b1.json')); self.write('verdicts/batch.cost')
        self.seal('verdicts-batch', 'verdicts/')
        self.assertEqual(self.open_into('v').returncode, 0)
        self.assertEqual(self.tree('v'), ['b1.json', 'batch.cost'])

    def test_an_absolute_file_comes_back_by_its_name(self):   # pm-deliver: the call's execution_file
        self.write('runner/claude-execution-output.json', '{"steps": "private"}')
        self.seal('pm-deliver-1', os.path.join(self.w, 'runner', 'claude-execution-output.json'))
        self.assertEqual(self.open_into('x').returncode, 0)
        self.assertEqual(self.tree('x'), ['claude-execution-output.json'])

    def test_a_wrong_key_fails_closed(self):
        self.write('plans/p1.json'); self.seal('plans', 'plans/')
        self.assertNotEqual(self.open_into('p', key='wrong').returncode, 0)

    def test_no_key_uploads_nothing_and_opens_nothing(self):
        self.write('groups/g1.json')
        self.assertNotIn('ok=1', self.seal('groups', 'groups/', key=''))
        p, _ = run_script(action_steps('sealed-download')[0]['run'], dict(LIVE_READ_KEY='', RUNNER_TEMP=self.rt), self.w)
        self.assertNotEqual(p.returncode, 0)
        self.assertIn("LIVE_READ_KEY isn't set", p.stdout)

    def test_nothing_to_seal_uploads_nothing(self):
        self.assertNotIn('ok=1', self.seal('shots', 'shots/\n'))


if __name__ == '__main__':
    unittest.main()
