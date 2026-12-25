#!/usr/bin/env python3
"""tools/workflow-tests/test_db_config_test.py — #2383 Done-when 2: send.py and the tests take the test database from a repo config file,
not an env prefix, so the plain command matches its allow rule.
  python3 tools/workflow-tests/test_db_config_test.py   (exit 0: no check failed; the PHP check runs where php is installed)
"""
import json, os, shutil, subprocess, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import testdb  # noqa: E402
import donewhen  # noqa: E402

DB_VARS = [k for k in json.load(open(os.path.join(DOCS, 'tools', 'test-db.json'))) if not k.startswith('_')]


def docs_with(local=None, committed=None):
    d = tempfile.mkdtemp(); os.makedirs(os.path.join(d, 'tools'))
    shutil.copyfile(os.path.join(DOCS, 'tools', 'test-db.json'), os.path.join(d, 'tools', 'test-db.json'))
    if committed is not None:
        json.dump(committed, open(os.path.join(d, 'tools', 'test-db.json'), 'w'))
    if local is not None:
        json.dump(local, open(os.path.join(d, 'tools', 'test-db.local.json'), 'w'))
    return d


def clean_env():
    return {k: v for k, v in os.environ.items() if k not in DB_VARS}


class Config(unittest.TestCase):
    def test_the_committed_file_is_the_site_test_setups_database(self):
        v = testdb.load()
        self.assertEqual((v['MYSQL_TEST_DSN'], v['MYSQL_TEST_USER'], v['DB_HOST'], v['DB_DATABASE']), ('mysql:host=127.0.0.1;dbname=lv_main', 'tv', '127.0.0.1', 'lv_main'))
        act = open(os.path.join(DOCS, '.github', 'actions', 'site-test-setup', 'action.yml')).read()
        if 'tools/page-audit/test-db-start.sh' in act:   # #2403: the setup's database start is its script
            act = open(os.path.join(DOCS, 'tools', 'page-audit', 'test-db-start.sh')).read()
        for k in DB_VARS:
            self.assertIn('echo "%s=%s"' % (k, v[k]), act, k)

    def test_env_over_local_over_committed_a_group_at_a_time(self):
        d = docs_with(local={'MYSQL_TEST_DSN': 'mysql:unix_socket=/tmp/m.sock;dbname=t', 'MYSQL_TEST_USER': 'root', 'MYSQL_TEST_PASS': ''})
        e = testdb.fill(clean_env(), d)
        self.assertEqual((e['MYSQL_TEST_DSN'], e['MYSQL_TEST_USER'], e['DB_HOST']), ('mysql:unix_socket=/tmp/m.sock;dbname=t', 'root', '127.0.0.1'))
        e = testdb.fill(dict(clean_env(), MYSQL_TEST_DSN='mysql:unix_socket=/s;dbname=x'), docs_with())
        self.assertEqual(e['MYSQL_TEST_DSN'], 'mysql:unix_socket=/s;dbname=x')
        self.assertNotIn('MYSQL_TEST_USER', e)   # the session's own DSN is never paired with the file's user
        self.assertEqual(e['DB_USERNAME'], 'tv')   # another group still filled

    def test_a_host_that_isnt_loopback_is_refused(self):
        for bad in ({'DB_HOST': 'db.traversence.com'}, {'MYSQL_TEST_DSN': 'mysql:host=10.0.0.5;dbname=lv'}, {'BENCH_DB_HOST': 'example.com'}):
            with self.assertRaises(ValueError):
                testdb.load(docs_with(local=bad))

    def test_donewhens_named_tests_get_the_database_with_the_env_empty(self):
        env = donewhen.test_env(testdb.fill(clean_env()), '/x/app')
        for k in DB_VARS:
            self.assertIn(k, env, k)
        src = open(os.path.join(DOCS, 'tools', 'page-audit', 'donewhen.py')).read()
        self.assertIn('test_env(testdb.fill(os.environ)', src)
        self.assertIn('env = testdb.fill(os.environ)', src)   # the chain test's, send.py's pipeline_check (#2397 moved it here)

    def test_the_plain_command_needs_no_env_prefix_rule(self):
        s = json.load(open(os.path.join(DOCS, '.claude', 'settings.json')))['permissions']['allow']
        self.assertFalse([r for r in s if '_DSN=' in r or 'DB_HOST=' in r])

    def test_every_support_test_reads_the_config_before_its_dsn(self):
        d = os.path.join(DOCS, 'tools', 'support-step5-tests')
        for f in sorted(os.listdir(d)):
            if not f.endswith('.php'):
                continue
            s = open(os.path.join(d, f)).read()
            if "getenv('MYSQL_TEST_DSN')" in s:
                self.assertIn("require_once __DIR__ . '/../test-db.php';", s, f)
                self.assertLess(s.index('test-db.php'), s.index("getenv('MYSQL_TEST_DSN')"), f)

    @unittest.skipUnless(shutil.which('php'), 'php not installed here')
    def test_the_php_helper_fills_the_dsn_and_refuses_a_live_host(self):
        code = "require '%s'; echo getenv('MYSQL_TEST_DSN'), '|', getenv('MYSQL_TEST_USER');" % os.path.join(DOCS, 'tools', 'test-db.php')
        p = subprocess.run(['php', '-r', code], capture_output=True, text=True, env=clean_env())
        self.assertEqual(p.stdout, 'mysql:host=127.0.0.1;dbname=lv_main|tv')
        p = subprocess.run(['php', '-r', code], capture_output=True, text=True, env=dict(clean_env(), MYSQL_TEST_DSN='mysql:unix_socket=/s;dbname=x'))
        self.assertEqual(p.stdout, 'mysql:unix_socket=/s;dbname=x|')
        d = docs_with(local={'DB_HOST': 'db.example.com'})
        shutil.copyfile(os.path.join(DOCS, 'tools', 'test-db.php'), os.path.join(d, 'tools', 'test-db.php'))
        p = subprocess.run(['php', '-r', "require '%s/tools/test-db.php';" % d], capture_output=True, text=True, env=clean_env())
        self.assertEqual(p.returncode, 2); self.assertIn('not loopback', p.stderr)


if __name__ == '__main__':
    unittest.main()
