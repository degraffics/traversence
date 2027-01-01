#!/usr/bin/env python3
"""tools/page-audit/mirror_view.py — the live mirror as it is live: its committed HEAD, never its working tree (sm-preflight-send-drift,
support move 2962, its cause move 2972).

#516 r3 (PR #3138) passed `release_send.py preflight` and was then refused by release-send's send.py ("failure-no-ticket:
app/lib/SupportIntake.php, line 192"): the builder had edited inside its --mirror, and preflight read that working tree as live, so it
tested the zip against the builder's own edits. release-send's mirror is a fresh checkout, so it read the real live copy. Every --mirror
reader that preflight and the send door share goes through here, so the two read the same bytes:

  read(mirror, 'sync-app/lib/X.php')   the file at the mirror's HEAD (git show HEAD:path); None when HEAD has no such file. A folder that
                                       is not a git checkout (a test's fixture) is read from disk, as before.
  committed(mirror)                    a context manager: the mirror itself when its site folders are clean (release-send's fresh
                                       checkout: no copy, no cost), else a detached worktree at HEAD that is removed on the way out. The
                                       builder's working tree is never changed.
  dirty(mirror)                        the site paths whose working-tree copy differs from HEAD (edited, added or untracked).
"""
import contextlib, os, shutil, subprocess, tempfile

SITE = ('sync-app', 'sync-storage', 'sync-trvgo')


def _git(mirror, *args, text=True):
    try:
        return subprocess.run(['git', '-C', mirror] + list(args), capture_output=True, text=text, timeout=120)
    except (OSError, subprocess.SubprocessError):
        return None


def is_checkout(mirror):
    """True when the mirror is the top of a git checkout (a fixture folder inside another repository is not)."""
    if not mirror or not os.path.isdir(mirror):
        return False
    r = _git(mirror, 'rev-parse', '--show-toplevel')
    if r is None or r.returncode != 0:
        return False
    if os.path.realpath(r.stdout.strip()) != os.path.realpath(mirror):
        return False
    h = _git(mirror, 'rev-parse', '--verify', '-q', 'HEAD')
    return h is not None and h.returncode == 0


def read(mirror, rel):
    """The text of <rel> (a mirror path such as sync-app/lib/X.php) as the mirror's HEAD holds it, or None when it has none."""
    if not mirror:
        return None
    if is_checkout(mirror):
        r = _git(mirror, 'show', 'HEAD:' + rel.replace(os.sep, '/'), text=False)
        if r is None or r.returncode != 0:
            return None
        return r.stdout.decode('utf-8', 'replace')
    f = os.path.join(mirror, rel)
    if not os.path.isfile(f):
        return None
    with open(f, encoding='utf-8', errors='replace') as fh:
        return fh.read()


def dirty(mirror):
    """[mirror path] under the site folders whose working-tree copy is not HEAD's; [] for a clean checkout or a folder that is not one."""
    if not is_checkout(mirror):
        return []
    r = _git(mirror, 'status', '--porcelain', '--untracked-files=all', '--', *SITE)
    if r is None or r.returncode != 0:
        return []
    return [line[3:].strip().strip('"') for line in r.stdout.splitlines() if line.strip()]


@contextlib.contextmanager
def committed(mirror):
    """Yields a folder that holds the mirror at HEAD: the mirror itself when clean, else a detached worktree (sparse patterns copied by git)."""
    if not dirty(mirror):
        yield mirror
        return
    d = tempfile.mkdtemp(prefix='mirror-head-')
    wt = os.path.join(d, 'mirror')
    r = _git(mirror, 'worktree', 'add', '--detach', '--quiet', wt, 'HEAD')
    if r is None or r.returncode != 0:
        shutil.rmtree(d, ignore_errors=True)
        raise RuntimeError('the mirror has edits in its working tree (%s) and no worktree at its HEAD could be made (%s): commit or '
                           'restore them (git -C <mirror> stash), then run again' % (', '.join(dirty(mirror)[:5]), (r.stderr.strip() if r else 'git did not run')[:200]))
    try:
        yield wt
    finally:
        _git(mirror, 'worktree', 'remove', '--force', wt)
        _git(mirror, 'worktree', 'prune')
        shutil.rmtree(d, ignore_errors=True)
