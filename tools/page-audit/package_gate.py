#!/usr/bin/env python3
"""The package check at the door (the support queue's step 3, 2026-12-18): send.py refuses, before anything is claimed or sent and before
staging sees it, a release package that has any of:

  out of scope      a file the release's own "scope" (release.json: path prefixes or exact paths) doesn't cover, or no "scope" at all
  removals          a file removal (release.json "removes" naming a path) with no "prior_ruling" citing the ADR it carries out (R3)
  missing tests     no "tests" named (and no "no_tests_reason"), or a named test that isn't in the working tree
  missing evidence  no "evidence" (what was run or read, and what it showed)
  runtime paths     code in the zip that reads, at run time, a path live doesn't keep (app/migrations/, handoffs/, tools/, design/): the
                    blank Support page of releases #789-#791 read its table's SQL from app/migrations/ (ticket #2271)
  stale base        the note doesn't say "built on Sync: <time>", or a sync newer than it changed a file this zip carries (or can't be shown not to)

Each refusal states its reason and what fixes it; `problems()` returns them all so one send names every cause. Pure: no network, the
mirror read only through `git log`. Tests: tools/support-step3-tests/test_package_gate.py, and stale_base_test.py beside it (the real sync_log on a real shallow clone).
"""
import os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import next_step  # noqa: E402
import refusal_reasons as why  # noqa: E402  (#2397: each reason's code, added where it is made)
from datetime import datetime, timezone

SITE_DIRS = {'sync-app/': 'app/', 'sync-storage/': 'website/', 'sync-trvgo/': 'trvgo/'}
BUILT_ON = re.compile(r'built on sync:\s*(\d{4}-\d{2}-\d{2})\s+(\d{2}):(\d{2})', re.I)
SYNC_SUBJECT = re.compile(r'^Sync:\s*(\d{4}-\d{2}-\d{2})\s+(\d{2}):(\d{2})')
SCHEMA_REMOVES = re.compile(r'^\s*(table|column|index|key)\b', re.I)


def _t(m):
    return datetime(*map(int, m.group(1).split('-')), int(m.group(2)), int(m.group(3)), tzinfo=timezone.utc)


def base_time(note):
    """The sync time a note says it was built on, or None."""
    m = BUILT_ON.search(note or '')
    return _t(m) if m else None


def out_of_scope(plan, names):
    scope = plan.get('scope')
    if not isinstance(scope, list) or not [s for s in scope if isinstance(s, str) and s.strip()]:
        why.add('no-scope')
        return ['out of scope: release.json names no "scope" (a list of the path prefixes or exact paths this release is allowed to change, e.g. ["app/lib/ReleaseGate.php", "website/api/"]); a package that doesn\'t say what it is for is refused']
    scope = [s.strip() for s in scope if isinstance(s, str) and s.strip()]
    out = [n for n in names if not any(n == s or (s.endswith('/') and n.startswith(s)) for s in scope)]
    if out:
        for n in out:
            why.add('out-of-scope', path=n)
        return ['out of scope: %s %s outside release.json\'s "scope" (%s). Take %s out of the zip, or widen the scope only if the ticket really covers it'
                % (', '.join(out[:5]) + (' and %d more' % (len(out) - 5) if len(out) > 5 else ''), 'is' if len(out) == 1 else 'are', ', '.join(scope[:6]), 'it' if len(out) == 1 else 'them')]
    return []


def removals(plan):
    paths = [str(x).strip() for x in (plan.get('removes') or []) if '/' in str(x) and not SCHEMA_REMOVES.match(str(x))]
    if paths and not re.search(r'\b\d{4}\b', str(plan.get('prior_ruling') or '')):
        for p in paths:
            why.add('removals', path=p)
        return ['removals: release.json "removes" names %s and carries no "prior_ruling" citing the ADR the removal carries out (R3: the zip check blocks drops; the Tier 4 executive\'s Prior Ruling Check is recorded on the ticket first, and its ADR number goes in "prior_ruling")'
                % ', '.join(paths[:4])]
    return []


def missing_tests(plan, tree_tests):
    tests = plan.get('tests')
    if not isinstance(tests, list) or not tests:
        if str(plan.get('no_tests_reason') or '').strip():
            return []
        why.add('no-tests')
        return ['missing tests: release.json names no "tests" (the test files under tools/*-tests/ that prove it; or "no_tests_reason" saying why none can exist)']
    gone = [t for t in tests if str(t) not in tree_tests]
    if gone:
        for t in gone:
            why.add('missing-tests', test=t)
        return ['missing tests: %s named in release.json "tests" %s not in this working tree (tools/*-tests/): add %s, or take %s off the list'
                % (', '.join(map(str, gone[:4])), 'is' if len(gone) == 1 else 'are', 'it' if len(gone) == 1 else 'them', 'it' if len(gone) == 1 else 'them')]
    return []


def evidence(plan):
    e = plan.get('evidence')
    text = ' '.join(map(str, e)) if isinstance(e, list) else str(e or '')
    if len(text.strip()) < 20:
        why.add('missing-evidence')
        return ['missing evidence: release.json has no "evidence" (a sentence or more: what was run or read, and what it showed, e.g. "test_package_gate.py: 14 checks pass; php -l on all files")']
    return []


def sync_log(mirror, since):
    """([(commit time, [changed paths as site paths])], complete): the mirror's commits since `since`; complete False when git failed or a shallow history can't show them all."""
    def git(*args, timeout=20):
        r = subprocess.run(['git', '-C', mirror, *args], capture_output=True, text=True, timeout=timeout)
        return r.returncode == 0, r.stdout
    when = since.strftime('%Y-%m-%d %H:%M:%S +0000')
    try:
        # --no-renames: a file a later sync moved is listed under its old name too; quotePath off: a non-ASCII path as it is written (#2398)
        listed, out = git('-c', 'core.quotePath=false', 'log', '--since=' + when, '--no-renames', '--name-only', '--format=@@%ct|%s', timeout=60)
        known, shallow = git('rev-parse', '--is-shallow-repository')
        # A shallow copy shows everything since the base only if it reaches back to it. The listing above holds only commits after the base, so
        # that is asked on its own. It relies on the mirror being one straight line of commits with their times in order, as the sync writes it.
        reaches = known and shallow.strip() == 'false'
        if known and not reaches:
            found, older = git('log', '-1', '--until=' + when, '--format=%ct')
            reaches = found and bool(older.strip())
    except (OSError, subprocess.SubprocessError):
        return [], False
    commits = []
    for block in out.split('@@')[1:]:
        head, *rest = block.splitlines()
        ts, _, subj = head.partition('|')
        paths = []
        for p in rest:
            for pre, to in SITE_DIRS.items():
                if p.startswith(pre):
                    paths.append(to + p[len(pre):])
        commits.append((int(ts), subj, paths))
    return commits, listed and reaches   # a listing that failed partway keeps what it read, and isn't complete


def stale_base(note, names, mirror, log=sync_log):
    base = base_time(note)
    if base is None:
        why.add('no-sync-time')
        return ['stale base: the note doesn\'t say which sync the zip was built on (end it "built on Sync: YYYY-MM-DD HH:MM UTC"); the door can\'t tell whether files changed live since']
    commits, complete = log(mirror, base)
    # a sync is later when the time its subject names is after the base (its commit lands seconds after that minute: the base's own sync isn't later)
    syncs = [(ts, p) for ts, subj, p in commits if SYNC_SUBJECT.match(subj) and _t(SYNC_SUBJECT.match(subj)) > base]
    if not syncs:
        return []
    mine = set(names)
    hit = sorted({p for _t_, ps in syncs for p in ps} & mine)
    if hit:
        if complete:
            for p in hit:
                why.add('stale-base', path=p)
        else:   # the oldest commit a shallow mirror holds lists every file as new, so this hit may not be a change
            why.add('base-not-provable')
        return ['stale base: built on Sync %s, and %d later sync%s changed %s, which this zip carries. Pull the mirror and rebuild those files on the newest live copy (R10)'
                % (base.strftime('%Y-%m-%d %H:%M'), len(syncs), '' if len(syncs) == 1 else 's', ', '.join(hit[:4]))]
    if not complete:
        why.add('base-not-provable')
        return ['stale base: built on Sync %s, %d newer sync%s since, and the mirror\'s history is too shallow to show none changed what this zip carries. Deepen it (git fetch --depth=200) or pull and rebuild on the newest sync'
                % (base.strftime('%Y-%m-%d %H:%M'), len(syncs), '' if len(syncs) == 1 else 's')]
    return []


CODE_EXT = ('.php', '.js', '.mjs', '.cjs', '.py')
# a quoted path that starts at a folder live doesn't keep: "app/migrations/...", "/migrations/...", "../handoffs/...", "tools/...", "design/..."
# (not "ui/design/" or "website/design/": those start elsewhere and are kept)
NOT_KEPT_PATH = re.compile(r"""['"](?:(?:/|(?:\.\./)+|app/)?(?:migrations|handoffs|tools|design)/)|\bapp/migrations\b|__DIR__\s*\.\s*['"](?:/\.\.)*/(?:migrations|handoffs|tools|design)(?:/|['"])""")
FS_READ = re.compile(r'\b(?:file_get_contents|file_put_contents|glob|scandir|is_dir|is_file|file_exists|require(?:_once)?|include(?:_once)?|fopen|opendir|readfile|file|DirectoryIterator|RecursiveDirectoryIterator|filemtime|realpath|readFileSync|readdirSync|existsSync|open|listdir|walk)\s*\(|\bnew\s+(?:Recursive)?DirectoryIterator\b|\b(?:require|include)(?:_once)?\s+[\'"_]')
STRING_TEST = re.compile(r'\b(?:str_starts_with|str_contains|str_ends_with|strpos|strncmp|preg_match|startsWith|includes|in_array)\s*\([^()]*\)')   # a compare on a path is no read
LINE_COMMENT = re.compile(r'^\s*(?://|#|\*|/\*)')


def runtime_reads(plan, contents):
    """Code in the zip that reads, at run time, a path live doesn't keep. `contents`: {site path: text} of the zip's files. A line counts when it
    names such a path in quotes and does a file read on it (a string compare, a comment or a URL doesn't). release.json "runtime_paths_ok"
    lists zip paths a release may carry anyway (the migration runner itself, which reads app/migrations/ at release time, when it is there)."""
    ok = {str(x) for x in (plan.get('runtime_paths_ok') or [])}
    bad = []
    for path, text in sorted((contents or {}).items()):
        if path in ok or path.startswith('app/migrations/') or not path.endswith(CODE_EXT):
            continue
        for i, line in enumerate(str(text).splitlines(), 1):
            if LINE_COMMENT.match(line) or not NOT_KEPT_PATH.search(STRING_TEST.sub('', line)) or not FS_READ.search(line) or re.search(r'https?://|href=|src=', line):
                continue
            bad.append('%s line %d' % (path, i))
            why.add('runtime-paths', path=path, line=i)
            break
    if bad:
        return ['runtime paths: %s read%s, at run time, a path live doesn\'t keep (app/migrations/, handoffs/, tools/, design/: live runs migrations at release and keeps none of them, and never the repo\'s folders). Make the code self-contained (a table created by code live keeps, data in app/data/); a file the migration runner legitimately reads goes in release.json "runtime_paths_ok"'
                % (', '.join(bad[:4]) + (' and %d more' % (len(bad) - 4) if len(bad) > 4 else ''), 's' if len(bad) == 1 else '')]
    return []


def problems(plan, names, note, mirror, tree_tests, log=sync_log, contents=None):
    """Every reason the door refuses this package: [] when it may go on. `names`: the zip's files except release.json, as site paths.
    `contents`: {site path: text} for the runtime-path lint (send.py passes the zip's code)."""
    found = out_of_scope(plan, names) + removals(plan) + missing_tests(plan, tree_tests) + evidence(plan) + runtime_reads(plan, contents) + stale_base(note, names, mirror, log)
    return [next_step.add(f, 'package_gate') for f in found]   # no dead ends: every refusal says what resolves it
