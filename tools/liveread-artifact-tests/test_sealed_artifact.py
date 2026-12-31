#!/usr/bin/env python3
"""tools/liveread-artifact-tests/test_sealed_artifact.py — sm-liveread-artifact (support move 1236): the repository is public, so a live
read's artifact is uploaded only sealed to LIVE_READ_KEY (.github/actions/sealed-upload), never readable, and nothing without the key.
The action's own script seals a sample live-read/ folder here; sealed.py and live_read_words.py --open read it back only with the key.
  python3 tools/liveread-artifact-tests/test_sealed_artifact.py   (needs bash, tar, openssl)
"""
import io, os, re, subprocess, sys, tempfile, unittest, zipfile

import yaml

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, PA)
import sealed  # noqa: E402
import live_read_words as lrw  # noqa: E402

ACTION = os.path.join(DOCS, '.github', 'actions', 'sealed-upload', 'action.yml')
SECRET = 'Jane Private · TRV-20261231-7 · Founder direction'


def seal_step():
    with open(ACTION, encoding='utf-8') as f:
        return yaml.safe_load(f)['runs']['steps'][0]['run']


def run_seal(work, key):
    out = os.path.join(work, 'gh_output'); open(out, 'w').close()
    env = dict(os.environ, LIVE_READ_KEY=key, PATHS='live-read/\nmissing-file.json\n', NAME='live-read', RUNNER_TEMP=work, GITHUB_OUTPUT=out)
    p = subprocess.run(['bash', '-e', '-c', seal_step()], cwd=work, env=env, capture_output=True, text=True, timeout=60)
    with open(out) as f:
        return p, f.read()


class Sealed(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(); self.w = self.tmp.name
        os.makedirs(os.path.join(self.w, 'live-read'))
        for n in ('board-1280.txt', 'queue.json', 'report.txt', 'ticket-thread.txt'):
            with open(os.path.join(self.w, 'live-read', n), 'w') as f:
                f.write(SECRET + ' ' + n)

    def tearDown(self):
        self.tmp.cleanup()

    def test_the_action_seals_and_only_the_key_opens_it(self):
        p, out = run_seal(self.w, 'k3y-for-the-test')
        self.assertEqual(p.returncode, 0, p.stderr)
        self.assertIn('ok=1', out)
        enc = os.path.join(self.w, 'sealed', 'live-read.tgz.enc')
        with open(enc, 'rb') as f:
            blob = f.read()
        self.assertNotIn(b'Jane', blob); self.assertNotIn(b'TRV-', blob)
        self.assertEqual(os.listdir(os.path.join(self.w, 'sealed')), ['live-read.tgz.enc'])   # the one file uploaded
        files = sealed.unseal(blob, 'k3y-for-the-test')
        self.assertEqual(sorted(files), ['board-1280.txt', 'queue.json', 'report.txt', 'ticket-thread.txt'])
        self.assertTrue(files['report.txt'].startswith(SECRET.encode()))
        for key in ('wrong', ''):
            with self.assertRaises(sealed.SealError):
                sealed.unseal(blob, key)
        z = io.BytesIO()
        with zipfile.ZipFile(z, 'w') as zf:
            zf.writestr('live-read.tgz.enc', blob)
        with open(os.path.join(self.w, 'art.zip'), 'wb') as f:
            f.write(z.getvalue())
        os.environ['LIVE_READ_KEY'] = 'k3y-for-the-test'
        try:
            self.assertEqual(lrw.main(['--open', os.path.join(self.w, 'art.zip'), '--out', os.path.join(self.w, 'o')]), 0)
        finally:
            del os.environ['LIVE_READ_KEY']
        self.assertEqual(sorted(os.listdir(os.path.join(self.w, 'o'))), ['board-1280.txt', 'queue.json', 'report.txt', 'ticket-thread.txt'])

    def test_without_the_key_nothing_is_uploaded(self):
        p, out = run_seal(self.w, '')
        self.assertEqual(p.returncode, 0, p.stderr)
        self.assertIn("LIVE_READ_KEY isn't set: nothing uploaded", p.stdout)
        self.assertNotIn('ok=1', out)
        self.assertFalse(os.path.exists(os.path.join(self.w, 'sealed')))

    def test_no_workflow_uploads_live_data_readable(self):
        for wf in ('live-read.yml', 'pm-task.yml'):
            with open(os.path.join(DOCS, '.github', 'workflows', wf), encoding='utf-8') as f:
                y = yaml.safe_load(f)
            for job in y['jobs'].values():
                for st in job.get('steps', []):
                    paths = str((st.get('with') or {}).get('path', ''))
                    if 'live-read' in paths or 'execution_file' in paths:
                        self.assertEqual(st.get('uses'), './.github/actions/sealed-upload', (wf, st.get('name')))
                        self.assertEqual(st['with'].get('key'), '${{ secrets.LIVE_READ_KEY }}')
        with open(os.path.join(DOCS, '.github', 'workflows', 'pm-task.yml'), encoding='utf-8') as f:
            self.assertIn('LIVE_READ_KEY: ${{ secrets.LIVE_READ_KEY }}', f.read())   # the verifier's read opens it, then deletes it


if __name__ == '__main__':
    unittest.main()
