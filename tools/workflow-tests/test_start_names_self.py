#!/usr/bin/env python3
"""tools/workflow-tests/test_start_names_self.py — support move 1011: a start names the session that runs it, and a mis-named start is voided.

On #326, move 1005 recorded a builder start naming the session manager's session, so gate_roles.builder_problem read the session manager as
#326's builder and refused its planning gates. Done when: support_move.py refuses a start (or a void) whose --session is not the running
session (CLAUDE_CODE_REMOTE_SESSION_ID; where unknown, --session must equal --self); `record void --move N --reason …` writes a new record,
never editing the start, allowed only to the session the start names or the session manager; support_gates and gate_roles ignore a voided start.
  python3 tools/workflow-tests/test_start_names_self.py   (exit 0: no check failed)
"""
import copy, datetime, os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import gate_roles  # noqa: E402
import support_gates as sg  # noqa: E402
import support_move as sm  # noqa: E402

B = 'session_01BUILDERxxxxxxxxxxxxxxx'
SM = sg.SESSION_MANAGER[0]
OTHER = 'session_01OTHERxxxxxxxxxxxxxxxx'
T = 326
NOW = datetime.datetime(2026, 12, 31, 15, 0, tzinfo=datetime.timezone.utc)


def thread_with_misnamed_start():
    """#326's shape: a builder's start that names the session manager."""
    d = {'moves': [{'n': 1, 'event': 'new', 'key': 'k326', 'ticket': T}]}
    n = sm.add_record(d, 'start', 'r3c started', 'Builder (r3c)', SM, T, context=20, now=NOW)   # support move 1158: a builder passes its context
    return d, n


class SelfCheck(unittest.TestCase):
    def test_start_naming_another_session_is_refused(self):
        self.assertIn('names the session that runs it', sm.self_problem('start', SM, B))

    def test_start_naming_the_running_session_passes(self):
        self.assertEqual(sm.self_problem('start', B, B), '')
        self.assertEqual(sm.self_problem('start', 'Session (%s)' % B, B), '')

    def test_other_kinds_are_not_checked(self):
        self.assertEqual(sm.self_problem('decision', SM, B), '')

    def test_unknown_running_session_needs_self(self):
        self.assertIn('--self', sm.self_problem('start', B, ''))
        self.assertIn('is not --self', sm.self_problem('start', SM, '', B))
        self.assertEqual(sm.self_problem('start', B, '', B), '')

    def test_void_is_checked_too(self):
        self.assertIn('names the session that runs it', sm.self_problem('void', OTHER, SM))

    def test_running_session_reads_the_remote_id(self):
        self.assertEqual(sm.running_session({'CLAUDE_CODE_REMOTE_SESSION_ID': 'cse_01BUILDERxxxxxxxxxxxxxxx'}), B)
        self.assertEqual(sm.running_session({'CLAUDE_CODE_SESSION_ID': 'ea19266a-ddf2-54ff-b349-a42b93768977'}), '')


class Void(unittest.TestCase):
    def test_misnamed_start_blocks_planning_until_voided(self):
        d, n = thread_with_misnamed_start()
        self.assertIn('never the builder', sg.builder_problem('planning', SM, d['moves'], T))
        before = copy.deepcopy(d['moves'])
        v = sm.add_void(d, n, 'named the session manager, not the builder', SM, now=NOW)
        self.assertEqual(d['moves'][:len(before)], before, 'the start is never edited')
        mv = d['moves'][-1]
        self.assertEqual((mv['n'], mv['voids'], mv['kind'], mv['ticket']), (v, n, 'action', T))
        self.assertIn(mv['kind'], sm.RECORD_KINDS)
        self.assertEqual(sg.builder_problem('planning', SM, d['moves'], T), '')
        self.assertNotIn(n, [m['support_n'] for m in sg.thread(d['moves'], T)])
        self.assertNotIn(n, [m['support_n'] for m in sg.all_records(d['moves'])])

    def test_void_by_the_named_session(self):
        d, n = thread_with_misnamed_start()
        d['moves'][-1]['session'] = B
        sm.add_void(d, n, 'wrong ticket', B, now=NOW)
        self.assertIn(n, sg.voided(d['moves']))

    def test_void_by_another_session_is_refused(self):
        d, n = thread_with_misnamed_start()
        with self.assertRaises(SystemExit) as e:
            sm.add_void(d, n, 'not mine', OTHER, now=NOW)
        self.assertIn('only the session', str(e.exception))

    def test_void_needs_a_reason_and_a_start(self):
        d, n = thread_with_misnamed_start()
        with self.assertRaises(SystemExit):
            sm.add_void(d, n, '', SM, now=NOW)
        with self.assertRaises(SystemExit):
            sm.add_void(d, 1, 'not a start', SM, now=NOW)
        sm.add_void(d, n, 'once', SM, now=NOW)
        with self.assertRaises(SystemExit) as e:
            sm.add_void(d, n, 'twice', SM, now=NOW)
        self.assertIn('already void', str(e.exception))

    def test_hand_written_void_from_another_session_is_ignored(self):
        d, n = thread_with_misnamed_start()
        d['moves'].append({'n': 99, 'event': 'record', 'kind': 'action', 'voids': n, 'session': OTHER, 'ticket': T, 'note': 'x'})
        self.assertNotIn(n, sg.voided(d['moves']))
        self.assertIn('never the builder', sg.builder_problem('planning', SM, d['moves'], T))

    def test_gate_roles_ignores_a_voided_start(self):
        d, n = thread_with_misnamed_start()
        sm.add_void(d, n, 'misnamed', SM, now=NOW)
        raw = [sg.as_gate_move(m, T) for m in d['moves'] if m.get('event') == 'record']   # gates() shape, the void not yet applied
        self.assertEqual(gate_roles.builder_problem('planning', SM, raw, T), '')
        unvoided = [m for m in raw if not m['record'].get('voids')]
        self.assertIn('never the builder', gate_roles.builder_problem('planning', SM, unvoided, T))
        forged = unvoided + [dict(raw[-1], session=OTHER)]
        self.assertIn('never the builder', gate_roles.builder_problem('planning', SM, forged, T))


if __name__ == '__main__':
    unittest.main()
