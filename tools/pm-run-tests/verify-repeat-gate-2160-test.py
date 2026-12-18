"""#2160: a verify that can't read its page, or a question already answered, isn't run again until something changes
(tools/pm-task/gate.py, TaskCall's matching gap record). Run: python3 tools/pm-run-tests/verify-repeat-gate-2160-test.py"""
import os, sys, json, subprocess, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
GATE = os.path.join(HERE, '..', 'pm-task')
sys.path.insert(0, GATE)
import gate as G

H = lambda *ls: {'id': 139, 'history': [['2026-12-17', 'x', 'Task #139 · ' + l] for l in ls]}
U = "Task call 139-2612170001: it couldn't judge after 2 tries on /admin/growth/meeting-kit (verify-unread; #2067 r2j)"


def test_two_unread_on_one_page_stop_the_third_verify():
    ok, status, line = G.decide(H(U, U), 'verify')
    assert not ok and status == 'asked' and '/admin/growth/meeting-kit' in line and 'Live-read gap closed' in line
    assert G.decide(H(U), 'verify')[0]


def test_a_change_lifts_it():
    assert G.decide(H(U, U, 'Live-read gap closed (#2067 r6g): listing 7'), 'verify')[0]
    assert G.decide(H(U, U, 'Session (s) edited: done_when: x'), 'verify')[0]
    assert G.decide(H(U, U, U.replace('meeting-kit', 'orders')), 'verify')[0] is False


def test_an_answered_question_is_not_asked_again():
    t = H('COO (x) asked: same listing?', 'Session (s) answered: yes, #5')
    ok, status, line = G.decide(t, 'collect')
    assert not ok and 'yes, #5' in line
    assert G.decide(H('COO (x) asked: q', 'Session (s) answered: a', 'Session (s) edited: scope: y'), 'collect')[0]
    assert G.decide(t, 'verify')[0]


def test_unreadable_ticket_lets_the_call_run():
    assert G.decide({'id': 1}, 'verify')[0]
    d = tempfile.mkdtemp(); q = os.path.join(d, 'q.json'); open(q, 'w').write('not json'); out = os.path.join(d, 'o')
    subprocess.check_call([sys.executable, os.path.join(GATE, 'gate.py'), 'decide', q], env=dict(os.environ, TICKET='1', KIND='verify', GITHUB_OUTPUT=out))
    assert 'ok=true' in open(out).read()


def test_cli_writes_the_stop():
    d = tempfile.mkdtemp(); q = os.path.join(d, 'q.json'); json.dump({'tickets': [H(U, U)]}, open(q, 'w')); out = os.path.join(d, 'o')
    subprocess.check_call([sys.executable, os.path.join(GATE, 'gate.py'), 'decide', q], env=dict(os.environ, TICKET='139', KIND='verify', GITHUB_OUTPUT=out))
    s = open(out).read()
    assert 'ok=false' in s and 'status=asked' in s


def test_taskcall_records_the_same_gap():
    src = open(os.path.join(HERE, '..', '..', 'traverse-3way-sync', 'sync-app', 'lib', 'TaskCall.php')).read()
    assert G.GAP in src and G.GAP_END in src


if __name__ == '__main__':
    for n, f in sorted(globals().items()):
        if n.startswith('test_'):
            f(); print('ok', n)
