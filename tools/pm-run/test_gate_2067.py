"""#2067 r6g (move 18748): (a) #139 isn't re-dispatched after 2 verify-unread on the same page; (b) a repeat question isn't re-asked."""
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'pm-task'))
sys.path.insert(0, HERE)
import gate as G

H = lambda *ls: {'id': 139, 'history': [['2026-12-17', 'x', 'Task #139 · ' + l] for l in ls]}
U = 'Task call 139-2612170001: it couldn\'t judge after 2 tries on /admin/growth/meeting-kit (verify-unread; #2067 r2j)'


def test_139_is_not_run_after_two_unread_on_the_same_page():
    ok, status, line = G.decide(H(U, U), 'verify')
    assert not ok and status == 'asked' and '/admin/growth/meeting-kit' in line and 'Release & QA lead' in line, line
    assert G.decide(H(U), 'verify')[0], 'one unread is not yet a gap'


def test_a_different_page_does_not_count_and_a_change_lifts_it():
    other = U.replace('meeting-kit', 'orders')
    assert G.decide(H(U, other), 'verify')[0]
    assert G.decide(H(U, U, 'Live-read gap closed (#2067 r6g): test listing 7'), 'verify')[0]
    assert G.decide(H(U, U, 'Session (s) edited: done_when: x'), 'verify')[0]


def test_a_repeat_question_with_an_answer_and_nothing_changed_is_not_asked_again():
    t = H('COO (x) asked: same listing?', 'Session (s) answered: yes, #5')
    ok, status, line = G.decide(t, 'scope')
    assert not ok and 'yes, #5' in line
    assert G.decide(t, 'verify')[0] and G.decide(t, 'apply')[0], 'only the question-asking calls'


def test_a_question_without_an_answer_or_after_a_change_runs():
    assert G.decide(H('COO (x) asked: q'), 'scope')[0]
    assert G.decide(H('COO (x) asked: q', 'Session (s) answered: a', 'Session (s) edited: scope: y'), 'scope')[0]
    assert G.decide({'id': 1}, 'scope')[0]
