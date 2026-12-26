#!/usr/bin/env python3
"""tools/workflow-tests/test_tier4_roles_required.py — #2578 Done-when: release-send waits for every executive's own Tier 4 Go.

Incident move 23036: #2543 1b (Finance reading private Billing tickets) merged with the CTO's Tier 4 only; the CFO's never came.
tier4_roles() derives the executives from what the zip touches (TeamRunner::TERRITORIES as release-send reads them) plus the
handover's, release.json's and the ticket's "tier4_roles"; gates() then waits for each one's Go on the zip's sha, from its own session.
  python3 tools/workflow-tests/test_tier4_roles_required.py   (exit 0: no check failed)
"""
import os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import release_send as rs  # noqa: E402

B = 'session_01BUILDERxxxxxxxxxxxxxxx'
PM = 'session_01PMxxxxxxxxxxxxxxxxxxxx'
CTO = 'session_01CTOxxxxxxxxxxxxxxxxxxx'
CFO = 'session_01CFOxxxxxxxxxxxxxxxxxxx'
Z, Z_OLD = 'a' * 64, 'b' * 64
TERR = {'money': ['lib:Billing', '/order.php'], 'data': ['lib:DataMove'], 'address': ['/.htaccess'], 'nations': ['lib:Landmarks'],
        'privacy': ['lib:Auth', '/admin/people.php']}


def g(n, sess, gate, verdict, sha=None, role=None, label='Session'):
    r = {'kind': 'decision', 'gate': gate, 'verdict': verdict, 'body': 'x'}
    if sha:
        r['sha'] = sha
    if role:
        r['role'] = role
    return {'n': n, 'id': 2543, 'session': '%s (%s)' % (label, sess), 'record': r}


def base():
    return [g(1, PM, 'planning', 'go'), {'n': 2, 'id': 2543, 'session': 'x', 'design': {'kind': 'notpage'}},
            g(3, PM, 'build', 'go', Z, 'Release & QA Engineering Lead')]


class Tier4Roles(unittest.TestCase):
    def test_a_money_path_needs_the_cfo(self):
        self.assertEqual(rs.tier4_roles(['app/lib/Billing.php'], {}, {}, TERR), ('cfo',))
        self.assertEqual(rs.tier4_roles(['website/order.php'], {}, {}, TERR), ('cfo',))

    def test_the_platform_needs_the_cto(self):
        self.assertEqual(rs.tier4_roles(['app/lib/Auth.php'], {}, {}, TERR), ('cto',))
        self.assertEqual(rs.tier4_roles(['app/migrations/2026_12_26_x.sql'], {}, {}, TERR), ('cto',))
        self.assertEqual(rs.tier4_roles(['website/x.php'], {'data_reason': 'fix'}, {}, TERR), ('cto',))

    def test_money_and_the_platform_together_need_both(self):
        # #2543 1b's shape: a private-tickets reader (privacy, the CTO's) in Billing (money, the CFO's)
        self.assertEqual(rs.tier4_roles(['app/lib/Billing.php', 'website/admin/people.php'], {}, {}, TERR), ('cfo', 'cto'))
        self.assertEqual(rs.tier4_roles(['app/lib/Billing.php', 'app/migrations/x.sql'], {}, {}, TERR), ('cfo', 'cto'))

    def test_the_handover_release_json_and_ticket_add_their_roles(self):
        self.assertEqual(rs.tier4_roles(['app/lib/Auth.php'], {}, {'tier4_roles': ['CFO']}, TERR), ('cfo', 'cto'))
        self.assertEqual(rs.tier4_roles(['app/lib/Auth.php'], {'tier4_roles': 'cio, cfo'}, {}, TERR), ('cfo', 'cio', 'cto'))
        moves = [{'n': 9, 'id': 2543, 'session': 'x', 'new': {'tier4_roles': ['Chief Financial Officer (4)']}},
                 {'n': 10, 'id': 999, 'session': 'x', 'new': {'tier4_roles': ['cmo']}}]
        self.assertEqual(rs.tier4_roles(['app/lib/Auth.php'], {}, {}, TERR, moves, 2543), ('cfo', 'cto'))

    def test_not_high_risk_needs_none(self):
        self.assertEqual(rs.tier4_roles(['website/about.php'], {}, {'tier4_roles': 'cfo'}, TERR), ())

    def test_unreadable_territories_fail_closed_to_the_cto(self):
        self.assertEqual(rs.tier4_roles(['website/about.php'], {}, {}, None), ('cto',))

    def test_the_handover_json_accepts_tier4_roles(self):
        ho = {'ticket': 2543, 'note': 'x built on Sync: 2026-12-26 05:00 UTC', 'session': B}
        for v in (['cfo'], 'cfo, cto'):
            self.assertFalse([p for p in rs.handover_problems({}, dict(ho, tier4_roles=v), {}) if 'tier4_roles' in p])
        self.assertTrue([p for p in rs.handover_problems({}, dict(ho, tier4_roles=3), {}) if 'tier4_roles' in p])


class Gates(unittest.TestCase):
    def ok(self, moves, roles=('cfo', 'cto')):
        return rs.gates(moves, 2543, B, Z, True, roles=roles)

    def test_the_incident_one_cto_go_no_longer_lands_a_money_release(self):
        ok, missing = self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto', 'CTO')])
        self.assertFalse(ok)
        self.assertEqual(len(missing), 1); self.assertIn('tier4 (cfo): no Tier 4 record from the CFO', missing[0])

    def test_each_role_with_its_own_go_lands(self):
        self.assertTrue(self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, CFO, 'tier4', 'go', Z, 'Chief Financial Officer (4)')])[0])

    def test_one_session_cannot_give_two_executives_go(self):
        ok, missing = self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, CTO, 'tier4', 'go', Z, 'cfo')])
        self.assertFalse(ok); self.assertIn('its own session', missing[0])

    def test_each_go_cites_this_zip(self):
        ok, missing = self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, CFO, 'tier4', 'go', Z_OLD, 'cfo')])
        self.assertFalse(ok); self.assertIn('tier4 (cfo)', missing[0]); self.assertIn('not this zip', missing[0])

    def test_a_later_nogo_from_a_role_undoes_its_go(self):
        ok, missing = self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, CFO, 'tier4', 'go', Z, 'cfo'), g(6, CFO, 'tier4', 'nogo', Z, 'cfo')])
        self.assertFalse(ok); self.assertIn('tier4 (cfo): its latest record is No-go', missing[0])

    def test_another_roles_nogo_does_not_undo_this_roles_go(self):
        self.assertTrue(self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, CFO, 'tier4', 'go', Z, 'cfo'),
                                          g(6, PM, 'tier4', 'nogo', Z, 'cmo')])[0])

    def test_the_builders_own_go_never_counts(self):
        ok, missing = self.ok(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, B, 'tier4', 'go', Z, 'cfo')])
        self.assertFalse(ok); self.assertIn("builder's own session", missing[0])

    def test_the_other_gates_are_kept(self):
        moves = [m for m in base() if (m.get('record') or {}).get('gate') != 'planning'] + [g(4, CTO, 'tier4', 'go', Z, 'cto'), g(5, CFO, 'tier4', 'go', Z, 'cfo')]
        ok, missing = self.ok(moves)
        self.assertFalse(ok); self.assertTrue(any(m.startswith('planning') for m in missing))

    def test_without_roles_any_one_executive_go_still_works_as_before(self):
        self.assertTrue(rs.gates(base() + [g(4, CTO, 'tier4', 'go', Z, 'cto')], 2543, B, Z, True)[0])


if __name__ == '__main__':
    unittest.main()
