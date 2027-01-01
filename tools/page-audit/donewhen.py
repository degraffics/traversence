#!/usr/bin/env python3
"""The ticket's Done when, read as checks the release check runs on staging BEFORE publish (#2067; decisions/0183 §2
Implement, and its note of 2026-12-12 item 10: "the staging-checkable Done-when items pass before publish").

Why (2026-12-17): releases #665-#668 (tickets #6, #14, #3, #43) went live with an empty "done_when" in their before-and-after
verdicts, and their verify then failed on Done-when items staging could have shown. The look checked only what release.json
named in "done_when", and none of the four named any: the ticket's own Done when never reached the look.

Now the site sends the ticket's Done when with each before-and-after dispatch (BeforeAfter::ask, payload "done_when"), and
this module reads it into items, one per ";"-separated clause:
  - staging: the clause names a page (a path such as /admin/config/control, or an admin section by its label, e.g.
    "Service register", from app/admin/manifests.php) and words it shows (in quotes after shows/says/reads/names/lists, or a
    capitalised phrase right after "says"), cut at the first "<" placeholder ("Seen by <name>, <time>" -> "Seen by"); or it
    names a test ("paid-ledger-test passes") found under tools/*-tests/. Each becomes a check the look runs on staging:
    a miss blocks, so the release withdraws itself with the miss as its re-take's brief (Releases::checkedByAdvocates).
  - live: anything else ("Live", "calls stop when the month's spend reaches it"): it stays for the verify on live.
release.json's own "done_when" checks run as well (reach.py's done_when_checks). "done_when_live": "<why>" in release.json
says the ticket's items can be seen only on live (e.g. they need an action on live data): the parsed page checks are then
skipped, named tests still run.

A named test runs as `php <test> <root>/app` (python3 / node for .py / .mjs) against the live mirror with the release's zip
laid over it (run_tests): exit 0 is a pass.
"""
import glob, json, os, re, shutil, subprocess, sys, tempfile, zipfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import testdb  # noqa: E402  (#2383 item 2: the test database from tools/test-db.json when the environment names none)
import sandbox  # noqa: E402  (sm-release-test-sandbox: a named test in its own process group, and with TV_TEST_SANDBOX no network)

DOCS = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
SHOW = re.compile(r"\b(?:shows?|says|reads?|names?|lists?|displays?|labell?ed|titled|with)\b", re.I)
QUOTE = re.compile(r"(?<![A-Za-z])'([^']{3,200}?)'(?![A-Za-z])|\"([^\"]{3,200}?)\"|\u2018([^\u2019]{3,200}?)\u2019|\u201c([^\u201d]{3,200}?)\u201d")
SAYS_CAP = re.compile(r"\b(?:says|reads|shows) ([A-Z][\w$#%-]*(?: [a-z$#%][\w$#%-]*){0,4})")
PATH = re.compile(r"(?<![\w.])(/(?:admin|business|member|account|api|trvgo|[a-z][\w-]*)(?:/[\w.\-]+)*/?)(?:#[\w-]+)?")
TEST = re.compile(r"\b([a-z0-9][a-z0-9_-]*[-_]tests?)\b(?:\.(?:php|py|mjs|cjs))?")
SEC = re.compile(r"^\s*'([a-z0-9_-]+)' => \$[WBC]\('([^']+)'", re.M)
MOD = re.compile(r"^\s{4}'([a-z0-9_-]+)' => \['sections' => \[", re.M)


def sections(mirror):
    """{label (lower): /admin/<module>/<section>} from the live mirror's app/admin/manifests.php; labels "A (B)" and "X: Y"
    also answer to B and Y."""
    out = {}
    for src in (os.path.join(mirror or '', 'sync-app', 'admin', 'manifests.php'), os.path.join(mirror or '', 'app', 'admin', 'manifests.php')):
        if not mirror or not os.path.exists(src):
            continue
        text = open(src, encoding='utf-8', errors='replace').read()
        mods = [(m.start(), m.group(1)) for m in MOD.finditer(text)]
        for m in SEC.finditer(text):
            mod = [k for at, k in mods if at < m.start()]
            if not mod:
                continue
            path = '/admin/%s/%s' % (mod[-1], m.group(1))
            label = m.group(2)
            names = {label}
            p = re.match(r'^(.*?)\s*\((.+)\)$', label)
            if p:
                names |= {p.group(1), p.group(2)}
            if ':' in label:
                names.add(label.split(':', 1)[1])
            if ' & ' in label:   # "Thresholds & gates" answers to "Thresholds" (#2067 r2j: #43's Done when)
                names.add(label.split(' & ', 1)[0])
            for n in names:
                n = n.strip().lower()
                if len(n) >= 4:
                    out.setdefault(n, path)
        break
    return out


OLD_PAGE = re.compile(r"'(/admin/[\w./-]+\.php)(?:[?#][^']*)?'")


def old_pages(mirror):
    """{old file name (lower, e.g. 'promotions.php'): /admin/<module>/<section>} from manifests.php's 'replaces' lists and
    bridges (#2067 r2j: #139's Done when named its page "under promotions.php", which the admin serves as growth/promotions)."""
    out = {}
    for src in (os.path.join(mirror or '', 'sync-app', 'admin', 'manifests.php'), os.path.join(mirror or '', 'app', 'admin', 'manifests.php')):
        if not mirror or not os.path.exists(src):
            continue
        text = open(src, encoding='utf-8', errors='replace').read()
        mods = [(m.start(), m.group(1)) for m in MOD.finditer(text)]
        for line in text.splitlines(True):
            m = re.match(r"^\s*'([a-z0-9_-]+)' => \$[WBC]\(", line)
            if not m:
                continue
            at = text.find(line)
            mod = [k for a, k in mods if a < at]
            if not mod:
                continue
            for old in OLD_PAGE.findall(line):
                out.setdefault(os.path.basename(old).lower(), '/admin/%s/%s' % (mod[-1], m.group(1)))
        break
    return out


def pages(text, secs=None, olds=None):
    """#2067 r2j: every page the Done when names, for the verify's live read: [{page, who, sizes, shows: [...], what}], one per
    page (its clauses' quoted words together). A page is a path ("/admin/config/control", "/listing/abc"; one with a "<"
    placeholder can't be opened and is left out), an admin section by its label ("Service register", "Ledger": every label in
    the clause, not only the longest), or an old admin file it replaced ("promotions.php"). Admin pages are read as the test
    Executive (who 'executive'), every other page signed out ('public'); always at 1280 and 390 (cheap, and a Done when that
    says "at 390" is then never unread)."""
    secs = secs or {}
    olds = olds or {}
    out = {}
    for c in clauses(text):
        low = c.lower()
        found = []
        for m in PATH.finditer(c):
            p = m.group(1)
            if re.match(r'^/\d', p) or c[m.end():m.end() + 1] == '<' or re.search(r'/<', c[m.start():m.end() + 2]):
                continue
            if p.count('/') == 1 and not p.startswith(('/admin', '/listing', '/trvgo', '/account', '/business', '/member')) and '.' not in p and len(p) < 4:
                continue
            found.append(p.rstrip('/') or '/')
        taken = []
        for n in sorted(secs, key=len, reverse=True):
            for m in re.finditer(r'(?<![\w-])' + re.escape(n) + r'(?![\w-])', low):
                if any(a <= m.start() < b for a, b in taken):
                    continue
                taken.append((m.start(), m.end()))
                found.append(secs[n])
        for m in re.finditer(r'(?<![\w/-])([a-z][\w-]*\.php)\b', low):
            if m.group(1) in olds:
                found.append(olds[m.group(1)])
        if not found:
            continue
        words = []
        for it in parse(c, secs, known={}):
            for ck in it['checks']:
                if ck.get('shows') and ck['shows'] not in words:
                    words.append(ck['shows'])
        for p in found:
            e = out.setdefault(p, {'page': p, 'who': 'executive' if p.startswith('/admin') else 'public', 'sizes': [1280, 390], 'shows': [], 'what': c[:300]})
            for w in words:
                if w not in e['shows']:
                    e['shows'].append(w)
    return list(out.values())[:12]


def tests_known(docs=DOCS):
    """{name: repo path} for every test under tools/*-tests/ (name without extension)."""
    out = {}
    for f in sorted(glob.glob(os.path.join(docs, 'tools', '*-tests', '*'))):
        b, ext = os.path.splitext(os.path.basename(f))
        if ext in ('.php', '.py', '.mjs', '.cjs'):
            out.setdefault(b, os.path.relpath(f, docs).replace(os.sep, '/'))
    return out


def clauses(text):
    """The Done when's items: split on ";" outside quotes and brackets."""
    out, cur, depth, q = [], '', 0, ''
    for i, ch in enumerate(text or ''):
        if q:
            if ch == q and not (q == "'" and i + 1 < len(text) and text[i + 1].isalnum()):   # "it's" inside a quote doesn't close it
                q = ''
        elif ch in '"\u201c':
            q = '"' if ch == '"' else '\u201d'
        elif ch == "'" and (i == 0 or not text[i - 1].isalnum()):
            q = "'"
        elif ch in '([':
            depth += 1
        elif ch in ')]':
            depth = max(0, depth - 1)
        elif ch == ';' and depth == 0:
            out.append(cur); cur = ''; continue
        cur += ch
    out.append(cur)
    return [c.strip(' .\n\t') for c in out if c.strip(' .\n\t')]


def _words(s):
    s = s.split('<', 1)[0].strip(' ,.:;\u2026')
    return s if len(s) >= 3 else ''


def parse(text, secs=None, known=None):
    """The Done when as [{what, kind: 'staging'|'live', checks: [...]}]; checks are reach.py's shape ({page, shows, what}) or
    {test, what}."""
    secs = secs or {}
    known = tests_known() if known is None else known
    items = []
    for c in clauses(text):
        checks = []
        low = c.lower()
        for m in TEST.finditer(c):
            if m.group(1) in known:
                checks.append({'test': known[m.group(1)], 'what': c[:300]})
        page = ''
        pm = PATH.search(c)
        if pm and not re.match(r'^/\d', pm.group(1)):
            page = pm.group(1)
        else:
            hit = sorted((n for n in secs if re.search(r'(?<![\w-])' + re.escape(n) + r'(?![\w-])', low)), key=len, reverse=True)
            if hit:
                page = secs[hit[0]]
        if page:
            shows = []
            sm = SHOW.search(c)
            if sm:
                for q in QUOTE.finditer(c, sm.start()):
                    pre = c[max(0, q.start() - 12):q.start()].lower()
                    if re.search(r'\b(no|not|without|never)\s*\(?$', pre):
                        continue   # "no 'free tier' wording": an absence the page as a whole can't prove; release.json says it
                    w = _words(next(g for g in q.groups() if g))
                    if w:
                        shows.append(w)
            for m in SAYS_CAP.finditer(re.sub(r'\s*\([^()]*\)', ',', c)):   # not inside brackets ("the setting's note says Tier 4 confirms")
                w = _words(re.split(r' (?:and|or|as|with|in|on|for|to|the|its|when|no|not|at|by)\b', m.group(1))[0])
                if w and w not in shows:
                    shows.append(w)
            for w in shows[:4]:
                # an admin page is read as the test Executive, as pages() reads it (#2090: with who '' the look ran the clause for every
                # account, and a member's or a new visitor's sign-in page "missed" the words: #683, #685, #690 withdrew for it)
                checks.append({'page': page, 'shows': w[:300], 'size': 'both', 'who': 'executive' if page.startswith('/admin') else '', 'what': c[:300]})
        items.append({'what': c[:300], 'kind': 'staging' if checks else 'live', 'checks': checks})
    return items


def checks_for(text, rel=None, secs=None, known=None):
    """The checks the look runs from the ticket's Done when (text) and release.json (rel): (page checks, test checks, live
    items' words). "done_when_live" in release.json drops the parsed page checks (said why there)."""
    rel = rel or {}
    items = parse(text, secs, known)
    live_only = bool(str(rel.get('done_when_live') or '').strip())
    pages, tests, live = [], [], []
    for it in items:
        mine = [c for c in it['checks'] if 'test' in c or not live_only]
        for c in mine:
            (tests if 'test' in c else pages).append(c)
        if not mine:
            live.append(it['what'])
    for c in rel.get('done_when') or []:   # release.json's own tests ({"test": "tools/…-tests/…", "what": …})
        if isinstance(c, dict) and str(c.get('test') or '').strip():
            t = str(c['test']).strip()
            if re.fullmatch(r'tools/[\w-]+-tests/[\w.-]+\.(php|py|mjs|cjs)', t):
                tests.append({'test': t, 'what': str(c.get('what') or t)[:300]})
    seen, out_t = set(), []
    for t in tests:
        if t['test'] not in seen:
            seen.add(t['test']); out_t.append(t)
    return pages[:20], out_t[:10], live[:20]


def problems(text, rel, draws, secs=None, known=None):
    """send.py's check: '' when fine. A release that draws pages, for a ticket whose Done when has no item the look can check
    on staging, names its own checks ("done_when") or says why only live shows it ("done_when_live")."""
    if not (text or '').strip() or not draws:
        return ''
    if rel.get('done_when') or str(rel.get('done_when_live') or '').strip():
        return ''
    p, t, live = checks_for(text, rel, secs, known)
    if p or t:
        return ''
    return ('its ticket\'s Done when names nothing the release check can see on staging (' + '; '.join(live[:3])[:300] + '). Add '
            '"done_when" checks to release.json ({"page": "/…", "shows": "…", "what": "the Done-when line"} or {"test": '
            '"tools/…-tests/….php", "what": "…"}), or "done_when_live": "why only live shows it" (#2067; 0183 §2)')


# #2067 r6b: the Plan gate reads the Done when as its verifier will (GaugeTasks::doneWhenUnread, the same rules on the site). Every
# clause names a page (a path, or an admin section's label, with the words it shows in quotes), a committed test ("<name>-test passes"
# or its path), or a live-read read (the Report, expected times, a table's rows); a clause that names an event is its watched condition
# at Confirmation. A clause only in collapsed detail, or whose page needs an input nobody has yet ("/listing/<slug>"), is refused.
# #2090's verifies came back unread twice (the Report's lazily loaded body) and #2102's 5 times "not yet observable".
DW_REPORT = re.compile(r"\b(?:the (?:standard |live |daily )?Report\b|report\.php|Report view|queue\.py report)")
DW_EXPECTED = re.compile(r"\b(?:expected times?|past expected time|late count|result vs time|Overdue \(#2067)", re.I)
DW_ROWS = re.compile(r"\b(?:read=rows|live-read rows|rows read|(?:the )?newest rows of|rows of (?:the )?[a-z][a-z0-9_]{2,} table)\b", re.I)
DW_TEST = re.compile(r"\btools/[\w-]+-tests/[\w./-]+\.(?:php|py|mjs|cjs)\b|\b[a-z0-9][a-z0-9_-]*[-_]tests?\b(?:\.(?:php|py|mjs|cjs))?\s+(?:passes|pass|runs green)\b", re.I)
DW_EVENT = re.compile(r"\b(?:waits? on|(?:once|after|on) (?:the |its )?next\b|the next (?:run|pm-run|sync|kick|dispatch|nightly|night pass)\b|when\b.{3,160}?\b(?:waits?|runs?|happens|comes|lands|is live|ends|starts|arrives)\b)", re.I | re.S)
DW_HIDDEN = re.compile(r"\b(?:collapsed|folded|unfold(?:ed|s)?|expand(?:ed|s)?|(?:in|under) (?:its|the) (?:detail|details|drawer|tooltip)|on hover|when opened|lazy[- ]?load(?:ed|s)?)\b", re.I)


JOB_KEY = re.compile(r"^\s{8}'([a-z0-9_]+)' => \[", re.M)


def jobs(mirror):
    """#2067 r6b: the scheduled jobs' keys (Scheduler::JOBS) from the live mirror's app/lib/Scheduler.php; [] without one."""
    for src in (os.path.join(mirror or '', 'sync-app', 'lib', 'Scheduler.php'), os.path.join(mirror or '', 'app', 'lib', 'Scheduler.php')):
        if mirror and os.path.exists(src):
            text = open(src, encoding='utf-8', errors='replace').read()
            i = text.find('const JOBS = [')
            j = text.find('\n    ];', i)
            return JOB_KEY.findall(text[i:j]) if i >= 0 else []
    return []


def verifier_read(c, secs=None, job_keys=None):
    """#2067 r6b: what a verifier reads for clause c: (kind, detail); kind test|job|page|report|expected|rows|event, or '' with why not."""
    secs = secs or {}
    low = c.lower()
    m = DW_TEST.search(c)
    if m:
        return 'test', m.group(0)
    for k in job_keys or []:   # a scheduled job by its key: Confirm runs it at once, its verify waits on its run (TaskCall::jobWait)
        if re.search(r'(?<![a-z0-9_])' + re.escape(k) + r'(?![a-z0-9_])', c, re.I):
            return 'job', k
    m = DW_HIDDEN.search(c)
    if m:
        return '', 'what it names is only in collapsed detail ("%s"), which a live read of the page as it opens never sees' % m.group(0)
    held = ''
    for m in PATH.finditer(c):
        p = m.group(1)
        after = c[m.start(1) + len(p):m.start(1) + len(p) + 2]
        if re.match(r'^/\d', p):
            continue
        if after.startswith('<') or after.startswith('/<'):
            held = p
            continue
        if p.count('/') == 1 and not re.match(r'^/(?:admin|listing|trvgo|account|business|member)', p) and '.' not in p and len(p) < 4:
            continue
        return 'page', p.rstrip('/') or '/'
    for label, path in secs.items():
        if re.search(r'(?<![\w/.-])' + re.escape(label) + r'(?![\w/-])', low):
            return 'page', path
    if DW_REPORT.search(c):
        return 'report', 'the live Report (live-read read=report)'
    if DW_EXPECTED.search(c):
        return 'expected', 'the expected times (live-read read=expected)'
    if DW_ROWS.search(c):
        return 'rows', "a table's newest rows (live-read read=rows)"
    m = DW_EVENT.search(c)
    if m:
        return 'event', m.group(0).strip()
    if held:
        return '', 'its page needs an input nobody has yet (%s<…>)' % held
    return '', 'it names no page, quoted words, test or live-read read the verifier can read'


def verifier_problem(text, secs=None, job_keys=None):
    """#2067 r6b: '' when the verifier can read every clause of the Done when, else why not (queue.py's dw_check refuses it)."""
    if not (text or '').strip():
        return ''
    bad = ['"%s": %s' % (c if len(c) <= 90 else c[:89] + '…', why) for c in clauses(text) for k, why in [verifier_read(c, secs, job_keys)] if not k]
    if not bad:
        return ''
    return ("its verifier can't read %s of its Done when: %s. Write each as a page and the words it shows (\"/admin/<module>/<section> "
            "shows '<words>'\"), a committed test (\"<name>-test passes\"), a scheduled job by its key (e.g. \"sales_tick runs\"), a live-read read (the Report, expected times, a table's rows), "
            "or the event it waits on (its watched condition) (#2067 r6b; decisions/0183 §2)" % ('this clause' if len(bad) == 1 else 'these clauses', '; '.join(bad[:3])))


NAMED_TEST = re.compile(r"\b([a-z0-9][a-z0-9_-]*[-_]tests?)\b(?:\.(?:php|py|mjs|cjs))?\s+(?:passes|pass|runs green)\b", re.I)


def plan_check(text, secs=None):
    """#2067 r2g (decisions/0183 §2 Implement; #2067 r2f's hand-off, "Next"): the Done when as the plan step writes it, read the way
    the staging gate will read it. ([staging-checkable clauses], [live-only clauses]). A clause is staging-checkable when it names a
    page by its path ("/admin/<module>/<section>" or a public path) with the words it shows in quotes, or names a test as
    "<name>-test passes" (the builder writes that test; send.py and the look then run it). Unlike parse(), a test need not exist yet:
    at planning it is the builder's to write. #673's "under promotions.php … lists the kit's five parts" was neither: 6 items, all live."""
    staging, live = [], []
    for it in parse(text, secs, known={}):
        c = it['what']
        if it['checks'] or NAMED_TEST.search(c):
            staging.append(c)
        else:
            live.append(c)
    return staging, live


def plan_problem(text, secs=None):
    """'' when the Done when has at least one clause the staging gate can check; else why, with the form to write (queue.py's
    done-when and open-work refuse it unless --live-only says why only live can show it)."""
    if not (text or '').strip():
        return ''
    staging, live = plan_check(text, secs)
    if staging:
        return ''
    return ('nothing in this Done when can be checked on staging before publish (%s). Write each clause staging can show as '
            '"/admin/<module>/<section> shows \'<words>\'" (or a public path, e.g. "/listing/<slug> shows \'<words>\'") or "<name>-test '
            'passes", ";"-separated; keep live-only clauses as they are; or pass --live-only "<why only live shows it>" (decisions/0183 §2; '
            '#2067 r2f, r2g)' % '; '.join(x[:80] for x in live[:3]))


TEST_PATH = re.compile(r'tools/[\w-]+-tests/[\w./-]+\.(?:php|py|mjs|cjs)')


def named_tests(text, rel=None):
    """Pure (#2067 r2i): the tests a release's checks will run, before any exists: [(spec, where)]. spec is a repo path
    (release.json's {"test": "tools/…-tests/…"}, or a path the Done when writes out) or a name the Done when gives as
    "<name>-test passes" (decisions/0183 §2; r2g's plan form). where is the clause or "release.json"."""
    out = []
    for c in clauses(text):
        for m in TEST_PATH.finditer(c):
            out.append((m.group(0), c[:200]))
        for m in NAMED_TEST.finditer(c):
            out.append((m.group(1), c[:200]))
    for c in (rel or {}).get('done_when') or []:
        if isinstance(c, dict) and str(c.get('test') or '').strip():
            out.append((str(c['test']).strip(), 'release.json'))
    seen, uniq = set(), []
    for s, w in out:
        if s not in seen:
            seen.add(s); uniq.append((s, w))
    return uniq


def test_found(spec, files):
    """Pure: whether the test spec is among files (repo paths). A path must be there as written; a name answers to a file under
    tools/*-tests/ whose name, up to its first dot, is the name or the name less its -test/-tests ("critical-lines-test" ->
    tools/scheduler-tests/critical-lines.php), or that name after "test_", or to a folder tools/<name>/ holding a test ("team-tests passes")."""
    if '/' in spec:
        return spec in files
    names = {spec, re.sub(r'[-_]tests?$', '', spec)}
    names |= {'test_' + n for n in names}   # move 22886: pytest's test_<name> form ("handover_records-test" -> test_handover_records.py)
    for f in files:
        m = re.fullmatch(r'tools/([\w-]+-tests)/(?:[\w.-]+/)*([\w-]+)[\w.-]*\.(?:php|py|mjs|cjs)', f)
        if m and (m.group(2) in names or m.group(1) == spec):
            return True
    return False


def missing_tests(text, rel, files):
    """Pure (#2067 r2i): the tests the ticket's Done when or release.json name that files (the commit being landed, or the
    tree being sent) doesn't hold, said one each: "<spec> (<where>)". #677/#678 withdrew on staging with "no such test in
    the repo": the named tests were never committed, and nothing said so until the look ran."""
    return ['%s (%s)' % (s, w) for s, w in named_tests(text, rel) if not test_found(s, files)]


def missing_why(miss):
    return ('it names %s, which %s not in the commit being landed: the staging look would withdraw it ("no such test in the repo", '
            '#677, #678). Write the test under tools/<area>-tests/ and commit it beside the zip (#2067 r2i)' % (
                '; '.join(miss)[:600], 'is' if len(miss) == 1 else 'are'))


SECRET = re.compile(r'TOKEN|SECRET|PASSWORD|ACCOUNTS|KEY|AUTH|COOKIE|CREDENTIAL', re.I)


def test_env(env, app):
    """Pure (#2067 r2h): a named test's environment. A builder's test is code no person reviewed, so it never sees a secret: every
    variable whose name reads as one is dropped (CHECK_ACCOUNTS, MIRROR_READ_TOKEN, GH_TOKEN, ACTIONS_RUNTIME_TOKEN…), except the
    local test database's own (DB_PASSWORD / BENCH_DB_PASS = 'tv', set by beforeafter.yml's tests step, never a live one)."""
    keep = ('DB_PASSWORD', 'BENCH_DB_PASS')
    # git's settings by variable go as a set: a GIT_CONFIG_COUNT without its GIT_CONFIG_KEY_n makes every git command fail (#2397)
    out = {k: v for k, v in env.items() if k in keep or not (SECRET.search(k) or k.startswith('GIT_CONFIG_'))}
    out.pop('TV_REFUSALS', None)   # #2397: a test never writes the reasons its own release is refused for
    out['TV_APP'] = app
    out['SITE_APP'] = app   # #2377 (CTO round 1): the site test setup's SITE_APP/SITE_ROOT name the live layout; a release's test reads the layover
    out['SITE_ROOT'] = os.path.dirname(os.path.abspath(app))
    return out


CANT_RUN = re.compile(r"Cannot find (?:module|package) '([^']+)'|ERR_MODULE_NOT_FOUND|No module named '?([\w.]+)'?|Could not open input file: (\S+)"
                      r"|SQLSTATE\[HY000\] \[2002\][^\n]{0,80}|SQLSTATE\[HY000\] \[1045\] Access denied[^\n]{0,60}"   # #2067 r2j: no test database where it runs (send.py on a builder's machine)
                      r"|Executable doesn't exist at (\S+)|browserType\.launch|net::ERR_CONNECTION_REFUSED[^\n]*|ECONNREFUSED [\d.:]+"
                      r"|Cannot navigate to invalid URL|invalid URL")
ERROR_LINE = re.compile(r'^\s*(?:\w*Error|Fatal error|PHP Fatal error|Uncaught|AssertionError|Traceback)\b.*$', re.M)


def cannot_run(text):
    """Pure (#2067 r2i): what the release check lacks to run a test ('' when it ran): a module or package not installed
    (playwright, #679's one-dialog.cjs: "Cannot find module 'playwright'", whose last line, "Node.js v20.20.2", was all the
    verdict said), a browser, or a harness URL the test expects instead of the app path it is given. Such a test is unrun, not
    failed: the release is never withdrawn for what its check couldn't do."""
    m = CANT_RUN.search(text or '')
    if not m:
        return ''
    name = next((g for g in m.groups() if g), '')
    return (m.group(0)[:160] if not name else ('%s is not installed where the check runs' % name if 'module' in m.group(0).lower() or 'package' in m.group(0).lower()
                                                 else m.group(0)[:160]))


def first_error(text):
    """The first error line of a failed test's output (a trace's last line names only the runtime)."""
    m = ERROR_LINE.search(text or '')
    return m.group(0).strip()[:160] if m else ''


# Seconds a named test gets instead of run_tests' own limit, by its exact path. Only this list on main can give more: never a release.json, a zip, the
# environment or the test itself. #2423 (CTO, 2026-12-25): this one runs the chain test three times, one after another, and took 82 to 183 s on GitHub's
# runners (actions/runs/51749537997 and 51750312490). Another entry needs its own measured times and a Tier 4 review.
LONGER = {'tools/batch-tests/chain_repeat_test.py': 300}


def run_tests(tests, mirror, zip_path, docs=DOCS, timeout=120, strict_lay=False):
    """Each named test against the live mirror with the zip laid over it: [{test, what, ok, why}]."""
    if not tests:
        return []
    root = tempfile.mkdtemp(prefix='dw-')
    view = ''
    try:
        if strict_lay:   # ticket #2271: the tree live has (no app/migrations/), from the mirror and the zip only (layover.py)
            sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
            import layover
            layover.build(mirror, zip_path, root)
        else:
            for src, dst in (('sync-app', 'app'), ('sync-storage', 'website'), ('sync-trvgo', 'trvgo')):
                s = os.path.join(mirror, src)
                if os.path.isdir(s):
                    shutil.copytree(s, os.path.join(root, dst), symlinks=True)
            if zip_path and os.path.exists(zip_path):
                with zipfile.ZipFile(zip_path) as z:
                    for n in z.namelist():
                        if n.endswith('/') or n == 'release.json' or n.split('/')[0] not in ('app', 'website', 'trvgo') or '..' in n.split('/'):
                            continue
                        d = os.path.join(root, n); os.makedirs(os.path.dirname(d), exist_ok=True)
                        with open(d, 'wb') as f:
                            f.write(z.read(n))
        # sm-release-test-sandbox (support move 2531): each test in its own process group, killed when it ends; with TV_TEST_SANDBOX
        # also with no network but the test database, its own PID namespace, and the mirror's checkout and the setup's copy covered (sandbox.py)
        hidden = [mirror, os.environ.get('TV_MIRROR', ''), os.environ.get('SITE_ROOT', '')] if sandbox.wanted() else []
        view = sandbox.mirror_view(root) if sandbox.wanted() else ''
        out = []
        for t in tests:
            f = os.path.join(docs, t['test'])
            if not os.path.exists(f):
                out.append({'test': t['test'], 'what': t['what'], 'ok': False, 'why': 'no such test in the repo'}); continue
            ext = os.path.splitext(f)[1]
            cmd = {'.php': ['php'], '.py': [sys.executable], '.mjs': ['node'], '.cjs': ['node']}[ext] + [f, os.path.join(root, 'app')]
            limit = max(timeout, LONGER.get(t['test'], 0))
            try:
                env = test_env(testdb.fill(os.environ), os.path.join(root, 'app'))
                if view:   # sm-release-test-sandbox: the mirror a test reads is the release's own copy; the checkout is covered
                    env['TV_MIRROR'] = view
                r = sandbox.run(cmd, docs, env, limit, hide=hidden, keep=(root, view))
                text = (r.stdout + '\n' + r.stderr).strip()
                tail = ' '.join(text.splitlines()[-3:])[-240:]
                cant = cannot_run(text) if r.returncode else ''
                if cant:   # #2067 r2i: the check lacks what the test needs: unrun, never a block on the release (#679)
                    out.append({'test': t['test'], 'what': t['what'], 'ok': None, 'why': 'could not run in the release check: ' + cant}); continue
                err = first_error(text)
                out.append({'test': t['test'], 'what': t['what'], 'ok': r.returncode == 0, 'why': '' if r.returncode == 0 else 'exit %d: %s' % (
                    r.returncode, (err + ' … ' if err and err not in tail else '') + tail), 'output': text[-200000:]})   # #2263 B4: its PASS/FAIL lines, the evidence for the checks an item proves by it
            except subprocess.TimeoutExpired:
                out.append({'test': t['test'], 'what': t['what'], 'ok': False, 'why': 'timed out after %d s' % limit})
            except sandbox.SandboxUnavailable as e:   # TV_TEST_SANDBOX=require (release-send.yml): never run open instead
                out.append({'test': t['test'], 'what': t['what'], 'ok': False, 'why': 'not run: the release check could not sandbox it (%s)' % e})
        return out
    finally:
        shutil.rmtree(root, ignore_errors=True)
        if view:
            shutil.rmtree(view, ignore_errors=True)


def ticket_done_when(ticket):
    """The ticket's Done when from the site's list in git (build-requests.json's "done_when", #2067); '' when it has none."""
    try:
        import ticket as tk
        d = tk._load(tk.DOCS, tk.LIST) or {}
        n = int(str(ticket).lstrip('#'))
        for r in d.get('requests', []) or []:
            if int(r.get('id') or 0) == n:
                return str(r.get('done_when') or '')
    except (ImportError, TypeError, ValueError):
        pass
    return ''


def failed_checks(out, kinds=('FAIL  ',)):
    """Pure: the chain test's failed checks, by step and name ("[step] name"), without what each got. kinds: other marks to list ('skip  ', '  ok  ')."""
    return [l[6:].split(' — ')[0].strip() for l in (out or '').splitlines() if l[:6] in kinds and l[6:7] == '[']


CHAIN_LAST = re.compile(r'e2e chain: \d+/\d+ steps pass, (\d+) checks? failed(?:, \d+ skipped)?')


def chain_read(rc, out):
    """Pure: one run of the chain test: {'rc', 'whole', 'failed', 'skipped', 'seen', 'end'}. Whole (#2405, #2423): it exits 0 or 1 and its last line is the
    test's own, with as many failed checks as it printed. end: where a run that isn't whole ended."""
    failed, seen = failed_checks(out), failed_checks(out, ('FAIL  ', 'skip  ', '  ok  '))
    lines = (out or '').strip().splitlines()
    m = CHAIN_LAST.fullmatch(lines[-1].strip()) if lines else None
    whole = bool(m) and int(m.group(1)) == len(failed) and rc == (1 if failed else 0)
    cant = rc == 3 and next((l for l in lines if l.startswith('cannot run: ')), '')
    end = '' if whole else cant or 'stops %s (exit %s)' % ('after "%s"' % seen[-1] if seen else 'before its first check', rc)
    return {'rc': rc, 'whole': whole, 'failed': failed, 'skipped': failed_checks(out, ('skip  ',)), 'seen': seen, 'end': end}


def chain_compare(zpath, mirror, pipeline, e2e, docs=DOCS):
    """The end-to-end chain test on the live mirror with the zip's app/lib/ files over it, and on the live mirror alone: only a check that fails, is missing
    or is skipped with the zip and not without it is the zip's. send.py's pipeline_check and `tests --test` both read this one answer (#2397, #2423).
    -> {'ran', 'ok': True, False or None (it couldn't run), 'why': '' or send.py's refusal, 'new', 'missing', 'skipped': [check], 'out', 'say': [line],
    'without': None or the exit code without the zip, 'base': [check that fails without the zip], 'end': where the zip's run stopped ('' when whole)}."""
    res = {'ran': False, 'ok': True, 'why': '', 'new': [], 'missing': [], 'skipped': [], 'out': '', 'say': [], 'without': None, 'base': [], 'end': ''}
    with zipfile.ZipFile(zpath) as z:
        names = [n for n in z.namelist() if not n.endswith('/')]
        if not any(n in pipeline for n in names):
            return res
        lib = os.path.join(mirror, 'sync-app', 'lib')
        if not os.path.isdir(lib):
            return dict(res, ok=None, why='it touches the pipeline and the mirror has no sync-app/lib to run the end-to-end chain test on (' + lib + ')')

        def run(over):
            """The chain test on the live mirror's lib, with `over`'s files on top: (chain_read's answer, its output)."""
            tmp = tempfile.mkdtemp(prefix='e2e-')
            try:
                shutil.copytree(lib, os.path.join(tmp, 'app', 'lib'))
                # #1126 (2026-12-12): lib requires app/admin (Releases::can → Access::cron since #379's release #573), so the chain
                # test's copy carries the live admin folder too; without it every send touching the pipeline failed on a missing Access.php
                adm = os.path.join(mirror, 'sync-app', 'admin')
                if os.path.isdir(adm):
                    shutil.copytree(adm, os.path.join(tmp, 'app', 'admin'))
                for n in over:
                    os.makedirs(os.path.dirname(os.path.join(tmp, n)), exist_ok=True)
                    with open(os.path.join(tmp, n), 'wb') as f:
                        f.write(z.read(n))
                p = sandbox.run(['php', e2e, os.path.join(tmp, 'app')], docs, test_env(env, os.path.join(tmp, 'app')), 600,   # sm-release-test-sandbox
                                hide=[mirror, os.environ.get('TV_MIRROR', ''), os.environ.get('SITE_ROOT', '')] if sandbox.wanted() else [], keep=(tmp,))
                return chain_read(p.returncode, p.stdout), p.stdout or p.stderr
            finally:
                shutil.rmtree(tmp, ignore_errors=True)
        cannot = 'it touches the pipeline and the end-to-end chain test could not run: '
        try:
            env = testdb.fill(os.environ)   # #2383 item 2: tools/test-db.json when the environment names none
            why = no_database(env)   # this test drops and makes its database again
            if why:
                return dict(res, ok=None, why=cannot + why)
            mine, out = run([n for n in names if n.startswith('app/lib/')])
            # #1136 r12 (#708's call 708-261212051504): a check that fails on the live copy alone too isn't this zip's: the chain test on
            # main runs ahead of the site (a release's own e2e case is on main before its release is live), so only new failures refuse.
            # #2423: live runs even when the zip's run passes: a check that vanished with the zip is seen only beside live's
            live, _ = run([])
            res.update(ran=True, out=out, without=live['rc'], base=live['failed'], end=mine['end'])
            res['say'].append(out[-2500:])
            if mine['skipped']:
                res['say'].append('Skipped (a tool they need isn\'t on this machine): ' + '; '.join(mine['skipped'])[:400])
            clean = mine['whole'] and not mine['failed'] and not mine['skipped']
            if not live['whole'] and not clean:   # nothing shows the zip is the cause (0184 §3: "couldn't check", never "failed")
                return dict(res, ok=None, why=cannot + 'on live without this zip it %s; with the zip it %s' % (live['end'], mine['end'] or 'reaches its last line'))
            if mine['whole']:
                res.update(new=[c for c in mine['failed'] if c not in live['failed']], missing=[c for c in dict.fromkeys(live['seen']) if c not in mine['seen']],
                           skipped=[c for c in mine['skipped'] if c not in live['skipped']])
            ended = '; '.join('%s with this zip: %s' % (k, '; '.join(res[k])[:400]) for k in ('new', 'missing', 'skipped') if res[k]) or (mine['end'] and 'with this zip it ' + mine['end'])
            if ended:
                return dict(res, ok=False, why='it touches the pipeline and the end-to-end chain test did not pass (php ' + os.path.relpath(e2e, docs) + '): ' + ended)
            if not live['whole']:
                res['say'].append('Compared in part: on live without this zip the chain test %s, so its checks after that point could not be compared.' % live['end'])
            elif mine['failed']:
                res['say'].append('The chain test fails the same %d check(s) on the live copy without this zip (not this zip\'s): %s' % (len(mine['failed']), '; '.join(mine['failed'])[:400]))
            return res
        except sandbox.SandboxUnavailable as e:   # sm-release-test-sandbox: TV_TEST_SANDBOX=require fails closed, never runs open
            return dict(res, ok=False, why='it touches the pipeline and the end-to-end chain test was not run: it could not be sandboxed (%s)' % e)
        except subprocess.TimeoutExpired:
            return dict(res, ok=False, why='it touches the pipeline and the end-to-end chain test timed out after 600 s')
        except (OSError, ValueError) as e:   # no php, or a test database file that names another host
            return dict(res, ok=None, why=cannot + str(e)[:200])


def no_database(env):
    """Pure: why the tests can't use this environment's database ('' when they can): it is named, and on this machine."""
    if not str(env.get('DB_HOST') or '').strip():
        return 'DB_HOST is not set: the test database is named whole, or left to tools/test-db.json'
    return testdb.refused(env)


# ------------------------------------------------------------------ one refused test, run again by a session (#2397, plan change 5)

RERUN_TEST = re.compile(r'tools/[\w-]+-tests/(?:[\w-][\w.-]*/)*[\w-][\w.-]*\.(?:php|py|mjs|cjs)', re.A)
SAME_AS_MAIN = ('donewhen.py', 'layover.py', 'testdb.py', 'sandbox.py')
NEW_CHECK = 'New failing check: '   # the record's own words
GONE = {'missing': 'Missing with this zip: ', 'skipped': 'Skipped with this zip: '}   # #2423: refusal_reasons.py's HOW holds the same words
COULD_NOT = 'could not run here'
NOT_THE_CAUSE = re.compile(r'^(?:could not run in the release check|it touches the pipeline and the end-to-end chain test could not run): ')   # the check's words, not a session's


def rerun_refused(a, docs):
    """'' when `tests --test` may run, else why not: before anything is laid out or run."""
    if os.environ.get('GITHUB_ACTIONS') == 'true':
        return "--test is a session's: it prints private output, and this log is public"
    if a.out or a.expected:
        return '--test writes no file: leave out --out and --expected'
    if not a.zip or not zipfile.is_zipfile(a.zip):
        return '--zip names no release zip'
    if not os.path.isdir(os.path.join(a.mirror or '', 'sync-app', 'lib')):
        return '--mirror names no copy of the live mirror (it has no sync-app/lib)'
    home = os.path.realpath(os.path.join(docs, 'tools')) + os.sep
    for t in a.test:
        f = os.path.join(docs, t)
        if not RERUN_TEST.fullmatch(t) or not os.path.realpath(f).startswith(home):
            return '%s is not a test file under tools/<area>-tests/' % t
        if not os.path.isfile(f):
            return "%s isn't in this checkout: run it on the PR's branch, with main merged in" % t
    try:
        return no_database(testdb.fill(os.environ, docs))
    except ValueError as e:
        return str(e)


def not_run(why):
    """Pure: why a test couldn't run, said of the machine the command ran on."""
    return '%s: %s' % (COULD_NOT, NOT_THE_CAUSE.sub('', why).replace('is not installed where the check runs', 'is not installed on this machine'))


def rerun(a, docs=DOCS):
    """A refused release's tests again, through the check's own code: 0 when each passes, 1 when one fails, 2 when one could not run or was refused."""
    why = rerun_refused(a, docs)
    if why:
        print('Refused (nothing was run): ' + why + '.')
        return 2
    from refusal_reasons import CHAIN_TEST
    from release_send import PIPELINE   # send.py's own list (gates_test.py keeps the two equal); send.py is never loaded
    git = lambda *x: subprocess.run(['git', '-C'] + list(x), capture_output=True, text=True)
    print("Private: this can print the live site's code. Don't put it in a ticket, a PR, a commit or a public log.")
    print('Mirror: ' + (git(a.mirror, 'log', '-1', '--format=%h %s').stdout.strip() or 'its Sync could not be read'))
    for t in SAME_AS_MAIN:
        d = git(docs, 'diff', '--quiet', 'origin/main', '--', 'tools/page-audit/' + t).returncode
        if d:
            print("Note: %s %s. The release check uses main's: merge main in for its answer." % (t, 'differs from main' if d == 1 else "couldn't be compared with main"))
    with zipfile.ZipFile(a.zip) as z:
        plan = json.loads(z.read('release.json')) if 'release.json' in z.namelist() else {}
    strict = bool(plan.get('map'))
    if strict:
        print('Laid out as the check does for a release with a map: no app/migrations/.')
    done_when, last, results = ticket_done_when(plan.get('ticket')), [], []
    named_too = lambda t: any(s == t or ('/' not in s and test_found(s, [t])) for s, _w in named_tests(done_when, plan))
    for t in dict.fromkeys(a.test):
        chain = t == CHAIN_TEST
        if chain:
            r = chain_compare(a.zip, a.mirror, PIPELINE, os.path.join(docs, t), docs)
            label = 'Chain check: %s' % t
            print('\n== ' + label)
            for line in r['out'].splitlines():
                print((NEW_CHECK if line.startswith('FAIL  [') and failed_checks(line)[0] in r['new'] else '') + line)
            last.append(label)
            if not r['ran'] and r['ok']:
                last.append('  not run: the zip touches no pipeline file, so the release check does not run this test for it')
                results.append(None if not named_too(t) else True)
            elif r['ok'] is None:
                last.append('  ' + not_run(r['why']))
                results.append(None)
            elif r['ok']:
                last.append('  passes' if not failed_checks(r['out']) else '  passes: every check that fails here fails on live without the zip too')
                n = len(failed_checks(r['out'], ('skip  ',)))
                if n:
                    last.append("  %d check%s skipped, with the zip and on live: a needed tool isn't on this machine (named in the output above)" % (n, ' was' if n == 1 else 's were'))
                results.append(True)
            else:
                last += ['  ' + NEW_CHECK + n for n in r['new']] + ['  ' + GONE[k] + n for k in GONE for n in r[k]]
                if r['end']:
                    last.append('  fails: the test stopped before its last line, with the zip only: it ' + r['end'])
                    if r['base']:
                        last.append('  Without the zip the test runs on, and %d of its checks fail on live: not this zip\'s' % len(r['base']))
                results.append(False)
        if not chain or named_too(t):
            r = run_tests([{'test': t, 'what': ''}], a.mirror, a.zip, docs=docs, strict_lay=strict)[0]
            label = "Named test, the zip's own check: %s" % t
            print('\n== ' + label)
            print(r.get('output') or '(no output: %s)' % (not_run(r['why']) if r['ok'] is None else r['why']))
            says = 'passes' if r['ok'] else not_run(r['why']) if r['ok'] is None else 'fails: ' + r['why']
            last += [label, '  ' + says + ('. The check keeps no output of a test it stops, so there is none here' if r['ok'] is False and r['why'].startswith('timed out') else '')]
            results.append(r['ok'])
    print('\n== Result\n' + '\n'.join(last))
    return 1 if False in results else 2 if None in results else 0


def done_when_of(brief):
    """Pure (#2067 r2j): the Done when a task call's brief carries (TaskCall::briefFrom's "- Done when: …" line, or its
    "· Done when: …" part), '' when none is written."""
    m = re.search(r'(?:^|\n|· )-?\s*Done when: (.*?)(?: · (?:Scope|Brief|What holds it): |\n|$)', brief or '')
    t = m.group(1).strip() if m else ''
    return '' if t in ('none', 'none written') else t


def main(argv):
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['parse', 'tests', 'pages'])
    ap.add_argument('--brief', default='', help='pages: read the Done when from a task call\'s brief ("- Done when: …" line) when --text is empty')
    ap.add_argument('--text', default=os.environ.get('DONE_WHEN', ''))
    ap.add_argument('--mirror', default='')
    ap.add_argument('--zip', default='')
    ap.add_argument('--expected', default='')
    ap.add_argument('--out', default='')
    ap.add_argument('--test', action='append', default=[], help='tests: run this refused test again (tools/<area>-tests/…; repeat it for more), as the release check does')
    a = ap.parse_args(argv)
    if a.test:
        return rerun(a) if a.cmd == 'tests' else ap.error('--test goes with tests')
    if a.cmd == 'pages':   # #2067 r2j: the pages a verify call's live read opens
        text = a.text or done_when_of(a.brief)
        res = {'done_when': text, 'pages': pages(text, sections(a.mirror), old_pages(a.mirror)) if text.strip() else []}
        if a.out:
            json.dump(res, open(a.out, 'w'), indent=1)
        print(json.dumps(res, indent=1))
        return 0
    if a.cmd == 'parse':
        print(json.dumps(parse(a.text, sections(a.mirror)), indent=1))
        return 0
    exp = json.load(open(a.expected)) if a.expected and os.path.exists(a.expected) else {}
    res = run_tests(exp.get('done_tests') or [], a.mirror, a.zip)
    json.dump(res, open(a.out, 'w'), indent=1)
    print('%d named test(s): %d passed, %d could not run here' % (len(res), sum(1 for r in res if r['ok']), sum(1 for r in res if r['ok'] is None)))
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
