#!/usr/bin/env python3
"""A Support release's own live read (#2263 r5i; Senior CEO, #2271/#804: "the automatic read read ticket 3, not 00013, so no Done-when has been verified by code").

After a Support release goes live (support-live-read.yml), this reads each page the release's own Done-when names, as the test Executive at
1280 and 390, with the quoted words each must show, and records Go or No-go per item on the release's ticket with the run's link. It reuses
donewhen.py's pages() for the Done-when's pages and tools/pm-task/verifier_read.py's run_all()/judge()/note() for the read (live-read.yml
read=verify); nothing new reads a page.

    support_verify.py run <zip> [<zip> ...] [--record]      # one run can re-verify several releases
Prints "RESULT <zip> Go|No-go|Unread (<line>)" per release; exit 1 unless every one is Go.

#2263 B2 (Verify by code): a SUPPORT TICKET's own Done-when, item by item, sent by the site ("Verify now", or a linked release's Live;
SupportRun::verifyNow → repository_dispatch support-verify → support-live-read.yml):
    support_verify.py ticket --ticket <id> --no <TRV-…> --call <sv-…> --items-env ITEMS [--mirror <traverse-3way-sync>] [--record]
Each item's pages (the ones it writes, its admin labels, and the ticket pages the site named) are read once as the test Executive at 1280
and 390 (live-read.yml read=verify, live-read-dw.mjs: its quoted words and no sideways scroll), and the tests it names run on the live
mirror (donewhen.run_tests). Go (every page read at both widths with its words, every test passed), No-go (a word missing, a layout check
failed, a test failed) or Unread (nothing it names could be read or run: the machinery's, never the ticket's) per item, with its evidence,
go back as one move (support_move.py event verify_ticket) that the site applies through SupportRun::applyActions' 'verify' action; code
moves the status. Prints "ITEM <n> <verdict> (<evidence>)" per item; exit 1 when any is No-go or the move was refused.

#2263 B3 (support-moves 236: eight hollow Gos): an item is Go only when every check it names was read and passed. item_plan splits the item
into its condition (its page with its query, a <qualifying>/<ticket> placeholder filled with the ticket under verification, who reads it,
its widths; "Same" takes the item before's) and its checks: a selector's words, opening words, words it never holds, item count, disabled,
enabled or title (read in the browser, live-read-dw.mjs evalChecks), the page's quoted words, a layout width, and its tests (a bare file
name is found under tools/*-tests/). A check it can't map, a condition it can't set (another ticket's state, the Founder's login) or a
placeholder it can't fill is Unread, named. The page opening at 1280 and 390 is evidence for the layout only. The run's summary says
"recorded: move N, verdicts ...", so a red run (a No-go) is not taken for a broken check.
"""
import json, os, re, subprocess, sys, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, '..', 'pm-task'))
import donewhen  # noqa: E402
import verifier_read as vr  # noqa: E402


def release_of(zipname, docs=DOCS):
    """release.json of a delivered zip (handoffs/<zip> or releases/inbox/<zip>), or {}."""
    for d in ('handoffs', os.path.join('releases', 'inbox')):
        p = os.path.join(docs, d, zipname)
        if os.path.isfile(p):
            try:
                with zipfile.ZipFile(p) as z:
                    return json.loads(z.read('release.json'))
            except (KeyError, ValueError, zipfile.BadZipFile):
                return {}
    return {}


def done_when_text(rel):
    """Pure: the release's Done-when as the sentence donewhen.pages() reads: '<page> shows "<words>"; ...'."""
    parts = []
    for d in rel.get('done_when') or []:
        if not isinstance(d, dict) or not d.get('page'):
            continue
        shows = str(d.get('shows') or '').strip()
        parts.append('%s%s' % (d['page'], ' shows "%s"' % shows if shows else ''))
    return '; '.join(parts)


def names_support(rel):
    """Pure: the release names a Support page in its Done-when (so its own live read is the evidence)."""
    return bool(re.search(r'/admin/dashboard/support', done_when_text(rel)))


def items(files):
    """Pure: [(page, width, 'Go'|'No-go'|'Unread', why)] per page read, from the read's donewhen.json."""
    try:
        d = json.loads(files.get('donewhen.json') or b'{}')
    except ValueError:
        d = {}
    out = []
    for p in d.get('pages') or []:
        if not p.get('read'):
            out.append((p.get('page'), p.get('width'), 'Unread', 'the page could not be read'))
            continue
        miss = [s.get('words') for s in (p.get('shows') or []) if s.get('found') is False]
        out.append((p.get('page'), p.get('width'), 'No-go' if miss else 'Go', ('"%s" not on the page' % '", "'.join(map(str, miss))) if miss else 'read, every quoted word on it'))
    return out


def verdict(res):
    return {'pass': 'Go', 'fail': 'No-go'}.get(vr.overall(res), 'Unread')


def one(zipname, gh=None, record=False, out='live-read', docs=DOCS):
    rel = release_of(zipname, docs)
    text = done_when_text(rel)
    ticket = int(str(rel.get('ticket') or '0').lstrip('#') or 0) if str(rel.get('ticket') or '').lstrip('#').isdigit() else 0
    if not text:
        return 'Unread', 'the release names no page in its Done-when', ''
    dw = {'done_when': text, 'pages': donewhen.pages(text, {}, {})}
    call = 'sv-' + re.sub(r'[^\w.-]', '', zipname.replace('.zip', ''))[:50]
    who_run = 'support-live-read (workflow run %s)' % (os.environ.get('GITHUB_RUN_ID') or 'by hand')
    if record and ticket:   # #2263 r5t: this delivery is live and byte-checked (the workflow runs on that event): the support tickets' release tasks are done
        try:
            import support_move
            support_move.send_event('release_live', ticket, 'Delivery %s is live and byte-checked (the delivery commit on main); its Verify read follows' % zipname, who_run)
        except BaseException as x:
            print('SUPPORT MOVE NOT SENT (release_live) for %s: %s' % (zipname, str(x)[:200]))
    res = vr.run_all(gh or vr.GH(), '', dw, ticket, call, os.path.join(out, call))
    v = verdict(res)
    files = {}
    vd = os.path.join(out, call, 'verifier', 'verify', 'donewhen.json')
    if os.path.isfile(vd):
        files['donewhen.json'] = open(vd, 'rb').read()
    per = '; '.join('%s at %s: %s' % (p, w, g) for p, w, g, _ in items(files)) or 'no page read'
    url = next((r.get('url') for r in res if r.get('url')), '')
    line = 'Support live read for %s (#2263 r5i): %s · per item: %s · run: %s' % (zipname, v, per, url or 'none')
    if record and ticket:
        # #2263 r5i2: queue.py refuses a record without --as (run 50376763174's Go was never recorded); a refused record turns the run red
        who = 'support-live-read (workflow run %s)' % (os.environ.get('GITHUB_RUN_ID') or 'by hand')
        r = subprocess.run([sys.executable, os.path.join(HERE, 'queue.py'), 'record', str(ticket), 'decision', '--role', 'verifier', '--as', who, '--note', line[:1900]], capture_output=True, text=True)
        if r.returncode != 0 or 'Move ' not in (r.stdout or ''):
            print('RECORD REFUSED for %s on #%s: %s' % (zipname, ticket, ((r.stdout or '') + (r.stderr or '')).strip()[:300]))
            return 'Unread', line + ' · NOT RECORDED: ' + ((r.stdout or '') + (r.stderr or '')).strip()[:200], url
    if record and ticket and v in ('Go', 'No-go'):
        # #2263 r5t: the support tickets made from this Work ticket follow its Verify (a Go finishes their verify tasks, a No-go sends a Verifying one back)
        try:
            import support_move
            support_move.send_event('verify', ticket, line[:1900], 'support-live-read (workflow run %s)' % (os.environ.get('GITHUB_RUN_ID') or 'by hand'), go=(v == 'Go'))
        except BaseException as x:   # SystemExit included: say so, never silent
            return 'Unread', line + ' · SUPPORT MOVE NOT SENT: ' + str(x)[:200], url
    return v, line, url


# ---- #2263 B2: a support ticket's own Done-when, item by item ---------------------------------------------------------------------------

WIDTHS = (1280, 390)


def ticket_items(raw):
    """Pure: the site's items ([{text, pages}] or bare strings) as [{'n', 'text', 'pages'}], every one whole: the site sends at most 20 of at
    most 1,000 characters and refuses a Done-when over that (SupportRun::doneWhenProblem), so nothing is cut here (#21221). A page keeps its query (#2263 B3)."""
    try:
        d = json.loads(raw or '[]')
    except ValueError:
        d = []
    out = []
    for i, x in enumerate(d if isinstance(d, list) else []):
        t = x.get('text') if isinstance(x, dict) else x
        if not isinstance(t, str) or not t.strip():
            continue
        pg = [p for p in ((x.get('pages') if isinstance(x, dict) else None) or []) if isinstance(p, str) and re.match(r'^/admin/[\w/-]+(?:\?[\w=&%.,<>+-]*)?$', p)]
        out.append({'n': len(out) + 1, 'text': t.strip(), 'pages': pg[:4]})
    return out


# ---- #2263 B3: an item's named checks, each read in the item's own condition, or Unread with what wasn't read --------------------------
# The rule: an item is Go only when every check it names was read and passed. A page that opens at 1280 and 390 is evidence for the layout
# only. A check the code can't map (prose, a manual step, the source, a style), a condition it can't set (another ticket's state, the
# Founder's login), or a placeholder it can't fill makes the item Unread, naming it; never Go.

QUOTED = re.compile(r"(?<![A-Za-z])'((?:[^']|'(?=[A-Za-z]))+?)'(?![A-Za-z])|\"([^\"]+?)\"|\u2018([^\u2019]+?)\u2019|\u201c([^\u201d]+?)\u201d")
SELECTOR = r"(?<![\w/])(?:[a-z][a-z0-9]*)?(?:#[A-Za-z][\w-]*|\.[a-z][\w-]*|\[[\w-]+(?:[~|^$*]?=[^\]]+)?\])(?:[#.][\w-]+|\[[^\]]+\])*"
PAGE_AT = re.compile(r"^(?:(?:on|in|at|open)\s+)?(/(?:admin|business|member|account|trvgo|listing)(?:/[\w.-]+)*)(\?[^\s]*)?\s*(.*)$", re.I)
WHO = re.compile(r"^(?:(?:as|signed in as|read by)\s+)?(?:the\s+|a\s+)?(founder|test founder|jason|test executive|executive|non-founder(?:\s*\((?:the\s+)?test executive\))?|signed out|visitor|public)(?:'s login)?$", re.I)
SIZES = re.compile(r"^(?:at\s+)?\d{3,4}(?:px)?(?:\s*(?:,|and|&)\s*\d{3,4}(?:px)?)*$", re.I)
FILES = r"[\w.-]+\.(?:php|mjs|py|cjs)"
TESTS = re.compile(r"^(?:(?:the\s+)?tests?(?:\s+files?)?:?\s+)?(" + FILES + r"(?:\s*(?:,|and)\s*" + FILES + r")*)(?:\s+pass(?:es)?)?$", re.I)
NOUNS = {'row': 'tr', 'rows': 'tr', 'button': 'button', 'buttons': 'button', 'link': 'a', 'links': 'a', 'item': 'li', 'items': 'li'}
PRED_START = r"(?:text\s+)?(?:begins|starts|never|not|does not|doesn't|lists|shows?|says|has|contains|disabled|enabled|is|are|title|titled)\b"
HOLES = {'qualifying', 'ticket', 'id', 'this', 'this ticket', 'n', 'the ticket', 'ticket id'}


def _quotes(s):
    """Pure: (s with each quoted text as \x00<i>\x00, [texts])."""
    words = []

    def rep(m):
        words.append(next(g for g in m.groups() if g is not None).strip())
        return '\x00%d\x00' % (len(words) - 1)
    return QUOTED.sub(rep, s), words


def _back(s, words):
    return re.sub('\x00(\\d+)\x00', lambda m: "'%s'" % words[int(m.group(1))], s)


PROOF = re.compile(r"\((" + r"tools/[\w-]+-tests/[\w./-]+\.(?:php|mjs|py|cjs)" + r"):\s*((?:[^()]|\([^()]*\))+)\)")


def _proofs(text):
    """Pure (#2263 B4): (text with each "(tools/…-tests/<file>: <PASS line words>[; <file>: <words>])" as \x01<i>\x01, [[(test, words)]]).
    The item names the test that reads the check before it, and the words of that test's own PASS line."""
    found = []

    def rep(m):
        inner = m.group(1) + ': ' + m.group(2)
        found.append([(a.group(1), a.group(2).strip()) for a in re.finditer(r"(tools/[\w-]+-tests/[\w./-]+\.(?:php|mjs|py|cjs)):\s*(.+?)(?=;\s*tools/|$)", inner)])
        return ' \x01%d\x01' % (len(found) - 1)
    return PROOF.sub(rep, text), found


def _segments(text):
    """Pure: the item's parts: split on ' · ' and ';' outside quotes."""
    s, words = _quotes(text)
    out = []
    for a in re.split(r'\s+\u00b7\s+|;\s+|;$', s):
        a = a.strip().rstrip('.').strip()
        if a:
            out.append((a, words))
    return out


def _pred(pred, words, no=''):
    """Pure: one predicate on a selector, as ({op, words|n}, leftover) or (None, the whole text)."""
    Q = '\x00(\\d+)\x00'
    w = lambda m, i=1: words[int(m.group(i))]
    tries = [
        (r'(?:text\s+)?(?:begins|starts)(?:\s+with)?\s+' + Q, lambda m: {'op': 'begins', 'words': w(m)}),
        (r"(?:never|not|does not|doesn't|no)\s+(?:contains?|shows?|says|has)\s+" + Q, lambda m: {'op': 'lacks', 'words': w(m)}),
        (r'(?:lists|shows|has)\s+(\d+)\s+(?:items?|rows?|entries|lines|cards)\b', lambda m: {'op': 'count', 'n': int(m.group(1))}),
        (r'(?:shows?|says|reads|contains|has|names|displays)\s+' + Q, lambda m: {'op': 'has', 'words': w(m)}),
        (r"(?:shows?|says|names|displays)\s+(?:the|its)\s+ticket(?:'s)?\s+number\b", (lambda m: {'op': 'has', 'words': no}) if no else None),
        (r'(?:(?:is|are)\s+)?disabled\b', lambda m: {'op': 'disabled'}),
        (r'(?:(?:is|are)\s+)?enabled\b', lambda m: {'op': 'enabled'}),
        (r'(?:with\s+)?(?:the\s+|a\s+|its\s+)?title\s+' + Q + r'|titled\s+' + Q, lambda m: {'op': 'title', 'words': words[int(m.group(1) or m.group(2))]}),
        (r'(?:(?:is|are)\s+)?(?:shown|visible|present|on the page)\b', lambda m: {'op': 'exists'}),
    ]
    for rx, mk in tries:
        m = re.match(rx, pred, re.I)
        if m and mk:
            return mk(m), pred[m.end():].strip(' ,')
    return None, pred


def _check_clause(c, words, no=''):
    """Pure: one check clause as [check]; a check is {kind: sel|words|layout|unread, ...} with its text."""
    out = []
    for sub in re.split(r',?\s+and\s+(?=(?:every\s+|each\s+|all\s+|both\s+|the\s+)?' + SELECTOR + r')', c):
        sub = sub.strip(' ,')
        m = re.match(r'^(?:(every|each|all|both|the)\s+)?(' + SELECTOR + r')(?:\s+(rows?|buttons?|links?|items?|text))?\b\s*(.*)$', sub, re.I)
        if m:
            sel = m.group(2) + ((' ' + NOUNS[m.group(3).lower()]) if m.group(3) and m.group(3).lower() in NOUNS else '')
            every = bool(m.group(1)) and m.group(1).lower() in ('every', 'each', 'all', 'both')
            rest = m.group(4).strip()
            if not rest:
                out.append({'kind': 'unread', 'text': _back(sub, words), 'why': 'it says nothing to check on %s' % sel}); continue
            for pr in re.split(r'(?:,\s*|\s+and\s+)(?=' + PRED_START + ')', rest, flags=re.I):
                while pr:
                    ck, left = _pred(pr, words, no)
                    if ck is None:
                        out.append({'kind': 'unread', 'text': '%s %s' % (sel, _back(pr, words)), 'why': 'not a check the code can map to %s' % sel}); break
                    ck.update(kind='sel', sel=sel, all=every, text='%s %s' % (sel, _back(pr[:len(pr) - len(left)].strip(' ,'), words)))
                    out.append(ck)
                    pr = left
            continue
        m = re.match(r'^(?:the\s+page\s+)?(?:scroll\s*width|scrollWidth)\s*(?:<=|\u2264|<|is at most)\s*(\d{3,4})(?:px)?$', sub, re.I)
        if m:
            out.append({'kind': 'layout', 'width': int(m.group(1)), 'text': _back(sub, words)}); continue
        if re.match(r'^(?:the\s+page\s+(?:has\s+)?)?no sideways scroll(?:\s+at\s+(\d{3,4}))?$', sub, re.I):
            wm = re.search(r'(\d{3,4})', sub)
            out.append({'kind': 'layout', 'width': int(wm.group(1)) if wm else 0, 'text': _back(sub, words)}); continue
        m = re.match(r'^(?:the\s+page\s+)?(?:shows?|says|reads|displays)\s+\x00(\d+)\x00$|^\x00(\d+)\x00\s+(?:shows?|is shown|appears|is on (?:it|the page))$', sub, re.I)
        if m:
            out.append({'kind': 'words', 'words': words[int(m.group(1) or m.group(2))], 'text': _back(sub, words)}); continue
        out.append({'kind': 'unread', 'text': _back(sub, words), 'why': 'no selector, quoted words or test in it for the code to read'})
    return out


def find_test(name, page='', docs=DOCS):
    """(repo path, '') for a test named in an item, or ('', why). A bare file name answers to one file of that name under tools/*-tests/;
    several are narrowed to those whose text names the item's page (its last part, spaces and dashes ignored)."""
    if '/' in name:
        return (name, '') if os.path.isfile(os.path.join(docs, name)) else ('', 'no such test in the repo')
    import glob
    c = sorted(os.path.relpath(f, docs).replace(os.sep, '/') for f in glob.glob(os.path.join(docs, 'tools', '*-tests', '**', name), recursive=True))
    if not c:
        return '', 'no test named %s under tools/*-tests/' % name
    if len(c) > 1 and page:
        key = re.sub(r'[^a-z0-9]', '', page.split('?')[0].rstrip('/').rsplit('/', 1)[-1].lower())
        hit = [f for f in c if key and key in re.sub(r'[^a-z0-9]', '', open(os.path.join(docs, f), errors='replace').read().lower())]
        c = hit or c
    if len(c) > 1:
        return '', '%d tests are named %s (%s): name its folder' % (len(c), name, ', '.join(c[:4]))
    return c[0], ''


def item_plan(item, secs=None, olds=None, known=None, ticket=0, no='', prev=None, docs=DOCS):
    """Pure but for finding a test's file: what the code reads for one item, as {ctx, pages, tests, checks}.
    ctx {page, who, sizes, why}: the page and condition the item states ("Same" takes the item before's); why says what condition the
    code can't set (then its page checks are Unread). checks: every check the item names, each {kind, text, ...}."""
    text = item['text']
    same = re.match(r'^\s*same\b', text, re.I)
    ctx = {k: prev[k] for k in ('page', 'who', 'sizes') if same and prev and k in prev}
    ctx.setdefault('who', 'executive'); ctx.setdefault('sizes', list(WIDTHS)); ctx['why'] = ''
    sizes_named = []
    checks, tests = [], []
    text, proofs = _proofs(text)
    for seg, words in _segments(text):
        if '\x01' in seg:   # #2263 B4: a check the item proves by a named test: read through that test's own PASS line
            parts = re.split(r'\s*\x01(\d+)\x01\s*', seg)
            tail = parts[-1].strip(' ,')
            share = tail if re.match(r'^(?:is|are|was|were)\b[\w\s-]{0,40}$', tail, re.I) else ''
            for k in range(0, len(parts) - 1, 2):
                piece = re.sub(r'^(?:(?:,|and|or)\s+)+|^,\s*', '', parts[k].strip(' ,')).strip()
                piece = re.sub(r'^(?:same\b,?|manual\b:?|live\s*:)\s*', '', piece, flags=re.I).strip() or piece
                pr = proofs[int(parts[k + 1])]
                checks.append({'kind': 'bytest', 'text': _back(piece + (' ' + share if share else ''), words), 'proofs': pr})
            if share or not tail:
                continue
            seg = re.sub(r'^(?:(?:,|and|or)\s+)+', '', tail).strip()
            if not seg:
                continue
        low = seg.lower()
        m = re.match(r'^same\b,?\s*(.*)$', seg, re.I)
        if m:
            if not ctx.get('page'):
                ctx['why'] = 'it says "Same" and no item before it names a page'
            seg = m.group(1).strip()
            if not seg:
                continue
            if not re.match(r'^(?:with no|without)\s', seg, re.I) and not PAGE_AT.match(seg):
                ctx['why'] = 'its condition (%s) is not one the code can set: it reads only the ticket under verification' % _back(seg, words)
                continue
        m = re.match(r'^on\s+(TRV-\d{8}-\d+),?\s*(.*)$', seg, re.I)
        if m:
            seg = m.group(2).strip()
            if not seg:
                continue
        m = re.match(r'^live\s*:\s*(.*)$', seg, re.I)
        if m:
            seg = m.group(1).strip()
        if re.match(r'^manual\b', seg, re.I):
            checks.append({'kind': 'unread', 'text': _back(seg, words), 'why': 'a manual check, not read by the code'}); continue
        m = PAGE_AT.match(seg)
        if m:
            ctx['page'] = m.group(1) + (m.group(2) or '')
            rest = m.group(3).strip(' ,')
            if re.match(r'^(?:with no|without)\s+[\w -]+$', rest, re.I):
                if m.group(2):
                    ctx['why'] = 'its page has a query and says %s' % rest
                continue
            seg = rest
            if not seg:
                continue
        if WHO.match(seg):
            w = WHO.match(seg).group(1).lower()
            ctx['who'] = 'founder' if w in ('founder', 'test founder', 'jason') else 'public' if w in ('signed out', 'visitor', 'public') else 'executive'
            continue
        if SIZES.match(seg):
            sizes_named = [int(x) for x in re.findall(r'\d{3,4}', seg)]
            continue
        m = TESTS.match(seg)
        if m and (re.match(r'^(?:the\s+)?tests?', seg, re.I) or not re.search(r'\s', seg.replace(', ', ',').replace(' and ', ','))):
            for t in re.findall(FILES, m.group(1)):
                tests.append(t)
            continue
        for t in donewhen.TEST_PATH.findall(seg):
            tests.append(t)
        for t in donewhen.NAMED_TEST.findall(seg):
            tests.append(t)
        if donewhen.TEST_PATH.search(seg) or donewhen.NAMED_TEST.search(seg):
            continue
        checks.extend(_check_clause(seg, words, no))
    if sizes_named:
        ctx['sizes'] = sizes_named
    if not ctx.get('page') and (item.get('pages') or []):
        ctx['page'] = item['pages'][0]
    page = ctx.get('page') or ''
    hole = re.search(r'<([^>]+)>', page)
    if hole:
        if hole.group(1).strip().lower() in HOLES and ticket:
            page = page.replace(hole.group(0), str(ticket))
        else:
            ctx['why'] = ctx['why'] or 'its page holds a placeholder %s the code can\'t fill' % hole.group(0)
    ctx['page'] = page
    # #2263 move 20671: an item read as the Founder is read as the test Founder (CHECK_ACCOUNTS' staff.founder; live-read.mjs signs it in
    # for those pages, pressing nothing); a block without it says so on the page's read (Unread, never a pass)
    for c in checks:   # a layout check names its width: read the page at it too
        if c['kind'] == 'layout' and c['width'] and c['width'] not in ctx['sizes']:
            ctx['sizes'] = ctx['sizes'] + [c['width']]
    known = known if known is not None else {}
    proved = sorted({t for c in checks if c['kind'] == 'bytest' for t, _ in c['proofs']})
    paths = []
    for t in tests:
        if '/' in t:
            path, why = t, ''
        elif re.search(r'\.(?:php|mjs|py|cjs)$', t):
            path, why = find_test(t, page, docs)
        else:
            path = known.get(t) or known.get(re.sub(r'[-_]?tests?$', '', t)) or ''
            why = '' if path else 'no test named %s under tools/*-tests/' % t
        if path:
            if path not in [p for p, _ in paths]:
                paths.append((path, ''))
        else:
            checks.append({'kind': 'unread', 'text': 'test %s' % t, 'why': why})
    # #2377 (move 20815, item 3): a check the code couldn't map on its own is still read by code when a test line the item names says it in so
    # many words ("A; B (tools/…: A; B)": the proof sits after B, but its PASS line says A too). Ticket 2's item 2 went to a session for this.
    flat = lambda s: re.sub(r'[^a-z0-9#]+', ' ', (s or '').lower()).strip()
    for c in checks:
        if c['kind'] != 'unread' or not flat(c['text']):
            continue
        if len(flat(c['text']).split()) < 3:   # a short check ("go") is never read off another's line (CTO, #2377 round 1)
            continue
        pr = [p for b in checks if b['kind'] == 'bytest' for p in b['proofs'] if (' ' + flat(c['text']) + ' ') in (' ' + flat(p[1]) + ' ')]   # whole words
        if pr:
            text_ = c['text']; c.clear(); c.update(kind='bytest', text=text_, proofs=pr)
    for i, c in enumerate(checks):
        c['key'] = '%d.%d' % (item['n'], i + 1)
    pages = []
    if page and not ctx['why']:   # read in the item's own condition, or not at all
        pages.append({'page': page, 'who': ctx['who'], 'sizes': list(ctx['sizes']), 'what': text[:300],
                      'shows': [c['words'] for c in checks if c['kind'] == 'words'],
                      'checks': [{k: c[k] for k in ('key', 'sel', 'op', 'n', 'words', 'all') if k in c} for c in checks if c['kind'] == 'sel']})
    return {'ctx': ctx, 'pages': pages, 'tests': [p for p, _ in paths], 'checks': checks, 'runs': sorted(set([p for p, _ in paths]) | set(proved))}


def merged_dw(items, plans):
    """Pure: the one read for every item: each page (query and all) once, with every item's words and selector checks on it."""
    out = {}
    for pl in plans:
        for p in pl['pages']:
            e = out.setdefault((p['page'], p['who']), dict(p, shows=[], checks=[], sizes=[]))
            for w in p.get('sizes') or []:
                if w not in e['sizes']:
                    e['sizes'].append(w)
            for w in p.get('shows') or []:
                if w not in e['shows']:
                    e['shows'].append(w)
            e['checks'].extend(p.get('checks') or [])
    return {'done_when': '\n'.join(i['text'] for i in items), 'pages': list(out.values())}   # #21221: whole, so reads() sees every item


def _said(c, r):
    if c.get('op') == 'count':
        return '%s found' % r.get('count', 0)
    return (r.get('saw') or '')[:60]


def judge_item(item, plan, read_pages, test_results, url=''):
    """Pure: (verdict, evidence) for one item: each check it names, read and passed, read and failed, or not read (and why)."""
    ctx, parts, bad, unread, good = plan['ctx'], [], 0, 0, 0
    page = ctx.get('page') or ''
    reads = {int(x.get('width') or 0): x for x in read_pages if x.get('page') == page and x.get('who', ctx.get('who')) == ctx.get('who')}   # #2263: the page as the item's own login
    sizes = ctx.get('sizes') or list(WIDTHS)
    for c in plan['checks']:
        if c['kind'] == 'unread':
            unread += 1; parts.append('%s: not read (%s)' % (c['text'], c['why'])); continue
        if c['kind'] == 'bytest':   # #2263 B4: read through the test it names: that test's own PASS line, never the test's overall result
            for t, w in c['proofs']:
                r = next((x for x in test_results if x.get('test') == t), None)
                lines = str((r or {}).get('output') or '').splitlines()
                hit = lambda pre: [ln.strip() for ln in lines if ln.lstrip().startswith(pre) and w.lower() in ln.lower()]
                p_, f_ = hit('PASS'), hit('FAIL')
                if r is None or (r.get('ok') is not True and not p_ and not f_):
                    unread += 1; parts.append('%s: not read (%s did not run: %s)' % (c['text'], t, (r or {}).get('why') or 'no result'))
                elif f_:
                    bad += 1; parts.append('%s: FAILED (%s: "%s")' % (c['text'], t, f_[0][:200]))
                elif p_:
                    good += 1; parts.append('%s: passed (%s: "%s"%s)' % (c['text'], t, p_[0][:200], ', %d lines' % len(p_) if len(p_) > 1 else ''))
                else:
                    unread += 1; parts.append('%s: not read (no line of %s says "%s")' % (c['text'], t, w[:120]))
            continue
        if ctx.get('why') or not page:
            unread += 1; parts.append('%s: not read (%s)' % (c['text'], ctx.get('why') or 'it names no page to read it on')); continue
        for w in ([c['width']] if c['kind'] == 'layout' and c.get('width') else sizes):
            r = reads.get(w)
            if r is None or not r.get('read'):
                unread += 1; parts.append('%s at %d: not read (%s)' % (c['text'], w, (r or {}).get('why') or 'no read came back')); continue
            if c['kind'] == 'layout':
                ok = bool(r.get('wide')) if 'wide' in r else next((s.get('found') for s in r.get('shows') or [] if s.get('words') == 'layout: no sideways scroll'), None)
                ok = None if ok is None else bool(ok)
                why = '%s wide in %s' % (r.get('scrollW', '?'), r.get('viewW', w))
            elif c['kind'] == 'words':
                ok = next((s.get('found') for s in r.get('shows') or [] if s.get('words') == c['words']), None)
                why = 'on the page' if ok else 'not on the page'
            else:
                x = next((y for y in r.get('checks') or [] if y.get('key') == c['key']), None)
                ok = None if x is None else x.get('ok')
                why = (x or {}).get('why') or (_said(c, x) if x else 'the read did not evaluate it')
            if ok is None:
                unread += 1; parts.append('%s at %d: not read (%s)' % (c['text'], w, why))
            elif ok:
                good += 1; parts.append('%s at %d: passed (%s)' % (c['text'], w, why))
            else:
                bad += 1; parts.append('%s at %d: FAILED (%s)' % (c['text'], w, why))
    if page and not ctx.get('why'):   # the standing layout (R17): evidence for the layout only, never a Go by itself
        for w in sizes:
            r = reads.get(w)
            if r and r.get('read'):
                lay = [s.get('words') for s in r.get('shows') or [] if str(s.get('words', '')).startswith('layout:') and s.get('found') is False]
                if lay:
                    bad += 1; parts.append('%s at %d: layout FAILED ("%s")' % (page, w, '", "'.join(lay)))
                else:
                    parts.append('%s at %d: opened, no sideways scroll (layout only)' % (page, w))
    for t in plan['tests']:
        r = next((x for x in test_results if x.get('test') == t), None)
        if r is None or r.get('ok') is None:
            unread += 1; parts.append('test %s: not run (%s)' % (t, (r or {}).get('why') or 'no result'))
        elif r.get('ok'):
            good += 1; parts.append('test %s: passed' % t)
        else:
            bad += 1; parts.append('test %s: FAILED (%s)' % (t, str(r.get('why') or '')[:200]))
    if not plan['checks'] and not plan['tests']:
        return 'Unread', ('it names no check the code can read (a selector, quoted words, a layout or a test)' + ('; ' + '; '.join(parts) if parts else '') + (' · run: %s' % url if url and parts else ''))[:1400]
    ev = '; '.join(parts) + (' · run: %s' % url if url else '')
    return ('No-go' if bad else 'Unread' if unread or not good else 'Go'), ev[:1400]


def add_verify_move(d, ticket, call, run, items, session, by=''):
    """Pure: the move {n, event: verify_ticket, ticket, call, run, items, evidence, session[, by]}; edits d, returns n.
    by: who dispatched it (support-verify's payload): a hand-run verify (a session's dispatch, not the page's Verify now) is recorded by the
    site on its run and its sender (SupportRun::handVerify; Jason, 2026-12-24, #2263 move 20666: move 239 was refused)."""
    if not str(call).startswith('sv-') or not items or not str(session).strip():
        raise SystemExit('refused: a verify move names its call (sv-…), its items and its session')
    for i in items:
        if i.get('verdict') not in ('Go', 'No-go', 'Unread') or not str(i.get('evidence') or '').strip():
            raise SystemExit('refused: each item is Go, No-go or Unread with its evidence')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'event': 'verify_ticket', 'ticket': int(ticket), 'task': 0, 'call': str(call), 'run': str(run),
                       'items': items, 'evidence': '; '.join('item %d %s' % (i['n'], i['verdict']) for i in items), 'session': str(session).strip()})
    if str(by or '').strip():
        d['moves'][-1]['by'] = str(by).strip()[:80]
    return n


def send_verify_move(ticket, call, run, items, session, local=False, by=''):
    """The move on main's releases/support-moves.json (n taken on main's copy), or the local file."""
    import support_move
    if local:
        d = json.load(open(support_move.FILE)) if os.path.exists(support_move.FILE) else {'moves': []}
        n = add_verify_move(d, ticket, call, run, items, session, by)
        with open(support_move.FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, support_move.REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_verify_move(d, ticket, call, run, items, session, by), 'Support move: Verify by code %s (ticket %s)' % (call[:40], ticket))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def ticket_run(ticket, no, call, raw, mirror='', gh=None, record=False, out='live-read', runner=None, local=False, info=None):
    """The whole Verify by code for one support ticket: returns [{n, item, verdict, evidence}] (and records it with --record)."""
    items = ticket_items(raw)
    known = donewhen.tests_known()
    plans, prev = [], None
    for i in items:
        pl = item_plan(i, known=known, ticket=ticket, no=no, prev=prev)
        plans.append(pl); prev = pl['ctx']
    dw = merged_dw(items, plans)
    read_pages, url = [], ''
    if dw['pages']:
        res = vr.run_all(gh or vr.GH(), '', {'done_when': dw['done_when'], 'pages': dw['pages']}, ticket, call, os.path.join(out, call))
        url = next((r.get('url') for r in res if r.get('read') == 'verify' and r.get('url')), '')
        f = os.path.join(out, call, 'verifier', 'verify', 'donewhen.json')
        if os.path.isfile(f):
            try:
                read_pages = json.load(open(f)).get('pages') or []
            except ValueError:
                read_pages = []
    tests = sorted({t for pl in plans for t in pl.get('runs', pl['tests'])})
    results = (runner or donewhen.run_tests)([{'test': t, 'what': 'Done-when'} for t in tests], mirror, None) if tests and mirror else \
        [{'test': t, 'ok': None, 'why': 'no live mirror here to run it on'} for t in tests]
    run = os.environ.get('GITHUB_RUN_ID') and 'https://github.com/%s/actions/runs/%s' % (os.environ.get('GITHUB_REPOSITORY') or vr.REPO, os.environ['GITHUB_RUN_ID']) or 'by hand'
    outv = []
    for i, pl in zip(items, plans):
        v, ev = judge_item(i, pl, read_pages, results, url)
        outv.append({'n': i['n'], 'item': i['text'], 'verdict': v, 'evidence': ev})
    if record and outv:
        who = 'support-live-read (workflow run %s)' % (os.environ.get('GITHUB_RUN_ID') or 'by hand')
        n = send_verify_move(ticket, call, run, outv, who, local=local, by=os.environ.get('VERIFY_BY', ''))
        if info is not None:
            info['move'] = n
    return outv


def summary_line(no, call, res, move=None):
    """Pure (#2263 B3): the run's one line: what was recorded, so a red run (a No-go) isn't taken for a broken check."""
    v = '; '.join('item %d %s' % (r['n'], r['verdict']) for r in res) or 'no items'
    return 'Verify by code %s (%s): %s, verdicts %s' % (no, call, ('recorded: move %s' % move) if move else 'not recorded', v)


def main(argv):
    if len(argv) > 1 and argv[1] == 'ticket':
        import argparse
        a = argparse.ArgumentParser(prog='support_verify.py ticket')
        a.add_argument('cmd'); a.add_argument('--ticket', type=int, required=True); a.add_argument('--no', default=''); a.add_argument('--call', required=True)
        a.add_argument('--items-env', default='ITEMS'); a.add_argument('--mirror', default=''); a.add_argument('--record', action='store_true'); a.add_argument('--local', action='store_true')
        a.add_argument('--out', default='live-read')
        o = a.parse_args(argv[1:])
        info = {}
        try:
            res = ticket_run(o.ticket, o.no, o.call, os.environ.get(o.items_env, ''), o.mirror, record=o.record, out=o.out, local=o.local, info=info)
        except SystemExit as x:
            print('VERIFY NOT RECORDED for %s (%s): %s' % (o.no or o.ticket, o.call, x)); return 1
        for r in res:
            print('ITEM %d %s (%s)' % (r['n'], r['verdict'], r['evidence'][:300]))
        line = summary_line(o.no or o.ticket, o.call, res, info.get('move'))
        print(line)
        if os.environ.get('GITHUB_STEP_SUMMARY'):
            with open(os.environ['GITHUB_STEP_SUMMARY'], 'a') as f:
                f.write('### %s\n\n' % line + ''.join('- item %d **%s**: %s\n' % (r['n'], r['verdict'], r['evidence'].replace('\n', ' ')[:600]) for r in res)
                        + ('\nA red run means an item is No-go (the ticket goes back to Resolving): the check ran and was recorded.\n' if any(r['verdict'] == 'No-go' for r in res) else ''))
        if not res:
            print("COULDN'T CHECK %s: the site sent no Done-when items" % (o.no or o.ticket)); return 1
        return 1 if any(r['verdict'] == 'No-go' for r in res) else 0
    return main_zips(argv)


def main_zips(argv):
    zips = [a for a in argv[1:] if a.endswith('.zip')] or [a for a in argv[1:] if a not in ('run', '--record')]
    bad = 0
    for z in zips:
        v, line, _ = one(z, record='--record' in argv)
        print('RESULT %s %s (%s)' % (z, v, line))
        # #2263 r5i2: a release that names no page, or a page that couldn't be read, is "couldn't check" with a Next, not a failure (the machinery's
        # to say, never the ticket's); a No-go, or a record the queue refused, turns the run red
        if v == 'Unread' and 'NOT RECORDED' not in line and 'MOVE NOT SENT' not in line:
            print("COULDN'T CHECK %s. Next: name the page its Done-when should show (or read it by hand); the Project Manager decides the Go." % z)
        bad += v == 'No-go' or 'NOT RECORDED' in line or 'MOVE NOT SENT' in line
    return 1 if bad else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
