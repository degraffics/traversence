"""#2061 (Jason's move 14443): a claim that blocks a ticket is released when its holder's work isn't active (its release Live and
byte-checked, withdrawn, or its run ended), said on both tickets; an active holder makes the ticket a watched condition; a PM run's
claims go at its end; release-live frees a claim taken with no --release once its session's zip carrying the file is Live.
The live case: #160 blocked twice by #722's claim of app/lib/TeamRunner.php (pm-run 49958911161, no --release), Live since 02:46."""
import json, os, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(HERE, '..', 'pm-run'))
import checkout as C  # noqa: E402
import triage as T  # noqa: E402

H722 = 'Builder (pm-run 49958911161, group 000)'
TR = 'app/lib/TeamRunner.php'


def claim(path, session, why, release='', exp='2099-01-01T00:00:00Z'):
    return {'path': path, 'functions': [], 'kind': 'change', 'session': session, 'why': why, 'since': '2026-12-17T02:32:49Z',
            'expires': exp, 'release': release, 'callers': {}}


def docs(claims, moves=(), deliveries=None):
    d = tempfile.mkdtemp()
    for sub in ('releases', 'deliveries/releases'):
        os.makedirs(os.path.join(d, sub))
    json.dump({'claims': list(claims), 'lapsed': []}, open(os.path.join(d, 'releases', 'checkouts.json'), 'w'))
    json.dump({'moves': list(moves), 'last_n': 1}, open(os.path.join(d, 'releases', 'queue-moves.json'), 'w'))
    for name, rec in (deliveries or {}).items():
        json.dump(rec, open(os.path.join(d, 'deliveries', name + '.json'), 'w'))
    return d


LIVE = {'zip': 'wq722-pageless.zip', 'status': 'live', 'files': {TR: {'sha256': 'x', 'live': True}, 'app/lib/Releases.php': {'sha256': 'y', 'live': True}}}
MOVE = {'session': H722, 'id': 722, 'release': 'wq722-pageless.zip', 'n': 14314}


def test_live_case_722_is_not_active():
    D = docs([claim(TR, H722, '#722 · pageless')], [MOVE], {'wq722-pageless': LIVE})
    c = json.load(open(os.path.join(D, 'releases', 'checkouts.json')))['claims'][0]
    assert C.sent_by(H722, D) == ['wq722-pageless.zip']
    assert C.delivery_state('wq722-pageless.zip', D)[0] == 'live'
    assert C.holder(c, D, run_state=lambda r: 'in_progress') == (False, 'its release wq722-pageless.zip is Live and byte-checked')
    assert C.claim_ticket(c) == '722'


def test_not_byte_checked_is_active():
    rec = dict(LIVE, files={TR: {'sha256': 'x', 'live': False}})
    D = docs([], [MOVE], {'wq722-pageless': rec})
    live, why = C.holder(claim(TR, H722, '#722 · x'), D, run_state=lambda r: 'completed')
    assert live and 'not Live and byte-checked yet' in why


def test_withdrawn_or_replaced_is_not_active():
    for st in ('withdrawn', 'replaced'):
        D = docs([], [MOVE], {'wq722-pageless': dict(LIVE, status=st)})
        assert C.holder(claim(TR, H722, '#722 · x'), D)[0] is False


def test_run_state_decides_without_a_release():
    D = docs([], [], {})
    c = claim(TR, H722, '#722 · x')
    assert C.holder(c, D, run_state=lambda r: 'completed')[0] is False
    assert C.holder(c, D, run_state=lambda r: 'in_progress') == (True, 'its run (pm-run 49958911161) is in progress')
    assert C.holder(c, D, run_state=lambda r: None)[0] is True, 'an unreadable run is treated as active (never released blind)'


def test_a_file_its_zip_did_not_carry_is_not_freed_by_that_zip():
    D = docs([], [MOVE], {'wq722-pageless': LIVE})
    assert C.holder(claim('app/lib/Other.php', H722, '#722 · x'), D, run_state=lambda r: 'in_progress')[0] is True


def test_a_session_holder_is_active_until_it_lapses():
    D = docs([], [], {})
    live, why = C.holder(claim(TR, 'session_01ABC', '#9 · x'), D)
    assert live and 'lapses by itself' in why


def test_take_frees_an_inactive_holder_and_claims():
    D = docs([claim(TR, H722, '#722 · pageless')], [MOVE], {'wq722-pageless': LIVE})
    d = C.norm(json.load(open(os.path.join(D, 'releases', 'checkouts.json'))))
    me = 'Builder (pm-run 49968482479, group 000)'
    res = C.take(d, me, [(TR, [], 'change')], '#160 · CTO/CIO steps', free={'docs': D, 'run_state': lambda r: 'completed', 'by': 'Project Manager (pm-run 49968482479)'})
    assert not res.get('refused'), res
    assert [c['session'] for c in d['claims']] == [me]
    assert res['freed'][0]['freed_why'] == 'its release wq722-pageless.zip is Live and byte-checked'
    assert res['freed'][0]['freed_by'] == 'Project Manager (pm-run 49968482479)'
    assert d['freed'][0]['path'] == TR, 'kept with who, what and why'


def test_take_refuses_an_active_holder_as_a_watched_condition():
    D = docs([claim(TR, H722, '#722 · pageless')], [], {})
    d = C.norm(json.load(open(os.path.join(D, 'releases', 'checkouts.json'))))
    res = C.take(d, 'Builder (pm-run 2, group 000)', [(TR, [], 'change')], '#160 · x', free={'docs': D, 'run_state': lambda r: 'in_progress'})
    assert res['refused'] and 'watched condition' in res['refused'][0] and 'in progress' in res['refused'][0]
    assert d['claims'][0]['session'] == H722


def test_without_the_check_take_is_unchanged():
    D = docs([claim(TR, H722, '#722 · pageless')], [MOVE], {'wq722-pageless': LIVE})
    d = C.norm(json.load(open(os.path.join(D, 'releases', 'checkouts.json'))))
    res = C.take(d, 'x', [(TR, [], 'change')], '#160 · x')
    assert res['refused'] and 'watched' not in res['refused'][0]


def test_record_freed_says_it_on_both_tickets():
    calls = []
    c = dict(claim(TR, H722, '#722 · pageless'), freed_why='its release wq722-pageless.zip is Live and byte-checked', freed_by='PM')
    C.record_freed([c], 'me', '160', run=lambda argv, **k: calls.append(argv))
    assert [x[3] for x in calls] == ['722', '160']
    assert all('Claim released (#2061' in x[-1] and 'held by ' + H722 in x[-1] and 'Live and byte-checked' in x[-1] for x in calls)


def test_release_live_frees_a_claim_with_no_release_name(monkeypatch=None):
    D = docs([], [MOVE], {'wq722-pageless': LIVE})
    d = {'claims': [claim(TR, H722, '#722 · x'), claim('app/lib/Other.php', H722, '#722 · x')], 'lapsed': []}
    gone, _ = C.release_live(d, D)
    assert [c['path'] for c in gone] == [TR] and [c['path'] for c in d['claims']] == ['app/lib/Other.php']


def test_release_run_frees_only_that_runs_claims():
    d = {'claims': [claim(TR, H722, '#722'), claim('a.php', 'Builder (pm-run 49958911162, group 001)', '#1'),
                    claim('b.php', 'Project Manager (pm-run 49958911161)', '#2'), claim('c.php', 'session_x', '#3')], 'lapsed': []}
    gone = C.release_run(d, '49958911161')
    assert sorted(c['path'] for c in gone) == [TR, 'b.php'] and len(d['claims']) == 2


def test_triage_watches_an_active_holder_and_retakes_after():
    q = ('Task #160 · Builder (pm-run 49968482479, group 000) question: Blocked: app/lib/TeamRunner.php is still claimed (change) by '
         'Builder pm-run 49958911161 for #722')
    plan = 'Task #160 · PM decision: PM delivery (#2035): pm-run 49968482479 delivers it now'
    res = 'Task #160 · B result: PM delivery run 49968482479: question · app/lib/TeamRunner.php is still claimed by Builder (pm-run 49958911161, #722)'
    t = {'id': 160, 'history': [plan, q, res, 'Task #160 · PM task call answered: already set']}
    D = docs([claim(TR, H722, '#722 · pageless')], [], {})
    st, why = T.delivery(t, held=lambda s, mine: T.claim_watch(s, mine, docs=D, run_state=lambda r: 'in_progress'))
    assert st == 'delivered' and why.startswith('watched: app/lib/TeamRunner.php held by ' + H722 + ' for #722'), why
    D2 = docs([claim(TR, H722, '#722 · pageless')], [MOVE], {'wq722-pageless': LIVE})
    assert T.delivery(t, held=lambda s, mine: T.claim_watch(s, mine, docs=D2, run_state=lambda r: 'in_progress'))[0] == 'again', 'holder not active: taken again (claim freed)'
    D3 = docs([], [], {})
    assert T.delivery(t, held=lambda s, mine: T.claim_watch(s, mine, docs=D3, run_state=lambda r: 'in_progress'))[0] == 'again', 'released: taken again'


if __name__ == '__main__':
    n = 0
    for k, f in sorted(globals().items()):
        if k.startswith('test_') and callable(f):
            f(); n += 1
    print('%d/%d pass' % (n, n))
