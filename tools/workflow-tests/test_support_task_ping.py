#!/usr/bin/env python3
"""#407 r3 (sq-places-407c; support move 1960): support-task.yml asks the site to apply its moves itself, once they are on main.
Its pushes use GITHUB_TOKEN, which starts no workflow, so queue-ping.yml never ran for them and a run's place stayed held until the
*/10 look. Checks: the ping is the job's last step, runs always(), posts to queue-pull.php, tries at most twice with a back-off
(a 429 waited past the site's 20 s window), is time-boxed, and prints no words of the answer (the repository is public)."""
import os, re, sys
import yaml

HERE = os.path.dirname(os.path.abspath(__file__))
WF = os.path.join(HERE, '..', '..', '.github', 'workflows', 'support-task.yml')

fails = 0
def ok(c, what):
    global fails
    print(('PASS ' if c else 'FAIL ') + what)
    fails += 0 if c else 1

# sm-agent-job-split (move 3493): the moves land from the land job (our code; the agent's task job holds read only), so the ping is its last step
_jobs = yaml.safe_load(open(WF))['jobs']
steps = _jobs['land']['steps']
last = steps[-1]
run = last.get('run', '')
names = [s.get('name', '') for s in steps]
ok('queue-pull.php' in run and '-X POST' in run, 'the last step posts to /api/queue-pull.php')
ok(str(last.get('if', '')).strip() == 'always()', 'it runs always(), after a failed or finished session too')
ok(int(last.get('timeout-minutes', 0) or 0) in range(1, 6), 'it is time-boxed (a few minutes, never the job\'s)')
ok(re.search(r'for try in 1 2; do', run) is not None and 'while' not in run, 'at most two tries, no loop')
ok('sleep 25' in run and '429' in run, 'a 429 is waited past the site\'s 20 s window once')
ok('sleep 10' in run, 'any other failure is backed off before its one retry')
ok('head -c' not in run and 'cat pull.txt' not in run, 'no words of the answer are printed (counts only)')
ok(any('start' in (s.get('name') or '').lower() and 'running' in (s.get('name') or '').lower() for s in _jobs['start']['steps'])
   and any(s.get('id') == 'plan' for s in _jobs['task']['steps']) and set(_jobs['land']['needs']) == {'start', 'task'}
   and any(s.get('id') == 'fold' for s in steps[:-1]),
   'it comes after the run\'s start and its session (the moves are on main by then)')
ok('GITHUB_TOKEN' not in run and 'secrets.' not in run, 'it carries no secret (nothing in the request decides anything)')
print('%d failed' % fails)


def test_all_checks_pass():
    """pytest's view of the checks above, run as the module loads (sm-main-tests-2: no sys.exit at collection)."""
    assert fails == 0, '%d failed' % fails


if __name__ == '__main__':
    sys.exit(1 if fails else 0)
