#!/usr/bin/env python3
"""The verifier's own live read (#2067 r5; decisions/0183's note of 2026-12-17, stage A: "the verifier starts its own live read").

Why (2026-12-17): a verify could not start a live read of its own. #2090's verify needed the live Report, whose body the page read
can't see (it loads lazily), and `queue.py report` was refused (403) inside the verify's session, so a session had to run live-read
by hand (run 50079126763) and the verify posted "unread". #1126's Confirm failed twice as "unread" (moves 16934-16938) the same way.

Now the verify job itself (pm-task.yml, kind verify, with the job's own token: actions write) dispatches live-read.yml for what the
ticket's Done when names, before the verifier judges:
  - read=verify with the Done when's pages (donewhen.py pages: admin as the test Executive, others signed out, 1280 and 390, and the
    quoted words each must show), when it names any page;
  - read=report when it names the Report (the Control Board's Report view, /api/report.php);
  - read=expected when it names expected times or the late count (#2067 r4).
Each run is found by its name ("Live read <read> <call>", live-read.yml's run-name), waited for, its artifact downloaded into
live-read/verifier/<read>/, and judged by code: pass (every page read and every quoted word on it; the Report or the expected summary
read), fail (a page read without its quoted words), unread (a page or a read that couldn't be had). The result is recorded on the
ticket with the run's link ("Live read for the verify (#2067 r5): …"); it is the evidence the verifier reads (live-read/verifier.json),
never the verdict itself: only the verifier's "Verify: pass" sets Done (DecidingPm::verifyVerdict), and these words never start so.

    verifier_read.py reads --dw dw-pages.json --brief-env BRIEF          # prints the reads, one per line
    verifier_read.py run --dw dw-pages.json --brief-env BRIEF --ticket N --call C --out live-read [--record] [--wait 720]
"""
import argparse, datetime, io, json, os, re, subprocess, sys, time, zipfile
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit'))
import sealed  # noqa: E402  (sm-liveread-artifact: tools/page-audit/sealed.py)

REPO = os.environ.get('GITHUB_REPOSITORY') or 'degraffics/traversence'
PREFIX = 'Live read for the verify (#2067 r5): '
REPORT = re.compile(r"\b(?:the (?:standard |live |daily )?Report\b|report\.php|Report view|queue\.py report)")
EXPECTED = re.compile(r"\b(?:expected times?|past expected time|late count|result vs time|Overdue \(#2067)", re.I)


def reads(brief, dw):
    """Pure: which live-read reads a verify needs, from its brief's Done when and donewhen.py's pages: [(read, pages)]."""
    out = []
    pages = [p for p in (dw or {}).get('pages') or [] if isinstance(p, dict) and p.get('page')]
    if pages:
        out.append(('verify', pages))
    text = (dw or {}).get('done_when') or brief or ''
    if REPORT.search(text):
        out.append(('report', []))
    if EXPECTED.search(text):
        out.append(('expected', []))
    return out


def dw_input(dw, limit=60000):
    """Pure: the Done when's pages as live-read.yml's `dw` input (compact JSON, under GitHub's input limit). Whole when it fits; else the
    Done when's text is shortened first (it is context: the read's checks are its pages), then quoted words and pages, each said in the
    input's `cut` (#21221: never a silent cut, never sliced JSON). dw_cut() reads it back."""
    text = (dw or {}).get('done_when') or ''
    d = {'done_when': text, 'pages': (dw or {}).get('pages') or []}
    s = json.dumps(d, separators=(',', ':'), ensure_ascii=False)
    if len(s) > limit:
        d['done_when'] = text[:2000]
        d['cut'] = ['the Done when\'s text: %d of %d characters carried (context only; its checks are the pages)' % (len(d['done_when']), len(text))]
        s = json.dumps(d, separators=(',', ':'), ensure_ascii=False)
    if len(s) > limit:
        ps = d['pages']
        words = sum(len(p.get('shows') or []) for p in ps)
        d['pages'] = [dict(p, shows=(p.get('shows') or [])[:3]) for p in ps][:20]
        kept = sum(len(p.get('shows') or []) for p in d['pages'])
        d['cut'].append('%d of %d quoted words and %d of %d pages carried' % (kept, words, len(d['pages']), len(ps)))
        s = json.dumps(d, separators=(',', ':'), ensure_ascii=False)
    while len(s) > limit and d['pages']:
        d['pages'].pop()
        d['cut'][-1] = '%d of %d quoted words and %d of %d pages carried' % (sum(len(p.get('shows') or []) for p in d['pages']), words, len(d['pages']), len(ps))
        s = json.dumps(d, separators=(',', ':'), ensure_ascii=False)
    return s


def dw_cut(s):
    """Pure: what dw_input could not carry ([] when the read's input is whole)."""
    try:
        return list(json.loads(s or '{}').get('cut') or [])
    except ValueError:
        return ['the read\'s input is not JSON']


def judge(read, files):
    """Pure: (status, line) for one read from its artifact's files {name: bytes}. status: pass | fail | unread."""
    if read == 'verify':
        try:
            d = json.loads(files.get('donewhen.json') or b'{}')
        except ValueError:
            d = {}
        ps = d.get('pages') or []
        if not ps:
            return 'unread', 'the Done when\'s pages: no donewhen.json in the read' if 'donewhen.json' not in files else 'the Done when\'s pages: none read'
        unread = sorted({'%s at %s' % (p.get('page'), p.get('width')) for p in ps if not p.get('read')})
        missing = ['"%s" not on %s at %s' % (s.get('words'), p.get('page'), p.get('width'))
                   for p in ps if p.get('read') for s in (p.get('shows') or []) if s.get('found') is False]
        n = len({p.get('page') for p in ps})
        if unread:
            return 'unread', '%d of %d page reads not read (%s)' % (len(unread), len(ps), '; '.join(unread)[:300])
        if missing:
            return 'fail', '%d page(s) read; quoted words missing: %s' % (n, '; '.join(missing)[:300])
        words = sum(len(p.get('shows') or []) for p in ps)
        return 'pass', '%d page(s) read at %s%s' % (n, ' and '.join(str(w) for w in sorted({p.get('width') for p in ps}, reverse=True)),
                                                   ', every quoted word on them (%d checks)' % words if words else '')
    if read == 'report':
        t = (files.get('report.txt') or b'').decode('utf-8', 'replace')
        lines = [x for x in t.splitlines() if x.strip()]
        return ('pass', 'the live Report read (%d lines)' % len(lines)) if lines else ('unread', 'no Report in the read')
    if read == 'expected':
        try:
            e = json.loads(files.get('queue.json') or b'{}').get('expected')
        except ValueError:
            e = None
        if isinstance(e, dict):
            return 'pass', 'the expected-time summary read: %s open, %s on time, %s late' % (e.get('open'), e.get('on_time'), e.get('late'))
        return 'unread', 'no expected-time summary in the read'
    return 'unread', 'unknown read %s' % read


def overall(results):
    """Pure: unread when any read is unread, else fail when any failed, else pass ('none' when nothing was read)."""
    st = [r['status'] for r in results]
    return 'none' if not st else 'unread' if 'unread' in st else 'fail' if 'fail' in st else 'pass'


def note(ticket, call, results):
    """Pure: the ticket record's words: the overall result, each read's line and its run link."""
    parts = ['%s: %s, %s (run: %s)' % (r['read'], r['status'], r['line'], r.get('url') or 'none') for r in results]
    return PREFIX + '%s · verify call %s · %s. The verifier judges the Done when on these (live-read/verifier.json); this line is its evidence, not its verdict.' % (
        overall(results), call, ' · '.join(parts))


class GH:
    """The REST calls this needs, through `gh api` with the job's token (GH_TOKEN). Tests replace it."""

    def api(self, *a, raw=False):
        p = subprocess.run(['gh', 'api', *a], capture_output=True)
        if p.returncode != 0:
            raise RuntimeError((p.stderr or p.stdout).decode('utf-8', 'replace').strip()[:300])
        return p.stdout if raw else json.loads(p.stdout or b'{}')

    def dispatch(self, inputs):
        args = ['-X', 'POST', 'repos/%s/actions/workflows/live-read.yml/dispatches' % REPO, '-f', 'ref=main']
        for k, v in inputs.items():
            args += ['-f', 'inputs[%s]=%s' % (k, v)]
        self.api(*args, raw=True)

    def runs(self, since):
        return self.api('repos/%s/actions/workflows/live-read.yml/runs?event=workflow_dispatch&per_page=30&created=%%3E%%3D%s' % (REPO, since)).get('workflow_runs', [])

    def run(self, rid):
        return self.api('repos/%s/actions/runs/%d' % (REPO, rid))

    def artifact(self, rid, name='live-read'):
        arts = self.api('repos/%s/actions/runs/%d/artifacts' % (REPO, rid)).get('artifacts', [])
        a = next((x for x in arts if x.get('name') == name), None)
        if not a:
            return None
        z = self.api('repos/%s/actions/artifacts/%d/zip' % (REPO, a['id']), raw=True)
        try:   # sm-liveread-artifact: read once, then deleted (the repository is public; the artifact is sealed, and kept no longer)
            self.api('-X', 'DELETE', 'repos/%s/actions/artifacts/%d' % (REPO, a['id']), raw=True)
        except RuntimeError as e:
            print("::warning::live-read artifact %d wasn't deleted: %s" % (a['id'], e))
        return z


def title(read, call):
    return 'Live read %s %s' % (read, call)


def one(gh, read, pages, dw, ticket, call, wait=720, sleep=time.sleep, now=time.time):
    """Dispatch one read, find its run by name, wait, download and judge it: {'read', 'status', 'line', 'url', 'files'}."""
    since = (datetime.datetime.now(datetime.timezone.utc) - datetime.timedelta(minutes=2)).strftime('%Y-%m-%dT%H:%M:%SZ')
    inputs = {'read': read, 'call': call}
    cut = []
    if read == 'verify':
        inputs.update({'order_id': str(ticket), 'dw': dw_input(dw)})
        cut = dw_cut(inputs['dw'])
    try:
        gh.dispatch(inputs)
    except Exception as e:
        return {'read': read, 'status': 'unread', 'line': 'live-read.yml could not be started: %s' % e, 'url': '', 'files': {}}
    run, end, pause = None, now() + wait, 10
    while now() < end:
        sleep(pause)
        pause = min(30, pause + 5)
        try:
            if run is None:
                run = next((r for r in gh.runs(since) if (r.get('display_title') or r.get('name') or '').strip() == title(read, call)), None)
            else:
                run = gh.run(run['id'])
        except Exception:
            continue
        if run and run.get('status') == 'completed':
            break
    if not run:
        return {'read': read, 'status': 'unread', 'line': 'its live-read run was not found within %d s' % wait, 'url': '', 'files': {}}
    url = run.get('html_url') or 'https://github.com/%s/actions/runs/%s' % (REPO, run['id'])
    if run.get('status') != 'completed':
        return {'read': read, 'status': 'unread', 'line': 'its live-read run was still going after %d s' % wait, 'url': url, 'files': {}}
    files = {}
    try:
        z = gh.artifact(run['id'])
        if z:
            files = sealed.unseal(z)   # sm-liveread-artifact: sealed to LIVE_READ_KEY (a readable artifact is never opened)
    except Exception as e:
        return {'read': read, 'status': 'unread', 'line': 'its artifact could not be read: %s' % e, 'url': url, 'files': {}}
    st, line = judge(read, files)
    if run.get('conclusion') != 'success' and st == 'pass':
        st, line = 'unread', 'its run ended %s' % run.get('conclusion')
    if cut and st == 'pass' and any('quoted words' in x for x in cut):   # #21221: a check not carried is not a pass
        st, line = 'unread', '%s; but over GitHub\'s input limit only %s: split the Done when' % (line, '; '.join(cut))
    elif cut:
        line = '%s (not carried: %s)' % (line, '; '.join(cut))
    return {'read': read, 'status': st, 'line': line, 'url': url, 'files': files}


def run_all(gh, brief, dw, ticket, call, out, wait=720, **kw):
    """Every read the verify needs, each kept under <out>/verifier/<read>/, and <out>/verifier.json: [{read, status, line, url}]."""
    res = []
    for read, pages in reads(brief, dw):
        r = one(gh, read, pages, dw, ticket, call, wait=wait, **kw)
        d = os.path.join(out, 'verifier', read)
        os.makedirs(d, exist_ok=True)
        for n, b in r.pop('files').items():
            if re.fullmatch(r'[\w.-]{1,120}', n):
                open(os.path.join(d, n), 'wb').write(b)
        res.append(r)
    os.makedirs(out, exist_ok=True)
    json.dump({'ticket': ticket, 'call': call, 'result': overall(res), 'reads': res}, open(os.path.join(out, 'verifier.json'), 'w'), indent=1)
    return res


def main(argv=None):
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['reads', 'run'])
    ap.add_argument('--dw', default='dw-pages.json')
    ap.add_argument('--brief-env', default='BRIEF')
    ap.add_argument('--ticket', type=int, default=0)
    ap.add_argument('--call', default='')
    ap.add_argument('--out', default='live-read')
    ap.add_argument('--wait', type=int, default=720)
    ap.add_argument('--record', action='store_true')
    a = ap.parse_args(argv)
    try:
        dw = json.load(open(a.dw))
    except Exception:
        dw = {}
    brief = os.environ.get(a.brief_env, '')
    if a.cmd == 'reads':
        for r, _ in reads(brief, dw):
            print(r)
        return 0
    if not re.fullmatch(r'[\w.-]{1,60}', a.call or ''):
        print('::warning::no call id: the verifier\'s live read needs one to find its run')
        return 0
    res = run_all(GH(), brief, dw, a.ticket, a.call, a.out, wait=a.wait)
    if not res:
        print('its Done when names nothing a live read gives (no page, Report or expected time): no live read dispatched')
        return 0
    line = note(a.ticket, a.call, res)
    print(line)
    if a.record and a.ticket:
        here = os.path.dirname(os.path.abspath(__file__))
        subprocess.run([sys.executable, os.path.join(here, '..', 'page-audit', 'queue.py'), 'record', str(a.ticket), 'decision',
                        '--role', 'verifier', '--note', line[:1900]], check=False)
    return 0


if __name__ == '__main__':
    sys.exit(main())
