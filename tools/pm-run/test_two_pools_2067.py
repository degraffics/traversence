"""#2067 r5b: the two-pool rule (decisions/0183 note 8). When the plan (subscription) pool is out, a step the Batch lane can run goes
to 'batch' and only a step that needs a builder's tools waits; a plan-pool-out run records "route: batch", not a failure.
The pattern is 2026-12-17 14:49-17:00 UTC: pm-runs 50082144872 and 50083129794 failed with is_error and an empty modelUsage."""
import datetime, json, os, subprocess, sys

import yaml

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, HERE)
import triage as T  # noqa: E402

NOW = datetime.datetime(2026, 12, 17, 14, 50, tzinfo=datetime.timezone.utc)
# the 14:49 pattern: claude-code-action's result, "subtype success with is_error:true", no model used
EMPTY = [{'type': 'system', 'subtype': 'init'},
         {'type': 'result', 'subtype': 'success', 'is_error': True, 'result': '', 'total_cost_usd': 0, 'modelUsage': {}}]
USED = [{'type': 'result', 'subtype': 'success', 'is_error': False, 'result': 'done', 'modelUsage': {'claude-opus-5-5': {'outputTokens': 10}}}]
SITE_FREE = {'claude_capacity': {'ok': True, 'session': '', 'routes': {
    'triage': {'routine': {'route': 'agent', 'because': 'an agent run may start now'}},
    'plan': {'routine': {'route': 'agent', 'because': 'free'}},
    'build': {'routine': {'route': 'agent', 'because': 'free'}},
    'verify': {'routine': {'route': 'code', 'because': 'no AI'}}}}}


def test_the_1449_pattern_marks_the_plan_pool_out():
    out, why, _ = T.plan_out_of(EMPTY)
    assert out and 'empty modelUsage' in why
    assert T.plan_out_of(USED) == (False, 'used', '')
    rej = [{'type': 'rate_limit_event', 'rate_limit_info': {'status': 'rejected', 'rateLimitType': 'five_hour', 'resetsAt': 1797537600}}] + EMPTY
    out, why, resets = T.plan_out_of(rej)
    assert out and resets.startswith('2026-12-') and 'rejected' in why


def test_route_sends_a_batchable_step_to_batch_when_the_plan_pool_is_out():
    st, out, _ = T.plan_out_state(EMPTY, 50083129794, 'triage', now=NOW)
    assert out and st['until'] == '2026-12-17T15:50:00Z'
    plan = T.plan_pool(st, now=NOW + datetime.timedelta(minutes=5))
    assert plan[0]
    for step in ('triage', 'plan'):
        r, why = T.route(SITE_FREE, step, plan=plan)
        assert r == 'batch' and 'plan pool is out' in why and '0183 note 8' in why
    r, why = T.route(SITE_FREE, 'build', plan=plan)
    assert r == 'wait' and "builder's tools" in why
    assert T.route(SITE_FREE, 'verify', plan=plan)[0] == 'code', 'a code-only step never waits on a pool'
    rs, ok = T.routes(SITE_FREE, 'deliver', plan=plan)
    assert rs['build'][0] == 'wait' and rs['plan'][0] == 'batch' and ok


def test_pool_in_or_expired_leaves_the_sites_route():
    assert T.route(SITE_FREE, 'triage') == ('agent', 'an agent run may start now')
    st, _, _ = T.plan_out_state(EMPTY, 1, 'triage', now=NOW)
    assert T.plan_pool(st, now=NOW + datetime.timedelta(minutes=61)) == (False, '')
    cleared, out, _ = T.plan_out_state(USED, 2, 'build', now=NOW, prev=st)
    assert cleared['out'] is False and not out and T.plan_pool(cleared) == (False, '')
    assert T.plan_out_state(USED, 2, 'build', now=NOW, prev=None)[0] is None


def test_plan_out_cli_records_route_batch_not_a_failure(tmp_path):
    ex = tmp_path / 'exec.json'; ex.write_text(json.dumps(EMPTY))
    state = tmp_path / 'plan-pool.json'
    p = subprocess.run([sys.executable, os.path.join(HERE, 'triage.py'), 'plan-out', str(ex), '--run', '50083129794', '--step', 'triage',
                        '--plan-state', str(state)], capture_output=True, text=True)
    assert p.returncode == 0, p.stderr
    assert 'out=1' in p.stdout and 'route=batch' in p.stdout
    assert json.load(open(state))['out'] is True
    p = subprocess.run([sys.executable, os.path.join(HERE, 'triage.py'), 'routes', os.devnull, '200', '--mode', 'triage', '--plan-state', str(state)],
                       capture_output=True, text=True)
    assert p.returncode == 0


def test_pm_run_wiring():
    w = yaml.safe_load(open(os.path.join(DOCS, '.github/workflows/pm-run.yml')))
    cap = next(s for s in w['jobs']['read']['steps'] if s.get('id') == 'cap')
    assert '--plan-state' in cap['run']
    lane = next(s for s in w['jobs']['read']['steps'] if s.get('id') == 'lane')
    assert 'plan_state' in lane['run']
    tri = w['jobs']['triage-land']   # sm-agent-job-split: the pool and the verdicts' check run in the pusher, with main's code
    po = next(s for s in tri['steps'] if s.get('id') == 'pool')
    assert 'triage.py plan-out' in po['run'] and '--commit' in po['run']
    chk = next(s for s in tri['steps'] if s.get('name', '').startswith("The verdicts' check"))
    assert "steps.pool.outputs.out != '1'" in chk['if']
    assert tri['permissions']['contents'] == 'write' and tri['permissions']['actions'] == 'write'
