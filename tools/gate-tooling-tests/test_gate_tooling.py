#!/usr/bin/env python3
"""Gate tooling (ticket #2271; decisions/0184 §3's note): the integration map's check, the lay-over, the runtime-path lint, send.py's
map rule, and the registry's agreement with live-read.yml. Run: python3 tools/gate-tooling-tests/test_gate_tooling.py"""
import json, os, re, sys, tempfile, unittest, zipfile

ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
PA = os.path.join(ROOT, 'tools', 'page-audit')
sys.path.insert(0, PA)
import map_check, layover, package_gate, send, support_live  # noqa: E402

TEST_FILE = 'tools/gate-tooling-tests/test_gate_tooling.py'
MANIFEST = "<?php return ['dashboard' => ['sections' => ['support' => 1]]];"
LIB = "<?php class SupportQueue { const DDL = 'CREATE TABLE IF NOT EXISTS `support_tickets` (id INT)'; public static function merge() {} }"


def mk(files):
    d = tempfile.mkdtemp()
    for p, t in files.items():
        f = os.path.join(d, p); os.makedirs(os.path.dirname(f), exist_ok=True); open(f, 'w').write(t)
    return d


def mkzip(files, plan=None):
    z = os.path.join(tempfile.mkdtemp(), 'r.zip')
    with zipfile.ZipFile(z, 'w') as f:
        f.writestr('release.json', json.dumps(plan or {}))
        for p, t in files.items():
            f.writestr(p, t)
    return z


MIRROR = mk({'sync-app/admin/manifests.php': MANIFEST, 'sync-app/lib/SupportQueue.php': LIB, 'sync-app/admin/support.php': '<?php // page',
             'sync-storage/api/support.php': '<?php // endpoint'})
MAP = {'ticket': 1, 'path': [{'kind': 'manifest', 'name': 'dashboard/support'}, {'kind': 'render', 'name': 'app/admin/support.php'},
                            {'kind': 'endpoint', 'name': 'website/api/support.php'}, {'kind': 'library', 'name': 'app/lib/SupportQueue.php:merge'},
                            {'kind': 'table', 'name': 'support_tickets'}],
       'data': [{'kind': 'table', 'name': 'support_tickets', 'access': 'write', 'where': 'live-code'}], 'reuse': ['app/lib/SupportQueue.php:merge'], 'new': [],
       'done_when': [{'page': '/admin/dashboard/support', 'account': 'executive', 'width': 390, 'element': 'table', 'expected': 'rows', 'stage': 'Verify', 'tool': 'live-read:support'}]}
REG = json.load(open(os.path.join(PA, 'check-tools.json')))
PLACEMENT = {'module': 'dashboard', 'aos_workspace': 1, 'quote': 'Real-time operational task queues'}   # a fixture


def run(m, zfiles=None, mirror=MIRROR):
    z = mkzip(zfiles) if zfiles else None
    return map_check.judge(m, map_check.Tree(mirror, z), REG, ROOT)


def bad(res):
    return [i for i, ok, _w in res if not ok]


def newi(ref, found=()):
    """A new[] item as the map now carries it: its ref and the R3 search it rests on (#2276)."""
    return {'ref': ref, 'kind': 'other', 'search': {'terms': ['go'], 'over': ['decisions/', 'tools/', '.github/', 'live mirror'], 'found': list(found)}}


def with_(**kw):
    m = json.loads(json.dumps(MAP)); m.update(kw); return m


class MapCheck(unittest.TestCase):
    def test_a_sound_map_is_go(self):
        self.assertEqual(bad(run(MAP)), [])

    def test_a_missing_path_file_is_no_go_with_its_reason(self):
        m = with_(path=MAP['path'] + [{'kind': 'render', 'name': 'app/admin/nope.php'}])
        r = [x for x in run(m) if not x[1]]
        self.assertEqual(len(r), 1); self.assertIn('not on live or in the zip', r[0][2])

    def test_a_table_only_in_a_migration_is_no_go(self):
        # the blank Support page: its table's CREATE lived only in app/migrations/, which live does not keep
        m = with_(path=[{'kind': 'table', 'name': 'support_notes'}], data=[{'kind': 'table', 'name': 'support_notes', 'access': 'read', 'where': 'zip'}])
        r = run(m, {'app/migrations/0001.sql': 'CREATE TABLE IF NOT EXISTS `support_notes` (id INT);'})
        self.assertEqual(len(bad(r)), 2)
        self.assertTrue(all('migration' in w for _i, ok, w in r if not ok and w))

    def test_a_table_a_delivered_migration_created_is_go(self):
        # comms_messages-style: created by a migration that ran at release; live keeps the table, not the file
        docs = mk({'deliveries/x.json': json.dumps({'status': 'live', 'files': {'app/migrations/0900_comms.sql': {'live': True}}}),
                   'deliveries/y.json': json.dumps({'status': 'staged', 'files': {'app/migrations/0901_not_yet.sql': {}}})})
        m = with_(path=[{'kind': 'table', 'name': 'comms_messages', 'migration': 'app/migrations/0900_comms.sql'}],
                  data=[{'kind': 'table', 'name': 'comms_messages', 'access': 'read', 'where': 'migration', 'migration': 'app/migrations/0900_comms.sql'}])
        self.assertEqual(bad(map_check.judge(m, map_check.Tree(MIRROR), REG, docs)), [])
        for mig in ('app/migrations/0901_not_yet.sql', 'app/migrations/none.sql', ''):   # not delivered, unknown, unnamed: No-go
            m2 = with_(data=[{'kind': 'table', 'name': 'comms_messages', 'access': 'read', 'where': 'migration', 'migration': mig}], path=[{'kind': 'table', 'name': 'support_tickets'}])
            self.assertEqual(len(bad(map_check.judge(m2, map_check.Tree(MIRROR), REG, docs))), 1, mig)

    def test_the_same_table_created_by_code_in_the_zip_is_go(self):
        m = with_(path=[{'kind': 'table', 'name': 'support_notes'}], data=[{'kind': 'table', 'name': 'support_notes', 'access': 'read', 'where': 'zip'}])
        self.assertEqual(bad(run(m, {'app/lib/Notes.php': "<?php const DDL='CREATE TABLE IF NOT EXISTS `support_notes` (id INT)';"})), [])

    def test_a_table_live_already_creates_is_live_code_even_when_the_zip_edits_that_file(self):
        z = {'app/lib/SupportQueue.php': LIB + '\n// edited'}
        self.assertEqual(bad(run(MAP, z)), [])
        m = with_(data=[{'kind': 'table', 'name': 'support_tickets', 'access': 'read', 'where': 'zip'}])
        self.assertEqual(len(bad(run(m, z))), 1)

    def test_reuse_must_exist_and_new_must_be_in_the_zip(self):
        self.assertEqual(len(bad(run(with_(reuse=['app/lib/SupportQueue.php:gone'])))), 1)
        self.assertEqual(len(bad(run(with_(new=[newi('app/lib/New.php:go')])))), 1)
        self.assertEqual(bad(run(with_(new=[newi('app/lib/New.php:go')]), {'app/lib/New.php': '<?php function go() {}'})), [])
        # a file new in the zip is not a reuse
        r = run(with_(reuse=['app/lib/New.php:go']), {'app/lib/New.php': '<?php function go() {}'})
        self.assertIn('new[]', [w for _i, ok, w in r if not ok][0])

    def test_done_when_needs_a_known_tool_and_every_field(self):
        d = dict(MAP['done_when'][0])
        for tool in ('live-read:nonesuch', 'tools/x-tests/none.py', 'by eye'):
            self.assertEqual(len(bad(run(with_(done_when=[dict(d, tool=tool)])))), 1, tool)
        self.assertEqual(bad(run(with_(done_when=[dict(d, tool='smoke')]))), [])
        self.assertEqual(bad(run(with_(done_when=[dict(d, tool=TEST_FILE)]))), [])
        self.assertEqual(len(bad(run(with_(done_when=[dict(d, element='')])))), 1)
        self.assertEqual(len(bad(run(with_(done_when=[dict(d, width=800)])))), 1)
        self.assertEqual(len(bad(run(with_(done_when=[])))), 1)

    def test_a_manifest_section_that_is_not_there(self):
        self.assertEqual(len(bad(run(with_(path=[{'kind': 'manifest', 'name': 'dashboard/ghost'}])))), 1)

    def test_cli_prints_go_no_go(self):
        f = os.path.join(tempfile.mkdtemp(), 'm.json'); json.dump(MAP, open(f, 'w'))
        self.assertEqual(map_check.main([f, '--mirror', MIRROR]), 0)
        json.dump(with_(reuse=['app/lib/SupportQueue.php:gone']), open(f, 'w'))
        self.assertEqual(map_check.main([f, '--mirror', MIRROR]), 1)


class Layover(unittest.TestCase):
    def test_tree_is_mirror_plus_zip_without_migrations_or_repo_folders(self):
        z = mkzip({'app/lib/New.php': '<?php', 'app/migrations/0001.sql': 'x', 'website/p.php': '<?php'})
        out = tempfile.mkdtemp(); r = layover.build(MIRROR, z, out)
        for p in ('app/lib/SupportQueue.php', 'app/lib/New.php', 'website/p.php', 'website/api/support.php'):
            self.assertTrue(os.path.isfile(os.path.join(out, p)), p)
        self.assertFalse(os.path.exists(os.path.join(out, 'app', 'migrations')))
        self.assertEqual(r['left_out'], ['app/migrations/0001.sql'])
        self.assertEqual(sorted(os.listdir(out)), ['app', 'website'])
        for d in ('handoffs', 'tools', 'design'):
            self.assertFalse(os.path.exists(os.path.join(out, d)))

    def test_a_mirror_with_a_migrations_folder_still_leaves_it_out(self):
        m = mk({'sync-app/lib/A.php': '<?php', 'sync-app/migrations/1.sql': 'x'})
        out = tempfile.mkdtemp(); layover.build(m, None, out)
        self.assertTrue(os.path.isfile(os.path.join(out, 'app/lib/A.php'))); self.assertFalse(os.path.exists(os.path.join(out, 'app/migrations')))


class RuntimeLint(unittest.TestCase):
    def lint(self, code, plan=None, path='app/lib/A.php'):
        return package_gate.runtime_reads(plan or {}, {path: code})

    def test_refused_reads_of_paths_live_does_not_keep(self):
        for code in ("$s = file_get_contents(__DIR__ . '/../migrations/1.sql');", "foreach (glob(dirname(__DIR__) . '/app/migrations/*.sql') as $f) {}",
                     "$j = file_get_contents('handoffs/x.json');", "require_once 'tools/page-audit/x.php';", "$d = is_dir('../design/mock');",
                     "const t = readFileSync('tools/a.json');"):
            r = self.lint('<?php\n' + code, path='app/lib/A.php' if 'const' not in code else 'website/a.js')
            self.assertEqual(len(r), 1, code); self.assertIn('runtime paths', r[0]); self.assertIn('line 2', r[0])

    def test_what_is_not_a_read_passes(self):
        for code in ("if (str_starts_with($p, 'app/migrations/')) return '';", "// reads app/migrations/ at release", "$u = 'https://x.test/tools/';",
                     "require __DIR__ . '/tools.php';", "$d = glob(__DIR__ . '/../ui/design/*');", "$x = ['design' => 1]; $y = file_get_contents($f);"):
            self.assertEqual(self.lint('<?php\n' + code), [], code)

    def test_the_zips_own_migration_file_and_an_ok_list(self):
        self.assertEqual(package_gate.runtime_reads({}, {'app/migrations/1.sql': "file_get_contents('app/migrations/')"}), [])
        self.assertEqual(self.lint("<?php\n$s = glob('app/migrations/*.sql');", {'runtime_paths_ok': ['app/lib/A.php']}), [])

    def test_the_door_runs_it(self):
        plan = {'scope': ['app/lib/'], 'tests': [TEST_FILE], 'evidence': 'a sentence long enough to count as evidence', 'ticket': 1}
        r = package_gate.problems(plan, ['app/lib/A.php'], 'x built on Sync: 2026-12-18 12:00 UTC', '/nowhere', {TEST_FILE}, lambda m, s: ([], True),
                                  contents={'app/lib/A.php': "<?php\n$s = glob('app/migrations/*.sql');"})
        self.assertEqual(len(r), 1); self.assertIn('runtime paths', r[0])

    def test_the_live_code_has_no_false_positive(self):
        live = '/home/user/traverse-3way-sync'
        if not os.path.isdir(live + '/sync-app'):
            self.skipTest('no live mirror here')
        c = {}
        for pre, d in (('app/', 'sync-app'), ('website/', 'sync-storage'), ('trvgo/', 'sync-trvgo')):
            for r, _, fs in os.walk(os.path.join(live, d)):
                for f in fs:
                    if f.endswith(package_gate.CODE_EXT) and '/vendor/' not in r:
                        c[pre + os.path.relpath(os.path.join(r, f), os.path.join(live, d))] = open(os.path.join(r, f), errors='replace').read()
        self.assertEqual(package_gate.runtime_reads({}, c), [])


class SendMapRule(unittest.TestCase):
    PAGE = ['app/admin/support.php', 'app/lib/X.php']

    def test_a_page_or_endpoint_change_must_name_its_map(self):
        for files in (['website/api/support.php'], ['app/admin/support.php'], ['website/p.php'], ['app/ui/x.php']):
            r = send.map_problems({}, files, None, MIRROR)
            self.assertEqual(len(r), 1, files); self.assertIn('no integration map', r[0])
        self.assertEqual(send.map_problems({}, ['app/lib/X.php', 'tools/x'], None, MIRROR), [])   # a library alone needs none

    def docs_with_handoffs(self):
        """sm-main-tests (support #392): the map fixture goes in a scratch copy of the docs tree, never this checkout's handoffs/, which a
        sparse checkout may not hold (FileNotFoundError) and which two runs at once would race on (one's cleanup removing the other's map).
        Every other top-level entry is a link to this checkout, so the rules registry and master-aos.md are read as they are."""
        d = tempfile.mkdtemp()
        self.addCleanup(__import__('shutil').rmtree, d, True)
        for e in os.listdir(ROOT):
            if e not in ('handoffs', '.git'):
                os.symlink(os.path.join(ROOT, e), os.path.join(d, e))
        os.makedirs(os.path.join(d, 'handoffs'))
        self.addCleanup(setattr, send, 'DOCS', send.DOCS)
        send.DOCS = d
        return d

    def test_a_named_map_is_checked_and_a_no_go_refuses(self):
        f = os.path.join(self.docs_with_handoffs(), 'handoffs', '999999-zz-test-map.json')
        with open(f, 'w') as o:
            json.dump(with_(reuse=['app/lib/SupportQueue.php:gone']), o)
        r = send.map_problems({'ticket': 999999, 'map': 'handoffs/999999-zz-test-map.json'}, self.PAGE, mkzip({'app/lib/X.php': '<?php'}), MIRROR)
        self.assertEqual(len(r), 1); self.assertIn('No-go', r[0]); self.assertIn('gone', r[0])
        with open(f, 'w') as o:
            json.dump(dict(MAP, placement=PLACEMENT), o)   # the rules registry (#2276) asks an admin map for its AOS §8 placement
        self.assertEqual(send.map_problems({'ticket': 999999, 'map': 'handoffs/999999-zz-test-map.json'}, self.PAGE, mkzip({'app/lib/X.php': '<?php'}), MIRROR), [])
        os.remove(f)
        self.assertIn('isn\'t a file', send.map_problems({'ticket': 999999, 'map': 'handoffs/999999-none-map.json'}, self.PAGE, None, MIRROR)[0])
        # #2624: a name outside map_check.MAP_RULE is refused (release-send would never lay it over), whatever the working tree holds
        self.assertIn(send.map_check.MAP_RULE, send.map_problems({'ticket': 999999, 'map': 'handoffs/none.json'}, self.PAGE, None, MIRROR)[0])


class Registry(unittest.TestCase):
    def test_live_read_options_match_the_workflow(self):
        yml = open(os.path.join(ROOT, '.github', 'workflows', 'live-read.yml')).read()
        opts = re.search(r'options: \[([^\]]+)\]', yml).group(1).replace(' ', '').split(',')
        self.assertEqual(sorted(opts), sorted(REG['live_read']))

    def test_live_read_support_reads_the_two_pages_and_keeps_html(self):
        js = open(os.path.join(PA, 'live-read.mjs')).read()
        self.assertIn('support:', js); self.assertIn('/admin/dashboard/support?sq_st=all', js); self.assertNotIn('/admin/backoffice/support', js)
        self.assertIn('Math.max(', js)   # the newest ticket (highest id) of the list read with every status
        self.assertIn('.html', js)


class SupportLive(unittest.TestCase):
    def test_a_delivery_going_live_with_support_files_starts_the_read(self):
        before = {'status': 'staged'}; after = {'status': 'live', 'files': {'app/admin/support-ticket-console.php': {}, 'app/lib/SupportQueue.php': {}}}
        self.assertTrue(support_live.went_live(before, after)); self.assertEqual(len(support_live.support_files(after)), 2)
        self.assertFalse(support_live.went_live(after, after))   # already live: a later edit of its record starts nothing
        self.assertEqual(support_live.support_files({'files': {'app/lib/Releases.php': {}, 'website/api/direct-upload.php': {}}}), [])
        self.assertEqual(support_live.support_files({'files': {'website/api/support.php': {}}}), ['website/api/support.php'])

    def test_the_workflow_listens_to_deliveries_and_starts_the_support_read(self):
        y = open(os.path.join(ROOT, '.github', 'workflows', 'support-live-read.yml')).read()
        self.assertIn("deliveries/*.json", y); self.assertIn('read=support', y); self.assertIn('actions: write', y)


if __name__ == '__main__':
    unittest.main()
