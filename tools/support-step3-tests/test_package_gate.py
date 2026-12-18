#!/usr/bin/env python3
"""The package check at the door (the support queue, step 3, 2026-12-18): each refusal states its reason, a clean package passes, and send.py
runs the door before it claims or sends anything. Run: python3 tools/support-step3-tests/test_package_gate.py"""
import json, os, subprocess, sys, tempfile, unittest, zipfile
from datetime import datetime, timezone

HERE = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
sys.path.insert(0, HERE)
import package_gate as pg  # noqa: E402

GOOD = {'title': 't', 'ticket': 2171, 'scope': ['app/lib/ReleaseGate.php', 'website/api/'], 'tests': ['tools/release-gate-tests/gate.php'],
        'evidence': 'gate.php: 30 checks pass; php -l on every file in the zip', 'changes': [{'what': 'a', 'where': 'b'}]}
NAMES = ['app/lib/ReleaseGate.php', 'website/api/direct-upload.php']
TESTS = {'tools/release-gate-tests/gate.php'}
NOTE = 'x. Built on Sync: 2026-12-18 12:16 UTC'


def no_log(mirror, since):
    return [], True


def log_with(paths, complete=True):
    def f(mirror, since):
        return [(int(datetime(2026, 12, 18, 13, 0, tzinfo=timezone.utc).timestamp()), 'Sync: 2026-12-18 13:00 UTC', paths)], complete
    return f


def door(plan=GOOD, names=NAMES, note=NOTE, tests=TESTS, log=no_log):
    return pg.problems(plan, names, note, '/nowhere', tests, log)


class Door(unittest.TestCase):
    def test_a_clean_package_passes(self):
        self.assertEqual(door(), [])

    def test_out_of_scope_file_is_refused_with_its_name(self):
        r = door(names=NAMES + ['app/lib/Releases.php'])
        self.assertEqual(len(r), 1)
        self.assertIn('out of scope', r[0]); self.assertIn('app/lib/Releases.php', r[0]); self.assertIn('"scope"', r[0])

    def test_no_scope_at_all_is_refused(self):
        for plan in ({k: v for k, v in GOOD.items() if k != 'scope'}, dict(GOOD, scope=[]), dict(GOOD, scope='app/'), dict(GOOD, scope=['', ' '])):
            r = door(plan)
            self.assertTrue(r and 'names no "scope"' in r[0], plan)

    def test_a_folder_scope_covers_what_is_under_it_and_only_that(self):
        self.assertEqual(door(plan=dict(GOOD, scope=['website/api/', 'app/lib/ReleaseGate.php'])), [])
        self.assertTrue(door(names=['website/apix/y.php', 'app/lib/ReleaseGate.php']))   # 'website/api/' is not a prefix of 'website/apix/'

    def test_a_file_removal_needs_its_prior_ruling(self):
        r = door(plan=dict(GOOD, removes=['app/lib/Old.php']))
        self.assertTrue(r and r[0].startswith('removals') and 'prior_ruling' in r[0] and 'app/lib/Old.php' in r[0], r)
        self.assertEqual(door(plan=dict(GOOD, removes=['app/lib/Old.php'], prior_ruling='0109 §3: the page is folded into the manifests')), [])

    def test_a_rolled_back_tables_leftover_is_not_a_file_removal(self):
        self.assertEqual(door(plan=dict(GOOD, removes=['table old_leftover', 'column t.c'])), [])

    def test_missing_tests(self):
        r = door(plan={k: v for k, v in GOOD.items() if k != 'tests'})
        self.assertTrue(r and r[0].startswith('missing tests') and 'no_tests_reason' in r[0], r)
        r = door(plan=dict(GOOD, tests=['tools/release-gate-tests/gate.php', 'tools/x-tests/nope.php']))
        self.assertTrue(r and 'tools/x-tests/nope.php' in r[0] and 'not in this working tree' in r[0], r)
        self.assertEqual(door(plan={**{k: v for k, v in GOOD.items() if k != 'tests'}, 'no_tests_reason': 'a words-only change'}), [])

    def test_missing_evidence(self):
        for plan in ({k: v for k, v in GOOD.items() if k != 'evidence'}, dict(GOOD, evidence='ok'), dict(GOOD, evidence=[])):
            r = door(plan)
            self.assertTrue(r and r[0].startswith('missing evidence') and '"evidence"' in r[0], plan)
        self.assertEqual(door(plan=dict(GOOD, evidence=['ran the test: 12 pass', 'php -l clean'])), [])

    def test_a_note_with_no_base_is_a_stale_base(self):
        r = door(note='no base here')
        self.assertTrue(r and r[0].startswith('stale base') and 'built on Sync' in r[0], r)

    def test_a_newer_sync_that_changed_a_file_it_carries_is_a_stale_base(self):
        r = door(log=log_with(['app/lib/ReleaseGate.php', 'app/lib/Other.php']))
        self.assertTrue(r and r[0].startswith('stale base') and 'app/lib/ReleaseGate.php' in r[0] and 'rebuild' in r[0], r)

    def test_the_base_sync_itself_is_not_a_later_sync(self):
        def same(mirror, since):
            return [(int(datetime(2026, 12, 18, 12, 16, 56, tzinfo=timezone.utc).timestamp()), 'Sync: 2026-12-18 12:16 UTC', ['app/lib/ReleaseGate.php'])], True
        self.assertEqual(door(log=same), [])

    def test_a_newer_sync_that_touched_other_files_passes_when_history_is_complete(self):
        self.assertEqual(door(log=log_with(['app/lib/Other.php'])), [])

    def test_a_shallow_mirror_that_cannot_show_it_is_refused_with_the_way_forward(self):
        r = door(log=log_with(['app/lib/Other.php'], complete=False))
        self.assertTrue(r and 'too shallow' in r[0] and 'git fetch --depth' in r[0], r)

    def test_every_reason_is_named_in_one_send(self):
        r = door(plan={'ticket': 1}, names=['app/x.php'], note='none')
        kinds = sorted(x.split(':')[0] for x in r)
        self.assertEqual(kinds, ['missing evidence', 'missing tests', 'out of scope', 'stale base'], r)


class Wired(unittest.TestCase):
    """send.py runs the door at the top, before anything is claimed, recorded or put in the inbox."""
    def send(self, plan, files=None, note='x. Built on Sync: 2026-12-18 12:16 UTC'):
        t = tempfile.mkdtemp(); z = os.path.join(t, 'door-test-never-sent.zip')
        with zipfile.ZipFile(z, 'w') as f:
            f.writestr('release.json', json.dumps(plan))
            for n in (files or ['app/lib/Nothing.php']): f.writestr(n, '<?php\n')
        os.makedirs(os.path.join(t, 'mirror'))
        r = subprocess.run([sys.executable, os.path.join(HERE, 'send.py'), z, '--mirror', os.path.join(t, 'mirror'), '--note', note], capture_output=True, text=True,
                           env={**os.environ, 'CLAUDE_CODE_REMOTE_SESSION_ID': '', 'CLAUDE_SESSION_ID': ''})
        return r.returncode, r.stdout + r.stderr

    def test_send_refuses_at_the_door_with_every_reason(self):
        code, said = self.send({'title': 't', 'ticket': 2171})
        if 'ticket' in said and 'Refused at the door' not in said:   # the ticket list isn't in this checkout: the ticket rule answers first, as it always did
            self.skipTest('the Work-queue list is not in this checkout: ' + said[:80])
        self.assertNotEqual(code, 0)
        self.assertIn('Refused at the door (nothing was claimed, nothing sent)', said)
        for k in ('out of scope', 'missing tests', 'missing evidence'):
            self.assertIn(k, said)
        self.assertFalse(os.path.exists(os.path.join(HERE, '..', '..', 'deliveries', 'door-test-never-sent.json')))
        self.assertFalse(os.path.exists(os.path.join(HERE, '..', '..', 'releases', 'inbox', 'door-test-never-sent.zip')))


if __name__ == '__main__':
    unittest.main()
