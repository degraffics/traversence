#!/usr/bin/env python3
"""#2622: the zip check's twin of the site's "Migrations only add" rule reads a migration without its comments (zipcheck.py's
add_only_problem, migration_review; send.py's PRE-STAGE check), so a builder sees before handover what the site will say.
Release #885 was withdrawn for a header comment saying "its change line"; a real CHANGE is still refused by both. Same cases as
add-only-2622.php (add-only-2622-cases.json), which checks Releases::addOnlyProblem.

    python3 tools/release-tests/add-only-2622-test.py
"""
import io, json, os, re, sys, tempfile, unittest, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
import zipcheck  # noqa: E402
import send  # noqa: E402

CASES = json.load(open(os.path.join(HERE, 'add-only-2622-cases.json'), encoding='utf-8'))
OLD = re.compile(r'\b(DROP\s+(TABLE|COLUMN|INDEX|KEY|DATABASE|VIEW|TRIGGER)|RENAME\s+(TABLE|COLUMN|TO)|TRUNCATE|DELIMITER'
                 r'|CREATE\s+(DEFINER\S*\s+)?PROCEDURE|MODIFY\s+(COLUMN\s+)?\w+|CHANGE\s+(COLUMN\s+)?\w+)\b', re.I)


def review(sql, removes=None):
    fd, path = tempfile.mkstemp(suffix='.zip'); os.close(fd)
    try:
        with zipfile.ZipFile(path, 'w') as z:
            z.writestr('release.json', json.dumps({'ticket': 2622, 'removes': removes or []}))
            z.writestr('app/migrations/2026-12-26_t2622.sql', sql)
        return zipcheck.migration_review(path)[0]
    finally:
        os.unlink(path)


class AddOnly(unittest.TestCase):
    def test_the_bug_was_real(self):
        """the old whole-text match refused #885's shape (a comment), which is what withdrew it"""
        self.assertTrue(OLD.search(CASES[0]['sql']))

    def test_zipcheck_rule_matches_the_site(self):
        for c in CASES:
            with self.subTest(c['name']):
                why = zipcheck.add_only_problem(c['sql'], c.get('removes', []))
                self.assertEqual(why == '', c['passes'], why)

    def test_zipcheck_blocks_a_real_change_only(self):
        for c in CASES:
            if c.get('removes') or (not c['passes'] and 'drop' in c['name']):
                continue   # drops are said by migration_review's own "removes" line
            with self.subTest(c['name']):
                probs = [w for _n, w in review(c['sql'], c.get('removes')) if 'add-only' in w]
                self.assertEqual(not probs, c['passes'], probs)

    def test_send_prestage_reads_without_comments(self):
        """send.py's PRE-STAGE add-only refusal (no "removes") on the same comment-free text"""
        for c in CASES:
            if c.get('removes'):
                continue
            with self.subTest(c['name']):
                hit = send.NOT_ADD_ONLY.search(zipcheck._sql_clean(c['sql']))
                self.assertEqual(hit is None, c['passes'], hit and hit.group(0))


if __name__ == '__main__':
    unittest.main(verbosity=2)
