#!/usr/bin/env python3
"""faq_split.py and the zip check's FAQ rule (#2035 r3d): split and put back together unchanged; a new entry's path; a question
added to app/ui/faq.md once app/ui/faq/ is live is blocked with the file it goes in."""
import io, os, sys, tempfile, unittest, zipfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import faq_split, zipcheck  # noqa: E402

MD = '<!-- note -->\n\n## Getting started\n### What is it?\nA site.\n\n- a list\n\n### How do I start?\nSign up.\n\n## Domains\n### Can I use my own?\nYes.\n'


class T(unittest.TestCase):
    def setUp(self):
        self.d = tempfile.mkdtemp(); self.ui = os.path.join(self.d, 'sync-app', 'ui'); os.makedirs(self.ui)
        open(os.path.join(self.d, 'faq.md'), 'w').write(MD)
        self.assertEqual(faq_split.split(os.path.join(self.d, 'faq.md'), os.path.join(self.ui, 'faq')), 3)

    def test_round_trip(self):
        got = [(t, [h for h, _ in i]) for t, _, i in faq_split.split_md(faq_split.assemble(self.ui)) if t]
        self.assertEqual(got, [('Getting started', ['What is it?', 'How do I start?']), ('Domains', ['Can I use my own?'])])
        self.assertTrue(os.path.exists(os.path.join(self.ui, 'faq', '010-getting-started', '0020-how-do-i-start.md')))

    def test_new_path(self):
        self.assertTrue(faq_split.new_path(self.ui, 'Domains', 'Is it free?').endswith('020-domains/0020-is-it-free.md'))
        self.assertTrue(faq_split.new_path(self.ui, 'Brand new', 'Why?').endswith('030-brand-new/0010-why.md'))

    def test_legacy_addition_read_once(self):
        open(os.path.join(self.ui, 'faq.md'), 'w').write(MD + '### Old way?\nStill shown.\n')
        hs = [h for t, _, i in faq_split.split_md(faq_split.assemble(self.ui)) for h, _ in i]
        self.assertEqual(hs, ['What is it?', 'How do I start?', 'Can I use my own?', 'Old way?'])

    def test_zipcheck_blocks_entry_in_faq_md(self):
        open(os.path.join(self.ui, 'faq.md'), 'w').write('<!-- the format note -->\n')
        b = io.BytesIO()
        with zipfile.ZipFile(b, 'w') as z:
            z.writestr('app/ui/faq.md', '<!-- the format note -->\n## Domains\n### Is it free?\nYes.\n')
        with zipfile.ZipFile(b) as z:
            self.assertEqual(zipcheck.faq_in_one_file(z, self.d), [('Is it free?', 'app/ui/faq/020-domains/0020-is-it-free.md')])
        b = io.BytesIO()
        with zipfile.ZipFile(b, 'w') as z:
            z.writestr('app/ui/faq/020-domains/0020-is-it-free.md', '### Is it free?\nYes.\n')
        with zipfile.ZipFile(b) as z:
            self.assertEqual(zipcheck.faq_in_one_file(z, self.d), [])


if __name__ == '__main__':
    unittest.main()
