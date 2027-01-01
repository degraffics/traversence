#!/usr/bin/env python3
"""#2525 (the privacy guard's 22519 (6)): this repository is public, so support_move.py takes a private support ticket's number, kind and
outcome only. A private ticket (releases/support-private.json, written by the site: ids and session keys) refuses any words (--note,
--evidence, --why, --question) and any actions; with none, the move carries PRIVATE_WORDS. An open ticket's moves are as before.
    python3 tools/support-step5-tests/test_support_move_private.py"""
import os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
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


sm.private_list = lambda: ({41}, {'ses-private1'})   # sample data: ticket 41 and key ses-private1 are private
d = {'moves': []}
r = refused(lambda: sm.add_record(d, 'decision', 'the member said SECRET', 'Builder', 's1', ticket=41, context=20))
ok('a record with words on a private ticket is refused, naming --note, nothing added', 'private' in r and '--note' in r and not d['moves'])
n = sm.add_record(d, 'decision', '', 'Builder', 's1', ticket=41, context=20)
ok('a record on a private ticket with no words carries its kind and PRIVATE_WORDS only', d['moves'][-1]['note'] == sm.PRIVATE_WORDS and d['moves'][-1]['evidence'] == sm.PRIVATE_WORDS and n == 1)
ok('by its session key too', 'private' in refused(lambda: sm.add_record(d, 'start', 'SECRET', 'Builder', 's1', key='ses-private1', context=20)))
r = refused(lambda: sm.add_result(d, 7, 41, 'done', 'checked SECRET', 's1'))
ok('a result with evidence on a private ticket is refused', 'private' in r and '--evidence' in r)
ok('a result with actions on a private ticket is refused', 'private' in refused(lambda: sm.add_result(d, 7, 41, 'done', '', 's1', [{'type': 'reply', 'body': 'x'}])))
ok('a question on a private ticket is asked on its page', 'page' in refused(lambda: sm.add_result(d, 7, 41, 'question', '', 's1', to='the Project Manager')))
sm.add_result(d, 7, 41, 'nogo', '', 's1')
ok('a result with no words: its outcome and PRIVATE_WORDS', d['moves'][-1]['outcome'] == 'nogo' and d['moves'][-1]['evidence'] == sm.PRIVATE_WORDS)
sm.add_record(d, 'decision', 'an open ticket keeps its words', 'Builder', 's1', ticket=42, context=20)
ok('an open ticket\'s record keeps its words, as before', d['moves'][-1]['note'] == 'an open ticket keeps its words')
ok('no move written here carries a private word', 'SECRET' not in str(d))
print('%d failed' % fails)


def test_all_checks_pass():
    """pytest's view of the checks above, run as the module loads (sm-main-tests-2: no sys.exit at collection)."""
    assert fails == 0, '%d failed' % fails


if __name__ == '__main__':
    sys.exit(1 if fails else 0)
