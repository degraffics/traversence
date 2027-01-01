"""#2067 r6: the plan slot takes the next candidate (move 17277), the plan step skips Confirmation (move 17500), and the terms lock's
--why (decisions/0183 §2). Chain tests: each fails on main before r6 and passes with it.

(2) pm-run 50109067020's plan job dropped #2090 (taken since the read) and planned nothing, while the expedited #2109 waited: the read
handed it one group. lock.py now hands each plan file it takes the next candidates no other run holds (`next`), and the job takes the
first whose tickets nobody took (triage.py plan-take).
(3) #215, #274 and #1121 were Audit tickets a counted "already done" put at the Work stage Confirmation; the read's Audit check came
before its Confirmation check, so each run planned them again and asked the session manager (moves 17176, 17408-17410). A take since
the read also held only at Confirmation (an operator-precedence slip). Now Confirmation is skipped first, and a take holds at every stage.
"""
import argparse, json, os, sys, tempfile
import yaml

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, HERE)
sys.path.append(os.path.join(HERE, '..', 'page-audit'))
import triage as T  # noqa: E402
import lock as L  # noqa: E402
import importlib.util  # noqa: E402

_spec = importlib.util.spec_from_file_location('tv_queue_r6', os.path.join(HERE, '..', 'page-audit', 'queue.py'))
Q = importlib.util.module_from_spec(_spec); _spec.loader.exec_module(Q)


def grp(name, *ids):
    return {'group': name, 'priority': 'P2', 'tickets': [{'id': i, 'title': 't%d' % i} for i in ids]}


TAKE_2090 = {'session': 'Builder (session_x)', 'id': 2090, 'take': True, 'n': 1}


# ---- (2) the plan slot -----------------------------------------------------------------------------------------------------------

def test_plan_take_takes_the_next_candidate_when_its_own_were_taken():
    g = dict(grp('report', 2090), next=[grp('expedited', 2109), grp('later', 300)])
    g2, left, took = T.plan_take(g, [TAKE_2090], '50109067020')
    assert left == [(2090, 'taken by Builder (session_x)')]
    assert took == 'expedited' and [t['id'] for t in g2['tickets']] == [2109], 'the slot goes to the next candidate, not unused'
    assert [x['group'] for x in g2['next']] == ['later']


def test_plan_take_keeps_its_own_when_one_is_free():
    g = dict(grp('report', 2090, 2091), next=[grp('expedited', 2109)])
    g2, left, took = T.plan_take(g, [TAKE_2090], 'r')
    assert took == '' and [t['id'] for t in g2['tickets']] == [2091] and left == [(2090, 'taken by Builder (session_x)')]


def test_plan_take_skips_a_next_candidate_another_run_locked_or_took():
    g = dict(grp('a', 1), next=[grp('b', 2), grp('c', 3), grp('d', 4)])
    moves = [dict(TAKE_2090, id=1), {'session': 'Project Manager (pm-run 77, plan 000)', 'id': 3, 'n': 2,
                                     'record': {'kind': 'decision', 'body': 'PM plan (#2035): route: agent, because …'}}]
    locks = {'locks': [{'run': '55', 'tickets': [2], 'files': []}]}
    g2, left, took = T.plan_take(g, moves, 'me', locks)
    assert took == 'd' and [t['id'] for t in g2['tickets']] == [4]
    assert dict(left) == {1: 'taken by Builder (session_x)', 2: 'locked by pm-run 55', 3: 'pm-run 77 has it (Project Manager (pm-run 77, plan 000)), not ended'}


def test_plan_take_with_nothing_left_is_empty():
    g2, left, took = T.plan_take(dict(grp('a', 1), next=[]), [dict(TAKE_2090, id=1)], 'me')
    assert g2['tickets'] == [] and took == ''


def test_plan_take_cli_writes_the_group_and_its_lines(capsys):
    with tempfile.TemporaryDirectory() as d:
        p = os.path.join(d, 'p000.json'); m = os.path.join(d, 'moves.json')
        json.dump(dict(grp('report', 2090), next=[grp('expedited', 2109)]), open(p, 'w'))
        json.dump({'moves': [TAKE_2090]}, open(m, 'w'))
        assert T.main(['plan-take', p, '--run', '1', '--moves', m]) == 0
        out = capsys.readouterr().out
        assert 'left=2090\ttaken by Builder (session_x)' in out and 'took_next=expedited' in out and 'ids=2109' in out
        assert [t['id'] for t in json.load(open(p))['tickets']] == [2109]


def test_lock_hands_the_next_candidates_to_its_plan_file():
    with tempfile.TemporaryDirectory() as d:
        names = []
        for k, g in enumerate([grp('a', 1), grp('b', 2), grp('c', 3), grp('d', 4)]):
            n = os.path.join(d, 'p%03d.json' % k); json.dump(g, open(n, 'w')); names.append(n)
        cands = [('plan', n, json.load(open(n))) for n in names]
        assert L.spare_next(cands, [names[0]], {names[1]: 'held by pm-run 9'}) == 2
        assert [x['group'] for x in json.load(open(names[0]))['next']] == ['c', 'd'], 'the held one is never handed on; at most NEXT_MAX'


def test_pm_run_plan_job_uses_plan_take():
    wf = yaml.safe_load(open(os.path.join(ROOT, '.github', 'workflows', 'pm-run-plan.yml')))   # sm-agent-job-split: pm-run's plan calls it
    run = '\n'.join(s.get('run', '') for s in wf['jobs']['plan-start']['steps'])
    assert 'triage.py plan-take "$P"' in run and '--locks releases/pm-locks.json' in run and 'takes its next candidate' in run
    assert 'triage.py taken "$i"' not in run, 'the per-ticket drop is plan-take now'


# ---- (3) the plan step skips Confirmation ------------------------------------------------------------------------------------------

def _dg(tickets, verdicts, moves=None):
    with tempfile.TemporaryDirectory() as tmp:
        rd = os.path.join(tmp, 'run-1'); os.makedirs(rd)
        json.dump({'tickets': verdicts}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        plans = []
        groups, skipped = T.do_groups({'tickets': tickets}, tmp, most=0, plans=plans, moves=moves, run='me')
        return groups, skipped, plans


def test_215_an_audit_ticket_at_confirmation_is_never_planned():
    t215 = {'id': 215, 'title': 'Release #405 was stopped', 'what': 'Release #405 was stopped', 'ticket': 'audit', 'stage': 'Confirmation',
            'stage_key': 'confirmation', 'goal': '', 'done_when': '', 'in_scope': '', 'history': []}
    groups, skipped, plans = _dg([t215], [{'id': 215, 'verdict': 'do', 'priority': 'P2', 'group': 'g'}])
    assert plans == [] and groups == [] and skipped == {'at Confirmation': 1}
    assert T.at_confirmation(t215) and not T.at_confirmation({'ticket': 'audit', 'stage_key': 'confirmed'}), "an Audit ticket's own Confirmed is not it"


def test_a_take_since_the_read_holds_at_planning_too():
    t = {'id': 500, 'title': 'w', 'what': 'w', 'ticket': 'work', 'stage': 'Planning', 'stage_key': 'planning', 'goal': '', 'done_when': '', 'in_scope': '', 'history': []}
    groups, skipped, plans = _dg([t], [{'id': 500, 'verdict': 'do', 'priority': 'P2', 'group': 'g'}], moves=[dict(TAKE_2090, id=500)])
    assert plans == [] and skipped == {'held': 1}


# ---- (1) the terms lock's why ------------------------------------------------------------------------------------------------------

def _a(**k):
    base = dict(cmd='', id='2067', arg=None, live_only=None, adds='', note=None, scope=None, brief=None, why=None, as_='Builder (test)', local=True)
    base.update(k)
    return argparse.Namespace(**base)


def test_queue_py_carries_the_why_of_a_terms_change(tmp_path, monkeypatch):
    # r6f: its ticket check read the live list in git (#2067 is at Confirmation there); it reads its own list now
    import ticket
    os.makedirs(tmp_path / 'site-audit' / 'results')
    json.dump({'requests': [{'id': 2067, 'what': 'The deciding PM', 'stage': 'planning', 'ticket': 'work'}]},
              open(tmp_path / 'site-audit' / 'results' / 'build-requests.json', 'w'))
    monkeypatch.setattr(ticket, 'DOCS', str(tmp_path))
    monkeypatch.setenv('TICKET_DOCS', str(tmp_path))
    m = Q.move_of(_a(local=False, cmd='goal', arg='Jason\'s tickets move to live on their own', why='the Plan gate\'s goal named the wrong outcome'))
    assert m['goal'].startswith('Jason') and m['terms_why'] == "the Plan gate's goal named the wrong outcome"
    m = Q.move_of(_a(local=False, cmd='plan', scope='app/lib/GaugeTasks.php', why='widened at Plan: the lock lives in fromGit'))
    assert m['terms_why'].startswith('widened') and m['scope'] == 'app/lib/GaugeTasks.php'
    assert 'terms_why' not in Q.move_of(_a(local=False, cmd='goal', arg='x')), 'no why: none sent (the site then refuses a rewrite past Planning)'
