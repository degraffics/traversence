#!/usr/bin/env python3
"""queue.py's brief, hold and unhold moves, and records at Brief (Work-queue #201; handoffs/session-jobs/plan-201.md 4, 5).

A ticket at Brief, Waiting for you or On hold takes record, ask, brief, hold and unhold; take, release, stage and design keep
the open-stage rule. Each move is what fromGit applies (tools/needs-founder-tests/needs.php proves the site's side).
Run: python3 tools/needs-founder-tests/test_queue_brief.py
"""
import json, os, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
PA = os.path.normpath(os.path.join(HERE, '..', 'page-audit'))
T = tempfile.mkdtemp()
os.makedirs(os.path.join(T, 'site-audit', 'results'))
os.makedirs(os.path.join(T, 'releases'))
with open(os.path.join(T, 'site-audit', 'results', 'build-requests.json'), 'w') as f:
    json.dump({'requests': [{'id': 124, 'what': 'Decide: a', 'stage': 'brief', 'ticket': 'resolution'},
                            {'id': 128, 'what': 'Decide: b', 'stage': 'waiting', 'ticket': 'resolution'},
                            {'id': 127, 'what': 'Decide: c', 'stage': 'hold', 'ticket': 'resolution'},
                            {'id': 201, 'what': 'Work', 'stage': 'planning', 'ticket': 'work'}]}, f)
with open(os.path.join(T, 'releases', 'queue-moves.json'), 'w') as f:
    json.dump({'moves': []}, f)
os.environ['TICKET_DOCS'] = T
os.chdir(T)   # --local reads the list from the working directory (queue.py move_of): the fixture's, not the checkout's
sys.path.insert(0, PA)
import queue as q  # noqa: E402  (tools/page-audit/queue.py: first on the path)
import ticket  # noqa: E402
ticket.DOCS = T

SENT = []
q.commit = lambda apply, msg, local: (SENT.append(apply({'moves': []})), SENT[-1])[1]
AS = ['--as', 'Builder (session_test)', '--local']


def run(*argv):
    SENT.clear()
    q.main(list(argv) + AS)
    return {k: v for k, v in SENT[-1].items() if k not in ('n', 'at', 'session')}


class BriefMoves(unittest.TestCase):
    def test_brief_field(self):
        self.assertEqual(run('brief', '124', 'why_you', '--note', '0181 §4: his call'), {'id': 124, 'brief': {'fields': {'why_you': '0181 §4: his call'}}})

    def test_brief_send(self):
        self.assertEqual(run('brief', '124', 'send'), {'id': 124, 'brief': {'send': True}})

    def test_brief_refuses_an_unknown_field_or_no_words(self):
        with self.assertRaises(SystemExit):
            run('brief', '124', 'colour', '--note', 'x')
        with self.assertRaises(SystemExit):
            run('brief', '124', 'decision')

    def test_records_at_brief_waiting_and_hold(self):
        for i in ('124', '128', '127'):
            self.assertEqual(run('record', i, 'decision', '--note', 'kept')['record']['body'], 'kept')
            self.assertEqual(run('ask', i, '--note', 'why?')['ask'], 'why?')

    def test_hold_and_unhold(self):
        self.assertEqual(run('hold', '124', '--note', 'Jason is reworking it'), {'id': 124, 'hold': 'Jason is reworking it'})
        self.assertEqual(run('unhold', '127', '--note', 'ready'), {'id': 127, 'unhold': 'ready'})
        self.assertEqual(run('unhold', '127'), {'id': 127, 'unhold': ''})
        with self.assertRaises(SystemExit):
            run('hold', '201')   # a reason is required

    def test_the_open_stage_rule_still_holds_for_work(self):
        for argv in (('take', '124'), ('release', '128', 'x.zip')):
            with self.assertRaises(SystemExit):
                run(*argv)

    def test_brief_answer_relays_the_founders_words(self):
        # #2067 r2k (Jason, #201 move 16304): his answer given in a session, relayed: the site applies it through GaugeTasks::answer
        self.assertEqual(run('brief', '128', 'answer', 'a', '--note', '14 days, as written'),
                         {'id': 128, 'brief': {'answer': {'ans': 'a', 'words': '14 days, as written'}}})
        self.assertEqual(run('brief', '128', 'answer', 'O', '--note', 'Neither: 21 days')['brief']['answer'], {'ans': 'o', 'words': 'Neither: 21 days'})

    def test_brief_answer_refusals(self):
        for argv in (('brief', '128', 'answer', 'a'),                         # no words: his exact words are required
                     ('brief', '128', 'answer', 'x', '--note', 'yes'),        # a, b or o only
                     ('brief', '128', 'answer', '--note', 'yes'),             # no answer letter
                     ('brief', '201', 'answer', 'a', '--note', 'yes'),        # a Work ticket has no brief
                     ('brief', '124', 'answer', 'a', '--note', 'yes'),        # at Brief, its brief not sent
                     ('brief', '127', 'answer', 'a', '--note', 'yes'),        # On hold: not waiting for him
                     ('brief', '999', 'answer', 'a', '--note', 'yes')):       # unknown
            with self.assertRaises(SystemExit, msg=argv):
                run(*argv)

    def test_brief_answer_after_a_send_the_list_hasnt_shown(self):
        # the site's list lags a send by up to its next export: a send move on main for the ticket counts as sent
        mv = os.path.join(T, 'releases', 'queue-moves.json')
        json.dump({'moves': [{'n': 1, 'id': 124, 'brief': {'send': True}, 'session': 'x'}]}, open(mv, 'w'))
        try:
            self.assertEqual(run('brief', '124', 'answer', 'b', '--note', '30 days')['brief']['answer'], {'ans': 'b', 'words': '30 days'})
        finally:
            json.dump({'moves': []}, open(mv, 'w'))

    def test_an_unknown_ticket_is_refused(self):
        with self.assertRaises(SystemExit):
            run('record', '999', 'decision', '--note', 'x')


if __name__ == '__main__':
    unittest.main()
