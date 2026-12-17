#!/usr/bin/env python3
"""StatusReport (#311): the report's rows and text come from the queue export's own fields, one row per ticket, count = export n.
Run: python3 tools/status-report-tests/test_status_report.py   (needs php; the lib path is app/lib/StatusReport.php, or STATUS_LIB)
"""
import json, os, subprocess, sys, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
LIB = os.environ.get('STATUS_LIB') or next(p for p in (
    os.path.join(HERE, '..', '..', 'traverse-3way-sync', 'sync-app', 'lib', 'StatusReport.php'), '/tmp/build311/app/lib/StatusReport.php') if os.path.exists(p))

EXPORT = {'n': 2, 'tickets': [
    {'id': 5, 'section': 'planning', 'title': 'A', 'stage': 'Planning', 'role': 'Builder', 'status': 'Working', 'next': 'Build it'},
    {'id': 9, 'section': 'review', 'title': 'B', 'stage': 'Built', 'role': 'QA', 'status': 'Waiting', 'next': 'Confirm'}]}


def php(code):
    r = subprocess.run(['php', '-r', 'require ' + json.dumps(LIB) + ';' + code], capture_output=True, text=True)
    assert r.returncode == 0, r.stderr + r.stdout
    return r.stdout


class T(unittest.TestCase):
    def rows(self, ex):
        return json.loads(php('echo json_encode(StatusReport::rows(json_decode(' + json.dumps(json.dumps(ex)) + ', true)));'))

    def test_rows_carry_each_field(self):
        r = self.rows(EXPORT)
        self.assertEqual(len(r), EXPORT['n'])
        self.assertEqual([(x['id'], x['section'], x['stage'], x['role'], x['status'], x['next']) for x in r],
                         [(5, 'planning', 'Planning', 'Builder', 'Working', 'Build it'), (9, 'review', 'Built', 'QA', 'Waiting', 'Confirm')])

    def test_body_lists_every_ticket(self):
        b = php('echo StatusReport::body(StatusReport::rows(json_decode(' + json.dumps(json.dumps(EXPORT)) + ', true)));')
        self.assertIn('2 open tickets', b)
        for s in ('#5 A', '#9 B', 'next: Confirm', 'role: QA'):
            self.assertIn(s, b)

    def test_empty_and_malformed_export(self):
        self.assertEqual(self.rows({'n': 0, 'tickets': []}), [])
        self.assertEqual(self.rows({}), [])
        self.assertIn('0 open tickets', php('echo StatusReport::body([]);'))
        self.assertIn('1 open ticket,', php('echo StatusReport::body(StatusReport::rows(["tickets" => [["id" => 1]]]));'))


if __name__ == '__main__':
    unittest.main()
