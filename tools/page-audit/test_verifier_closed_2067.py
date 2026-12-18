#!/usr/bin/env python3
"""#2067 r6d (c): a verifier's records on a ticket code closed in the last 30 minutes are accepted and kept on its History.

#2030: a PM task call's pass (commit 438ec5be2) closed it at 20:49 UTC; the independent verifier's records minutes later were
refused by queue.py ("#2030 isn't open"), so its evidence went to handoffs/queue-cleanup-2030.md instead of the ticket. The site
applies a record to a closed ticket (GaugeTasks::fromGit finds it by id), so only queue.py's refusal stood in the way.
Fails on main before r6d (the verifier's record is refused). Run: python3 tools/page-audit/test_verifier_closed_2067.py
"""
import json, os, subprocess, sys, tempfile, time, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = tempfile.mkdtemp()
os.environ['TICKET_DOCS'] = DOCS
LIST = os.path.join(DOCS, 'site-audit', 'results', 'build-requests.json')


def git(*a, at=None):
    env = {**os.environ, 'GIT_AUTHOR_NAME': 't', 'GIT_AUTHOR_EMAIL': 't@t', 'GIT_COMMITTER_NAME': 't', 'GIT_COMMITTER_EMAIL': 't@t'}
    if at:
        env['GIT_AUTHOR_DATE'] = env['GIT_COMMITTER_DATE'] = '@%d +0000' % at
    subprocess.run(['git', '-C', DOCS] + list(a), check=True, capture_output=True, env=env)


def listed(ids, at):
    os.makedirs(os.path.dirname(LIST), exist_ok=True)
    with open(LIST, 'w') as f:
        json.dump({'at': at, 'requests': [{'id': i, 'what': 't%d' % i, 'stage': 'confirmation', 'ticket': 'work'} for i in ids]}, f)
    git('add', '-A'); git('-c', 'commit.gpgsign=false', 'commit', '--allow-empty', '-qm', 'list', at=at)


now = int(time.time())
git('init', '-q')
listed([2030, 77, 2067], now - 3 * 3600)        # #77 left the list over two hours ago
listed([2030, 2067], now - 2 * 3600)
listed([2030, 2067], now - 10 * 60)             # #2030 still listed ten minutes ago
listed([2067], now - 60)                        # closed since (20:49 UTC's close)

sys.path.insert(0, HERE)
import queue as q  # noqa: E402  (tools/page-audit/queue.py: HERE first on the path)
assert hasattr(q, 'move_of'), q.__file__

import ticket as tk  # noqa: E402
made = []
_commit = q.commit
q.commit = lambda f, msg, local=False: (made.append(msg), {'n': len(made)})[1]


# Shared state, fixed 2026-12-18 (#2276, FAILURE-IS-A-TICKET; the cause is ticket.py, now `_docs_now`): ticket.DOCS is read once at import and TICKET_DOCS is overwritten by other tests'
# setUp (test_checkout, test_r12_sends), so in a full page-audit run this module's records went to another test's docs and #2030 read as
# "isn't open". Each class pins both for its own tests, and the module puts back the queue's commit and the environment it found.
_env, _docs = os.environ.get('TICKET_DOCS'), tk.DOCS


def setUpModule():
    pin()


def pin():
    os.environ['TICKET_DOCS'] = DOCS
    tk.DOCS = DOCS
    q.commit = lambda f, msg, local=False: (made.append(msg), {'n': len(made)})[1]


def tearDownModule():
    q.commit = _commit
    tk.DOCS = _docs
    if _env is None:
        os.environ.pop('TICKET_DOCS', None)
    else:
        os.environ['TICKET_DOCS'] = _env


def record(i, as_, role=None, kind='result'):
    argv = ['record', str(i), kind, '--note', 'Verify: fail — e not seen on live', '--as', as_] + (['--role', role] if role else [])
    try:
        q.main(argv)
        return ''
    except SystemExit as x:
        return str(x)


class VerifierOnClosed(unittest.TestCase):
    def setUp(self):
        pin()   # another test file may have changed them since the module was set up

    def test_verifier_record_on_a_ticket_closed_minutes_ago_is_kept(self):
        self.assertEqual(record(2030, 'Verifier (session_01CXLi5jAudoh3zw1VHmAGi1)'), '', '#2030 at 20:49 UTC: refused before r6d')
        self.assertEqual(record(2030, 'Session (s1)', role='verifier', kind='outcome'), '', 'a session recording as role verifier')

    def test_others_are_still_refused(self):
        self.assertIn("isn't open", record(2030, 'Builder (s2)'), 'a builder\'s work never goes on a closed ticket')
        self.assertIn("isn't open", record(77, 'Verifier (s3)'), 'closed over 30 minutes ago: refused')
        self.assertIn("isn't open", record(99999, 'Verifier (s4)'), 'never listed: refused')

    def test_open_ticket_unchanged(self):
        self.assertEqual(record(2067, 'Builder (s5)', role='builder', kind='start'), '')


if __name__ == '__main__':
    unittest.main(verbosity=2)
