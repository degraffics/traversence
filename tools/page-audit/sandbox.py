#!/usr/bin/env python3
"""tools/page-audit/sandbox.py: a named test, run where it can't reach out (support ticket sm-release-test-sandbox, Release & QA's ruling,
support move 2531). release-send's send job runs a PR's named tests (donewhen.run_tests) beside the private mirror; before this a test had the
runner's open network, so it could read the mirror and send it out, and a background process it started outlived its step.

run(cmd, cwd, env, timeout) runs one test and returns a subprocess.CompletedProcess (or raises subprocess.TimeoutExpired):
  - always: in a process group of its own, its output to files (never a pipe a leftover holds open), and the whole group killed once
    the test ends or times out, so nothing it started outlives it;
  - with TV_TEST_SANDBOX=auto|require (release-send.yml sets require): also in its own network, PID and mount namespaces (unshare, through
    passwordless sudo on a GitHub runner, as root, or in a user namespace, whichever the machine allows), where
      * the network is a loopback only: no route out, no DNS; the test database alone is passed through (a relay from 127.0.0.1:<port>
        inside to the same port outside, for the loopback ports the test's environment names), so PHP's and Python's MariaDB tests run;
      * the PID namespace ends with the test: the kernel kills every process left in it, and /proc shows no process outside it (no other
        process's environment to read);
      * the live mirror's checkout and the setup's copy of it (SITE_ROOT) are covered by an empty folder: the test reads the release's copy
        it is given (argv[1], TV_APP), and TV_MIRROR names a mirror-shaped view of that same copy;
      * the test runs as the calling user, with no supplementary groups (no docker socket), and no_new_privs set (no sudo back out).
    'require' refuses to run a test when no namespace can be made (SandboxUnavailable): a guard rail fails closed.
  python3 tools/page-audit/sandbox.py --check   # on this machine: the mode, no route out, the database through, a leftover killed
"""
import ctypes, json, os, re, shutil, signal, socket, subprocess, sys, tempfile, threading, time

SELF = os.path.abspath(__file__)
NS = ['--net', '--pid', '--fork', '--kill-child', '--mount-proc']
TIMED_OUT = 124
GRACE = 30   # seconds the outer wait gives beyond the test's own limit (the namespace's init enforces the limit itself)


class SandboxUnavailable(RuntimeError):
    pass


def wanted():
    """'' (a process group only), 'auto' or 'require', from TV_TEST_SANDBOX."""
    v = (os.environ.get('TV_TEST_SANDBOX') or '').strip().lower()
    return v if v in ('auto', 'require') else ''


_MODE = {}


def mode():
    """How this machine makes the namespaces: ('root'|'sudo'|'userns', prefix) or ('', []) when it can't. Probed once, for real."""
    if 'm' in _MODE:
        return _MODE['m']
    unshare = shutil.which('unshare')
    tries = []
    if unshare:
        if os.geteuid() == 0:
            tries.append(('root', [unshare] + NS))
        elif shutil.which('sudo'):
            tries.append(('sudo', ['sudo', '-n', unshare] + NS))
        tries.append(('userns', [unshare, '--map-root-user'] + NS))
    got = ('', [])
    for name, prefix in tries:
        try:
            p = subprocess.run(prefix + [sys.executable, '-I', SELF, '--probe'], capture_output=True, text=True, timeout=30, stdin=subprocess.DEVNULL)
        except Exception:
            continue
        if p.returncode == 0 and p.stdout.strip() == 'sandboxed':
            got = (name, prefix)
            break
    _MODE['m'] = got
    return got


# ---- the database relay -------------------------------------------------------------------------------------------------------------

def _pump(a, b):
    try:
        while True:
            d = a.recv(65536)
            if not d:
                break
            b.sendall(d)
    except OSError:
        pass
    for s in (a, b):
        try:
            s.shutdown(socket.SHUT_RDWR)
        except OSError:
            pass


def _serve(listener, connect):
    while True:
        try:
            c, _ = listener.accept()
        except OSError:
            return
        try:
            u = connect()
        except OSError:
            c.close(); continue
        for x, y in ((c, u), (u, c)):
            threading.Thread(target=_pump, args=(x, y), daemon=True).start()


def db_ports(env):
    """The loopback TCP ports the test's environment names for its database (DB_PORT, BENCH_DB_PORT, a DSN's port=…), and 3306."""
    ports = {3306}
    for k, v in env.items():
        v = str(v)
        if re.search(r'(^|_)PORT$', k) and v.isdigit():
            ports.add(int(v))
        for m in re.finditer(r'port=(\d+)', v) if k.endswith('DSN') else ():
            ports.add(int(m.group(1)))
    return sorted(p for p in ports if 0 < p < 65536)


def _tcp(port):
    return socket.create_connection(('127.0.0.1', port), timeout=10)


def locked_socket():
    """The locked test database's socket (tools/page-audit/test-db-lock.sh): TV_DB_LOCKED_SOCKET, '' when none is up."""
    p = os.environ.get('TV_DB_LOCKED_SOCKET', '')
    try:
        import stat
        return p if p and stat.S_ISSOCK(os.stat(p).st_mode) else ''
    except OSError:
        return ''


def _unix(path):
    u = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
    u.settimeout(10)
    u.connect(path)
    u.settimeout(None)
    return u


def outside_relays(env, folder):
    """Outside the namespace: a unix socket per database port, each relayed to the test database. [(port, path)]
    Move 2573 (Release & QA): a server that runs with the runner's network can be made to connect out (a FEDERATED table, replication),
    so under 'require' only the locked database is passed in (test-db-lock.sh: its own network namespace with no interface up,
    --skip-networking, an empty plugin_dir and secure_file_priv, root by the OS's root only, tv with no global privilege); with none up,
    no database at all. This relay connects as the calling user, never as root, so the socket's root (unix_socket) is never reached."""
    locked = locked_socket()
    if wanted() == 'require' and not locked:
        return []
    out = []
    for port in db_ports(env):
        if locked:
            target = lambda: _unix(locked)
        else:
            try:
                _tcp(port).close()
            except OSError:
                continue
            target = lambda p=port: _tcp(p)
        path = os.path.join(folder, 'db-%d.sock' % port)
        s = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
        s.bind(path)
        s.listen(64)
        threading.Thread(target=_serve, args=(s, target), daemon=True).start()
        out.append((port, path))
    return out


def db_relay(port, path):
    """test-db-lock.sh's relay for the job's own steps (send.py's checks): 127.0.0.1:<port> on the runner to the locked socket."""
    s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    s.bind(('127.0.0.1', port))
    s.listen(64)
    _serve(s, lambda: _unix(path))


def _inside_relays(relays):
    """Inside: 127.0.0.1:<port> in the namespace, each relayed to its unix socket outside (a path, which no network namespace owns)."""
    for port, path in relays:
        s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        s.bind(('127.0.0.1', port))
        s.listen(64)

        def unix(path=path):
            u = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
            u.connect(path)
            return u
        threading.Thread(target=_serve, args=(s, unix), daemon=True).start()


# ---- inside the namespaces (pid 1) ------------------------------------------------------------------------------------------------

def _lo_up():
    """The namespace's loopback up (it starts down): SIOCGIFFLAGS / SIOCSIFFLAGS, IFF_UP, with no iproute2 needed."""
    import fcntl, struct
    s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    try:
        ifr = struct.pack('16sH14x', b'lo', 0)
        flags = struct.unpack('16sH14x', fcntl.ioctl(s, 0x8913, ifr))[1]
        fcntl.ioctl(s, 0x8914, struct.pack('16sH14x', b'lo', flags | 1))
    finally:
        s.close()


def _hide(paths):
    for p in paths:
        if os.path.isdir(p):
            subprocess.run(['mount', '-t', 'tmpfs', '-o', 'size=4k,mode=0755', 'tv-hidden', p], check=True,
                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def _no_route():
    """True when nothing outside answers: no address but loopback to go from."""
    for host in ('1.1.1.1', '8.8.8.8'):
        s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        s.settimeout(3)
        try:
            s.connect((host, 443))
            return False
        except OSError:
            pass
        finally:
            s.close()
    return True


def _drop(uid, gid):
    def pre():
        os.setpgid(0, 0)
        if uid is not None:
            os.setgroups([])
            os.setgid(gid)
            os.setuid(uid)
        ctypes.CDLL(None, use_errno=True).prctl(38, 1, 0, 0, 0)   # PR_SET_NO_NEW_PRIVS: sudo and setuid files give nothing back
    return pre


def _init(spec_path):
    with open(spec_path) as f:
        spec = json.load(f)
    os.remove(spec_path)
    _lo_up()
    _hide(spec.get('hide') or [])
    _inside_relays(spec.get('relays') or [])
    if not _no_route():
        print('sandbox: a route out answered inside the namespace', file=sys.stderr)
        os._exit(125)
    p = subprocess.Popen(spec['cmd'], cwd=spec['cwd'], env=spec['env'], stdin=subprocess.DEVNULL, preexec_fn=_drop(spec.get('uid'), spec.get('gid')))
    try:
        rc = p.wait(timeout=spec['timeout'])
    except subprocess.TimeoutExpired:
        try:
            os.killpg(p.pid, signal.SIGKILL)
        except OSError:
            pass
        with open(spec['status'], 'w') as f:
            f.write('timeout')
        rc = TIMED_OUT
    sys.stdout.flush(); sys.stderr.flush()
    os._exit(rc if rc >= 0 else 128 - rc)   # pid 1 leaves: the kernel kills whatever the test left in its namespace


# ---- outside ------------------------------------------------------------------------------------------------------------------------

def _kill_group(pid):
    try:
        os.killpg(pid, signal.SIGKILL)
    except OSError:
        pass


def run(cmd, cwd, env, timeout, hide=(), keep=()):
    """One test (see the module's note): CompletedProcess(cmd, rc, stdout, stderr), or subprocess.TimeoutExpired. `hide` are folders
    covered inside the namespace (never one holding cwd or a folder in `keep`)."""
    want = wanted()
    name, prefix = mode() if want else ('', [])
    if want == 'require' and not name:
        raise SandboxUnavailable('no network, PID and mount namespace could be made here (unshare, sudo -n unshare, unshare -r)')
    tmp = tempfile.mkdtemp(prefix='tv-sandbox-')
    out_p, err_p = os.path.join(tmp, 'out'), os.path.join(tmp, 'err')
    timed_out = False
    try:
        with open(out_p, 'wb') as out, open(err_p, 'wb') as err:
            if name:
                os.chmod(tmp, 0o711)
                holds = [os.path.abspath(cwd)] + [os.path.abspath(k) for k in keep]
                locked = locked_socket()   # the test reaches the database through the relay only, never its socket's folder
                covered = [os.path.abspath(h) for h in list(hide) + ([os.path.dirname(locked)] if locked else []) if h and os.path.isdir(h)]
                covered = [h for h in dict.fromkeys(covered) if not any(x == h or x.startswith(h.rstrip('/') + '/') for x in holds)]
                spec = {'cmd': list(cmd), 'cwd': cwd, 'env': dict(env), 'timeout': timeout, 'hide': covered,
                        'relays': outside_relays(env, tmp), 'status': os.path.join(tmp, 'status'),
                        'uid': os.getuid() if name == 'sudo' else None, 'gid': os.getgid() if name == 'sudo' else None}
                sp = os.path.join(tmp, 'spec.json')
                fd = os.open(sp, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
                with os.fdopen(fd, 'w') as f:
                    json.dump(spec, f)
                full = prefix + [sys.executable, '-I', SELF, '--init', sp]
                limit = timeout + GRACE
            else:
                full, limit = list(cmd), timeout
            p = subprocess.Popen(full, cwd=cwd, env=env if not name else {'PATH': os.environ.get('PATH', '/usr/bin:/bin')}, stdin=subprocess.DEVNULL, stdout=out, stderr=err,
                                 start_new_session=True)
            try:
                rc = p.wait(timeout=limit)
            except subprocess.TimeoutExpired:
                timed_out = True
                _kill_group(p.pid)
                try:
                    p.wait(timeout=10)
                except subprocess.TimeoutExpired:
                    pass
                rc = TIMED_OUT
            _kill_group(p.pid)   # finished or not: whatever it left in its group goes now, before any upload step
        if name and os.path.exists(os.path.join(tmp, 'status')):
            timed_out = True
        def read(q):
            with open(q, 'rb') as f:
                return f.read().decode('utf-8', 'replace')
        if timed_out:
            raise subprocess.TimeoutExpired(cmd, timeout, output=read(out_p), stderr=read(err_p))
        return subprocess.CompletedProcess(cmd, rc, read(out_p), read(err_p))
    finally:
        shutil.rmtree(tmp, ignore_errors=True)


def mirror_view(app_root):
    """A mirror-shaped folder (sync-app, sync-storage, sync-trvgo) whose parts link to the release's own copy at app_root (its app/…)."""
    v = tempfile.mkdtemp(prefix='dw-mirror-')
    for src, dst in (('app', 'sync-app'), ('website', 'sync-storage'), ('trvgo', 'sync-trvgo')):
        if os.path.isdir(os.path.join(app_root, src)):
            os.symlink(os.path.join(app_root, src), os.path.join(v, dst))
    return v


def check():
    """This machine's sandbox, for real: its mode; a network call from inside fails; the test database answers through the relay
    (when one answers outside); a background process the test leaves is gone when run() returns. Exit 0 when all hold."""
    os.environ.setdefault('TV_TEST_SANDBOX', 'require')
    name, _ = mode()
    print('sandbox mode: %s' % (name or 'none'))
    if not name:
        return 1
    fails = 0
    probe = ("import socket,sys\n"
             "try:\n socket.create_connection(('1.1.1.1', 443), timeout=5); print('REACHED'); sys.exit(1)\n"
             "except OSError as e: print('no route: %s' % e)\n"
             "try:\n socket.getaddrinfo('github.com', 443); print('RESOLVED'); sys.exit(1)\n"
             "except OSError as e: print('no dns: %s' % e)\n")
    r = run([sys.executable, '-c', probe], os.getcwd(), dict(os.environ), 30)
    print(r.stdout.strip()); fails += r.returncode != 0
    secs = str(100000 + os.getpid())   # a sleep no other process runs
    r = run(['sh', '-c', 'sleep %s >/dev/null 2>&1 & echo started' % secs], os.getcwd(), dict(os.environ), 30)
    time.sleep(1)
    left = subprocess.run(['pgrep', '-fx', 'sleep ' + secs], capture_output=True, text=True).stdout.strip()
    print('leftover killed' if not left else 'LEFTOVER ALIVE: %s' % left); fails += bool(left)
    try:
        _tcp(3306).close()
        db = True
    except OSError:
        db = False
    if wanted() == 'require' and not locked_socket():
        db = False
        print('no locked test database (TV_DB_LOCKED_SOCKET): none is passed in')
    if db:
        r = run([sys.executable, '-c', "import socket; socket.create_connection(('127.0.0.1', 3306), timeout=5).recv(4); print('db through')"],
                os.getcwd(), dict(os.environ), 30)
        print(r.stdout.strip() or r.stderr.strip()[-200:]); fails += r.returncode != 0
    elif not db and locked_socket() == '' and wanted() != 'require':
        print('no database on 127.0.0.1:3306 here: the relay not checked')
    return 1 if fails else 0


if __name__ == '__main__':
    if sys.argv[1:2] == ['--init']:
        _init(sys.argv[2])
    elif sys.argv[1:2] == ['--probe']:
        try:
            _lo_up()
            print('sandboxed' if _no_route() else 'open')
        except Exception as e:
            print('failed: %s' % e)
    elif sys.argv[1:2] == ['--db-relay']:
        db_relay(int(sys.argv[2]), sys.argv[3])
    elif sys.argv[1:2] == ['--check']:
        sys.exit(check())
    else:
        print(__doc__)
