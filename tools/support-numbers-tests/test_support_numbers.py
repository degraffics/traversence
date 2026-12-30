#!/usr/bin/env python3
"""Support key sm-key-number (move 577): a new support ticket's number comes back to main by itself.

The site writes releases/support-numbers.json after each support move (SupportQueue::publishNumbers; its pure numbersText is
tested by test_numbers_text.php). Here: support_gates.read_main joins each key to its number (so support_move.py find --key and the
gates' linked() find it), and ticket.py accepts an open support ticket by its number or key (checkout, zipcheck, send.py).
  python3 tools/support-numbers-tests/test_support_numbers.py   (exit 0: no check failed)
"""
import json, os, shutil, subprocess, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import support_gates as sg  # noqa: E402
import support_move as sm  # noqa: E402

NUMS = {'tickets': [{'id': 323, 'no': 'TRV-20261230-00009', 'status': 'Incoming', 'key': 'sm-key-number'},
                    {'id': 320, 'no': 'TRV-20261230-00006', 'status': 'Resolved', 'key': 'sm-done'},
                    {'id': 58, 'no': 'TRV-20261201-00001', 'status': 'Resolving'}]}
MOVES = {'moves': [{'n': 577, 'event': 'new', 'key': 'sm-key-number', 'subject': 's', 'session': 'session_x'},
                   {'n': 578, 'event': 'record', 'kind': 'start', 'key': 'sm-key-number', 'note': 'n', 'session': 'session_x'}]}


class Numbers(unittest.TestCase):
    def setUp(self):
        self.d = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.d, 'releases'))
        json.dump(MOVES, open(os.path.join(self.d, 'releases', 'support-moves.json'), 'w'))
        json.dump(NUMS, open(os.path.join(self.d, 'releases', 'support-numbers.json'), 'w'))
        os.environ['TICKET_DOCS'] = self.d
        import ticket
        self.tk = ticket

    def tearDown(self):
        shutil.rmtree(self.d)
        os.environ.pop('TICKET_DOCS', None)

    def test_read_main_links_key_to_number(self):   # not a git checkout: read_main reads the files
        moves = sg.read_main(self.d)
        ids, keys = sg.linked(moves, '', 'sm-key-number')
        self.assertEqual(ids, {'323'})
        self.assertEqual(sm.find({'moves': moves}, 'sm-key-number'), [('323', 'sm-key-number')])
        th = sg.thread(moves, 323)
        self.assertEqual([m['support_n'] for m in th], [578])   # a record by key lands on the number's thread

    def test_without_the_file_nothing_changes(self):
        os.remove(os.path.join(self.d, 'releases', 'support-numbers.json'))
        self.assertEqual(sm.find({'moves': sg.read_main(self.d)}, 'sm-key-number'), [(None, 'sm-key-number')])
        self.assertIsNone(self.tk.support_open('323', self.d))

    def test_ticket_py_accepts_open_support_ticket(self):
        self.assertEqual(self.tk.support_open('323', self.d), 323)
        self.assertEqual(self.tk.support_open('#323', self.d), 323)
        self.assertEqual(self.tk.support_open('sm-key-number', self.d), 323)
        self.assertIsNone(self.tk.support_open('sm-done', self.d))   # Resolved: not open
        self.assertIsNone(self.tk.support_open('nope', self.d))
        self.assertEqual(self.tk.resolve('sm-key-number', self.d), (323, '', ''))
        self.assertEqual(self.tk.check(323, self.d), '')
        self.assertNotEqual(self.tk.check('sm-done', self.d), '')   # falls through to the Work queue's rules, which refuse it

    def test_number_moves_carry_no_n(self):
        self.assertEqual(sg.number_moves(NUMS['tickets']), [{'event': 'number', 'ticket': 323, 'key': 'sm-key-number'},
                                                           {'event': 'number', 'ticket': 320, 'key': 'sm-done'}])


if __name__ == '__main__':
    unittest.main()
