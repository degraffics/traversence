#!/usr/bin/env python3
"""tools/release-tests/map-register-test.py — #2372 move 23389's Done-when: a table older than the migration log (qr_issued, GO Codes) is
in live's database because live's app/lib/staging-tables.php classes it (decisions/0165 §3), so map_check passes it as a path step and as
data with where "live-db"; a table that is neither created nor registered is still refused, and only live's register counts (not the zip's).
  python3 tools/release-tests/map-register-test.py   (exit 0: no check failed)
"""
import io, json, os, shutil, sys, tempfile, unittest, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import map_check  # noqa: E402

REG = """<?php
final class StagingTables
{
    public const CLASSES = ['records' => ['Records', 'x']];
    public const RECORDS = ['entities', 'listing_access' /* 'not_a_table' in a comment */];
    public const FOLLOWS = ['zip_coordinates',
        'admin_edit_log', 'qr_issued', 'short_scans'];
    public const FOLLOWS_LIKE = ['/_cache$/'];
    public const NEVER = ['auth_throttle'];
    public const KINDS = ['guide' => 'resource_guides'];
}
"""


class Register(unittest.TestCase):
    def setUp(self):
        self.mirror = tempfile.mkdtemp()
        os.makedirs(os.path.join(self.mirror, 'sync-app', 'lib'))
        with open(os.path.join(self.mirror, 'sync-app', 'lib', 'staging-tables.php'), 'w') as f:
            f.write(REG)

    def tearDown(self):
        shutil.rmtree(self.mirror)

    def judge(self, m, zpath=None):
        m = dict({'path': [], 'data': [], 'reuse': [], 'new': [], 'done_when': []}, **m)
        return {i: (ok, w) for i, ok, w in map_check.judge(m, map_check.Tree(self.mirror, zpath), {}, DOCS)}

    def test_registered_path_step_passes(self):
        ok, why = self.judge({'path': [{'kind': 'table', 'name': 'qr_issued'}]})['path table qr_issued']
        self.assertTrue(ok, why)
        self.assertIn('staging-tables.php', why)

    def test_registered_data_live_db_passes(self):
        r = self.judge({'data': [{'kind': 'table', 'name': 'qr_issued', 'access': 'read', 'where': 'live-db'}]})
        ok, why = r['data table qr_issued read']
        self.assertTrue(ok, why)

    def test_registered_data_must_say_live_db(self):
        ok, why = self.judge({'data': [{'kind': 'table', 'name': 'qr_issued', 'access': 'read', 'where': 'live-code'}]})['data table qr_issued read']
        self.assertFalse(ok)
        self.assertIn('live-db', why)

    def test_unregistered_uncreated_refused(self):
        r = self.judge({'path': [{'kind': 'table', 'name': 'made_up_table'}],
                        'data': [{'kind': 'table', 'name': 'made_up_table', 'access': 'read', 'where': 'live-db'},
                                 {'kind': 'table', 'name': 'other_made_up', 'access': 'read', 'where': 'live-code'}]})
        for k in ('path table made_up_table', 'data table made_up_table read', 'data table other_made_up read'):
            self.assertFalse(r[k][0], k)

    def test_only_class_lists_count(self):
        r = self.judge({'path': [{'kind': 'table', 'name': n} for n in ('not_a_table', 'resource_guides', 'page_cache', 'auth_throttle')]})
        self.assertFalse(r['path table not_a_table'][0])       # a comment names no table
        self.assertFalse(r['path table resource_guides'][0])   # KINDS is a lookup, not a class
        self.assertFalse(r['path table page_cache'][0])        # a FOLLOWS_LIKE pattern names no table
        self.assertTrue(r['path table auth_throttle'][0])

    def test_zip_register_does_not_count(self):
        z = os.path.join(self.mirror, 'r.zip')
        with zipfile.ZipFile(z, 'w') as f:
            f.writestr('app/lib/staging-tables.php', REG.replace("'auth_throttle'", "'auth_throttle', 'zip_only_table'"))
        self.assertFalse(self.judge({'path': [{'kind': 'table', 'name': 'zip_only_table'}]}, z)['path table zip_only_table'][0])

    def test_real_mirror_if_present(self):
        live = os.environ.get('TV_MIRROR', '/home/user/traverse-3way-sync')
        if not os.path.isfile(os.path.join(live, 'sync-app', 'lib', 'staging-tables.php')):
            self.skipTest('no live mirror checkout')
        t = map_check.Tree(live)
        self.assertTrue(map_check.registered(t, 'qr_issued'))
        self.assertFalse(map_check.registered(t, 'made_up_table'))


if __name__ == '__main__':
    sys.exit(0 if unittest.main(exit=False, verbosity=1).result.wasSuccessful() else 1)
