#!/usr/bin/env python3
"""#2263 B2: support_verify.py ticket (Verify by code): a support ticket's own Done-when, item by item.
The items as the site sends them, what each item reads (its pages, the site's ticket pages, its tests), the verdict per item from the read's
donewhen.json and the tests' results, the move it records (verify_ticket), and the whole run with GitHub and the tests stood in.
    python3 tools/support-step5-tests/test_support_verify_ticket.py      (or pytest)"""
import json, os, sys, tempfile

HERE = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'page-audit')
sys.path.insert(0, HERE)
import support_verify as sv  # noqa: E402


def test_items_from_the_site():
    raw = json.dumps([{'text': 'On TRV-20261218-00002, "Verify now" records it', 'pages': ['/admin/dashboard/support/2', 'javascript:x']}, 'Bare text', {'text': ' '}, 7])
    it = sv.ticket_items(raw)
    assert [i['n'] for i in it] == [1, 2]
    assert it[0]['pages'] == ['/admin/dashboard/support/2']   # only admin paths the site named
    assert it[1] == {'n': 2, 'text': 'Bare text', 'pages': []}
    assert sv.ticket_items('not json') == [] and sv.ticket_items('') == []


def test_item_plan_pages_words_and_tests():
    item = {'n': 1, 'text': 'On TRV-20261218-00002, "Verify now" records per-item results; tools/support-step5-tests/b2_verify.php passes', 'pages': ['/admin/dashboard/support/2']}
    pages, tests = sv.item_plan(item)
    assert [p['page'] for p in pages] == ['/admin/dashboard/support/2']
    assert pages[0]['who'] == 'executive' and pages[0]['sizes'] == [1280, 390] and 'Verify now' in pages[0]['shows']
    assert tests == ['tools/support-step5-tests/b2_verify.php']
    pages, tests = sv.item_plan({'n': 2, 'text': 'Something vague', 'pages': []})
    assert pages == [] and tests == []


def test_merged_read_takes_every_items_words():
    a = {'n': 1, 'text': '/admin/dashboard/support/2 shows "Verify now"', 'pages': []}
    b = {'n': 2, 'text': '/admin/dashboard/support/2 shows "Done"', 'pages': []}
    dw = sv.merged_dw([a, b], [sv.item_plan(a), sv.item_plan(b)])
    assert len(dw['pages']) == 1 and set(dw['pages'][0]['shows']) == {'Verify now', 'Done'}


READ = [{'page': '/p', 'width': 1280, 'read': True, 'shows': [{'words': 'Verify now', 'found': True}, {'words': 'Other', 'found': False}, {'words': 'layout: no sideways scroll', 'found': True}]},
        {'page': '/p', 'width': 390, 'read': True, 'shows': [{'words': 'Verify now', 'found': True}, {'words': 'layout: no sideways scroll', 'found': True}]}]


def test_judge_go_only_on_its_own_words():
    pages = [{'page': '/p', 'shows': ['Verify now']}]
    v, ev = sv.judge_item({}, pages, [], READ, [], 'https://run')
    assert v == 'Go', ev   # another item's missing word ("Other") is not this item's
    assert '/p at 1280: read, "Verify now" on it' in ev and '/p at 390' in ev and ev.endswith('run: https://run')


def test_judge_nogo_on_a_missing_word_or_layout_or_failed_test():
    v, ev = sv.judge_item({}, [{'page': '/p', 'shows': ['Other']}], [], READ, [])
    assert v == 'No-go' and 'missing or failed: "Other"' in ev
    bad = [dict(READ[0]), dict(READ[1], shows=[{'words': 'layout: no sideways scroll', 'found': False}])]
    v, ev = sv.judge_item({}, [{'page': '/p', 'shows': []}], [], bad, [])
    assert v == 'No-go' and '/p at 390: read; missing or failed: "layout: no sideways scroll"' in ev
    v, ev = sv.judge_item({}, [], ['tools/x-tests/a.php'], [], [{'test': 'tools/x-tests/a.php', 'ok': False, 'why': 'exit 1: FAIL x'}])
    assert v == 'No-go' and 'test tools/x-tests/a.php: failed (exit 1: FAIL x)' in ev


def test_judge_unread_is_never_a_nogo():
    v, ev = sv.judge_item({}, [{'page': '/q', 'shows': ['x']}], [], READ, [])
    assert v == 'Unread' and '/q at 1280: not read' in ev
    v, ev = sv.judge_item({}, [], ['tools/x-tests/a.php'], [], [{'test': 'tools/x-tests/a.php', 'ok': None, 'why': 'could not run'}])
    assert v == 'Unread'
    v, ev = sv.judge_item({}, [], [], [], [])
    assert v == 'Unread' and 'names no page' in ev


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
        import io, zipfile
        b = io.BytesIO()
        with zipfile.ZipFile(b, 'w') as z:
            z.writestr('donewhen.json', json.dumps({'pages': self.pages}))
        return b.getvalue()


def test_whole_run_records_one_move_per_ticket():
    import support_move
    tmp = tempfile.mkdtemp(); f = os.path.join(tmp, 'moves.json'); json.dump({'moves': []}, open(f, 'w'))
    old = support_move.FILE; support_move.FILE = f
    try:
        raw = json.dumps([{'text': 'On TRV-20261218-00002, "Verify now" shows', 'pages': ['/admin/dashboard/support/2']},
                          {'text': 'tools/support-step5-tests/b2_verify.php passes', 'pages': []}, {'text': 'Something vague', 'pages': []}])
        gh = FakeGH([{'page': '/admin/dashboard/support/2', 'width': w, 'read': True, 'shows': [{'words': 'Verify now', 'found': True}, {'words': 'layout: no sideways scroll', 'found': True}]} for w in (1280, 390)])
        ran = []
        runner = lambda tests, mirror, z: ran.extend(tests) or [{'test': t['test'], 'ok': True, 'why': ''} for t in tests]
        import verifier_read
        res = sv.ticket_run(9, 'TRV-1', 'sv-9-261223', raw, mirror=tmp, gh=gh, record=True, out=os.path.join(tmp, 'lr'), runner=runner, local=True) if hasattr(verifier_read, 'run_all') else None
        assert [r['verdict'] for r in res] == ['Go', 'Go', 'Unread'], res
        assert gh.inputs['read'] == 'verify' and json.loads(gh.inputs['dw'])['pages'][0]['page'] == '/admin/dashboard/support/2'
        assert [t['test'] for t in ran] == ['tools/support-step5-tests/b2_verify.php']
        m = json.load(open(f))['moves']
        assert len(m) == 1 and m[0]['event'] == 'verify_ticket' and m[0]['ticket'] == 9 and len(m[0]['items']) == 3 and 'run: https://gh/run/7' in m[0]['items'][0]['evidence']
    finally:
        support_move.FILE = old


if __name__ == '__main__':
    n = 0
    for k, fn in list(globals().items()):
        if k.startswith('test_'):
            fn(); n += 1; print('PASS', k)
    print('%d tests passed' % n)
