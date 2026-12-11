#!/usr/bin/env python3
"""An apply call's draft, applied by code (#628; decisions/0182 §2.1: the answer is applied as written; R0: code does the routine work).

    python3 tools/pm-task/apply_draft.py <draft-<id>.md> --mirror traverse-3way-sync --out build

The draft is DraftCheck's fixed format (app/lib/DraftCheck.php parse(): PLAN, FILES "<path> @ <sha1[:16]|new>", CHANGES "=== <path> ==="
with OLD/NEW blocks). Each OLD block is exact text that occurs once in the live file; it may end mid-line, so it is never read as whole
lines (#843's call 843-261210132838 did, found its hunk 2 "0 times" and stopped, though all six blocks occur exactly once). An empty OLD
makes a new file. Every file's fingerprint must match the live mirror's, as DraftCheck::check requires. Nothing is written unless every
block applies: then each changed file goes to <out>/<site path> (app/…, website/…, trvgo/…), ready to zip. Exit 0 applied, 1 refused.

A tools-only draft (#1136; decisions/0182 §2.1–2.2, note of 2026-12-11): every file is this repository's own tooling (tools/…, .github/…).

    python3 tools/pm-task/apply_draft.py <draft-<id>.md> --repo . --out .

Its files are read from --repo and written to <out>/<path> (--out . writes them in place); nothing is zipped or sent. A draft that
mixes site files and tooling is refused: a site file reaches the site only through a release, and the tests beside it are the apply
session's.
"""
import argparse, hashlib, os, re, sys

MIRROR = {'app': 'sync-app', 'website': 'sync-storage', 'trvgo': 'sync-trvgo'}
TOOLING = ('tools', '.github', 'workers')   # DraftCheck::TOOLING (#1136 r4: workers/ too)


def repo_path(repo, path):
    """A tooling file's place in this repository, or None (not tooling, or a path that climbs out)."""
    top, _, rest = path.partition('/')
    if top not in TOOLING or not rest or '..' in path.split('/') or path.startswith('/'):
        return None
    return os.path.join(repo, path)


def kind(files):
    """Pure: 'site', 'tools', 'mixed' or 'other' (a file that is neither), from the draft's FILES."""
    site = [p for p in files if p.partition('/')[0] in MIRROR]
    tools = [p for p in files if p.partition('/')[0] in TOOLING]
    if len(site) + len(tools) != len(files):
        return 'other'
    return 'mixed' if site and tools else ('tools' if tools else 'site')


def parse(text):
    """-> (files {path: fp}, changes [(path, old, new)], why): DraftCheck::parse's rules, in Python."""
    text = text.replace('\r\n', '\n').strip() + '\n'
    fm = re.search(r'^FILES:\n(.*?)(?=^CHANGES:\n|^QUESTIONS:\n|\Z)', text, re.M | re.S)
    cm = re.search(r'^CHANGES:\n(.*?)(?=^QUESTIONS:\n|\Z)', text, re.M | re.S)
    if not fm or not cm:
        return {}, [], 'not in the fixed format (FILES, CHANGES)'
    files = {}
    for line in fm.group(1).strip().split('\n'):
        m = re.match(r'^[-*\s]*(\S+)\s*@\s*([0-9a-f]{16}|new)\s*$', line)
        if m:
            files[m.group(1)] = m.group(2)
    parts = re.split(r'^=== (\S+) ===\n', '\n' + cm.group(1), flags=re.M)
    changes = []
    for i in range(1, len(parts) - 1, 2):
        for b in re.finditer(r'<<<<<<< OLD\n(.*?)\n?=======\n(.*?)\n?>>>>>>> NEW', parts[i + 1], re.S):
            changes.append((parts[i], b.group(1), b.group(2)))
    if not files:
        return files, changes, 'FILES names no file with its fingerprint'
    if not changes:
        return files, changes, 'CHANGES has no OLD/NEW block'
    for p, _, _ in changes:
        if p not in files:
            return files, changes, 'CHANGES touches %s, which FILES does not list' % p
    return files, changes, ''


def fp(text):
    return 'new' if text is None else hashlib.sha1(text.encode('utf-8')).hexdigest()[:16]


def mirror_path(mirror, path):
    top, _, rest = path.partition('/')
    if top not in MIRROR or not rest or '..' in path.split('/'):
        return None
    return os.path.join(mirror, MIRROR[top], rest)


def apply(files, changes, read):
    """-> ({path: new text}, why). read(path) -> the live text or None (no such file). Pure but for read."""
    cur = {}
    for p, want in files.items():
        if not any(c[0] == p for c in changes):
            continue
        text = read(p)
        if fp(text) != want:
            return {}, '%s: the draft names fingerprint %s, the live file is %s (redraft it on the live copy)' % (p, want, fp(text))
        cur[p] = text
    for n, (p, old, new) in enumerate(changes, 1):
        k = sum(1 for c in changes[:n] if c[0] == p)
        first = (old.split('\n', 1)[0].strip() or '(empty)')[:80]
        if old == '':
            if cur[p] is not None:
                return {}, '%s block %d: an empty OLD makes a new file, but the file exists' % (p, k)
            cur[p] = new
            continue
        if cur[p] is None:
            return {}, '%s block %d: the file does not exist on the live mirror' % (p, k)
        found = cur[p].count(old)
        if found != 1:
            return {}, '%s block %d (OLD begins "%s") occurs %d times in the live file, not exactly once' % (p, k, first, found)
        cur[p] = cur[p].replace(old, new, 1)
    return cur, ''


def main(argv=None):
    a = argparse.ArgumentParser(description='Apply a draft (DraftCheck format) onto the live mirror, by code.')
    a.add_argument('draft')
    a.add_argument('--mirror', help='the traverse-3way-sync checkout (a site draft)')
    a.add_argument('--repo', help='this repository\'s checkout (a tools-only draft: tools/…, .github/…)')
    a.add_argument('--out', required=True, help='where the changed files go, at their site paths')
    a = a.parse_args(argv)
    files, changes, why = parse(open(a.draft, encoding='utf-8').read())
    k = kind(files) if not why else ''
    if not why and k == 'other':
        why = 'a file outside app/, website/ or trvgo/ (and outside tools/ and .github/): %s' % next(
            p for p in files if p.partition('/')[0] not in MIRROR and p.partition('/')[0] not in TOOLING)
    if not why and k == 'mixed':
        why = 'the draft mixes site files and repository tooling: a site file goes through a release, tooling lands on main by itself'
    if not why and k == 'tools' and (not a.repo or any(repo_path(a.repo, p) is None for p in files)):
        why = 'a tools-only draft needs --repo (this repository\'s checkout)' if not a.repo else 'a tooling path that leaves the repository'
    if not why and k == 'site' and (not a.mirror or any(mirror_path(a.mirror, p) is None for p in files)):
        why = 'a site draft needs --mirror (the traverse-3way-sync checkout)' if not a.mirror else 'a file outside app/, website/ or trvgo/: %s' % next(
            p for p in files if mirror_path(a.mirror, p) is None)

    def read(p):
        f = repo_path(a.repo, p) if k == 'tools' else mirror_path(a.mirror, p)
        return open(f, encoding='utf-8').read() if os.path.isfile(f) else None

    out = {}
    if not why:
        out, why = apply(files, changes, read)
    if why:
        # a fingerprint mismatch alone is a stale draft: the site redrafts it on the live copy (#628; outcome.py STALE, DraftCheck::onStaleApply)
        print(('Refused (stale): ' if 'the live file is ' in why else 'Refused: ') + why + '. Nothing written.')
        return 1
    for p, text in out.items():
        dest = os.path.join(a.out, p)
        os.makedirs(os.path.dirname(dest), exist_ok=True)
        with open(dest, 'w', encoding='utf-8') as f:
            f.write(text)
    print('Applied: %d blocks in %d files -> %s/ (%s)' % (len(changes), len(out), a.out.rstrip('/'), ', '.join(sorted(out))))
    return 0


if __name__ == '__main__':
    sys.exit(main())
