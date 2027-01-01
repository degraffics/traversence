#!/usr/bin/env python3
"""#2263 Release A (A2: started and question): support_move.py's result form (the return contract) and its refusals; the done and cannot forms keep working.
    python3 tools/support-step5-tests/test_support_move_result.py"""
import json, os, sys, tempfile

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
import support_move as sm  # noqa: E402

fails = 0


def ok(name, cond):
    global fails
    print(('PASS ' if cond else 'FAIL ') + name)
    fails += 0 if cond else 1


def refused(fn):
    try:
        fn()
    except SystemExit as e:
        return str(e)
    return ''


d = {'moves': [{'n': 4, 'task': 1, 'ticket': 1, 'event': 'task_done', 'evidence': 'x', 'session': 's'}]}
n = sm.add_result(d, 10, 2, 'done', 'checked the page', 'st-10', [{'type': 'ruling', 'text': 'go on', 'cite': '0184'}, {'type': 'set_field', 'field': 'done_when', 'value': 'every line', 'cite': 'Jason'}])
m = d['moves'][-1]
ok('result: n is the next one, the move carries outcome, evidence and its typed actions', n == 5 and m['event'] == 'result' and m['outcome'] == 'done' and len(m['actions']) == 2 and m['task'] == 10 and m['ticket'] == 2)
sm.add_result(d, 11, 2, 'question', 'two pages are named', 'st-11', [], 'Project Manager', 'Which page?')
ok('result question: names its owner and its one question', d['moves'][-1]['to'] == 'Project Manager' and d['moves'][-1]['question'] == 'Which page?')
ok('refused: an outcome that is not done, nogo or question', 'outcome' in refused(lambda: sm.add_result(d, 1, 1, 'maybe', 'x', 's')))
ok('refused: no evidence', 'evidence' in refused(lambda: sm.add_result(d, 1, 1, 'done', ' ', 's')))
ok('refused: a question with no owner', 'owner' in refused(lambda: sm.add_result(d, 1, 1, 'question', 'x', 's', [], '', 'why?')))
ok('refused: an action with no known type', 'type' in refused(lambda: sm.add_result(d, 1, 1, 'done', 'x', 's', [{'type': 'delete'}])))
ok('refused: set_field without a cite', 'cite' in refused(lambda: sm.add_result(d, 1, 1, 'done', 'x', 's', [{'type': 'set_field', 'field': 'tier', 'value': 3}])))
ok('nothing is added by a refusal', len(d['moves']) == 3)
with tempfile.TemporaryDirectory() as t:
    f = os.path.join(t, 'm.json')
    json.dump({'moves': []}, open(f, 'w'))
    a = sm.add(f, 3, 1, 'the old done form', 'st-3'); b = sm.add_cannot(f, 4, 1, 'needs the live site to read it', 'st-4')
    mm = json.load(open(f))['moves']
    ok('the old done and cannot forms still write their moves', (a, b) == (1, 2) and mm[0]['event'] == 'task_done' and mm[1]['event'] == 'cannot')
# #2263 A2: the run's start (support-task.yml's first step) and the question action
d2 = {'moves': [{'n': 7}]}
n = sm.add_started(d2, 12, 3, 'st-12-261223190000', '987')
m = d2['moves'][-1]
ok('started: the next n, the move names its task, ticket, call and run, with evidence', n == 8 and m['event'] == 'started' and m['task'] == 12 and m['ticket'] == 3 and m['call'] == 'st-12-261223190000' and m['run'] == '987' and m['evidence'] and m['session'] == 'st-12-261223190000')
ok('refused: a start with no call or no run', 'call' in refused(lambda: sm.add_started(d2, 1, 1, '', '1')) and 'run' in refused(lambda: sm.add_started(d2, 1, 1, 'st-1', ' ')))
ok('a question is an action type the applier takes', 'question' in sm.ACTION_TYPES and refused(lambda: sm.check_actions([{'type': 'question', 'task_id': 1, 'to': 'PM', 'question': 'Which?'}])) == '')
print('%d failed' % fails)


def test_all_checks_pass():
    """pytest's view of the checks above, run as the module loads (sm-main-tests-2: no sys.exit at collection)."""
    assert fails == 0, '%d failed' % fails


if __name__ == '__main__':
    sys.exit(1 if fails else 0)
