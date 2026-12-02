**tools/page-audit/deliveries.py**

```python
#!/usr/bin/env python3
"""The delivery and release log (decision 0145 §4, Phase 1).

    python3 tools/page-audit/deliveries.py record <build.zip> --mirror <checkout> [--note "what it does"]
    python3 tools/page-audit/deliveries.py verify --mirror <checkout>

record: writes deliveries/<zip name>.json with each file's SHA-256 and the sync it was built on, status "pending".
verify: for every pending delivery, compares each file with the live mirror. All match: "live", with the sync that
        brought it. Some match: "partial", listing the files still missing (a missed upload). Then rewrites
        deliveries/README.md, newest first. Then releases the check-out claims (decisions/0161 §6) of every release now
        live and reports lapsed ones (`checkout.py release-live`), unless --keep-claims (the scheduled audit does that
        step itself, after its commit, so a claim made meanwhile is never overwritten).
        Files under app/migrations/ are never compared with the mirror: a migration runs once and is deleted, so it
        never reaches the mirror. Such a file can't be checked from the mirror; it is live per the release record
        (deliveries/releases/<id>*.json whose zip is this delivery and whose state is live), else pending.
"""
import argparse, datetime, glob, hashlib, json, os, sys, zipfile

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

def verify(a):
    s = sync_of(a.mirror)
    for p in sorted(glob.glob(os.path.join(DIR, '*.json'))):
        d = json.load(open(p))
        if d['status'] == 'live':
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
        json.dump(d, open(p, 'w'), indent=1)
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

def _label(f):
    return f'`{f}`' + (f' ({MIGRATION_NOTE})' if f.startswith(MIGRATIONS) else '')

def write_readme():
    rows = []
    for p in glob.glob(os.path.join(DIR, '*.json')):
        d = json.load(open(p))
        missing = [f for f, v in d['files'].items() if not v['live']]
        rows.append((d['recorded'], d, missing))
    L = ['# Deliveries', '', 'Decision 0145 §4. Every zip, what it was built on, and whether each file reached the live site byte for byte.',
         'Generated by `tools/page-audit/deliveries.py`; don\'t edit by hand. "Partial" means files still not uploaded.',
         f'Files under `{MIGRATIONS}` {MIGRATION_NOTE} (`deliveries/releases/<id>*.json`), else pending.', '',
         '| Zip | Built on | Status | Live in | Not live yet | What |', '|---|---|---|---|---|---|']
    for _, d, missing in sorted(rows, key=lambda r: r[0], reverse=True):
        L.append(f'| `{d["zip"]}` | {d["built_on"]} | {d["status"]} | {d["live_in"]} | ' + ', '.join(_label(m) for m in missing[:5])
                 + (' …' if len(missing) > 5 else '') + f' | {d.get("note", "")} |')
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
```

**tools/page-audit/test_deliveries.py**

```python
#!/usr/bin/env python3
"""Tests for deliveries.py verify: app/migrations/ files are live only per the release record, never from the mirror.

    python3 tools/page-audit/test_deliveries.py
"""
import hashlib, importlib.util, json, os, shutil, tempfile, types, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location('deliveries', os.path.join(HERE, 'deliveries.py'))
deliveries = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deliveries)

MIG = 'app/migrations/2024_01_add_col.php'
PHP = 'app/src/Page.php'
NOTE = "can't be checked from the mirror; live per the release record"

class VerifyMigrations(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.dir = os.path.join(self.tmp, 'deliveries')
        self.mirror = os.path.join(self.tmp, 'mirror')
        os.makedirs(os.path.join(self.dir, 'releases'))
        os.makedirs(self.mirror)
        self._dir = deliveries.DIR
        deliveries.DIR = self.dir

    def tearDown(self):
        deliveries.DIR = self._dir
        shutil.rmtree(self.tmp)

    def deliver(self, name, files):
        d = {'zip': name + '.zip', 'built_on': 'abc init', 'recorded': '2024-01-01 00:00 UTC', 'note': '',
             'status': 'pending', 'live_in': '',
             'files': {f: {'sha256': hashlib.sha256(b).hexdigest(), 'live': False} for f, b in files.items()}}
        json.dump(d, open(os.path.join(self.dir, name + '.json'), 'w'))

    def mirror_file(self, f, body):
        top, _, rest = f.partition('/')
        p = os.path.join(self.mirror, deliveries.MAP[top], rest)
        os.makedirs(os.path.dirname(p), exist_ok=True)
        open(p, 'wb').write(body)

    def release(self, rid, zipname, state):
        json.dump({'id': rid, 'zip': zipname, 'state': state},
                  open(os.path.join(self.dir, 'releases', '%s-r.json' % rid), 'w'))

    def verify(self):
        deliveries.verify(types.SimpleNamespace(mirror=self.mirror, keep_claims=True))

    def load(self, name):
        return json.load(open(os.path.join(self.dir, name + '.json')))

    def test_migration_only_without_record_stays_pending(self):
        self.deliver('b1', {MIG: b'<?php // m'})
        self.verify()
        d = self.load('b1')
        self.assertEqual(d['status'], 'pending')
        self.assertFalse(d['files'][MIG]['live'])
        self.assertEqual(d['files'][MIG]['check'], NOTE)
        self.assertEqual(d['live_in'], '')

    def test_migration_never_live_from_mirror(self):
        self.deliver('b2', {MIG: b'<?php // m'})
        self.mirror_file(MIG, b'<?php // m')   # byte-identical in the mirror: must still not count
        self.verify()
        d = self.load('b2')
        self.assertEqual(d['status'], 'pending')
        self.assertFalse(d['files'][MIG]['live'])

    def test_release_record_not_live_is_pending(self):
        self.deliver('b3', {MIG: b'<?php // m'})
        self.release(7, 'b3.zip', 'pending')
        self.release(8, 'other.zip', 'live')
        self.verify()
        self.assertEqual(self.load('b3')['status'], 'pending')

    def test_migration_only_live_per_release_record(self):
        self.deliver('b4', {MIG: b'<?php // m'})
        self.release(12, 'b4.zip', 'live')
        self.verify()
        d = self.load('b4')
        self.assertEqual(d['status'], 'live')
        self.assertTrue(d['files'][MIG]['live'])
        self.assertEqual(d['files'][MIG]['check'], NOTE)
        self.assertIn('Release #12', d['live_in'])

    def test_mixed_partial_until_release_record_live(self):
        self.deliver('b5', {PHP: b'<?php echo 1;', MIG: b'<?php // m'})
        self.mirror_file(PHP, b'<?php echo 1;')
        self.verify()
        d = self.load('b5')
        self.assertEqual(d['status'], 'partial')
        self.assertTrue(d['files'][PHP]['live'])
        self.assertFalse(d['files'][MIG]['live'])
        self.assertNotIn('check', d['files'][PHP])

        self.release(13, 'b5.zip', 'live')
        self.verify()
        d = self.load('b5')
        self.assertEqual(d['status'], 'live')
        self.assertTrue(d['files'][MIG]['live'])

    def test_readme_shows_note_for_pending_migration(self):
        self.deliver('b6', {MIG: b'<?php // m'})
        self.verify()
        readme = open(os.path.join(self.dir, 'README.md')).read()
        self.assertIn('`%s` (%s)' % (MIG, NOTE), readme)

    def test_non_migration_mismatch_still_pending(self):
        self.deliver('b7', {PHP: b'<?php echo 1;'})
        self.mirror_file(PHP, b'<?php echo 2;')
        self.verify()
        d = self.load('b7')
        self.assertEqual(d['status'], 'pending')
        self.assertFalse(d['files'][PHP]['live'])

if __name__ == '__main__':
    unittest.main()
```

**Draft: the session must still run, test and zip-check this.**

To run: `python3 tools/page-audit/test_deliveries.py`

Behaviour changes to check:
- Migration files now count toward the delivery's status. A delivery whose other files match the mirror stays **partial** until its release record is live. Before, migrations were assumed live.
- A delivery that holds only migrations no longer goes live just because it has no files to compare.
- Deliveries already marked `live` are skipped as before, so existing records are untouched.