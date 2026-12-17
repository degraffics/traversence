#!/usr/bin/env python3
"""#2061 r2e: every failed GitHub workflow run recorded on its ticket or for its lane (Jason turned off GitHub's failure emails).

.github/workflows/run-failures.yml runs on each listed workflow's completion; a run that failed, timed out or never started is recorded
once, as a result on the ticket it worked for (its run name says "#<id>": pm-task, before-after, live-read), else on its lane's ticket
(pm-run, queue-ping and the PM's machinery on #2035; the release path on #2061 until it has its own), with its link, so no failure lives
only in GitHub's list.

    run_failure.py where <workflow name> <display title> [<head branch>]   # prints ticket=<id> and lane=<why>
    run_failure.py note <workflow name> <display title> <conclusion> <run id> <url> <attempt>   # prints the record's words
Pure: no network; the workflow does the move (queue.py).
"""
import re, sys

FAILED = ('failure', 'timed_out', 'startup_failure')
# the lane's ticket for a workflow whose runs name no ticket: the deciding PM's (#2035) for its own machinery, #2061 for the rest
LANE = {'PM run (the deciding PM)': 2035, 'Queue ping': 2035, 'PM task call': 2035, 'Gauge requests': 2035,
        'Release ping': 2061, 'Release check (before and after)': 2061, 'Live read (build)': 2061}
DEFAULT = 2061


def where(name, title, branch=''):
    """(ticket, why): the ticket the run names in its title ("pm-task #43 verify …", "before-after #650"), else its lane's ticket."""
    m = re.search(r'#(\d{1,5})\b', str(title or '')) or re.search(r'\bpm-task-(\d{1,5})-', str(branch or ''))
    if m and name != 'Release check (before and after)':
        return int(m.group(1)), 'the ticket its run names'
    if name in LANE:
        return LANE[name], 'its lane\'s ticket'
    return DEFAULT, 'no ticket named: the failed-runs lane (#2061)'


def note(name, title, conclusion, run, url, attempt='1'):
    return ('Workflow run failed (#2061 r2e): %s run %s (attempt %s) ended %s: "%s". Recorded here because GitHub\'s failure emails are off '
            '(Jason); its log: %s' % (name, run, attempt, conclusion, str(title or '')[:160], url))


def main(argv):
    if len(argv) >= 3 and argv[0] == 'where':
        t, why = where(argv[1], argv[2], argv[3] if len(argv) > 3 else '')
        print('ticket=%d' % t); print('lane=' + why); return 0
    if len(argv) >= 6 and argv[0] == 'note':
        print(note(*argv[1:7])); return 0
    print(__doc__); return 2


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
