#!/usr/bin/env python3
"""The pages a changed file reaches (Piece 3, P3-1; handoffs/piece3-check.md §1.2 and gap G3): for each file a release
changes, the website/ pages that load it, directly or through the files between, on the live mirror.

    python3 tools/page-audit/reach.py --mirror <traverse-3way-sync checkout> app/lib/Orders.php website/js/tv-ask.js …

A file is reached by another when the other includes it by name (require, include, a script or stylesheet tag), names its
class (Class::, new Class, extends), or calls a function or global it defines (checkout.py's reach(): a class, or a
script's window globals). Walked back to the pages: website/*.php that aren't endpoints (api/, includes, _notes…), as
addresses the way Releases::pagesOf() writes them. The admin's sections are all drawn by website/admin/router.php, so a
file that reaches the router reaches "/admin/" (the check then looks at the sections its release names). Prints JSON:
{"pages": [nearest first], "expected": [within NEAR steps], "steps": {page: n}, "by_file": {...}}. Read only.
"""
import argparse, json, os, re, sys
from collections import defaultdict, deque

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from checkout import site_files, reach as defines  # noqa: E402  the mirror's files, and what each defines (shared)

USE = re.compile(r'([A-Za-z_$][\w$]*)\s*(?:\(|::|\.[A-Za-z_$])|\b(?:new|extends|instanceof|implements)\s+([A-Za-z_]\w*)')   # a name used: called, Class::, global.x, new/extends
FUNC = re.compile(r'^\s*function\s+([A-Za-z_]\w*)\s*\(', re.M)   # a PHP file's top-level functions (app/ui/*.php's tv_… parts)
COMMENTS = re.compile(r'/\*.*?\*/|(?<![:\'"\w])//[^\n]*|^\s*#[^\n]*', re.S | re.M)   # a name in a comment isn't a use
LOAD = re.compile(r'(?:require|include)(?:_once)?\b[^;]*?[\'"]([^\'"]+\.php)[\'"]|<script[^>]+src=[\\]?[\'"]([^\'"?]+\.js)|href=[\\]?[\'"]([^\'"?]+\.css)')   # what a file loads (never a plain link to a page)
tail2 = lambda p: '/'.join(p.split('/')[-2:])
NOT_PAGE = re.compile(r'^website/(?:.*/)?(?:api|includes|_[a-z]+)/|^website/.*\.(?!php$)[a-z]+$|(?:^|/)api\.php$')   # endpoints (api/, admin/api.php) aren't pages

def page_url(p):
    if not p.startswith('website/') or not p.endswith('.php') or NOT_PAGE.search(p):
        return None
    return '/' + re.sub(r'(^|/)index\.php$', r'\1', p[len('website/'):])

def index(mirror):
    texts = {}
    for p, full in site_files(mirror):
        try:
            texts[p] = open(full, encoding='utf-8', errors='replace').read()
        except Exception:
            continue
    for root in ('website',):   # stylesheets are loaded by name too
        base = os.path.join(mirror, 'sync-storage')
        for r, ds, fs in os.walk(base):
            for f in fs:
                if f.endswith('.css'):
                    p = 'website/' + os.path.relpath(os.path.join(r, f), base).replace(os.sep, '/')
                    texts.setdefault(p, '')
    code = {p: COMMENTS.sub(' ', t) for p, t in texts.items()}
    words = {p: {a or b for a, b in USE.findall(c)} for p, c in code.items()}
    def resolve(p, php, url):
        if php:   # __DIR__ . '/../lib/X.php', or a path relative to the file's folder
            r = os.path.normpath(os.path.join(os.path.dirname(p), php.lstrip('/') if not php.startswith('/') else php[1:]))
            return r.replace(os.sep, '/')
        return 'website/' + url.lstrip('/')   # a script's or stylesheet's address on the site
    loads = {p: {resolve(p, x, y or z) for x, y, z in LOAD.findall(c)} for p, c in code.items()}
    names = {}   # file -> the names others reach it by
    for p, t in texts.items():
        lang, owner = defines(p, t)
        n = set()
        if lang == 'php':
            if owner:
                n.add(owner)
            else:
                n |= set(FUNC.findall(t))
        elif lang == 'js' and owner:
            n |= set(owner)
        names[p] = {x for x in n if len(x) >= 4} if not p.startswith('website/') or p.endswith('.js') else ({owner} if lang == 'php' and owner else set())
        # short names (e, h, get) collide across files; a page's own helper functions are reached only by loading the page
    used_by = defaultdict(set)   # file -> files that use it
    for p in texts:
        w, ld = words[p], loads[p]
        for q in texts:
            if q == p:
                continue
            if (names[q] and names[q] & w) or q in ld:
                used_by[q].add(p)
    return texts, used_by

def pages_of(path, used_by):
    """{page: steps from the changed file} (a page's own file is 0 steps; through one file between, 2)."""
    seen, q, out = {path: 0}, deque([path]), {}
    while q:
        f = q.popleft()
        u = page_url(f)
        if u and u not in out:
            out[u] = seen[f]
        for g in used_by.get(f, ()):
            if g not in seen:
                seen[g] = seen[f] + 1
                q.append(g)
    return out

def chunks(text):
    """A PHP functions file split by its top-level functions: {name: its text up to the next one}, '' for the rest (the
    file's own top-level code). For the narrowed reach below."""
    code = COMMENTS.sub(' ', text)
    ms = list(FUNC.finditer(code))
    out = {'': code[:ms[0].start()] if ms else code}
    for i, m in enumerate(ms):
        out[m.group(1)] = code[m.start():ms[i + 1].start() if i + 1 < len(ms) else len(code)]
    return out

def changed_functions(old, new):
    """The functions a release changes in a functions file (no class), closed over the file's own calls (a function that
    calls a changed one is changed too); None when the file's top-level code changes, or a function is added or removed
    at the top level in a way that changes what loading it does (then every page that loads it is reached, as before)."""
    a, b = chunks(old), chunks(new)
    if re.sub(r'\s+', ' ', a.get('', '')).strip() != re.sub(r'\s+', ' ', b.get('', '')).strip():
        return None
    norm = lambda t: re.sub(r'\s+', ' ', t or '').strip()
    changed = {n for n in set(a) | set(b) if n and norm(a.get(n)) != norm(b.get(n))}
    grew = True
    while grew:
        grew = False
        for n, body in b.items():
            if n and n not in changed and any(re.search(r'\b' + re.escape(c) + r'\s*\(', body) for c in changed):
                changed.add(n); grew = True
    return changed

def pages_of_changed(path, used_by, texts, new_text):
    """pages_of, narrowed for a functions file the release changes (Jason, 2026-11-28: "if every release checks every
    unaffected page that really slows down the process"; the CEO's order: a shared shell file counts only for pages whose
    rendering it changes). Only the files that call a changed function are walked from; a page that loads the file for
    another of its functions isn't reached (#329 and #330: admin-dashboard.php's tv_admin_status changed, and people.php,
    which loads it through section-rails.php only for tv_admin_counts, was looked at and blocked)."""
    old = texts.get(path)
    if old is None or new_text is None or not path.endswith('.php') or defines(path, old)[1]:
        return pages_of(path, used_by)   # a new file, a class, a script: as before
    changed = changed_functions(old, new_text)
    if changed is None:
        return pages_of(path, used_by)
    out = {}
    u = page_url(path)
    if u:
        out[u] = 0
    if not changed:
        return out
    pat = re.compile(r'\b(?:' + '|'.join(re.escape(c) for c in sorted(changed)) + r')\s*\(')
    for g in used_by.get(path, ()):
        if pat.search(COMMENTS.sub(' ', texts.get(g, ''))):
            for v, n in pages_of(g, used_by).items():
                out[v] = min(n + 1, out.get(v, n + 1))
    return out

NEAR = 2   # a page this close is expected to change; farther ones are looked at, and a change there is drift (piece3-check.md §2.4)

SHARED = 0.5   # a changed file within NEAR of this share of the site's pages is one nearly every page loads: it draws none

CAP = 40   # pages a run looks at (the minutes' budget, DB4)

# Look only where it matters (decisions/0179's note of 2026-12-02, order 2; the CEO's order of 2026-12-03 from Jason): a
# release whose files draw no page (backend only: app/lib/, app/scripts/, app/migrations/, app/data/, the endpoints) skips
# the browser looks at the pages its code reaches; its code tests decide it. The access and 0066 check stays on every
# release, as small as it can be while every role still looks: one public, one member and one admin page (ACCESS_PAGES),
# each advocate signing in as before, so a page that opens for an account that shouldn't see it, another account's details
# or a held name still blocks. #383, #386 and #388, all backend, walked 206 to 280 views (15 to 23 minutes) a look.
ACCESS_PAGES = ['/', '/dashboard.php', '/admin/']
SHARED_MIN = 20   # a file is shared only when it reaches at least this many pages as well as SHARED of them
VIEW = re.compile(r'^(?:app/ui/|app/admin/|trvgo/|website/(?!api/|admin/api\.php$|(?:.*/)?api/).+\.(?:php|js|css|html)$)')

def draws_pages(files):
    """Does any of a release's files draw a page: a page itself, its scripts or styles, the UI parts, the admin's sections,
    the FAQ? Endpoints, libraries, scripts, migrations and data don't."""
    return any(VIEW.match(f) for f in files)

DW_KEYS = ('shows', 'absent', 'selector')
DW_WHO = re.compile(r'^(guest|new|member|contributor|steward|client|owner|manager|accountant|sales|viewer|executive|ops-staff)$')

def done_when_checks(rel):
    """release.json's "done_when": the ticket's Done when as checks the look runs on staging (queue move 25, part c). Each
    {"page": "/admin/…", "shows": "words on the page"} or "absent": "words that must be gone" or "selector": "a CSS selector
    drawn and visible", with "size": "desktop" | "phone" | "both" (default both), "who": an advocate's account key (guest,
    member, owner, executive, …; default any) and "what": the Done-when line it checks. Malformed entries are dropped and
    send.py refuses them first."""
    out = []
    for c in rel.get('done_when') or []:
        if not isinstance(c, dict):
            continue
        page = str(c.get('page') or '')
        kinds = [k for k in DW_KEYS if str(c.get(k) or '').strip()]
        size = str(c.get('size') or 'both')
        who = str(c.get('who') or '')
        if not re.fullmatch(r'/[^\s#]{0,300}', page) or len(kinds) != 1 or size not in ('both', 'desktop', 'phone') or (who and not DW_WHO.match(who)):
            continue
        out.append({'page': page, kinds[0]: str(c[kinds[0]]).strip()[:300], 'size': size, 'who': who, 'what': str(c.get('what') or '').strip()[:300]})
    return out[:20]

def done_when_problems(rel):
    """Why release.json's "done_when" is refused ('' when it's fine or absent): send.py's check."""
    raw = rel.get('done_when')
    if raw is None:
        return ''
    if not isinstance(raw, list) or not raw:
        return '"done_when" is a list of checks: [{"page": "/…", "shows" | "absent" | "selector": "…", "what": "the Done-when line"}]'
    ok = done_when_checks(rel)
    tests = [c for c in raw if isinstance(c, dict) and re.fullmatch(r'tools/[\w-]+-tests/[\w.-]+\.(php|py|mjs|cjs)', str(c.get('test') or '').strip())]   # #2067: a named test
    if any(not str(c.get('what') or '').strip() for c in tests):
        return 'each "done_when" check says which Done-when line it checks ("what")'
    if len(ok) + len(tests) != len(raw):
        return '%d of its %d "done_when" checks are malformed: each names a "page" (a path), exactly one of shows, absent or selector, and maybe "size" (desktop, phone, both) and "who" (an advocate\'s account key), or a "test" (tools/…-tests/….php)' % (len(raw) - len(ok) - len(tests), len(raw))
    if any(not c['what'] for c in ok):
        return 'each "done_when" check says which Done-when line it checks ("what")'
    return ''

def new_sections(mirror, pages, rel):
    """Pages new in a release (#280): an /admin/<module>/<section> whose section isn't in the live manifest, plus the
    release.json's "new_pages". The before look of such a page is a fallback page, never its own before."""
    out = [x for x in rel.get('new_pages') or [] if isinstance(x, str)]
    try:
        live = open(os.path.join(mirror, 'sync-app/admin/manifests.php'), encoding='utf-8', errors='replace').read()
    except OSError:
        return out   # no manifest to read: only what the release names
    for u in pages:
        m = re.match(r'/admin/[a-z0-9_-]+/([a-z0-9_-]+)(?:/|$)', u)
        if m and not re.search(r"""['"]%s['"]""" % re.escape(m.group(1)), live):
            out.append(u)
    return list(dict.fromkeys(out))

DIFF_TEXT = re.compile(r'\.(php|js|mjs|css|html?|svg)$', re.I)
DIFF_ROOTS = (('website/', 'sync-storage/'), ('app/', 'sync-app/'), ('trvgo/', 'sync-trvgo/'))

def release_diff(mirror, z, files, cap=6000):
    """The release's own changed lines against the live mirror (ticket #1123, "cause, not page"; Jason, 2026-11-28 and
    2026-12-11): {"added": [[file, line]], "removed": [[file, line]]}, a line being one the other side doesn't hold at
    all (stripped). beforeafter.mjs compare() blocks only on what these lines cause; a finding whose evidence is in the
    live source already, and not here, is older and goes to the audit."""
    out = {'added': [], 'removed': []}
    for f in files:
        if not DIFF_TEXT.search(f):
            continue
        new = z.read(f).decode('utf-8', 'replace').splitlines()
        old = []
        for a, b in DIFF_ROOTS:
            if f.startswith(a):
                try:
                    old = open(os.path.join(mirror, b + f[len(a):]), encoding='utf-8', errors='replace').read().splitlines()
                except Exception:
                    old = []
        o, n = {l.strip() for l in old}, {l.strip() for l in new}
        out['added'] += [[f, l[:600]] for l in dict.fromkeys(x.strip() for x in new) if l and l not in o]
        out['removed'] += [[f, l[:600]] for l in dict.fromkeys(x.strip() for x in old) if l and l not in n]
    return {k: v[:cap] for k, v in out.items()}


def for_release(mirror, zpath):
    """A release zip's pages and expected list for beforeafter.mjs: its own pages (Releases::pagesOf's rule, with / and
    /faq.php), the pages its files reach (nearest first), and every address its release.json's changes name; an admin
    section is named by its address there (the router draws them all). Expected: its own pages, the near reach, the
    addresses it names, and its "also_changes" (with their reasons). Drawn: the same, less the near reach of a shared file
    (one within NEAR of SHARED of the site's pages): the pages this release's own files draw, where a timeout still blocks."""
    import zipfile
    z = zipfile.ZipFile(zpath)
    files = [n for n in z.namelist() if not n.endswith('/') and n != 'release.json']
    rel = json.loads(z.read('release.json')) if 'release.json' in z.namelist() else {}
    dw = done_when_checks(rel)   # the ticket's Done-when checks (queue move 25, part c): their pages are always looked at
    # #2067: the ticket's own Done when (the site sends it with the dispatch, DONE_WHEN), read into checks as well: its
    # staging-checkable items pass before publish (0183 §2); its tests run against the mirror with the zip laid over it
    import donewhen
    dwt, tests, live = donewhen.checks_for(os.environ.get('DONE_WHEN', ''), rel, donewhen.sections(mirror))
    have = {(c['page'], c.get('shows', ''), c.get('absent', ''), c.get('selector', '')) for c in dw}
    dw = (dw + [c for c in dwt if (c['page'], c.get('shows', ''), '', '') not in have])[:20]
    dwp = list(dict.fromkeys(c['page'] for c in dw))
    dwx = {'done_tests': tests, 'done_live': live, 'done_text': os.environ.get('DONE_WHEN', '')[:2000]}
    if not draws_pages(files):   # backend only (order 2): the access and 0066 look only, and the Done-when checks' pages
        return list(dict.fromkeys(dwp + ACCESS_PAGES)), {'pages': dwp, 'drawn': dwp, 'shared': [], 'also_changes': [], 'canaries': [], 'files': files, 'backend_only': True, 'access_pages': list(ACCESS_PAGES), 'done_when': dw, **dwx}
    # the pages this release's own page files render (the CEO's order of 2026-12-03, from Jason, after C's look walked 218
    # views in 33 minutes): only its page files decide where the look goes, never a library or endpoint it also changes, and
    # only the pages within NEAR steps of them; a file nearly every page loads (tv-ask.js, the shell) adds none of its pages
    # (its own pages, what the release names and the access pages are looked at). The access pages stay on every release.
    own = ['/'] + (['/faq.php'] if any(f == 'app/ui/faq.md' or f.startswith('app/ui/faq/') for f in files) else []) + [u for u in (page_url(f) for f in files) if u]
    named = []
    for c in rel.get('changes') or []:
        w = str(c.get('where') or '')
        m = re.match(r'https://(?:traversence\.com|staging\.trvgo\.us)(/[^\s#]*)', w)
        if m and not m.group(1).startswith('/faq.php'):
            named.append(m.group(1))
    texts, used_by = index(mirror)
    total = len({u for u in (page_url(p) for p in texts) if u}) or 1
    best, shared = {}, []
    for f in files:
        if not VIEW.match(f):
            continue
        reached = pages_of_changed(f, used_by, texts, z.read(f).decode('utf-8', 'replace'))
        near = {u: n for u, n in reached.items() if n <= NEAR}
        if len(near) >= max(SHARED * total, SHARED_MIN):   # nearly every page, and many of them
            shared.append(f)
            continue
        for u, n in near.items():
            best[u] = min(n, best.get(u, n))
    reach_order = [u for u in sorted(best, key=lambda u: (best[u], u)) if u not in ('/admin/router.php', '/business/router.php')]
    also = [x for x in rel.get('also_changes') or [] if isinstance(x, dict) and x.get('page') and x.get('why')]
    expected = list(dict.fromkeys(own + dwp + named + reach_order))
    new_pages = new_sections(mirror, expected, rel)
    pages = list(dict.fromkeys(expected + ACCESS_PAGES))[:CAP]
    drawn = list(dict.fromkeys(expected + [x['page'] for x in also]))
    return pages, {'pages': expected, 'drawn': drawn, 'shared': shared, 'also_changes': also, 'canaries': [], 'files': files, 'access_pages': list(ACCESS_PAGES), 'done_when': dw, 'new_pages': new_pages, **dwx}

# ---- the fence (P3-6; decisions/0179's note "agents work on the backend first", Jason, 2026-11-26) -------------------------
# Backend: every /admin/ page and its parts, the site's internal code and the workers, where a change reaches no public page
# ("Admin does count for backend"). Front end: any page a visitor, member or business sees. A migration that only adds
# (CREATE TABLE IF NOT EXISTS, a guarded ADD) is backend; one that writes or changes rows or columns isn't proved backend.
WRITES = re.compile(r'\b(UPDATE|DELETE|DROP|MODIFY|RENAME|TRUNCATE|CHANGE|INSERT|REPLACE)\b', re.I)

def public(urls):
    return sorted(u for u in urls if not u.startswith('/admin'))

def fence_one(path, used_by, texts, new_text=None):
    """[] when the file stays in the backend, else the public pages it reaches (or why it isn't proved backend)."""
    if path.startswith(('website/admin/', 'app/admin/', 'workers/')):
        return []
    if path.startswith('app/migrations/'):
        sql = re.sub(r'--[^\n]*|/\*.*?\*/', ' ', new_text or texts.get(path, ''), flags=re.S)
        sql = re.sub(r'\bON\s+(UPDATE|DELETE)\b|\bDUPLICATE\s+KEY\s+UPDATE\b', ' ', sql, flags=re.I)
        m = WRITES.search(sql)
        return ['(a migration that ' + m.group(1).upper() + 's: rows or columns a public page may read)'] if m else []
    if path.startswith('trvgo/'):
        return ['(trvgo.us: public by definition)']
    if path.startswith('website/') and not path.endswith(('.js', '.css')):
        u = page_url(path)
        return [u or '/' + path[len('website/'):]]   # a public page or endpoint itself
    if path not in texts:   # a new file: it reaches pages only through its callers, which the release carries or the mirror has
        return []
    return public(pages_of(path, used_by))

def fence(mirror, files, new_texts=None):
    """{file: [public pages or reasons]} for the files that leave the backend (empty: all backend)."""
    texts, used_by = index(mirror)
    out = {}
    for f in files:
        r = fence_one(f, used_by, texts, (new_texts or {}).get(f))
        if r:
            out[f] = r[:8]
    return out

def fence_map(mirror):
    """The live mirror's backend-only files (for the site's check at the brief, carried in gauges.json as "fence")."""
    texts, used_by = index(mirror)
    back = sorted(p for p in texts if (p.startswith('app/') or p.startswith('website/')) and not fence_one(p, used_by, texts))
    return back

def main():
    ap = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    ap.add_argument('--mirror', required=True)
    ap.add_argument('--zip', help='a release zip: write its pages and expected list (beforeafter.mjs\'s inputs)')
    ap.add_argument('--out-pages', default='ba-pages.json')
    ap.add_argument('--out-expected', default='ba-expected.json')
    ap.add_argument('--fence-zip', help='P3-6: does a release zip stay in the backend? prints what leaves it; exit 1 if anything does')
    ap.add_argument('--fence-map', help='P3-6: write the mirror\'s backend-only files here (site-audit/results/fence.json)')
    ap.add_argument('files', nargs='*')
    a = ap.parse_args()
    if a.fence_map:
        import datetime
        back = fence_map(a.mirror)
        json.dump({'at': datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'), 'backend': back}, open(a.fence_map, 'w'), indent=0)
        print(f'{len(back)} backend-only files')
        return
    if a.fence_zip:
        import zipfile
        z = zipfile.ZipFile(a.fence_zip)
        names = [n for n in z.namelist() if not n.endswith('/') and n != 'release.json']
        out = fence(a.mirror, names, {n: z.read(n).decode('utf-8', 'replace') for n in names if n.endswith('.sql')})
        print(json.dumps({'backend': not out, 'front': out}, indent=1))
        sys.exit(1 if out else 0)
    if a.zip:
        pages, exp = for_release(a.mirror, a.zip)
        import zipfile
        exp['diff'] = release_diff(a.mirror, zipfile.ZipFile(a.zip), exp.get('files') or [])   # its own changed lines (#1123)
        json.dump(pages, open(a.out_pages, 'w'), indent=1)
        json.dump(exp, open(a.out_expected, 'w'), indent=1)
        print(f'{len(pages)} pages to look at, {len(exp["pages"])} expected to change')
        return
    _, used_by = index(a.mirror)
    by = {f: pages_of(f, used_by) for f in a.files}
    best = {}
    for d in by.values():
        for u, n in d.items():
            best[u] = min(n, best.get(u, n))
    order = sorted(best, key=lambda u: (best[u], u))
    print(json.dumps({'pages': order, 'expected': [u for u in order if best[u] <= NEAR], 'steps': best,
                      'by_file': {f: sorted(d, key=lambda u: (d[u], u)) for f, d in by.items()}}, indent=1))

if __name__ == '__main__':
    main()
