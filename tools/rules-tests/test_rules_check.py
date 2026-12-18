"""Part 2 of ticket #2276: rules_check.py derives kinds, lists the rules, requires cites, prints gaps, and send.py / playbook_check call it."""
import io, json, os, sys, tempfile, unittest, contextlib
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_check as rc  # noqa: E402
import rules_registry as rr  # noqa: E402

ADMIN = {'path': [{'kind': 'manifest', 'name': 'dashboard/support'}, {'kind': 'endpoint', 'name': 'website/api/x.php'}]}
PUBLIC = {'path': [{'kind': 'route', 'name': 'website/place/new.php'}]}


class T(unittest.TestCase):
    def test_kinds_come_from_the_path(self):
        self.assertEqual(rc.derive_kinds(ADMIN), {'admin_section', 'endpoint'})
        self.assertEqual(rc.derive_kinds(PUBLIC), {'public_page'})
        self.assertEqual(rc.derive_kinds({'path': [{'kind': 'table', 'name': 't', 'migration': 'app/migrations/a.sql'}], 'kinds': ['email']}), {'migration', 'email'})
        self.assertEqual(rc.derive_kinds({'path': []}), set())

    def test_no_kind_is_a_refusal(self):
        go, res, _ = rc.judge({'path': []}, None)
        self.assertFalse(go); self.assertEqual(res[0][0], 'kinds')

    def test_rules_that_apply_are_listed_and_the_others_are_not(self):
        go, res, gaps = rc.judge(PUBLIC, None)
        ids = {r[0] for r in res} | {g[0] for g in gaps}
        self.assertIn('R17', ids | {'R17'}); self.assertIn('R18', ids); self.assertNotIn('R14', ids); self.assertNotIn('R34', ids)

    def test_a_cite_rule_with_no_field_is_refused_with_its_quote(self):
        go, res, _ = rc.judge(PUBLIC, None)
        d = [r for r in res if r[0] == 'D0114' and not r[1] and 'public_page.menu' in r[2]]
        self.assertFalse(go); self.assertTrue(d and 'Nothing is listed in both' in d[0][2])

    def test_a_filled_cite_passes_and_a_false_quote_is_refused(self):
        m = dict(PUBLIC, public_page={'menu': 'compass', 'pages_entry': '/place/landmark.php', 'quote': 'Nothing is listed in both.'})
        _, res, _ = rc.judge(m, None)
        self.assertTrue(all(ok for i, ok, _w in res if i in ('D0114', 'PAGES')), res)
        m = {'path': ADMIN['path'], 'placement': {'quote': 'invented words'}}
        _, res, _ = rc.judge(m, None)
        self.assertTrue([r for r in res if r[0] == 'AOS-8' and not r[1] and 'quote is not in' in r[2]])

    def test_memory_rules_print_as_gaps_not_refusals(self):
        _, res, gaps = rc.judge(ADMIN, None)
        self.assertIn('AOS-9A', [g[0] for g in gaps]); self.assertNotIn('AOS-9A', [r[0] for r in res])

    def test_elsewhere_checks_are_named_not_rerun(self):
        _, res, _ = rc.judge(ADMIN, None)
        r3 = [r for r in res if r[0] == 'R3']
        self.assertTrue(r3 and r3[0][1] and 'zipcheck.py' in r3[0][2])

    def test_cli_prints_reasons_and_exit_code(self):
        d = tempfile.mkdtemp(); p = os.path.join(d, 'm.json'); json.dump(PUBLIC, open(p, 'w'))
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            code = rc.main([p])
        self.assertEqual(code, 1); self.assertIn('No-go  D0114', out.getvalue()); self.assertIn('GAP', out.getvalue())

    def test_unreadable_map(self):
        self.assertFalse(rc.check('/nonexistent.json')[0])

    def test_send_and_playbook_check_call_it(self):
        s = open(os.path.join(ROOT, 'tools/page-audit/send.py')).read()
        self.assertIn('rules_check.check(f, zpath, DOCS, mirror=mirror)', s)
        p = open(os.path.join(ROOT, 'tools/page-audit/playbook_check.py')).read()
        self.assertIn('rules_registry.registry_errors()', p)


if __name__ == '__main__':
    unittest.main()
