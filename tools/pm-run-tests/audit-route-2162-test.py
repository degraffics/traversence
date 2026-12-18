"""#2162: a page the verify can't read goes to the audit team member who reads it as a person; the ticket's own records are read from its
thread (blueprint Step 11). Run: python3 tools/pm-run-tests/audit-route-2162-test.py [app folder] [live-read.mjs]"""
import os, subprocess, sys, json
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.join(HERE, '..', '..')
APP = sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'app')
MJS = sys.argv[2] if len(sys.argv) > 2 else os.path.join(ROOT, 'tools', 'page-audit', 'live-read.mjs')

def php(code):
    r = subprocess.run(['php', '-r', "putenv('TV_TEST=1'); require '%s/lib/TeamRunner.php'; require '%s/lib/TaskCall.php'; %s" % (APP, APP, code)], capture_output=True, text=True)
    assert r.returncode == 0, r.stderr + r.stdout
    return r.stdout.strip()

def test_lint():
    for f in ('TaskCall', 'TeamRunner'):
        assert subprocess.run(['php', '-l', '%s/lib/%s.php' % (APP, f)], capture_output=True).returncode == 0

def test_audit_reader_is_the_audit_step_role():
    assert php('echo TeamRunner::auditReader();') == 'ops-reconciliation'

def test_thread_clause():
    assert php("echo json_encode([TaskCall::wantsThread(\"the ticket's records show Undo\"), TaskCall::wantsThread('noted on the ticket'), TaskCall::wantsThread('the page shows X')]);") == '[true,true,false]'

def test_route_line():
    out = php("echo TaskCall::auditRouteLine(['/admin/x'], \"read from the ticket thread\", TeamRunner::auditReader());")
    assert out.startswith('Audit route (#2162): ') and '/admin/x' in out and 'as a person' in out and 'never passed unread' in out and 'ticket thread' in out
    out2 = php("echo TaskCall::auditRouteLine([], 'the page shows X', 'r');")
    assert "own records" not in out2

def test_reader_reads_the_thread():
    s = open(MJS).read()
    assert 'ticket-thread.json' in s and 'control_ticket_sessions' in s and "READ === 'verify' && TICKET > 0" in s
    assert subprocess.run(['node', '--check', MJS], capture_output=True).returncode == 0

if __name__ == '__main__':
    n = f = 0
    for k, v in sorted(globals().items()):
        if k.startswith('test_'):
            n += 1
            try: v(); print('ok  ', k)
            except AssertionError as e: f += 1; print('FAIL', k, e)
    print('%d of %d passed' % (n - f, n)); sys.exit(1 if f else 0)
