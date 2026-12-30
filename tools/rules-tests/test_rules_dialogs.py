"""R24's no_dialogs check (support ticket rules-no-dialogs-prose; moves 918, 972): real dialog calls are refused, prose in strings is not."""
import os, sys, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_check as rc  # noqa: E402
import rules_dialogs as rd  # noqa: E402

# Live app/lib/AiClient.php's find_settle text before C4 split it (move 917), and live app/lib/Thresholds.php line 128.
AICLIENT = '''<?php
final class AiClient {
    public static function settleNote(): string {
        $find_settle = "The search couldn't confirm (waiting\u2026) the place yet; it tries again on the next run.";
        return $find_settle;
    }
}
'''
THRESHOLDS = '''<?php
final class Thresholds {
    const LIST = [
        'draft_max_files' => ['Work queue drafts: files one draft may touch', 'number', 12, 1, 100, 1, 'files', 'DraftCheck::collect and check (#604): a plan naming more is split into tickets. The code\\'s value since #604; Tier 4 to confirm (#628).'],
    ];
}
'''
PROSE_JS = '''// Ask the person to confirm (once) before saving.
/* alert(x) in a comment */
const msg = "Couldn't confirm (waiting\u2026)";
const t = `Tier 4 to confirm (#628) for ${name}`;
const re = /confirm\\(/;
TvAsk.say('Please confirm(s) in the box');
obj.confirm(x); TvAsk.confirm('ok');
class Box { confirm(msg) { return TvAsk.gate(msg); } }
function alert(m) { TvAsk.say(m); }
'''
PHP_METHODS = '''<?php
$q->confirm($id); Ticket::prompt($x); $this->alert('done');
// confirm( in a PHP comment
# alert( in a hash comment
'''


def hits(name, text):
    return rd.find(name, text)


class Prose(unittest.TestCase):
    def test_aiclient_find_settle_is_prose(self):
        self.assertEqual(hits('app/lib/AiClient.php', AICLIENT), [])

    def test_thresholds_line_is_prose(self):
        self.assertEqual(hits('app/lib/Thresholds.php', THRESHOLDS), [])

    def test_js_strings_comments_regex_and_methods_are_not_calls(self):
        self.assertEqual(hits('website/js/x.js', PROSE_JS), [])

    def test_php_code_is_not_javascript(self):
        self.assertEqual(hits('app/lib/X.php', PHP_METHODS), [])

    def test_page_text_is_prose(self):
        self.assertEqual(hits('website/a.html', '<p>Please confirm (by email) and we alert(you) soon.</p>'), [])
        self.assertEqual(hits('website/a.php', '<p>Tier 4 to confirm (#628).</p><?php echo "We confirm (soon)"; ?>'), [])


class RealCalls(unittest.TestCase):
    def test_js_file_calls(self):
        js = "if (window.confirm('Delete?')) go();\nconfirm('Sure?');\nalert ('x');\nconst v = prompt('Name');\nwindow . alert(1);\n"
        self.assertEqual(hits('website/js/x.js', js), [(1, 'confirm'), (2, 'confirm'), (3, 'alert'), (4, 'prompt'), (5, 'alert')])

    def test_js_in_template_interpolation(self):
        self.assertEqual(hits('a.js', 'const s = `x ${confirm("y") ? 1 : 2}`;'), [(1, 'confirm')])

    def test_inline_handler_in_php_html(self):
        page = '<?php $id = 4; ?>\n<button onclick="return confirm(\'Delete <?= $id ?>?\')">Delete</button>\n'
        self.assertEqual(hits('website/admin/x.php', page), [(2, 'confirm')])

    def test_script_block_in_php_with_islands(self):
        page = '<?php $m = "Sure?"; ?>\n<script>\nvar m = <?= json_encode($m) ?>;\nif (!confirm(m)) return;\n</script>\n'
        self.assertEqual(hits('website/x.php', page), [(4, 'confirm')])

    def test_script_block_in_html(self):
        self.assertEqual(hits('a.html', '<p>confirm (soon)</p>\n<script>alert("hi")</script>'), [(2, 'alert')])
        self.assertEqual(hits('a.html', '<script type="application/ld+json">{"a": "alert(1)"}</script>'), [])

    def test_javascript_href(self):
        self.assertEqual(hits('a.html', '<a href="javascript:alert(1)">x</a>'), [(1, 'alert')])

    def test_js_that_php_emits(self):
        self.assertEqual(hits('app/ui/x.php', '<?php echo "<script>if(confirm(\'x\')) go();</script>";'), [(1, 'confirm')])
        self.assertEqual(hits('app/ui/x.php', '<?php echo \'<button onclick="return confirm(\\\'Sure?\\\')">\';'), [(1, 'confirm')])
        self.assertEqual(hits('app/ui/x.php', '<?php $js = "window.alert(1);";'), [(1, 'alert')])
        self.assertEqual(hits('app/ui/x.php', "<?php $js = 'prompt(\"Name\")';"), [(1, 'prompt')])
        heredoc = '<?php\necho <<<HTML\n<p>Please confirm (soon)</p>\n<script>\nif (window.confirm("Go?")) go();\n</script>\nHTML;\n'
        self.assertEqual(hits('app/ui/x.php', heredoc), [(5, 'confirm')])
        self.assertEqual(hits('app/ui/x.php', '<?php echo "<script>alert(1)</script>";'), [(1, 'alert')])     # Release & QA, move 982
        self.assertEqual(hits('app/ui/x.php', '<?php echo <<<H\n<script>alert(1)</script>\nH;\n'), [(2, 'alert')])
        self.assertEqual(hits('a.js', "el.innerHTML = '<script>confirm(1)</script>';"), [(1, 'confirm')])

    def test_js_string_that_builds_a_handler(self):
        self.assertEqual(hits('a.js', "el.innerHTML = '<b onclick=\"return confirm(1)\">x</b>';"), [(1, 'confirm')])


class Check(unittest.TestCase):
    def ctx(self, files):
        c = type('C', (), {})()
        c.zip = files
        return c

    def test_check_passes_prose_and_refuses_calls(self):
        ok, why = rc.check_no_dialogs(self.ctx({'app/lib/AiClient.php': AICLIENT, 'app/lib/Thresholds.php': THRESHOLDS}))
        self.assertTrue(ok, why)
        ok, why = rc.check_no_dialogs(self.ctx({'website/js/x.js': "confirm('x')", 'app/lib/Thresholds.php': THRESHOLDS}))
        self.assertFalse(ok)
        self.assertIn('website/js/x.js:1 confirm()', why)
        self.assertNotIn('Thresholds', why)

    def test_tv_ask_and_migrations_stay_exempt(self):
        ok, _ = rc.check_no_dialogs(self.ctx({'website/js/tv-ask.js': 'window.confirm(x)', 'app/migrations/1.php': '<script>alert(1)</script>'}))
        self.assertTrue(ok)


if __name__ == '__main__':
    unittest.main()
