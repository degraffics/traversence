"""#2067 r2e-d: no step output or event value is pasted into a workflow's shell script; each goes through env.

pm-run 49994301902 (#201): the result step pasted land.py's message into its script as ${{ steps.land.outputs.line }}; the message held
GitHub's refusal "... workflow `.github/workflows/pm-run.yml` without `workflows` permission", bash ran the backticks as a command
("workflows: command not found", exit 127) and the delivery was recorded failed though the builder's work existed. A value pasted into
a script is code; a value read from env is text. Only values the run itself fixes (its id, repository, matrix, job status, a needed job's
result) may be pasted.
"""
import os, re, subprocess, sys, unittest
import yaml

ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
WF = os.path.join(ROOT, '.github', 'workflows')
GUARDED = tuple(sorted(f for f in os.listdir(WF) if f.endswith(('.yml', '.yaml')))) if os.path.isdir(WF) else ()   # every workflow (#2067)
SAFE = re.compile(r'^(github\.(event_name|run_id|run_attempt|repository|repository_owner|server_url|workflow)|matrix\.[\w.-]+|job\.status|'
                  r'job\.services\.[\w-]+\.id|needs\.[\w-]+\.result|runner\.\w+|strategy\.[\w-]+)$')
EXPR = re.compile(r'\$\{\{\s*(.*?)\s*\}\}')


def unsafe(path):
    """[(job, step name or id, expression)] for every ${{ }} in a run: script that isn't a run-fixed value."""
    doc = yaml.safe_load(open(path))
    out = []
    for jn, job in (doc.get('jobs') or {}).items():
        for st in job.get('steps') or []:
            for e in EXPR.findall(st.get('run') or ''):
                if not SAFE.match(e):
                    out.append((jn, st.get('name') or st.get('id') or '?', e))
    return out


class Env(unittest.TestCase):
    def test_no_output_or_event_value_is_pasted_into_a_script(self):
        for f in GUARDED:
            self.assertEqual(unsafe(os.path.join(WF, f)), [], f)

    def test_the_lint_sees_the_live_case(self):
        # the result step as it was in run 49994301902
        tmp = os.path.join(os.path.dirname(os.path.abspath(__file__)), '_wf_2067.yml')
        try:
            open(tmp, 'w').write('jobs:\n  deliver:\n    steps:\n      - run: |\n          landed="${{ steps.land.outputs.line }}"; echo ${{ github.run_id }}\n')
            self.assertEqual(unsafe(tmp), [('deliver', '?', 'steps.land.outputs.line')])
        finally:
            os.remove(tmp)

    def test_a_backtick_in_a_value_read_from_env_stays_text(self):
        msg = 'not landed on main: refusing to allow a GitHub App to create or update workflow `.github/workflows/pm-run.yml` without `workflows` permission'
        # the old way: pasted into the script, the backticks run ("workflows: command not found", exit 127)
        p = subprocess.run(['bash', '-e', '-c', 'landed="%s"; echo "$landed"' % msg], capture_output=True, text=True)
        self.assertNotEqual(p.returncode, 0); self.assertIn('command not found', p.stderr)
        # the new way: through env, the same text is text
        p = subprocess.run(['bash', '-e', '-c', 'landed="$LAND_LINE"; echo "$landed"'], capture_output=True, text=True,
                           env=dict(os.environ, LAND_LINE=msg))
        self.assertEqual(p.returncode, 0, p.stderr); self.assertEqual(p.stdout.strip(), msg)


if __name__ == '__main__':
    if sys.argv[1:] == ['--list']:
        for f in sorted(os.listdir(WF)):
            if f.endswith('.yml'):
                for u in unsafe(os.path.join(WF, f)):
                    print(f, *u, sep=' | ')
    else:
        unittest.main()
