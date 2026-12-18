"""The ranked inventory of log-only failure paths (ticket #2276, move 20492): ranked by harm, read by the same reader the gate uses."""
import os, sys, tempfile, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import failure_inventory as fi  # noqa: E402

LOG = "<?php\nclass X { static function f() { try { a(); } catch (Throwable $e) { error_log('%s failed: ' . $e->getMessage()); } } }\n"
TICKETED = LOG.replace("error_log(", "SupportIntake::failure($pdo, 'x', 'y'); error_log(")


def mirror(files):
    d = tempfile.mkdtemp()
    for p, t in files.items():
        f = os.path.join(d, p); os.makedirs(os.path.dirname(f), exist_ok=True); open(f, 'w').write(t)
    return d


class Inventory(unittest.TestCase):
    def test_sites_are_ranked_money_before_other_and_a_ticketed_one_is_left_out(self):
        m = mirror({'sync-app/lib/QuickBooksPay.php': LOG % 'qb', 'sync-app/admin/widget.php': LOG % 'w' + LOG.replace('<?php\n', '') % 'w2',
                    'sync-app/lib/Notify.php': TICKETED % 'n', 'sync-app/vendor/x/Y.php': LOG % 'v', 'sync-app/migrations/001.php': LOG % 'm'})
        its = fi.items(fi.scan(m))
        self.assertEqual([(i['rank'], i['file'], i['class']) for i in its], [(1, 'app/lib/QuickBooksPay.php', 'money'), (2, 'app/admin/widget.php', 'other')])
        self.assertEqual(its[1]['sites'], 2)
        self.assertIn('QuickBooksPay.php:2', its[0]['examples'][0])

    def test_the_markdown_lists_the_ranked_items_and_what_was_learned(self):
        m = mirror({'sync-app/lib/Billing.php': LOG % 'b'})
        s = fi.scan(m); md = fi.markdown(fi.items(s), s)
        self.assertIn('| 1 | `app/lib/Billing.php` | money | 1 | 1 |', md); self.assertIn('What the system learned', md)


if __name__ == '__main__':
    unittest.main()
