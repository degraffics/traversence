"""#2035 (Jason, 2026-12-17, move 16154: "no ticket sits unattended"): a triaged ticket whose verdict is over 24 h old with nothing since
is triaged again (triage.py stale, batches --stale-hours); the Batch lane's jobs and answers; the daily burn-down's counts."""
import datetime, json, os, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import triage as T

NOW = datetime.datetime(2026, 12, 17, 18, 0)
V = 'Task #%d · Project Manager (pm-run 1) decision: PM triage (#2035): Close: gone'


def tk(i, hist, **kw):
    return dict({'id': i, 'title': 'T%d' % i, 'lane': 'it-manager', 'stage': 'Planning', 'what': 'w', 'history': hist}, **kw)


def test_stale_rules():
    old = '2026-12-16 16:24:40'
    assert T.stale(tk(1, [['2026-12-01 10:00:00', 'x', 'Task #1 made'], [old, 'pm', V % 1]]), NOW).startswith('its verdict of 2026-12-16 16:24')
    # the apply's own lines within minutes of the verdict are not a move
    assert T.stale(tk(1, [[old, 'pm', V % 1], ['2026-12-16 16:25:10', 'pm', 'Task #1 kept']]), NOW)
    # a move after the verdict: not stale
    assert T.stale(tk(1, [[old, 'pm', V % 1], ['2026-12-17 09:00:00', 's', 'Task #1 taken']]), NOW) == ''
    # a verdict under 24 h old: not stale yet
    assert T.stale(tk(1, [['2026-12-17 01:00:00', 'pm', V % 1]]), NOW) == ''
    # the verdict's line dropped out of the newest 15: stale only when every line is old
    assert T.stale(tk(1, [['2026-12-09 10:00:00', 'x', 'Task #1 a']]), NOW)
    assert T.stale(tk(1, [['2026-12-17 10:00:00', 'x', 'Task #1 a']]), NOW) == ''


def test_batches_retriage_stale_only(capsys):
    with tempfile.TemporaryDirectory() as tmp:
        q = {'tickets': [tk(1, [['2026-12-16 16:24:40', 'pm', V % 1]]), tk(2, [['2026-12-16 16:24:40', 'pm', V % 2], ['2026-12-17 08:00:00', 's', 'Task #2 moved']]),
                         tk(3, []), {'id': 2035, 'title': 'me'}]}
        qp = os.path.join(tmp, 'q.json'); json.dump(q, open(qp, 'w'))
        rd = os.path.join(tmp, 'done', 'run-1'); os.makedirs(rd)
        json.dump({'tickets': [{'id': 1, 'verdict': 'close'}, {'id': 2, 'verdict': 'do'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        bd = os.path.join(tmp, 'b')
        T.main(['batches', qp, '--out', bd, '--done', os.path.join(tmp, 'done'), '--stale-hours', '24', '--now', '2026-12-17 18:00:00'])
        out = capsys.readouterr().out
        got = {t['id']: t for f in os.listdir(bd) if f.startswith('b') for t in json.load(open(os.path.join(bd, f)))['tickets']}
        assert set(got) == {1, 3} and got[1]['retriage'] and 'retriage' not in got[3] and 'stale=1' in out
        # without --stale-hours, as before: every triaged ticket skipped
        T.main(['batches', qp, '--out', os.path.join(tmp, 'b2'), '--done', os.path.join(tmp, 'done')])
        assert 'tickets=1' in capsys.readouterr().out


def test_batch_jobs_and_verdicts(capsys):
    with tempfile.TemporaryDirectory() as tmp:
        bd = os.path.join(tmp, 'b'); os.makedirs(bd)
        json.dump([{'id': 1, 'title': 'T1'}, {'id': 2, 'title': 'T2'}], open(os.path.join(bd, 'index.json'), 'w'))
        json.dump({'lane': 'it-manager', 'index': os.path.join(bd, 'index.json'), 'tickets': [tk(1, []), tk(2, [])]}, open(os.path.join(bd, 'b000.json'), 'w'))
        jp = os.path.join(tmp, 'jobs.jsonl')
        assert T.batch_jobs(bd, jp) == 1
        j = json.loads(open(jp).read())
        assert j['ticket'] == 2035 and j['id'] == 'triage-b000' and 'no tools' in j['prompt'] and '#2 T2' in j['prompt'] and 'git grep -n` this' in j['prompt']
        assert 'triage.py check' not in j['prompt'] and '0183' in j['prompt']
        fd = os.path.join(tmp, 'f'); os.makedirs(fd)
        open(os.path.join(fd, 'triage-b000.md'), 'w').write('Thinking done.\n```json\n{"tickets": [{"id": 1, "verdict": "close", "why": "gone (0183)"}, '
                                                            '{"id": 2, "verdict": "merge", "into": 1, "why": "same"}]}\n```')
        r = T.batch_verdicts(fd, bd, os.path.join(tmp, 'v'))
        assert r['bad'] == 1 and 'merges into #1' in r['lines'][0]   # the session's own check applies
        open(os.path.join(fd, 'triage-b000.md'), 'w').write('```json\n{"tickets": [{"id": 1, "verdict": "close", "why": "gone"}, {"id": 2, "verdict": "tier5", "question": "q?", "why": "w"}]}\n```')
        r = T.batch_verdicts(fd, bd, os.path.join(tmp, 'v'))
        assert r['ok'] == 1 and json.load(open(os.path.join(tmp, 'v', 'b000.json')))['batch'] == 'b000.json'


def test_burndown_counts():
    with tempfile.TemporaryDirectory() as tmp:
        d = os.path.join(tmp, 'done'); rd = os.path.join(d, 'run-1'); os.makedirs(rd)
        json.dump({'groups': [{'anchor': 5, 'replaces': [1]}], 'retire': [{'id': 2}], 'done': [{'id': 3}], 'keep': [5]}, open(os.path.join(d, 'apply-1.json'), 'w'))
        json.dump({'tickets': [{'id': 5, 'verdict': 'do'}, {'id': 6, 'verdict': 'tier5'}]}, open(os.path.join(rd, 'verdicts.json'), 'w'))
        prev = os.path.join(tmp, 'prev.json')
        json.dump({'at': '2026-12-16 13:00', 'open': [1, 2, 3, 4, 5, 6], 'jason': [4, 6]}, open(prev, 'w'))
        q = {'tickets': [tk(5, [['2026-12-17 12:00:00', 'x', 'Task #5 moved']]), tk(6, [['2026-12-10 12:00:00', 'x', 'Task #6 a']], asked_by='Jason'), tk(7, [])]}
        b = T.burndown(q, d, prev, NOW)
        c = b['state']['counts']
        assert (c['open'], c['left'], c['merged'], c['closed'], c['done_by_triage'], c['verified_done']) == (3, 4, 1, 1, 1, 1)
        assert (c['jason_open'], c['jason_finished'], c['stale']) == (1, 1, 1) and c['by_verdict'] == {'do': 1, 'tier5': 1, 'none': 1}
        assert '3 open (was 6)' in b['line']


def test_closing_verdict_on_open_ticket_is_stale_after_hours():
    q = {'tickets': [tk(1, [['2026-12-16 16:24:40', 'pm', V % 1], ['2026-12-17 09:00:00', 'site', 'Task #1 review lifted']]),
                     tk(2, [['2026-12-16 16:24:40', 'pm', V % 2], ['2026-12-17 09:00:00', 'site', 'Task #2 moved']]),
                     tk(3, [['2026-12-17 16:00:00', 'pm', V % 3]])]}
    st = T.stale_ids(q, {1: 'close', 2: 'do', 3: 'merge'}, NOW)
    assert set(st) == {1} and 'not carried out' in st[1]   # #2 moved since a Do; #3's merge is under 24 h old
    assert set(T.stale_ids(q, {1, 2, 3}, NOW)) == set()   # ids only: the History rule alone


def test_batch_workspace_header(monkeypatch):
    sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'batch'))
    import batch
    monkeypatch.setenv('BATCH_API_KEY', 'k'); monkeypatch.delenv('BATCH_WORKSPACE_ID', raising=False)
    assert 'anthropic-workspace-id' not in batch.headers()
    monkeypatch.setenv('BATCH_WORKSPACE_ID', 'wrkspc_1')
    assert batch.headers()['anthropic-workspace-id'] == 'wrkspc_1'


def test_jasons_request_never_closed_and_critical_closes_listed():
    with tempfile.TemporaryDirectory() as tmp:
        bd = os.path.join(tmp, 'b'); vd = os.path.join(tmp, 'v'); os.makedirs(bd); os.makedirs(vd)
        ts = [tk(1, [], asked_by='Jason'), tk(2, [], level='critical'), tk(3, [], why='Jason, 2026-12-12: "make it so"'), tk(4, []), tk(5, [], created_by='Jason')]
        json.dump([{'id': t['id']} for t in ts], open(os.path.join(bd, 'index.json'), 'w'))
        json.dump({'lane': 'it-manager', 'index': os.path.join(bd, 'index.json'), 'tickets': ts}, open(os.path.join(bd, 'b000.json'), 'w'))
        json.dump({'tickets': [{'id': 1, 'verdict': 'close', 'why': 'obsolete'}, {'id': 2, 'verdict': 'close', 'why': 'already set: 0183'},
                               {'id': 3, 'verdict': 'close', 'why': 'x'}, {'id': 4, 'verdict': 'do', 'why': 'y', 'team': ['builder', 'verifier']},
                               {'id': 5, 'verdict': 'merge', 'into': 4, 'why': 'same work'}]}, open(os.path.join(vd, 'b000.json'), 'w'))
        p, s = T.plan(bd, vd, {}, 'k-1', 1)
        assert [d['id'] for d in p['retire']] == [2]                      # Jason's asked (#1) and quoted (#3) closes stay open
        assert 1 in p['keep'] and 3 in p['keep'] and p['groups'] == [{'anchor': 4, 'replaces': [5]}]   # a merge of his into a live ticket goes
        n1 = [n['note'] for n in p['notes'] if n['id'] == 1][0]
        assert "Jason's own request (asked by Jason)" in n1 and 'Undo' in n1
        assert s['critical_closed'] == [{'id': 2, 'verdict': 'close', 'into': None, 'why': 'already set: 0183'}]
