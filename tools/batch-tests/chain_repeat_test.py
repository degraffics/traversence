#!/usr/bin/env python3
"""#2423: one zip, broken on purpose, gives the same chain-test answer three times, whatever the network does, and asks nothing outside.

    python3 tools/batch-tests/chain_repeat_test.py [<live copy>/app]     (else $TV_APP, else $TV_MIRROR/sync-app)

The runs go one after another: they share the test database (lv_main, tools/test-db.json), and the site's own locks are the whole server's, so runs side by
side would change each other's results. 27 to 64 s each on GitHub's runners; donewhen.py gives this test 300 s (LONGER).
Each run also carries a probe in the broken zip: it asks an outside address, git's settings and the fixed copy of GitHub, so each guard is seen to hold.
"""
import json, os, re, shutil, socket, subprocess, sys, tempfile, threading, time, zipfile

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import donewhen, testdb  # noqa: E402

TEST = os.path.join(DOCS, 'tools', 'batch-tests', 'e2e_chain_test.php')
BROKEN = '[tools-only] landed on main → Confirmation and its verify call'   # a zip whose verify call never starts fails this one

# Runs inside the chain test, once it ends: what a zip's code would meet there
PROBE = r'''
register_shutdown_function(function () {
    if (!getenv('CHAIN_PROBE') || !class_exists('DocsRepo', false) || !DocsRepo::$fake) return;
    $c = curl_init('http://chain-probe.invalid/'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]); curl_exec($c);
    $raw = 'https://raw.githubusercontent.com/%s/main/decisions/index.md'; $docs = fn (string $repo) => (DocsRepo::$fake)('GET', sprintf($raw, $repo), null)[0];
    file_put_contents(getenv('CHAIN_PROBE'), json_encode(['web' => [curl_errno($c), curl_getinfo($c, CURLINFO_HTTP_CODE)],
        'git' => trim((string) shell_exec('git config --get commit.gpgsign')), 'docs' => [$docs('degraffics/traversence'), $docs('someone/else')]]));
});
'''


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
        src, n = re.subn(r'(?m)^declare\(strict_types=1\);\n', lambda m: m.group(0) + PROBE, src, count=1)
        if n != 1:
            stop('TaskCall.php no longer declares strict_types, where the probe goes in')
        with zipfile.ZipFile(os.path.join(t, 'broken.zip'), 'w') as z:
            z.writestr('app/lib/TaskCall.php', src)
        with open(os.path.join(t, 'gitconfig'), 'w') as f:   # a machine that signs every commit: git's settings here must not reach the tests started
            f.write('[commit]\n\tgpgsign = true\n[gpg]\n\tprogram = /bin/false\n')
        url, asked = listener()
        runs, probes, ok = [], [], True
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
            e.update(CHAIN_PROBE=os.path.join(t, 'probe%d' % len(runs)), GIT_CONFIG_GLOBAL=os.path.join(t, 'gitconfig'))
            at = time.time()
            p = subprocess.run(['php', TEST, os.path.join(root, 'app')], capture_output=True, text=True, env=e)
            r = donewhen.chain_read(p.returncode, p.stdout)
            if p.returncode == 3:
                stop(' '.join([r['end']] + p.stderr.split('\n')[-2:-1]))   # the database's own code, which donewhen.py reads as unrun
            runs.append(r)
            try:
                with open(e['CHAIN_PROBE']) as f:
                    probes.append(json.load(f))
            except (OSError, ValueError):
                probes.append({})
            print('run %d (%s): %d checks, %d failed, %d skipped, %.0f s%s' % (len(runs), name, len(r['seen']), len(r['failed']), len(r['skipped']), time.time() - at, '; ' + r['end'] if r['end'] else ''))

        def check(what, good, got=''):
            nonlocal ok
            ok = ok and good
            print(('PASS  ' if good else 'FAIL  ') + what + ('' if good else ': ' + str(got)[:600]))
        # no database (a closed port), and PHP's own log kept off stderr: the code is there by the chain test's doing
        p = subprocess.run(['php', '-d', 'log_errors=1', '-d', 'error_log=' + os.path.join(t, 'php.log'), TEST, os.path.join(t, '0', 'app')], capture_output=True, text=True, env=dict(donewhen.test_env(env, os.path.join(t, '0', 'app')), DB_HOST='127.0.0.1', DB_PORT='9'))
        check('with no database it says it cannot run, and the release check reads it so', p.returncode == 3 and p.stdout.startswith('cannot run: ') and bool(donewhen.cannot_run(p.stdout + p.stderr)),
              (p.returncode, p.stdout[-200:], p.stderr[-200:]))
        check('each run reaches its last line', all(r['whole'] for r in runs), [r['end'] for r in runs])
        check("the zip's own break is named", BROKEN in runs[0]['failed'], runs[0]['failed'])
        for i in (1, 2):
            check('run %d gives run 1\'s answer, check by check' % (i + 1), all(runs[i][k] == runs[0][k] for k in ('seen', 'failed', 'skipped')),
                  sorted(set(runs[i]['failed']) ^ set(runs[0]['failed'])) or sorted(set(runs[i]['seen']) ^ set(runs[0]['seen'])))
        check('nothing outside was asked, but for the probe', asked == ['GET http://chain-probe.invalid/ HTTP/1.1'], asked)
        check('a web request nobody stubbed meets a closed port', [x.get('web') for x in probes] == [[7, 0], [0, 403], [7, 0]], probes)
        check("this machine's git settings don't reach it", [x.get('git') for x in probes] == [''] * 3, probes)
        check("the fixed copy answers for this repository's main only", [x.get('docs') for x in probes] == [[200, 404]] * 3, probes)
        return 0 if ok else 1
    finally:
        shutil.rmtree(t, ignore_errors=True)


if __name__ == '__main__':
    sys.exit(main())
