#!/usr/bin/env python3
"""#752: the per-run lock of the PM's parallel delivery runs (tools/pm-run/lock.py), on real git repos: a bare "origin" and one clone
per run, racing for main as pm-run.yml's read jobs do.  python3 -m pytest tools/pm-run/test_lock_752.py -q"""
import json, os, subprocess, sys, tempfile, threading, datetime
import pytest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import lock  # noqa: E402

RUNNING = lambda r: 'in_progress'


def sh(*a, cwd=None):
    subprocess.run(list(a), cwd=cwd, check=True, capture_output=True, text=True)


@pytest.fixture
def origin(tmp_path):
    o = tmp_path / 'origin.git'; sh('git', 'init', '-q', '--bare', '-b', 'main', str(o))
    seed = tmp_path / 'seed'; sh('git', 'clone', '-q', str(o), str(seed))
    for k, v in (('user.name', 't'), ('user.email', 't@t')):
        sh('git', 'config', k, v, cwd=seed)
    os.makedirs(seed / 'releases'); (seed / 'releases' / 'x.txt').write_text('x')
    sh('git', 'add', '.', cwd=seed); sh('git', 'commit', '-q', '-m', 'seed', cwd=seed); sh('git', 'push', '-q', 'origin', 'main', cwd=seed)
    return tmp_path, o


def clone(tmp, o, name):
    c = tmp / name; sh('git', 'clone', '-q', str(o), str(c))
    for k, v in (('user.name', 't'), ('user.email', 't@t')):
        sh('git', 'config', k, v, cwd=c)
    return str(c)


def groups(tmp, name, gs, pre='g'):
    d = tmp / name; os.makedirs(d, exist_ok=True)
    for n, g in enumerate(gs):
        json.dump(g, open(d / ('%s%03d.json' % (pre, n)), 'w'))
    return str(d)


def G(name, *tickets):
    return {'group': name, 'tickets': [{'id': i, 'in_scope': s} for i, s in tickets]}


def args(run, gdir, pdir='', want=1):
    class A:
        pass
    a = A(); a.outputs = ''; a.groups = gdir; a.plans = pdir; a.want = want; a.run = str(run); a.who = 'test'
    return a


def main_locks(o, tmp):
    c = clone(tmp, o, 'reader-%s' % datetime.datetime.now().strftime('%f'))
    p = os.path.join(c, lock.REL)
    return json.load(open(p))['locks'] if os.path.exists(p) else []


def test_pure_choose_skips_overlap_and_takes_next():
    d = lock.norm({'locks': [{'run': '1', 'kind': 'deliver', 'tickets': [10], 'files': ['app/lib/A.php'], 'at': lock.iso(lock.now())}]})
    c = [('deliver', 'g0', G('a', (10, 'app/lib/X.php'))), ('deliver', 'g1', G('b', (11, 'sync-app/lib/A.php'))),
         ('deliver', 'g2', G('c', (12, 'app/lib/C.php'))), ('deliver', 'g3', G('d', (13, 'app/lib/D.php')))]
    taken, skipped = lock.choose(d, '2', c, 1, run_state=RUNNING)
    assert taken == ['g2'], 'the first free group, after a shared ticket and a shared file (mirror path as the site path)'
    assert '#10' in skipped['g0'] and 'app/lib/A.php' in skipped['g1']
    assert lock.collisions(d) == []


def test_pure_ended_or_old_locks_free():
    old = lock.iso(lock.now() - datetime.timedelta(minutes=lock.RUN_MAX_MINUTES + 1))
    d = lock.norm({'locks': [{'run': '1', 'tickets': [10], 'files': [], 'at': old},
                             {'run': '3', 'tickets': [11], 'files': [], 'at': lock.iso(lock.now())}]})
    taken, _ = lock.choose(d, '2', [('deliver', 'g0', G('a', (10, ''))), ('deliver', 'g1', G('b', (11, '')))], 2,
                           run_state=lambda r: 'completed' if r == '3' else 'in_progress')
    assert taken == ['g0', 'g1'] and [l['run'] for l in d['locks']] == ['2', '2'] and len(d['freed']) == 2


def test_faq_is_never_a_lock_file():
    assert lock.files_of({'in_scope': 'app/ui/faq.md and app/lib/A.php'}) == ['app/lib/A.php']


def test_two_runs_racing_never_share_a_ticket(origin):
    tmp, o = origin
    same = [G('a', (10, 'app/lib/A.php')), G('b', (11, 'app/lib/B.php')), G('c', (12, 'app/lib/C.php'))]
    runs = ['901', '902', '903']
    dirs = {r: groups(tmp, 'groups-' + r, same) for r in runs}
    clones = {r: clone(tmp, o, 'c' + r) for r in runs}
    errs = []

    def go(r):
        try:
            lock.take(args(r, dirs[r]), docs=clones[r], run_state=RUNNING)
        except BaseException as e:   # noqa
            errs.append(e)
    ts = [threading.Thread(target=go, args=(r,)) for r in runs]
    [t.start() for t in ts]; [t.join() for t in ts]
    assert not errs, errs
    got = {r: [json.load(open(os.path.join(dirs[r], f)))['tickets'][0]['id'] for f in sorted(os.listdir(dirs[r]))] for r in runs}
    allt = [i for v in got.values() for i in v]
    assert sorted(allt) == [10, 11, 12] and len(set(allt)) == 3, 'three runs, three different tickets: %s' % got
    ls = main_locks(o, tmp)
    assert sorted(t for l in ls for t in l['tickets']) == [10, 11, 12] and lock.collisions({'locks': ls}) == []


def test_overlap_skipped_and_a_fourth_run_finds_nothing(origin):
    tmp, o = origin
    lock.take(args('801', groups(tmp, 'g801', [G('a', (20, 'app/lib/Shared.php'))])), docs=clone(tmp, o, 'c801'), run_state=RUNNING)
    d2 = groups(tmp, 'g802', [G('b', (21, 'sync-app/lib/Shared.php and app/lib/Q.php'))])
    lock.take(args('802', d2), docs=clone(tmp, o, 'c802'), run_state=RUNNING)
    assert os.listdir(d2) == [], 'a different ticket on the same file waits: overlap skipped'
    lock.free(args('801', ''), docs=clone(tmp, o, 'c801b'))
    d3 = groups(tmp, 'g803', [G('b', (21, 'sync-app/lib/Shared.php'))])
    lock.take(args('803', d3), docs=clone(tmp, o, 'c803'), run_state=RUNNING)
    assert os.listdir(d3) == ['g000.json'], 'its lock freed with its run: the file is free again'


def test_plans_lock_too_and_outputs(origin, capsys):
    tmp, o = origin
    gd = groups(tmp, 'gg', [G('a', (30, 'app/lib/A.php')), G('b', (31, 'app/lib/B.php'))])
    pd = groups(tmp, 'pp', [G('p', (40, '')), G('q', (30, ''))], pre='p')
    out = tmp / 'dg.txt'; out.write_text('matrix=["000","001"]\nn=2\npmatrix=["000","001"]\npn=2\nacts=0\nskipped=1 held\n')
    a = args('701', gd, pd); a.outputs = str(out)
    lock.take(a, docs=clone(tmp, o, 'c701'), run_state=RUNNING)
    o_ = dict(l.split('=', 1) for l in capsys.readouterr().out.strip().splitlines())
    assert o_['n'] == '1' and o_['pn'] == '1' and o_['acts'] == '0' and o_['skipped'] == '1 held' and o_['locked'] == '30 40'
    # the second run: #30 is held by 701 (deliver and the plan of #30 both), so it takes #31 and nothing to plan but #40's (held)
    gd2 = groups(tmp, 'gg2', [G('a', (30, 'app/lib/A.php')), G('b', (31, 'app/lib/B.php'))])
    pd2 = groups(tmp, 'pp2', [G('p', (40, ''))], pre='p')
    lock.take(args('702', gd2, pd2), docs=clone(tmp, o, 'c702'), run_state=RUNNING)
    assert [json.load(open(os.path.join(gd2, f)))['tickets'][0]['id'] for f in os.listdir(gd2)] == [31] and os.listdir(pd2) == []
