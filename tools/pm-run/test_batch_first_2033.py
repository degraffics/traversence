#!/usr/bin/env python3
"""#2033 r3 (Done when item h): while the site says batch_first (health.php claude_capacity: the promotional balance lasts,
BatchFeeder::capacity), pm-run's thinking steps (triage: #2030's classification; plan, scope) take the Batch lane first, sparing the
plan pool; a step that needs a builder's tools keeps its route; at $0 (batch_first false) nothing changes.
Run: python3 tools/pm-run/test_batch_first_2033.py"""
import json, os, sys, tempfile, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import triage


def health(first, route='agent'):
    rs = {s: {'routine': {'route': route, 'because': 'free'}, 'urgent': {'route': route, 'because': 'free'}} for s in ('triage', 'plan', 'build', 'verify')}
    return {'claude_capacity': {'ok': True, 'session': '', 'routes': rs, 'batch_first': first,
                                'batch_first_why': 'the promotional balance lasts' if first else 'Batch first holds: the promotional balance reads $0.00'}}


class BatchFirst(unittest.TestCase):
    def test_thinking_steps_go_to_batch_first(self):
        for step in ('triage', 'plan'):
            r, why = triage.route(health(True), step)
            self.assertEqual(r, 'batch', step)
            self.assertIn('#2033 item h', why)

    def test_builder_steps_keep_their_route(self):
        self.assertEqual(triage.route(health(True), 'build')[0], 'agent')
        self.assertEqual(triage.route(health(True), 'verify')[0], 'agent')

    def test_at_zero_nothing_changes(self):
        self.assertEqual(triage.route(health(False), 'triage')[0], 'agent')

    def test_code_route_untouched(self):
        self.assertEqual(triage.route(health(True, 'code'), 'triage')[0], 'code')

    def test_lane_reads_health_file(self):
        with tempfile.NamedTemporaryFile('w', suffix='.json', delete=False) as f:
            json.dump(health(True), f)
        self.assertIn('promotional balance lasts', triage.batch_first_of(f.name))
        with open(f.name, 'w') as g:
            json.dump(health(False), g)
        self.assertEqual(triage.batch_first_of(f.name), '')
        self.assertEqual(triage.batch_first_of('/nonexistent.json'), '')

    def test_workflow_reads_it(self):
        y = open(os.path.join(os.path.dirname(__file__), '..', '..', '.github', 'workflows', 'pm-run.yml')).read()
        self.assertIn("triage.batch_first_of('health.json')", y)


if __name__ == '__main__':
    unittest.main()
