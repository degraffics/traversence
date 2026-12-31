#!/usr/bin/env python3
"""tools/workflow-tests/test_numeric_key.py — support key sm-numeric-key (move 1147): an all-digit --key is the ticket's number.

On 2026-12-31 'support_move.py record … --key 322' wrote {"key": "322"} with no ticket number; support_gates.thread() linked records only by
a number, or by a real key carried with it, so C2e's gates (moves 1097, 1121, 1130, 1131) were dropped and release-send stalled 25 minutes.
Writer side: support_move.py stores --key 322 as --ticket 322 (a notice on stderr). Reader side: support_gates links an all-digit key to
that ticket number, so the old records count again.
  python3 tools/workflow-tests/test_numeric_key.py   (exit 0: no check failed)
"""
import contextlib, io, json, os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import support_gates as sg  # noqa: E402
import support_move as sm  # noqa: E402

S = 'session_01BUILDERxxxxxxxxxxxxxxx'


class Writer(unittest.TestCase):
    def test_digit_key_is_recorded_as_the_ticket(self):
        d = {'moves': []}
        err = io.StringIO()
        with contextlib.redirect_stderr(err):
            sm.add_record(d, 'start', 'build', 'builder', S, 0, '322', context=20)
        m = d['moves'][-1]
        self.assertEqual(m.get('ticket'), 322)
        self.assertNotIn('key', m)
        self.assertIn('recorded as --ticket 322', err.getvalue())

    def test_digit_key_with_same_ticket_is_one_ticket(self):
        d = {'moves': []}
        with contextlib.redirect_stderr(io.StringIO()):
            sm.add_record(d, 'start', 'build', 'builder', S, 322, ' 322 ', context=20)
        self.assertEqual(d['moves'][-1]['ticket'], 322)

    def test_digit_key_with_another_ticket_is_refused(self):
        with self.assertRaises(SystemExit):
            sm.add_record({'moves': []}, 'start', 'build', 'builder', S, 321, '322', context=20)

    def test_a_real_key_is_kept(self):
        d = {'moves': []}
        err = io.StringIO()
        with contextlib.redirect_stderr(err):
            sm.add_record(d, 'start', 'build', 'builder', S, 0, 'sm-numeric-key', context=20)
        self.assertEqual(d['moves'][-1]['key'], 'sm-numeric-key')
        self.assertNotIn('ticket', d['moves'][-1])
        self.assertEqual(err.getvalue(), '')

    def test_written_record_is_on_the_thread(self):
        d = {'moves': []}
        with contextlib.redirect_stderr(io.StringIO()):
            sm.add_record(d, 'start', 'build', 'builder', S, 0, '322', context=20)
        self.assertEqual(len(sg.thread(d['moves'], 322)), 1)


class Reader(unittest.TestCase):
    OLD = [{'n': 1097, 'event': 'record', 'kind': 'start', 'note': 'C2e build', 'session': S, 'key': '322'},
           {'n': 1130, 'event': 'record', 'kind': 'decision', 'gate': 'tier4', 'verdict': 'go', 'sha': 'c' * 64, 'key': '322'},
           {'n': 1200, 'event': 'record', 'kind': 'start', 'key': '3220'}]

    def test_old_digit_key_records_count_on_their_ticket(self):
        got = [m['support_n'] for m in sg.thread(self.OLD, 322)]
        self.assertEqual(got, [1097, 1130])
        self.assertEqual([m['support_n'] for m in sg.thread(self.OLD, '', '322')], [1097, 1130])

    def test_all_records_names_the_ticket(self):
        self.assertEqual([m['id'] for m in sg.all_records(self.OLD)[:2]], [322, 322])

    def test_builder_rule_sees_the_old_start(self):
        self.assertTrue(sg.builder_problem('tier4', S, self.OLD, 322))

    def test_real_moves_1097_1121_1130_1131_count_on_322(self):
        d = json.load(open(os.path.join(DOCS, sg.SUPPORT)))
        got = {m['support_n'] for m in sg.thread(d['moves'], 322)}
        self.assertTrue({1097, 1121, 1130, 1131} <= got, got)


if __name__ == '__main__':
    unittest.main()
