"""#1136 r14b: send.py's check-out never refuses a ticket's call on a claim an earlier call of the same ticket took, nor on a claim whose
release was withdrawn (#222's call 222-261212070718 and #698's 698-261212070720, refused at 07:09 UTC on 2026-12-12)."""
import datetime, json, os, sys, tempfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import checkout  # noqa: E402


def _d(*claims):
    at = datetime.datetime.now(datetime.timezone.utc)
    iso = lambda t: t.strftime('%Y-%m-%dT%H:%M:%SZ')
    return {'claims': [dict(c, kind='change', functions=c.get('functions', []), since=iso(at), expires=iso(at + datetime.timedelta(hours=2)), callers={}) for c in claims], 'lapsed': []}


def _docs(withdrawn=()):
    root = tempfile.mkdtemp()
    os.makedirs(os.path.join(root, 'deliveries', 'releases'))
    for i, z in enumerate(withdrawn):
        json.dump({'zip': z, 'state': 'withdrawn', 'at': '2026-12-12T05:38:00Z'}, open(os.path.join(root, 'deliveries', 'releases', '2026-12-12-%d-x.json' % (559 + i)), 'w'))
    return root


def test_call_ticket():
    assert checkout.call_ticket('PM task call (222-261212044305)') == '222'
    assert checkout.call_ticket('698-261212052648') == '698'
    assert checkout.call_ticket('session_01CXLi5geAeamVDDJjL6sNSF') == ''


def test_own_ticket_claim_never_clashes():
    d = _d({'path': 'website/api/auth/email/revert.php', 'session': 'PM task call (222-261212044305)', 'why': 'release email-revert-forced-reset-222-2.zip', 'release': 'email-revert-forced-reset-222-2.zip'})
    assert checkout.clashes(d, 'PM task call (222-261212070718)', 'website/api/auth/email/revert.php', [], docs=_docs()) == []
    assert checkout.clashes(d, 'PM task call (370-261212070721)', 'website/api/auth/email/revert.php', [], docs=_docs()) != []


def test_withdrawn_release_claim_never_clashes():
    d = _d({'path': 'app/admin/control-console.php', 'functions': ['tv_cb_deliver'], 'session': '698-261212052648', 'why': 'release gauges-last-good-698.zip', 'release': 'gauges-last-good-698.zip'})
    assert checkout.clashes(d, '370-261212070721', 'app/admin/control-console.php', ['tv_cb_deliver'], docs=_docs(['gauges-last-good-698.zip'])) == []
    assert checkout.clashes(d, '370-261212070721', 'app/admin/control-console.php', ['tv_cb_deliver'], docs=_docs()) != []


def test_replaced_release_claim_never_clashes():
    """#1126 (2026-12-12): a resend naming an in-flight release's zip under "replaces" isn't refused by that release's claim (#571)."""
    import zipfile
    d = _d({'path': 'app/lib/Releases.php', 'functions': ['can'], 'session': '379-261212103409', 'why': 'release access-cron-379.zip', 'release': 'access-cron-379.zip'})
    z = os.path.join(tempfile.mkdtemp(), 'access-cron-379-b.zip')
    with zipfile.ZipFile(z, 'w') as f:
        f.writestr('release.json', json.dumps({'ticket': 379, 'replaces': ['access-cron-379.zip', 571]}))
    assert checkout.replaced_names(z) == {'access-cron-379.zip'}
    assert checkout.clashes(d, 'session_x', 'app/lib/Releases.php', ['can'], docs=_docs(), replaces=checkout.replaced_names(z)) == []
    assert checkout.clashes(d, 'session_x', 'app/lib/Releases.php', ['can'], docs=_docs()) != []
    assert checkout.clashes(d, 'session_x', 'app/lib/Releases.php', ['can'], docs=_docs(), replaces={'other.zip'}) != []
