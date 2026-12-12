"""#1136 r15: send.py in a PM task job (pm-task.yml) knows the call's own name, so a claim its ticket's earlier call took never blocks its send.
#222's call 222-261212071849 was refused at 07:21 UTC on 2026-12-12: no --session and no CLAUDE_CODE_REMOTE_SESSION_ID in the job, so the
zip check's in-flight read saw "PM task call (222-261212044305)"'s claim on revert.php as another session's."""
import datetime, os, sys, tempfile, zipfile
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import checkout  # noqa: E402
import zipcheck  # noqa: E402

PATH = 'website/api/auth/email/revert.php'


def _claims(session):
    at = datetime.datetime.now(datetime.timezone.utc); iso = lambda t: t.strftime('%Y-%m-%dT%H:%M:%SZ')
    return {'claims': [{'path': PATH, 'functions': ['(top)'], 'kind': 'change', 'session': session, 'why': 'release email-revert-forced-reset-222-2.zip',
                        'since': iso(at), 'expires': iso(at + datetime.timedelta(hours=2)), 'release': 'email-revert-forced-reset-222-2.zip', 'callers': {}}], 'lapsed': []}


def _zip():
    root = tempfile.mkdtemp(); os.makedirs(os.path.join(root, 'deliveries', 'releases'))
    z = os.path.join(root, 'email-revert-forced-reset-222-3.zip')
    with zipfile.ZipFile(z, 'w') as f:
        f.writestr(PATH, '<?php\n'); f.writestr('release.json', '{"ticket": 222}')
    return root, z


def _env(**kv):
    for k in ('CLAUDE_CODE_REMOTE_SESSION_ID', 'CHECKOUT_SESSION', 'QUEUE_AS'):
        os.environ.pop(k, None)
    os.environ.update(kv)


def test_job_session_is_the_call():
    _env(QUEUE_AS='PM task call (222-261212071849)')
    assert checkout.my_session() == 'PM task call (222-261212071849)'


def test_own_ticket_earlier_claim_never_in_flight():
    _env(QUEUE_AS='PM task call (222-261212071849)')
    root, z = _zip()
    assert zipcheck.others_pending(root, z, set(), claims=_claims('PM task call (222-261212044305)'), fetch=False) == []
    assert zipcheck.others_pending(root, z, set(), claims=_claims('222-261212044305'), fetch=False) == []
    assert zipcheck.others_pending(root, z, set(), claims=_claims('PM task call (51-261212070725)'), fetch=False) != []   # another ticket's still holds it
    _env()
