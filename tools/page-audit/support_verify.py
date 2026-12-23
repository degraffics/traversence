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
    """Pure: the site's items ([{text, pages}] or bare strings) as [{'n', 'text', 'pages'}]; at most 20."""
    try:
        d = json.loads(raw or '[]')
    except ValueError:
        d = []
    out = []
    for i, x in enumerate(d if isinstance(d, list) else []):
        t = x.get('text') if isinstance(x, dict) else x
        if not isinstance(t, str) or not t.strip():
            continue
        pg = [p for p in ((x.get('pages') if isinstance(x, dict) else None) or []) if isinstance(p, str) and re.match(r'^/admin/[\w/-]+$', p)]
        out.append({'n': len(out) + 1, 'text': t.strip()[:1000], 'pages': pg[:4]})
    return out[:20]


def item_plan(item, secs=None, olds=None, known=None):
    """Pure: what the code reads for one item: (pages [{page, who, sizes, shows, what}], tests [repo path]). The site's pages carry the
    item's quoted words too; a test is a path the item writes (tools/…-tests/…) or a "<name>-test passes" name found under tools/."""
    text = item['text']
    pages = {p['page']: p for p in donewhen.pages(text, secs or {}, olds or {})}
    words = []   # the item's quoted words (what its page must show), as donewhen quotes them
    for m in donewhen.QUOTE.finditer(text):
        w = next((g for g in m.groups() if g), '').strip()
        if 2 <= len(w) <= 300 and w not in words:
            words.append(w)
    for p in item.get('pages') or []:
        e = pages.setdefault(p, {'page': p, 'who': 'executive', 'sizes': list(WIDTHS), 'shows': [], 'what': text[:300]})
        for w in words:
            if w not in e['shows']:
                e['shows'].append(w)
    known = known if known is not None else {}
    tests = []
    for spec, _ in donewhen.named_tests(text):
        path = spec if '/' in spec else known.get(spec) or known.get(re.sub(r'[-_]?tests?$', '', spec))
        if path and path not in tests:
            tests.append(path)
    return list(pages.values()), tests


def merged_dw(items, plans):
    """Pure: the one read for every item: its pages together, each page's words from every item that names it."""
    out = {}
    for (pages, _t) in plans:
        for p in pages:
            e = out.setdefault(p['page'], dict(p, shows=[]))
            for w in p.get('shows') or []:
                if w not in e['shows']:
                    e['shows'].append(w)
    return {'done_when': '\n'.join(i['text'] for i in items)[:2000], 'pages': list(out.values())}


def judge_item(item, pages, tests, read_pages, test_results, url=''):
    """Pure: (verdict, evidence) for one item from the read's donewhen.json pages and its tests' results [{test, ok, why}]."""
    parts, bad, unread = [], 0, 0
    for p in pages:
        mine = set(p.get('shows') or [])
        for w in WIDTHS:
            r = next((x for x in read_pages if x.get('page') == p['page'] and int(x.get('width') or 0) == w), None)
            if r is None or not r.get('read'):
                unread += 1
                parts.append('%s at %d: not read (%s)' % (p['page'], w, (r or {}).get('why') or 'no read came back'))
                continue
            miss = [s.get('words') for s in (r.get('shows') or []) if s.get('found') is False and (s.get('words') in mine or str(s.get('words', '')).startswith('layout:'))]
            seen = [s.get('words') for s in (r.get('shows') or []) if s.get('found') and s.get('words') in mine]
            if miss:
                bad += 1
                parts.append('%s at %d: read; missing or failed: "%s"' % (p['page'], w, '", "'.join(map(str, miss))))
            else:
                parts.append('%s at %d: read%s, no sideways scroll' % (p['page'], w, (', "%s" on it' % '", "'.join(map(str, seen))) if seen else ''))
    for t in tests:
        r = next((x for x in test_results if x.get('test') == t), None)
        if r is None or r.get('ok') is None:
            unread += 1
            parts.append('test %s: not run (%s)' % (t, (r or {}).get('why') or 'no result'))
        elif r.get('ok'):
            parts.append('test %s: passed' % t)
        else:
            bad += 1
            parts.append('test %s: failed (%s)' % (t, str(r.get('why') or '')[:200]))
    if not pages and not tests:
        return 'Unread', 'it names no page, ticket number or test the code can read (name one, or read it by hand)'
    ev = '; '.join(parts) + (' · run: %s' % url if url else '')
    return ('No-go' if bad else 'Unread' if unread else 'Go'), ev[:1400]


def add_verify_move(d, ticket, call, run, items, session):
    """Pure: the move {n, event: verify_ticket, ticket, call, run, items, evidence, session}; edits d, returns n."""
    if not str(call).startswith('sv-') or not items or not str(session).strip():
        raise SystemExit('refused: a verify move names its call (sv-…), its items and its session')
    for i in items:
        if i.get('verdict') not in ('Go', 'No-go', 'Unread') or not str(i.get('evidence') or '').strip():
            raise SystemExit('refused: each item is Go, No-go or Unread with its evidence')
    n = max([int(m.get('n', 0)) for m in d['moves']] + [0]) + 1
    d['moves'].append({'n': n, 'event': 'verify_ticket', 'ticket': int(ticket), 'task': 0, 'call': str(call), 'run': str(run),
                       'items': items, 'evidence': '; '.join('item %d %s' % (i['n'], i['verdict']) for i in items), 'session': str(session).strip()})
    return n


def send_verify_move(ticket, call, run, items, session, local=False):
    """The move on main's releases/support-moves.json (n taken on main's copy), or the local file."""
    import support_move
    if local:
        d = json.load(open(support_move.FILE)) if os.path.exists(support_move.FILE) else {'moves': []}
        n = add_verify_move(d, ticket, call, run, items, session)
        with open(support_move.FILE, 'w') as f:
            json.dump(d, f, indent=1); f.write('\n')
        return n
    import checkout
    old, checkout.REL = checkout.REL, support_move.REL
    old_norm, checkout.norm = checkout.norm, (lambda d: d if isinstance(d, dict) and isinstance(d.get('moves'), list) else {'moves': []})
    try:
        return checkout.commit_to_main(lambda d: add_verify_move(d, ticket, call, run, items, session), 'Support move: Verify by code %s (ticket %s)' % (call[:40], ticket))
    finally:
        checkout.REL, checkout.norm = old, old_norm


def ticket_run(ticket, no, call, raw, mirror='', gh=None, record=False, out='live-read', runner=None, local=False):
    """The whole Verify by code for one support ticket: returns [{n, item, verdict, evidence}] (and records it with --record)."""
    items = ticket_items(raw)
    secs = donewhen.sections(mirror) if mirror and os.path.isdir(mirror) else {}
    olds = donewhen.old_pages(mirror) if mirror and os.path.isdir(mirror) else {}
    plans = [item_plan(i, secs, olds, donewhen.tests_known()) for i in items]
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
    tests = sorted({t for _, ts in plans for t in ts})
    results = (runner or donewhen.run_tests)([{'test': t, 'what': 'Done-when'} for t in tests], mirror, None) if tests and mirror else \
        [{'test': t, 'ok': None, 'why': 'no live mirror here to run it on'} for t in tests]
    run = os.environ.get('GITHUB_RUN_ID') and 'https://github.com/%s/actions/runs/%s' % (os.environ.get('GITHUB_REPOSITORY') or vr.REPO, os.environ['GITHUB_RUN_ID']) or 'by hand'
    outv = []
    for i, (pages, ts) in zip(items, plans):
        v, ev = judge_item(i, pages, ts, read_pages, results, url)
        outv.append({'n': i['n'], 'item': i['text'], 'verdict': v, 'evidence': ev})
    if record and outv:
        who = 'support-live-read (workflow run %s)' % (os.environ.get('GITHUB_RUN_ID') or 'by hand')
        send_verify_move(ticket, call, run, outv, who, local=local)
    return outv


def main(argv):
    if len(argv) > 1 and argv[1] == 'ticket':
        import argparse
        a = argparse.ArgumentParser(prog='support_verify.py ticket')
        a.add_argument('cmd'); a.add_argument('--ticket', type=int, required=True); a.add_argument('--no', default=''); a.add_argument('--call', required=True)
        a.add_argument('--items-env', default='ITEMS'); a.add_argument('--mirror', default=''); a.add_argument('--record', action='store_true'); a.add_argument('--local', action='store_true')
        a.add_argument('--out', default='live-read')
        o = a.parse_args(argv[1:])
        try:
            res = ticket_run(o.ticket, o.no, o.call, os.environ.get(o.items_env, ''), o.mirror, record=o.record, out=o.out, local=o.local)
        except SystemExit as x:
            print('VERIFY NOT RECORDED for %s (%s): %s' % (o.no or o.ticket, o.call, x)); return 1
        for r in res:
            print('ITEM %d %s (%s)' % (r['n'], r['verdict'], r['evidence'][:300]))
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
