#!/usr/bin/env python3
"""queue.py new carries its goal as goal_words (help plan G29, #628): GaugeTasks::fromGit sets a new ticket's goal field from
'goal_words' and uses 'goal' only to find a parent goal ticket, so #921, #924 and #925 (queue.py new --goal …) were made with no
goal, held at Planning ('Still missing: a goal'), and every stage move after was refused by the Planning gate.
Run: python3 tools/batch-tests/test_queue_new_goal.py
"""
import json, os, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
PA = os.path.normpath(os.path.join(HERE, '..', 'page-audit'))
T = tempfile.mkdtemp()
os.makedirs(os.path.join(T, 'site-audit', 'results'))
os.makedirs(os.path.join(T, 'releases'))
with open(os.path.join(T, 'site-audit', 'results', 'build-requests.json'), 'w') as f:
    json.dump({'requests': []}, f)
with open(os.path.join(T, 'releases', 'queue-moves.json'), 'w') as f:
    json.dump({'moves': []}, f)
os.environ['TICKET_DOCS'] = T
sys.path.insert(0, PA)
import queue as q  # noqa: E402
import ticket  # noqa: E402
ticket.DOCS = T

SENT = []
q.commit = lambda apply, msg, local: (SENT.append(apply({'moves': []})), SENT[-1])[1]


def run(*argv):
    SENT.clear()
    q.main(list(argv) + ['--as', 'Builder (session_x)', '--local'])
    return SENT[-1]['new']


class NewGoal(unittest.TestCase):
    def test_goal_words_carried(self):
        n = run('new', '--gauge', 'area:records', '--what', 'W', '--why', 'Y', '--goal', '  A live harm: tickets held  ')
        self.assertEqual(n['goal_words'], 'A live harm: tickets held')
        self.assertEqual(n['goal'], '  A live harm: tickets held  ')   # still matched to a goal ticket by the site

    def test_session_way_has_none(self):
        n = run('new', '--gauge', 'area:records', '--what', 'W', '--why', 'Y', '--type', 'issue')
        self.assertNotIn('goal_words', n)


class CallOnItsNewTicket(unittest.TestCase):
    """help plan G30: a task call on a ticket the site's list in git doesn't show yet (#996, a minute old) records on it."""
    def rec(self, who, tid):
        SENT.clear()
        q.main(['record', str(tid), 'start', '--note', 'n', '--as', who, '--local'])
        return SENT[-1]

    def test_own_ticket_passes(self):
        self.assertEqual(self.rec('PM task call (99996-261210213326)', 99996)['id'], 99996)

    def test_other_ticket_or_session_refused(self):
        with self.assertRaises(SystemExit):
            self.rec('PM task call (99995-261210213326)', 99996)
        with self.assertRaises(SystemExit):
            self.rec('Builder (session_x)', 99996)


if __name__ == '__main__':
    unittest.main()
