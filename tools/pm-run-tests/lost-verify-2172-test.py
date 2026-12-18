"""#2172: a lost verify (usage-stopped, cancelled, skipped, no verdict) and an independent 'Verify: pass' with no PM verdict are taken
before new delivery, Critical and expedited before P3; and a Critical ticket asked for by number is a Do candidate with no triage verdict.
#2090's real history: move 18414 usage-stopped, move 18521 independent pass. Run: python3 tools/pm-run-tests/lost-verify-2172-test.py"""
import json, os, sys, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'pm-run'))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
import triage as T

CALL = ['2026-12-17 19:00', 'Project Manager', 'Called a task session (verify, call 2090-261217190000)']
STOP = ['2026-12-17 19:20', 'Project Manager', "Task call 2090-261217190000: Claude's usage or rate limit stopped it mid-call (failed): the machinery's, not counted"]
PASS = ['2026-12-17 22:10', 'Verifier (s9)', 'Re-verify 2 (independent), against the snapshot. (a) PASS (b) PASS. Verify: pass']


def tk(i, hist, stage='Confirmation', **kw):
    d = {'id': i, 'title': 'T%d' % i, 'stage': stage, 'stage_key': stage.lower(), 'history': hist, 'priority': 3, 'goal': 'g', 'done_when': 'd', 'in_scope': 'x'}
    d.update(kw)
    return d


def test_2090_usage_stopped_is_lost():
    assert T.lost_verify(tk(2090, [CALL, STOP])).startswith('verify lost')


def test_2090_independent_pass_without_pm_verdict_is_taken():
    assert T.lost_verify(tk(2090, [CALL, STOP, PASS])) == 'independent Verify: pass with no PM verdict'


def test_pm_verdict_or_retake_clears_it():
    assert T.lost_verify(tk(2090, [CALL, STOP, PASS, ['2026-12-17 23:00', 'Project Manager', 'PM confirmed (#2035): Done']])) == ''
    assert T.lost_verify(tk(2090, [CALL, STOP, ['t', 'PM', T.LOST_TAKE + 'verify lost: x']])) == ''
    assert T.lost_verify(tk(2090, [CALL, STOP, ['t', 'v', 'Verify: fail']])) == ''


def test_a_verify_that_judged_is_not_lost():
    done = ['t', 'Verifier', 'Verify: fail: Done when not met']
    assert T.lost_verify(tk(5, [CALL, done])) == ''
    assert T.lost_verify(tk(5, [CALL, STOP], stage='Building')) == ''   # only at Confirmation


def test_critical_and_expedited_before_p3_then_oldest():
    q = {'tickets': [tk(10, [CALL.copy(), STOP.copy()], priority=3), tk(2090, [CALL, STOP, PASS], priority=3),
                     tk(30, [CALL, STOP], priority=4, level='critical'), tk(20, [CALL, STOP], expedited='Jason, move 1')]}
    for t in q['tickets']:
        t['history'] = [[x[0], x[1], x[2].replace('2090-', '%d-' % t['id'])] if t['id'] != 2090 else x for x in t['history']]
    ids = [i for i, _ in T.lost_verifies(q)]
    assert ids == [30, 20, 10, 2090], ids


def test_critical_ticket_asked_by_number_is_a_do_candidate_with_no_verdict():   # why runs 50205340112, 50205785723, 50206221904 skipped #2172
    d = tempfile.mkdtemp(); os.makedirs(os.path.join(d, 'run-1'))
    json.dump({'tickets': [{'id': 7, 'verdict': 'do', 'scope': 'ok', 'done_when': 'ok', 'priority': 'P3'}]}, open(os.path.join(d, 'run-1', 'verdicts.json'), 'w'))
    q = {'tickets': [tk(2172, [], stage='Building', level='critical', priority=1), tk(7, [], stage='Building')]}
    g, _ = T.do_groups(q, d, most=0, only={2172})
    assert [t['id'] for x in g for t in x['tickets']] == [2172]
    g, _ = T.do_groups(q, d, most=0)
    ids = [t['id'] for x in g for t in x['tickets']]
    assert ids[0] == 2172 and 7 in ids, ids   # Critical before P3


def test_do_groups_writes_no_retake_move_the_site_restarts_it():
    # the site's TaskCall::lostVerifySweep restarts a lost verify; a run never writes a move per run on its History
    d = tempfile.mkdtemp(); acts = []
    q = {'tickets': [tk(2090, [CALL, STOP, PASS])]}
    T.do_groups(q, d, most=0, acts=acts)
    assert not [a for a in acts if a['note'].startswith(T.LOST_TAKE)]
    assert [i for i, _ in T.lost_verifies(q)] == [2090]


if __name__ == '__main__':
    n = 0
    for k, f in sorted(globals().items()):
        if k.startswith('test_'):
            f(); n += 1; print('ok', k)
    print('%d passed' % n)
