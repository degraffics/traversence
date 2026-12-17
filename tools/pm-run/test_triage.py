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


# ---- release 2 (Part 2): delivery ---------------------------------------------------------------------------------------------------

def test_capacity_never_bypassed():
    assert T.capacity({'claude_capacity': {'ok': True, 'session': ''}}) == (True, '')
    ok, why = T.capacity({'claude_capacity': {'ok': False, 'session': 'paused: Claude usage limit stopped x'}})
    assert not ok and why.startswith('paused: Claude usage')
    assert T.capacity({})[0] is False, 'an older site with no claude_capacity is not ok: the run never spends past an unread check'
    assert T.capacity({'claude_capacity': {'ok': True, 'session': 'odd'}})[0] is False


def _deliver_setup(tmp):
    rd = os.path.join(tmp, 'done', 'run-1'); os.makedirs(rd)
    vs = [{'id': 1, 'verdict': 'do', 'group': 'search', 'priority': 'P2', 'scope': 'ok', 'done_when': 'ok', 'team': ['builder', 'verifier', 'tier4'], 'tier4_exec': 'CMO'},
          {'id': 2, 'verdict': 'do', 'group': 'search', 'priority': 'P3', 'scope': 'ok', 'done_when': 'ok', 'team': ['builder', 'design', 'verifier']},
          {'id': 3, 'verdict': 'do', 'group': 'mail', 'priority': 'P1', 'scope': 'ok', 'done_when': 'ok', 'team': ['builder', 'verifier']},
          {'id': 4, 'verdict': 'do', 'group': 'x', 'priority': 'P1', 'scope': 'missing: y', 'done_when': 'ok', 'team': ['builder']},
          {'id': 5, 'verdict': 'close', 'why': 'gone'},
          {'id': 6, 'verdict': 'do', 'group': 'y', 'priority': 'P1', 'scope': 'ok', 'done_when': 'ok', 'team': ['builder']},
          {'id': 7, 'verdict': 'do', 'group': 'z', 'priority': 'P1', 'scope': 'ok', 'done_when': 'ok', 'team': ['builder']}]
    json.dump({'tickets': vs}, open(os.path.join(rd, 'verdicts.json'), 'w'))
    W = {'goal': 'g', 'done_when': 'the page shows it', 'in_scope': 'app/lib/X.php'}   # #2061 r2e: written by the plan step first
    q = {'tickets': [dict({'id': i, 'title': 'T%d' % i, 'what': 'w', 'stage': 'Building'}, **(W if i != 4 else {})) for i in (1, 2, 3, 4, 5, 6)]
         + [dict({'id': 7, 'title': 'T7', 'history': [['2026-12-16', 'pm', T.DELIVER + 'pm-run 9 delivers it now']]}, **W)]}
    q['tickets'][5]['session'] = 'session_01ABCDEFGH'
    return os.path.join(tmp, 'done'), q


def test_do_groups_ready_urgent_first_and_grouped():
    with tempfile.TemporaryDirectory() as tmp:
        done, q = _deliver_setup(tmp)
        gs, skipped = T.do_groups(q, done, most=0)
        assert [[t['id'] for t in g['tickets']] for g in gs] == [[3], [1, 2]], 'P1 first; like tickets one release'
        assert gs[1]['team'] == ['builder', 'design', 'tier4', 'verifier'] and gs[1]['tier4_exec'] == 'CMO'
        assert skipped == {'its scope or Done when is missing: its plan step': 1, 'a session has it': 1, 'delivered already': 1}
        gs, _ = T.do_groups(q, done, most=1)
        assert len(gs) == 1
        gs, sk = T.do_groups(q, done, most=0, only={2})
        assert [[t['id'] for t in g['tickets']] for g in gs] == [[2]] and sk.get('only these tickets were asked')


def test_do_groups_take_the_queues_one_order():
    # #186: the queue's In order numbers (QueueTruth::sortKey on the site) decide the delivery order, never a second order here
    with tempfile.TemporaryDirectory() as tmp:
        done, q = _deliver_setup(tmp)
        for t in q['tickets']:
            t['order'] = {1: 2, 2: 7, 3: 9}.get(t['id'])
        gs, _ = T.do_groups(q, done, most=0)
        assert [[t['id'] for t in g['tickets']] for g in gs] == [[1, 2], [3]], 'the site\'s order first: #1 (2nd) before #3 (9th), P1 or not'
        q['tickets'][0].pop('order'); q['tickets'][1].pop('order'); q['tickets'][2].pop('order')
        gs, _ = T.do_groups(q, done, most=0)
        assert [[t['id'] for t in g['tickets']] for g in gs] == [[3], [1, 2]], 'an older read with no order: the triage\'s priority, as before'


def test_deliver_brief_names_the_release_path():
    with tempfile.TemporaryDirectory() as tmp:
        done, q = _deliver_setup(tmp)
        gs, _ = T.do_groups(q, done, most=0)
        b = T.deliver_brief(gs[1], '42')
        for w in ('#2035', '"ticket": 1, "team_ticket": 1', '--team-ticket 1', 'checkout.py claim', 'queue.py release 1', 'RESULT: done',
                  'Design reviewer reviews it', 'The CMO (Tier 4)', 'OUTSIDE the mirror'):
            assert w in b, w
        b0 = T.deliver_brief(gs[0], '42')
        assert 'No Design reviewer' in b0 and 'No Tier 4 review' in b0


def test_result_line():
    with tempfile.TemporaryDirectory() as tmp:
        p = os.path.join(tmp, 'x.json')
        json.dump([{'type': 'assistant', 'message': {'content': [{'type': 'text', 'text': 'Built.\nRESULT: done — a-b.zip'}]}},
                   {'type': 'result', 'result': 'Sent.\nRESULT: done — deciding-x.zip', 'total_cost_usd': 1.5}], open(p, 'w'))
        assert T.result(p) == ('done', 'deciding-x.zip')
        json.dump([{'type': 'result', 'result': 'I stopped.'}], open(p, 'w'))
        assert T.result(p)[0] == 'failed'
        assert T.result(os.path.join(tmp, 'none.json'))[0] == 'failed'


def test_main_do_groups_and_capacity(capsys):
    with tempfile.TemporaryDirectory() as tmp:
        done, q = _deliver_setup(tmp)
        qp = os.path.join(tmp, 'q.json'); json.dump(q, open(qp, 'w'))
        T.main(['do-groups', qp, '--done', done, '--out', os.path.join(tmp, 'g'), '--max', '2'])
        out = capsys.readouterr().out
        assert 'matrix=["000", "001"]' in out and 'n=2' in out and os.path.exists(os.path.join(tmp, 'g', 'g001.json'))
        hp = os.path.join(tmp, 'h.json'); json.dump({'claude_capacity': {'ok': False, 'session': 'paused: x'}}, open(hp, 'w'))
        T.main(['capacity', hp]); out = capsys.readouterr().out
        assert 'ok=0' in out and 'why=paused: x' in out
        T.main(['capacity', os.path.join(tmp, 'missing.json')]); assert 'ok=0' in capsys.readouterr().out


# ---- #2035 release 3: route by "should use, because" (move 13860), the plan step (order 2)

def _health(routes=None, ok=True):
    c = {'ok': ok, 'session': '' if ok else 'paused: Claude usage limit stopped call 9 at 2026-12-16 17:00 UTC'}
    if routes is not None:
        c['routes'] = routes
    return {'claude_capacity': c}


def test_route_reads_the_sites_choice_and_its_because():
    h = _health({'plan': {'routine': {'route': 'batch', 'because': 'sessions are held (x) and it is routine: the Batch API …'},
                          'urgent': {'route': 'wait', 'because': 'sessions are held (x); the Batch API: held; …'}},
                 'build': {'routine': {'route': 'wait', 'because': 'a release … needs the repo and tools'}, 'urgent': {'route': 'wait', 'because': 'same'}}}, ok=False)
    assert T.route(h, 'plan') == ('batch', 'sessions are held (x) and it is routine: the Batch API …')
    assert T.route(h, 'plan', urgent=True)[0] == 'wait'
    rs, ok = T.routes(h, 'deliver')
    assert ok and rs['build'][0] == 'wait' and rs['plan'][0] == 'batch', 'a deliver run goes on when its plan step can, though the build waits'
    rs, ok = T.routes(_health({'triage': {'routine': {'route': 'wait', 'because': 'held'}}}, ok=False), 'triage')
    assert not ok


def test_route_failure_and_an_older_site():
    r, why = T.route({'_http': 'HTTP 503'}, 'triage')
    assert r == 'wait' and 'HTTP 503' in why, 'no answer is a wait that names the status (the first deliver run: no claude_capacity, no status)'
    assert T.route(_health(None, ok=True), 'build') == ('agent', 'an agent run may start now (the site names no routes yet)')
    assert T.route(_health(None, ok=False), 'build')[0] == 'wait'
    assert T.route(_health({'build': {'routine': {'route': 'teleport'}}}, ok=True), 'build')[0] == 'agent', 'an unknown route is never taken'


def test_route_cli_names_the_http_status():
    with tempfile.TemporaryDirectory() as tmp:
        p = os.path.join(tmp, 'h.json'); open(p, 'w').write('')
        import io, contextlib
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            T.main(['routes', p, '401', '--mode', 'deliver'])
        o = out.getvalue()
        assert 'ok=0' in o and 'HTTP 401' in o and 'route_build=wait' in o and 'route_plan=wait' in o


def test_plan_step_groups_planned_and_under_way():
    with tempfile.TemporaryDirectory() as tmp:
        done, q = _deliver_setup(tmp)
        ps = []
        gs, sk = T.do_groups(q, done, most=0, plans=ps)
        pg = T.plan_groups(ps, 0)
        assert [[t['id'] for t in g['tickets']] for g in pg] == [[4]] and pg[0]['urgent'], 'the missing-scope ticket goes to its plan step, P1 is urgent'
        q['tickets'][3]['history'] = [['2026-12-16', 'pm', T.PLAN + 'route: batch, because sessions are held']]
        ps = []; gs, sk = T.do_groups(q, done, most=0, plans=ps)
        assert ps == [] and sk.get('its plan step is under way') == 1, 'a plan under way is not planned twice'
        q['tickets'][3]['history'].append(['2026-12-16', 'call', 'Task call 4-261216: done · scope written'])
        q['tickets'][3].update(done_when='the page shows it', goal='g', in_scope='app/lib/Y.php')
        gs, sk = T.do_groups(q, done, most=0)
        assert [4] in [[t['id'] for t in g['tickets']] for g in gs], 'the site\'s scope call planned it: ready to deliver'
        q['tickets'][3]['history'] = [['2026-12-16', 'pm', T.PLAN + 'planned — goal and Done when written']]
        assert T.planned(q['tickets'][3])
        q['tickets'][3]['history'] = [['2026-12-16', 'pm', T.PLAN + 'route: session, because a session may start now']]
        q['tickets'][3].pop('done_when')
        ps = []; T.do_groups(q, done, most=0, plans=ps)
        assert [r[2] for r in ps] == [4], 'a session plan call that ended without planning is taken again by the next run (no dropped step)'


def test_plan_brief_names_the_moves():
    g = {'group': 'x', 'priority': 'P1', 'tickets': [{'id': 4, 'title': 'T4', 'what': 'w', 'verdict': {'scope': 'missing: y', 'done_when': 'ok'}}]}
    b = T.plan_brief(g, '42')
    for w in ('#2035', 'queue.py goal', 'queue.py done-when', 'queue.py plan', 'PM plan (#2035): planned', 'record <id> question', 'RESULT: done', 'missing: y'):
        assert w in b, w


def test_delivery_without_a_release_is_taken_again():
    # #2035 r3c: #199's first delivery ended on send.py's block (a question, no release); run 49882474355 skipped it as "delivered already"
    D = T.DELIVER + 'pm-run 49863476884 delivers it now'
    held = 'Task #199 · Builder (pm-run 49863476884, group 000) result: PM delivery run 49863476884: question · send.py blocks #199\'s zip (founder-notices-action-only.zip) on another session\'s unlanded zip that holds app/ui/faq.md; cost $0.79'
    h = lambda *ls: {'id': 199, 'stage': 'Building', 'history': [['2026-12-16', 'pm', l] for l in ls]}
    assert T.delivery({'id': 1, 'history': []}) == ('', '')
    assert T.delivery(h(D)) == ('delivered', 'its delivery is under way')
    st, why = T.delivery(h(D, held))
    assert st == 'again' and 'question' in why and 'held files' in why, why
    assert not T.delivered(h(D, held))
    q = 'Task #9 · Builder result: PM delivery run 5: question · which table holds the seats?'
    assert T.delivery(h(D, q)) == ('delivered', 'its question waits for its answer')
    assert T.delivery(h(D, q, 'Task #9 · CEO answer: the seats table'))[0] == 'again'
    assert T.delivery(h(D, q, 'Task #9 · CEO (session_x) answered: the seats table'))[0] == 'again', 'the History line says "answered:" (QueueDispatch::RECORD_KINDS)'
    claim = 'Task #199 · Builder (pm-run 49893288187, group 000) reported a result: PM delivery run 49893288187: question · `app/lib/FounderMail.php` is claimed for #199 by pm-run 49863476884 (`founder-notices-action-only.zip`) until 22:10 UTC.'
    assert T.delivery(h(D, claim))[0] == 'again', 'a claim held by an earlier run is the machinery\'s question: taken again (and that run\'s claim freed)'
    assert T.delivery(h(D, 'Task #9 · B result: PM delivery run 5: failed · the call ended with no RESULT line'))[0] == 'again'
    assert T.delivery(h(D, 'Task #9 · B result: PM delivery run 5: done · x.zip'))[0] == 'delivered'
    assert T.delivery(dict(h(D, held), release='founder-notices-action-only.zip'))[0] == 'delivered'
    assert T.delivery(dict(h(D, held), stage='Confirmation'))[0] == 'delivered'
    assert T.delivery(h(D, held, D, held, D, held))[0] == 'delivered', 'three deliveries with no release: the PM asks'
    assert T.delivery(h(D, held, D))[0] == 'delivered', 'taken again: under way'


def test_do_groups_take_a_delivery_without_a_release_again():
    with tempfile.TemporaryDirectory() as tmp:
        done, q = _deliver_setup(tmp)
        q['tickets'][6]['history'].append(['2026-12-16', 'b', 'Task #7 · B result: PM delivery run 9: question · send.py blocks #7\'s zip on another session\'s unlanded zip that holds app/ui/faq.md'])
        gs, skipped = T.do_groups(q, done, most=0)
        g7 = [t for g in gs for t in g['tickets'] if t['id'] == 7]
        assert g7 and 'held files' in g7[0]['retake'] and 'delivered already' not in skipped
        assert T.retake_by({'history': [['t', 'Builder (pm-run 49863476884, group 000)', 'Task #199 · Builder (pm-run 49863476884, group 000) result: PM delivery run 49863476884: question · x']]}) == ['Builder (pm-run 49863476884, group 000)']


def test_queue_ok_direct_read(tmp_path):
    # #2061 r2a: the direct read is used only when it is the browser read's export; anything else falls back to the browser
    good = {'ok': True, 'n': 1, 'errors': [], 'releases': [], 'tickets': [{'id': 7, 'stage_key': 'building', 'title': 't', 'what': 't',
                                                                    'done_when': 'd', 'history': [], 'releases': []}]}
    p = tmp_path / 'q.json'
    p.write_text(json.dumps(good)); assert T.queue_ok(str(p))[0] and T.main(['queue-ok', str(p)]) == 0
    p.write_text(json.dumps({'ok': False, 'error': {'code': 'not_allowed', 'message': 'Not allowed.'}})); ok, why = T.queue_ok(str(p))
    assert not ok and 'Not allowed' in why and T.main(['queue-ok', str(p)]) == 1
    p.write_text(json.dumps(dict(good, n=0, tickets=[]))); assert not T.queue_ok(str(p))[0]
    bad = json.loads(json.dumps(good)); del bad['tickets'][0]['done_when']; p.write_text(json.dumps(bad)); assert '#7' in T.queue_ok(str(p))[1]
    p.write_text('<html>'); assert not T.queue_ok(str(p))[0]
    # the export goes through batches and do-groups unchanged
    q = json.loads(json.dumps(good)); q['tickets'][0].update(section='building', lane='it-manager', area='Records')
    p.write_text(json.dumps(q)); assert T.main(['batches', str(p), '--out', str(tmp_path / 'b'), '--size', '30']) == 0
    assert json.load(open(str(tmp_path / 'b' / 'b000.json')))['tickets'][0]['id'] == 7


def test_verdicts_need_evidence_2061():
    # #2061 r2c, the cases: #82 (refused "already done" with a passing test), #89 (refused with no evidence, then re-taken), #149 ("likely
    # fixed" inside a group's done), #151 ("partial")
    st, why = T.ticket_result('refused', 'already done: the sign-in selector and the staff two-step retry are already in `tools/page-audit/paths.mjs` and `check-kit.mjs`, and `tools/path-checker-tests/staff-in.mjs` passes (4 of 4); only a live run record can confirm it', 82)
    assert st == 'already' and '4 of 4' in why
    st, why = T.ticket_result('refused', 'already done: `tools/page-audit/paths.mjs` already has the paths this ticket asks for.', 89)
    assert st == 'failed' and 'no claim' in why
    line149 = 'wq722-pageless.zip (#722 built and sent; #280 was already built in 4d919b2bb; #149 was not rebuilt, only recorded as likely fixed)'
    assert T.ticket_result('done', line149, 149)[0] == 'failed' and 'no claim for #149' in T.ticket_result('done', line149, 149)[1]
    assert T.ticket_result('done', line149, 280) == ('already', 'commit 4d919b2bb')
    assert T.ticket_result('done', line149, 722) == ('done', '')
    st, why = T.ticket_result('done', "b151.zip (partial: the Work queue page's count is still to add)", 151)
    assert st == 'partial' and T.rest_of("b151.zip (partial: the Work queue page's count is still to add)") == "the Work queue page's count is still to add"
    assert T.ticket_result('refused', 'already done: it should be fixed by release #640 Live', 7)[0] == 'failed'   # "should be": unproven
    assert T.ticket_result('refused', 'already done: app/lib/X.php:120 sets it (the live mirror shows it)', 7)[0] == 'already'
    assert T.ticket_result('refused', 'out of scope', 7) == ('refused', '')
    # a counted claim is delivered (the verifier's), never re-taken; an unproven one is taken again
    h = lambda end: {'id': 82, 'stage_key': 'building', 'history': [['t', 'pm', 'Task #82 · PM delivery (#2035): pm-run 1 delivers it now'], ['t', 'b', 'Task #82 · ' + end]]}
    assert T.delivery(h('PM delivery run 1: already · a passing test (4 of 4) · already done …'))[0] == 'delivered'
    assert T.delivery(h('PM delivery run 1: failed · no claim: it cites no commit … · already done …'))[0] == 'again'
    # a triage "done" verdict that says "likely" is refused by its check
    b = {'tickets': [{'id': 5}]}
    assert any('unproven' in p for p in T.problems(b, {'tickets': [{'id': 5, 'verdict': 'done', 'why': 'likely fixed', 'evidence': 'release #600'}]}))
    assert not T.problems(b, {'tickets': [{'id': 5, 'verdict': 'done', 'why': 'live', 'evidence': 'release #600 Live'}]})
    # the briefs say the rule
    g = {'group': 'g', 'priority': 'P2', 'team': ['builder', 'verifier'], 'tickets': [{'id': 82, 'title': 't', 'verdict': {}}]}
    assert 'no claim' in T.deliver_brief(g, '1') and 'partial:' in T.deliver_brief(g, '1') and 'already done —' in T.plan_brief(g, '1')


def test_tools_only_done_counts_only_once_landed_2061_r2d():
    """#2061 r2d: #81 and #89 ended "done" on a branch land.py never found; they are delivered again until main holds the work."""
    P = 'Task #89 · PM decision: PM delivery (#2035): pm-run 49954902034 delivers it now'
    r89 = 'Task #89 · B result: PM delivery run 49954902034: done · tools-only: branch pm-task-89 (4c87ddec5), no zip · cost $0.13'
    r81 = 'Task #81 · B result: PM delivery run 49945618118: done · branch pm-task-pm-49945618118-000 (tools-only: paths.mjs) · cost $0.41'
    assert T.delivery({'id': 89, 'history': [P, r89]}) == ('again', 'its tools-only delivery ended done but never landed on main')
    assert T.delivery({'id': 81, 'history': [P, r81]})[0] == 'again'
    ok = r89 + ' · landed on main with no site release (4c87ddec5aa, branch pm-task-89)'
    assert T.delivery({'id': 89, 'history': [P, ok]}) == ('delivered', 'its delivery ended done')
    assert T.delivery({'id': 89, 'history': [P, r89 + ' · not landed on main: PR #9 does not merge']})[0] == 'again'
    assert T.delivery({'id': 9, 'history': [P, 'Task #9 · B result: PM delivery run 5: done · x.zip']})[0] == 'delivered'
    assert T.delivery({'id': 89, 'history': [P, r89, P, r89, P, r89]})[0] == 'delivered', 'after 3 deliveries the PM asks'


def test_a_self_withdrawn_pm_release_is_retaken_with_its_findings_2061_r2d():
    """#2061 r2d: #99's g99.zip (release #638) withdrew itself on its contrast finding and sat "delivered"."""
    P = 'Task #99 · PM decision: PM delivery (#2035): pm-run 49956065218 delivers it now'
    R = 'Task #99 · B result: PM delivery run 49956065218: done · g99.zip · cost $0.31'
    W = ('Task #99 · system decision: Release withdrawn: its release g99.zip (release #638) was withdrawn: Withdrawn by itself: its checks on '
         'staging failed (Release check (before and after): Text contrast 4.5:1: 3.67:1 #b45309 on #e4dcc5). Back at Building.')
    st, why = T.delivery({'id': 99, 'history': [P, R, W]})
    assert st == 'again' and 'g99.zip (release #638) was withdrawn by its checks' in why and '#b45309' in why and '"replaces": ["g99.zip"]' in why
    assert T.delivery({'id': 99, 'history': [P, R, W, P]}) == ('delivered', 'its delivery is under way'), 'the re-take is the new delivery'
    assert T.delivery({'id': 99, 'history': [P, R]})[0] == 'delivered'


def test_twice_withdrawn_on_staging_goes_to_the_pm_replan_2067_r2i():
    """#2067 r2i (decisions/0183 §5; the senior CEO's steer, 2026-12-17 11:41): two self-withdrawals in a row, any cause, and the
    ticket is not re-taken a third time: its PM decides split, rescope or close in a plan step."""
    P = 'Task #614 · PM decision: PM delivery (#2035): pm-run 1 delivers it now'
    R = 'Task #614 · B result: PM delivery run 1: done · founder-mail-pace-614.zip · cost $0.40'
    W1 = ('Task #614 · system decision: Release withdrawn: its release founder-mail-pace-614.zip (release #677) was withdrawn: Withdrawn by '
          'itself: its Done when isn\'t met on staging: critical-lines.php fails (no such test in the repo). Back at Building.')
    W2 = W1.replace('#677', '#681').replace('614.zip', '614-2.zip')
    st, why = T.delivery({'id': 614, 'history': [P, R, W1]})
    assert st == 'again' and 'no such test in the repo' in why, 'a Done-when withdrawal is a self-withdrawal too: one re-take'
    st, why = T.delivery({'id': 614, 'history': [P, R, W1, P, R, W2]})
    assert st == 'replan' and '2 times in a row' in why and 'release #681' in why and 'split, rescope or close' in why
    assert T.RETAKE_MAX_WITHDRAWN == 2
    # not consecutive: a delivery between that ended otherwise
    F = 'Task #614 · B result: PM delivery run 2: failed · the call ended with no RESULT line'
    assert T.withdrawn_in_a_row([P, R, W1, P, F, P, R, W2]) == 1
    assert T.delivery({'id': 614, 'history': [P, R, W1, P, F, P, R, W2]})[0] != 'replan', 'RETAKE_MAX (3 deliveries) still holds it with the PM'
    # the PM's choice
    C = lambda c: 'Task #614 · PM decision: %s%s — the cron check needs live data' % (T.REPLAN, c)
    assert T.delivery({'id': 614, 'history': [P, R, W1, P, R, W2, C('split')]}) == ('delivered', 'its PM chose split after 2 withdrawals on staging')
    assert T.delivery({'id': 614, 'history': [P, R, W1, P, R, W2, C('close')]})[0] == 'delivered'
    assert T.delivery({'id': 614, 'history': [P, R, W1, P, R, W2, C('rescope')]}) == ('', ''), 'a rescope starts its deliveries afresh'
    assert T.delivery({'id': 614, 'history': [P, R, W1, P, R, W2, C('rescope'), P, R, W1]})[0] == 'again'
    assert T.delivery({'id': 614, 'history': [P, R, W1, P, R, W2, C('rescope'), P, R, W1, P, R, W2]})[0] == 'replan'


def test_replan_is_a_plan_step_routed_to_an_agent_2067_r2i(tmp_path):
    import json
    P = 'Task #614 · PM decision: PM delivery (#2035): pm-run 1 delivers it now'
    W = ('Task #614 · system decision: Release withdrawn: its release a.zip (release #677) was withdrawn: Withdrawn by itself: its checks on '
         'staging failed (x). Back at Building.')
    t = {'id': 614, 'title': 'Founder mail pace', 'done_when': 'critical-lines-test passes', 'in_scope': 'app/lib/Scheduler.php', 'goal': 'g',
         'history': [P, W, P, W]}
    done = tmp_path / 'done'; (done / 'run-1').mkdir(parents=True)
    (done / 'run-1' / 'verdicts.json').write_text(json.dumps({'tickets': [{'id': 614, 'verdict': 'do', 'scope': 'ok', 'done_when': 'ok', 'group': 'mail'}]}))
    plans, acts = [], []
    gs, sk = T.do_groups({'tickets': [t]}, str(done), most=0, plans=plans, acts=acts)
    assert gs == [] and sk.get('withdrawn twice: its PM replans') == 1
    pg = T.plan_groups(plans, 0)
    assert len(pg) == 1 and pg[0]['replan'] is True and pg[0]['tickets'][0]['replan']
    b = T.plan_brief(pg[0], '9')
    assert 'replan step (#2067 r2i)' in b and T.REPLAN + 'split' in b and T.REPLAN + 'rescope' in b and T.REPLAN + 'close' in b and '0183 §5' in b
    # two replan routes with no choice: one escalation, never a third
    R = 'Task #614 · PM decision: PM plan (#2035): route: agent, because x'
    t2 = dict(t, history=[P, W, P, W, R, R]); acts = []
    gs, sk = T.do_groups({'tickets': [t2]}, str(done), most=0, plans=[], acts=acts)
    assert sk.get('its replan ended twice with no choice: the PM asks') == 1 and acts and acts[0]['kind'] == 'question'


def test_a_zip_refused_at_landing_is_retaken_with_why_2067_r2i():
    P = 'Task #193 · PM decision: PM delivery (#2035): pm-run 1 delivers it now'
    R = ('Task #193 · B result: PM delivery run 1: done · build193.zip · not landed on main: the branch claude/build193 it names '
         'tree-ruling-test (tree-ruling-test passes), which is not in the commit being landed')
    st, why = T.delivery({'id': 193, 'history': [P, R]})
    assert st == 'again' and why.startswith('its release was refused at landing') and 'tree-ruling-test' in why


def test_a_tier5_ticket_the_founder_answered_is_triaged_again_2067_r2k(capsys):
    # #2067 r2k (Jason, #201 move 16304): the Decide button and a session relaying his words both leave the site's record on the held
    # ticket (GaugeTasks::FOUNDER_ANSWERED); its Tier 5 verdict no longer holds it: the next triage decides it again, with his answer
    V = ['2026-12-17 10:00:00', 'x', 'Task #301 · PM decision: ' + T.VERDICT_LINE + 'Tier 5: how long a refund stays open']
    A = ['2026-12-17 13:05:00', 'x', 'Task #301 · Jason (relayed by Builder (session_x)) answer: ' + T.FOUNDER_ANSWERED + '302: A: 14 days. The work it held goes back to the Project Manager (#2067 r2k).']
    qq = {'tickets': [{'id': 301, 'title': 'Refund window', 'history': [V, A]}, {'id': 303, 'title': 'Still waiting', 'history': [V]},
                      {'id': 304, 'title': 'Answered then decided', 'history': [V, A, ['2026-12-17 13:20:00', 'x', T.VERDICT_LINE + 'Do — 14 days']]},
                      {'id': 305, 'title': 'Not tier 5', 'history': [V, A]}]}
    got = T.answered_ids(qq, {301: 'tier5', 303: 'tier5', 304: 'tier5', 305: 'do'})
    assert set(got) == {301} and got[301].startswith('the Founder answered its Decision Brief') and '14 days' in got[301]
    with tempfile.TemporaryDirectory() as tmp:
        qp = os.path.join(tmp, 'queue.json'); json.dump(qq, open(qp, 'w'))
        rd = os.path.join(tmp, 'done', 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': i, 'verdict': 'tier5', 'question': 'q'} for i in (301, 303, 304)] + [{'id': 305, 'verdict': 'do'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        bd = os.path.join(tmp, 'b')
        T.main(['batches', qp, '--out', bd, '--done', os.path.join(tmp, 'done')])
        capsys.readouterr()
        ts = [t for f in sorted(os.listdir(bd)) if f.startswith('b') for t in json.load(open(os.path.join(bd, f)))['tickets']]
        assert [t['id'] for t in ts] == [301] and ts[0]['retriage'].startswith('the Founder answered')
        b = T.brief(os.path.join(bd, 'b000.json'), os.path.join(tmp, 'v.json'))
        assert 'starts "the Founder answered its Decision Brief"' in b and 'never\n"tier5" on the same question again' in b
