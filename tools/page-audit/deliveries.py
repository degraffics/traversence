#!/usr/bin/env python3
"""The delivery and release log (decision 0145 §4, Phase 1).

    python3 tools/page-audit/deliveries.py record <build.zip> --mirror <checkout> [--note "what it does"]
    python3 tools/page-audit/deliveries.py verify --mirror <checkout>

record: writes deliveries/<zip name>.json with each file's SHA-256 and the sync it was built on, status "pending".
verify: for every pending delivery, compares each file with the live mirror. All match: "live", with the sync that
        brought it. Some match: "partial", listing the files still missing (a missed upload). Then rewrites
        deliveries/README.md, newest first. A delivery not live whose release record's last state is "withdrawn" (no
        later live record) is closed as "withdrawn", naming the release (move 668; 0179 DB2, 0161 §6). Then releases
        the check-out claims (decisions/0161 §6) of every release now live and reports lapsed ones (`checkout.py release-live`), unless --keep-claims (the scheduled audit does that
        step itself, after its commit, so a claim made meanwhile is never overwritten).
        Files under app/migrations/ are never compared with the mirror: a migration runs once and is deleted, so it
        never reaches the mirror. Such a file can't be checked from the mirror; it is live per the release record
        (deliveries/releases/<id>*.json whose zip is this delivery and whose state is live), else pending.
"""
import argparse, datetime, glob, hashlib, json, os, re, sys, zipfile

MAP = {'website': 'sync-storage', 'app': 'sync-app', 'trvgo': 'sync-trvgo'}
HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.abspath(os.path.join(HERE, '..', '..'))
DIR = os.path.join(DOCS, 'deliveries')
MIGRATIONS = 'app/migrations/'
MIGRATION_NOTE = "can't be checked from the mirror; live per the release record"

def sync_of(mirror):
    return os.popen(f'git -C "{mirror}" log -1 --format="%h %s" 2>/dev/null').read().strip()

def record(a):
    os.makedirs(DIR, exist_ok=True)
    files = {}
    with zipfile.ZipFile(a.zip) as z:
        for n in z.namelist():
            if not n.endswith('/') and n != 'release.json':   # a release's description (decisions/0145 Phase 5), never a site file
                files[n] = hashlib.sha256(z.read(n)).hexdigest()
    name = os.path.splitext(os.path.basename(a.zip))[0]
    d = {'zip': os.path.basename(a.zip), 'built_on': sync_of(a.mirror), 'recorded': now(), 'note': a.note or '',
         'status': 'pending', 'live_in': '', 'files': {f: {'sha256': h, 'live': False} for f, h in sorted(files.items())}}
    json.dump(d, open(os.path.join(DIR, name + '.json'), 'w'), indent=1)
    write_readme()
    print(f'Recorded {name}: {len(files)} files, built on {d["built_on"]}')

def now():
    return datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%d %H:%M UTC')

def released_live(zipname):
    """The release id whose record (deliveries/releases/<id>*.json, written by the site) says this zip went live,
    else None. A live record without an id gives '?', so it still counts as live."""
    if not zipname:
        return None
    for p in sorted(glob.glob(os.path.join(DIR, 'releases', '*.json'))):
        try:
            r = json.load(open(p))
        except (OSError, ValueError):
            continue
        if isinstance(r, dict) and r.get('zip') == zipname and r.get('state') == 'live':
            return str(r.get('id') or '?')
    return None

def released_withdrawn(zipname):
    """The release id whose record (deliveries/releases/) says this zip was withdrawn, when no record of the same zip
    with a later id went live; else None (move 668: a withdrawn release is never in flight again, 0179 DB2, 0161 §6).
    A zip sent again under the same name opens a new release record, so only the latest state counts."""
    if not zipname:
        return None
    seen = []
    for p in glob.glob(os.path.join(DIR, 'releases', '*.json')):
        try:
            r = json.load(open(p))
        except (OSError, ValueError):
            continue
        if isinstance(r, dict) and r.get('zip') == zipname and r.get('state') in ('live', 'withdrawn'):
            try:
                k = int(r.get('id'))
            except (TypeError, ValueError):
                k = -1
            seen.append((k, r['state'], str(r.get('id') or '?')))
    if not seen:
        return None
    k, state, rid = max(seen)
    return rid if state == 'withdrawn' else None

def verify(a):
    s = sync_of(a.mirror)
    for p in sorted(glob.glob(os.path.join(DIR, '*.json'))):
        d = json.load(open(p))
        if d['status'] == 'live':
            continue
        # a withdrawn zip stays withdrawn until a release record shows it sent live again: queue-truth-1b was closed by hand (#2061 r0,
        # no release record of its own) and verify reset it to pending (#2067 r2e-b2), so send.py read it in flight and refused #1031, #201
        if d['status'] == 'withdrawn' and released_live(d.get('zip', '')) is None:
            continue
        if d.get('replaced_by'):   # a zip rebuilt as another (its files came in on a newer live copy): never pending again
            d['status'] = 'replaced'
            json.dump(d, open(p, 'w'), indent=1)
            continue
        rel = released_live(d.get('zip', ''))
        for f, v in d['files'].items():
            if f.startswith(MIGRATIONS):
                # never from the mirror: a migration runs once and is deleted (CLAUDE.md), so it never reaches it
                v['live'] = rel is not None
                v['check'] = MIGRATION_NOTE
                continue
            top, _, rest = f.partition('/')
            live = os.path.join(a.mirror, MAP.get(top, top), rest)
            v['live'] = os.path.exists(live) and hashlib.sha256(open(live, 'rb').read()).hexdigest() == v['sha256']
        n = sum(v['live'] for v in d['files'].values())
        d['status'] = 'live' if d['files'] and n == len(d['files']) else ('partial' if n else 'pending')
        if d['status'] == 'live':
            if any(not f.startswith(MIGRATIONS) for f in d['files']):
                d['live_in'] = s
            else:
                d['live_in'] = d.get('live_in') or 'Release #%s (per the release record)' % rel
        elif rel is not None:   # its release went live and later releases changed its files: never pending again
            d['status'] = 'live'
            d['live_in'] = d.get('live_in') or 'Release #%s (its files since changed by later releases)' % rel
        else:
            wd = released_withdrawn(d.get('zip', ''))
            if wd is not None:   # withdrawn on staging and never sent live again: closed, never in flight
                d['status'] = 'withdrawn'
                d['withdrawn_as'] = 'Release #%s (per the release record, derived by verify)' % wd
        if d['status'] != 'withdrawn':
            d.pop('withdrawn_as', None)
        json.dump(d, open(p, 'w'), indent=1)
    for p, d in mark_replaced():
        print('Replaced: %s by %s' % (d['zip'], d['replaced_by']))
    write_readme()
    if not getattr(a, 'keep_claims', False):
        sys.path.insert(0, HERE)
        import checkout
        try:
            gone, late = checkout.save(lambda d: checkout.release_live(d, DOCS), 'Check-in: claims of releases now live')
            for c in gone:
                print('Released (live): ' + checkout.describe(c))
            for c in late:
                print('Lapsed: ' + checkout.describe(c))
        except SystemExit as e:
            print('Check-out claims not released (%s): run checkout.py release-live later.' % e)

REPLACES = re.compile(r'\breplaces\b([^():;\n]*)', re.I)
REBUILT = re.compile(r'^(.+)-(\d+)$')

def _release_zips():
    """Release id -> zip stem, from the site's release records (deliveries/releases/)."""
    out = {}
    for p in glob.glob(os.path.join(DIR, 'releases', '*.json')):
        try:
            r = json.load(open(p))
        except (OSError, ValueError):
            continue
        if isinstance(r, dict) and r.get('id') is not None and r.get('zip'):
            out[str(r['id'])] = os.path.splitext(r['zip'])[0]
    return out

def successors(recs):
    """old stem -> [(newer stem, why)], derived from the records themselves (move 667; fixes 0161 §6's in-flight view):
    - a newer record's note says it replaces the old one ("replaces x.zip", "replaces #353": the release record names
      the zip), sharing at least one file with it (a wrong number in a note never retires unrelated work);
    - a rebuilt name (x-2, x-3 …) now live, sharing a file: it replaces x and every lower-numbered x-k.
    The old one must be recorded no later than its successor."""
    ids = _release_zips()
    edges = {}
    def add(old, new, why):
        o, n = recs.get(old), recs.get(new)
        if not o or not n or old == new or o['recorded'] > n['recorded']:
            return
        if not set(o.get('files') or {}) & set(n.get('files') or {}):
            return
        if all(e[0] != new for e in edges.get(old, [])):
            edges.setdefault(old, []).append((new, why))
    for new, d in recs.items():
        for seg in REPLACES.findall(d.get('note') or ''):
            for z in re.findall(r'([\w.-]+?)\.zip\b', seg):
                add(z, new, 'its note says it replaces %s.zip' % z)
            for i in re.findall(r'#(\d+)', seg):
                if i in ids:
                    add(ids[i], new, 'its note says it replaces #%s (%s.zip)' % (i, ids[i]))
        m = REBUILT.match(new)
        if m and d.get('status') == 'live':
            base, k = m.group(1), int(m.group(2))
            for old in [base] + ['%s-%d' % (base, j) for j in range(2, k)]:
                add(old, new, 'rebuilt as %s.zip, live' % new)
    return edges

def final_successor(old, edges, recs):
    """Follows the newest successor (by recorded time) until one has none: the record that now carries the old one's work."""
    seen, cur, why = {old}, old, ''
    while edges.get(cur):
        nxt, w = max(edges[cur], key=lambda e: (recs[e[0]]['recorded'], e[0]))
        if nxt in seen:
            break
        why = why or w
        seen.add(nxt); cur = nxt
    return (cur, why) if cur != old else (None, '')

def mark_replaced():
    """Sets replaced_by and status "replaced" on each record not live whose work a newer record carries, so a rebuilt
    zip's predecessor is never treated as in flight again (zipcheck.others_pending). A record with no successor keeps
    its status (live, pending, or "withdrawn" per its release record). Returns [(path, record)] changed."""
    recs, paths = {}, {}
    for p in glob.glob(os.path.join(DIR, '*.json')):
        try:
            d = json.load(open(p))
        except (OSError, ValueError):
            continue
        n = os.path.splitext(os.path.basename(p))[0]
        recs[n], paths[n] = d, p
    edges = successors(recs)
    changed = []
    for old in sorted(edges):
        d = recs[old]
        if d.get('status') in ('live', 'replaced') or d.get('replaced_by'):
            continue
        new, why = final_successor(old, edges, recs)
        if not new:
            continue
        d['replaced_by'] = '%s.zip (derived by verify: %s)' % (new, why)
        d['status'] = 'replaced'
        json.dump(d, open(paths[old], 'w'), indent=1)
        changed.append((paths[old], d))
    return changed

def _label(f):
    return f'`{f}`' + (f' ({MIGRATION_NOTE})' if f.startswith(MIGRATIONS) else '')

def _git(*args):
    """A git command's output in the docs checkout, or '' when git isn't there (the tests' temporary folders)."""
    import subprocess
    try:
        return subprocess.run(['git', '-C', DOCS] + list(args), capture_output=True, text=True, timeout=60).stdout
    except (OSError, subprocess.SubprocessError):
        return ''

def _kept_rows(present):
    """The README's rows (zip -> line) for records committed in git but not checked out here: a sparse checkout
    (#1366, sm-deliveries-readme: send.py in a sparse checkout rewrote the README with only its own row, dropping 1117
    lines). Read from the README on disk, else as committed; a record deleted from git loses its row as before."""
    try:
        rel = os.path.relpath(DIR, DOCS).replace(os.sep, '/')
    except ValueError:
        return {}
    if rel.startswith('..'):
        return {}
    tracked = set()
    for line in _git('ls-tree', '--name-only', 'HEAD', rel + '/').splitlines():
        b = line.rsplit('/', 1)[-1]
        if b.endswith('.json'):
            tracked.add(b[:-5])
    gone = tracked - present
    if not gone:
        return {}
    p = os.path.join(DIR, 'README.md')
    text = open(p).read() if os.path.exists(p) else _git('show', 'HEAD:' + rel + '/README.md')
    rows = {}
    for line in text.splitlines():
        m = re.match(r'^\| `([^`]+)\.zip` \|', line)
        if m and m.group(1) in gone:
            rows[m.group(1)] = line
    return rows

def write_readme():
    """Rewrites deliveries/README.md from the records on disk, newest first; a record committed but not checked out
    (a sparse checkout) keeps its row as the README has it, in its place (#1366)."""
    rows = []
    present = set()
    for p in glob.glob(os.path.join(DIR, '*.json')):
        d = json.load(open(p))
        present.add(os.path.splitext(os.path.basename(p))[0])
        missing = [f for f, v in d['files'].items() if not v['live']]
        rows.append((d['recorded'], d, missing))
    kept = _kept_rows(present)
    L = ['# Deliveries', '', 'Decision 0145 §4. Every zip, what it was built on, and whether each file reached the live site byte for byte.',
         'Generated by `tools/page-audit/deliveries.py`; don\'t edit by hand. "Partial" means files still not uploaded.',
         f'Files under `{MIGRATIONS}` {MIGRATION_NOTE} (`deliveries/releases/<id>*.json`), else pending.', '',
         '| Zip | Built on | Status | Live in | Not live yet | What |', '|---|---|---|---|---|---|']
    made = []
    for _, d, missing in sorted(rows, key=lambda r: r[0], reverse=True):
        where = d['live_in'] or ('withdrawn as ' + d['withdrawn_as'] if d.get('withdrawn_as') else '')
        made.append(f'| `{d["zip"]}` | {d["built_on"]} | {d["status"]} | {where} | ' + ', '.join(_label(m) for m in missing[:5])
                    + (' …' if len(missing) > 5 else '') + f' | {d.get("note", "")} |')
    if kept:
        # the rows not checked out stay where the README has them; a record on disk replaces its own row in place, and
        # one the README doesn't have yet goes on top (newest first)
        mine = {re.match(r'^\| `([^`]+)\.zip` \|', r).group(1): r for r in made}
        p = os.path.join(DIR, 'README.md')
        old = [m.group(1) for m in (re.match(r'^\| `([^`]+)\.zip` \|', l) for l in
               (open(p).read() if os.path.exists(p) else '').splitlines()) if m]
        old = old or list(kept)
        placed = set(old)
        made = [mine[k] for k in mine if k not in placed] + [kept.get(k) or mine.get(k) for k in old if k in kept or k in mine]
    L += made
    open(os.path.join(DIR, 'README.md'), 'w').write('\n'.join(L) + '\n')

def main():
    ap = argparse.ArgumentParser()
    sp = ap.add_subparsers(dest='cmd', required=True)
    r = sp.add_parser('record'); r.add_argument('zip'); r.add_argument('--mirror', required=True); r.add_argument('--note')
    v = sp.add_parser('verify'); v.add_argument('--mirror', required=True); v.add_argument('--keep-claims', action='store_true')
    a = ap.parse_args()
    record(a) if a.cmd == 'record' else verify(a)

if __name__ == '__main__':
    main()
