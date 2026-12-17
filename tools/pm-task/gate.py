#!/usr/bin/env python3
"""pm-task.yml's gate (#2067 r6g, the CEO/PM's throughput finding, move 18748): two calls that only repeat themselves aren't dispatched.

  gate.py decide <queue.json>    # env TICKET, KIND, CALL: $GITHUB_OUTPUT ok=true|false, status, line (always exit 0; unreadable -> ok=true)

(a) A verify whose ticket was typed verify-unread twice on the same page (#139: its kit page needs a test listing number; #2144: the CFO's
    record has no thread to read) isn't run a third time until the live read is fixed for it: the call ends "asked" (neither a failure nor a
    help request, TaskCall::onAsked) naming the gap and its owner. "Live-read gap closed (#2067 r6g)" on the ticket, or any edit of its words,
    a release or a new plan, lifts it.
(b) A scope, collect or approve call whose question already has a recorded answer, with nothing on the ticket changed since, isn't run:
    it would re-ask (#99 and #151: "same as the earlier answers"). The answer is the next move, not another call.
A gate that can't read the ticket lets the call run: it never stops work it can't see.
"""
import json, os, re, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'pm-run'))
import triage as T

GAP = 'Live-read gap (#2067 r6g): '
GAP_END = 'Live-read gap closed (#2067 r6g)'
OWNER = 'the Release & QA lead'
UNREAD = re.compile(r'\bverify-unread\b', re.I)
PAGE = re.compile(r'(?<![\w.])(/[a-z0-9][\w\-./<>?=]*)', re.I)
REPEATING = ('scope', 'collect', 'approve')   # a task call that asks its role's question (outcome.KINDS)
CHANGED = re.compile(T.NEW_EVIDENCE.pattern + r'|' + re.escape(GAP_END) + r'|\bRelease #\d+: |\breleased?\b: ', re.I)


def lines(t):
    return [T._line(h) for h in (t.get('history') or [])]


def unread_pages(hs):
    """{page: count} of the verify-unread records since the last change (the key is the page the record names; "" when it names none)."""
    last = max((i for i, h in enumerate(hs) if CHANGED.search(h)), default=-1)
    out = {}
    for h in hs[last + 1:]:
        if UNREAD.search(h) and GAP not in h:
            for p in sorted({x.rstrip('.,;:)') for x in PAGE.findall(h)}) or ['']:
                out[p] = out.get(p, 0) + 1
    return out


def unread_gap(t, tries=2):
    """'' or the page (or "the page it names") a verify reads twice with nothing changed since."""
    hs = lines(t)
    n = unread_pages(hs)
    for p, c in sorted(n.items(), key=lambda kv: -kv[1]):
        if c >= tries and p != '':
            return p
    return 'the page it names' if n.get('', 0) >= tries else ''


def repeat_question(t):
    """'' or the recorded answer a repeat question would re-ask: the newest question is answered and nothing changed after the answer."""
    hs = lines(t)
    qs = [i for i, h in enumerate(hs) if T.ASKED.search(h)]
    if not qs:
        return ''
    ans = [i for i, h in enumerate(hs) if i > qs[-1] and T.ANSWER.search(h) and T.SELF_ANSWER not in h]
    if not ans or any(CHANGED.search(h) for h in hs[ans[-1] + 1:]):
        return ''
    return T.short(hs[ans[-1]].split('answered: ', 1)[-1], 200)


def decide(t, kind):
    """(ok, status, line): ok False when the call only repeats; its status/line end the call on the ticket."""
    if kind == 'verify':
        p = unread_gap(t)
        if p:
            return False, 'asked', ('%s%s was typed verify-unread twice with nothing changed since: its verify isn\'t run a third time. Owner: %s '
                                    '(a test listing number for the kit page, a thread for a CFO record). Fix the live read for it, then record "%s" on the ticket '
                                    'and its verify starts.' % (GAP, p, OWNER, GAP_END))
    if kind in REPEATING:
        a = repeat_question(t)
        if a:
            return False, 'asked', ('This question already has a recorded answer and nothing on the ticket changed since: no call re-asks it (#2067 r6g). '
                                    'The answer: ' + a)
    return True, '', ''


def main(argv):
    ok, status, line = True, '', ''
    try:
        q = json.load(open(argv[1]))
        t = next((x for x in q.get('tickets', []) if str(x.get('id')) == str(os.environ.get('TICKET'))), None)
        if t is not None:
            ok, status, line = decide(t, os.environ.get('KIND', ''))
    except (OSError, ValueError, IndexError, AttributeError):
        pass
    text = 'ok=%s\nstatus=%s\nline=%s\n' % ('true' if ok else 'false', status, line.replace('\n', ' '))
    out = os.environ.get('GITHUB_OUTPUT')
    open(out, 'a').write(text) if out else print(text, end='')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]) if len(sys.argv) > 1 and sys.argv[1] == 'decide' and len(sys.argv) > 2 else 0)
