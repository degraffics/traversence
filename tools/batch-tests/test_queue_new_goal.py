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


if __name__ == '__main__':
    unittest.main()
