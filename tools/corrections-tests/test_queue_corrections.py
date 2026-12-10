#!/usr/bin/env python3
"""queue.py's typed corrections (item 9, ticket #612): a correction carries its error type and who made it.

An incident or a "Draft review: returned …" record is refused without --etype; --etype must be in ETYPES; the correct move
types a record already made. ETYPES and the site's Corrections::TYPES agree (when the live mirror is beside this checkout:
../traverse-3way-sync, or CORRECTIONS_PHP). The site's side: tools/corrections-tests/corrections_db.php.
Run: python3 tools/corrections-tests/test_queue_corrections.py
"""
import json, os, re, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
PA = os.path.normpath(os.path.join(HERE, '..', 'page-audit'))
T = tempfile.mkdtemp()
os.makedirs(os.path.join(T, 'site-audit', 'results'))
os.makedirs(os.path.join(T, 'releases'))
with open(os.path.join(T, 'site-audit', 'results', 'build-requests.json'), 'w') as f:
    json.dump({'requests': [{'id': 628, 'what': 'Work', 'stage': 'building', 'ticket': 'work'}]}, f)
with open(os.path.join(T, 'releases', 'queue-moves.json'), 'w') as f:
    json.dump({'moves': []}, f)
os.environ['TICKET_DOCS'] = T
sys.path.insert(0, PA)
import queue as q  # noqa: E402  (tools/page-audit/queue.py: first on the path)
import ticket  # noqa: E402
ticket.DOCS = T

SENT = []
q.commit = lambda apply, msg, local: (SENT.append(apply({'moves': []})), SENT[-1])[1]
AS = ['--as', 'CEO (session_test)', '--local']


def run(*argv):
    SENT.clear()
    q.main(list(argv) + AS)
    return {k: v for k, v in SENT[-1].items() if k not in ('n', 'at', 'session')}


class TypedCorrections(unittest.TestCase):
    def test_incident_needs_its_type(self):
        with self.assertRaises(SystemExit) as e:
            run('record', '628', 'incident', '--note', 'R7: approved unrun')
        self.assertIn('--etype', str(e.exception))

    def test_returned_review_needs_its_type(self):
        with self.assertRaises(SystemExit):
            run('record', '628', 'decision', '--note', 'Draft review: returned — site-draft-6-r2: wrong shape')

    def test_unknown_type_refused(self):
        with self.assertRaises(SystemExit):
            run('record', '628', 'incident', '--note', 'R7: x', '--etype', 'made-up', '--eby', 'CEO review')

    def test_typed_record(self):
        m = run('record', '628', 'incident', '--note', 'R7: approved unrun', '--etype', 'review-sql-unrun', '--eby', 'CEO review')
        self.assertEqual(m['record']['etype'], 'review-sql-unrun')
        self.assertEqual(m['record']['eby'], 'CEO review')
        self.assertEqual(m['record']['kind'], 'incident')

    def test_other_records_unchanged(self):
        m = run('record', '628', 'decision', '--note', 'Draft review: approved — fine')
        self.assertNotIn('etype', m['record'])

    def test_correct_move(self):
        m = run('correct', '628', '--match', 'site-draft-6-r2', '--etype', 'draft-data-shape', '--eby', 'batch draft')
        self.assertEqual(m, {'id': 628, 'correct': {'match': 'site-draft-6-r2', 'type': 'draft-data-shape', 'by': 'batch draft'}})

    def test_correct_needs_match_and_type(self):
        with self.assertRaises(SystemExit):
            run('correct', '628', '--etype', 'draft-data-shape')
        with self.assertRaises(SystemExit):
            run('correct', '628', '--match', 'site-draft-6-r2', '--etype', 'nope')

    def test_types_agree_with_the_site(self):
        php = os.environ.get('CORRECTIONS_PHP') or os.path.normpath(os.path.join(HERE, '..', '..', '..', 'traverse-3way-sync', 'sync-app', 'lib', 'Corrections.php'))
        if not os.path.isfile(php):
            self.skipTest('the live mirror is not beside this checkout')
        src = open(php, encoding='utf-8').read()
        block = src[src.index('public const TYPES = ['):src.index('];', src.index('public const TYPES = ['))]
        site = tuple(re.findall(r"^\s*'([a-z-]+)' => \[", block, re.M))
        self.assertEqual(sorted(site), sorted(q.ETYPES))


if __name__ == '__main__':
    unittest.main()
