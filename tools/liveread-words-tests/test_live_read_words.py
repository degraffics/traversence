#!/usr/bin/env python3
"""tools/liveread-words-tests/test_live_read_words.py — sm-liveread-words (move 636; No-go move 1214): live-read logs a checked result,
never a page's words. live-read-checks.mjs's lines for a sample page, read back from a sample log by live_read_words.py.
  python3 tools/liveread-words-tests/test_live_read_words.py   (needs node)
"""
import io, json, os, subprocess, sys, tempfile, unittest
from contextlib import redirect_stdout

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, PA)
import live_read_words as lrw  # noqa: E402

TEXT = 'Site share (1 h)\nwords Site 12 of 40\nOwner: Jane Private, jane@example.com\nRegion Ozarks'
EXPECT = [{'key': 'share', 'page': 'site-share', 'pattern': r'words Site (\d+) of (\d+)', 'numbers': True},
          {'key': 'owner', 'page': 'site-share', 'pattern': r'Owner: (\w+ \w+)', 'numbers': True},   # a word group: withheld
          {'key': 'region', 'words': 'region  OZARKS'},
          {'key': 'no-error', 'words': 'Fatal error', 'absent': True},
          {'key': 'other', 'page': '/admin/elsewhere', 'words': 'x'},
          {'key': 'broken', 'pattern': '('}]


def lines(expect, name, path, text):
    js = ("import { parseChecks, checkLines, badLines } from './live-read-checks.mjs';"
          "const [e,n,p,t]=JSON.parse(process.argv[1]);const c=parseChecks(e);"
          "console.log(JSON.stringify([...badLines(c.bad), ...checkLines(c.checks,n,p,t)]));")
    p = subprocess.run(['node', '--input-type=module', '-e', js, json.dumps([expect, name, path, text])], cwd=PA, capture_output=True, text=True, timeout=60)
    if p.returncode:
        raise AssertionError(p.stderr[-600:])
    return json.loads(p.stdout)


def stamped(ls):
    return '\ufeff' + '\n'.join('2026-12-31T15:20:0%d.1234567Z %s' % (i % 10, l) for i, l in enumerate(ls)) + '\n'


class Checks(unittest.TestCase):
    def setUp(self):
        self.out = lines(json.dumps(EXPECT), 'site-share-1280', '/api/site-share.php', TEXT)

    def test_the_log_lines_are_results_only(self):
        self.assertEqual(self.out, ['CHECK BAD broken pattern not a regular expression',
                                    'CHECK PASS site-share-1280 share', 'CHECK VALUE site-share-1280 share 12 40',
                                    'CHECK PASS site-share-1280 owner', 'CHECK VALUE site-share-1280 owner (withheld)',
                                    'CHECK PASS site-share-1280 region', 'CHECK PASS site-share-1280 no-error'])
        joined = '\n'.join(self.out)
        for w in ('Jane', 'Private', 'example.com', 'Ozarks', 'words Site'):
            self.assertNotIn(w, joined)   # no word of the page reaches the log

    def test_no_expect_no_lines_and_bad_json_said(self):
        self.assertEqual(lines('', 'p-1280', '/p', TEXT), [])
        self.assertEqual(lines('{nope', 'p-1280', '/p', TEXT), ['CHECK BAD expect not JSON'])
        self.assertEqual(lines(json.dumps({'key': 'k', 'words': 'nothing here'}), 'p-390', '/p', TEXT), ['CHECK FAIL p-390 k'])

    def test_the_reader_from_a_saved_log(self):
        log = stamped(['##[group]Run node tools/page-audit/live-read.mjs', '1280px /admin/: HTTP 200'] + self.out)
        found, bad = lrw.results(log)
        self.assertEqual(found['share'], [{'page': 'site-share-1280', 'ok': True, 'values': ['12', '40']}])
        self.assertEqual(bad, [('broken', 'pattern not a regular expression')])
        with tempfile.NamedTemporaryFile('w', suffix='.log', delete=False, encoding='utf-8') as f:
            f.write(log)
        try:
            for argv, want, code in ((['--log', f.name, 'share'], 'PASS site-share-1280 share 12 40\n', 1),   # 1: a BAD check in the run
                                     (['--log', f.name, 'nope'], '', 1)):
                o = io.StringIO()
                with redirect_stdout(o):
                    rc = lrw.main(argv)
                self.assertEqual((rc, o.getvalue()), (code, want), argv)
            with open(f.name, 'w', encoding='utf-8') as g:
                g.write(stamped(self.out[1:] + ['CHECK FAIL site-share-390 region']))
            o = io.StringIO()
            with redirect_stdout(o):
                self.assertEqual(lrw.main(['--log', f.name, '--json']), 1)   # a FAIL
            self.assertEqual(json.loads(o.getvalue())['region'][1], {'page': 'site-share-390', 'ok': False, 'values': []})
        finally:
            os.unlink(f.name)

    def test_live_read_prints_no_words(self):
        mjs = open(os.path.join(PA, 'live-read.mjs'), encoding='utf-8').read()
        self.assertNotIn('WORDSB64', mjs)
        self.assertNotIn('console.log(read.text)', mjs)
        self.assertFalse(os.path.exists(os.path.join(PA, 'live-read-words.mjs')))
        yml = open(os.path.join(DOCS, '.github', 'workflows', 'live-read.yml'), encoding='utf-8').read()
        self.assertIn('EXPECT: ${{ inputs.expect }}', yml)
        self.assertNotIn('${{ inputs.expect }}', yml.split('run: node tools/page-audit/live-read.mjs')[1])   # never pasted into a script


if __name__ == '__main__':
    unittest.main()
