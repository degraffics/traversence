"""#2182: pm-run with tickets= naming expedited tickets plans or delivers them, or records why not on each ticket."""
import os, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import triage as T

OK = {'goal': 'g', 'done_when': 'd', 'in_scope': 's', 'title': 't', 'stage': 'Building'}


def run(tickets, only, plans=None):
    acts = []
    with tempfile.TemporaryDirectory() as tmp:
        gs, sk = T.do_groups({'tickets': tickets}, tmp, most=0, only=only, plans=plans, acts=acts)
    return gs, sk, acts


def test_named_expedited_at_confirmation_gets_a_reason():
    t = dict(OK, id=7001, expedited='Jason 2026-12-16', stage='Confirmation', history=[])
    gs, sk, acts = run([t], {7001})
    assert not gs and [a['id'] for a in acts] == [7001] and 'Confirmation' in acts[0]['note']


def test_named_expedited_held_by_a_session_gets_a_reason_once():
    t = dict(OK, id=7002, expedited='Jason', session='abc', history=[])
    gs, sk, acts = run([t], {7002})
    assert not gs and len(acts) == 1 and 'a session has it' in acts[0]['note']
    t2 = dict(t, history=[['2026-12-17', 'x', 'Task #7002 · ' + acts[0]['note']]])
    assert run([t2], {7002})[2] == [], 'the same reason is not written twice'


def test_named_missing_ticket_is_told():
    gs, sk, acts = run([], {7003})
    assert acts and acts[0]['id'] == 7003 and 'not open' in acts[0]['note']


def test_named_ready_ticket_is_delivered_and_unnamed_is_silent():
    a = dict(OK, id=7004, expedited='Jason', history=[])
    b = dict(OK, id=7005, expedited='Jason', session='x', history=[])
    gs, sk, acts = run([a, b], {7004})
    assert [t['id'] for g in gs for t in g['tickets']] == [7004] and acts == []


def test_named_unscoped_is_planned_not_noted():
    t = {'id': 7006, 'title': 't', 'stage': 'Planning', 'expedited': 'Jason', 'history': []}
    ps = []
    gs, sk, acts = run([t], {7006}, plans=ps)
    assert len(ps) == 1 and acts == []
