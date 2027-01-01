"""#2067 r5: the verifier's own live read. A verify on a ticket naming an admin page dispatches live-read.yml itself, finds its run,
reads its artifact and records pass/fail on the ticket with the run's link. Run: python3 -m pytest tools/pm-task/test_verifier_read_2067.py"""
import io, json, os, sys, zipfile

import yaml

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, HERE)
import verifier_read as vr  # noqa: E402


KEY = 'test-key-not-a-secret'
os.environ['LIVE_READ_KEY'] = KEY   # sm-liveread-artifact: the job's LIVE_READ_KEY opens the sealed artifact


def zipped(files):
    """live-read.yml's artifact as sealed-upload makes it: the files tarred, sealed to LIVE_READ_KEY, in the artifact's zip."""
    import tarfile
    t = io.BytesIO()
    with tarfile.open(fileobj=t, mode='w:gz') as tf:
        for n, c in files.items():
            d = c if isinstance(c, bytes) else (c if isinstance(c, str) else json.dumps(c)).encode()
            ti = tarfile.TarInfo(n); ti.size = len(d); tf.addfile(ti, io.BytesIO(d))
    b = io.BytesIO()
    with zipfile.ZipFile(b, 'w') as z:
        z.writestr('live-read.tgz.enc', vr.sealed.seal(t.getvalue(), KEY))
    return b.getvalue()


def test_a_readable_or_wrongly_keyed_artifact_is_never_opened():
    plain = io.BytesIO()
    with zipfile.ZipFile(plain, 'w') as z:
        z.writestr('live-read/donewhen.json', '{}')
    for blob, key in ((plain.getvalue(), KEY), (zipped({'live-read/x.txt': 'x'}), 'wrong'), (zipped({'live-read/x.txt': 'x'}), '')):
        try:
            vr.sealed.unseal(blob, key)
        except vr.sealed.SealError:
            continue
        raise AssertionError('opened without the right key')
    assert vr.sealed.unseal(zipped({'live-read/x.txt': 'hi'}), KEY) == {'x.txt': b'hi'}


def test_the_real_gh_deletes_the_artifact_once_read():
    calls = []
    g = vr.GH()
    g.api = lambda *a, raw=False: (calls.append(a), {'artifacts': [{'id': 7, 'name': 'live-read'}]} if 'runs/5/artifacts' in a[0] else b'Z')[1]
    assert g.artifact(5) == b'Z'
    assert ('-X', 'DELETE', 'repos/%s/actions/artifacts/7' % vr.REPO) in calls


class FakeGH:
    """live-read.yml as GitHub would run it: each dispatch makes a run named for its read and call, completed on the second look."""

    def __init__(self, artifacts, conclusion='success'):
        self.artifacts, self.conclusion, self.sent, self.runs_ = artifacts, conclusion, [], []

    def dispatch(self, inputs):
        self.sent.append(dict(inputs))
        rid = 900 + len(self.sent)
        self.runs_.append({'id': rid, 'display_title': vr.title(inputs['read'], inputs['call']), 'status': 'queued', 'read': inputs['read'],
                           'html_url': 'https://github.com/degraffics/traversence/actions/runs/%d' % rid, 'conclusion': None})
        # an unrelated run by hand, same time: never taken for ours
        self.runs_.append({'id': 1, 'display_title': 'Live read verify ', 'status': 'completed', 'conclusion': 'success'})

    def runs(self, since):
        return list(reversed(self.runs_))

    def run(self, rid):
        r = next(x for x in self.runs_ if x['id'] == rid)
        r.update(status='completed', conclusion=self.conclusion)
        return r

    def artifact(self, rid):
        r = next(x for x in self.runs_ if x['id'] == rid)
        a = self.artifacts.get(r['read'])
        return zipped(a) if a is not None else None


DW = {'done_when': 'Live; /admin/config/control shows "Report" and the Report lists "Needs attention"',
      'pages': [{'page': '/admin/config/control', 'who': 'executive', 'sizes': [1280, 390], 'shows': [{'words': 'Report'}], 'what': 'x'}]}


def donewhen(found=True, read=True):
    return {'done_when': DW['done_when'], 'unread': [] if read else ['/admin/config/control at 390 (timeout)'],
            'pages': [{'page': '/admin/config/control', 'who': 'executive', 'width': w, 'read': read or w == 1280,
                       'shows': [{'words': 'Report', 'found': found}]} for w in (1280, 390)]}


def go(tmp_path, gh):
    return vr.run_all(gh, '', DW, 2090, '2090-261217183000', str(tmp_path), wait=60, sleep=lambda s: None)


def test_reads_from_the_done_when():
    assert [r for r, _ in vr.reads('', DW)] == ['verify', 'report']
    assert [r for r, _ in vr.reads('', {'done_when': 'the late count falls (expected times on every open ticket)', 'pages': []})] == ['expected']
    assert vr.reads('', {'done_when': 'tests pass', 'pages': []}) == []


def test_admin_page_dispatches_reads_and_passes(tmp_path):
    gh = FakeGH({'verify': {'live-read/donewhen.json': donewhen(), 'live-read/dw-config-control-1280.txt': 'Report'},
                 'report': {'live-read/report.txt': 'Objectives\nDone\nIn progress\nNeeds attention\nNumbers\n'}})
    res = go(tmp_path, gh)
    sent = gh.sent[0]
    assert sent['read'] == 'verify' and sent['call'] == '2090-261217183000' and sent['order_id'] == '2090'
    assert json.loads(sent['dw'])['pages'][0]['page'] == '/admin/config/control'
    assert [r['status'] for r in res] == ['pass', 'pass']
    assert res[0]['url'].endswith('/actions/runs/901') and res[1]['url'].endswith('/actions/runs/902')
    assert (tmp_path / 'verifier' / 'verify' / 'donewhen.json').exists() and (tmp_path / 'verifier' / 'report' / 'report.txt').exists()
    v = json.load(open(tmp_path / 'verifier.json'))
    assert v['result'] == 'pass' and v['reads'][0]['url'].endswith('/901')
    line = vr.note(2090, '2090-261217183000', res)
    assert line.startswith(vr.PREFIX + 'pass') and 'actions/runs/901' in line and 'actions/runs/902' in line
    assert not line.lstrip().lower().startswith('verify')   # never a verdict DecidingPm::verifyVerdict would read


def test_missing_words_fail_and_unread_page(tmp_path):
    res = go(tmp_path, FakeGH({'verify': {'live-read/donewhen.json': donewhen(found=False)}, 'report': {'live-read/report.txt': 'x'}}))
    assert res[0]['status'] == 'fail' and '"Report" not on /admin/config/control' in res[0]['line']
    assert vr.note(2090, 'c', res).startswith(vr.PREFIX + 'fail')
    res = go(tmp_path, FakeGH({'verify': {'live-read/donewhen.json': donewhen(read=False)}, 'report': {'live-read/report.txt': 'x'}}))
    assert res[0]['status'] == 'unread' and vr.overall(res) == 'unread'


def test_no_artifact_or_failed_run_is_unread_never_pass(tmp_path):
    res = go(tmp_path, FakeGH({'verify': None, 'report': None}))
    assert [r['status'] for r in res] == ['unread', 'unread']
    res = go(tmp_path, FakeGH({'verify': {'live-read/donewhen.json': donewhen()}, 'report': {'live-read/report.txt': 'x'}}, conclusion='failure'))
    assert vr.overall(res) == 'unread'


def test_dispatch_refused_is_unread(tmp_path):
    class Refused(FakeGH):
        def dispatch(self, inputs):
            raise RuntimeError('HTTP 403')
    res = go(tmp_path, Refused({}))
    assert res[0]['status'] == 'unread' and '403' in res[0]['line']


def test_workflows_wired():
    t = yaml.safe_load(open(os.path.join(DOCS, '.github/workflows/pm-task.yml')))
    # sm-agent-job-split release 2: the verifier's own read runs in prep (our code, it dispatches and records) before the agent's task job
    job = t['jobs']['prep']
    assert job['permissions']['actions'] == 'write'
    step = next(s for s in job['steps'] if s.get('id') == 'vread')
    assert 'verifier_read.py run' in step['run'] and '--record' in step['run'] and step['env']['GH_TOKEN'] == '${{ github.token }}'
    assert "kind == 'verify'" in job['if']
    task = t['jobs']['task']
    assert 'prep' in task['needs'] and task['permissions'] == {'contents': 'read'}
    names = [s.get('id') for s in task['steps']]
    assert names.index('read') < names.index('claude')
    lr = yaml.safe_load(open(os.path.join(DOCS, '.github/workflows/live-read.yml')))
    assert lr['run-name'] == 'Live read ${{ inputs.read }} ${{ inputs.call }}'
    ins = lr[True]['workflow_dispatch']['inputs']   # yaml reads the key `on` as True
    assert {'call', 'dw', 'pages', 'order_id'} <= set(ins) and len(ins) <= 10
    assert 'inputs.call' in lr['concurrency']['group']
