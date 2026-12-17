#!/usr/bin/env python3
"""#752: the per-run lock for the deciding PM's parallel delivery runs (Jason, 2026-12-17, #2035 move 16154).

    python3 tools/pm-run/lock.py take <do-groups output> --groups groups --plans plans --want 1 --run <run id> [--as <who>]
    python3 tools/pm-run/lock.py free --run <run id>
    python3 tools/pm-run/lock.py list

The site asks up to N delivery runs at once (DecidingPm::slots, N=3 to start). Each run's read finds the ready groups in the
queue's order (triage.py do-groups, several candidates), then takes the first `--want` of them no other live run holds: a ticket
or a scope file (its in_scope's site paths) another live run's lock names is skipped, and the next candidate goes. The locks live
in releases/pm-locks.json on main, written by compare-and-swap (main's copy read, the lock added, one commit pushed; a lost push
reads main again), so two runs racing for one ticket can't both win: git's push takes one, the other reads that lock and skips.
A lock ends with its run (`free` in pm-run.yml's end job), or by itself when its run ended on GitHub or after RUN_MAX_MINUTES.
Two live locks found sharing a ticket or a file (which the swap makes impossible) is a write collision: recorded on #2035 as
"PM collision (#752): …", and the site drops N to 1 by itself (DecidingPm::fallBack).
"""
import argparse, datetime, json, os, re, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
REL = 'releases/pm-locks.json'
RUN_MAX_MINUTES = 200          # DecidingPm::RUN_MAX_MINUTES: no run lives longer
COLLISION = 'PM collision (#752): '   # DecidingPm::COLLISION
SCOPE_PATH = re.compile(r'(?<![\w/.-])(?:sync-app|sync-storage|sync-trvgo|app|website|trvgo|workers|tools|\.github)/[\w./-]+\.[a-z]{2,4}\b')
SHARED = {'app/ui/faq.md'}    # add-only (checkout.SHARED): never a lock's file


def now():
    return datetime.datetime.now(datetime.timezone.utc)


def iso(t):
    return t.strftime('%Y-%m-%dT%H:%M:%SZ')


def parse(s):
    try:
        return datetime.datetime.strptime(s, '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=datetime.timezone.utc)
    except Exception:
        return None


def site_path(p):
    p = str(p or '').strip().lstrip('/')
    for a, b in (('sync-app/', 'app/'), ('sync-storage/', 'website/'), ('sync-trvgo/', 'trvgo/')):
        if p.startswith(a):
            return b + p[len(a):]
    return p


def files_of(t):
    """Pure: a ticket's scope files as the site's paths (the add-only FAQ left out)."""
    return sorted({site_path(p) for p in SCOPE_PATH.findall(str(t.get('in_scope') or ''))} - SHARED)


def norm(d):
    d = d if isinstance(d, dict) else {}
    d.setdefault('locks', [])
    d.setdefault('freed', [])
    return d


def live(lock, at=None, run_state=None):
    """(live, why) for a lock: not live once its run ended on GitHub or after RUN_MAX_MINUTES; unreadable counts as live."""
    t = parse(str(lock.get('at') or ''))
    if t is None or (at or now()) - t > datetime.timedelta(minutes=RUN_MAX_MINUTES):
        return False, 'older than %d minutes' % RUN_MAX_MINUTES
    st = (run_state or gh_run_state)(str(lock.get('run')))
    if st == 'completed':
        return False, 'its run ended'
    return True, 'pm-run %s is %s' % (lock.get('run'), (st or 'not readable now').replace('_', ' '))


def gh_run_state(run_id):
    try:
        repo = os.environ.get('GITHUB_REPOSITORY') or 'degraffics/traversence'
        r = subprocess.run(['gh', 'api', 'repos/%s/actions/runs/%s' % (repo, run_id), '--jq', '.status'], capture_output=True, text=True, timeout=30)
        return (r.stdout.strip() or None) if r.returncode == 0 else None
    except Exception:
        return None


def overlap(a, b):
    """Pure: what two locks (or a group and a lock) share: tickets and files, '' when nothing."""
    ts = sorted(set(int(x) for x in a.get('tickets') or []) & set(int(x) for x in b.get('tickets') or []))
    fs = sorted(set(a.get('files') or []) & set(b.get('files') or []))
    return ', '.join(['#%d' % t for t in ts] + fs)


def group_lock(g, run, kind, at=None):
    ts = g.get('tickets') or []
    return {'run': str(run), 'kind': kind, 'group': str(g.get('group') or ''), 'tickets': sorted(int(t['id']) for t in ts),
            'files': sorted({f for t in ts for f in files_of(t)}), 'at': iso(at or now())}


def choose(d, run, cands, want, at=None, run_state=None):
    """Pure but for run_state: on main's locks d, drop the locks no longer live (kept in 'freed'), then take for run the first `want`
    candidates of each kind (deliver, plan) that share no ticket or file with another run's live lock, nor with one taken here.
    cands: [(kind, name, group)] in the queue's order. Returns (taken names, skipped {name: why})."""
    at = at or now(); keep = []
    for l in d['locks']:
        if str(l.get('run')) == str(run):
            continue                       # a run's lock is its own: taken again whole
        ok, why = live(l, at, run_state)
        if ok:
            keep.append(l)
        else:
            d['freed'] = (d['freed'] + [dict(l, freed=iso(at), freed_why=why)])[-50:]
    mine, taken, skipped, n = [], [], {}, {}
    for kind, name, g in cands:
        if n.get(kind, 0) >= want:
            continue
        l = group_lock(g, run, kind, at)
        if not l['tickets']:
            continue
        hit = next(((o, overlap(l, o)) for o in keep + mine if overlap(l, o)), None)
        if hit:
            o, what = hit
            skipped[name] = '%s held by pm-run %s (%s)' % (what, o.get('run'), o.get('group') or o.get('kind'))
            continue
        mine.append(l); taken.append(name); n[kind] = n.get(kind, 0) + 1
    d['locks'] = keep + mine
    return taken, skipped


def collisions(d):
    """Pure: pairs of live locks of different runs that share a ticket or a file (never, while every write is a swap)."""
    out, ls = [], d.get('locks') or []
    for i, a in enumerate(ls):
        for b in ls[i + 1:]:
            if str(a.get('run')) != str(b.get('run')) and overlap(a, b):
                out.append('pm-run %s and pm-run %s share %s' % (a.get('run'), b.get('run'), overlap(a, b)))
    return out


# ---------------------------------------------------------------- main's copy, by compare-and-swap

def git(*args, docs=DOCS, inp=None, env=None):
    r = subprocess.run(['git', '-C', docs] + list(args), input=inp, capture_output=True, text=True, env=env)
    return r.returncode, r.stdout.strip(), r.stderr.strip()


def swap(apply, msg, docs=DOCS, tries=8):
    """apply(d) -> result on main's pm-locks.json, one commit pushed to main; a lost push reads main again (first come, first served).
    The working tree is never touched. Returns (result, the lock file as it landed)."""
    for n in range(tries):
        rc, _, err = git('fetch', '-q', 'origin', 'main', docs=docs)
        if rc != 0:
            raise SystemExit('Couldn\'t fetch main: ' + err)
        rc, out, _ = git('show', 'origin/main:' + REL, docs=docs)
        try:
            d = norm(json.loads(out) if rc == 0 and out else None)
        except ValueError:
            d = norm(None)
        res = apply(d)
        body = json.dumps(d, indent=1) + '\n'
        _, blob, _ = git('hash-object', '-w', '--stdin', docs=docs, inp=body)
        idx = tempfile.mktemp(prefix='pm-locks-index-')
        env = dict(os.environ, GIT_INDEX_FILE=idx)
        try:
            git('read-tree', 'origin/main', docs=docs, env=env)
            git('update-index', '--add', '--cacheinfo', '100644,%s,%s' % (blob, REL), docs=docs, env=env)
            _, tree, _ = git('write-tree', docs=docs, env=env)
        finally:
            if os.path.exists(idx):
                os.remove(idx)
        _, base, _ = git('rev-parse', 'origin/main', docs=docs)
        _, ctree, _ = git('rev-parse', 'origin/main^{tree}', docs=docs)
        if tree == ctree:
            return res, d
        _, c, err = git('commit-tree', tree, '-p', base, '-m', msg, docs=docs)
        if not c:
            raise SystemExit('Couldn\'t write the lock commit: ' + err)
        rc, _, err = git('push', '-q', 'origin', c + ':refs/heads/main', docs=docs)
        if rc == 0:
            return res, d
        if 'rejected' not in err and 'non-fast-forward' not in err and 'fetch first' not in err and 'failed to update ref' not in err:
            raise SystemExit('Couldn\'t push the lock to main: ' + err)
        time.sleep(0.5 + n * 1.5)
    raise SystemExit('Main kept moving: the lock didn\'t land after %d tries.' % tries)


# ---------------------------------------------------------------- commands

def read_outputs(path):
    out = {}
    for line in open(path, encoding='utf-8'):
        if '=' in line:
            k, v = line.rstrip('\n').split('=', 1)
            out[k] = v
    return out


def cands_of(groups_dir, plans_dir):
    out = []
    for kind, d, pre in (('deliver', groups_dir, 'g'), ('plan', plans_dir, 'p')):
        if not d or not os.path.isdir(d):
            continue
        for f in sorted(os.listdir(d)):
            if re.fullmatch(pre + r'\d{3}\.json', f):
                out.append((kind, os.path.join(d, f), json.load(open(os.path.join(d, f)))))
    return out


NEXT_MAX = 2   # #2067 r6 (move 17277): the plan candidates after the run's own, in the queue's order, handed to its plan job


def spare_next(cands, taken, skipped, most=NEXT_MAX):
    """#2067 r6 (move 17277; pm-run 50109067020 dropped #2090, taken since the read, and the expedited #2109 waited): the plan job drops a
    ticket taken since the read, and with no ticket left the run's plan slot went unused. Each plan file the run took now carries the next
    plan candidates no other run's lock holds (`next`, up to NEXT_MAX, in the queue's order); the job takes the first whose tickets
    nobody took since (triage.py plan-take). Writes the files; returns how many it handed on."""
    plans = [(n, g) for k, n, g in cands if k == 'plan']
    spare = [g for n, g in plans if n not in taken and n not in skipped][:most]
    mine = [n for n, g in plans if n in taken]
    for n in mine:
        g = json.load(open(n)); g['next'] = spare
        json.dump(g, open(n, 'w'), ensure_ascii=False, indent=1)
    return len(spare) if mine else 0


def renumber(d, pre, keep):
    """The kept group files renamed g000, g001… in order, the others removed; returns the matrix's names."""
    if not d or not os.path.isdir(d):
        return []
    names = sorted(f for f in os.listdir(d) if re.fullmatch(pre + r'\d{3}\.json', f))
    kept = [os.path.join(d, f) for f in names if os.path.join(d, f) in keep]
    data = [json.load(open(p)) for p in kept]
    for f in names:
        os.remove(os.path.join(d, f))
    for n, g in enumerate(data):
        json.dump(g, open(os.path.join(d, '%s%03d.json' % (pre, n)), 'w'), ensure_ascii=False, indent=1)
    return ['%03d' % n for n in range(len(data))]


def record(note, who):
    try:
        subprocess.run([sys.executable, os.path.join(DOCS, 'tools', 'page-audit', 'queue.py'), 'record', '2035', 'decision', '--note', note]
                       + (['--as', who] if who else []), check=False, timeout=120)
    except Exception as e:
        print('::warning::not recorded on #2035: %s' % e, file=sys.stderr)


def take(a, docs=DOCS, run_state=None):
    outs = read_outputs(a.outputs) if a.outputs else {}
    cands = cands_of(a.groups, a.plans)
    holder = {}

    def apply(d):
        taken, skipped = choose(d, a.run, cands, a.want, run_state=run_state)
        holder['bad'] = collisions(d)
        return taken, skipped
    if cands:
        (taken, skipped), d = swap(apply, 'PM lock (#752): pm-run %s takes its groups' % a.run, docs=docs)
    else:
        taken, skipped, d = [], {}, {'locks': []}
    spare_next(cands, taken, skipped)
    gm = renumber(a.groups, 'g', set(taken))
    pm = renumber(a.plans, 'p', set(taken))
    for k, v in outs.items():
        if k not in ('matrix', 'n', 'pmatrix', 'pn'):
            print('%s=%s' % (k, v))
    print('matrix=' + json.dumps(gm)); print('n=%d' % len(gm))
    print('pmatrix=' + json.dumps(pm)); print('pn=%d' % len(pm))
    ids = sorted({t for l in d['locks'] if str(l.get('run')) == str(a.run) for t in l['tickets']})
    print('locked=' + ' '.join(str(i) for i in ids))
    held = sorted(set(skipped.values()))
    print('lock_skipped=%d' % len(skipped) + (': ' + '; '.join(held)[:400] if held else ''))
    if holder.get('bad'):
        record(COLLISION + 'pm-run %s found two live locks sharing work: %s. The site drops the parallel runs to 1 by itself '
               '(DecidingPm::fallBack); the locks: %s on main.' % (a.run, '; '.join(holder['bad'])[:400], REL), a.who)
    return 0


def free(a, docs=DOCS):
    def apply(d):
        mine = [l for l in d['locks'] if str(l.get('run')) == str(a.run)]
        d['locks'] = [l for l in d['locks'] if str(l.get('run')) != str(a.run)]
        d['freed'] = (d['freed'] + [dict(l, freed=iso(now()), freed_why='its run ended') for l in mine])[-50:]
        return len(mine)
    n, _ = swap(apply, 'PM lock (#752): pm-run %s ended, its locks freed' % a.run, docs=docs)
    print('freed=%d' % n)
    return 0


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('cmd', choices=['take', 'free', 'list'])
    ap.add_argument('outputs', nargs='?', default='')
    ap.add_argument('--groups', default='groups')
    ap.add_argument('--plans', default='plans')
    ap.add_argument('--want', type=int, default=1)
    ap.add_argument('--run', default=os.environ.get('GITHUB_RUN_ID', ''))
    ap.add_argument('--as', dest='who', default=os.environ.get('QUEUE_AS', ''))
    a = ap.parse_args(argv)
    if a.cmd == 'list':
        git('fetch', '-q', 'origin', 'main')
        rc, out, _ = git('show', 'origin/main:' + REL)
        print(json.dumps(norm(json.loads(out) if rc == 0 and out else None)['locks'], indent=1))
        return 0
    if not re.fullmatch(r'\d{1,20}', str(a.run)):
        raise SystemExit('Name the run (--run <GitHub run id>).')
    return take(a) if a.cmd == 'take' else free(a)


if __name__ == '__main__':
    sys.exit(main())
