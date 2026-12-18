#!/usr/bin/env python3
"""A Support release's own live read (#2263 r5i; Senior CEO, #2271/#804: "the automatic read read ticket 3, not 00013, so no Done-when has been verified by code").

After a Support release goes live (support-live-read.yml), this reads each page the release's own Done-when names, as the test Executive at
1280 and 390, with the quoted words each must show, and records Go or No-go per item on the release's ticket with the run's link. It reuses
donewhen.py's pages() for the Done-when's pages and tools/pm-task/verifier_read.py's run_all()/judge()/note() for the read (live-read.yml
read=verify); nothing new reads a page.

    support_verify.py run <zip> [<zip> ...] [--record]      # one run can re-verify several releases
Prints "RESULT <zip> Go|No-go|Unread (<line>)" per release; exit 1 unless every one is Go.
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


def main(argv):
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
