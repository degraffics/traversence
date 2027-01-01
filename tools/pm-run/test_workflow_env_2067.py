"""#2067 r2e-d: no step output or event value is pasted into a workflow's shell script; each goes through env.

pm-run 49994301902 (#201): the result step pasted land.py's message into its script as ${{ steps.land.outputs.line }}; the message held
GitHub's refusal "... workflow `.github/workflows/pm-run.yml` without `workflows` permission", bash ran the backticks as a command
("workflows: command not found", exit 127) and the delivery was recorded failed though the builder's work existed. A value pasted into
a script is code; a value read from env is text. Only values the run itself fixes (its id, repository, matrix, job status, a needed job's
result) may be pasted.
"""
import glob, os, re, subprocess, sys, unittest
import yaml

ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
WF = os.path.join(ROOT, '.github', 'workflows')
ACTIONS = os.path.join(ROOT, '.github', 'actions')
# every workflow (#2067) and every composite action under .github/actions/** (R&Q advisory 2538; sm-main-tests-2)
GUARDED = tuple(sorted([os.path.join(WF, f) for f in os.listdir(WF) if f.endswith(('.yml', '.yaml'))] if os.path.isdir(WF) else [])
                + sorted(glob.glob(os.path.join(ACTIONS, '**', '*.yml'), recursive=True) + glob.glob(os.path.join(ACTIONS, '**', '*.yaml'), recursive=True)))
# The small allowlist (R&Q advisory 2538): values GitHub itself fixes, whose form no person or step output can choose: the run's id and
# number, the commit's sha, the runner's facts; the repository and server names and the event's name (fixed forms, what main pastes);
# a job's status and a needed job's result (success, failure, cancelled, skipped). Nothing else: no event, input, step or job output,
# no free-text name (github.workflow), and a matrix value only where the job's matrix lists it as literal numbers (numeric()).
SAFE = re.compile(r'^(github\.(run_id|run_number|sha|repository|server_url|event_name)|runner\.\w+|job\.status|needs\.[\w-]+\.result)$')
MATRIX = re.compile(r'^matrix\.([\w-]+)$')
EXPR = re.compile(r'\$\{\{\s*(.*?)\s*\}\}', re.S)


def numeric(job, key):
    """True when the job's strategy.matrix.<key> is a literal list of numbers (never an expression such as fromJSON(an output))."""
    m = ((job.get('strategy') or {}).get('matrix'))
    v = m.get(key) if isinstance(m, dict) else None
    return isinstance(v, list) and bool(v) and all(isinstance(x, (int, float)) and not isinstance(x, bool) for x in v)


def _steps(doc):
    """(job name, job, step) for every step: a workflow's jobs, or a composite action's runs.steps."""
    for jn, job in (doc.get('jobs') or {}).items():
        for st in (job or {}).get('steps') or []:
            yield jn, job, st
    runs = doc.get('runs') or {}
    for st in (runs.get('steps') or []) if isinstance(runs, dict) else []:
        yield 'action', {}, st


def unsafe(path):
    """[(job, step name or id, expression)] for every ${{ }} in a run: script that isn't on the allowlist."""
    doc = yaml.safe_load(open(path)) or {}
    out = []
    for jn, job, st in _steps(doc):
        for e in EXPR.findall(st.get('run') or ''):
            mm = MATRIX.match(e)
            if not (SAFE.match(e) or (mm and numeric(job, mm.group(1)))):
                out.append((jn, st.get('name') or st.get('id') or '?', e))
    return out


def _lint(text):
    """unsafe() on a workflow written to a temporary file."""
    import tempfile
    fd, tmp = tempfile.mkstemp(suffix='.yml')
    try:
        os.write(fd, text.encode()); os.close(fd)
        return unsafe(tmp)
    finally:
        os.remove(tmp)


class Env(unittest.TestCase):
    def test_no_output_or_event_value_is_pasted_into_a_script(self):
        self.assertTrue(any(f.startswith(ACTIONS) for f in GUARDED), 'the composite actions are guarded too')
        for f in GUARDED:
            self.assertEqual(unsafe(f), [], os.path.relpath(f, ROOT))

    def test_the_lint_sees_the_live_case(self):
        # the result step as it was in run 49994301902
        self.assertEqual(_lint('jobs:\n  deliver:\n    steps:\n      - run: |\n          landed="${{ steps.land.outputs.line }}"; echo ${{ github.run_id }}\n'),
                         [('deliver', '?', 'steps.land.outputs.line')])

    def test_only_the_small_allowlist_passes(self):
        ok = ['github.run_id', 'github.run_number', 'github.sha', 'github.repository', 'github.server_url', 'github.event_name', 'runner.temp',
              'runner.os', 'job.status', 'needs.read.result']
        bad = ['github.event.before', 'github.head_ref', 'github.base_ref', 'github.workflow', 'github.run_attempt', 'github.repository_owner',
               'github.event.pull_request.title', 'inputs.zips', 'steps.x.outputs.y', 'needs.pick.outputs.pr', 'env.X', 'strategy.job-index',
               'job.services.db.id', 'github.run_id || steps.x.outputs.y', 'format(\'{0}\', github.head_ref)', 'needs.read.result == steps.x.outputs.y']
        run = ''.join('          echo "${{ %s }}"\n' % e for e in ok + bad)
        got = _lint('jobs:\n  j:\n    steps:\n      - name: s\n        run: |\n' + run)
        self.assertEqual([e for _, _, e in got], bad)

    def test_a_matrix_value_passes_only_as_a_literal_number(self):
        wf = 'jobs:\n  j:\n    strategy:\n      matrix:\n        n: %s\n    steps:\n      - run: echo ${{ matrix.n }}\n'
        self.assertEqual(_lint(wf % '[1, 2, 3]'), [])
        for m in ('${{ fromJSON(needs.read.outputs.matrix) }}', '["a; rm -rf /", "b"]', '[1, "2"]', '[true]', '[]'):
            self.assertEqual(_lint(wf % m), [('j', '?', 'matrix.n')], m)
        self.assertEqual(_lint(wf.replace('matrix.n', 'matrix.other') % '[1]'), [('j', '?', 'matrix.other')])

    def test_a_composite_actions_steps_are_read(self):
        got = _lint('runs:\n  using: composite\n  steps:\n    - name: a\n      shell: bash\n      run: cp "${{ inputs.path }}" "${{ runner.temp }}"\n')
        self.assertEqual(got, [('action', 'a', 'inputs.path')])

    def test_an_expression_over_several_lines_is_read(self):
        self.assertEqual(_lint('jobs:\n  j:\n    steps:\n      - run: |\n          echo "${{\n            github.head_ref }}"\n'),
                         [('j', '?', 'github.head_ref')])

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
        for f in GUARDED:
            for u in unsafe(f):
                print(os.path.relpath(f, ROOT), *u, sep=' | ')
    else:
        unittest.main()
