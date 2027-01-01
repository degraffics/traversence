#!/usr/bin/env python3
"""#21221 (queue move 21221; machinery, Jason's rule move 20950): a support ticket's Done-when is never cut silently, repo side.
support_move.py refuses what the site would refuse (SupportRun::doneWhenProblem: over 8,000 characters, over 20 items, an item over 1,000)
and keeps the rest whole; support_verify.py reads every item whole (no 1,000 / 20 / 2,000 cut), so verifier_read.reads() sees item 9; and
verifier_read.dw_input never cuts silently or slices its JSON, and a read whose checks were not carried is never a pass.
    python3 tools/support-step5-tests/test_donewhen_whole.py      (or pytest)"""
import json, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
sys.path.insert(0, os.path.join(HERE, '..', 'pm-task'))
import support_move as sm  # noqa: E402
import support_verify as sv  # noqa: E402
import verifier_read as vr  # noqa: E402

KEY = 'test-key-not-a-secret'
os.environ['LIVE_READ_KEY'] = KEY   # sm-liveread-artifact: the verifier opens only an artifact sealed to LIVE_READ_KEY


def sealed_zip(files):
    """live-read.yml's artifact as sealed-upload makes it: the files tarred, sealed to LIVE_READ_KEY, in the artifact's zip."""
    import io, tarfile, zipfile
    t = io.BytesIO()
    with tarfile.open(fileobj=t, mode='w:gz') as tf:
        for n, c in files.items():
            d = c.encode(); ti = tarfile.TarInfo(n); ti.size = len(d); tf.addfile(ti, io.BytesIO(d))
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        z.writestr('live-read.tgz.enc', vr.sealed.seal(t.getvalue(), KEY))
    return b.getvalue()

ITEMS9 = [('Item %d: on /admin/dashboard/support the ticket shows "check %d" at 1280 and 390, and tools/support-step5-tests/done_when_whole.php '
           'passes; ' % (i, i) + 'the evidence names the page, the account and the width it was read at. ' * 4).strip() for i in range(1, 10)]
ITEMS9[8] += ' Then the live Report lists it.'   # a "report" word only in item 9: past the old 2,000-character cut
DW9 = '\n'.join('%d. %s' % (i + 1, t) for i, t in enumerate(ITEMS9))


class Skipped(Exception):
    pass


def skip(why):
    """A check that cannot run is said, never passed silently (ADR manager, round 2, move 21240)."""
    if 'pytest' in sys.modules:
        sys.modules['pytest'].skip(why)
    raise Skipped(why)


def refused(f):
    try:
        f()
    except SystemExit as x:
        return str(x)
    return ''


def test_the_scenario_is_over_the_old_cut():
    assert len(ITEMS9) == 9 and 3000 <= len(DW9) <= 4000
    assert sm.done_when_problem(DW9) == ''


def test_session_door_keeps_it_whole_up_to_its_limit_and_refuses_past_it():
    d = {'moves': []}
    dw = DW9[:1990].strip()
    sm.add_new(d, 'Subject', 'Request', 'Issue', 'dashboard/support', 'builder', 'session_x', done_when=dw)
    assert d['moves'][-1]['done_when'] == dw
    why = refused(lambda: sm.add_new({'moves': []}, 'S', 'R', 'Issue', 'dashboard/support', 'builder', 'session_x', done_when=DW9))
    assert 'up to 2,000 characters' in why and 'set it with a cited set_field' in why, why


def test_limits_match_the_site_constants():
    mirror = os.environ.get('TV_MIRROR', '/home/user/traverse-3way-sync')
    f = os.path.join(mirror, 'sync-app', 'lib', 'SupportRun.php')
    if not os.path.isfile(f) or 'DONE_WHEN_MAX' not in open(f, encoding='utf-8').read():
        skip('no SupportRun constants at %s: set TV_MIRROR=<the release\'s copy> (before the release is live the mirror has none)' % mirror)
    import re
    src = open(f, encoding='utf-8').read()
    got = {k: int(re.search(r'const %s = (\d+);' % k, src).group(1)) for k in ('DONE_WHEN_MAX', 'VERIFY_ITEMS_MAX', 'VERIFY_ITEM_MAX')}
    assert got == {'DONE_WHEN_MAX': sm.DONE_WHEN_MAX, 'VERIFY_ITEMS_MAX': sm.VERIFY_ITEMS_MAX, 'VERIFY_ITEM_MAX': sm.VERIFY_ITEM_MAX}, got


def test_session_door_refuses_over_a_limit_and_names_it():
    for dw, words in (('word ' * 1601, 'the limit is 8,000'), ('\n'.join('check %d' % i for i in range(21)), 'has 21 items; Verify reads up to 20'),
                      ('1. short\n2. ' + 'y' * 1001, 'item 2 is 1,001 characters; Verify reads up to 1,000')):
        d = {'moves': []}
        why = refused(lambda: sm.add_new(d, 'S', 'R', 'Issue', 'dashboard/support', 'builder', 'session_x', done_when=dw))
        assert why.startswith('refused: ') and words in why and 'nothing was cut' in why, why
        assert d['moves'] == []


def test_a_set_field_action_over_a_limit_is_refused_before_it_is_sent():
    ok = [{'type': 'set_field', 'field': 'done_when', 'value': DW9, 'cite': '#2263 support move 243'}]
    assert sm.check_actions(ok) == ok
    bad = [{'type': 'set_field', 'field': 'done_when', 'value': 'x' * 8001, 'cite': 'c'}]
    assert 'the limit is 8,000' in refused(lambda: sm.check_actions(bad))


def test_verify_reads_every_item_whole():
    raw = json.dumps([{'text': t, 'pages': []} for t in ITEMS9])
    it = sv.ticket_items(raw)
    assert [i['text'] for i in it] == ITEMS9
    long_item = 'z' * 1500   # the site never sends one (it refuses it); if one came, it is read whole, not cut
    assert sv.ticket_items(json.dumps([long_item]))[0]['text'] == long_item
    assert len(sv.ticket_items(json.dumps(['c%d' % i for i in range(25)]))) == 25


def test_the_merged_done_when_is_whole_so_reads_sees_item_9():
    it = sv.ticket_items(json.dumps(ITEMS9))
    dw = sv.merged_dw(it, [{'pages': []} for _ in it])
    assert dw['done_when'] == '\n'.join(ITEMS9) and len(dw['done_when']) > 2000
    assert ('report', []) in vr.reads('', dw)


def test_dw_input_whole_when_it_fits():
    s = vr.dw_input({'done_when': DW9, 'pages': [{'page': '/admin/dashboard/support', 'shows': ['check 1']}]})
    assert json.loads(s)['done_when'] == DW9 and vr.dw_cut(s) == []


def test_dw_input_over_the_limit_says_what_it_cut_and_stays_json():
    big = {'done_when': 'y' * 5000, 'pages': [{'page': '/admin/p%d' % i, 'shows': ['z' * 500] * 10} for i in range(30)]}
    s = vr.dw_input(big)
    d = json.loads(s)   # never sliced JSON
    assert len(s) <= 60000
    cut = vr.dw_cut(s)
    assert any('2000 of 5000 characters' in c for c in cut) and any('quoted words' in c and 'of 30 pages' in c for c in cut), cut
    assert len(d['pages']) <= 20


def test_a_read_whose_checks_were_not_carried_is_not_a_pass():
    class GH:
        def dispatch(self, inputs):
            self.inputs = inputs

        def runs(self, since):
            return [{'id': 1, 'display_title': 'Live read verify sv-1'}]

        def run(self, rid):
            return {'id': 1, 'status': 'completed', 'conclusion': 'success', 'html_url': 'u'}

        def artifact(self, rid):
            return sealed_zip({'live-read/donewhen.json': json.dumps({'pages': [{'page': '/admin/p0', 'width': 1280, 'read': True, 'shows': [{'words': 'z', 'found': True}]}]})})
    big = {'done_when': 'y' * 5000, 'pages': [{'page': '/admin/p%d' % i, 'shows': ['z' * 500] * 10} for i in range(30)]}
    r = vr.one(GH(), 'verify', big['pages'], big, 1, 'sv-1', wait=5, sleep=lambda s: None)
    assert r['status'] == 'unread' and 'over GitHub' in r['line'], r
    small = {'done_when': 'x', 'pages': [{'page': '/admin/p0', 'shows': ['z']}]}
    r = vr.one(GH(), 'verify', small['pages'], small, 1, 'sv-1', wait=5, sleep=lambda s: None)
    assert r['status'] == 'pass', r


if __name__ == '__main__':
    fails = 0
    for k, f in sorted(globals().items()):
        if k.startswith('test_') and callable(f):
            try:
                f(); print('PASS', k)
            except Skipped as x:
                print('SKIP', k, str(x))
            except AssertionError as x:
                fails += 1; print('FAIL', k, str(x)[:300])
    print('%d failed' % fails)
    sys.exit(1 if fails else 0)
