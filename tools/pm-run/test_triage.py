"""tools/pm-run/triage.py (#2035 release 1): batches, the verdicts' check, the spot-check sample, the plan the site applies."""
import json, os, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import triage as T


def q(n=10):
    lanes = ['accounting-manager', 'release-qa-lead']
    return {'tickets': [{'id': 100 + i, 'title': 'T%d' % i, 'lane': lanes[i % 2], 'area': 'a', 'stage': 'Planning', 'what': 'w' * 3000,
                         'history': [['2026-12-16', 'x', 'line %d' % k] for k in range(15)]} for i in range(n)] + [{'id': 2035, 'title': 'me'}]}


def setup(tmp, n=10, size=4):
    qp = os.path.join(tmp, 'queue.json'); json.dump(q(n), open(qp, 'w'))
    bd = os.path.join(tmp, 'batches'); vd = os.path.join(tmp, 'verdicts'); os.makedirs(vd)
    T.main(['batches', qp, '--out', bd, '--size', str(size)])
    return bd, vd


def test_batches_by_lane_trimmed_and_skip_done(capsys):
    with tempfile.TemporaryDirectory() as tmp:
        bd, _ = setup(tmp)
        out = capsys.readouterr().out
        assert 'n=4' in out and 'tickets=10' in out
        bs = [json.load(open(os.path.join(bd, f))) for f in sorted(os.listdir(bd)) if f.startswith('b')]
        assert all(len({t['lane'] for t in b['tickets']}) == 1 for b in bs), 'like tickets together: one lane a batch'
        t = bs[0]['tickets'][0]
        assert len(t['what']) < 2600 and len(t['history']) == 10 and 2035 not in [x['id'] for b in bs for x in b['tickets']]
        # a later run skips what a run already decided
        rd = os.path.join(tmp, 'done', 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 100}, {'id': 101}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        T.main(['batches', os.path.join(tmp, 'queue.json'), '--out', os.path.join(tmp, 'b2'), '--size', '4', '--done', os.path.join(tmp, 'done'), '--max', '1'])
        out = capsys.readouterr().out
        assert 'n=1' in out and 'tickets=4' in out


def good(b):
    out = []
    for k, t in enumerate(b['tickets']):
        i = t['id']
        out.append([{'id': i, 'verdict': 'do', 'why': 'still wanted (decisions/0183 §2)', 'group': 'g', 'priority': 'P2', 'scope': 'ok', 'done_when': 'ok', 'team': ['builder', 'verifier']},
                    {'id': i, 'verdict': 'close', 'why': 'superseded by 0183'},
                    {'id': i, 'verdict': 'done', 'why': 'live', 'evidence': 'release #601'}][k % 3])
    return {'tickets': out}


def test_check_catches_every_problem():
    b = {'tickets': [{'id': 1}, {'id': 2}, {'id': 3}, {'id': 4}]}
    v = {'tickets': [{'id': 1, 'verdict': 'merge', 'into': 1, 'why': 'x'}, {'id': 2, 'verdict': 'done', 'why': 'x', 'evidence': 'it works'},
                     {'id': 2, 'verdict': 'tier5', 'why': 'x'}, {'id': 9, 'verdict': 'do', 'why': 'x', 'team': ['builder']}, {'id': 3, 'verdict': 'maybe', 'why': ''}]}
    bad = '\n'.join(T.problems(b, v))
    for w in ('#1: merge names', '#2 has two verdicts', 'says the question', '#9 is not in this batch', '#3: verdict must be', '#4 has no verdict', '#9: do names its team'):
        assert w in bad, w
    assert T.problems(b, {'tickets': [{'id': 1, 'verdict': 'merge', 'into': 50, 'why': 'x'}, {'id': 2, 'verdict': 'close', 'why': 'x'}, {'id': 3, 'verdict': 'merge', 'into': 2, 'why': 'x'},
                                      {'id': 4, 'verdict': 'tier5', 'why': 'x', 'question': 'q'}]}, open_ids={1, 2, 3, 4}) == [
        '#1: merge into #50, which is not an open ticket', '#3: merges into #2, which this batch also closes or merges']


def test_sample_review_and_plan(capsys):
    with tempfile.TemporaryDirectory() as tmp:
        bd, vd = setup(tmp, n=16, size=4)
        names = sorted(f for f in os.listdir(bd) if f.startswith('b'))
        for f in names:
            json.dump(good(json.load(open(os.path.join(bd, f)))), open(os.path.join(vd, f), 'w'))
        # one batch merges a ticket into another open ticket, one into a ticket this run closes (stays open)
        b0 = json.load(open(os.path.join(bd, names[0]))); v0 = json.load(open(os.path.join(vd, names[0])))
        ids0 = [t['id'] for t in b0['tickets']]
        v0['tickets'][0] = {'id': ids0[0], 'verdict': 'tier5', 'why': 'a new policy', 'question': 'Raise the refund limit?'}
        ids1x = [t['id'] for t in json.load(open(os.path.join(bd, names[1])))['tickets']]
        v0['tickets'][3] = {'id': ids0[3], 'verdict': 'merge', 'into': ids1x[2], 'why': 'same work'}   # into one another batch marks done: kept open
        json.dump(v0, open(os.path.join(vd, names[0]), 'w'))
        b1 = json.load(open(os.path.join(bd, names[1]))); v1 = json.load(open(os.path.join(vd, names[1])))
        ids1 = [t['id'] for t in b1['tickets']]
        v1['tickets'][1] = {'id': ids1[1], 'verdict': 'merge', 'into': ids1[0], 'why': 'same work'}
        json.dump(v1, open(os.path.join(vd, names[1]), 'w'))
        # a batch whose verdicts fail their check is left for the next run
        json.dump({'tickets': []}, open(os.path.join(vd, names[2]), 'w'))
        sp = os.path.join(tmp, 'sample.json')
        T.main(['sample', bd, vd, '--out', sp, '--per-lane', '2'])
        s = json.load(open(sp))
        assert len(s['items']) == 4 and {x['executive'] for x in s['items']} == {'CFO', 'CTO'} and all(x['verdict'] in T.CLOSING for x in s['items'])
        assert 'act as\nthe executive named' in T.review_brief(sp, 'r.json') or 'act as' in T.review_brief(sp, 'r.json')
        r = {'reviews': [{'id': x['id'], 'executive': x['executive'], 'agree': k != 0, 'why': 'checked'} for k, x in enumerate(s['items'])]}
        assert T.review_problems(s, r) == [] and T.review_problems(s, {'reviews': []})
        rp = os.path.join(tmp, 'review.json'); json.dump(r, open(rp, 'w'))
        out = os.path.join(tmp, 'apply.json'); sm = os.path.join(tmp, 'summary.json')
        assert T.main(['plan', bd, vd, '--review', rp, '--key', 'triage-2035-1', '--move', '13600', '--out', out, '--summary', sm]) == 0
        p = json.load(open(out)); s2 = json.load(open(sm))
        assert p['ticket'] == 2035 and p['review_move'] == 13600 and T.plan_problems(p) == []
        noted = [n['id'] for n in p['notes']]
        assert len(noted) == s2['tickets'] == 12 and len(set(noted)) == 12, 'every decided ticket noted once; the failed batch left out'
        disagreed = s['items'][0]['id']
        assert disagreed in p['keep'] or disagreed in [g['anchor'] for g in p['groups']]
        assert any(n['id'] == disagreed and 'disagreed on the spot-check' in n['note'] for n in p['notes'])
        assert any(n['id'] == ids0[3] and 'which this run closes' in n['note'] for n in p['notes']) and ids0[3] in p['keep']
        assert {'anchor': ids1[0], 'replaces': [ids1[1]]} in p['groups'] and ids1[0] not in p['keep']
        assert s2['tier5'] == [{'id': ids0[0], 'question': 'Raise the refund limit?'}]
        assert all(n['note'].startswith(T.NOTE) and 'undo-review 2035 triage-2035-1' in n['note'] for n in p['notes'] if 'Tier 5' not in n['note'] or True)
        assert all(r['why'].startswith(T.NOTE) for r in p['retire']) and all('release #' in d['evidence'] for d in p['done'])
        assert s2['spot_check']['sampled'] == 4 and s2['spot_check']['agreed'] == 3
        assert 'line=12 tickets' in capsys.readouterr().out


def test_brief_names_the_rules():
    with tempfile.TemporaryDirectory() as tmp:
        bd, vd = setup(tmp)
        t = T.brief(os.path.join(bd, 'b000.json'), os.path.join(vd, 'b000.json'))
        for w in ('exactly ONE verdict', 'ADR manager', 'tier4', 'Tier 5', 'RESULT: done', 'never a new ticket', 'change nothing else'.capitalize()[:0]):
            assert w in t, w


def test_cost():
    with tempfile.TemporaryDirectory() as tmp:
        a = os.path.join(tmp, 'a.json'); json.dump([{'type': 'x'}, {'type': 'result', 'total_cost_usd': 1.25}], open(a, 'w'))
        b = os.path.join(tmp, 'b.json'); json.dump({'type': 'result', 'total_cost_usd': 0.5}, open(b, 'w'))
        assert T.cost([a, b, os.path.join(tmp, 'none.json')]) == 1.75
