#!/usr/bin/env python3
"""Support ticket 405 (sm-test-copies-root, support move 1504): tools/pause-tests/identity.php run without its second
argument copied / into /tmp/pid-* and filled the disk. Every tool whose recursive copy takes a path from an argument now
calls tools/args_guard.php (or .sh) before any copy. This test:
  1. finds every tool under tools/ whose cp -r takes an argument path, and fails (running nothing) if one lacks the guard;
  2. runs each guarded script with no arguments, in an empty working folder with TMPDIR an empty folder, and asserts it
     exits non-zero with a usage line and that both folders stay empty (nothing copied);
  3. runs identity.php with one argument, with '/', and with $HOME, each refused the same way;
  5. checks the shell guard (args_guard.sh) the same way, for src and dst, with '//', '///root', '//usr' and a symlink to /
     (Release & QA's No-go, move 1589: pwd -P keeps a leading '//');
  4. checks the guard itself: '/', $HOME, a folder above $HOME, /usr, a missing marker refused; a real tree passes.
Run: python3 tools/pause-tests/test_args_guard.py"""
import os, re, shutil, subprocess, sys, tempfile, unittest

TOOLS = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
COPY = re.compile(r"cp -r")
ARG = re.compile(r"\$argv|\$args\[|\"\$[1-9]\"|\$\{[1-9]")


def copying_tools():
    out = []
    for d, _, fs in os.walk(TOOLS):
        for f in fs:
            if not f.endswith(('.php', '.sh')) or f.startswith('args_guard'):
                continue
            p = os.path.join(d, f)
            s = open(p, encoding='utf-8', errors='replace').read()
            if COPY.search(s) and ARG.search(s):
                out.append(p)
    return sorted(out)


def guarded(p):
    s = open(p, encoding='utf-8', errors='replace').read()
    return 'tv_args_guard(' in s or 'tv_guard_src ' in s or 'tv_guard_dst ' in s


def first_line(p):
    with open(p) as f:
        return f.readline()


def run(p, args, home=None):
    """Runs p with args in an empty cwd, TMPDIR an empty folder; returns (rc, stderr, files left in either)."""
    work = tempfile.mkdtemp(prefix='argsguard-')
    cwd, tmp = os.path.join(work, 'cwd'), os.path.join(work, 'tmp')
    os.makedirs(cwd); os.makedirs(tmp)
    env = dict(os.environ, TMPDIR=tmp)
    if home is not None:
        env['HOME'] = home
    cmd = (['php', p] if p.endswith('.php') else ['bash' if 'bash' in first_line(p) else 'sh', p]) + args
    try:
        r = subprocess.run(cmd, cwd=cwd, env=env, capture_output=True, text=True, timeout=30)
        left = os.listdir(cwd) + os.listdir(tmp)
        return r.returncode, r.stderr, left
    finally:
        shutil.rmtree(work, ignore_errors=True)


class ArgsGuard(unittest.TestCase):
    def test_1_every_copying_tool_is_guarded(self):
        tools = copying_tools()
        self.assertGreater(len(tools), 50)
        self.assertEqual([os.path.relpath(p, TOOLS) for p in tools if not guarded(p)], [], 'unguarded: add tv_args_guard before the copy')

    def test_2_no_arguments_refused_nothing_copied(self):
        tools = copying_tools()
        if any(not guarded(p) for p in tools):
            self.skipTest('an unguarded tool is never run (test 1 fails)')
        for p in tools:
            with self.subTest(os.path.relpath(p, TOOLS)):
                rc, err, left = run(p, [])
                self.assertNotEqual(rc, 0)
                self.assertIn('usage:', err)
                self.assertEqual(left, [])

    def test_3_identity_php_bad_second_argument(self):
        p = os.path.join(TOOLS, 'pause-tests', 'identity.php')
        root = os.path.dirname(TOOLS)   # any existing folder; refused for the second argument either way
        home = os.path.expanduser('~')
        for args in ([root], [root, ''], [root, '/'], [root, home], ['', '/tmp'], ['/', '/']):
            with self.subTest(args):
                rc, err, left = run(p, args)
                self.assertNotEqual(rc, 0); self.assertIn('refused before any copy', err); self.assertEqual(left, [])

    def guard(self, path, source=True, mark='', home=None):
        code = "require %r; echo tv_args_bad($argv[1], $argv[2] === '1', $argv[3]) ?? 'OK';" % os.path.join(TOOLS, 'args_guard.php')
        env = dict(os.environ) if home is None else dict(os.environ, HOME=home)
        return subprocess.run(['php', '-r', code, path, '1' if source else '0', mark], capture_output=True, text=True, env=env).stdout

    def test_4_the_guard(self):
        with tempfile.TemporaryDirectory() as t:
            h = os.path.join(t, 'u', 'home'); tree = os.path.join(t, 'u', 'mirror', 'lib'); os.makedirs(h); os.makedirs(tree)
            open(os.path.join(tree, 'Database.php'), 'w').close()
            self.assertIn('missing or empty', self.guard('', home=h))
            self.assertIn('resolves to /', self.guard('/', home=h))
            self.assertIn('resolves to /', self.guard('/.', home=h))
            self.assertIn('$HOME', self.guard(h, home=h))
            self.assertIn('$HOME', self.guard(os.path.dirname(h), home=h))
            self.assertIn('too near /', self.guard('/usr', home=h))
            self.assertIn('not the expected tree', self.guard(os.path.dirname(tree), mark='Database.php', home=h))
            self.assertIn('not found', self.guard(os.path.join(t, 'nope'), home=h))
            self.assertEqual(self.guard(tree, mark='Database.php', home=h), 'OK')
            self.assertEqual(self.guard(os.path.join(t, 'u', 'out'), source=False, home=h), 'OK')
            self.assertIn('resolves to /', self.guard('/', source=False, home=h))

    SHELLS = ('sh', 'bash')   # merge.sh runs under sh, rollback.sh under bash; bash's pwd -P keeps '//', dash's does not

    def sh_guard(self, path, source, home):
        return '|'.join(self.sh_guard_in(sh, path, source, home) for sh in self.SHELLS).strip('|')

    def sh_guard_in(self, sh, path, source, home):
        code = '. "$1"; tv_guard_why "$2" "$3" ""'
        out = subprocess.run([sh, '-c', code, '_', os.path.join(TOOLS, 'args_guard.sh'), path, '1' if source else '0'],
                             capture_output=True, text=True, env=dict(os.environ, HOME=home)).stdout.strip()
        return out

    def test_5_the_shell_guard(self):
        with tempfile.TemporaryDirectory() as t:
            h = os.path.join(t, 'u', 'home'); tree = os.path.join(t, 'u', 'mirror'); os.makedirs(h); os.makedirs(tree)
            link = os.path.join(t, 'rootlink'); os.symlink('/', link)
            home = os.path.realpath(h)
            bad = ['', '/', '//', '///', '//usr', '///usr', '///root', '//root', link, link + '/', link + '/usr', link + '/root',
                   '/' + home, '//' + os.path.dirname(home).lstrip('/'), home]
            for src in (True, False):
                for p in bad:
                    with self.subTest(src=src, path=p):
                        for sh in self.SHELLS:
                            self.assertNotEqual(self.sh_guard_in(sh, p, src, home), '', sh + ': passed the guard')
                for p in ('//' + os.path.realpath(tree).lstrip('/'), os.path.realpath(tree)):
                    with self.subTest(src=src, ok=p):
                        self.assertEqual(self.sh_guard(p, src, home), '')
            for p in ('//' + os.path.realpath(t).lstrip('/') + '/u/out', link + os.path.realpath(t) + '/u/out'):
                with self.subTest(dst_ok=p):
                    self.assertEqual(self.sh_guard(p, False, home), '')
            for p in ('//root', '///root', link + '/root'):   # $HOME itself as /root, the case R&QA found
                with self.subTest(home_root=p):
                    for sh in self.SHELLS:
                        self.assertIn('$HOME', self.sh_guard_in(sh, p, False, '/root'), sh)


if __name__ == '__main__':
    unittest.main(verbosity=1)
