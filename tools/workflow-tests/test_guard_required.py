#!/usr/bin/env python3
"""tools/workflow-tests/test_guard_required.py — sm-guard-required (support move 2749): nations' land code waits for the Guard's Go.

Found on #489: gates() took any executive's tier4 unless tier4_roles() named the roles, so a release touching nations' land code could
go out on the CTO's Go alone, before the Privacy & 0066 Guard's rules (decisions/0066, CLAUDE.md R33). Now a zip touching
release_send.NATIONS_PATHS needs a tier4 Go recorded with role 'Privacy & 0066 Guard' on its sha, in addition to the CTO's.
  python3 tools/workflow-tests/test_guard_required.py   (exit 0: no check failed)
"""
import os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import release_send as rs  # noqa: E402

B = 'session_01BUILDERxxxxxxxxxxxxxxx'
PM = 'session_01PMxxxxxxxxxxxxxxxxxxxx'
CTO = 'session_01CTOxxxxxxxxxxxxxxxxxxx'
GUARD = 'session_01GUARDxxxxxxxxxxxxxxxxx'
Z, Z_OLD = 'a' * 64, 'b' * 64
# a mirror whose territories name none of the nations' paths: the Guard is required by the paths alone
TERR = {'money': ['lib:Billing'], 'data': ['lib:DataMove'], 'address': ['/.htaccess'], 'nations': ['lib:Landmarks'],
        'privacy': ['lib:Auth']}
NATIONS_ZIPS = (['app/lib/Nations.php'], ['app/lib/ListingIdentity.php'], ['app/lib/SearchIndex.php'], ['app/lib/Geocoder.php'],
                ['app/lib/IntakeStager.php'], ['app/lib/CrawlerIngest.php'], ['website/admin/nations.php'],
                ['app/ui/faq/020-tribal-land.md'], ['website/about.php', 'app/lib/Nations.php'])


def g(n, sess, gate, verdict, sha=None, role=None):
    r = {'kind': 'decision', 'gate': gate, 'verdict': verdict, 'body': 'x'}
    if sha:
        r['sha'] = sha
    if role:
        r['role'] = role
    return {'n': n, 'id': 510, 'session': 'Session (%s)' % sess, 'record': r}


def base():
    return [g(1, PM, 'planning', 'go'), {'n': 2, 'id': 510, 'session': 'x', 'design': {'kind': 'notpage'}},
            g(3, PM, 'build', 'go', Z, 'Release & QA Engineering Lead')]


def ready(names, moves):
    risky = rs.high_risk(names, {}, {}, TERR)
    return rs.gates(moves, 510, B, Z, bool(risky), roles=rs.tier4_roles(names, {}, {}, TERR))


class GuardRequired(unittest.TestCase):
    def test_nations_paths_need_the_guard_and_the_cto(self):
        for names in NATIONS_ZIPS:
            self.assertTrue(rs.high_risk(names, {}, {}, TERR), names)
            self.assertEqual(rs.tier4_roles(names, {}, {}, TERR), ('cto', 'guard'), names)

    def test_a_nations_zip_with_only_the_ctos_tier4_waits(self):
        for names in NATIONS_ZIPS:
            ok, missing = ready(names, base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO')])
            self.assertFalse(ok, names)
            self.assertEqual(len(missing), 1, missing)
            self.assertIn('tier4 (guard): no Tier 4 record from the Privacy & 0066 Guard', missing[0])
            self.assertIn('--role "Privacy & 0066 Guard"', missing[0])

    def test_with_the_guards_tier4_too_it_is_ready(self):
        for names in NATIONS_ZIPS:
            ok, missing = ready(names, base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'), g(5, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
            self.assertTrue(ok, (names, missing))

    def test_the_guards_go_does_not_stand_for_the_ctos(self):
        ok, missing = ready(['app/lib/Nations.php'], base() + [g(5, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
        self.assertFalse(ok)
        self.assertEqual(len(missing), 1); self.assertIn('tier4 (cto)', missing[0])

    def test_the_latest_guard_record_on_the_sha_wins(self):
        moves = base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'), g(5, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard'),
                          g(6, GUARD, 'tier4', 'nogo', Z, 'Privacy & 0066 Guard')]
        ok, missing = ready(['app/lib/Nations.php'], moves)
        self.assertFalse(ok); self.assertIn('tier4 (guard): its latest record is No-go', missing[0])
        ok, _ = ready(['app/lib/Nations.php'], moves + [g(7, GUARD, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
        self.assertTrue(ok)
        # a Guard Go on an earlier zip never approves this one
        ok, missing = ready(['app/lib/Nations.php'], base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'),
                                                              g(5, GUARD, 'tier4', 'go', Z_OLD, 'Privacy & 0066 Guard')])
        self.assertFalse(ok); self.assertIn('tier4 (guard)', missing[0])

    def test_one_session_cannot_give_both(self):
        ok, missing = ready(['app/lib/Nations.php'], base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO'), g(5, CTO, 'tier4', 'go', Z, 'Privacy & 0066 Guard')])
        self.assertFalse(ok); self.assertIn('from its own session', missing[0])

    def test_a_zip_touching_no_nations_path_needs_no_guard(self):
        self.assertEqual(rs.nations_paths(['website/about.php', 'app/ui/faq/021-other.md', 'app/lib/NationsX.php']), [])
        self.assertEqual(rs.tier4_roles(['app/lib/Auth.php'], {}, {}, TERR), ('cto',))
        self.assertEqual(rs.tier4_roles(['website/about.php'], {}, {}, TERR), ())
        ok, missing = ready(['app/lib/Auth.php'], base() + [g(4, CTO, 'tier4', 'go', Z, 'CTO')])
        self.assertTrue(ok, missing)
        ok, missing = ready(['website/about.php'], base())
        self.assertTrue(ok, missing)

    def test_the_guards_role_is_read_from_its_recorded_names(self):
        for r in ('Privacy & 0066 Guard', 'Privacy & Decision 0066 Guards', 'privacy-0066-guard'):
            self.assertEqual(rs.exec_role(r), 'guard', r)
        self.assertEqual(rs.exec_role('CTO'), 'cto')
        self.assertEqual(rs.named_roles(['Privacy & 0066 Guard', 'cfo']), {'guard', 'cfo'})


if __name__ == '__main__':
    unittest.main()
