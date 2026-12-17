"""#2067 r6e (move 18504, incident 18503): the blueprint's stages build in order (A #2067, B #2125, C #2126, D #2127). Delivering #2126 is
refused while #2125 is open and allowed once it is Done; a builder's take or start is refused the same way; "hold until #N closes" is a hold."""
import json, os, sys, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
import triage as T
import ticket as K


def tk(i, hist=()):
    return {'id': i, 'title': 'T%d' % i, 'stage': 'Building', 'goal': 'g', 'done_when': 'd', 'in_scope': 'tools/x.py',
            'history': [['2026-12-17', 'x', 'Task #%d · %s' % (i, l)] for l in hist]}


def groups(open_ids, extra=None):
    d = tempfile.mkdtemp()
    os.makedirs(os.path.join(d, 'run-1'))
    json.dump({'tickets': [{'id': i, 'verdict': 'do', 'scope': 'ok', 'done_when': 'ok', 'priority': 'P2'} for i in (2125, 2126, 7)]},
              open(os.path.join(d, 'run-1', 'verdicts.json'), 'w'))
    q = {'tickets': [(extra or {}).get(i) or tk(i) for i in open_ids]}
    g, skipped = T.do_groups(q, d, most=0)
    return {t['id'] for x in g for t in x['tickets']}, skipped


def test_2126_is_refused_while_2125_is_open():
    ids, skipped = groups([2125, 2126])
    assert 2126 not in ids and 2125 in ids and skipped.get('stage order') == 1, (ids, skipped)


def test_2126_is_delivered_once_2125_is_done():
    ids, _ = groups([2126])
    assert ids == {2126}


def test_other_tickets_are_not_gated():
    ids, _ = groups([2125, 7])
    assert ids == {2125, 7}


def test_a_builders_take_or_start_uses_the_same_rule():
    assert '#2125' in K.stage_blocker(2126, [2125, 2126]) and K.stage_blocker(2126, [2126]) == ''
    assert K.stage_blocker(2125, [2067, 2125]) and not K.stage_blocker(2067, [2067, 2125])


def test_hold_until_n_closes_is_a_hold_while_n_is_open_and_lifts_when_it_closes():
    h = ['PM (pm-run 1) answered: hold until #2125 closes']
    ids, sk = groups([2125, 7], {7: tk(7, h)})
    assert 7 not in ids and any(k.startswith('a watched condition') or k.startswith('watched') or 'held' in k for k in sk), (ids, sk)
    ids, _ = groups([7], {7: tk(7, h)})
    assert 7 in ids


def test_an_empty_or_unreadable_list_fails_closed_with_a_named_reason():
    for lst in ([], [2125], [7]):
        why = K.stage_blocker(2126, lst)
        assert why and ('empty, unreadable' in why or '#2125' in why), (lst, why)
    assert 'empty, unreadable' in K.stage_blocker(2125, []) and K.stage_blocker(7, []) == '', 'only staged tickets are gated'
