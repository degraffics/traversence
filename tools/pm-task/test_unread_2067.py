"""#2067 r2j: a verify that couldn't look is never a fail (outcome.py unread, reread_pages, final; pm-task.yml's re-read).
The failed verifies of 2026-12-17 whose look couldn't see: #3 (#667), #43 (#668), #48 (#670), #139 (#673), #14 (#666)."""
import os, re, subprocess, sys, json, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import outcome as o

LINES = {
    43: 'release #668 is live and byte-checked, but the live Service register, Operations usage and Ledger pages weren\'t read and the Ledger\'s Gemini dollars aren\'t shown anywhere.',
    48: 'Release #670 is Live and byte-checked, and the mirror has the 390 CSS. The order page at 390 was not rendered or read in live-read/, so I couldn\'t confirm Order details, Files or Shipping.',
    139: 'release #673 is live and byte-checked, but none of the five rows\' live pass/fail is shown; the kit page was not in the live read.',
    14: 'release #666 is Live and byte-checked, but "Order #12 reads right" is not shown: no live page shows it and the m2b test couldn\'t run here (no schema in the test database).',
}


def test_the_days_unread_fails_are_unread():
    for t, line in LINES.items():
        assert o.unread('verify', 'failed', line) == 'unread', t


def test_3_unread_when_its_page_is_listed_unread():
    line = 'release #667 is live and byte-checked, but the rendered "Seen by …" state line and Undo button are not shown in /admin/config/control'
    assert o.unread('verify', 'failed', line) == 'failed'   # the page was read and it isn't there: a real fail
    assert o.unread('verify', 'failed', line, {'unread': ['/admin/config/control at 390 (HTTP 500)']}) == 'unread'


def test_real_fails_stay_fails():
    for line in ('the Thresholds text po_claude_prose still says "Gemini\'s free tier"', 'the page shows "Paid tier" missing; Undo is absent',
                 'the machinery: the live site could not be read by the job\'s live read', 'no RESULT line in its answer'):
        assert o.unread('verify', 'failed', line) == 'failed', line
    assert o.unread('apply', 'failed', LINES[43]) == 'failed'
    assert o.unread('verify', 'done', LINES[43]) == 'done'


def test_result_unread_is_read():
    st, line = o.verdict([{'type': 'result', 'result': 'RESULT: unread — /admin/growth/promotions not read', 'total_cost_usd': 0.1}])
    assert st == 'unread' and line.startswith('/admin/growth/promotions')


def test_reread_pages():
    p = o.reread_pages('the kit page /admin/growth/promotions and /admin/config/ledger/ were not read', {'unread': ['/listing/x at 390 (HTTP 0)']})
    assert p.split(',') == ['/admin/growth/promotions', '/admin/config/ledger', '/listing/x']
    assert o.reread_pages('the kit page /admin/promotions.php?kit=1 was not read.') == '/admin/promotions.php?kit=1'   # #139's kit page


def test_final_unread_is_the_machinerys_site_unreachable():
    st, line = o.final('success', 'unread', 'x')
    assert st == 'failed' and re.search(r"\bverify-unread\b", line)   # TaskCall::machinery -> verify-unread (checked first): the Release & QA lead, no third try
    assert re.search(r"\blive site could not be read\b", line)   # a site without that type: site-unreachable, re-called, not counted


def _read(env_extra, result):
    d = tempfile.mkdtemp()
    ex = os.path.join(d, 'exec.json'); json.dump([{'type': 'result', 'result': result}], open(ex, 'w'))
    out = os.path.join(d, 'out'); open(out, 'w').close()
    env = dict(os.environ, KIND='verify', GITHUB_OUTPUT=out, DW_FILE=os.path.join(d, 'none.json'), **env_extra)
    env.pop('READ_OK', None)
    subprocess.check_call([sys.executable, os.path.join(os.path.dirname(os.path.abspath(__file__)), 'outcome.py'), 'read', ex], env=env)
    return dict(l.split('=', 1) for l in open(out).read().splitlines() if '=' in l)


def test_read_first_look_then_second():
    r = _read({}, 'RESULT: fail — ' + LINES[139])
    assert r['status'] == 'unread'
    r = _read({'RE_READ': '1'}, 'RESULT: fail — ' + LINES[139])
    assert r['status'] == 'failed' and 'live site could not be read' in r['line'] and r['line'].endswith(LINES[139])
    r = _read({'RE_READ': '1'}, 'RESULT: pass — all shown')
    assert r['status'] == 'done'
