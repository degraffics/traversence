"""Part 3 of ticket #2276: the first conversions, each a rule that existed and nothing enforced.
(a) placement: an admin_section's module is the one 0109 maps to the AOS §8 workspace it cites; a public_page names its pages.md row and 0114 menu.
(b) the signed-in live check. (c) R24 (no alert/confirm/prompt in changed files) and R17 (a 390 check named)."""
import copy, os, sys, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_check as rc  # noqa: E402

DASH = 'Real-time operational task queues, urgent platform alerts'
GOOD = {
    'path': [{'kind': 'manifest', 'name': 'dashboard/support'}, {'kind': 'render', 'name': 'app/admin/support.php'}],
    'placement': {'module': 'dashboard', 'aos_workspace': 1, 'quote': DASH},
    'done_when': [{'page': '/admin/dashboard/support', 'account': 'executive', 'width': 1280, 'element': 'table', 'expected': 'rows', 'stage': 'Verify', 'tool': 'live-read:support'},
                  {'page': '/admin/dashboard/support', 'account': 'executive', 'width': 390, 'element': 'table', 'expected': 'rows', 'stage': 'Verify', 'tool': 'live-read:support'}]}


def refused(m, rule, zf=None):
    _, res, _ = rc.judge(m, zf)
    return [w for i, ok, w in res if i == rule and not ok]


def mod(**kw):
    m = copy.deepcopy(GOOD); m.update(kw); return m


class Placement(unittest.TestCase):
    def test_the_right_module_for_the_cited_workspace_is_go(self):
        self.assertEqual(refused(GOOD, 'AOS-8'), []); self.assertEqual(refused(GOOD, 'D0109'), [])

    def test_the_support_queue_in_back_office_citing_workspace_1_is_refused(self):
        m = mod(path=[{'kind': 'manifest', 'name': 'backoffice/support'}], placement={'module': 'backoffice', 'aos_workspace': 1, 'quote': DASH})
        r = refused(m, 'AOS-8')
        self.assertTrue(r and 'not workspace 1' in r[0] and 'dashboard' in r[0])

    def test_no_placement_is_refused(self):
        m = copy.deepcopy(GOOD); del m['placement']
        self.assertTrue(refused(m, 'AOS-8') and 'placement needs' in refused(m, 'AOS-8')[0])

    def test_a_quote_from_another_workspace_or_a_short_one_is_refused(self):
        self.assertTrue(refused(mod(placement={'module': 'dashboard', 'aos_workspace': 1, 'quote': 'Inventory ledgers, COGS accounting'}), 'AOS-8'))
        self.assertTrue(refused(mod(placement={'module': 'dashboard', 'aos_workspace': 1, 'quote': 'queues'}), 'AOS-8'))
        self.assertTrue(refused(mod(placement={'module': 'dashboard', 'aos_workspace': 12, 'quote': DASH}), 'AOS-8'))

    def test_the_manifest_step_must_be_the_cited_module(self):
        m = mod(path=[{'kind': 'manifest', 'name': 'backoffice/support'}])
        self.assertTrue('manifest step is in module' in refused(m, 'AOS-8')[0])

    def test_pulse_is_workspace_2_in_the_dashboard_or_pulse_module(self):
        q = 'Filtered, critical-action communications stream'
        for mo in ('dashboard', 'pulse'):
            self.assertEqual(refused(mod(path=[{'kind': 'manifest', 'name': mo + '/stream'}], placement={'module': mo, 'aos_workspace': 2, 'quote': q}), 'AOS-8'), [])

    def test_a_public_page_names_its_row_and_its_menu(self):
        pub = {'path': [{'kind': 'route', 'name': 'website/place/landmark.php'}], 'done_when': GOOD['done_when']}
        self.assertTrue(refused(pub, 'PAGES') and refused(pub, 'D0114'))
        pub['public_page'] = {'pages_entry': '/place/landmark.php', 'menu': 'compass', 'quote': 'Nothing is listed in both.'}
        self.assertEqual(refused(pub, 'PAGES') + refused(pub, 'D0114'), [])
        pub['public_page'] = {'pages_entry': '/no/such/page.php', 'menu': 'sidebar', 'quote': 'invented'}
        self.assertIn('not in site-audit/pages.md', refused(pub, 'PAGES')[0]); self.assertIn('must be one of', refused(pub, 'D0114')[0])


class SignedIn(unittest.TestCase):
    def test_an_admin_done_when_must_be_a_signed_in_live_read(self):
        self.assertEqual(refused(GOOD, 'D0184-3-signed-in'), [])
        for tool, acct in (('smoke', 'executive'), ('tools/release-tests/smoke-signin-2271.php', 'none'), ('live-read:support', 'none')):
            m = mod(done_when=[{'page': '/admin/dashboard/support', 'account': acct, 'width': 390, 'element': 'x', 'expected': 'y', 'stage': 'Verify', 'tool': tool}])
            self.assertTrue(refused(m, 'D0184-3-signed-in'), tool)

    def test_a_public_page_may_be_read_signed_out_but_by_live_read(self):
        pub = {'path': [{'kind': 'route', 'name': 'website/p.php'}], 'done_when': [{'page': '/p.php', 'account': 'none', 'width': 390, 'element': 'x', 'expected': 'y', 'stage': 'Verify', 'tool': 'live-read:card'}]}
        self.assertEqual(refused(pub, 'D0184-3-signed-in'), [])
        pub['done_when'][0]['tool'] = 'smoke'
        self.assertTrue(refused(pub, 'D0184-3-signed-in'))


class PhoneAndDialogs(unittest.TestCase):
    def test_r17_needs_a_390_done_when(self):
        m = mod(done_when=[GOOD['done_when'][0]])
        self.assertTrue('width 390' in refused(m, 'R17')[0]); self.assertEqual(refused(GOOD, 'R17'), [])

    def test_r24_refuses_dialogs_in_changed_files(self):
        z = {'app/admin/support.php': "<script>if (confirm('Sure?')) go();</script>", 'website/js/x.js': 'window.alert(1); prompt("a")'}
        r = refused(GOOD, 'R24', z)
        self.assertTrue(r and 'support.php:1 confirm()' in r[0] and 'x.js:1 alert()' in r[0])

    def test_r24_lets_clean_code_comments_and_other_objects_through(self):
        z = {'app/admin/a.php': "// alert('x') is banned\nTvAsk.confirm('x'); myconfirm(1); function prompt() {}", 'website/js/tv-ask.js': 'window.confirm(1)'}
        self.assertEqual(refused(GOOD, 'R24', z), [])

    def test_r24_without_a_zip_is_couldnt_check_and_strict_refuses(self):
        _, res, _ = rc.judge(GOOD, None)
        self.assertTrue([r for r in res if r[0] == 'R24' and r[1] and "couldn't check" in r[2]])
        _, res, _ = rc.judge(GOOD, None, strict=True)
        self.assertTrue([r for r in res if r[0] == 'R24' and not r[1]])

    def test_a_good_map_is_go(self):
        go, res, _ = rc.judge(GOOD, {'app/admin/support.php': '<?php echo 1;'})
        self.assertTrue(go, [r for r in res if not r[1]])


if __name__ == '__main__':
    unittest.main()
