#!/usr/bin/env python3
"""#2061 r2e: every failed GitHub workflow run recorded on its ticket or for its lane (Jason turned off GitHub's failure emails).

.github/workflows/run-failures.yml runs on each listed workflow's completion; a run that failed, timed out or never started is recorded
once, as a result on the ticket it worked for (its run name says "#<id>": pm-task, before-after, live-read), else on its lane's ticket
(pm-run, queue-ping and the PM's machinery on #2035; the release path on #2061 until it has its own), with its link, so no failure lives
only in GitHub's list.

    run_failure.py where <workflow name> <display title> [<head branch>]   # prints ticket=<id> and lane=<why>
    run_failure.py note <workflow name> <display title> <conclusion> <run id> <url> <attempt>   # prints the record's words
    run_failure.py due <workflow name> <conclusion> [<ticket> [<moves.json>]]   # prints due=new|repeat|held, last=<n>, since=<its time>
    run_failure.py sync [--check]   # rewrites run-failures.yml's `workflows:` list from .github/workflows (--check: exit 1 on drift)
Pure: no network; the workflow does the move (queue.py).

No flood, no loop (Release & QA's No-go on PR #3131): one record per workflow, failure kind and ticket per COOLDOWN. A repeat inside it adds no
record (its run stays in GitHub's list); the next record after it says how many such runs failed since the last one and names the latest.
A pull request's run is never recorded here: it shows on the PR's own checks. Queue ping's failure dispatches no queue ping (it would
re-trigger itself), and a held repeat dispatches nothing.

The watched list is derived, never hand-kept (sm-run-failures-list, move 2558: seven workflows had drifted off it, so their failures opened
no ticket). GitHub's `workflow_run` trigger needs its names written in the file, so `sync` writes them: every workflow's `name:` under
.github/workflows, minus EXCLUDE, each exclusion with its reason. tools/pm-run/test_r2e_2061.py fails when the file and the folder differ.
"""
import datetime, json, os, re, sys

FAILED = ('failure', 'timed_out', 'startup_failure')
# the lane's ticket for a workflow whose runs name no ticket: the deciding PM's (#2035) for its own machinery, #2061 for the rest
LANE = {'PM run (the deciding PM)': 2035, 'Queue ping': 2035, 'PM task call': 2035, 'Gauge requests': 2035,
        'Release ping': 2061, 'Release check (before and after)': 2061, 'Live read (build)': 2061}
DEFAULT = 2061

ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
WF_DIR = os.path.join(ROOT, '.github', 'workflows')
SELF = 'run-failures.yml'
# workflow file -> why its failures are not recorded; an entry with no reason is refused. Empty: every workflow is watched.
# (run-failures.yml itself is never listed: a workflow_run trigger on its own completion would loop on its own failure.)
EXCLUDE = {}


def wf_name(path):
    for ln in open(path, encoding='utf-8'):
        if ln.startswith('name:'):
            return ln.split(':', 1)[1].strip()
    return ''


def watched(wf_dir=WF_DIR, exclude=None):
    """The names run-failures.yml must list: each workflow under wf_dir, by file name order, minus itself and EXCLUDE."""
    exclude = EXCLUDE if exclude is None else exclude
    bad = [f for f, why in exclude.items() if not str(why or '').strip()]
    if bad:
        raise ValueError('an exclusion needs its reason: ' + ', '.join(bad))
    out = []
    for f in sorted(os.listdir(wf_dir)):
        if f.endswith(('.yml', '.yaml')) and f != SELF and f not in exclude:
            n = wf_name(os.path.join(wf_dir, f))
            if n:
                out.append(n)
    return out


def synced(text, names):
    """text with its `workflows:` block (under workflow_run) replaced by names, one `      - <name>` a line."""
    m = re.search(r'(?m)^    workflows:\n((?:      - .*\n)*)', text)
    if not m:
        raise ValueError(SELF + ' has no `    workflows:` list')
    return text[:m.start(1)] + ''.join('      - %s\n' % n for n in names) + text[m.end(1):]


def sync(check=False, wf_dir=WF_DIR):
    p = os.path.join(wf_dir, SELF)
    old = open(p, encoding='utf-8').read()
    new = synced(old, watched(wf_dir))
    if new == old:
        return 0
    if check:
        print(SELF + ' differs from .github/workflows: run `python3 tools/pm-run/run_failure.py sync`', file=sys.stderr)
        return 1
    open(p, 'w', encoding='utf-8').write(new)
    print('wrote ' + p)
    return 0


COOLDOWN_H = 6
NO_PING = ('Queue ping', 'Failed runs recorded')   # a failure of these dispatches no queue ping: it would start the loop again
MARK = 'Workflow run failed (#2061 r2e): '


def _t(s):
    try:
        return datetime.datetime.strptime(str(s)[:19], '%Y-%m-%dT%H:%M:%S')
    except ValueError:
        return None


def _on(m, ticket):
    """The record is on this ticket: its Work ticket (run_record's work), or the #2061 fallback's "(its ticket #<t> refused the record)"."""
    return str(m.get('work', '')) == str(ticket) or ('(its ticket #%s refused the record)' % ticket) in str(m.get('note', ''))


def due(moves, name, conclusion, now=None, cooldown_h=COOLDOWN_H, ticket=0):
    """(state, last n, last at): 'new' (no record of this workflow and failure kind yet), 'repeat' (its last record is older than the
    cooldown: record again, with the count since it), 'held' (one is inside the cooldown: no record). With ticket (where()'s: the one
    its run names, else its lane's), the cooldown is that ticket's own: #500's failure never holds #501's (Release & QA, move 2608)."""
    now = now or datetime.datetime.now(datetime.timezone.utc).replace(tzinfo=None)
    head, tail = MARK + name + ' run ', ' ended ' + conclusion + ':'
    last = None
    for m in moves or []:
        if isinstance(m, dict) and m.get('event') == 'record' and str(m.get('note', '')).startswith(head) and tail in str(m.get('note', '')) \
                and (not ticket or _on(m, ticket)):
            if last is None or str(m.get('at', '')) >= str(last.get('at', '')):
                last = m
    if last is None:
        return 'new', 0, ''
    at = _t(last.get('at'))
    if at is not None and now - at < datetime.timedelta(hours=cooldown_h):
        return 'held', last.get('n', 0), last.get('at', '')
    return 'repeat', last.get('n', 0), last.get('at', '')


def pings(name):
    return name not in NO_PING


def where(name, title, branch=''):
    """(ticket, why): the ticket the run names in its title ("pm-task #43 verify …", "before-after #650"), else its lane's ticket."""
    m = re.search(r'#(\d{1,5})\b', str(title or '')) or re.search(r'\bpm-task-(\d{1,5})-', str(branch or ''))
    if m and name != 'Release check (before and after)':
        return int(m.group(1)), 'the ticket its run names'
    if name in LANE:
        return LANE[name], 'its lane\'s ticket'
    return DEFAULT, 'no ticket named: the failed-runs lane (#2061)'


def note(name, title, conclusion, run, url, attempt='1', since_n=0, count=0):
    n = (MARK + '%s run %s (attempt %s) ended %s: "%s". Recorded here because GitHub\'s failure emails are off '
         '(Jason); its log: %s' % (name, run, attempt, conclusion, str(title or '')[:160], url))
    if int(since_n or 0):
        n += ('. %d run(s) of it ended %s since move %d (one record per %d h; this is the latest)' % (int(count or 0), conclusion, int(since_n), COOLDOWN_H))
    return n


def main(argv):
    if len(argv) >= 3 and argv[0] == 'where':
        t, why = where(argv[1], argv[2], argv[3] if len(argv) > 3 else '')
        print('ticket=%d' % t); print('lane=' + why); return 0
    if len(argv) >= 6 and argv[0] == 'note':
        print(note(*argv[1:9])); return 0
    if len(argv) >= 3 and argv[0] == 'due':
        t = int(argv[3]) if len(argv) > 3 and argv[3].isdigit() else 0
        f = argv[4] if len(argv) > 4 else os.path.join(ROOT, 'releases', 'support-moves.json')
        ms = json.load(open(f, encoding='utf-8')).get('moves', []) if os.path.exists(f) else []
        st, n, at = due(ms, argv[1], argv[2], ticket=t)
        print('due=' + st); print('last=%s' % n); print('since=' + str(at)); print('ping=%s' % ('yes' if pings(argv[1]) else 'no')); return 0
    if argv and argv[0] == 'sync':
        return sync(check='--check' in argv[1:])
    print(__doc__); return 2


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
