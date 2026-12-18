#!/usr/bin/env python3
"""The package check at the door (the support queue's step 3, 2026-12-18): send.py refuses, before anything is claimed or sent and before
staging sees it, a release package that has any of:

  out of scope      a file the release's own "scope" (release.json: path prefixes or exact paths) doesn't cover, or no "scope" at all
  removals          a file removal (release.json "removes" naming a path) with no "prior_ruling" citing the ADR it carries out (R3)
  missing tests     no "tests" named (and no "no_tests_reason"), or a named test that isn't in the working tree
  missing evidence  no "evidence" (what was run or read, and what it showed)
  stale base        the note doesn't say "built on Sync: <time>", or a sync newer than it changed a file this zip carries (or can't be shown not to)

Each refusal states its reason and what fixes it; `problems()` returns them all so one send names every cause. Pure: no network, the
mirror read only through `git log`. Test: tools/page-audit/test_package_gate.py.
"""
import re, subprocess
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
        return ['out of scope: release.json names no "scope" (a list of the path prefixes or exact paths this release is allowed to change, e.g. ["app/lib/ReleaseGate.php", "website/api/"]); a package that doesn\'t say what it is for is refused']
    scope = [s.strip() for s in scope if isinstance(s, str) and s.strip()]
    out = [n for n in names if not any(n == s or (s.endswith('/') and n.startswith(s)) for s in scope)]
    if out:
        return ['out of scope: %s %s outside release.json\'s "scope" (%s). Take %s out of the zip, or widen the scope only if the ticket really covers it'
                % (', '.join(out[:5]) + (' and %d more' % (len(out) - 5) if len(out) > 5 else ''), 'is' if len(out) == 1 else 'are', ', '.join(scope[:6]), 'it' if len(out) == 1 else 'them')]
    return []


def removals(plan):
    paths = [str(x).strip() for x in (plan.get('removes') or []) if '/' in str(x) and not SCHEMA_REMOVES.match(str(x))]
    if paths and not re.search(r'\b\d{4}\b', str(plan.get('prior_ruling') or '')):
        return ['removals: release.json "removes" names %s and carries no "prior_ruling" citing the ADR the removal carries out (R3: the zip check blocks drops; the Tier 4 executive\'s Prior Ruling Check is recorded on the ticket first, and its ADR number goes in "prior_ruling")'
                % ', '.join(paths[:4])]
    return []


def missing_tests(plan, tree_tests):
    tests = plan.get('tests')
    if not isinstance(tests, list) or not tests:
        if str(plan.get('no_tests_reason') or '').strip():
            return []
        return ['missing tests: release.json names no "tests" (the test files under tools/*-tests/ that prove it; or "no_tests_reason" saying why none can exist)']
    gone = [t for t in tests if str(t) not in tree_tests]
    if gone:
        return ['missing tests: %s named in release.json "tests" %s not in this working tree (tools/*-tests/): add %s, or take %s off the list'
                % (', '.join(map(str, gone[:4])), 'is' if len(gone) == 1 else 'are', 'it' if len(gone) == 1 else 'them', 'it' if len(gone) == 1 else 'them')]
    return []


def evidence(plan):
    e = plan.get('evidence')
    text = ' '.join(map(str, e)) if isinstance(e, list) else str(e or '')
    if len(text.strip()) < 20:
        return ['missing evidence: release.json has no "evidence" (a sentence or more: what was run or read, and what it showed, e.g. "test_package_gate.py: 14 checks pass; php -l on all files")']
    return []


def sync_log(mirror, since):
    """([(commit time, [changed paths as site paths])], complete): the mirror's commits since `since`; complete False when the (shallow) history can't show them all."""
    try:
        out = subprocess.run(['git', '-C', mirror, 'log', '--since=' + since.strftime('%Y-%m-%d %H:%M:%S +0000'), '--name-only', '--format=@@%ct|%s'],
                             capture_output=True, text=True, timeout=60).stdout
        shallow = subprocess.run(['git', '-C', mirror, 'rev-parse', '--is-shallow-repository'], capture_output=True, text=True, timeout=20).stdout.strip() == 'true'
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
    # a shallow clone that holds no commit older than the base can't show what happened in between
    complete = not shallow or any(datetime.fromtimestamp(ts, timezone.utc) <= since for ts, _s, _p in commits) or False
    return commits, complete


def stale_base(note, names, mirror, log=sync_log):
    base = base_time(note)
    if base is None:
        return ['stale base: the note doesn\'t say which sync the zip was built on (end it "built on Sync: YYYY-MM-DD HH:MM UTC"); the door can\'t tell whether files changed live since']
    commits, complete = log(mirror, base)
    # a sync is later when the time its subject names is after the base (its commit lands seconds after that minute: the base's own sync isn't later)
    syncs = [(ts, p) for ts, subj, p in commits if SYNC_SUBJECT.match(subj) and _t(SYNC_SUBJECT.match(subj)) > base]
    if not syncs:
        return []
    mine = set(names)
    hit = sorted({p for _t_, ps in syncs for p in ps} & mine)
    if hit:
        return ['stale base: built on Sync %s, and %d later sync%s changed %s, which this zip carries. Pull the mirror and rebuild those files on the newest live copy (R10)'
                % (base.strftime('%Y-%m-%d %H:%M'), len(syncs), '' if len(syncs) == 1 else 's', ', '.join(hit[:4]))]
    if not complete:
        return ['stale base: built on Sync %s, %d newer sync%s since, and the mirror\'s history is too shallow to show none changed what this zip carries. Deepen it (git fetch --depth=200) or pull and rebuild on the newest sync'
                % (base.strftime('%Y-%m-%d %H:%M'), len(syncs), '' if len(syncs) == 1 else 's')]
    return []


def problems(plan, names, note, mirror, tree_tests, log=sync_log):
    """Every reason the door refuses this package: [] when it may go on. `names`: the zip's files except release.json, as site paths."""
    return out_of_scope(plan, names) + removals(plan) + missing_tests(plan, tree_tests) + evidence(plan) + stale_base(note, names, mirror, log)
