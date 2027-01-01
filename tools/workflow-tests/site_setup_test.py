#!/usr/bin/env python3
"""tools/workflow-tests/site_setup_test.py — #2377 (queue move 20815) items 1 and 2, read by code (Verify by code runs it; R0: no session reads it).

  item 1: one setup (.github/actions/site-test-setup) lays out the mirror as <root>/app and <root>/website (real directories, a plain copy),
          starts MariaDB and installs Chromium, and support-live-read, support-task, live-read and send.py's CI (pm-run deliver) use it.
  item 2: a check (tools/page-audit/workflow_setup.py) fails any workflow job that runs a tools/*-tests file or folder without that setup,
          unless the job says `# site-tests: repo-only (<why>)` and runs nothing else that needs it; the repo's workflows pass it.
  item 4: ticket 2's page.php, page.mjs and gate.php (tools/support-step3-tests) run and pass in the setup support-task.yml takes (its step
          as written: the mirror, MariaDB and Chromium on). Run where that setup is ($SITE_APP set, as in support-live-read's ticket job,
          which Verify by code runs in); elsewhere item 4 is said as not run (no PASS line: Unread), never a pass.
Each item ends with one summary PASS line in the Done-when's own words (Verify by code reads it; support_verify.py's shared proof).
  python3 tools/workflow-tests/site_setup_test.py   (exit 0: no check failed)
"""
import os
import re
import subprocess
import sys

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import workflow_setup as ws  # noqa: E402

fails = 0
n = 0
item = {1: True, 2: True, 4: True}


def ok(name, cond, info=''):
    global fails, n
    n += 1
    k = int(name.split(':')[0].split()[-1]) if name.startswith('item ') else 0
    if k in item and not cond:
        item[k] = False
    print(('PASS ' if cond else 'FAIL ') + name + ('' if cond or not info else ' — ' + str(info)[:600]))
    if not cond:
        fails += 1


def read(p):
    with open(os.path.join(DOCS, p), encoding='utf-8') as f:
        return f.read()


act = read('.github/actions/site-test-setup/action.yml')
ok('item 1: one setup lays out the mirror as <root>/app and <root>/website (real directories, a plain copy)',
   'sync-app:app' in act and 'sync-storage:website' in act and re.search(r'cp -a "\$src" "\$dst"', act) is not None and 'cp -al' not in act and 'ln -s' not in act)
dbs = read('tools/page-audit/test-db-start.sh') if 'tools/page-audit/test-db-start.sh' in act else act   # #2403: the start moved to its script
ok('item 1: it starts MariaDB and sets the test database for the steps after', 'mariadb-server' in dbs and 'mariadb:10.11' in dbs and 'MYSQL_TEST_DSN=' in dbs and 'DB_HOST=' in dbs)
ok('item 1: it installs Chromium (Playwright)', 'pw-install.sh' in act and 'setup-node' in act)
for wf, job in (('support-live-read.yml', 'ticket'), ('support-task.yml', None), ('live-read.yml', None), ('pm-run-deliver.yml', 'deliver')):
    text = read('.github/workflows/' + wf)
    js = {name: body for name, _, body in ws.jobs(text)}
    body = js.get(job) if job else '\n'.join(js.values())
    ok('item 1: %s%s uses the one setup' % (wf, ' (%s)' % job if job else ''), bool(body) and ws.SETUP in ws.code(body), sorted(js))
ok('item 1: send.py\'s CI (pm-run deliver) runs send.py in the setup, with the mirror on',
   ws.has_setup({n_: b for n_, _, b in ws.jobs(read('.github/workflows/pm-run-deliver.yml'))}['deliver']) == (True, True))   # sm-agent-job-split r2

H = 'name: x\non: push\njobs:\n'
J = lambda steps, extra='': '  a:\n%s    runs-on: ubuntu-latest\n    steps:\n%s' % (extra, steps)
ok('item 2: a job that runs a tools/*-tests file without the setup fails the check', len(ws.check_text('w.yml', H + J('      - run: php tools/x-tests/y.php app\n'))) == 1)
ok('item 2: a job that runs a tools/*-tests folder without the setup fails the check', len(ws.check_text('w.yml', H + J('      - run: python3 -m pytest -q tools/rules-tests\n'))) == 1)
ok('item 2: with the setup (the mirror on) it passes', ws.check_text('w.yml', H + J('      - uses: ./.github/actions/site-test-setup\n      - run: php tools/x-tests/y.php "$SITE_APP"\n')) == [])
ok('item 2: repo-only excuses a job whose tests read only this repo, and nothing else',
   ws.check_text('w.yml', H + J('      - run: pytest tools/rules-tests\n', '    # site-tests: repo-only (its tests read only this repo)\n')) == []
   and len(ws.check_text('w.yml', H + J('      - run: python3 tools/page-audit/send.py x\n      - run: pytest tools/rules-tests\n', '    # site-tests: repo-only (it runs send.py too)\n'))) == 1)
ok('item 2: the setup with the mirror off, or an expression for it, does not count', len(ws.check_text('w.yml', H + J('      - uses: ./.github/actions/site-test-setup\n        with:\n          mirror: ${{ false }}\n      - run: php tools/x-tests/y.php a\n'))) == 1)
ok('item 2: every workflow in the repo passes the check', ws.main([]) == 0)
if item[1]:
    print("PASS one setup lays out the mirror as the site root's app and website, starts MariaDB and installs Chromium, and support-live-read, support-task, live-read and send.py's CI use it")
if item[2]:
    print('PASS a check fails any workflow job that runs a tools tests file or folder without that setup, unless the job says repo-only and runs nothing else that needs it')

# item 4: support-task.yml's setup step as written, then ticket 2's three tests in this job's setup
st = {n_: b for n_, _, b in ws.jobs(read('.github/workflows/support-task.yml'))}
stb = '\n'.join(st.values())
ok('item 4: support-task.yml takes the one setup with the mirror, MariaDB and Chromium on (nothing turned off)',
   all(ws.has_setup(b) == (True, True) for b in st.values() if ws.SETUP in ws.code(b)) and ws.SETUP in ws.code(stb)
   and not re.search(r"^\s*(db|chromium):\s*['\"]?false", stb, re.M))
app = os.environ.get('SITE_APP', '')
if not app or not os.path.isfile(os.path.join(app, 'lib', 'Database.php')) or os.path.islink(app) or not os.path.isdir(os.path.join(app, '..', 'website')):
    print('NOT RUN item 4: no site test setup here (SITE_APP unset, or not a real <root>/app beside <root>/website): run it in the setup')
    item[4] = None
else:
    for cmd in (['php', 'tools/support-step3-tests/page.php', app], ['php', 'tools/support-step3-tests/gate.php', app], ['node', 'tools/support-step3-tests/page.mjs', app]):
        try:
            r = subprocess.run(cmd, cwd=DOCS, capture_output=True, text=True, timeout=600)
            tail = (r.stdout + r.stderr).strip().splitlines()[-1:] or ['']
            ok('item 4: %s passes in the setup (%s)' % (cmd[1], tail[0][:120]), r.returncode == 0, (r.stdout + r.stderr)[-600:])
        except Exception as x:   # noqa: BLE001
            ok('item 4: %s runs in the setup' % cmd[1], False, x)
if item[4]:
    print("PASS ticket 2's page.php, page.mjs and gate.php run and pass in support-task.yml's setup")
print('%d checks, %d failed' % (n, fails))


def test_all_checks_pass():
    """pytest's view of the checks above, run as the module loads (sm-main-tests-2: no sys.exit at collection)."""
    assert fails == 0, '%d failed' % fails


if __name__ == '__main__':
    sys.exit(1 if fails else 0)
