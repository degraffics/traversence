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



class Stale(unittest.TestCase):
    # calls 4-261210163002 and 891-261210163003, as the sessions worded them, and apply_draft.py's own line
    def test_fingerprint_refusal_is_stale(self):
        for line in ("apply_draft refused: the draft's fingerprint 0123456789abcdef doesn't match the live file",
                     'Refused (stale): app/lib/X.php: the draft names fingerprint 0123456789abcdef, the live file is fedcba9876543210 (redraft it on the live copy). Nothing written.'):
            self.assertEqual(o.stale('apply', 'failed', line), 'stale')

    def test_other_failures_stay_failures(self):
        self.assertEqual(o.stale('apply', 'failed', 'app/lib/X.php block 2 (OLD begins "x") occurs 0 times in the live file, not exactly once'), 'failed')
        self.assertEqual(o.stale('verify', 'failed', "fingerprint doesn't match"), 'failed')
        self.assertEqual(o.stale('verify', 'stale', 'x'), 'failed')
        self.assertEqual(o.stale('apply', 'done', "fingerprint doesn't match"), 'done')

    def test_result_stale_read(self):
        self.assertEqual(o.verdict([{'type': 'result', 'result': 'RESULT: stale — fingerprint'}])[0], 'stale')
        self.assertEqual(o.final('failure', 'stale', 'x'), ('stale', 'x'))


class Truth(unittest.TestCase):
    # call 21-261210163003: "done · … zip sent, PR #2175 open to merge" with nothing in releases/inbox on main
    def test_done_needs_the_zip_on_main(self):
        s, l = o.truth('apply', 'done', 'zip sent, PR #2175 open to merge', 'v.zip', '', 'PR #2175 does not merge with main: x')
        self.assertEqual(s, 'failed'); self.assertIn('not in releases/inbox on main', l); self.assertIn('PR #2175 does not merge', l)
        s, l = o.truth('apply', 'done', 'zip sent', 'v.zip', 'abc1234')
        self.assertEqual(s, 'done'); self.assertIn('v.zip reached releases/inbox on main (abc1234)', l)

    def test_no_zip_named(self):
        self.assertEqual(o.truth('apply', 'done', 'ok', '', '')[0], 'failed')

    def test_others_untouched(self):
        self.assertEqual(o.truth('verify', 'done', 'ok', '', ''), ('done', 'ok'))
        self.assertEqual(o.truth('apply', 'failed', 'x', '', ''), ('failed', 'x'))

    def test_post_argv_applies_truth(self):
        env = dict(GOOD, JOB_RESULT='success', STATUS='done', LINE='zip sent', RUN_URL='u', LAND_WHY='PR #9 not merged')
        self.assertIn(': failed · ', o.post_argv(env, ('v.zip', ''))[-1])
        self.assertIn(': done · ', o.post_argv(env, ('v.zip', 'abc1234'))[-1])
        self.assertIn(': done · ', o.post_argv(env)[-1])



class SiteUnreachable(unittest.TestCase):
    def test_read_failed_is_the_machinerys(self):
        import io, contextlib
        os.environ.update(KIND='verify', READ_OK='0'); os.environ.pop('GITHUB_OUTPUT', None)
        try:
            buf = io.StringIO()
            with contextlib.redirect_stdout(buf):
                o.main(['read', ''])
        finally:
            os.environ.pop('READ_OK'); os.environ.pop('KIND')
        self.assertIn('status=failed', buf.getvalue()); self.assertIn('live site could not be read', buf.getvalue())


if __name__ == '__main__':
    unittest.main()
