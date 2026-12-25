#!/usr/bin/env python3
"""#2423: one zip, broken on purpose, gives the same chain-test answer three times, whatever the network does, and asks nothing outside.

    python3 tools/batch-tests/chain_repeat_test.py [<live copy>/app]     (else $TV_APP, else $TV_MIRROR/sync-app)

The runs go one after another: they share the test database (lv_main, tools/test-db.json). About 25 s each; donewhen.py stops a named test at 120 s.
"""
import os, re, shutil, socket, subprocess, sys, tempfile, threading, time, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import donewhen, testdb  # noqa: E402

TEST = os.path.join(DOCS, 'tools', 'batch-tests', 'e2e_chain_test.php')
BROKEN = '[tools-only] landed on main → Confirmation and its verify call'   # a zip whose verify call never starts fails this one


def stop(why):
    print('could not run: ' + why)
    sys.exit(1)


def listener():
    """A port on this machine that answers no request and keeps the first line of each."""
    asked, s = [], socket.create_server(('127.0.0.1', 0))

    def serve():
        while True:
            try:
                c, _ = s.accept()
            except OSError:
                return
            with c:
                c.settimeout(5)
                try:
                    asked.append(c.recv(300).decode('latin1').split('\r\n')[0])
                    c.sendall(b'HTTP/1.1 403 Forbidden\r\nContent-Length: 0\r\n\r\n')
                except OSError:
                    asked.append('(a connection)')
    threading.Thread(target=serve, daemon=True).start()
    return 'http://127.0.0.1:%d' % s.getsockname()[1], asked


def main():
    app = next((p for p in (sys.argv[1] if len(sys.argv) > 1 else '', os.environ.get('TV_APP', ''), os.path.join(os.environ.get('TV_MIRROR') or '/nowhere', 'sync-app'))
                if p and os.path.isfile(os.path.join(p, 'lib', 'TaskCall.php'))), None)
    if not app:
        stop('no copy of the live app (TV_APP or TV_MIRROR)')
    env = testdb.fill(os.environ)
    if donewhen.no_database(env):
        stop(donewhen.no_database(env))
    t = tempfile.mkdtemp(prefix='chain-repeat-')
    try:
        with open(os.path.join(app, 'lib', 'TaskCall.php'), encoding='utf-8') as f:
            src = f.read()
        src, n = re.subn(r"(public static function start\(PDO \$pdo, int \$id, string \$kind[^\n]*\n    \{\n)", r"\1        if ($kind === 'verify') return 'broken on purpose';\n", src)
        if n != 1:
            stop('TaskCall::start is no longer written as this test breaks it')
        with zipfile.ZipFile(os.path.join(t, 'broken.zip'), 'w') as z:
            z.writestr('app/lib/TaskCall.php', src)
        url, asked = listener()
        runs, ok = [], True
        for name, proxy in (('the network as it is', None), ('a listener for anything outside', url), ('a closed port', 'http://127.0.0.1:9')):
            root = os.path.join(t, str(len(runs)))
            for d in ('lib', 'admin'):   # what donewhen.py chain_compare() lays out
                shutil.copytree(os.path.join(app, d), os.path.join(root, 'app', d))
            with zipfile.ZipFile(os.path.join(t, 'broken.zip')) as z:
                z.extractall(root)
            e = donewhen.test_env(env, os.path.join(root, 'app'))
            e.pop('TV_OUTSIDE_PROXY', None)
            if proxy:
                e['TV_OUTSIDE_PROXY'] = proxy
            at = time.time()
            p = subprocess.run(['php', TEST, os.path.join(root, 'app')], capture_output=True, text=True, env=e)
            r = donewhen.chain_read(p.returncode, p.stdout)
            if p.returncode == 3:
                stop(r['end'])
            runs.append(r)
            print('run %d (%s): %d checks, %d failed, %d skipped, %.0f s%s' % (len(runs), name, len(r['seen']), len(r['failed']), len(r['skipped']), time.time() - at, '; ' + r['end'] if r['end'] else ''))

        def check(what, good, got=''):
            nonlocal ok
            ok = ok and good
            print(('PASS  ' if good else 'FAIL  ') + what + ('' if good else ': ' + str(got)[:600]))
        check('each run reaches its last line', all(r['whole'] for r in runs), [r['end'] for r in runs])
        check("the zip's own break is named", BROKEN in runs[0]['failed'], runs[0]['failed'])
        for i in (1, 2):
            check('run %d gives run 1\'s answer, check by check' % (i + 1), all(runs[i][k] == runs[0][k] for k in ('seen', 'failed', 'skipped')),
                  sorted(set(runs[i]['failed']) ^ set(runs[0]['failed'])) or sorted(set(runs[i]['seen']) ^ set(runs[0]['seen'])))
        check('nothing outside was asked', not asked, asked)
        return 0 if ok else 1
    finally:
        shutil.rmtree(t, ignore_errors=True)


if __name__ == '__main__':
    sys.exit(main())
