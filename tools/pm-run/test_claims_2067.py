"""#2067 r2e-c: a ticket whose scope another holder claims waits on that claim's end, and the next group goes (the live case: pm-run
49979285494 took #905 while session ...Bao6 held TaskCall::decide; send.py refused it and the whole PM stopped from 04:58 UTC)."""
import datetime, json, os, sys, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
import triage as T

S = 'session_01CXLi5iBao6s6GKf3Wf2qvN'
L = lambda tid, *ls: [['2026-12-17', 'x', 'Task #%d · %s' % (tid, l)] for l in ls]


def iso(h):
    return (datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(hours=h)).strftime('%Y-%m-%dT%H:%M:%SZ')


def docs_with(tmp, claims):
    os.makedirs(os.path.join(tmp, 'releases'), exist_ok=True)
    json.dump({'about': 'test', 'claims': claims, 'lapsed': []}, open(os.path.join(tmp, 'releases', 'checkouts.json'), 'w'))
    return tmp


def claim(path, fns, session, why, h=3, kind='change'):
    return {'path': path, 'functions': fns, 'kind': kind, 'session': session, 'why': why, 'since': iso(-1), 'expires': iso(h), 'release': '', 'callers': {}}


T905 = {'id': 905, 'title': 'TaskCall: a question is the next step', 'stage': 'Building', 'goal': 'g', 'done_when': 'd',
        'in_scope': 'app/lib/TaskCall.php, app/lib/DraftCheck.php, tools/pm-task/task-call-test.php, tools/pm-task/test_outcome.py', 'history': []}
TA = {'id': 757, 'title': 'The queue behind it', 'stage': 'Building', 'goal': 'g', 'done_when': 'd', 'in_scope': 'site-audit/payments-checklist.md; app/lib/QuickBooksPay.php', 'history': []}


def test_scope_held_reads_the_claims_as_site_paths_and_skips_its_own_and_ended_holders():
    with tempfile.TemporaryDirectory() as tmp:
        d = docs_with(tmp, [claim('sync-app/lib/TaskCall.php', ['decide'], S, '#2067 · the system learns'),
                            claim('sync-app/lib/QuickBooksPay.php', [], 'Builder (pm-run 49960837285, group 000)', '#151 · an ended run'),
                            claim('app/lib/DraftCheck.php', [], 'Builder (pm-run 49979285494, group 000)', '#905 · its own earlier run')])
        h = T.scope_held(T905, docs=d, run_state=lambda r: 'completed')
        assert h.startswith('app/lib/TaskCall.php::decide held by %s for #2067: ' % S), h
        assert T.scope_held(TA, docs=d, run_state=lambda r: 'completed') == '', 'an ended run\'s claim holds nothing'
        assert T.scope_held(TA, docs=d, run_state=lambda r: 'in_progress').startswith('app/lib/QuickBooksPay.php held by Builder (pm-run 49960837285'), 'a going run holds'
        assert T.scope_held(dict(T905, id=2067), docs=d, run_state=lambda r: 'completed') == '', 'its own ticket\'s claim never holds it'
        assert T.scope_held(T905, mine=(S,), docs=d, run_state=lambda r: 'completed') == '', 'its earlier runs (freed at the re-take) hold nothing'
        assert T.scope_held(dict(T905, in_scope='decisions/0183.md'), docs=d) == '', 'no site file in its scope: nothing held'


def test_905_waits_on_the_claim_and_the_next_group_goes_with_one_note():
    with tempfile.TemporaryDirectory() as tmp:
        rd = os.path.join(tmp, 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 905, 'verdict': 'do', 'group': 'Task calls', 'priority': 'P2', 'scope': 'ok', 'done_when': 'ok'},
                               {'id': 757, 'verdict': 'do', 'group': 'Payments', 'priority': 'P3', 'scope': 'ok', 'done_when': 'ok'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        held = lambda t, mine: 'app/lib/TaskCall.php::decide held by %s for #2067: it holds it until 08:52' % S if int(t['id']) == 905 else ''
        acts = []
        gs, sk = T.do_groups({'tickets': [T905, TA]}, tmp, most=1, acts=acts, held=held)
        assert [t['id'] for t in gs[0]['tickets']] == [757] and sk.get('held') == 1, (gs, sk)
        assert len(acts) == 1 and acts[0]['id'] == 905 and acts[0]['note'].startswith(T.HELD_NOTE + 'not taken now: app/lib/TaskCall.php::decide held by ' + S), acts
        t2 = dict(T905, history=L(905, 'Project Manager (pm-run 1) decided: ' + acts[0]['note']))
        acts = []
        T.do_groups({'tickets': [t2, TA]}, tmp, most=1, acts=acts, held=held)
        assert acts == [], 'said once per holder'
        gs, sk = T.do_groups({'tickets': [T905, TA]}, tmp, most=0, held=lambda t, mine: '')
        assert [g['tickets'][0]['id'] for g in gs] == [905, 757] and 'held' not in sk, 'the claim back: #905 goes first again'
        gs, sk = T.do_groups({'tickets': [T905, TA]}, tmp, most=0)
        assert [g['tickets'][0]['id'] for g in gs] == [905, 757], 'no holder check given: as before'


def test_905_retake_after_its_send_refusal_once_the_claim_is_back():
    """#905's second delivery ended on send.py's refusal; with the claim back, its re-take is 'again' (taken first, its zip rebuilt)."""
    h = L(905, 'Project Manager (pm-run 49977307408) decided: ' + T.DELIVER + 'pm-run 49977307408 delivers it now',
          'Builder (pm-run 49977307408, group 000) result: PM delivery run 49977307408: failed · no claim for #905',
          'Project Manager (pm-run 49979285494) decided: ' + T.DELIVER + 'pm-run 49979285494 delivers it now',
          'Builder (pm-run 49979285494, group 000) result: PM delivery run 49979285494: question · send.py refused: %s\'s #2067 r2e claim on TaskCall::decide holds until 2026-12-17T08:52Z; re-take #905 after it ends' % S)
    st, why = T.delivery(dict(T905, history=h), held=lambda text, mine: '')
    assert st == 'again' and 'send.py stopped on held files' in why, (st, why)


if __name__ == '__main__':
    n = 0
    for k, f in list(globals().items()):
        if k.startswith('test_'):
            f(); n += 1; print('ok', k)
    print('%d of %d passed' % (n, n))
