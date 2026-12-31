#!/usr/bin/env python3
"""The zip check (decision 0145, Phase 1): run before a zip is sent.

    python3 tools/page-audit/zipcheck.py <build.zip> --mirror <traverse-3way-sync checkout>

Lays the zip's files (website/, app/, trvgo/) over a copy of the live mirror and runs every code check on the result.
Reports only what the zip makes worse: new failures that weren't on the live site already. Also lists each file as
changed, unchanged (identical to live: leave it out of the zip) or new, and what it was built against. Exits 1 if a
blocking rule (RULES[...][1]) gets a new failure, so a broken zip can't go out.

Earlier work kept (Jason, 2026-11-10: "make it where previous work is never omitted and new creations try to replace over
it"): every function, constant and FAQ question on the live site must still be in the file the zip replaces it with. A
change extends or replaces in place; dropping one blocks the zip unless it's named with --drops (only with Jason's OK,
said in the delivery note). Each changed file also shows how many live lines it changes or removes.

Current first (Jason, 2026-11-11: "be sure you are checking main and faq before rendering zip files so we dont keep
overwriting other sessions"): it fetches the mirror and blocks when the checkout is behind its main (a newer sync is
there: rebuild on it), and blocks when another session's zip that isn't live yet carries one of this zip's files (most
often faq.md): wait for its upload and sync, then rebuild on the live copy. --allow-pending names such zips once checked.
In flight means a pending delivery record in this copy, on main or on a branch pushed in the last two days, or another
session's claim on main naming a release not yet live, whatever its functions or kind (2026-11-23: #270, checked from
its branch, didn't see #269's record on the board's branch and overwrote three of its files; test_zipcheck_inflight.py).

Lines added live since (the session manager, 2026-11-18, after 3f's faq.md took out 16 lines #147 put live while 3f
waited): a zip sent earlier is checked again before it's merged. Its base is the sync its delivery record says it was
built on; each of its files is compared with that base and with the newest sync, and a line another release put live
after the base that the zip's copy doesn't have blocks it (lost_lines): rebuild that file on the newest live copy with
only this build's changes. faq.md is always compared with the newest sync this way.

Check-out (decisions/0161 §4, §8): it blocks a zip that changes a function or entry another session holds a change claim on
(`checkout.py`, `releases/checkouts.json`), and one that changes a function's arguments so that a call on the live site
(with this zip laid over it) no longer fits; --callers-checked names such functions once each call is checked. A change
no claim of this session covers is a warning until checkout.UNCLAIMED_BLOCKS_FROM, then it blocks. Adding never blocks.

Migrations (decisions/0162): one that changes rows (UPDATE, DELETE, TRUNCATE, a drop) blocks unless release.json gives a
"data_reason" (a sentence); a drop (R08) passes only when release.json names it under "removes" ("table t", "column t.c",
"index t.i"): the site then checks it's a recorded leftover of a rolled-back release, and copies the table first.
"""
import argparse, difflib, glob, hashlib, json, os, re, shutil, subprocess, sys, tempfile, zipfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import audit  # noqa: E402
import checkout  # noqa: E402
import refusal_reasons as reasons  # noqa: E402

BACK = {v: k for k, v in audit.MAP.items()}
# the outside services' lists generated from app/lib/service-defs.php (decisions/0173 §4): a zip carrying either side is
# checked against the other, so they never drift
SERVICE_DEFS = {'service-defs.php', 'OutsideServices.php', 'Operations.php', 'StagingGate.php', 'ServiceStages.php'}

def service_defs_check(docs, app_dir, names):
    """'' when the lists match app/lib/service-defs.php (or the zip touches neither); else what php says, with its fix."""
    if not any(n.startswith('app/lib/') and n.count('/') == 2 and os.path.basename(n) in SERVICE_DEFS for n in names):
        return ''
    if not os.path.isfile(os.path.join(app_dir, 'lib', 'service-defs.php')):
        return ''
    r = subprocess.run(['php', os.path.join(docs, 'tools', 'page-audit', 'service-defs.php'), '--check', app_dir], capture_output=True, text=True,
                       env={k: v for k, v in os.environ.items() if k != reasons.ENV})   # it runs the zip's own code (#2397)
    return '' if r.returncode == 0 else (r.stdout + r.stderr).strip()


def _sql_clean(sql):
    """The statements without comments (outside quotes), as DbUpdates::statements() reads them."""
    out, cur, q, i, n = [], '', '', 0, len(sql)
    while i < n:
        c = sql[i]
        if q:
            cur += c
            if c == '\\' and q != '`':
                cur += sql[i + 1:i + 2]; i += 2; continue
            if c == q:
                if sql[i + 1:i + 2] == q:
                    cur += q; i += 2; continue
                q = ''
            i += 1; continue
        if sql.startswith('--', i) and sql[i + 2:i + 3] in (' ', '\t', '\n', ''):
            e = sql.find('\n', i); i = n if e < 0 else e; cur += '\n'; continue
        if c == '#':
            e = sql.find('\n', i); i = n if e < 0 else e; cur += '\n'; continue
        if sql.startswith('/*', i):
            e = sql.find('*/', i + 2); i = n if e < 0 else e + 2; continue
        if c in '\'"`':
            q = c
        if c == ';':
            if cur.strip(): out.append(cur.strip())
            cur = ''; i += 1; continue
        cur += c; i += 1
    if cur.strip(): out.append(cur.strip())
    return re.sub(r'\bON\s+(?:DUPLICATE\s+KEY\s+)?(?:UPDATE|DELETE)\b', ' ', ';\n'.join(out) + ';', flags=re.I)


# The site's "Migrations only add" rule (Releases::addOnlyProblem, decisions/0145 §6, 0162), read on the SQL as MySQL runs it:
# comments out (outside quotes, _sql_clean), so "its change line" in a header isn't a CHANGE (#2622, release #885). Quoted text
# stays: the information_schema guard (R34) runs the statement in its string through PREPARE, so a CHANGE there is real.
NOT_ADD_ONLY = re.compile(r'\b(DROP\s+(TABLE|COLUMN|INDEX|KEY|DATABASE|VIEW|TRIGGER)|RENAME\s+(TABLE|COLUMN|TO)|TRUNCATE|DELIMITER'
                          r'|CREATE\s+(DEFINER\S*\s+)?PROCEDURE|MODIFY\s+(COLUMN\s+)?\w+|CHANGE\s+(COLUMN\s+)?\w+)\b', re.I)
_NOT_ADD_OTHER = re.compile(r'\b(DROP\s+(?:DATABASE|VIEW|TRIGGER)|RENAME\s+(?:TABLE|COLUMN|TO)|TRUNCATE|MODIFY\s+(?:COLUMN\s+)?\w+|CHANGE\s+(?:COLUMN\s+)?\w+)\b', re.I)


def unwrap_exec(sql):
    """An executable comment (/*! … */, /*!50000 … */) is run by MySQL: its text is kept, its markers dropped (#2622, the CTO's case)."""
    return re.sub(r'/\*!\d*(.*?)\*/', r' \1 ', sql, flags=re.S)


def add_only_problem(sql, removes=()):
    """As Releases::addOnlyProblem(): '' when the migration only adds (or drops only what release.json names under "removes";
    the site then checks each is a recorded leftover), else why the site's "Migrations only add" check fails it."""
    sql = unwrap_exec(sql)
    s = _sql_clean(sql)
    m = NOT_ADD_ONLY.search(s)
    if not m:
        return ''
    mm = re.search(r'\b(DELIMITER|CREATE\s+(?:DEFINER\S*\s+)?PROCEDURE)\b', s, re.I)
    if mm:
        return mm.group(1).upper()
    other = sorted({re.sub(r'\s+', ' ', x).upper() for x in _NOT_ADD_OTHER.findall(s)})
    d = drops(sql)
    if other or not d:
        return ', '.join(other) if other else re.sub(r'\s+', ' ', m.group(1)).upper()
    unnamed = [x for x in d if x not in {str(r).strip().lower() for r in removes}]
    return ('drops ' + ', '.join(unnamed) + ', not named under "removes" in release.json') if unnamed else ''


def changes_data(sql):
    """As DbCopies::changesData(): UPDATE … SET, DELETE … FROM, TRUNCATE, or a drop of a table or column."""
    s = _sql_clean(sql)
    return bool(re.search(r"\bUPDATE\s+(?:LOW_PRIORITY\s+|IGNORE\s+)*`?\w+`?(?:\s*\.\s*`?\w+`?)?[^;]{0,4000}?\bSET\b|\bDELETE\b[^;']*?\bFROM\b|\bTRUNCATE\b"
                          r"|\bDROP\s+(?:TABLE|COLUMN)\b|\bALTER\s+TABLE\s+[^;]*?\bDROP\s+(?!INDEX|KEY|PRIMARY|FOREIGN)", s, re.I))


def drops(sql):
    """As SchemaUpkeep::drops(): ["table t", "column t.c", "index t.i"]."""
    s = _sql_clean(sql); q = r'`?(\w+)`?'; out = []
    out += ['table ' + m.lower() for m in re.findall(r'\bDROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:`?\w+`?\.)?' + q, s, re.I)]
    for t, body in re.findall(r"\bALTER\s+TABLE\s+(?:`?\w+`?\.|`',\s*@\w+,\s*'`\.)?" + q + r"([^;']*)", s, re.I):
        for kind, nm in re.findall(r'\bDROP\s+(?:(COLUMN|INDEX|KEY)\s+)?' + q, body, re.I):
            if nm.upper() in ('PRIMARY', 'FOREIGN', 'CONSTRAINT', 'CHECK'):
                continue
            out.append(('index ' if kind.upper() in ('INDEX', 'KEY') else 'column ') + t.lower() + '.' + nm.lower())
    out += ['index %s.%s' % (t.lower(), i.lower()) for i, t in re.findall(r'\bDROP\s+INDEX\s+' + q + r'\s+ON\s+(?:`?\w+`?\.)?' + q, s, re.I)]
    return sorted(set(out))


def migration_review(zpath):
    """[(file, problem)] for the zip's migrations against its release.json, and the files whose drops it names."""
    probs, named_ok = [], set()
    with zipfile.ZipFile(zpath) as z:
        try:
            plan = json.loads(z.read('release.json').decode('utf-8'))
        except Exception:
            plan = {}
        reason = str(plan.get('data_reason', '') or '').strip()
        removes = {str(x).strip().lower() for x in (plan.get('removes') or [])}
        for n in z.namelist():
            if not (n.startswith('app/migrations/') and n.endswith('.sql')):
                continue
            sql = unwrap_exec(z.read(n).decode('utf-8', 'replace'))   # #2622: an executable comment's text runs, so it is read
            why = add_only_problem(sql, removes)
            if why and not why.startswith('drops '):   # an unnamed drop is said below, with its fix
                probs.append((n, 'isn\'t add-only (' + why + '): the site\'s "Migrations only add" check fails it. Add a new column or table instead (decisions/0162)'))
            if changes_data(sql) and len(reason) < 10:
                probs.append((n, 'changes rows (UPDATE, DELETE or a drop): release.json needs a "data_reason", a sentence saying why'))
            d = drops(sql)
            if d:
                unnamed = [x for x in d if x not in removes]
                if unnamed:
                    probs.append((n, 'drops ' + ', '.join(unnamed) + ': name each under "removes" in release.json (only a recorded leftover of a rolled-back release, with Jason\'s OK)'))
                else:
                    named_ok.add(n)
    return probs, named_ok

def key(f):
    return (f['rule'], f['file'], f['msg'])

NAMED = {'.php': [r'function\s+&?([A-Za-z_]\w*)\s*\(', r'\bconst\s+([A-Z_][A-Z0-9_]*)\s*='],
         '.js': [r'function\s+([A-Za-z_$][\w$]*)\s*\(', r'^\s*(?:var|let|const)\s+([A-Z_][A-Z0-9_]*)\s*='],
         '.md': [r'^###\s+(.+?)\s*$']}

def named(path, text):
    """The things a file defines that later work must keep: functions and constants, or an FAQ's questions."""
    ext = os.path.splitext(path)[1].lower()
    out = set()
    for rx in NAMED.get(ext, []):
        out |= set(re.findall(rx, text, re.M))
    return out

def current(mirror):
    """'' when the mirror checkout has its main's newest sync, else what it's missing."""
    if os.system(f'git -C "{mirror}" fetch -q origin main >/dev/null 2>&1') != 0:
        return ''   # offline: the build note's "built on" still says which sync it used
    here = os.popen(f'git -C "{mirror}" rev-parse HEAD 2>/dev/null').read().strip()
    there = os.popen(f'git -C "{mirror}" rev-parse origin/main 2>/dev/null').read().strip()
    if not here or not there or here == there:
        return ''
    if os.system(f'git -C "{mirror}" merge-base --is-ancestor origin/main HEAD') == 0:
        return ''
    return 'its main has ' + os.popen(f'git -C "{mirror}" log -1 --format="%s" origin/main').read().strip()

def _git_show(mirror, rev, path):
    """A file as it was at rev in the mirror, or None (not there, or rev not fetched: a shallow clone deepens once)."""
    for attempt in (0, 1):
        r = os.popen(f'git -C "{mirror}" cat-file -e "{rev}:{path}" 2>/dev/null && git -C "{mirror}" show "{rev}:{path}"')
        out = r.read(); ok = r.close() is None
        if ok:
            return out
        if attempt == 0:
            if os.system(f'git -C "{mirror}" cat-file -e "{rev}^{{commit}}" 2>/dev/null') == 0:
                return None   # the commit is here; the file wasn't in it (new since)
            os.system(f'git -C "{mirror}" fetch -q --deepen=400 origin main >/dev/null 2>&1')
    return None

def lost_lines(docs, zpath, mirror, base=''):
    """
    Lines put live after this zip's base sync that its copy of a file would take out: [(path, base, [lines], [syncs])].
    The base is --base, else the sync named in deliveries/<zip>.json's built_on (a zip already sent, checked again before
    its merge). Only lines added since the base count: what the zip itself changes on purpose is its own business (and
    named() still guards functions and FAQ questions). Blank lines are ignored. No base: nothing to compare (the stale
    check covers a first send).
    """
    me = os.path.splitext(os.path.basename(zpath))[0]
    if not base:
        try:
            base = (json.load(open(os.path.join(docs, 'deliveries', me + '.json'))).get('built_on') or '').split(' ')[0]
        except Exception:
            base = ''
    if not base:
        return []
    out = []
    with zipfile.ZipFile(zpath) as z:
        for n in z.namelist():
            top, _, rest = n.partition('/')
            if n.endswith('/') or top not in BACK:
                continue
            path = BACK[top] + '/' + rest
            live_p = os.path.join(mirror, path)
            if not os.path.exists(live_p):
                continue
            with open(live_p, encoding='utf-8', errors='replace') as fh:
                live = fh.read().splitlines()
            was = _git_show(mirror, base, path)
            if was is None:
                continue
            was = set(was.splitlines())
            mine = set(z.read(n).decode('utf-8', 'replace').splitlines())
            gone = [l for l in live if l.strip() and l not in was and l not in mine]
            if gone:
                syncs = [x for x in os.popen(f'git -C "{mirror}" log --format="%h %s" {base}..HEAD -- "{path}" 2>/dev/null').read().splitlines() if x]
                out.append((n, base, gone, syncs))
    return out

RECENT_DAYS = 0.25   # a branch pushed within this long may hold a release that's in flight (#1136 r12: 6 hours, not 2 days; #698's
                    # call 698-261212051503 was blocked by claude/972-v12-roster, a branch never opened as a PR since 15:27 the day before)

def _git(docs, *args):
    r = subprocess.run(['git', '-C', docs, *args], capture_output=True, text=True)
    return r.returncode, r.stdout

def _records(docs, fetch=True):
    """Every delivery record that can be seen: [(name, record, where)].

    The working copy alone missed today's clash (2026-11-23): board-fixes-4's record was on its own branch until 18:37:14,
    orders-release-a was checked at 18:33 and merged at 18:37:33. So main and every branch pushed in the last
    RECENT_DAYS count too."""
    import glob
    out = []
    for f in sorted(glob.glob(os.path.join(docs, 'deliveries', '*.json'))):
        try:
            out.append((os.path.splitext(os.path.basename(f))[0], json.load(open(f)), 'this copy'))
        except Exception:
            pass
    if fetch:
        _git(docs, 'fetch', '-q', '--prune', 'origin')
    rc, _ = _git(docs, 'rev-parse', '-q', '--verify', 'origin/main')
    if rc != 0:
        return out
    refs = ['origin/main']
    rc, lines = _git(docs, 'for-each-ref', '--format=%(refname:short) %(committerdate:unix)', 'refs/remotes/origin')
    cutoff = checkout.now().timestamp() - RECENT_DAYS * 86400
    for l in lines.splitlines():
        ref, _, t = l.rpartition(' ')
        if ref not in ('origin/main', 'origin/HEAD', 'origin') and t.isdigit() and int(t) >= cutoff:
            refs.append(ref)
    for ref in refs:
        if ref == 'origin/main':
            rc, names = _git(docs, 'ls-tree', '--name-only', 'origin/main', 'deliveries/')
        else:   # only what the branch itself added or changed
            rc, names = _git(docs, 'diff', '--name-only', '--diff-filter=AM', 'origin/main...' + ref, '--', 'deliveries/')
        for n in names.splitlines():
            if not (n.startswith('deliveries/') and n.endswith('.json') and n.count('/') == 1):
                continue
            rc, body = _git(docs, 'show', ref + ':' + n)
            try:
                out.append((os.path.splitext(os.path.basename(n))[0], json.loads(body), ref))
            except Exception:
                pass
    return out

TASK_CALL = re.compile(r'^PM task call \((\d+)-\d{12}\)$')


def same_ticket(theirs, mine):
    """Pure (#1136 r12): two task calls on the same ticket are one chain of work, so an earlier call's claims never block the next
    call's resend (#222's call 222-261212044305 kept its claims on revert.php until 08:45 after it ended)."""
    a, b = checkout.call_ticket(theirs), checkout.call_ticket(mine)   # r15: "PM task call (<id>-…)" or "<id>-…", as checkout reads them
    return bool(a and b and a == b)


def _withdrawn(docs, zipname):
    """The release record (docs/deliveries/releases/) says this zip was withdrawn and no later record of it went live (as
    deliveries.released_withdrawn reads them; move 668)."""
    import glob
    seen = []
    for p in glob.glob(os.path.join(docs, 'deliveries', 'releases', '*.json')):
        try:
            r = json.load(open(p))
            if isinstance(r, dict) and r.get('zip') == zipname and r.get('state') in ('live', 'withdrawn'):
                seen.append((int(r.get('id') or -1), r['state']))
        except (OSError, ValueError, TypeError):
            continue
    return bool(seen) and max(seen)[1] == 'withdrawn'


def faq_in_one_file(z, mirror):
    """[(question, the file it goes in)] for each question this zip adds to app/ui/faq.md once the live site has app/ui/faq/ (#2035 r3d):
    an entry added to faq.md makes every release that adds one wait for every other in flight (0161 §7); its own file never does."""
    names = z.namelist()
    if 'app/ui/faq.md' not in names or not os.path.isdir(os.path.join(mirror, BACK['app'], 'ui', 'faq')):
        return []
    import faq_split
    live_p = os.path.join(mirror, BACK['app'], 'ui', 'faq.md')
    was = named('faq.md', open(live_p, encoding='utf-8').read()) if os.path.exists(live_p) else set()
    secs = faq_split.split_md(z.read('app/ui/faq.md').decode('utf-8', 'replace'))
    ui = os.path.join(mirror, BACK['app'], 'ui')
    return [(h, faq_split.new_path(ui, t or '?', h).replace(os.path.join(mirror, BACK['app']), 'app'))
            for t, _, items in secs for h, _ in items if h not in was]


TOP, WHOLE = '(top)', '(the whole file)'   # checkout.py's words for a change outside any function and a claim on no function
_REMARK = re.compile(r'^\s*(//|#|/\*|\*)')

def touched(path, old, new):
    """The functions a file's new version changes against its live one (#2539, move 22634): every line removed, replaced or added
    names the innermost function it sits in (the live copy's for a line taken out, the new copy's for a line put in); a comment just above
    a function goes with it; any other line outside a function, or any line of a file with no functions (not .php or .js), is TOP."""
    import difflib
    ext = os.path.splitext(path)[1].lower()
    out = set()

    def side(text, lines, idx):
        bl = checkout.blocks(text, ext)
        starts = {b[1]: b[0] for b in bl}
        for i in idx:
            if not lines[i].strip():
                continue
            inside = [b for b in bl if b[1] <= i + 1 <= b[2]]
            if inside:
                out.add(min(inside, key=lambda b: b[2] - b[1])[0]); continue
            k = i
            while k < len(lines) and (not lines[k].strip() or _REMARK.match(lines[k])) and (k + 1) not in starts:
                k += 1
            out.add(starts[k + 1] if _REMARK.match(lines[i]) and (k + 1) in starts else TOP)

    a, b = old.splitlines(), new.splitlines()
    gone, put = [], []
    for tag, i1, i2, j1, j2 in difflib.SequenceMatcher(None, a, b, autojunk=False).get_opcodes():
        if tag != 'equal':
            gone += range(i1, i2); put += range(j1, j2)
    side(old, a, gone); side(new, b, put)
    return out

def claim_clash(claim_fns, names):
    """What a claim and a zip's change to one file share: [] when they can go live side by side (each zip still rebuilds on the newest
    live copy: the stale-copy check). A claim on the whole file, or a change outside any function, clashes with every claim."""
    if not claim_fns:
        return [WHOLE]
    if TOP in names:
        return [TOP]
    return sorted(set(claim_fns) & set(names))

def zip_touched(zpath, mirror):
    """{path: the functions the zip changes in it} against the live mirror; a file new to the mirror is the whole file."""
    out = {}
    with zipfile.ZipFile(zpath) as z:
        for n in z.namelist():
            if n.endswith('/') or n == 'release.json':
                continue
            live = checkout.mirror_path(mirror, n)
            new = z.read(n).decode('utf-8', 'replace')
            if not os.path.exists(live):
                out[n] = {TOP}; continue
            with open(live, encoding='utf-8', errors='replace') as f:
                out[n] = touched(n, f.read(), new)
    return out

def others_pending(docs, zpath, allowed, session=None, claims=None, fetch=True, mirror=None):
    """Other releases, not live yet, that carry a file this zip carries: [(name, files, where)].

    A zip carries whole files, so a second one built without the first's lines takes them out when it's published,
    whatever functions each claimed and whether either call it an add (2026-11-23: #270 overwrote #269 in tools.php,
    kit-css.php and faq.md). In flight is any of: a delivery record still pending in this copy, on main or on a branch
    pushed lately; or another session's claim on main naming a release that isn't live. faq.md is never exempt. With the mirror,
    a claim counts only where it clashes with what this zip changes (claim_clash, move 22634): the zip that goes second is then
    stopped by the stale-copy check until it is rebuilt on the first one's live lines."""
    with zipfile.ZipFile(zpath) as z:
        mine = {n for n in z.namelist() if not n.endswith('/') and n != 'release.json'}
    me = os.path.splitext(os.path.basename(zpath))[0]
    recs = _records(docs, fetch)
    done = {n for n, d, w in recs if d.get('status') in ('live', 'replaced', 'withdrawn') and w in ('this copy', 'origin/main')}
    # #1136 r12 (#222's rework, call 222-261212044305): a release its record says was withdrawn is never in flight again (move 668,
    # 0161 §6), even while its delivery record still says pending because deliveries.py verify hasn't run since
    done |= {n for n, d, w in recs if d.get('status') == 'pending' and _withdrawn(docs, d.get('zip') or n + '.zip')}
    found = {}
    for name, d, where in recs:
        if name == me or name in allowed or name in done or d.get('status') != 'pending':
            continue
        hit = {p for p, v in (d.get('files') or {}).items() if p in mine and not (v or {}).get('live')}
        if hit:
            f = found.setdefault(name, [set(), []]); f[0] |= hit
            if where not in f[1]:
                f[1].append(where)
    if claims is None:
        try:
            claims = checkout.load(docs, fetch=False)
        except Exception:
            claims = {'claims': []}
    session = session or checkout.my_session()
    changes = None
    for c in checkout.active(claims):
        rel = os.path.splitext(c.get('release') or '')[0]
        if not rel or rel == me or rel in allowed or rel in done or c.get('session') == session or same_ticket(c.get('session'), session) or c['path'] not in mine:
            continue
        w = 'claimed by ' + c['session']
        if mirror:   # move 22634: claims on other functions of the file share it; only an overlap, a whole-file claim or a top-of-file change clashes
            if changes is None:
                changes = zip_touched(zpath, mirror)
            hit = claim_clash(c.get('functions') or [], changes.get(c['path'], set()))
            if not hit:
                continue
            w += ' (%s)' % ', '.join(hit)
        f = found.setdefault(rel, [set(), []]); f[0].add(c['path'])
        if w not in f[1]:
            f[1].append(w)
    return [(n, sorted(f[0]), ', '.join(f[1])) for n, f in sorted(found.items())]

def main(argv=None, claims=None):
    """argv: the command line (sys.argv's by default). claims: the check-out as the send leaves it once its claims are taken (send.py --check
    takes them in memory only, sm-send-check); None reads main's."""
    ap = argparse.ArgumentParser()
    ap.add_argument('zip')
    ap.add_argument('--mirror', required=True)
    ap.add_argument('--docs', default=os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
    ap.add_argument('--drops', default='', help='names this zip may remove, comma-separated (only with Jason\'s OK)')
    ap.add_argument('--allow-pending', default='', help='other pending zips (by name) already built on, comma-separated')
    ap.add_argument('--session', default='', help='the sending session (default: this one); its own claims never block it')
    ap.add_argument('--callers-checked', default='', help='functions whose changed arguments were checked against every live caller')
    ap.add_argument('--no-service-defs', action='store_true', help='#2383: skip the service-defs php check (it runs the zip\'s code); release-send '
                    'counts a zip touching those files as high-risk instead')
    ap.add_argument('--base', default='', help='the sync this zip was built on (default: its delivery record\'s built_on)')
    a = ap.parse_args(argv)
    docs = os.path.abspath(a.docs)
    # no ticket, no work (Jason, 2026-12-03): the zip's release.json names an open ticket, or nothing else is checked
    try:
        with zipfile.ZipFile(a.zip) as z:
            plan = json.loads(z.read('release.json').decode('utf-8')) if 'release.json' in z.namelist() else {}
    except (OSError, ValueError, zipfile.BadZipFile):
        plan = {}
    import ticket as ticket_rule
    why = ticket_rule.check(plan.get('ticket'), docs)
    if why:
        reasons.add('ticket')
        sys.exit('BLOCKED: release.json\'s ticket: ' + why)
    work = tempfile.mkdtemp(prefix='zipcheck-')
    try:
        over = os.path.join(work, 'mirror')
        for top in audit.MAP:
            src = os.path.join(a.mirror, top)
            if os.path.isdir(src):
                shutil.copytree(src, os.path.join(over, top), ignore=shutil.ignore_patterns('.git'))
        stale = current(a.mirror)
        lost = [] if stale else lost_lines(docs, a.zip, a.mirror, a.base)
        # #1126: a zip its release.json "replaces" is withdrawn on the site before this one is staged: never pending against it (#571)
        pending = others_pending(docs, a.zip, {d.strip() for d in a.allow_pending.split(',') if d.strip()} | {n[:-4] for n in checkout.replaced_names(a.zip)} | checkout.replaced_names(a.zip), checkout.my_session(a.session), claims=claims, mirror=a.mirror)
        rows = []; dropped = []; churn = []
        allowed = {d.strip() for d in a.drops.split(',') if d.strip()}
        with zipfile.ZipFile(a.zip) as z:
            for n in z.namelist():
                if n.endswith('/') or '..' in n.split('/'):
                    continue
                top, _, rest = n.partition('/')
                if top not in BACK:
                    rows.append(('outside website/ app/ trvgo/', n)); continue
                data = z.read(n)
                live = os.path.join(a.mirror, BACK[top], rest)
                state = 'new'
                if os.path.exists(live):
                    was = open(live, 'rb').read()
                    state = 'unchanged (leave it out)' if was == data else 'changed'
                    if state == 'changed':
                        wt, nt = was.decode('utf-8', 'replace'), data.decode('utf-8', 'replace')
                        for nm in sorted(named(n, wt) - named(n, nt)):
                            if nm not in allowed:
                                dropped.append((n, nm))   # unless another file in this zip now has it (a move, kept: below)
                        d = [l for l in difflib.ndiff(wt.splitlines(), nt.splitlines()) if l[:2] in ('- ', '+ ')]
                        churn.append((n, sum(1 for l in d if l.startswith('- ')), sum(1 for l in d if l.startswith('+ '))))
                dst = os.path.join(over, BACK[top], rest)
                os.makedirs(os.path.dirname(dst), exist_ok=True)
                open(dst, 'wb').write(data)
                rows.append((state, n))
        # a name that leaves one file for another file in this same zip is moved, not removed (Jason, 2026-11-10: kept work)
        moved = []
        if dropped:
            with zipfile.ZipFile(a.zip) as z:
                have = {}
                for n in z.namelist():
                    if not n.endswith('/'):
                        for nm in named(n, z.read(n).decode('utf-8', 'replace')):
                            have.setdefault(nm, []).append(n)
            # the FAQ's entry files already live keep a question that leaves faq.md too (#2035 r3d2b: its first part put 354 live)
            fdir = os.path.join(a.mirror, BACK['app'], 'ui', 'faq')
            for f in (glob.glob(os.path.join(fdir, '*', '*.md')) if os.path.isdir(fdir) else []):
                rel = 'app/' + os.path.relpath(f, os.path.join(a.mirror, BACK['app']))
                for nm in named(f, open(f, encoding='utf-8', errors='replace').read()):
                    have.setdefault(nm, []).append(rel)
            moved = [(n, nm, have[nm]) for n, nm in dropped if any(o != n for o in have.get(nm, []))]
            dropped = [(n, nm) for n, nm in dropped if not any(o != n for o in have.get(nm, []))]
        with zipfile.ZipFile(a.zip) as z:
            defs_bad = '' if a.no_service_defs else service_defs_check(docs, os.path.join(over, BACK['app']), z.namelist())
            faq_bad = faq_in_one_file(z, a.mirror)
        session = checkout.my_session(a.session)
        try:
            parts = []
            claimed, unclaimed = checkout.zip_review(a.zip, a.mirror, session, docs, d=claims, parts=parts)
        except Exception as e:   # the claims can't be read: say so, never stop a zip for it
            claimed, parts, unclaimed = [], [], ['check-out not read (%s)' % e]
        ok_callers = {x.strip() for x in a.callers_checked.split(',') if x.strip()}
        broken = [b for b in checkout.broken_callers(a.zip, a.mirror, over) if b[1] not in ok_callers]
        strict = checkout.iso(checkout.now())[:10] >= checkout.UNCLAIMED_BLOCKS_FROM
        unclaimed_block = strict and any('no change claim' in u for u in unclaimed)
        _, before, _ = audit.run(a.mirror, docs)
        _, after, _ = audit.run(over, docs)
        old = {key(f) for f in before}
        new = [f for f in after if key(f) not in old]
        fixed = len(old - {key(f) for f in after})
        sha = os.popen(f'git -C "{a.mirror}" log -1 --format="%h %s" 2>/dev/null').read().strip()
        print(f'Zip check: {os.path.basename(a.zip)}, against the live mirror {sha}')
        for state, n in sorted(rows):
            print(f'  {state:28} {n}')
        mig_probs, mig_named = migration_review(a.zip)
        new = [f for f in new if not (f['rule'] == 'R08' and f['file'] in mig_named and f['msg'].startswith('drops'))]   # a named removal (decisions/0162)
        blocking = [f for f in new if audit.RULES[f['rule']][1]]
        if churn:
            print('\nAgainst the live copy (lines replaced or removed / lines added):')
            for n, rm, ad in sorted(churn):
                print(f'  {n}: -{rm} +{ad}')
        # beside each BLOCK, its public reason (#2397): a code and what it names, never a line, a rule's message or an FAQ question
        if stale:
            reasons.add('stale-mirror', sha=os.popen(f'git -C "{a.mirror}" rev-parse --short=10 origin/main 2>/dev/null').read().strip())
            print(f'\nBLOCK the mirror is behind: {stale}. Pull it and rebuild every file on the newest live copy.')
        if lost:
            print('\nBLOCK lines put live after this zip was built would be taken out: rebuild each file on the newest live copy, '
                  'with only this build\'s changes (most often faq.md)')
            for n, b, gone, syncs in lost:
                reasons.add('stale-copy', path=n, count=len(gone))
                print(f'  {n}: {len(gone)} line(s) added since {b}' + (f' (in {", ".join(s.split(" ", 1)[0] for s in syncs[:4])})' if syncs else ''))
                for l in gone[:3]:
                    print('    - ' + (l[:110] + '…' if len(l) > 110 else l))
        if pending:
            print(f'\nBLOCK another session\'s zip, not live yet, has the same files: wait for its upload and the sync, then rebuild on the live copy')
            for z, fs, where in pending:
                for f in fs:
                    reasons.add('in-flight', path=f)
                print(f'  {z} ({where}): {", ".join(fs)}')
        if claimed:
            print('\nBLOCK checked out by another session (decisions/0161): build new beside old, or wait for its release')
            for code, n, nm in sorted(parts):
                if code == 'claimed':
                    reasons.add('claimed', path=n, name=nm)
            for c in claimed:
                print('  ' + c)
        if broken:
            print('\nBLOCK a live caller would break: these functions now take different arguments, and files still call them the old way')
            for n, fn, files in broken:
                reasons.add('broken-caller', path=n, name=fn)
                print(f'  {n}: {fn}() called by {", ".join(files[:6])}' + (' …' if len(files) > 6 else ''))
            print('  Keep the old arguments working (a new optional parameter at the end, or a new function beside the old), '
                  'or move the callers in this zip; --callers-checked names one once every call is checked.')
        if unclaimed:
            print(('\nBLOCK' if unclaimed_block else '\nWarning') + ' check-out (decisions/0161):')
            for code, n, nm in sorted(parts):
                if code == 'unclaimed' and unclaimed_block:
                    reasons.add('unclaimed', path=n, name=nm)
            for u in unclaimed:
                print('  ' + u)
        if moved:
            print(f'\nMoved, kept ({len(moved)}): each is now in another file of this zip')
            for n, nm, to in moved:
                print(f'  {n}: {nm} -> {", ".join(o for o in to if o != n)}')
        if dropped:
            print(f'\nBLOCK earlier work this zip would remove ({len(dropped)}): keep it, or name it with --drops once Jason agrees')
            for n, nm in dropped:
                if not n.endswith('.md'):
                    reasons.add('drop/name', path=n, name=nm)
                print(f'  {n}: {nm}')
            for n in sorted({n for n, _ in dropped if n.endswith('.md')}):   # an FAQ question is text a person wrote: counted, never passed
                reasons.add('drop/faq', path=n, count=sum(1 for x, _ in dropped if x == n))
        if defs_bad:
            reasons.add('service-lists')
            print('\nBLOCK the outside services\' lists (decisions/0173 §4): ' + defs_bad)
        if faq_bad:
            reasons.add('faq-file', path='app/ui/faq.md', count=len(faq_bad))
            print('\nBLOCK the FAQ is one file per entry (#2035 r3d; decisions/0161 §5, §7 as suggested): move each into its own file')
            for q, path in faq_bad:
                print(f'  "{q}" -> {path}')
        if mig_probs:
            print('\nBLOCK migrations (decisions/0162):')
            for n, why in mig_probs:
                reasons.add('migration', path=n)
                print(f'  {n}: {why}')
        if new:
            print(f'\n{len(new)} new failure(s) this zip would add:')
            for f in new:
                if audit.RULES[f['rule']][1]:
                    reasons.add('new-failure', path=f['file'], line=f['line'], rule=f['rule'])
                print(f'  {"BLOCK" if audit.RULES[f["rule"]][1] else "note "} {f["rule"]} {f["file"]}:{f["line"]}  {f["msg"]}')
        else:
            print('\nChecked clean: no new failures.')
        if fixed:
            print(f'It fixes {fixed} failure(s) that are on the live site now.')
        if any(s.startswith('unchanged') for s, _ in rows):
            print('Some files are identical to live: leave them out (a zip holds only files that differ).')
        sys.exit(1 if blocking or dropped or stale or lost or pending or claimed or broken or unclaimed_block or mig_probs or defs_bad or faq_bad else 0)
    finally:
        shutil.rmtree(work, ignore_errors=True)

if __name__ == '__main__':
    main()
