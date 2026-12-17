"""#2067 r4 (result vs time, Jason's moves 14102 and 14104): a delivery the site found past its expected time with no move, whose Overdue
record says the PM re-takes it (ExpectedTime::check), is taken again by the next deliver run; a delivery that moved after it isn't."""
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import triage as T

D = T.DELIVER + 'pm-run 49990000001 delivers it now, group "G", P3'
OD = ('Overdue (#2067 r4): its release sent (Build, to PRE-STAGE) expected by 2026-12-17 10:00 UTC (Due at Build, 120 min (the seed '
      "from 0183's note, table 2)), set by Project Manager (pm-run 49990000001)'s decision at 08:00 UTC; no move since. "
      'The PM acts: its delivery is taken again (no release came from the last one)')
H = lambda *ls: [['2026-12-17', 'x', 'Task #5 · ' + l] for l in ls]


def t(*ls):
    return {'id': 5, 'title': 'T5', 'stage': 'Building', 'goal': 'g', 'done_when': 'd', 'history': H(*ls)}


def test_overdue_record_names_the_same_words_as_the_site():
    assert T.OVERDUE == 'Overdue (#2067 r4): ' and T.OVERDUE_RETAKE in OD


def test_an_overdue_delivery_under_way_is_taken_again():
    st, why = T.delivery(t(D, OD))
    assert st == 'again' and 'overdue' in why, (st, why)


def test_without_the_overdue_record_it_is_under_way():
    assert T.delivery(t(D))[0] == 'delivered'


def test_a_delivery_that_ended_after_the_overdue_record_is_read_as_usual():
    st, _ = T.delivery(t(D, OD, 'PM delivery run 49990000001: done · wq5.zip sent'))
    assert st == 'delivered'


def test_an_overdue_record_that_escalates_is_no_retake():
    esc = OD.replace('its delivery is taken again (no release came from the last one)', 'escalated by tier')
    assert T.delivery(t(D, esc))[0] == 'delivered'


def test_an_overdue_record_before_the_latest_delivery_counts_nothing():
    assert T.delivery(t(D, OD, D))[0] == 'delivered'


def test_retakes_stay_capped():
    st, _ = T.delivery(t(*([D] * T.RETAKE_MAX + [OD])))
    assert st != 'again'


# #2067 r4c: the act comes first in the record, so the History line (cut at 300 characters) still carries it
OD_C = ('Overdue (#2067 r4): The PM acts: its delivery is taken again (no release came from the last one). its release sent (Build, to '
        "PRE-STAGE) expected by 2026-12-17 10:00 UTC (Due at Build, 120 min (the seed from 0183's note, table 2)), set by Project Manager "
        "(pm-run 49990000001)'s decision at 08:00 UTC; no move since")
RT = ('Overdue (#2067 r4): The PM acts: it is triaged again first (do, merge, close or re-time, on the triage run\'s Batch lane); '
      'escalated only if it stays "do" and still late (#2067 r4c). its plan (Plan) expected by …')
V = T.VERDICT_LINE + 'Do — group "G", P3'


def test_r4c_act_first_is_read_within_300_characters():
    assert T.delivery(t(D, OD_C[:300]))[0] == 'again'


def test_r4c_overdue_retriage_after_the_verdict_is_triaged_again():
    q = {'tickets': [dict(t(V, D, RT), id=7), dict(t(RT, V), id=8), dict(t(V, D), id=9)]}
    got = T.overdue_retriage_ids(q)
    assert set(got) == {7} and 're-time' in got[7], got


def test_r4c_batches_carry_the_retriage(tmp_path):
    import json
    q = {'tickets': [dict(t(V, D, RT), id=7, lane='it-manager', what='w')]}
    p = tmp_path / 'q.json'; p.write_text(json.dumps(q))
    done = tmp_path / 'done'; done.mkdir()
    (done / 'v.json').write_text(json.dumps({'tickets': [{'id': 7, 'verdict': 'do'}]}))
    out = tmp_path / 'b'
    T.main(['batches', str(p), '--out', str(out), '--done', str(done)])
    b = json.load(open(out / 'b000.json'))
    assert [x['id'] for x in b['tickets']] == [7] and 're-time' in b['tickets'][0]['retriage']


# #2067 r4c (the CEO, 14:48 UTC): #124 and #135 were asked again at 14:27 after the CEO's answers of 13:13 said not to plan them
A124 = ('Task #124 · Session (session_01CXLi5hHQFMD1MvbchdbjAU) answered: Answer to the PM\'s plan question (move 16295): don\'t plan it and '
        'don\'t ask again. Jason put #124 on hold himself (2026-12-03 ~16:05 UTC: reworking plan sales; he brings it to the CEO when ready).')
A135 = ('Task #135 · Session (session_01CXLi5hHQFMD1MvbchdbjAU) answered: Answer to the PM\'s plan question (move 16296): don\'t plan it. '
        'Already recorded (move 16280): #135 is a watched condition on the capacity test (#107, B.6).')
Q = 'Task #124 · Project Manager (pm-run 50070000000, plan 000) asked: PM plan (#2035): not planned — a Founder (Tier 5) ruling'


def _dt(i, *ls):
    return {'id': i, 'title': 'T%d' % i, 'stage': 'Planning', 'goal': '', 'done_when': '', 'history': [['2026-12-17 13:00:00', 'x', l] for l in ls]}


def test_r4c_an_answer_that_says_not_to_plan_is_a_watched_condition():
    assert T.answered_hold(_dt(124, Q, A124)).startswith("Answer to the PM's plan question (move 16295): don't plan it")
    assert T.answered_hold(_dt(135, Q, A135)).startswith("Answer to the PM's plan question (move 16296)")
    assert T.answered_hold(_dt(1, Q, 'Task #1 · Session (s) answered: yes, plan it with the CFO\'s amount')) == ''
    assert T.answered_hold(_dt(124, Q, A124, 'Task #124 · Session (s) edited: goal: sell the core plans')) == '', 'new evidence after it'


def test_r4c_do_groups_records_it_once_and_never_plans_it(tmp_path):
    import json
    done = tmp_path / 'done'; (done / 'run-1').mkdir(parents=True)
    (done / 'run-1' / 'verdicts.json').write_text(json.dumps({'tickets': [{'id': 124, 'verdict': 'do', 'scope': 'missing', 'done_when': 'missing', 'priority': 'P3'},
                                                          {'id': 135, 'verdict': 'do', 'scope': 'missing', 'done_when': 'missing', 'priority': 'P3'}]}))
    q = {'tickets': [_dt(124, Q, A124), _dt(135, Q, A135)]}
    plans, acts = [], []
    T.do_groups(q, str(done), plans=plans, acts=acts)
    assert plans == [], plans
    assert sorted(a['id'] for a in acts) == [124, 135] and all(a['note'].startswith(T.WATCH) for a in acts)
    # once recorded, the next read has its watch: no second record
    q2 = {'tickets': [dict(_dt(124, Q, A124), watch=acts[0]['note'][len(T.WATCH):])]}
    acts2 = []
    T.do_groups(q2, str(done), plans=[], acts=acts2)
    assert acts2 == []
