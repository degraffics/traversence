#!/usr/bin/env python3
"""#2263 B2: support_verify.py ticket (Verify by code): a support ticket's own Done-when, item by item.
The items as the site sends them, what each item reads (its pages, the site's ticket pages, its tests), the verdict per item from the read's
donewhen.json and the tests' results, the move it records (verify_ticket), and the whole run with GitHub and the tests stood in.
    python3 tools/support-step5-tests/test_support_verify_ticket.py      (or pytest)"""
import json, os, sys, tempfile

HERE = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit')
sys.path.insert(0, HERE)
import support_verify as sv  # noqa: E402

KEY = 'test-key-not-a-secret'
os.environ['LIVE_READ_KEY'] = KEY   # sm-liveread-artifact: the verifier opens only an artifact sealed to LIVE_READ_KEY


def sealed_zip(files):
    """live-read.yml's artifact as sealed-upload makes it: the files tarred, sealed to LIVE_READ_KEY, in the artifact's zip."""
    import io, tarfile, zipfile
    import sealed
    t = io.BytesIO()
    with tarfile.open(fileobj=t, mode='w:gz') as tf:
        for n, c in files.items():
            d = c.encode(); ti = tarfile.TarInfo(n); ti.size = len(d); tf.addfile(ti, io.BytesIO(d))
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        z.writestr('live-read.tgz.enc', sealed.seal(t.getvalue(), KEY))
    return b.getvalue()


def test_items_from_the_site():
    raw = json.dumps([{'text': 'On TRV-20261218-00002, "Verify now" records it', 'pages': ['/admin/dashboard/support/2', 'javascript:x']}, 'Bare text', {'text': ' '}, 7])
    it = sv.ticket_items(raw)
    assert [i['n'] for i in it] == [1, 2]
    assert it[0]['pages'] == ['/admin/dashboard/support/2']   # only admin paths the site named
    assert it[1] == {'n': 2, 'text': 'Bare text', 'pages': []}
    assert sv.ticket_items('not json') == [] and sv.ticket_items('') == []


def test_item_plan_pages_words_and_tests():
    item = {'n': 1, 'text': 'On TRV-20261218-00002, "Verify now" shows; tools/support-step5-tests/b2_verify.php passes', 'pages': ['/admin/dashboard/support/2']}
    pl = sv.item_plan(item)
    assert [p['page'] for p in pl['pages']] == ['/admin/dashboard/support/2']
    assert pl['pages'][0]['who'] == 'executive' and pl['pages'][0]['sizes'] == [1280, 390] and pl['pages'][0]['shows'] == ['Verify now']
    assert pl['tests'] == ['tools/support-step5-tests/b2_verify.php']
    pl = sv.item_plan({'n': 2, 'text': 'Something vague', 'pages': []})
    assert pl['pages'] == [] and pl['tests'] == [] and [c['kind'] for c in pl['checks']] == ['unread']


def test_merged_read_takes_every_items_words_and_checks():
    a = {'n': 1, 'text': '/admin/dashboard/support/2 shows "Verify now"', 'pages': []}
    b = {'n': 2, 'text': '/admin/dashboard/support/2 · #st-x lists 3 items', 'pages': []}
    dw = sv.merged_dw([a, b], [sv.item_plan(a), sv.item_plan(b)])
    assert len(dw['pages']) == 1 and dw['pages'][0]['shows'] == ['Verify now']
    assert dw['pages'][0]['checks'] == [{'key': '2.1', 'sel': '#st-x', 'op': 'count', 'n': 3, 'all': False}]


# #2263 B3 (support-moves 236, run 51458188787): ticket 2's items, as the site sent them
T2 = ["/admin/config/directupload?ticket=<qualifying> \u00b7 Founder \u00b7 1280, 390 \u00b7 #du-ticket shows the ticket number as text (no input) and #du-pre lists 5 items, each ok or a named missing \u00b7 tests page.php, page.mjs.",
      "Same, ticket at Planning or with no Done-when \u00b7 #du-pre names the missing item with its way forward; both send buttons disabled with that title.",
      "Every [data-tv-status] text begins 'Next:' and never contains 'Success'; no alert(, confirm(, prompt( in the source.",
      "Non-Founder (Test Executive) \u00b7 1280, 390 \u00b7 every control disabled, title 'Only Jason (the Founder), signed in on the Founder's own staff login'; scrollWidth <= 390; .ak-card margins 3px."]


def plans(texts, ticket=2, no='TRV-20261218-00002'):
    out, prev = [], None
    for i, t in enumerate(texts):
        pl = sv.item_plan({'n': i + 1, 'text': t, 'pages': ['/admin/config/directupload']}, ticket=ticket, no=no, prev=prev)
        out.append(pl); prev = pl['ctx']
    return out


def test_the_query_is_carried_and_its_placeholder_filled():
    p1, p2, _, _ = plans(T2)
    assert p1['ctx']['page'] == '/admin/config/directupload?ticket=2'   # <qualifying> is the ticket under verification
    assert p2['ctx']['page'] == '/admin/config/directupload?ticket=2'   # "Same" takes the item before's page
    assert sv.ticket_items(json.dumps([{'text': 'x', 'pages': ['/admin/config/directupload?ticket=2']}]))[0]['pages'] == ['/admin/config/directupload?ticket=2']
    pl = sv.item_plan({'n': 1, 'text': '/admin/x?y=<other> \u00b7 #a shows "b"', 'pages': []}, ticket=2)
    assert pl['pages'] == [] and 'placeholder <other>' in pl['ctx']['why']
    v, ev = sv.judge_item({}, pl, [], [])
    assert v == 'Unread' and '#a shows \'b\': not read (its page holds a placeholder <other>' in ev


def test_founder_items_are_read_as_the_test_founder():
    pl = sv.item_plan({'n': 1, 'text': '/admin/config/directupload \u00b7 as the Founder \u00b7 #du-ticket shows "TRV-1"', 'pages': []})
    assert pl['ctx']['who'] == 'founder' and pl['ctx']['why'] == '' and pl['pages'][0]['who'] == 'founder'
    pl = sv.item_plan({'n': 1, 'text': '/admin/config/directupload \u00b7 Test Founder \u00b7 shows "TRV-1"', 'pages': []})
    assert pl['pages'][0]['who'] == 'founder'
    ex = sv.item_plan({'n': 2, 'text': '/admin/config/directupload \u00b7 Non-Founder (Test Executive) \u00b7 shows "TRV-1"', 'pages': []})
    assert ex['pages'][0]['who'] == 'executive'
    dw = sv.merged_dw([{'n': 1, 'text': 'a'}, {'n': 2, 'text': 'b'}], [pl, ex])
    assert sorted(p['who'] for p in dw['pages']) == ['executive', 'founder']   # one read per page and login: the same page as both
    v, ev = sv.judge_item({}, pl, [{'page': '/admin/config/directupload', 'width': 1280, 'read': False, 'why': 'CHECK_ACCOUNTS has no staff.founder login yet'},
                                    {'page': '/admin/config/directupload', 'width': 390, 'read': False, 'why': 'CHECK_ACCOUNTS has no staff.founder login yet'}], [])
    assert v == 'Unread' and 'no staff.founder login' in ev   # no test Founder in the block: Unread, never a pass
    both = [{'page': '/admin/config/directupload', 'who': 'founder', 'width': w, 'read': True, 'wide': True, 'shows': [{'words': 'TRV-1', 'found': True}]} for w in (1280, 390)] \
        + [{'page': '/admin/config/directupload', 'who': 'executive', 'width': w, 'read': True, 'wide': True, 'shows': [{'words': 'TRV-1', 'found': False}]} for w in (1280, 390)]
    assert sv.judge_item({}, pl, both, [])[0] == 'Go' and sv.judge_item({}, ex, both, [])[0] == 'No-go'   # each item judged on its own login's read


def test_a_condition_the_code_cant_set_is_unread_never_read_bare():
    p1, p2, _, _ = plans(T2)
    assert [(x['page'], x['who']) for x in p1['pages']] == [('/admin/config/directupload?ticket=2', 'founder')] and p1['ctx']['why'] == ''   # #2263 move 20671: read as the test Founder
    assert p2['pages'] == [] and 'ticket at Planning or with no Done-when' in p2['ctx']['why']
    assert sv.item_plan({'n': 1, 'text': '/admin/config/directupload with no ticket \u00b7 #a lists 2 items', 'pages': []})['pages'][0]['page'] == '/admin/config/directupload'


def test_selector_checks_and_unmapped_words_are_named():
    p1, _, p3, p4 = plans(T2)
    k = {c['text']: c for c in p1['checks']}
    assert k['#du-ticket shows the ticket number']['words'] == 'TRV-20261218-00002' and k['#du-pre lists 5 items']['n'] == 5
    assert k['#du-ticket as text (no input)']['kind'] == 'unread' and k['#du-pre each ok or a named missing']['kind'] == 'unread'
    assert p1['tests'] == ['tools/support-step3-tests/page.php', 'tools/support-step3-tests/page.mjs']   # page.php is in three folders: the one that names directupload
    c3 = [(c['kind'], c.get('sel'), c.get('op'), c.get('words'), c.get('all')) for c in p3['checks']]
    assert c3[:2] == [('sel', '[data-tv-status]', 'begins', 'Next:', True), ('sel', '[data-tv-status]', 'lacks', 'Success', True)] and c3[2][0] == 'unread'
    assert [c['kind'] for c in p4['checks']] == ['unread', 'layout', 'unread'] and p4['ctx']['who'] == 'executive'


READ = [{'page': '/admin/p', 'width': 1280, 'read': True, 'wide': True, 'shows': [{'words': 'Verify now', 'found': True}, {'words': 'Other', 'found': False}, {'words': 'layout: no sideways scroll', 'found': True}],
         'checks': [{'key': '1.1', 'ok': True, 'why': '"Next:" ok'}]},
        {'page': '/admin/p', 'width': 390, 'read': True, 'wide': True, 'shows': [{'words': 'Verify now', 'found': True}, {'words': 'layout: no sideways scroll', 'found': True}],
         'checks': [{'key': '1.1', 'ok': True, 'why': '"Next:" ok'}]}]


def plan_of(text, page='/admin/p'):
    return sv.item_plan({'n': 1, 'text': text, 'pages': [page]})


def test_hollow_go_is_unread():
    # the page opened at both widths, no sideways scroll: that is the layout, not the item's checks
    v, ev = sv.judge_item({}, plan_of('#du-pre lists 5 items'), [dict(r, checks=[]) for r in READ], [])
    assert v == 'Unread' and '#du-pre lists 5 items at 1280: not read (the read did not evaluate it)' in ev and 'layout only' in ev
    v, ev = sv.judge_item({}, plan_of('Live: no upload made by the verifier'), READ, [])
    assert v == 'Unread' and 'no upload made by the verifier: not read' in ev
    v, ev = sv.judge_item({}, plan_of('#a begins "Next:" · a manual step'), READ, [])   # one check passed, one not read: never Go
    assert v == 'Unread' and '#a begins \'Next:\' at 1280: passed' in ev and 'a manual step: not read' in ev


def test_go_only_when_every_named_check_passed():
    v, ev = sv.judge_item({}, plan_of('/admin/p shows "Verify now"'), READ, [], 'https://run')
    assert v == 'Go', ev   # another item's missing word ("Other") is not this item's
    assert "shows 'Verify now' at 1280: passed" in ev and ev.endswith('run: https://run')
    v, ev = sv.judge_item({}, plan_of('#a begins "Next:"'), READ, [])
    assert v == 'Go' and "#a begins 'Next:' at 390: passed" in ev


def test_selector_scoped_words_not_anywhere_on_the_page():
    # "Next:" is on the page (READ's shows) but [data-tv-status] reads otherwise: the selector's own result decides
    rd = [dict(r, checks=[{'key': '1.1', 'ok': False, 'why': 'one reads "Saved"'}], shows=r['shows'] + [{'words': 'Next:', 'found': True}]) for r in READ]
    v, ev = sv.judge_item({}, plan_of("Every [data-tv-status] text begins 'Next:'"), rd, [])
    assert v == 'No-go' and 'FAILED (one reads "Saved")' in ev
    rd = [dict(r, checks=[{'key': '1.1', 'ok': None, 'why': 'no [data-tv-status] on the page'}]) for r in READ]
    v, ev = sv.judge_item({}, plan_of("Every [data-tv-status] text begins 'Next:'"), rd, [])
    assert v == 'Unread' and 'not read (no [data-tv-status] on the page)' in ev   # no status line in this condition: not a No-go


def test_judge_nogo_on_layout_or_failed_test():
    bad = [dict(READ[0]), dict(READ[1], shows=[{'words': 'layout: no sideways scroll', 'found': False}])]
    v, ev = sv.judge_item({}, plan_of('#a begins "Next:"'), bad, [])
    assert v == 'No-go' and '/admin/p at 390: layout FAILED' in ev
    v, ev = sv.judge_item({}, plan_of('tools/x-tests/a.php passes', page=''), [], [{'test': 'tools/x-tests/a.php', 'ok': False, 'why': 'exit 1: FAIL x'}])
    assert v == 'No-go' and 'test tools/x-tests/a.php: FAILED (exit 1: FAIL x)' in ev


def test_judge_unread_is_never_a_nogo():
    v, ev = sv.judge_item({}, plan_of('/admin/q shows "x"', page='/admin/q'), READ, [])
    assert v == 'Unread' and "/admin/q at 1280: not read" not in ev and "shows 'x' at 1280: not read" in ev
    v, ev = sv.judge_item({}, plan_of('tools/x-tests/a.php passes', page=''), [], [{'test': 'tools/x-tests/a.php', 'ok': None, 'why': 'could not run'}])
    assert v == 'Unread'
    v, ev = sv.judge_item({}, sv.item_plan({'n': 1, 'text': 'x', 'pages': []}), [], [])
    assert v == 'Unread'


# #2263 B4 (move 238): a check the item proves by a named test is read through that test's own PASS line
B4 = ("Same, a file held by another ticket \u00b7 #du-claims row shows tag bad (tools/support-step3-tests/page.php: shows only the failing item); both buttons disabled; "
      "no claim written (tools/support-step3-tests/page.php: no claim is written).")
B4b = "Manual: a zip with a migration (tools/x-tests/g.php: a migration is refused), bootstrap.php (tools/x-tests/g.php: the never list is refused; tools/x-tests/h.php: never) is refused \u00b7 g.php."


def test_a_check_proved_by_its_named_test():
    pl = sv.item_plan({'n': 3, 'text': B4, 'pages': []}, ticket=2)
    k = [(c['kind'], c['text']) for c in pl['checks']]
    assert k == [('bytest', '#du-claims row shows tag bad'), ('unread', 'both buttons disabled'), ('bytest', 'no claim written')], k
    assert pl['runs'] == ['tools/support-step3-tests/page.php'] and pl['tests'] == []   # run for its lines; not a whole-test check
    out = 'PASS blocked: shows only the failing item, with who\nFAIL other: something else\nPASS blocked: no claim is written (only reads)\n'
    v, ev = sv.judge_item({}, pl, [], [{'test': 'tools/support-step3-tests/page.php', 'ok': False, 'why': 'exit 1', 'output': out}])
    assert v == 'Unread' and '#du-claims row shows tag bad: passed (tools/support-step3-tests/page.php: "PASS blocked: shows only the failing item, with who")' in ev
    assert 'no claim written: passed' in ev and 'both buttons disabled: not read' in ev   # the test's other FAIL is not this check's
    pl2 = sv.item_plan({'n': 3, 'text': B4.replace('; both buttons disabled', ''), 'pages': []}, ticket=2)
    assert sv.judge_item({}, pl2, [], [{'test': 'tools/support-step3-tests/page.php', 'ok': True, 'output': out}])[0] == 'Go'


def test_a_shared_proof_reads_the_check_before_it_too():
    # #2377 (move 20815 item 3): "A; B (test: A; B)": the proof sits after B, but its PASS line says A too, so code reads A (ticket 2's item 2)
    t = ('Same, ticket at Planning or with no Done-when · #du-pre names the missing item with its way forward; both send buttons disabled with that title '
         '(tools/support-step3-tests/page.php: #du-pre names the missing item with its way forward; both send buttons disabled with that title).')
    pl = sv.item_plan({'n': 2, 'text': t, 'pages': []}, ticket=2)
    assert [c['kind'] for c in pl['checks']] == ['bytest', 'bytest'], pl['checks']
    out = 'PASS blocked: #du-pre names the missing item with its way forward; both send buttons disabled with that title\n'
    v, ev = sv.judge_item({}, pl, [], [{'test': 'tools/support-step3-tests/page.php', 'ok': True, 'output': out}])
    assert v == 'Go', ev
    pl2 = sv.item_plan({'n': 2, 'text': t.replace('(tools/support-step3-tests/page.php: #du-pre names the missing item with its way forward; ', '(tools/support-step3-tests/page.php: '), 'pages': []}, ticket=2)
    assert pl2['checks'][0]['kind'] == 'unread'   # a proof that doesn't say it never reads it
    short = sv.item_plan({'n': 3, 'text': 'Same · go; the tag shows good (tools/support-step3-tests/page.php: the tag shows good, go)', 'pages': []}, ticket=2)
    assert short['checks'][0]['kind'] == 'unread', short['checks']   # under three words: never read off another check's line
    part = sv.item_plan({'n': 4, 'text': 'Same · the tag shows; the badge shows good (tools/support-step3-tests/page.php: the tag showstopper; the badge shows good)', 'pages': []}, ticket=2)
    assert part['checks'][0]['kind'] == 'unread', part['checks']   # whole words only: "the tag shows" is not in "the tag showstopper"


def test_a_proved_check_fails_on_its_fail_line_and_is_unread_without_its_line():
    pl = sv.item_plan({'n': 1, 'text': B4b, 'pages': []})
    k = [(c['kind'], c['text'], len(c.get('proofs') or [])) for c in pl['checks']]
    assert k == [('bytest', 'a zip with a migration is refused', 1), ('bytest', 'bootstrap.php is refused', 2), ('unread', 'test g.php', 0)], k   # "Manual:" read by its test; the shared "is refused"
    r = [{'test': 'tools/x-tests/g.php', 'ok': False, 'output': 'FAIL direct: a migration is refused — x\nPASS the never list is refused\n'},
         {'test': 'tools/x-tests/h.php', 'ok': True, 'output': 'PASS something\n'}]
    v, ev = sv.judge_item({}, pl, [], r)
    assert v == 'No-go' and 'test g.php: not read (no test named g.php' in ev and 'a zip with a migration is refused: FAILED (tools/x-tests/g.php: "FAIL direct: a migration is refused' in ev
    assert 'bootstrap.php is refused: not read (no line of tools/x-tests/h.php says "never")' in ev
    v, ev = sv.judge_item({}, pl, [], [{'test': 'tools/x-tests/g.php', 'ok': None, 'why': 'could not run: playwright'}])
    assert v == 'Unread' and 'did not run: could not run: playwright' in ev


def test_summary_line():
    res = [{'n': 1, 'verdict': 'Go'}, {'n': 2, 'verdict': 'No-go'}]
    assert sv.summary_line('TRV-1', 'sv-1', res, 240) == 'Verify by code TRV-1 (sv-1): recorded: move 240, verdicts item 1 Go; item 2 No-go'


def test_the_move():
    d = {'moves': [{'n': 4}]}
    items = [{'n': 1, 'item': 'a', 'verdict': 'Go', 'evidence': 'read'}]
    n = sv.add_verify_move(d, 9, 'sv-9-261223', 'https://run', items, 'support-live-read (workflow run 1)')
    m = d['moves'][-1]
    assert n == 5 and m['event'] == 'verify_ticket' and m['ticket'] == 9 and m['call'] == 'sv-9-261223' and m['items'] == items and m['evidence'] == 'item 1 Go'
    for bad in ([{'n': 1, 'item': 'a', 'verdict': 'Maybe', 'evidence': 'x'}], [{'n': 1, 'item': 'a', 'verdict': 'Go', 'evidence': ''}], []):
        try:
            sv.add_verify_move(d, 9, 'sv-9-1', 'r', bad, 's'); assert False, bad
        except SystemExit:
            pass
    assert 'by' not in m   # the site's own Verify now: no sender kept unless the payload names one


def test_the_move_keeps_who_dispatched_it():
    """#2263 move 20666: a hand-run verify (a session's own support-verify dispatch) names its sender on the move, so the site records it."""
    d = {'moves': []}
    items = [{'n': 1, 'item': 'a', 'verdict': 'Go', 'evidence': 'read'}]
    sv.add_verify_move(d, 2, 'sv-proof-2261-r4', 'https://github.com/degraffics/traversence/actions/runs/7', items, 'support-live-read (workflow run 7)', 'session_x (as Project Manager)')
    assert d['moves'][-1]['by'] == 'session_x (as Project Manager)'
    wf = open(os.path.join(os.path.dirname(__file__), '..', '..', '.github', 'workflows', 'support-live-read.yml')).read()
    assert 'VERIFY_BY: ${{ github.event.client_payload.by }}' in wf and "os.environ.get('VERIFY_BY'" in open(sv.__file__).read()


class FakeGH:
    """GitHub stood in: the dispatched live read's run, completed, with its donewhen.json."""
    def __init__(self, pages):
        self.pages, self.inputs = pages, None

    def dispatch(self, inputs):
        self.inputs = inputs

    def runs(self, since):
        return [{'id': 7, 'display_title': 'Live read verify ' + self.inputs['call'], 'status': 'completed', 'conclusion': 'success', 'html_url': 'https://gh/run/7'}]

    def run(self, rid):
        return self.runs('')[0]

    def artifact(self, rid, name='live-read'):
        return sealed_zip({'live-read/donewhen.json': json.dumps({'pages': self.pages})})


def test_whole_run_records_one_move_per_ticket():
    import support_move
    tmp = tempfile.mkdtemp(); f = os.path.join(tmp, 'moves.json'); json.dump({'moves': []}, open(f, 'w'))
    old = support_move.FILE; support_move.FILE = f
    try:
        raw = json.dumps([{'text': 'On TRV-20261218-00002, "Verify now" shows', 'pages': ['/admin/dashboard/support/2']},
                          {'text': 'tools/support-step5-tests/b2_verify.php passes', 'pages': []}, {'text': 'Something vague', 'pages': []},
                          {'text': '/admin/dashboard/support?sq=<qualifying> \u00b7 #sq-list lists 2 items', 'pages': []}])
        gh = FakeGH([{'page': '/admin/dashboard/support/2', 'width': w, 'read': True, 'wide': True, 'shows': [{'words': 'Verify now', 'found': True}, {'words': 'layout: no sideways scroll', 'found': True}]} for w in (1280, 390)]
                    + [{'page': '/admin/dashboard/support?sq=9', 'width': w, 'read': True, 'wide': True, 'shows': [], 'checks': [{'key': '4.1', 'ok': True, 'why': '2 found'}]} for w in (1280, 390)])
        ran = []
        runner = lambda tests, mirror, z: ran.extend(tests) or [{'test': t['test'], 'ok': True, 'why': ''} for t in tests]
        import verifier_read
        res = sv.ticket_run(9, 'TRV-1', 'sv-9-261223', raw, mirror=tmp, gh=gh, record=True, out=os.path.join(tmp, 'lr'), runner=runner, local=True) if hasattr(verifier_read, 'run_all') else None
        assert [r['verdict'] for r in res] == ['Go', 'Go', 'Unread', 'Go'], res
        dwp = json.loads(gh.inputs['dw'])['pages']
        assert gh.inputs['read'] == 'verify' and [p['page'] for p in dwp] == ['/admin/dashboard/support/2', '/admin/dashboard/support?sq=9']
        assert dwp[1]['checks'] == [{'key': '4.1', 'sel': '#sq-list', 'op': 'count', 'n': 2, 'all': False}]
        assert [t['test'] for t in ran] == ['tools/support-step5-tests/b2_verify.php']
        m = json.load(open(f))['moves']
        assert len(m) == 1 and m[0]['event'] == 'verify_ticket' and m[0]['ticket'] == 9 and len(m[0]['items']) == 4 and 'run: https://gh/run/7' in m[0]['items'][0]['evidence']
    finally:
        support_move.FILE = old


if __name__ == '__main__':
    n = 0
    for k, fn in list(globals().items()):
        if k.startswith('test_'):
            fn(); n += 1; print('PASS', k)
    print('%d tests passed' % n)
