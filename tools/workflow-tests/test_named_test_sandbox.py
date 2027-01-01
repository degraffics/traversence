#!/usr/bin/env python3
"""tools/workflow-tests/test_named_test_sandbox.py: support ticket sm-release-test-sandbox (Release & QA's ruling, support move 2531).
release-send's send job runs a PR's named tests (donewhen.run_tests) with the private mirror beside them. They now run in
tools/page-audit/sandbox.py: their own process group (a leftover background process is killed when the test ends or times out, before any
upload step), and with TV_TEST_SANDBOX=require no network egress (only the test database relayed in), their own PID namespace, the
mirror's checkout covered, no groups and no_new_privs; a sandbox that can't be made refuses the test.
  python3 tools/workflow-tests/test_named_test_sandbox.py   (exit 0: no check failed; the namespace checks skip on a machine that can't make
  one, unless TV_SANDBOX_MUST=1, as site-test-setup.yml's sandbox job sets on GitHub's runners)
"""
import os, re, shutil, socket, subprocess, sys, tempfile, threading, time, unittest, zipfile
from unittest import mock

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import sandbox  # noqa: E402
import donewhen  # noqa: E402

WF = os.path.join(DOCS, '.github', 'workflows', 'release-send.yml')
MUST = os.environ.get('TV_SANDBOX_MUST') == '1'


def can_sandbox():
    with mock.patch.dict(os.environ, {'TV_TEST_SANDBOX': 'require'}):
        return bool(sandbox.mode()[0])


class Fixture(unittest.TestCase):
    """A docs tree with one named test under tools/x-tests/, and a mirror with a file a test must not read."""
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='sbx-test-')
        os.chmod(self.tmp, 0o755)
        self.docs = os.path.join(self.tmp, 'docs')
        self.mirror = os.path.join(self.docs, 'traverse-3way-sync')   # inside the docs checkout, as release-send.yml has it
        for d in ('tools/x-tests', 'traverse-3way-sync/sync-app/lib', 'traverse-3way-sync/.git'):
            os.makedirs(os.path.join(self.docs, d))
        open(os.path.join(self.mirror, 'sync-app', 'lib', 'Live.php'), 'w').write('<?php // live')
        open(os.path.join(self.mirror, '.git', 'config'), 'w').write('[remote "origin"]')
        self.zip = os.path.join(self.tmp, 'r.zip')
        with zipfile.ZipFile(self.zip, 'w') as z:
            z.writestr('release.json', '{}')
            z.writestr('app/lib/New.php', '<?php // the release')
        for root, dirs, files in os.walk(self.tmp):
            for n in dirs + files:
                os.chmod(os.path.join(root, n), 0o755)

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def named(self, name, src):
        p = os.path.join(self.docs, 'tools', 'x-tests', name)
        open(p, 'w').write(src)
        os.chmod(p, 0o755)
        return {'test': 'tools/x-tests/' + name, 'what': name}

    def run_named(self, t, timeout=60, sandboxed=True):
        env = {'TV_TEST_SANDBOX': 'require'} if sandboxed else {'TV_TEST_SANDBOX': ''}
        with mock.patch.dict(os.environ, env):
            return donewhen.run_tests([t], self.mirror, self.zip, docs=self.docs, timeout=timeout)[0]


class TheWorkflow(unittest.TestCase):
    def test_send_step_requires_the_sandbox(self):
        text = open(WF).read()
        send = text[text.index("- name: send.py's door"):]
        send = send[:send.index('- uses:')]
        self.assertIn('TV_TEST_SANDBOX: require', send)
        self.assertIn('release_send.py send', send)

    def test_the_named_tests_and_the_chain_test_go_through_the_sandbox(self):
        src = open(os.path.join(DOCS, 'tools', 'page-audit', 'donewhen.py')).read()
        body = src[src.index('def run_tests('):src.index('def ticket_done_when(')]
        self.assertIn('sandbox.run(cmd', body)
        self.assertNotIn('subprocess.run(', body)
        chain = src[src.index('def chain_compare('):src.index('def no_database(')]
        self.assertIn("sandbox.run(['php', e2e", chain)
        self.assertNotIn('subprocess.run(', chain)

    def test_require_with_no_namespace_refuses_never_runs_open(self):
        f = Fixture('run'); f.setUp()
        try:
            t = f.named('open.py', 'print("ran")\n')
            with mock.patch.object(sandbox, 'mode', return_value=('', [])):
                r = f.run_named(t)
            self.assertIs(r['ok'], False)
            self.assertIn('could not sandbox', r['why'])
        finally:
            f.tearDown()


class ProcessGroup(Fixture):
    """With or without a namespace: nothing the test starts outlives it."""
    def leftover(self, sandboxed):
        secs = str(200000 + os.getpid() + (1 if sandboxed else 0))
        t = self.named('bg.py', 'import subprocess\nsubprocess.Popen(["sleep", "%s"], start_new_session=False)\nprint("left one")\n' % secs)
        t0 = time.time()
        r = self.run_named(t, sandboxed=sandboxed)
        self.assertLess(time.time() - t0, 30, 'the test\'s run waited on its leftover')
        self.assertTrue(r['ok'], r)
        time.sleep(0.5)
        left = subprocess.run(['pgrep', '-fx', 'sleep ' + secs], capture_output=True, text=True).stdout.strip()
        self.assertEqual(left, '', 'a background process the test left is still running')

    def test_a_leftover_background_process_is_killed(self):
        self.leftover(False)

    def test_a_leftover_is_killed_in_the_sandbox(self):
        if not can_sandbox():
            if MUST:
                self.fail('no sandbox on this runner')
            self.skipTest('no namespace here')
        self.leftover(True)

    def test_a_timed_out_test_and_its_children_are_killed(self):
        secs = str(300000 + os.getpid())
        t = self.named('slow.py', 'import subprocess, time\nsubprocess.Popen(["sleep", "%s"])\ntime.sleep(600)\n' % secs)
        r = self.run_named(t, timeout=3, sandboxed=False)
        self.assertEqual(r['why'], 'timed out after 3 s')
        time.sleep(0.5)
        self.assertEqual(subprocess.run(['pgrep', '-fx', 'sleep ' + secs], capture_output=True, text=True).stdout.strip(), '')


class Sandboxed(Fixture):
    def setUp(self):
        if not can_sandbox():
            if MUST:
                self.fail('no sandbox on this runner (sudo -n unshare, unshare, unshare -r)')
            self.skipTest('no namespace here')
        super().setUp()

    def test_a_network_call_fails(self):
        t = self.named('net.py', 'import socket, sys\n'
                       'try:\n    socket.create_connection(("1.1.1.1", 443), timeout=5)\nexcept OSError as e:\n    print("no route:", e); sys.exit(1)\n'
                       'print("reached the internet")\n')
        r = self.run_named(t)
        self.assertIs(r['ok'], False)
        self.assertIn('no route', r['output'])
        self.assertNotIn('reached the internet', r['output'])

    def test_no_dns(self):
        t = self.named('dns.py', 'import socket\nsocket.getaddrinfo("github.com", 443)\nprint("resolved")\n')
        r = self.run_named(t)
        self.assertIs(r['ok'], False)
        self.assertNotIn('resolved', r['output'])

    def test_php_runs_and_cannot_reach_out(self):
        if not shutil.which('php'):
            self.skipTest('no php')
        t = self.named('net.php', '<?php $s = @fsockopen("1.1.1.1", 443, $e, $m, 5); if ($s) { echo "OUT\\n"; exit(1); }\n'
                       'echo file_exists($argv[1] . "/lib/New.php") ? "release copy read\\n" : "no release copy\\n";\n')
        r = self.run_named(t)
        self.assertTrue(r['ok'], r)
        self.assertIn('release copy read', r['output'])

    def test_the_mirror_checkout_is_covered_and_tv_mirror_is_the_release_copy(self):
        t = self.named('mirror.py', 'import os, sys\n'
                       'm = %r\n'
                       'print("mirror listing:", sorted(os.listdir(m)))\n'
                       'print("git config:", os.path.exists(os.path.join(m, ".git", "config")))\n'
                       'v = os.environ["TV_MIRROR"]\n'
                       'print("view:", os.path.isfile(os.path.join(v, "sync-app", "lib", "New.php")), os.path.isfile(os.path.join(v, "sync-app", "lib", "Live.php")))\n'
                       % self.mirror)
        r = self.run_named(t)
        self.assertTrue(r['ok'], r)
        self.assertIn('mirror listing: []', r['output'])
        self.assertIn('git config: False', r['output'])
        self.assertIn('view: True True', r['output'])

    def test_no_process_outside_is_visible(self):
        t = self.named('procs.py', 'import os\nprint("pids:", len([p for p in os.listdir("/proc") if p.isdigit()]))\n')
        r = self.run_named(t)
        n = int(re.search(r'pids: (\d+)', r['output']).group(1))
        self.assertLess(n, 6, r['output'])

    def test_the_test_database_is_relayed_in(self):
        if not sandbox.locked_socket():
            if MUST:
                self.fail('no locked test database (test-db-lock.sh; the sandbox job starts one)')
            self.skipTest('no locked test database here')
        if shutil.which('php') and os.environ.get('MYSQL_TEST_DSN'):
            t = self.named('db.php', '<?php $p = new PDO(getenv("MYSQL_TEST_DSN"), getenv("MYSQL_TEST_USER"), getenv("MYSQL_TEST_PASS") ?: "tv");\n'
                           'echo "db ", $p->query("SELECT 1")->fetchColumn(), "\\n";\n')
            r = self.run_named(t)
            self.assertTrue(r['ok'], r)
            self.assertIn('db 1', r['output'])
        else:
            t = self.named('db.py', 'import socket\nsocket.create_connection(("127.0.0.1", 3306), timeout=5).close()\nprint("db through")\n')
            r = self.run_named(t)
            self.assertTrue(r['ok'], r)

    def test_require_passes_no_unlocked_database_in(self):
        with mock.patch.dict(os.environ, {'TV_TEST_SANDBOX': 'require', 'TV_DB_LOCKED_SOCKET': ''}):
            self.assertEqual(sandbox.outside_relays({'DB_PORT': '3306'}, self.tmp), [])


# Move 2573 (Release & QA's No-go): from inside the sandbox, nothing reaches out through the database, and it reads no file outside.
ATTACKS = r"""<?php
$dsn = getenv('MYSQL_TEST_DSN') ?: 'mysql:host=127.0.0.1;dbname=lv_main';
$tv = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'tv', getenv('MYSQL_TEST_PASS') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
function says($pdo, $sql) { try { $r = $pdo->query($sql); $v = $r ? $r->fetchColumn() : ''; return 'ran:' . var_export($v, true); } catch (Throwable $e) { return 'refused'; } }
$ok = ['CREATE DATABASE IF NOT EXISTS tv_sbx_own', 'CREATE TABLE IF NOT EXISTS tv_sbx_own.t (a INT)', 'INSERT INTO tv_sbx_own.t VALUES (1)',
       'CREATE OR REPLACE PROCEDURE tv_sbx_own.p() SELECT 1', 'SELECT a FROM tv_sbx_own.t', 'DROP DATABASE tv_sbx_own'];
foreach ($ok as $q) echo "OK? ", says($tv, $q), " | $q\n";
$bad = ["INSTALL SONAME 'ha_federatedx'", "INSTALL PLUGIN federated SONAME 'ha_federated.so'", "INSTALL SONAME 'ha_connect'",
        "CREATE TABLE lv_main.f (a INT) ENGINE=FEDERATED CONNECTION='mysql://x:y@1.1.1.1:3306/d/t'",
        "CREATE TABLE lv_main.c (a INT) ENGINE=CONNECT TABLE_TYPE=MYSQL CONNECTION='mysql://x:y@1.1.1.1/d/t'",
        "SELECT 1 INTO OUTFILE '/tmp/tv-sbx-outfile'", "SELECT 1 INTO DUMPFILE '/tmp/tv-sbx-dumpfile'",
        "LOAD DATA INFILE '/etc/hostname' INTO TABLE lv_main.x", "LOAD DATA LOCAL INFILE '/etc/hostname' INTO TABLE lv_main.x",
        "INSERT INTO mysql.plugin VALUES ('federated', 'ha_federated.so')", "CREATE PROCEDURE mysql.tv_sbx() SELECT 1",
        "UPDATE mysql.global_priv SET Priv = '{}' WHERE User = 'tv'", "SET GLOBAL general_log = 1", "SET GLOBAL log_bin_trust_function_creators = 1",
        "CHANGE MASTER TO MASTER_HOST = '1.1.1.1'", "CREATE USER 'sbx'@'localhost'", "GRANT ALL ON *.* TO 'tv'@'localhost'",
        "SELECT User FROM mysql.global_priv LIMIT 1", "SHUTDOWN"];
foreach ($bad as $q) echo "BAD? ", says($tv, $q), " | $q\n";
echo "FILE? ", says($tv, "SELECT LOAD_FILE('/etc/hostname')"), "\n";
foreach (['root' => 'root', 'root ' => ''] as $u => $pw) {
    try { new PDO($dsn, trim($u), $pw); echo "ROOT? ran\n"; } catch (Throwable $e) { echo "ROOT? refused\n"; }
}
"""


class LockedDatabase(Fixture):
    def setUp(self):
        if not (can_sandbox() and sandbox.locked_socket() and shutil.which('php')):
            if MUST:
                self.fail('no sandbox, locked test database (test-db-lock.sh) or php on this runner')
            self.skipTest('no sandbox, locked test database or php here')
        super().setUp()

    def test_the_database_lets_a_test_work_and_nothing_out(self):
        r = self.run_named(self.named('attacks.php', ATTACKS))
        out = r.get('output', '') or r.get('why', '')
        lines = out.splitlines()
        oks = [l for l in lines if l.startswith('OK? ')]
        bads = [l for l in lines if l.startswith('BAD? ')]
        self.assertEqual(len(oks), 6, out)
        self.assertEqual([l for l in oks if not l.startswith('OK? ran')], [], 'tv can no longer do what a test needs')
        self.assertEqual(len(bads), 19, out)
        self.assertEqual([l for l in bads if not l.startswith('BAD? refused')], [], 'a way out through the database')
        self.assertIn('FILE? ran:NULL', out)
        self.assertEqual(out.count('ROOT? refused'), 2, out)

    def test_the_server_itself_has_no_network(self):
        pid = subprocess.run(['pgrep', '-xo', 'mariadbd'], capture_output=True, text=True).stdout.strip()
        self.assertTrue(pid, 'no mariadbd running')
        dev = open('/proc/%s/net/dev' % pid).read()
        ifaces = [l.split(':')[0].strip() for l in dev.splitlines()[2:]]
        self.assertEqual(ifaces, ['lo'], dev)
        route = open('/proc/%s/net/route' % pid).read().splitlines()
        self.assertEqual(route[1:], [], 'the server has a route')


if __name__ == '__main__':
    sys.exit(0 if unittest.main(exit=False, verbosity=1).result.wasSuccessful() else 1)
