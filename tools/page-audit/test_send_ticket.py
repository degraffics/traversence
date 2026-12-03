#!/usr/bin/env python3
"""No release without its Work-queue ticket (Jason, 2026-11-28: "Work queue is our only development lane so never bypass it!").

send.py refuses a zip whose release.json has no "ticket" before anything is claimed, checked, recorded or put in the inbox;
an id, "#id" or a seeded ticket's exact title passes the rule. Run: python3 tools/page-audit/test_send_ticket.py
"""
import json, os, subprocess, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import ticket  # noqa: E402

DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))


def send(plan):
    """Run send.py on a one-file zip with this release.json, against an empty mirror: (exit code, what it said)."""
    t = tempfile.mkdtemp()
    z = os.path.join(t, 'ticket-rule-test.zip')
    with zipfile.ZipFile(z, 'w') as f:
        f.writestr('release.json', json.dumps(plan))
        f.writestr('app/lib/Nothing.php', '<?php\n')
    os.makedirs(os.path.join(t, 'mirror'))
    r = subprocess.run([sys.executable, os.path.join(HERE, 'send.py'), z, '--mirror', os.path.join(t, 'mirror'), '--note', 'test'],
                       capture_output=True, text=True, env={**os.environ, 'CLAUDE_CODE_REMOTE_SESSION_ID': '', 'CLAUDE_SESSION_ID': ''})
    return r.returncode, r.stdout + r.stderr


class TicketRule(unittest.TestCase):
    def test_refused_without_a_ticket(self):
        for plan in ({'title': 't', 'why': 'w', 'changes': [{'what': 'a', 'where': 'b'}]}, {'title': 't', 'ticket': ''}, {'title': 't', 'ticket': 0},
                     {'title': 't', 'ticket': None}, {'title': 't', 'ticket': -4}, {'title': 't', 'ticket': 'a title nobody seeded'}, {'title': 't', 'ticket': True}):
            code, said = send(plan)
            self.assertNotEqual(code, 0, plan)
            self.assertIn('Refused (nothing was claimed, nothing sent)', said, plan)
            self.assertIn('ticket', said)

    def test_the_refusal_says_the_way_forward(self):
        _, said = send({'title': 't'})
        self.assertIn('https://traversence.com/admin/config/control#cb-wq', said)   # never a dead end
        self.assertIn('No ticket, no work: open it through Create new ticket first', said)

    def test_nothing_is_recorded_or_put_in_the_inbox(self):
        send({'title': 't'})
        self.assertFalse(os.path.exists(os.path.join(DOCS, 'deliveries', 'ticket-rule-test.json')))
        self.assertFalse(os.path.exists(os.path.join(DOCS, 'releases', 'inbox', 'ticket-rule-test.zip')))


def fixture():
    """A docs folder with the site's list (build-requests.json) and the sessions' moves (queue-moves.json)."""
    d = tempfile.mkdtemp()
    os.makedirs(os.path.join(d, 'site-audit', 'results')); os.makedirs(os.path.join(d, 'releases'))
    reqs = [{'id': 7, 'what': 'Open at planning', 'stage': 'planning', 'ticket': 'work'}, {'id': 8, 'what': 'At building', 'stage': 'building', 'ticket': 'work'},
            {'id': 9, 'what': 'Done stage', 'stage': 'confirmation', 'ticket': 'work'}, {'id': 10, 'what': 'A brief', 'stage': 'brief', 'ticket': 'resolution'},
            {'id': 11, 'what': 'An old task', 'stage': '', 'ticket': 'work'}]
    json.dump({'requests': reqs}, open(os.path.join(d, 'site-audit', 'results', 'build-requests.json'), 'w'))
    json.dump({'moves': [{'n': 1, 'session': 's', 'new': {'what': 'Opened by a session, id pending'}}, {'n': 2, 'session': 's', 'new': {'what': 'At building'}},
                         {'n': 3, 'session': 's', 'new': {'what': 'Withdrawn early'}}, {'n': 4, 'session': 's', 'what': 'Withdrawn early', 'withdraw': 'dup'}]},
              open(os.path.join(d, 'releases', 'queue-moves.json'), 'w'))
    return d


class OpenTickets(unittest.TestCase):
    """No ticket, no work (Jason, 2026-12-03): an id on the site's list at Planning, Building or Implementation, or a title
    a session opened whose id is still pending."""
    def setUp(self):
        self.d = fixture()

    def test_open_ids_pass(self):
        for v in (7, '7', '#8', 11):
            self.assertEqual(ticket.check(v, self.d), '', v)

    def test_unknown_or_closed_ids_are_refused(self):
        for v in (99, '#99', 9, 10):
            self.assertIn('No ticket, no work', ticket.check(v, self.d), v)
        self.assertIn('is at confirmation', ticket.check(9, self.d))

    def test_a_listed_title_resolves_to_its_id(self):
        self.assertEqual(ticket.resolve(' At  building ', self.d), (8, '', ''))

    def test_a_pending_title_passes_until_listed(self):
        self.assertEqual(ticket.resolve('Opened by a session, id pending', self.d), (None, 'Opened by a session, id pending', ''))
        self.assertIn('No ticket, no work', ticket.check('Withdrawn early', self.d))
        self.assertIn('No ticket, no work', ticket.check('a title nobody opened', self.d))

    def test_ids_only_refuses_titles(self):
        self.assertIn('not a title', ticket.check('Opened by a session, id pending', self.d, ids_only=True))
        self.assertEqual(ticket.check(7, self.d, ids_only=True), '')

    def test_no_list_says_fetch(self):
        self.assertIn('fetch main', ticket.check(7, tempfile.mkdtemp()))

    def test_the_seeds_titles_are_still_read(self):
        self.assertTrue(any(x.startswith('Launch gate 1:') for x in ticket.seeded()))

    def test_the_gates_call_it(self):
        for f, w in (('send.py', 'ticket_rule.check('), ('zipcheck.py', 'ticket_rule.check('), ('checkout.py', 'ticket_rule.resolve('), ('queue.py', 'ticket_rule.check('),
                     (os.path.join('..', 'batch', 'batch.py'), 'ids_only=True')):
            self.assertIn(w, open(os.path.join(HERE, f), encoding='utf-8').read(), f)

if __name__ == '__main__':
    unittest.main()
