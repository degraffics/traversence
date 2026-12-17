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
