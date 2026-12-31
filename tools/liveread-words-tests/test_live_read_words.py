#!/usr/bin/env python3
"""tools/liveread-words-tests/test_live_read_words.py — sm-liveread-words (move 636): live-read.mjs's words blocks (live-read-words.mjs) read
back by live_read_words.py from a sample log, with GitHub's timestamps, a block split over lines, a cut block and masking-proof text.
  python3 tools/liveread-words-tests/test_live_read_words.py   (needs node)
"""
import io, json, os, subprocess, sys, tempfile, unittest
from contextlib import redirect_stdout

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PA = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, PA)
import live_read_words as lrw  # noqa: E402

TEXT = 'Site share (1 h)\nwords Site 12 of 40 · {"a":1} {{x}}\nCafé – naïve ✓\n'


def block(name, text, line=None):
    js = ("import * as w from './live-read-words.mjs';" +
          "const [n,t,l]=JSON.parse(process.argv[1]);" +
          "let out=w.wordsBlock(n,t);" +
          "if(l){const b=Buffer.from(t,'utf8').toString('base64');const k=Math.ceil(b.length/l);out=[w.BEGIN(n)];for(let i=0;i<k;i++)out.push(`WORDSB64 ${i+1}/${k} `+b.slice(i*l,(i+1)*l));out.push(w.END(n));}" +
          "console.log(JSON.stringify(out));")
    p = subprocess.run(['node', '--input-type=module', '-e', js, json.dumps([name, text, line])], cwd=PA, capture_output=True, text=True, timeout=60)
    if p.returncode:
        raise AssertionError(p.stderr[-600:])
    return json.loads(p.stdout)


def stamped(lines):
    return '\n'.join('2026-12-31T15:20:0%d.1234567Z %s' % (i % 10, l) for i, l in enumerate(lines))


class Words(unittest.TestCase):
    def sample(self):
        lines = ['##[group]Run node tools/page-audit/live-read.mjs', '1280px /admin/: HTTP 200, landed on /admin/',
                 '::group::site-share-1280'] + block('site-share-1280', TEXT) + ['::endgroup::'] + \
                block('board-390', 'A' * 50 + '\nlong page\n', line=16) + \
                ['=== WORDS BEGIN cut-1280 ===', 'WORDSB64 1/2 QUJD']   # a block cut off (the job stopped): left out
        return '\ufeff' + stamped(lines) + '\n'

    def test_the_module_writes_markers_and_base64(self):
        b = block('x y', '{"k": 1}')
        self.assertEqual(b[0], '=== WORDS BEGIN x_y ===')
        self.assertEqual(b[-1], '=== WORDS END x_y ===')
        self.assertTrue(b[1].startswith('WORDSB64 1/1 '))
        self.assertNotIn('{', ''.join(b))   # masking can't touch it

    def test_pages_decodes_every_complete_block(self):
        found = lrw.pages(self.sample())
        self.assertEqual(list(found), ['site-share-1280', 'board-390'])
        self.assertEqual(found['site-share-1280'], TEXT)
        self.assertEqual(found['board-390'], 'A' * 50 + '\nlong page\n')

    def test_a_missing_chunk_leaves_the_block_out(self):
        lines = block('p-1280', 'B' * 100, line=20)
        del lines[2]
        self.assertEqual(lrw.pages(stamped(lines)), {})

    def test_the_cli_from_a_saved_log(self):
        with tempfile.NamedTemporaryFile('w', suffix='.log', delete=False, encoding='utf-8') as f:
            f.write(self.sample())
        try:
            for argv, want, code in ((['--log', f.name], 'site-share-1280\nboard-390\n', 0),
                                     (['--log', f.name, 'site-share'], TEXT, 0),
                                     (['--log', f.name, 'nope'], '', 1)):
                out = io.StringIO()
                with redirect_stdout(out):
                    rc = lrw.main(argv)
                self.assertEqual((rc, out.getvalue()), (code, want), argv)
            self.assertIn('words Site 12 of 40', [l for l in lrw.pages(self.sample())['site-share-1280'].splitlines()][1])
        finally:
            os.unlink(f.name)

    def test_live_read_prints_blocks_only_with_to_log(self):
        mjs = open(os.path.join(PA, 'live-read.mjs'), encoding='utf-8').read()
        self.assertIn("import { wordsBlock } from './live-read-words.mjs'", mjs)
        self.assertGreaterEqual(mjs.count("process.env.TO_LOG === '1'"), 3)
        for ln in mjs.splitlines():
            if 'wordsBlock(' in ln and 'import' not in ln:
                self.assertIn("TO_LOG === '1'", ln)   # never printed unless the run asked (to_log=true)
        yml = open(os.path.join(DOCS, '.github', 'workflows', 'live-read.yml'), encoding='utf-8').read()
        self.assertIn('default: false', yml.split('to_log:')[1].split('call:')[0])


if __name__ == '__main__':
    unittest.main()
