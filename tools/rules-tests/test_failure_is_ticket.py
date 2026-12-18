"""FAILURE-IS-A-TICKET (ticket #2276, moves 20476 and 20492; Jason, 2026-12-18: a log line alone is a dead end).
A failure path a release adds that writes only ControlLog::add, ControlAlarms::raise or error_log, with no ticket event, is refused with
file:line, the replacement filled in and "Next: rework in Build, owner the release's builder, within Build's time allowed". Live code is never refused."""
import os, sys, tempfile, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_check as rc  # noqa: E402

NEXT = "Next: rework in Build, owner the release's builder, within Build's time allowed"
LOG_ONLY = """<?php
final class FounderMail {
    public static function send(PDO $pdo, array $m): void {
        try {
            Notify::send($pdo, 'founder', [], [], []);
        } catch (Throwable $e) {
            error_log('founder mail failed: ' . $e->getMessage());
        }
    }
}
"""
TICKETED = LOG_ONLY.replace("error_log('founder mail failed: ' . $e->getMessage());",
                            "error_log('founder mail failed: ' . $e->getMessage());\n            SupportIntake::failure($pdo, 'Founder mail failed', 'read the run, fix the send, ask again');")
MIRROR = tempfile.mkdtemp()


def zf(text, path='app/lib/FounderMail.php'):
    return {path: text}


class FailureIsATicket(unittest.TestCase):
    def test_a_log_only_failure_is_refused_with_file_line_replacement_and_next(self):
        r = rc.failure_problems(zf(LOG_ONLY))
        self.assertEqual(len(r), 1)
        self.assertIn('app/lib/FounderMail.php:7 writes only error_log(', r[0])
        self.assertIn("Replace with: SupportIntake::failure($pdo, 'founder mail failed: ' . $e->getMessage(), '<what resolves it, its owner, and when>')", r[0])
        self.assertTrue(r[0].endswith(NEXT))

    def test_each_log_only_call_is_refused(self):
        for call, msg in (("ControlAlarms::raise($pdo, 'k', 'wf:W1', 'trip', 'crash', 'W1 failed', '', '');", "'W1 failed'"),
                          ("ControlLog::add($pdo, 'control', 'job', 'The job could not run', 'system');", "'The job could not run'")):
            src = LOG_ONLY.replace("error_log('founder mail failed: ' . $e->getMessage());", call)
            r = rc.failure_problems(zf(src))
            self.assertEqual(len(r), 1, call); self.assertIn(':7 ', r[0]); self.assertIn('failure($pdo, ' + msg, r[0]); self.assertTrue(r[0].endswith(NEXT))

    def test_a_ticket_event_in_the_same_block_passes(self):
        self.assertEqual(rc.failure_problems(zf(TICKETED)), [])
        for ev in ("SupportIntake::receive('system', ['what' => 'x'], $pdo);", "SupportQueue::escalate($pdo, $id, 'why', 'the system');", "SupportQueue::addTask($pdo, $id, 't', 'a', 'PM', 'the system');"):
            self.assertEqual(rc.failure_problems(zf(LOG_ONLY.replace("error_log('founder mail failed: ' . $e->getMessage());", "error_log('x failed'); " + ev))), [], ev)

    def test_support_queue_open_alone_is_not_a_ticket_event(self):
        src = LOG_ONLY.replace("error_log('founder mail failed: ' . $e->getMessage());", "error_log('x failed'); SupportQueue::open($pdo, [], 'the system');")
        self.assertEqual(len(rc.failure_problems(zf(src))), 1)

    def test_an_ordinary_log_line_and_a_commented_or_quoted_call_are_not_failures(self):
        src = "<?php\nfunction a(PDO $pdo) {\n  ControlLog::add($pdo, 'control', 'job', 'Mail sent to 3 people');\n  // error_log('x failed');\n  $s = \"error_log('y failed')\";\n}\n"
        self.assertEqual(rc.failure_problems(zf(src)), [])

    def test_code_live_already_has_is_never_refused_but_a_changed_line_is(self):
        live = tempfile.mkdtemp(); os.makedirs(os.path.join(live, 'sync-app', 'lib'))
        open(os.path.join(live, 'sync-app', 'lib', 'FounderMail.php'), 'w').write(LOG_ONLY)
        self.assertEqual(rc.failure_problems(zf(LOG_ONLY + '\n// edited elsewhere'), live), [])   # the same call live keeps
        moved = LOG_ONLY.replace('founder mail failed', 'founder push failed')
        self.assertEqual(len(rc.failure_problems(zf(moved), live)), 1)                            # a new failure line in a file live has
        self.assertEqual(len(rc.failure_problems(zf(LOG_ONLY, 'app/lib/Other.php'), live)), 1)   # a new file

    def test_it_runs_through_the_rules_check_and_send_py(self):
        m = {'path': [{'kind': 'library', 'name': 'app/lib/FounderMail.php:send'}, {'kind': 'endpoint', 'name': 'website/api/founder-pull.php'}], 'kinds': ['email']}
        _go, res, _g = rc.judge(m, zf(LOG_ONLY), ROOT, False, MIRROR)
        hit = [w for i, ok, w in res if i == 'FAILURE-IS-A-TICKET']
        self.assertEqual(len(hit), 1); self.assertIn('FounderMail.php:7', hit[0]); self.assertIn(NEXT, hit[0])
        _go, res, _g = rc.judge(m, zf(TICKETED), ROOT, False, MIRROR)
        self.assertTrue([ok for i, ok, w in res if i == 'FAILURE-IS-A-TICKET'][0])
        import send
        self.assertTrue(send.failure_problems(zf(LOG_ONLY), MIRROR)); self.assertEqual(send.failure_problems(zf(TICKETED), MIRROR), [])


if __name__ == '__main__':
    unittest.main()
