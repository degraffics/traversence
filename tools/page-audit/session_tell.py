#!/usr/bin/env python3
"""release-send tells the builder's session, and on Live the next release's sessions (#2558, move 22917; move 23040).

The gap: release-send told a refusal on the ticket and the PR (#2522), but a builder's session only hears a PR if it subscribed to it, so PR
#2981 sat refused for 22 and 50 minutes; and nothing told the next release in line when one went live (5b, #2537, heard 32 minutes late).

How a workflow reaches a session: GitHub Actions holds no credential for Claude's sessions (send_message is a session's own tool; the
sessions API takes a person's sign-in), and the repo had no path from Actions to a session. The one path that exists is GitHub's own: a
session subscribed to a PR's activity (subscribe_pr_activity) is woken by each comment on it. So every message is ONE comment on a PR,
addressed to the session the handover json names ("session"), once per event and key (an HTML marker), and the builder subscribes its
session to its handover PR when it opens it (preflight and the playbook say so). Events: refused, wait (a gate not yet Go), merged, live;
on live also every release next in line: an open handover PR whose zip shares a file with the live one or names it in allow_pending, and a
claim (releases/checkouts.json) on one of its files. A next-in-line session with no handover PR yet has no PR to wake it: its ticket gets
the record, and the session manager relays it (the smallest direct path, should one be wanted: a standing session that subscribes for it).

Live is read from the live mirror, as the byte check does: every synced file of the merged release's inbox zip has the same git blob on the
mirror's HEAD (`git ls-tree`, no file contents read), within the queue file's 6 hours. Pure functions are tested by
tools/workflow-tests/test_refusal_reaches_builder.py and tools/workflow-tests/test_live_wakes_next.py.
"""
import hashlib, io, re, subprocess, zipfile

MARK = '<!-- release-send tell %s -->'
TOPS = {'app/': 'sync-app/', 'website/': 'sync-storage/', 'trvgo/': 'sync-trvgo/'}   # checkout.py MAP
NEVER = ('app/storage/',)   # never synced (R10)
SESSION = re.compile(r'session_[A-Za-z0-9]{8,64}')
MERGED = re.compile(r'^Sent and merged by code \(release-send\): PR #(\d+) ([A-Za-z0-9._-]+)\.zip \(sha256 ([0-9a-f]{64})\)')
WORDS = {'refused': 'refused', 'wait': 'waiting', 'merged': 'merged', 'live': 'live', 'next': 'live: your turn'}


def text_for(event, session, body, key):
    """Pure: the PR comment that tells `session` (a session_… id) of `event`. Its marker makes it once per key."""
    who = session if SESSION.fullmatch(str(session or '')) else 'the builder'
    return '**release-send → %s: %s**\n\n%s\n\n%s' % (who, WORDS.get(event, event), str(body).strip()[:6000], MARK % key)


def tell(gh, pr, session, event, key, body):
    """The message on PR #pr for its subscribed session, once for key. -> posted. Never fails the run (the ticket's record stands)."""
    if not pr or not hasattr(gh, 'comment'):
        return False
    try:
        have = gh.comments(int(pr))
        if have is None or any(MARK % key in b for b in have):
            return False
        ok = gh.comment(int(pr), text_for(event, session, body, key))
        print('PR #%d: %s told to %s.' % (int(pr), event, session or 'the builder'))
        return bool(ok)
    except Exception as e:
        print('PR #%s: %s not told (%s).' % (pr, event, type(e).__name__))
        return False


# ------------------------------------------------------------------ Live

def mirror_path(name):
    """Pure: the live mirror's path for a zip path ('' when the file never syncs: release.json, notes, app/storage/)."""
    if name.startswith(NEVER):
        return ''
    for top, m in TOPS.items():
        if name.startswith(top):
            return m + name[len(top):]
    return ''


def blob_sha(data):
    """Pure: git's blob id for these bytes (what `git ls-tree` gives for a file)."""
    return hashlib.sha1(b'blob %d\0' % len(data) + data).hexdigest()


def zip_blobs(zb):
    """Pure: {zip path: blob id} for every synced file of a release zip."""
    with zipfile.ZipFile(io.BytesIO(zb)) as z:
        return {n: blob_sha(z.read(n)) for n in z.namelist() if not n.endswith('/') and mirror_path(n)}


def is_live(blobs, tree):
    """Pure: every synced file of the release is byte-equal on the mirror (tree: {mirror path: blob id}). An empty release is never live."""
    return bool(blobs) and all(tree.get(mirror_path(n)) == b for n, b in blobs.items())


def mirror_tree(mirror, paths):
    """{mirror path: blob id} at the mirror's HEAD for these paths (trees only: no blob is read)."""
    if not mirror or not paths:
        return {}
    p = subprocess.run(['git', '-C', mirror, 'ls-tree', '-r', 'HEAD', '--'] + sorted(paths), capture_output=True, text=True)
    out = {}
    for line in p.stdout.splitlines():
        meta, _, path = line.partition('\t')
        bits = meta.split()
        if len(bits) == 3 and bits[1] == 'blob':
            out[path] = bits[2]
    return out


def mirror_sync(mirror):
    """(Sync time as its commit says, its short sha) of the mirror's HEAD."""
    p = subprocess.run(['git', '-C', mirror, 'log', '-1', '--format=%h %s'], capture_output=True, text=True)
    sha, _, subj = p.stdout.strip().partition(' ')
    m = re.search(r'\d{4}-\d{2}-\d{2} \d{2}:\d{2} UTC', subj)
    return (m.group(0) if m else subj[:40]), sha


def merged_releases(moves, workflow):
    """Pure: [{ticket, pr, stem, zsha}] merged by release-send, from the queue's moves (its own 'release' records)."""
    out = []
    for m in moves:
        r = m.get('record') or {}
        if m.get('session') != workflow or r.get('kind') != 'release':
            continue
        g = MERGED.match(str(r.get('body') or ''))
        if g:
            out.append({'ticket': m.get('id'), 'pr': int(g.group(1)), 'stem': g.group(2), 'zsha': g.group(3)})
    return out


def next_in_line(stem, names, handovers, claims):
    """Pure: who waits on release `stem` (zip paths `names`) going live. handovers: open handover PRs [{pr, stem, session, ticket, names,
    allow_pending}]; claims: releases/checkouts.json's claims. -> [{session, pr, ticket, why}], one per session, a PR first."""
    names = set(names)
    out, seen = [], set()
    for h in handovers:
        if h.get('stem') == stem:
            continue
        shared = sorted(names & set(h.get('names') or ()))
        pend = stem in [s.strip().replace('.zip', '') for s in str(h.get('allow_pending') or '').split(',')]
        if (shared or pend) and h.get('session') not in seen:
            seen.add(h.get('session'))
            out.append({'session': h.get('session') or '', 'pr': h.get('pr'), 'ticket': h.get('ticket'),
                        'why': ('it shares %s' % ', '.join(shared[:5])) if shared else 'its allow_pending names it'})
    for c in claims:
        rel = str(c.get('release') or '').replace('.zip', '')
        s = c.get('session') or ''
        if c.get('path') in names and rel != stem and s and s not in seen:
            seen.add(s)
            t = re.search(r'#(\d+)', str(c.get('why') or ''))
            out.append({'session': s, 'pr': None, 'ticket': int(t.group(1)) if t else None, 'why': 'it claims %s' % c.get('path')})
    return out
