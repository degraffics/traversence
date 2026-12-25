#!/usr/bin/env python3
"""#1136 release 12: three task calls of 2026-12-12 04:43-04:57 UTC that send.py refused or logged as no change, each reproduced.

- #222 (call 222-261212044305): its rework was blocked by the withdrawn #546 zip (email-revert-forced-reset-222), whose delivery
  record still said pending, and by the previous call's own claims on the same files.
- #367 (call 367-261212044505): the site moved it to Building and started its apply; main's list still said Confirmation, so the
  ticket rule refused the send.
- #13 (call 13-261212045502): the session edited the live mirror in place, so the zip matched the mirror and the send changed nothing.
- #708 (call 708-261212051504): the pipeline gate refused it for chain r11 checks that failed on the live copy alone too.
- #698 (call 698-261212051503): blocked by release-972-v12-roster, a delivery record on a branch never opened as a PR (15:27 the day before).
Run: python3 -m pytest -q tools/page-audit/test_r12_sends.py  (e2e_chain_test.php's step 'chain r12' runs it)
"""
import json, os, shutil, subprocess, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import zipcheck  # noqa: E402
import ticket  # noqa: E402
import send  # noqa: E402

REVERT = 'website/api/auth/email/revert.php'


def claim(session, path, release):
    return {'path': path, 'functions': ['(top)'], 'kind': 'change', 'session': session, 'why': 'release ' + release,
            'since': '2026-12-12T04:44:53Z', 'expires': '2099-01-01T00:00:00Z', 'release': release, 'callers': {}}


class Withdrawn222(unittest.TestCase):
    def setUp(self):
        self.docs = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.docs, 'deliveries', 'releases'))
        rec = {'zip': 'email-revert-forced-reset-222.zip', 'status': 'pending', 'files': {REVERT: {'live': False}, 'app/ui/faq.md': {'live': False}}}
        json.dump(rec, open(os.path.join(self.docs, 'deliveries', 'email-revert-forced-reset-222.json'), 'w'))
        json.dump({'id': 546, 'zip': 'email-revert-forced-reset-222.zip', 'state': 'withdrawn'},
                  open(os.path.join(self.docs, 'deliveries', 'releases', '2026-12-11-546-email-revert-forced-reset-222.json'), 'w'))
        self.zip = os.path.join(self.docs, 'email-revert-forced-reset-222-3.zip')
        with zipfile.ZipFile(self.zip, 'w') as z:
            z.writestr('release.json', '{"ticket": 222}'); z.writestr(REVERT, '<?php // fixed'); z.writestr('app/ui/faq.md', 'faq')

    def tearDown(self):
        shutil.rmtree(self.docs, ignore_errors=True)

    def test_withdrawn_release_is_not_in_flight(self):
        got = zipcheck.others_pending(self.docs, self.zip, set(), 'PM task call (222-261212090000)', claims={'claims': []}, fetch=False)
        self.assertEqual(got, [], 'a withdrawn release (#546) blocked the rework')

    def test_earlier_call_on_the_same_ticket_never_blocks(self):
        cl = {'claims': [claim('PM task call (222-261212044305)', REVERT, 'email-revert-forced-reset-222-2.zip')]}
        got = zipcheck.others_pending(self.docs, self.zip, set(), 'PM task call (222-261212090000)', claims=cl, fetch=False)
        self.assertEqual(got, [], 'the previous call on #222 blocked its next call')

    def test_another_tickets_claim_still_blocks(self):
        cl = {'claims': [claim('PM task call (223-261212044305)', REVERT, 'other-223.zip')]}
        got = zipcheck.others_pending(self.docs, self.zip, set(), 'PM task call (222-261212090000)', claims=cl, fetch=False)
        self.assertEqual([g[0] for g in got], ['other-223'])


class StageLag367(unittest.TestCase):
    def setUp(self):
        self.docs = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.docs, 'site-audit', 'results'))
        json.dump({'requests': [{'id': 367, 'what': 'Staging collation', 'stage': 'confirmation', 'ticket': 'work'}]},
                  open(os.path.join(self.docs, 'site-audit', 'results', 'build-requests.json'), 'w'))
        self.env = dict(os.environ)
        os.environ['TICKET_DOCS'] = self.docs

    def tearDown(self):
        os.environ.clear(); os.environ.update(self.env)
        shutil.rmtree(self.docs, ignore_errors=True)

    def test_the_sites_apply_call_is_not_refused_by_a_lagging_list(self):
        os.environ.update({'KIND': 'apply', 'TICKET': '367', 'GITHUB_ACTIONS': 'true'})
        self.assertEqual(ticket.check(367, self.docs), '', 'main\'s list said Confirmation after the site moved #367 to Building')

    def test_anyone_else_is_still_refused_at_confirmation(self):
        for k in ('KIND', 'TICKET', 'GITHUB_ACTIONS'):
            os.environ.pop(k, None)
        self.assertIn('is at confirmation', ticket.check(367, self.docs))
        os.environ.update({'KIND': 'apply', 'TICKET': '368', 'GITHUB_ACTIONS': 'true'})
        self.assertIn('is at confirmation', ticket.check(367, self.docs))


class InPlace13(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.mkdtemp()
        self.mirror = os.path.join(self.t, 'traverse-3way-sync')
        os.makedirs(os.path.join(self.mirror, 'sync-app', 'lib'))
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'Scheduler.php'), 'w').write('<?php // live\n')
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'Other.php'), 'w').write('<?php // live\n')
        g = ['git', '-C', self.mirror]
        subprocess.run(g + ['init', '-q'], check=True)
        subprocess.run(g + ['-c', 'user.name=t', '-c', 'user.email=t@t', 'add', '.'], check=True)
        subprocess.run(g + ['-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-qm', 'Sync'], check=True)
        # the session edits the mirror in place, and zips from it
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'Scheduler.php'), 'w').write('<?php // hourly3-7\n')
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'Other.php'), 'w').write('<?php // not in the zip\n')
        self.zip = os.path.join(self.t, 'hourly-spread-13.zip')
        with zipfile.ZipFile(self.zip, 'w') as z:
            z.writestr('release.json', '{"ticket": 13}'); z.writestr('app/lib/Scheduler.php', '<?php // hourly3-7\n')

    def tearDown(self):
        shutil.rmtree(self.t, ignore_errors=True)

    def test_the_mirror_is_put_back_so_the_zip_differs_from_live(self):
        self.assertEqual(send.mirror_in_place(self.mirror, self.zip), ['app/lib/Scheduler.php'])
        self.assertEqual(open(os.path.join(self.mirror, 'sync-app', 'lib', 'Scheduler.php')).read(), '<?php // live\n')
        self.assertEqual(open(os.path.join(self.mirror, 'sync-app', 'lib', 'Other.php')).read(), '<?php // not in the zip\n', 'only the zip\'s files are put back')


class Gate708(unittest.TestCase):
    def setUp(self):
        self.t = tempfile.mkdtemp()
        self.mirror = os.path.join(self.t, 'm')
        os.makedirs(os.path.join(self.mirror, 'sync-app', 'lib'))
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'ReleaseWatch.php'), 'w').write('<?php // live')
        self.e2e = os.path.join(self.t, 'e2e.php')   # fails one check on any copy (the live copy is behind main), another only on "bad"
        open(self.e2e, 'w').write('<?php echo "FAIL  [chain r11] #373 lifted — [x]\n"; if (str_contains(file_get_contents($argv[1] . "/lib/ReleaseWatch.php"), "bad")) { echo "FAIL  [verify] broken — [y]\n"; $n = 2; } else $n = 1; echo "e2e chain: 0/$n steps pass, $n check" . ($n === 1 ? "" : "s") . " failed\n"; exit(1);')
        self.old = send.E2E; send.E2E = self.e2e

    def tearDown(self):
        send.E2E = self.old
        shutil.rmtree(self.t, ignore_errors=True)

    def zip(self, body):
        zp = os.path.join(self.t, 'mark-708.zip')
        with zipfile.ZipFile(zp, 'w') as z:
            z.writestr('release.json', '{"ticket": 708}'); z.writestr('app/lib/ReleaseWatch.php', body)
        return zp

    def test_a_check_failing_on_the_live_copy_too_is_not_the_zips(self):
        self.assertEqual(send.pipeline_check(self.zip('<?php // fixed'), self.mirror), '')

    def test_a_check_the_zip_breaks_still_refuses(self):
        self.assertIn('new with this zip: [verify] broken', send.pipeline_check(self.zip('<?php // bad'), self.mirror))


class Branch698(unittest.TestCase):
    def test_an_old_branch_is_not_in_flight(self):
        self.assertLessEqual(zipcheck.RECENT_DAYS, 0.25, 'a branch from the day before, never a PR, held #698')


if __name__ == '__main__':
    unittest.main()
