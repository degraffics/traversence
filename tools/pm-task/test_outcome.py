import os, sys, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import outcome as o

GOOD = {'TICKET': '923', 'KIND': 'apply', 'CALL': '923-261204013500', 'AS': 'PM task call (923-261204013500)', 'MAX_TURNS': '40', 'MINUTES': '45'}


class UsageStop(unittest.TestCase):
    """#1126: a session Claude's usage limit stopped is the machinery's (TaskCall::USAGE_WORDS), never the ticket's failure."""
    def test_usage_words(self):
        st, line = o.verdict([{'type': 'result', 'subtype': 'success', 'is_error': True, 'result': 'Claude AI usage limit reached|1765500000', 'total_cost_usd': 0.4}])
        self.assertEqual(st, 'failed'); self.assertIn('the machinery: usage-stopped', line); self.assertIn('(cost $0.40)', line)

    def test_rejected_status(self):
        msgs = [{'type': 'rate_limit_event', 'rate_limit_info': {'rateLimitType': 'five_hour', 'status': 'rejected', 'resetsAt': 1765500000}},
                {'type': 'result', 'subtype': 'error_during_execution', 'result': ''}]
        st, line = o.verdict(msgs)
        self.assertTrue(line.startswith('the machinery: usage-stopped')); self.assertIn('(limit five_hour rejected', line)

    def test_a_verdict_stands(self):
        st, line = o.verdict([{'type': 'result', 'result': 'RESULT: fail — the rate limit test failed'}])
        self.assertEqual(st, 'failed'); self.assertNotIn('usage-stopped', line)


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

    def test_reader_fault_is_its_own_type(self):   # help plan G25: live-read.mjs exit 2 is never 'the live site could not be read'
        import io, contextlib
        os.environ.update(KIND='verify', READ_OK='2'); os.environ.pop('GITHUB_OUTPUT', None)
        try:
            buf = io.StringIO()
            with contextlib.redirect_stdout(buf):
                o.main(['read', ''])
        finally:
            os.environ.pop('READ_OK'); os.environ.pop('KIND')
        self.assertIn('status=failed', buf.getvalue()); self.assertIn('reader found no tickets', buf.getvalue())
        self.assertIn('live-read-empty', buf.getvalue()); self.assertNotIn('live site could not be read', buf.getvalue())


class Unlanded(unittest.TestCase):   # help plan G24: a failed apply's zip that never reached main is said, so its release move doesn't count
    def test_failed_apply_names_the_unlanded_zip(self):
        s, l = o.unlanded('apply', 'failed', 'tests failed', 'paid-ledger-6.zip', '', 'PR create failed')
        self.assertEqual(s, 'failed'); self.assertIn('paid-ledger-6.zip is not in releases/inbox on main (PR create failed)', l)

    def test_others_untouched(self):
        self.assertEqual(o.unlanded('apply', 'failed', 'x', 'v.zip', 'abc1234'), ('failed', 'x'))   # it landed
        self.assertEqual(o.unlanded('apply', 'failed', 'x', '', ''), ('failed', 'x'))               # no zip named
        self.assertEqual(o.unlanded('verify', 'failed', 'x', 'v.zip', ''), ('failed', 'x'))
        self.assertEqual(o.unlanded('apply', 'done', 'x', 'v.zip', ''), ('done', 'x'))              # truth() already said it

    def test_post_argv_says_it_once(self):
        env = dict(GOOD, JOB_RESULT='success', STATUS='failed', LINE='tests failed', RUN_URL='u', LAND_WHY='PR #9 not merged', KIND='apply')
        self.assertEqual(o.post_argv(env, ('v.zip', ''))[-1].count('is not in releases/inbox on main'), 1)
        env['STATUS'] = 'done'
        self.assertEqual(o.post_argv(env, ('v.zip', ''))[-1].count('is not in releases/inbox on main'), 1)


class Asked(unittest.TestCase):   # help plan G17: a planning call's question is its result
    def test_question_is_asked(self):
        self.assertEqual(o.verdict([{'type': 'result', 'result': 'x\nRESULT: question — which Launch Checklist item? The PM decides'}]), ('asked', 'which Launch Checklist item? The PM decides'))
        self.assertEqual(o.final('success', 'asked', 'q'), ('asked', 'q'))
        self.assertEqual(o.final('failure', 'asked', 'q'), ('asked', 'q'))
        self.assertIn(': asked · q', o.note('1-2', 'asked', 'q', 'u'))


    def test_read_flips_stale(self):   # help plan G15: the site reads "stale" now (taskcall-g17-628.zip)
        import io, contextlib, json, tempfile
        f = tempfile.NamedTemporaryFile('w', suffix='.json', delete=False)
        json.dump([{'type': 'result', 'result': "RESULT: fail — apply_draft refused: the draft's fingerprint 0123456789abcdef doesn't match the live file"}], f); f.close()
        os.environ.update(KIND='apply'); os.environ.pop('GITHUB_OUTPUT', None)
        try:
            buf = io.StringIO()
            with contextlib.redirect_stdout(buf):
                o.main(['read', f.name])
        finally:
            os.environ.pop('KIND'); os.unlink(f.name)
        self.assertIn('status=stale', buf.getvalue())


class RateLimit(unittest.TestCase):
    """#1014 move 5014 (A0): a run's rate-limit status rides on its line for UsageMeter's second signal."""
    RES = {'type': 'result', 'result': 'RESULT: pass — ok', 'total_cost_usd': 1.234}

    def test_seven_day_first(self):
        msgs = [{'type': 'rate_limit_event', 'rate_limit_info': {'status': 'allowed_warning', 'rateLimitType': 'seven_day', 'utilization': 0.42, 'resetsAt': 1797548400}},
                {'type': 'rate_limit_event', 'rate_limit_info': {'status': 'allowed', 'rateLimitType': 'five_hour', 'utilization': 0.1}}, self.RES]
        self.assertEqual(o.verdict(msgs), ('done', 'ok (cost $1.23) (limit seven_day allowed_warning 42%, resets 2026-12-17T23:00:00Z)'))

    def test_none_is_as_before(self):
        self.assertEqual(o.verdict([self.RES]), ('done', 'ok (cost $1.23)'))

    def test_odd_words_are_dropped(self):
        msgs = [{'type': 'rate_limit_event', 'rate_limit_info': {'status': 'x) (cost $99', 'rateLimitType': 'seven_day'}}, self.RES]
        self.assertEqual(o.verdict(msgs), ('done', 'ok (cost $1.23)'))



class ToolsOnly(unittest.TestCase):
    """#1136: a tools-only apply is done only when main holds its branch's commit."""
    SHA = 'a' * 40
    WHY = 'pm-task-1032-261211160000 is in main (%s, PR #9)' % ('a' * 40)

    def test_commit_only_for_this_calls_branch_and_only_when_main_holds_it(self):
        self.assertEqual(o.tools_commit('1032-261211160000', self.WHY, lambda s: True), self.SHA)
        self.assertEqual(o.tools_commit('1032-261211160000', self.WHY, lambda s: False), '')
        self.assertEqual(o.tools_commit('7-261211160000', self.WHY, lambda s: True), '')
        self.assertEqual(o.tools_commit('1032-261211160000', 'v.zip is in main (abc)', lambda s: True), '')
        self.assertEqual(o.tools_commit('1032-261211160000', '', lambda s: True), '')

    def test_truth(self):
        st, line = o.truth('apply', 'done', 'tests pass', '', '', self.WHY, self.SHA)
        self.assertEqual(st, 'done'); self.assertTrue(line.endswith('landed on main with no site release (%s)' % self.SHA))
        st, line = o.truth('apply', 'done', 'tests pass', '', '', 'the branch changes app/x.php, outside tools/ and .github/', '')
        self.assertEqual(st, 'failed'); self.assertIn('named no zip on the ticket', line)
        # call 10-261212071225: a branch that lost the race to main says why, still read as not on main (TaskCall::NOT_ON_MAIN)
        race = 'the PR for branch pm-task-10-261212071225 could not be opened (x); merging it into main directly was refused: main kept moving (8 tries)'
        st, line = o.truth('apply', 'done', 'tests pass', '', '', race, '')
        self.assertEqual(st, 'failed'); self.assertIn('named no zip on the ticket and its branch did not land on main: ' + race, line)
        st, line = o.truth('apply', 'done', 'tests pass', '', '', 'no zip named on the ticket', '')
        self.assertNotIn('did not land', line)
        self.assertEqual(o.truth('apply', 'failed', 'x', '', '', self.WHY, self.SHA), ('failed', 'x'))
        self.assertEqual(o.truth('verify', 'done', 'x', '', '', self.WHY, self.SHA), ('done', 'x'))
        st, line = o.truth('apply', 'done', 'ok', 'v.zip', 'abc123', '', self.SHA)   # a zip named: the release path, as before
        self.assertEqual(st, 'done'); self.assertIn('v.zip reached releases/inbox on main', line)

    def test_post_argv(self):
        env = {'TICKET': '1032', 'KIND': 'apply', 'CALL': '1032-261211160000', 'AS': 'PM task call (1032-261211160000)', 'JOB_RESULT': 'success', 'STATUS': 'done', 'LINE': 'ok', 'LAND_WHY': self.WHY}
        self.assertIn('Task call 1032-261211160000: done · ok · landed on main with no site release (%s)' % self.SHA, o.post_argv(env, ('', ''), self.SHA)[-1])
        self.assertIn(': failed · ', o.post_argv(env, ('', ''), '')[-1])

if __name__ == '__main__':
    unittest.main()


def test_evidence_max_turns_after_landing():
    # #1200's apply 1200-261212125405: built, tests passed, zip named and landed, then out of turns with no RESULT line ($2.90)
    import outcome
    s, line = outcome.evidence('apply', 'failed', 'stopped at its max turns with no RESULT line (cost $2.90)', 'one-scheduler-call-1200.zip', 'abc1234')
    assert s == 'done' and 'judged by its evidence' in line and 'one-scheduler-call-1200.zip reached releases/inbox on main (abc1234)' in line
    assert outcome.evidence('apply', 'failed', 'no RESULT line in its answer', 'z.zip', '')[0] == 'failed'      # not landed: stays failed
    assert outcome.evidence('verify', 'failed', 'no RESULT line in its answer', 'z.zip', 'abc')[0] == 'failed'  # a verify has no zip evidence
    assert outcome.evidence('apply', 'failed', 'its check failed', 'z.zip', 'abc')[0] == 'failed'               # a real failure stays one
