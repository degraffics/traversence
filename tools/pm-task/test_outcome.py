import os, sys, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import outcome as o

GOOD = {'TICKET': '923', 'KIND': 'apply', 'CALL': '923-261204013500', 'AS': 'PM task call (923-261204013500)', 'MAX_TURNS': '40', 'MINUTES': '45'}


class Check(unittest.TestCase):
    def test_good(self):
        self.assertEqual(o.check(GOOD), '')

    def test_bad_kind_is_refused(self):
        self.assertIn('kind', o.check(dict(GOOD, KIND='draft')))

    def test_turns_injection_refused(self):
        self.assertIn('MAX_TURNS', o.check(dict(GOOD, MAX_TURNS='5 --dangerously')))

    def test_name_must_match_call(self):
        self.assertTrue(o.check(dict(GOOD, AS='Builder')))


class Verdict(unittest.TestCase):
    def test_pass(self):
        s, l = o.verdict([{'type': 'assistant'}, {'type': 'result', 'result': 'work\nRESULT: pass — tests green', 'total_cost_usd': 1.234}])
        self.assertEqual(s, 'done'); self.assertIn('tests green', l); self.assertIn('$1.23', l)

    def test_fail_and_refused(self):
        self.assertEqual(o.verdict([{'type': 'result', 'result': 'RESULT: fail — 2 tests red'}])[0], 'failed')
        self.assertEqual(o.verdict([{'type': 'result', 'result': 'RESULT: refused — no scope'}])[0], 'refused')

    def test_max_turns_and_none(self):
        self.assertIn('max turns', o.verdict([{'type': 'result', 'subtype': 'error_max_turns'}])[1])
        self.assertEqual(o.verdict([])[0], 'failed')


class Final(unittest.TestCase):
    def test_timeout(self):
        self.assertEqual(o.final('cancelled', '', '')[0], 'timeout')

    def test_done_needs_success(self):
        self.assertEqual(o.final('success', 'done', 'ok')[0], 'done')
        self.assertEqual(o.final('failure', 'done', 'ok')[0], 'failed')

    def test_failure_kept(self):
        self.assertEqual(o.final('failure', 'refused', 'x'), ('refused', 'x'))

    def test_post_once_as_outcome_record(self):
        a = o.post_argv(dict(GOOD, JOB_RESULT='cancelled', STATUS='', LINE='', RUN_URL='https://github.com/degraffics/traversence/actions/runs/1'))
        self.assertEqual(a[2:5], ['record', '923', 'outcome'])
        self.assertTrue(a[-1].startswith('Task call 923-261204013500: timeout · '))
        self.assertIn('actions/runs/1', a[-1])


if __name__ == '__main__':
    unittest.main()
