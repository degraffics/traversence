#!/usr/bin/env python3
"""checkout.blocks() finds PHP (and JS) function bounds by code only: comments, strings, heredocs and inline HTML
don't move them (machinery ticket from move 22889: live sync-app/admin/support-ticket-console.php gave
tv_support_private_page 164-228 and tv_support_ticket_page 195-202; really 164-193 and 195-508).

    python3 tools/page-audit/test_checkout_blocks_php.py
"""
import os, sys, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import checkout  # noqa: E402

MIRROR = os.environ.get('TRV_MIRROR', os.path.join(HERE, '..', '..', '..', 'traverse-3way-sync'))


def spans(text, ext='.php'):
    return {n: (a, b) for n, a, b in checkout.blocks(text, ext)}


class Blocks(unittest.TestCase):
    def test_apostrophe_in_line_comment(self):
        # the live case: "viewer's" in a // comment opened a string that ran into the next function
        php = ("<?php\n"
               "function a() {\n"
               "    $x = 1;   // the viewer's zone\n"
               "    return '}';\n"
               "}\n"
               "\n"
               "function b() {\n"
               "    // Jason's screenshot\n"
               "    if ($y) { return 2; }\n"
               "    return 3;\n"
               "}\n")
        self.assertEqual(spans(php), {'a': (2, 5), 'b': (7, 11)})

    def test_hash_comment_and_attribute(self):
        php = ("<?php\n"
               "# it's a { comment\n"
               "#[Pure]\n"
               "function a() {\n"
               "    return [1, 2];\n"
               "}\n")
        self.assertEqual(spans(php), {'a': (4, 6)})

    def test_block_comment_with_braces_and_a_name(self):
        php = ("<?php\n"
               "/* function ghost() { it's not code } */\n"
               "function a() {\n"
               "    /* { */ return 1;\n"
               "}\n")
        self.assertEqual(spans(php), {'a': (3, 5)})

    def test_strings_with_braces_and_escaped_quotes(self):
        php = ("<?php\n"
               "function a() {\n"
               "    $s = 'It wasn\\'t sent {';\n"
               "    $t = \"{$row['x']} } \\\" {\";\n"
               "    $f = fn ($v) => '<b>' . $v . '}';\n"
               "    return $s;\n"
               "}\n"
               "function b() { return 1; }\n")
        self.assertEqual(spans(php), {'a': (2, 7), 'b': (8, 8)})

    def test_heredoc_and_nowdoc(self):
        php = ("<?php\n"
               "function a() {\n"
               "    $h = <<<HTML\n"
               "    <p>It's { here</p>\n"
               "    HTML;\n"
               "    $n = <<<'JS'\n"
               "function ghost() { '\n"
               "JS;\n"
               "    return $h;\n"
               "}\n"
               "function b() {\n"
               "}\n")
        self.assertEqual(spans(php), {'a': (2, 10), 'b': (11, 12)})

    def test_inline_html(self):
        php = ("<p>Don't { start</p>\n"
               "<?php function a() { ?>\n"
               "<p>it's } html</p>\n"
               "<?php } ?>\n"
               "<?php\n"
               "function b() {\n"
               "    return 1; // ends here ?> it's <?php\n"
               "}\n")
        self.assertEqual(spans(php), {'a': (2, 4), 'b': (6, 8)})

    def test_js_comments_and_templates(self):
        js = ("function a() {\n"
              "  // don't {\n"
              "  const s = `it's ${1} {`;\n"
              "  return s;\n"
              "}\n"
              "function b() { return '}'; }\n")
        self.assertEqual(spans(js, '.js'), {'a': (1, 5), 'b': (6, 6)})

    def test_changed_names_uses_the_right_function(self):
        old = ("<?php\n"
               "function a() {\n"
               "    return 1;   // a's line\n"
               "}\n"
               "function b() {\n"
               "    return 2;\n"
               "}\n")
        new = old.replace('return 2;', 'return 3;')
        self.assertEqual(checkout.changed_names('x.php', old, new), ('change', ['b']))

    @unittest.skipUnless(os.path.isfile(os.path.join(MIRROR, 'sync-app/admin/support-ticket-console.php')),
                         'the live mirror is not checked out beside this repo')
    def test_live_support_ticket_console(self):
        with open(os.path.join(MIRROR, 'sync-app/admin/support-ticket-console.php'), encoding='utf-8') as f:
            text = f.read()
        s = spans(text)
        self.assertEqual(s['tv_support_private_page'][0], 164)
        self.assertLess(s['tv_support_private_page'][1], s['tv_support_ticket_page'][0])
        self.assertEqual(s['tv_support_ticket_page'][1], len(text.rstrip('\n').split('\n')))


if __name__ == '__main__':
    unittest.main(verbosity=1)
