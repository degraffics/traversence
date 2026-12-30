#!/usr/bin/env python3
"""No ticket, no work (Jason, 2026-11-28: "Work queue is our only development lane so never bypass it!"; 2026-12-03: "doing
work without a ticket is a NO NO. so how do we ensure this doesnt keep happening.").

The gates: send.py and zipcheck.py refuse a release whose release.json's "ticket" isn't an open ticket; checkout.py refuses a
claim without one (--ticket); tools/batch/batch.py refuses a job without one (an id only); queue.py take refuses an unknown id.
A ticket is open when the site's list of tickets in git names it at Planning, Building or Implementation: that list is
site-audit/results/build-requests.json (the site's own queue, ids, titles and stages, written by gauge-requests.mjs every
hour and within minutes when a ticket becomes Ready to Run). Name a ticket by:
  - its id: 123 or "#123" (the number on https://traversence.com/admin/config/control#cb-wq), or
  - its exact title while its id is still pending: a ticket a session opened with queue.py new (releases/queue-moves.json)
    that the site's list doesn't show yet (the pending-id marker). Once the list shows it, its title resolves to its id.
A ticket the seeds wrote (handoffs/task-seed-*/items.json) counts once the list names it.
Anything else is refused: "No ticket, no work: open it through Create new ticket first."
"""
import functools, glob, inspect, json, os, re

DOCS = os.environ.get('TICKET_DOCS') or os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))   # TICKET_DOCS: tests only
LIST = os.path.join('site-audit', 'results', 'build-requests.json')
MOVES = os.path.join('releases', 'queue-moves.json')
OPEN = ('planning', 'building', 'implementation')
NO = 'No ticket, no work: open it through Create new ticket first (https://traversence.com/admin/config/control#cb-wq), or queue.py new.'
HOW = NO   # kept for the callers that print it


def _docs_now(fn):
    """A default of `docs=DOCS` is read once, at import: a test that points DOCS elsewhere afterwards (or another test that imported this first)
    left closed_within, listed and the rest reading the wrong tree, so test_verifier_closed_2067 failed only in a full page-audit run (#2276).
    This reads DOCS when the function is called with no docs."""
    sig = inspect.signature(fn)

    @functools.wraps(fn)
    def w(*a, **k):
        b = sig.bind_partial(*a, **k)
        if b.arguments.get('docs') is None:
            b.arguments['docs'] = DOCS
        return fn(*b.args, **b.kwargs)
    return w


# #2067 r6e (move 18504, incident 18503): the blueprint's stages build in order (decisions/0183's note of 2026-12-17;
# claude-docs/ticket-blueprint.md). A ticket of a later stage is not delivered or started while one of an earlier stage is open.
STAGE_OF = {2067: 'A', 2125: 'B', 2126: 'C', 2127: 'D'}


def stage_blocker(tid, open_ids):
    """'' when #tid may be delivered or started; else the open earlier-stage ticket that holds it. open_ids: ids still open (not Done)."""
    try:
        mine = STAGE_OF.get(int(tid))
    except (TypeError, ValueError):
        return ''
    if not mine:
        return ''
    opens = {int(i) for i in open_ids}
    if int(tid) not in opens:   # fail closed (r6f): a list that is empty, unreadable or without this ticket proves no earlier stage is closed
        return ('#%d is stage %s of the blueprint and the open-ticket list is empty, unreadable or does not show it: nothing proves the '
                'earlier stages are closed, so it waits (#2067 r6f)' % (int(tid), mine))
    for i, st in sorted(STAGE_OF.items(), key=lambda kv: kv[1]):
        if st < mine and i in opens:
            return ('#%d is stage %s of the blueprint and #%d (stage %s) is still open: stages build in order (#2067 r6e; '
                    'decisions/0183\'s note of 2026-12-17)' % (int(tid), mine, i, st))
    return ''


def _load(docs, rel):
    """main's copy when docs is a git checkout (the list and the moves are written straight to main), else the file."""
    if not os.environ.get('TICKET_DOCS'):
        try:
            import subprocess
            r = subprocess.run(['git', '-C', docs, 'show', 'origin/main:' + rel.replace(os.sep, '/')], capture_output=True, text=True, timeout=20)
            if r.returncode == 0 and r.stdout.strip():
                return json.loads(r.stdout)
        except (OSError, ValueError, subprocess.SubprocessError):
            pass
    try:
        with open(os.path.join(docs, rel), encoding='utf-8') as f:
            return json.load(f)
    except (OSError, ValueError):
        return None


@_docs_now
def listed(docs=DOCS):
    """{id: {'what', 'stage', 'ticket'}} from the site's list in git; {} when there's no list."""
    d = _load(docs, LIST) or {}
    out = {}
    for r in d.get('requests', []) or []:
        try:
            out[int(r.get('id'))] = {'what': str(r.get('what') or ''), 'stage': str(r.get('stage') or ''), 'ticket': str(r.get('ticket') or 'work')}
        except (TypeError, ValueError):
            pass
    return out


@_docs_now
def pending(docs=DOCS):
    """Titles a session opened with queue.py new that the site's list doesn't show yet (their ids are pending)."""
    d = _load(docs, MOVES) or {}
    have = {v['what'] for v in listed(docs).values()}
    out = set()
    for m in d.get('moves', []) or []:
        n = m.get('new') if isinstance(m, dict) else None
        if isinstance(n, dict) and n.get('what'):
            w = ' '.join(str(n['what']).split())
            if w not in have:
                out.add(w)
    for m in d.get('moves', []) or []:   # withdrawn before the site listed them: not pending any more
        if isinstance(m, dict) and m.get('withdraw') and m.get('what'):
            out.discard(' '.join(str(m['what']).split()))
    return out


@_docs_now
def seeded(docs=DOCS):
    """The titles the seeds wrote: goals and their tickets (kept for the tools that list them)."""
    out = set()
    try:
        with open(os.path.join(docs, 'handoffs', 'task-seed-4', 'items.json'), encoding='utf-8') as f:
            for g in json.load(f)['goals']:
                out.add(g['what'])
                out.update(c['what'] for c in g.get('children', []))
    except (OSError, ValueError, KeyError):
        pass
    for seed in sorted(glob.glob(os.path.join(docs, 'handoffs', 'task-seed-*', 'items.json'))):
        try:
            with open(seed, encoding='utf-8') as f:
                out.update(x['what'] for x in json.load(f).get('new', []))
        except (OSError, ValueError, KeyError, AttributeError):
            pass
    return out


def site_apply(i, env=None):
    """#1136 r12 (#367's rework, call 367-261212044505): this process is the site's own apply call on ticket i (pm-task.yml sets
    KIND and TICKET from the site's dispatch). The site starts an apply only at Building, so a stage main's list still shows
    from before (its export is asked on the move and lands a minute or two later) never refuses it."""
    env = os.environ if env is None else env
    t = str(env.get('TICKET') or '').strip().lstrip('#')
    return env.get('KIND') == 'apply' and env.get('GITHUB_ACTIONS') == 'true' and t.isdigit() and int(t) == i


SUPPORT_DONE = ('Resolved', 'Closed')


@_docs_now
def support_open(s, docs=DOCS):
    """Support key sm-key-number (move 577): the id of the open support ticket s names (its number, "#n", or its support_move.py key), from the
    site's releases/support-numbers.json on main; None when the list doesn't name it open (then the Work queue's rules apply as before)."""
    nums = _support_file(docs)
    if not nums:
        return None
    s = str(s).strip()
    i = int(s.lstrip('#')) if re.fullmatch(r'#?[1-9][0-9]*', s) else next((int(x['id']) for x in nums if s and str(x.get('key') or '').strip() == s), None)
    for x in nums:
        if int(x['id']) == i and str(x.get('status') or '') not in SUPPORT_DONE and not x.get('merged_into'):
            return i
    return None


def _support_file(docs):
    d = _load(docs, os.path.join('releases', 'support-numbers.json')) or {}
    return [x for x in (d.get('tickets') or []) if isinstance(x, dict) and str(x.get('id') or '').isdigit()]


@_docs_now
def resolve(v, docs=DOCS, ids_only=False):
    """(id or None, pending title or '', why refused or ''). An id must be listed and open; a title resolves to its listed id,
    or passes as pending (queue.py new, not listed yet) unless ids_only."""
    if isinstance(v, bool) or v is None or v == '' or v == 0:
        return None, '', 'no "ticket". ' + NO
    s = str(v).strip() if isinstance(v, (int, str)) else None
    if s is None:
        return None, '', '"ticket" must be a Work-queue id. ' + NO
    sup = support_open(s, docs)   # support key sm-key-number: "support queue numbers only" (Jason, 2026-12-26): a support ticket's number or key
    if sup:
        return sup, '', ''
    lst = listed(docs)
    if re.fullmatch(r'#?[1-9][0-9]*', s):
        i = int(s.lstrip('#'))
        if not lst:
            return None, '', 'the site\'s list of tickets (%s) isn\'t in this checkout: fetch main and try again.' % LIST
        if i not in lst:
            return None, '', 'ticket #%d isn\'t open on the Work queue. %s' % (i, NO)
        if lst[i]['stage'] not in OPEN and not (lst[i]['stage'] == '' and lst[i]['ticket'] == 'work') and not site_apply(i):
            return None, '', 'ticket #%d is at %s: work goes on a ticket at Planning, Building or Implementation. %s' % (i, lst[i]['stage'] or 'no stage', NO)
        return i, '', ''
    if ids_only:
        return None, '', '"ticket" must be its id (a number), not a title. ' + NO
    w = ' '.join(s.split())
    hit = [i for i, r in lst.items() if r['what'] == w]
    if hit:
        return resolve(min(hit), docs)
    if w in pending(docs):
        return None, w, ''
    return None, '', '"ticket" is "%s", which isn\'t an open ticket\'s id or title. %s' % (s[:80], NO)


@_docs_now
def closed_within(i, minutes=30, docs=DOCS, now=None):
    """#2067 r6d: ticket i left the site's list (closed, Done) within the last `minutes`: the newest list on main doesn't name it,
    and the first version that stopped naming it was committed in that window. #2030: PM task call's pass closed it at 20:49 UTC, and the independent
    verifier's records minutes later were refused ("isn't open"), so its evidence went to handoffs/queue-cleanup-2030.md instead of
    the ticket's History. False when git can't tell (never guessed)."""
    import subprocess, time
    now = time.time() if now is None else now
    try:
        def git(*a):
            return subprocess.run(['git', '-C', docs] + list(a), capture_output=True, text=True, timeout=20)
        ref = 'origin/main' if git('rev-parse', '--verify', '-q', 'origin/main').returncode == 0 else 'HEAD'
        log = git('log', ref, '--format=%H %ct', '-n', '40', '--', LIST.replace(os.sep, '/'))
        if log.returncode != 0:
            return False
        rows = [ln.split() for ln in log.stdout.splitlines() if len(ln.split()) == 2]
        if not rows:
            return False
        def ids(sha):
            r = git('show', sha + ':' + LIST.replace(os.sep, '/'))
            try:
                return {int(x.get('id')) for x in (json.loads(r.stdout).get('requests') or []) if str(x.get('id') or '').isdigit()} if r.returncode == 0 else None
            except (ValueError, AttributeError):
                return None
        gone = None   # when the list first stopped naming it: the oldest version without it, newer than the last one with it
        for sha, ct in rows:
            have = ids(sha)
            if have is None:
                return False
            if i in have:
                return gone is not None and now - gone <= minutes * 60
            gone = int(ct)
            if now - gone > minutes * 60:
                return False
    except (OSError, ValueError, subprocess.SubprocessError):
        pass
    return False


@_docs_now
def check(v, docs=DOCS, ids_only=False):
    """'' when v names an open ticket (or a pending one); else why it's refused."""
    return resolve(v, docs, ids_only)[2]
