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

    def test_done_when_queue_and_site_share_are_results_only(self):
        js = ("import { dwLines, queueLines, shareLines } from './live-read-checks.mjs';"
              "const r = { shows: [{ words: 'Jane Private owns it', found: true }, { words: 'Secret plan', found: false }],"
              " checks: [{ key: 'st-num', ok: true, saw: 'TRV-20261231-7 Jane', why: 'one reads Jane' }, { key: 'bad key!', ok: null, why: 'not evaluated' }, { key: 'cut', ok: false, saw: 'Private' }] };"
              "const q = { n: 37, releases: [{ zip: 'a.zip' }, { zip: 'b.zip' }], tickets: [{ subject: 'Private subject' }] };"
              "console.log(JSON.stringify({ dw: dwLines('dw-admin-x-390', r), q: queueLines(q), q0: queueLines({ n: 0, releases: [] }),"
              " s: shareLines({ site: 9, all: 11, words: 'Site 9 of 11 Private' }), s0: shareLines({ words: 'x' }) }));")
        p = subprocess.run(['node', '--input-type=module', '-e', js], cwd=PA, capture_output=True, text=True, timeout=60)
        self.assertEqual(p.returncode, 0, p.stderr[-400:])
        got = json.loads(p.stdout)
        self.assertEqual(got['dw'], ['CHECK PASS dw-admin-x-390 words1', 'CHECK FAIL dw-admin-x-390 words2', 'CHECK PASS dw-admin-x-390 st-num',
                                     'CHECK UNREAD dw-admin-x-390 check2', 'CHECK FAIL dw-admin-x-390 cut'])
        self.assertEqual(got['q'], ['CHECK PASS queue tickets', 'CHECK VALUE queue tickets 37 2'])
        self.assertEqual(got['q0'][0], 'CHECK FAIL queue tickets')
        self.assertEqual(got['s'], ['CHECK PASS site-share share', 'CHECK VALUE site-share share 9 11'])
        self.assertEqual(got['s0'], ['CHECK FAIL site-share share'])
        joined = json.dumps(got)
        for w in ('Jane', 'Private', 'Secret', 'TRV-', 'a.zip', 'evaluated'):
            self.assertNotIn(w, joined)
        found, _ = lrw.results(stamped(got['dw'] + got['q']))
        self.assertEqual(found['check2'], [{'page': 'dw-admin-x-390', 'ok': False, 'unread': True, 'values': []}])
        self.assertEqual(found['tickets'][0]['values'], ['37', '2'])

    def test_a_bad_expect_is_said_and_the_run_goes_on(self):   # move 1228: `summary` was used before it was declared, so this crashed
        stub = ("export const chromium = { launch: async () => { console.log('STUB LAUNCH'); process.exit(0); } };")
        hook = ("export async function resolve(s, c, next) { return s === 'playwright' ? { url: 'data:text/javascript,' + encodeURIComponent(%s), shortCircuit: true } : next(s, c); }" % json.dumps(stub))
        reg = "import { register } from 'node:module'; register('data:text/javascript,' + encodeURIComponent(%s));" % json.dumps(hook)
        with tempfile.TemporaryDirectory() as out:
            env = dict(os.environ, READ='board', OUT=out, EXPECT='{nope', CHECK_ACCOUNTS=json.dumps({'staff': {'executive': {'email': 'x@example.invalid', 'password': 'x'}}}))
            p = subprocess.run(['node', '--import', 'data:text/javascript,' + __import__('urllib.parse').parse.quote(reg), os.path.join(PA, 'live-read.mjs')],
                               cwd=PA, env=env, capture_output=True, text=True, timeout=60)
        self.assertNotIn('ReferenceError', p.stderr)
        self.assertEqual(p.returncode, 0, p.stderr[-600:])
        self.assertEqual(p.stdout.splitlines()[:2], ['CHECK BAD expect not JSON', 'STUB LAUNCH'])

    def test_live_read_prints_no_words(self):
        with open(os.path.join(PA, 'live-read.mjs'), encoding='utf-8') as f:
            mjs = f.read()
        for gone in ('WORDSB64', 'QUEUEB64', 'SITESHAREB64', 'TO_LOG', 'console.log(read.text)'):
            self.assertNotIn(gone, mjs)   # no page words, no queue or site-share JSON
        with open(os.path.join(PA, 'live-read-site-share.mjs'), encoding='utf-8') as f:
            share = f.read()
        self.assertNotIn('SITESHAREB64', share)
        pglog = [l for l in mjs.splitlines() if "console.log(`${w}px ${path}: HTTP" in l]
        self.assertEqual(len(pglog), 1)
        for gone in ('read.layout', 'sticksOut', 'read.url', 'read.text}'):
            self.assertNotIn(gone, pglog[0])   # a page's layout carries its cut-off text: artifact only
        dwlog = [l for l in mjs.splitlines() if 'console.log(`Done when' in l]
        self.assertEqual(len(dwlog), 1)
        for gone in ('x.words', 'c.why', 'c.saw', 'r.why', 'sticksOut'):
            self.assertNotIn(gone, dwlog[0])
        self.assertNotIn('console.log(read.text)', mjs)
        self.assertFalse(os.path.exists(os.path.join(PA, 'live-read-words.mjs')))
        with open(os.path.join(DOCS, '.github', 'workflows', 'live-read.yml'), encoding='utf-8') as f:
            yml = f.read()
        self.assertIn('EXPECT: ${{ inputs.expect }}', yml)
        self.assertNotIn('${{ inputs.expect }}', yml.split('run: node tools/page-audit/live-read.mjs')[1])   # never pasted into a script


if __name__ == '__main__':
    unittest.main()
