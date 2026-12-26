#!/usr/bin/env python3
"""The integration map's check (decisions/0184 §3's note, Jason 2026-12-18; ticket #2271). Planning's Go requires a map; code checks it, not a session.

    python3 tools/page-audit/map_check.py handoffs/<ticket>-map.json --mirror <traverse-3way-sync checkout> [--zip release.zip] [--docs <repo>]

The map is handoffs/<ticket>-map.json, or handoffs/<ticket>-<part>-map.json for one part of a split release (MAP_RULE, #2624; fixed template; `--template` prints one):
  path[]       the page or endpoint end to end, each step {"kind": manifest|route|render|endpoint|library|table|file, "name": ...}
                 manifest  "<module>/<section>"  (a section key in app/admin/manifests.php, live or zip)
                 route/render/endpoint/library/file   a site path (app/..., website/..., trvgo/...), optionally "path:function"
                 table     a table name: must be created by code live keeps (a CREATE TABLE outside app/migrations/, live or zip)
  data[]       {"kind": "table"|"file", "name", "access": "read"|"write", "where": "live-code"|"zip"|"migration"|"live-db", "migration": "app/migrations/<file>.sql"}
               live-db: a table older than the migration log, known by its class in live's app/lib/staging-tables.php (decisions/0165 §3; #2372 move 23389)
                 where it lives on live. A table counts when code live keeps creates it, or a delivered migration (a deliveries/*.json record,
                 status live, that carried the named file) created it: migrations run at release, so the table is in live's database though live
                 keeps no app/migrations/. The Support blank page was not a missing table: code read the migration FILE at run time (the lint refuses that)
  reuse[]      "path:function" that exists on live or in the zip
  new[]        each item {"ref": "path:function" (or a .github/ or tools/ path), "kind": a releases/rules.json "new_kinds" key or "other",
                 "search": {"terms": [...], "over": ["decisions/", "tools/", ".github/", "live mirror"], "found": ["path[:line]", ...]}}: the R3 search the
                 item rests on (NEW-NEEDS-SEARCH, #2276). A bare "path:function" string carries no search and is refused. An item whose kind already
                 exists (a ping workflow, a dispatcher or sender, an intake path, a scheduler job overlapping a live one) is refused, naming the existing one.
                 A function ref must be in the zip; a .github/ or tools/ ref is repo-side and is not looked for in the zip
  done_when[]  {"page","account","width","element","expected","stage","tool"}; tool is in tools/page-audit/check-tools.json
Output: Go/No-go with the reason per item; exit 0 only for Go. Pure: reads the mirror and the zip, never the network.
"""
import argparse, fnmatch, json, os, re, sys, zipfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import next_step  # noqa: E402

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
# #2624: the one rule for where a release's map may live, read by send.py (preflight and release-send's door both run it) and by
# release_send.overlay_tests (what it lays over main's tree): handoffs/<ticket>-map.json, or handoffs/<ticket>-<part>-map.json for a
# split release (R3a-2a, R3a-2b each name their own). A name outside it is refused with MAP_RULE's words, before and after the push alike.
MAP_RULE = 'handoffs/<ticket>-map.json, or handoffs/<ticket>-<part>-map.json for one part of a split release'


def map_path_ok(name, ticket):
    """True when name is a map path this ticket's release may name (MAP_RULE)."""
    t = str(ticket or '').strip().lstrip('#')
    return bool(t.isdigit() and re.match(r'^handoffs/%s(-[a-z0-9]+)*-map\.json$' % t, str(name or '').strip()))


TO_MIRROR = {'app/': 'sync-app/', 'website/': 'sync-storage/', 'trvgo/': 'sync-trvgo/'}
KINDS = ('manifest', 'route', 'render', 'endpoint', 'library', 'table', 'file')
SEARCH_OVER = ['decisions/', 'tools/', '.github/', 'live mirror']
SEARCH_AREAS = (('decisions', 'decisions/'), ('tools', 'tools/'), ('.github', '.github/'), ('mirror', 'live mirror'))   # a "over" entry must contain the key
FILE_KINDS = ('route', 'render', 'endpoint', 'library', 'file')
TEMPLATE = {
    'ticket': 0,
    'path': [{'kind': 'manifest', 'name': '<module>/<section>'}, {'kind': 'render', 'name': 'app/admin/<file>.php'},
             {'kind': 'endpoint', 'name': 'website/api/<file>.php'}, {'kind': 'library', 'name': 'app/lib/<Class>.php'}, {'kind': 'table', 'name': '<table>'}],
    'data': [{'kind': 'table', 'name': '<table>', 'access': 'read|write', 'where': 'live-code|zip'}],
    'reuse': ['app/lib/<Class>.php:<function>'],
    'new': [{'ref': 'app/lib/<Class>.php:<function>', 'kind': 'other', 'search': {'terms': ['<what you grepped>'], 'over': SEARCH_OVER, 'found': ['<path:line each grep returned; [] if none>']}}],
    'done_when': [{'page': '/admin/<module>/<section>', 'account': 'executive', 'width': 1280, 'element': '<what to find>', 'expected': '<what it shows>', 'stage': 'Verify', 'tool': 'live-read:<option>'}],
}


class Tree:
    """Live (the mirror) with the zip laid over it, as site paths. Live keeps no app/migrations/ (its migrations run at release and go)."""
    def __init__(self, mirror, zpath=None):
        self.mirror = mirror
        self.zip = {}
        self._code = None
        self.tables = {}
        if zpath:
            with zipfile.ZipFile(zpath) as z:
                for n in z.namelist():
                    if not n.endswith('/') and n != 'release.json':
                        self.zip[n] = z.read(n).decode('utf-8', 'replace')

    def live_file(self, p):
        for k, v in TO_MIRROR.items():
            if p.startswith(k):
                return os.path.join(self.mirror, v + p[len(k):])
        return None

    def read(self, p):
        """(text, where) where is 'zip' or 'live' (None when absent); the zip's copy wins; app/migrations/ is never live."""
        if p in self.zip:
            return self.zip[p], 'zip'
        f = self.live_file(p)
        if f and os.path.isfile(f) and not p.startswith('app/migrations/'):
            return open(f, encoding='utf-8', errors='replace').read(), 'live'
        return None, None

    def code_files(self):
        if self._code is None:
            self._code = list(self._walk())
        return self._code

    def _walk(self):
        """Every site file's (path, text) that live keeps or the zip carries (php/js/mjs/py), zip's copy replacing live's."""
        seen = set()
        for p, t in self.zip.items():
            seen.add(p)
            if not p.startswith('app/migrations/'):   # live keeps none: code can't lean on them
                yield p, t
        for k, v in TO_MIRROR.items():
            base = os.path.join(self.mirror, v)
            for root, _, fs in os.walk(base):
                for f in fs:
                    if not f.endswith(('.php', '.js', '.mjs', '.py', '.json')):
                        continue
                    p = k + os.path.relpath(os.path.join(root, f), base).replace(os.sep, '/')
                    if p in seen or p.startswith('app/migrations/'):
                        continue
                    try:
                        yield p, open(os.path.join(root, f), encoding='utf-8', errors='replace').read()
                    except OSError:
                        pass


def has_function(text, fn):
    f = re.escape(fn)
    return bool(re.search(r'\bfunction\s+&?%s\s*\(|\b(?:const|let|var)\s+%s\b|[\'"]?\b%s[\'"]?\s*(?::|=)\s*(?:async\s+)?(?:function|\()|\bdef\s+%s\s*\(|\bconst\s+%s\b' % (f, f, f, f, f), text))


def split_ref(ref):
    p, _, fn = str(ref).partition(':')
    return p.strip(), fn.strip()


def table_where(tree, name):
    """('code'|'migration-only'|None, file): where a CREATE TABLE for `name` is, searched through live's code and the zip."""
    cache, key = tree.tables, name
    if key not in cache:
        pat = re.compile(r'CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?%s`?\s*\(' % re.escape(name), re.I)
        hit = None
        for p, t in tree.code_files():
            if pat.search(t):
                hit = p; break
        mig = next((p for p, t in tree.zip.items() if p.startswith('app/migrations/') and pat.search(t)), None)
        cache[key] = ('code', hit) if hit else (('migration-only', mig) if mig else (None, None))
    return cache[key]


REGISTER = 'app/lib/staging-tables.php'
REGISTER_CLASSES = ('RECORDS', 'MONEY', 'FOLLOWS', 'OWN', 'NEVER')   # decisions/0165 §3's five classes; FOLLOWS_LIKE patterns name no table


def registered(tree, name):
    """True when live's own register (the mirror's copy, never the zip's) names `name` in a class list: a table older than the migration
    log (qr_issued) is in live's database by this evidence, as the zip check's R14 keeps every table there."""
    if '_register' not in tree.tables:
        t = _live_text(tree, REGISTER) or ''
        names = set()
        for c in REGISTER_CLASSES:
            m = re.search(r'const\s+%s\s*=\s*\[(.*?)\];' % c, t, re.S)
            if m:
                names |= set(re.findall(r"'([A-Za-z0-9_]+)'", re.sub(r'/\*.*?\*/|//[^\n]*', '', m.group(1), flags=re.S)))
        tree.tables['_register'] = names
    return name in tree.tables['_register']


def delivered_migration(docs, path):
    """The delivery record (deliveries/*.json, status live) that carried this migration file, '' when none: migrations run at release, so a
    table a delivered migration created is in live's database even though live keeps no app/migrations/."""
    import glob
    for f in glob.glob(os.path.join(docs, 'deliveries', '*.json')):
        try:
            d = json.load(open(f, encoding='utf-8'))
        except (OSError, ValueError):
            continue
        if isinstance(d, dict) and d.get('status') == 'live' and path in (d.get('files') or {}):
            return os.path.basename(f)
    return ''


def new_kinds(docs):
    try:
        return json.load(open(os.path.join(docs, 'releases', 'rules.json'), encoding='utf-8')).get('new_kinds') or {}
    except (OSError, ValueError):
        return {}


def _live_text(tree, p):
    f = tree.live_file(p)
    return open(f, encoding='utf-8', errors='replace').read() if f and os.path.isfile(f) else None


def _words(s):
    s = re.sub(r'([a-z])([A-Z])', r'\1_\2', str(s))
    return {w for w in re.split(r'[^a-z0-9]+', s.lower()) if len(w) > 2 and w not in ('tick', 'job', 'new', 'app', 'lib', 'scripts', 'php', 'the', 'and')}


def existing_of(kind, spec, tree, docs):
    """[(name, where)] already there for a new_kinds entry: refs present on live (the mirror), files in this repo, or Scheduler::JOBS keys."""
    import glob
    e, out = spec.get('existing') or {}, []
    for r in e.get('refs') or []:
        p, fn = split_ref(r); text = _live_text(tree, p)
        if text is not None and (not fn or has_function(text, fn)):
            out.append((r, 'live mirror'))
    if e.get('docs_glob'):
        for f in sorted(glob.glob(os.path.join(docs, e['docs_glob']))):
            out.append((os.path.relpath(f, docs).replace(os.sep, '/'), 'this repo'))
    if e.get('jobs'):
        text = _live_text(tree, e['jobs']) or ''
        block = text.split('const JOBS', 1)[-1].split('const AUTO', 1)[0]
        for k in re.findall(r"^\s{4,12}'(\w+)'\s*=>\s*\[", block, re.M):
            out.append(('%s::JOBS[%s]' % (e['jobs'], k), 'live mirror'))
    return list(dict.fromkeys(out))


def kinds_of_new(ref, declared, kinds_reg):
    """The kinds a new item is: the one it declares plus any its function matches, or its path when it names a whole file (declaring "other" does not dodge)."""
    p, fn = split_ref(ref)
    got = {declared} if declared in kinds_reg else set()
    for k, spec in kinds_reg.items():
        if k.startswith('_'):
            continue
        d = spec.get('detect') or {}
        if (d.get('path_regex') and not fn and re.search(d['path_regex'], p)) or (fn and d.get('fn_regex') and re.search(d['fn_regex'], fn)):
            got.add(k)
    return sorted(g for g in got if not g.startswith('_'))


def new_item(item, tree, docs):
    """[(label, ok, reason)] for one new[] item: its R3 search, then whether its kind already exists."""
    reg = new_kinds(docs)
    if not isinstance(item, dict):
        ref = str(item)
        return [('new ' + ref, False, 'carries no search (a bare "path:function" string): every new item names the grep terms it ran over decisions/, tools/, .github/ and the live mirror, and what they returned (R3: never invent what is already set). Next: write it as {"ref", "kind", "search": {"terms", "over", "found"}} (python3 tools/page-audit/map_check.py --template), owner the builder, in Planning')]
    ref = str(item.get('ref', '')).strip(); label = 'new ' + ref
    if not ref:
        return [(label, False, 'a new item needs a "ref" (path:function, or a .github/ or tools/ path). Next: fix it in the map, owner the builder, in Planning')]
    out, s = [], item.get('search')
    p, fn = split_ref(ref)
    bad = ''
    if not isinstance(s, dict):
        bad = 'no "search" object'
    elif not [x for x in s.get('terms') or [] if str(x).strip()]:
        bad = 'search.terms is empty: name the grep terms you ran'
    elif not isinstance(s.get('found'), list):
        bad = 'search.found must be a list of what the grep returned (path:line each; [] when it returned nothing)'
    else:
        over = ' '.join(str(x).lower() for x in s.get('over') or [])
        lack = [a for k, a in SEARCH_AREAS if k not in over]
        if lack:
            bad = 'search.over leaves out %s: the search runs over %s' % (', '.join(lack), ', '.join(SEARCH_OVER))
        else:
            for f in s['found']:
                fp = str(f).split(':', 1)[0].strip()
                if fp and not (os.path.exists(os.path.join(docs, fp)) or (tree.live_file(fp) and os.path.exists(tree.live_file(fp)))):
                    bad = 'search.found cites %s, which is in neither this repo nor the live mirror' % fp
                    break
    if bad:
        return [(label, False, bad + ' (R3: never invent what is already set). Next: run the search and write it into the item, owner the builder, in Planning')]
    for k in kinds_of_new(ref, str(item.get('kind', '')), reg):
        spec = reg[k]
        mine = _words(fn or os.path.basename(p))
        hits = [(n, w) for n, w in existing_of(k, spec, tree, docs) if n != ref and n != p]
        if spec.get('mode') == 'overlap':
            hits = [(n, w) for n, w in hits if mine & _words(n.rsplit('[', 1)[-1])]
        if hits:
            first = hits[0][0]
            more = ', '.join(n for n, _w in hits[1:3])
            return [(label, False, '%s is %s, and %s already exists: %s (%s)%s. Next: reuse %s, rework in Planning, owner the builder' % (
                ref, spec.get('label', k), spec.get('label', k), first, hits[0][1], ('; also ' + more) if more else '', first))]
    if p.startswith(('.github/', 'tools/')):
        out.append((label, True, 'repo-side, searched (%d terms), no existing one of its kind' % len(s['terms'])))
    else:
        text = tree.zip.get(p)
        if text is None: out.append((label, False, '%s is not in the zip: a new item is built before Design' % p))
        elif fn and not has_function(text, fn): out.append((label, False, 'no %s in the zip\'s %s' % (fn, p)))
        else: out.append((label, True, 'in the zip, searched, no existing one of its kind'))
    return out


def judge(m, tree, tools_reg, docs=DOCS):
    """[(item, ok, reason)] for a loaded map."""
    out = []
    add = lambda item, ok, why: out.append((item, ok, why))
    if not isinstance(m, dict):
        return [('map', False, 'the map isn\'t a JSON object')]
    for key in ('path', 'data', 'reuse', 'new', 'done_when'):
        if not isinstance(m.get(key), list):
            add('map.' + key, False, 'the map has no "%s" list (the fixed template: map_check.py --template)' % key)
    if not m.get('path'):
        add('map.path', False, 'path[] is empty: a page or endpoint has a path end to end')
    for s in m.get('path') or []:
        k, n = (s.get('kind'), str(s.get('name', '')).strip()) if isinstance(s, dict) else (None, '')
        item = 'path %s %s' % (k, n)
        if k not in KINDS or not n:
            add(item, False, 'a step needs a kind (%s) and a name' % '|'.join(KINDS)); continue
        if k == 'manifest':
            mod, _, sec = n.partition('/')
            text, where = tree.read('app/admin/manifests.php')
            if text is None: add(item, False, 'app/admin/manifests.php is neither on live nor in the zip')
            elif re.search(r"'%s'\s*=>" % re.escape(sec), text) and re.search(r"'%s'\s*=>" % re.escape(mod), text): add(item, True, 'section in the manifests (%s)' % where)
            else: add(item, False, '"%s" is not a module/section in app/admin/manifests.php (%s): no admin page outside the manifests (R14)' % (n, where))
        elif k == 'table':
            w, f = table_where(tree, n)
            if w == 'code': add(item, True, 'created by %s' % f)
            elif (dm := delivered_migration(docs, str(s.get('migration', '')))) and s.get('migration'): add(item, True, 'created by delivered migration %s (%s): in live\'s database' % (s['migration'], dm))
            elif registered(tree, n): add(item, True, 'in live\'s database: classed in live\'s %s (decisions/0165 §3)' % REGISTER)
            elif w == 'migration-only': add(item, False, 'its only CREATE is in %s, a migration this release carries and no delivery has run yet: name a delivered one in "migration", or create the table in code live keeps' % f)
            else: add(item, False, 'no CREATE TABLE `%s` on live or in the zip, no delivered "migration" named for it, and no class in live\'s %s' % (n, REGISTER))
        else:
            p, fn = split_ref(n)
            text, where = tree.read(p)
            if text is None: add(item, False, '%s is not on live or in the zip' % p)
            elif fn and not has_function(text, fn): add(item, False, '%s (%s) has no %s' % (p, where, fn))
            else: add(item, True, '%s on %s' % (p, where))
    for d in m.get('data') or []:
        k, n = (d.get('kind'), str(d.get('name', '')).strip()) if isinstance(d, dict) else (None, '')
        item = 'data %s %s %s' % (k, n, (d or {}).get('access') if isinstance(d, dict) else '')
        if k not in ('table', 'file') or not n or d.get('access') not in ('read', 'write') or d.get('where') not in ('live-code', 'zip', 'migration', 'live-db'):
            add(item, False, 'data needs kind table|file, a name, access read|write and where live-code|zip|migration|live-db (where it lives on live)'); continue
        if k == 'table':
            w, f = table_where(tree, n)
            dm = delivered_migration(docs, str(d.get('migration', ''))) if d.get('migration') else ''
            if dm and w != 'code': add(item, True, 'created by delivered migration %s (%s): in live\'s database' % (d['migration'], dm))
            elif w != 'code' and registered(tree, n):
                if d['where'] == 'live-db': add(item, True, 'in live\'s database: classed in live\'s %s (decisions/0165 §3)' % REGISTER)
                else: add(item, False, 'no CREATE for it in code, but live\'s %s classes it: say where "live-db"' % REGISTER)
            elif d['where'] == 'live-db': add(item, False, 'says "live-db" but live\'s %s names no `%s`' % (REGISTER, n))
            elif w == 'migration-only': add(item, False, 'lives only in a migration (%s) that no delivery has run yet: name a delivered one in "migration", or create it in code live keeps' % f)
            elif w is None: add(item, False, 'no CREATE TABLE `%s` on live or in the zip, no delivered "migration" named for it, and no class in live\'s %s' % (n, REGISTER))
            else:
                lf = tree.live_file(f); lt = open(lf, encoding='utf-8', errors='replace').read() if lf and os.path.isfile(lf) else ''
                on_live = bool(re.search(r'CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?%s`?\s*\(' % re.escape(n), lt, re.I))   # live's own copy of that file, before the zip
                if d['where'] == 'zip' and on_live: add(item, False, 'says it is new in the zip but live\'s %s already creates it' % f); continue
                if d['where'] == 'live-code' and not on_live: add(item, False, 'says live already creates it but only the zip\'s %s does (new): say where "zip"' % f); continue
                add(item, True, 'created by %s' % f)
        else:
            text, where = tree.read(n)
            if text is None: add(item, False, '%s is not on live or in the zip' % n)
            elif (where == 'zip') != (d['where'] == 'zip'): add(item, False, 'says "%s" but it is in the %s' % (d['where'], where))
            else: add(item, True, '%s on %s' % (n, where))
    for r in m.get('reuse') or []:
        p, fn = split_ref(r); text, where = tree.read(p)
        if not fn: add('reuse ' + str(r), False, 'cite file:function')
        elif text is None: add('reuse ' + str(r), False, '%s is not on live or in the zip' % p)
        elif p in tree.zip and tree.live_file(p) and not os.path.isfile(tree.live_file(p)): add('reuse ' + str(r), False, '%s is new in the zip: list it under new[], not reuse[]' % p)
        elif not has_function(text, fn): add('reuse ' + str(r), False, 'no %s in %s' % (fn, p))
        else: add('reuse ' + str(r), True, 'found in %s' % where)
    for r in m.get('new') or []:
        out.extend(new_item(r, tree, docs))
    if not m.get('done_when'):
        add('done_when', False, 'a map with no done_when[]: a Done-when with no tool to run it is a No-go at Planning')
    for i, d in enumerate(m.get('done_when') or []):
        item = 'done_when[%d] %s' % (i, d.get('page', '') if isinstance(d, dict) else '')
        if not isinstance(d, dict): add(item, False, 'not an object'); continue
        miss = [k for k in ('page', 'account', 'width', 'element', 'expected', 'stage', 'tool') if d.get(k) in (None, '', [])]
        if miss: add(item, False, 'missing ' + ', '.join(miss)); continue
        if d['account'] not in tools_reg['accounts']: add(item, False, 'account %r is not one of %s' % (d['account'], ', '.join(tools_reg['accounts']))); continue
        if d['width'] not in tools_reg['widths']: add(item, False, 'width %r is not 1280 or 390' % d['width']); continue
        if d['stage'] not in tools_reg['stages']: add(item, False, 'stage %r is not one of %s' % (d['stage'], ', '.join(tools_reg['stages']))); continue
        if not str(d['page']).startswith('/'): add(item, False, 'page must be a path such as /admin/backoffice/support'); continue
        t = str(d['tool'])
        if t.startswith('live-read:') and t[10:] in tools_reg['live_read']: add(item, True, 'tool %s (live-read option)' % t)
        elif t in tools_reg['smoke']: add(item, True, 'tool %s (the site\'s smoke check)' % t)
        elif fnmatch.fnmatch(t, tools_reg['tests_glob']) and os.path.isfile(os.path.join(docs, t)): add(item, True, 'tool %s (test file)' % t)
        else: add(item, False, 'tool %r is not in tools/page-audit/check-tools.json (live-read:<option>, smoke, or an existing tools/*-tests/ file)' % t)
    return [(i, ok, w if ok else next_step.add('%s: %s' % (i, w), 'map_check').split(': ', 1)[1]) for i, ok, w in out]   # no dead ends: each No-go ends with its Next step


def check(map_path, mirror, zpath=None, docs=DOCS):
    """(go, [(item, ok, reason)]) for the map file."""
    try:
        m = json.load(open(map_path, encoding='utf-8'))
    except (OSError, ValueError) as e:
        return False, [('map', False, '%s can\'t be read as JSON (%s)' % (map_path, str(e)[:80]))]
    reg = json.load(open(os.path.join(HERE, 'check-tools.json'), encoding='utf-8'))
    res = judge(m, Tree(mirror, zpath), reg, docs)
    return all(ok for _i, ok, _w in res), res


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('map', nargs='?')
    ap.add_argument('--mirror', default='')
    ap.add_argument('--zip', default='')
    ap.add_argument('--docs', default=DOCS)
    ap.add_argument('--template', action='store_true')
    a = ap.parse_args(argv)
    if a.template:
        print(json.dumps(TEMPLATE, indent=2)); return 0
    if not a.map or not a.mirror:
        ap.error('a map file and --mirror')
    go, res = check(a.map, a.mirror, a.zip or None, a.docs)
    for item, ok, why in res:
        print('%s  %s: %s' % ('Go   ' if ok else 'No-go', item, why))
    print('Go' if go else 'No-go: %d item%s failed' % (sum(1 for r in res if not r[1]), '' if sum(1 for r in res if not r[1]) == 1 else 's'))
    return 0 if go else 1


if __name__ == '__main__':
    sys.exit(main())
