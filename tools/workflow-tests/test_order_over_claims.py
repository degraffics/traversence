#!/usr/bin/env python3
"""tools/workflow-tests/test_order_over_claims.py — #2564, Done when "order_over_claims-test passes": when the Project Manager records a release
order on a ticket ("#X goes first, then #Y"), release-send lets X's release send over Y's claims on the same file, as allow_pending does, and Y's
claims stay for Y's own zip check. Only the PM's latest order naming the ticket counts, never the builder's own record or a "PR #n".
  python3 tools/workflow-tests/test_order_over_claims.py   (exit 0: no check failed)
"""
import os, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
import checkout  # noqa: E402
import release_send as rs  # noqa: E402
import send  # noqa: E402

PM, X_BUILDER, Y_BUILDER = 'session_01PM00000000000', 'session_01Xbuilder0000', 'session_01Ybuilder0000'
AT = checkout.parse('2026-12-26T05:00:00Z')


def order(n, body, session=PM, role='Project Manager', kind='decision', ticket=2543):
    return {'n': n, 'id': ticket, 'session': 'Session (%s)' % session, 'record': {'kind': kind, 'role': role, 'body': body}}


def claim(session, release, path='app/lib/SupportRun.php', fns=(), why=''):
    return {'path': path, 'functions': list(fns), 'kind': 'change', 'session': session, 'why': why or 'release ' + release,
            'since': '2026-12-26T04:00:00Z', 'expires': '2026-12-26T08:00:00Z', 'release': release, 'callers': {}}


Y_CLAIM = claim(Y_BUILDER, 'support-founder-steps-2537.zip')
OTHER = claim('session_01Other0000000', 'other-2600.zip', why='#2600 · other')


class Order(unittest.TestCase):
    def test_first_ordered_sends_over_later_claims(self):
        moves = [order(1, 'Release order on app/lib/SupportRun.php: #2543 1b goes first, then #2537 5b rebuilds on 1b\'s live Sync.')]
        self.assertEqual(rs.pm_order(moves, 2543), ['2543', '2537'])
        self.assertEqual(rs.ahead_of(moves, 2543, X_BUILDER, [Y_CLAIM, OTHER]), ['support-founder-steps-2537'])
        self.assertEqual(rs.ahead_of(moves, 2537, Y_BUILDER, [claim(X_BUILDER, 'support-visibility-1b-2543.zip')]), [])   # the later one never

    def test_latest_order_wins(self):
        moves = [order(1, 'Release order: #2543 goes first, then #2537.'), order(2, 'Release order: #2537 goes first, then #2543.', ticket=2537)]
        self.assertEqual(rs.ahead_of(moves, 2543, X_BUILDER, [Y_CLAIM]), [])
        self.assertEqual(rs.ahead_of(moves, 2537, Y_BUILDER, [claim(X_BUILDER, 'support-visibility-1b-2543.zip')]), ['support-visibility-1b-2543'])

    def test_only_the_pms_decision_counts(self):
        body = 'Release order: #2543 goes first, then #2537.'
        for m in (order(1, body, session=X_BUILDER), order(1, body, role='Release & QA'), order(1, body, kind='result'),
                  {'n': 1, 'id': 2543, 'session': 'free text', 'record': {'kind': 'decision', 'role': 'Project Manager', 'body': body}},
                  order(1, 'Gates for #2543 and #2537 are due.')):   # no order named
            self.assertEqual(rs.ahead_of([m], 2543, X_BUILDER, [Y_CLAIM]), [], m)

    def test_pr_numbers_are_not_tickets(self):
        moves = [order(1, 'Release order among #2527 3a, #2530 6a and #2543 1b: 3a goes first (6a waits on PR #2978).')]
        self.assertEqual(rs.pm_order(moves, 2527), ['2527', '2530', '2543'])

    def test_claim_ticket_from_why_or_release(self):
        self.assertEqual(rs.claim_ticket_of(OTHER), '2600')
        self.assertEqual(rs.claim_ticket_of(Y_CLAIM), '2537')
        self.assertEqual(rs.claim_ticket_of(claim(Y_BUILDER, 'no-number.zip')), '')


class SendOver(unittest.TestCase):
    """send.py's claim step and zip check, given the order (--ahead-of): Y's claim no longer refuses X, and stays."""

    def test_take_over_later_claim_keeps_it(self):
        a = type('A', (), {'ahead_of': 'support-founder-steps-2537'})()
        items = [('app/lib/SupportRun.php', [], 'change')]
        d = {'claims': [dict(Y_CLAIM)]}
        refused = checkout.take(d, X_BUILDER, items, '', 'support-visibility-1b-2543.zip', at=AT)
        self.assertTrue(refused.get('refused'))   # without the order: refused, as before
        over = {x + '.zip' for x in send.ahead_of(a)}
        d = {'claims': [dict(Y_CLAIM)]}
        res = checkout.take(d, X_BUILDER, items, '', 'support-visibility-1b-2543.zip', at=AT, replaces=over)
        self.assertFalse(res.get('refused'))
        self.assertIn(Y_CLAIM['release'], [c['release'] for c in d['claims']])   # Y's claim stays for its own zip check
        self.assertEqual(len(d['claims']), 2)
        # and Y, later, still meets X's claim (its own check is unchanged)
        self.assertTrue(checkout.take(d, Y_BUILDER, items, '', Y_CLAIM['release'], at=AT).get('refused'))

    def test_send_args_and_zipcheck_allowed(self):
        self.assertEqual(rs.send_args({'note': 'n', 'session': X_BUILDER, 'ahead_of': ['a-1', 'b-2']})[-2:], ['--ahead-of', 'a-1,b-2'])
        self.assertNotIn('--ahead-of', rs.send_args({'note': 'n', 'session': X_BUILDER}))
        a = type('A', (), {'ahead_of': 'a-1.zip, b-2'})()
        self.assertEqual(send.ahead_of(a), ['a-1', 'b-2'])


if __name__ == '__main__':
    unittest.main()
