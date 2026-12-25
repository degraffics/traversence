#!/usr/bin/env python3
"""tools/workflow-tests/gates_test.py — #2383 Done-when 3: release-send.yml merges only when every gate on the ticket is Go, read by code.

Fixtures are #2379's gate moves re-recorded with the structured --gate/--verdict fields (#2379's own moves predate them): ADR manager Go
(20964), CTO No-go then Go (20966, 21074; the CTO's is the Tier 4 record), the PM's Planning Go (20967), the design approve (21158) and the
Release & QA Lead's Build No-go then Go (21075, 21101).
  python3 tools/workflow-tests/gates_test.py   (exit 0: no check failed)
"""
import os, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import release_send as rs  # noqa: E402

B = 'session_01CXLi5jF6eyrjVA5CQAGP1a'      # #2379's builder
PM = 'session_01CXLi5i9BvotZMgLbweXvpN'     # the session manager (PM)
T4 = 'session_01TIER4REVIEWxxxxxxxx'        # a separate Tier 4 session
QA = 'session_01RELEASEQAREVIEWxxxx'        # a separate Release & QA session (the build gate is never the builder's; move 22833's ticket)
Z = 'a' * 64
Z_OLD = 'b' * 64


def g(n, sess, gate, verdict, sha='', role=''):
    r = {'kind': 'decision', 'body': 'Gate %s: %s.' % (gate, 'Go' if verdict == 'go' else 'No-go'), 'role': role, 'gate': gate, 'verdict': verdict}
    if sha:
        r['sha'] = sha
    return {'n': n, 'session': 'Session (%s)' % sess, 'id': 2379, 'record': r}


def design(n, kind):
    return {'n': n, 'session': 'Session (%s)' % PM, 'id': 2379, 'design': {'kind': kind, 'note': 'x'}}


def r2379():
    return [{'n': 20900, 'session': 'Session (%s)' % B, 'id': 2379, 'record': {'kind': 'start', 'body': 'Builder starts #2379'}},
            g(20964, B, 'adr', 'go', role='adr-manager'), g(20966, B, 'tier4', 'nogo', role='cto'), g(20967, PM, 'planning', 'go'),
            g(21074, T4, 'tier4', 'go', Z, 'cto'), g(21075, QA, 'build', 'nogo', Z, 'Release & QA Engineering Lead'),
            g(21101, QA, 'build', 'go', Z, 'Release & QA Engineering Lead'), design(21158, 'approve')]


class Gates(unittest.TestCase):
    def test_all_go_passes_and_a_later_go_undoes_an_earlier_no_go(self):
        ok, missing = rs.gates(r2379(), 2379, B, Z, risky=True)
        self.assertTrue(ok, missing)

    def test_a_later_no_go_after_a_go_blocks(self):
        ok, missing = rs.gates(r2379() + [g(21200, B, 'build', 'nogo', Z)], 2379, B, Z, risky=False)
        self.assertFalse(ok); self.assertIn('build: its latest record is No-go (move 21200)', missing)

    def test_a_missing_gate_names_the_command_that_records_it(self):
        moves = [m for m in r2379() if (m.get('record') or {}).get('gate') != 'planning']
        ok, missing = rs.gates(moves, 2379, B, Z, risky=False)
        self.assertFalse(ok); self.assertTrue(any(x.startswith('planning: no gate record (queue.py record 2379 decision --gate planning') for x in missing))

    def test_adr_is_recorded_but_not_required_on_its_own(self):
        moves = [m for m in r2379() if (m.get('record') or {}).get('gate') != 'adr']
        self.assertTrue(rs.gates(moves, 2379, B, Z, risky=True)[0])

    def test_the_builder_is_the_session_that_started_the_build(self):
        start = {'n': 20900, 'session': 'Session (%s)' % B, 'id': 2379, 'record': {'kind': 'start', 'body': 'x'}}
        self.assertEqual(rs.builder_problem([start], 2379, B), '')
        self.assertIn('recorded no start on #2379', rs.builder_problem([start], 2379, PM))
        self.assertIn('recorded no start', rs.builder_problem([dict(start, id=1)], 2379, B))

    def test_a_build_go_on_an_earlier_zip_does_not_approve_this_one(self):
        ok, missing = rs.gates(r2379(), 2379, B, Z_OLD, risky=False)
        self.assertFalse(ok); self.assertTrue(any(x.startswith('build: its Go (move 21101) cites aaaaaaaaaaaa, not this zip') for x in missing))

    def test_planning_and_tier4_come_from_a_session_other_than_the_builders(self):
        moves = r2379() + [g(21300, B, 'planning', 'go')]
        ok, missing = rs.gates(moves, 2379, B, Z, risky=False)
        self.assertFalse(ok); self.assertIn("planning: recorded by the builder's own session (move 21300); it comes from another session", missing)

    def test_tier4_is_required_only_when_high_risk(self):
        moves = [m for m in r2379() if (m.get('record') or {}).get('gate') != 'tier4']
        self.assertTrue(rs.gates(moves, 2379, B, Z, risky=False)[0])
        self.assertFalse(rs.gates(moves, 2379, B, Z, risky=True)[0])

    def test_design_needs_approve_or_notpage_and_a_later_reopen_blocks(self):
        self.assertTrue(rs.gates(r2379()[:-1] + [design(21158, 'notpage')], 2379, B, Z, risky=True)[0])
        ok, missing = rs.gates(r2379() + [design(21400, 'reopen')], 2379, B, Z, risky=True)
        self.assertFalse(ok); self.assertTrue(missing[0].startswith('design:'))

    def test_another_tickets_moves_never_count(self):
        other = [dict(m, id=9999) for m in r2379()]
        self.assertFalse(rs.gates(other, 2379, B, Z, risky=False)[0])

    def test_drops_need_a_prior_ruling_check_record(self):
        self.assertFalse(rs.gates(r2379(), 2379, B, Z, risky=True, drops=True)[0])
        prc = {'n': 21500, 'session': 'Session (%s)' % T4, 'id': 2379, 'record': {'kind': 'decision', 'body': 'Prior Ruling Check: 0184 §3 carries it out.'}}
        self.assertTrue(rs.gates(r2379() + [prc], 2379, B, Z, risky=True, drops=True)[0])

    def test_high_risk_from_code(self):
        self.assertTrue(rs.high_risk(['app/lib/Releases.php'], {}, {}))
        self.assertTrue(rs.high_risk(['app/migrations/2026_x.sql'], {}, {}))
        self.assertTrue(rs.high_risk(['website/a.php'], {'data_reason': 'fix'}, {}))
        self.assertEqual(rs.high_risk(['website/a.php'], {}, {}), '')

    def test_territories_from_the_real_constant_comments_stripped(self):
        # TeamRunner.php as shipped (handoffs/team-wave-4/build): its comments hold apostrophes ("0179's", "0066's") that must not flip
        # the quotes (CTO r9 M1); its site routes and admin routes match the zip's paths (M2)
        src = open(os.path.join(DOCS, 'handoffs', 'team-wave-4', 'build', 'app', 'lib', 'TeamRunner.php')).read()
        terr = rs.parse_territories(src)
        self.assertEqual(sorted(terr), sorted(rs.TERRITORY_NAMES))
        for path, t in (('app/lib/Landmarks.php', 'nations'), ('app/lib/StepUpAuth.php', 'privacy'), ('website/api/auth/login.php', 'privacy'),
                        ('website/privacy.php', 'privacy'), ('website/user/domains/x.php', 'money'), ('app/admin/config/dbupdates.php', 'data'),
                        ('app/lib/QuickBooksPay.php', 'money'), ('trvgo/index.php', 'address')):
            self.assertTrue(rs.in_territory(path, terr).startswith(t + ':'), path)
            self.assertTrue(rs.high_risk([path], {}, {}, terr), path)
        self.assertEqual(rs.high_risk(['website/about.php', 'app/lib/Nope.php'], {}, {}, terr), '')
        self.assertTrue(rs.high_risk(['app/lib/OutsideServices.php'], {}, {}, terr))

    def test_unreadable_territories_fail_closed(self):
        self.assertIsNone(rs.parse_territories('<?php class TeamRunner {}'))
        self.assertIsNone(rs.parse_territories("<?php const TERRITORIES = ['money' => ['libs' => ['X']]];"))   # nations, privacy… missing
        self.assertIsNone(rs.territories(tempfile.mkdtemp()))
        self.assertIn('fails closed', rs.high_risk(['website/about.php'], {}, {}, None))
        self.assertEqual(rs.high_risk(['website/about.php'], {}, {}, ()), '')   # pick without a mirror: land decides

    def test_a_gate_from_free_text_names_no_maker_and_never_counts(self):
        moves = [m for m in r2379() if (m.get('record') or {}).get('gate') != 'planning'] + [
            {'n': 21000, 'session': 'Project Manager (x)', 'id': 2379, 'record': {'kind': 'decision', 'body': 'Gate planning: Go.', 'role': '', 'gate': 'planning', 'verdict': 'go'}}]
        ok, missing = rs.gates(moves, 2379, B, Z, risky=False)
        self.assertFalse(ok); self.assertTrue(any('names no session_ or pm-run id' in x for x in missing))
        pm = [dict(moves[-1], session='Project Manager (pm-run 49945618118)')]
        self.assertTrue(rs.gates(moves[:-1] + pm, 2379, B, Z, risky=False)[0])

    def test_the_pipeline_list_is_send_pys(self):
        src = open(os.path.join(DOCS, 'tools', 'page-audit', 'send.py')).read()
        for f in rs.PIPELINE:
            self.assertIn("'%s'" % f, src)


class NoPerson(unittest.TestCase):
    """#2383 Done-when 4's check (no_person.py): the Live byte-check is read from main's commit, as the sync writes it (#2380's f73fb9f)."""
    def test_the_live_commit_counts_and_its_absence_is_said(self):
        import no_person
        moves = [{'n': 21306, 'record': {'body': 'Sent and merged by code (release-send): PR #2881 support-follow-2380.zip (sha256 e28d…): ok.'}},
                 {'n': 21308, 'record': {'body': 'no person: 0 permission_response events in session_01CXLi5iArtAUWbgwh2groM2 (read …)'}}]
        merged = {2881: 'github-actions[bot]'}
        self.assertTrue(no_person.verdict(moves, merged, 'Delivery support-follow-2380: live (release #847, byte-checked)\nother')[0])
        ok, missing = no_person.verdict(moves, merged, 'Delivery other-1: live (release #846, byte-checked)')
        self.assertFalse(ok); self.assertIn('no "Live … byte-checked" record for support-follow-2380.zip', missing[0])
        self.assertFalse(no_person.verdict(moves, {2881: 'degraffics'}, 'Delivery support-follow-2380: live (release #847, byte-checked)')[0])


class QueueGateFlags(unittest.TestCase):
    """queue.py record … --gate/--verdict/--sha: refused unless whole (each refusal before anything is written)."""
    def run_q(self, *a):
        import subprocess
        return subprocess.run([sys.executable, os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'), 'record', '2383', *a, '--local'],
                              capture_output=True, text=True, cwd=DOCS)

    def test_a_gate_needs_decision_a_known_gate_and_go_or_nogo(self):
        for args in (('decision', '--gate', 'bogus', '--verdict', 'go', '--note', 'x'), ('decision', '--gate', 'build', '--verdict', 'pass', '--note', 'x'),
                     ('result', '--gate', 'build', '--verdict', 'go', '--note', 'x'), ('decision', '--verdict', 'go', '--note', 'x')):
            p = self.run_q(*args)
            self.assertNotEqual(p.returncode, 0, args); self.assertIn('--gate', p.stderr + p.stdout, args)

    def test_as_may_change_the_role_never_the_session(self):
        import subprocess
        env = dict(os.environ, CLAUDE_CODE_REMOTE_SESSION_ID='cse_01MINEaaaaaaaaaaaa')
        p = subprocess.run([sys.executable, os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'), 'record', '2383', 'decision', '--gate', 'bogus',
                            '--verdict', 'go', '--note', 'x', '--local', '--as', 'cto (session_01OTHERbbbbbbbbbbb)'], capture_output=True, text=True, cwd=DOCS, env=env)
        self.assertNotEqual(p.returncode, 0); self.assertIn('never as another session', open(os.path.join(DOCS, 'tools', 'page-audit', 'queue.py')).read())
        self.assertIn('names session_01OTHERbbbbbbbbbbb', p.stderr + p.stdout)
        p = subprocess.run([sys.executable, os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'), 'record', '2383', 'decision', '--gate', 'bogus',
                            '--verdict', 'go', '--note', 'x', '--local', '--as', 'cto (session_01MINEaaaaaaaaaaaa)'], capture_output=True, text=True, cwd=DOCS, env=env)
        self.assertNotIn('names session_', p.stderr + p.stdout)   # its own id passes (then the bogus gate is refused)
        p = subprocess.run([sys.executable, os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'), 'record', '2383', 'decision', '--gate', 'bogus',
                            '--verdict', 'go', '--note', 'x', '--local', '--as', 'Project Manager (pm-run 49945618118)'], capture_output=True, text=True, cwd=DOCS, env=env)
        self.assertIn('names a pm-run id', p.stderr + p.stdout)   # a session is never a pm-run

    def test_a_sha_is_the_zips_sha256(self):
        p = self.run_q('decision', '--gate', 'build', '--verdict', 'go', '--sha', 'abc', '--note', 'x')
        self.assertNotEqual(p.returncode, 0); self.assertIn('sha256', p.stderr + p.stdout)


if __name__ == '__main__':
    unittest.main()
