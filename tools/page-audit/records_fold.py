#!/usr/bin/env python3
"""Folds the sessions' record requests from the `records` branch into main (sm-records-off-main, move 2666; design:
handoffs/sm-records-off-main.md, option C). Run by .github/workflows/records-fold.yml as github-actions, with main's code.

    python3 tools/page-audit/records_fold.py [--docs <repo>] [--no-push] [--out <file>]
    python3 tools/page-audit/records_fold.py --from-dir <folder> --allow <tool:command,...> [--docs <repo>] [--no-push] [--out <file>]

--from-dir (sm-agent-job-split, move 3493; the CTO's Go 3609) is an agent job's pusher: the requests its agent job wrote with
TV_RECORDS_OUT (records.py's 'out' way), in their seq order, each checked against records.SCHEMA and the job's own --allow list,
rerun the same way with main's code and no token, and landed under the same records.LANDS limit, one commit per move. Who a record
names (QUEUE_AS, AS, GITHUB_WORKFLOW, GITHUB_RUN_ID) is the pusher's own job environment, never the request's. The records branch's
marker is not touched; each request's Records-Request trailer on main makes it safe twice. A refused request is a decision move on
its ticket, as in a fold.

The requests are the files records/<session>/<id>.json added on `records` since the marker's `last`, taken in the
branch's commit order. Each is rerun with main's code against the fold's own ref (records.py's 'fold' way): the same
tool (support_move.py, queue.py or checkout.py only), its arguments as a list (never a shell), a clean environment, the
session's moment (TV_RECORD_AT), and no token. Each move is one commit with its `Records-Request` trailer, so n is
taken on main and release_send's per-move history holds. The marker, releases/records-folded.json, rides in the
request's last commit, or in a commit of its own when the request changed nothing. It holds `last` (the branch commit
reached) and the newest entries {id, session, at, tool, results, refused}. Folding twice changes nothing: an id in the
marker, or one whose trailer is already on main, is skipped. A request refused here is also recorded on its ticket (the
--key or --ticket it names, else sm-records-off-main) as a decision move. The push to main retries, as every writer
does, and the batch is rebuilt on the new main each time. Prints `landed <n>` (0: nothing to push). It prints no record's
words, because the repository is public.
"""
import argparse, json, os, re, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, HERE)
import records  # noqa: E402

HEAD = 'refs/fold/head'
MAX_ARGS = 200
MAX_ARG = 20000


def git(docs, *a, inp=None, env=None):
    return records.git(docs, *a, inp=inp, env=env)


def requests_after(docs, last):
    """[(branch commit, request)] added after `last`, oldest first. A file edited or removed later is never read again (append-only)."""
    rc, _, _ = git(docs, 'rev-parse', '-q', '--verify', records.TRACK + '^{commit}')
    if rc != 0:
        return []
    if last:
        rc, _, _ = git(docs, 'merge-base', '--is-ancestor', last, records.TRACK)
        if rc != 0:
            raise SystemExit('refused: the marker\'s last (%s) is not on the records branch: it was rewritten. Nothing folded; the session manager '
                             'looks (records_fold.py).' % last[:12])
    _, revs, _ = git(docs, 'rev-list', '--reverse', (last + '..' + records.TRACK) if last else records.TRACK)
    got = []
    for rev in revs.split():
        _, names, _ = git(docs, 'diff-tree', '--root', '--no-commit-id', '--name-only', '-r', '--diff-filter=A', rev)
        for name in names.splitlines():
            if not re.match(r'^records/[A-Za-z0-9_.-]+/[0-9TZ]+-[0-9a-f]+\.json$', name):
                continue
            rc, body, _ = git(docs, 'show', '%s:%s' % (rev, name))
            try:
                req = json.loads(body)
            except ValueError:
                req = {'id': os.path.basename(name)[:-5], 'bad': 'not JSON'}
            got.append((rev, req))
    return got


def problem(req):
    """'' when the request can be folded; else why not."""
    if req.get('bad'):
        return req['bad']
    if not re.match(r'^[0-9]{8}T[0-9]{6}Z-[0-9a-f]+$', str(req.get('id', ''))):
        return 'no request id'
    argv = req.get('argv')
    if not isinstance(argv, list) or len(argv) > MAX_ARGS or not all(isinstance(a, str) and len(a) <= MAX_ARG for a in argv):
        return 'its arguments are not a list of words'
    bad = records.schema_problem(req.get('tool'), argv)   # the CTO's condition (1), move 3229: whitelisted, schema-checked
    if bad:
        return bad
    if not isinstance(req.get('env') or {}, dict):
        return 'its environment is not a list of names'
    if uses_mirror(req) and not os.path.isdir(os.environ.get('FOLD_MIRROR') or '/nonexistent'):
        return 'it reads the live mirror (--mirror) and the fold has no copy of it'
    if not re.match(r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$', str(req.get('at', ''))):
        return 'no moment (at)'
    return ''


def uses_mirror(req):
    return any(a == records.MIRROR_FLAG or a.startswith(records.MIRROR_FLAG + '=') for a in (req.get('argv') or []))


def argv_here(argv):
    """The request's words, with --mirror pointed at the fold's own checkout of the live mirror."""
    out, i = [], 0
    while i < len(argv):
        a = argv[i]
        if a == records.MIRROR_FLAG:
            out += [a, os.environ['FOLD_MIRROR']]; i += 2; continue
        if a.startswith(records.MIRROR_FLAG + '='):
            out.append(records.MIRROR_FLAG + '=' + os.environ['FOLD_MIRROR']); i += 1; continue
        out.append(a); i += 1
    return out


def needs_mirror(docs):
    """records-fold.yml: whether a pending request reads the live mirror (then it checks one out)."""
    git(docs, 'fetch', '-q', 'origin', 'main')
    git(docs, 'fetch', '-q', 'origin', '+refs/heads/%s:%s' % (records.BRANCH, records.TRACK))
    m = records.marker(docs)
    done = set(e.get('id') for e in m['folded'])
    return any(uses_mirror(r) for _, r in requests_after(docs, m['last']) if r.get('id') not in done)


# --from-dir: the run's own names, from the pusher's job environment (the agent job's is the same run's), never from a request
RUN_ENV = ('QUEUE_AS', 'AS', 'PM_AS', 'GITHUB_WORKFLOW', 'GITHUB_RUN_ID', 'GITHUB_SERVER_URL', 'GITHUB_REPOSITORY', 'GITHUB_ACTIONS')
_from_dir = {'on': False}


def run_one(docs, req):
    """(results, refused): the request's command rerun with main's code on HEAD."""
    out = tempfile.mktemp(prefix='fold-out-')
    env = {'PATH': os.environ.get('PATH', '/usr/bin:/bin'), 'HOME': os.environ.get('HOME', '/tmp'), 'LANG': 'C.UTF-8',
           'TV_FOLD_HEAD': HEAD, 'TV_FOLD_REQUEST': req['id'], 'TV_FOLD_OUT': out, 'TV_RECORD_AT': req['at'],
           'GIT_TERMINAL_PROMPT': '0'}
    if _from_dir['on']:
        for k in RUN_ENV:
            if os.environ.get(k):
                env[k] = os.environ[k][:200]
    else:
        for k, v in (req.get('env') or {}).items():
            if k in records.ENV_KEEP and isinstance(v, str):
                env[k] = v[:200]
    try:
        r = subprocess.run([sys.executable, os.path.join(docs, req['tool'])] + argv_here(req['argv']), cwd=docs, env=env,
                           capture_output=True, text=True, timeout=300)
        rc, err = r.returncode, (r.stderr or '').strip()
    except subprocess.TimeoutExpired:
        rc, err = 124, 'the command ran past 300 s'
    results, commits = [], []
    if os.path.exists(out):
        for line in open(out):
            try:
                e = json.loads(line)
            except ValueError:
                continue
            results.append(e.get('res'))
            if e.get('commit'):
                commits.append(e['commit'])
        os.remove(out)
    why = ''
    if rc != 0:
        why = (err.splitlines() or ['exit %d' % rc])[-1][:300]
    return results, commits, why


def ticket_of(req):
    a = req.get('argv') if isinstance(req.get('argv'), list) else []
    for flag in ('--key', '--ticket'):
        if flag in a and a.index(flag) + 1 < len(a) and re.fullmatch(r'[A-Za-z0-9_.#-]{1,80}', str(a[a.index(flag) + 1])):
            return flag, a[a.index(flag) + 1]
    return '--key', 'sm-records-off-main'


def record_refusal(docs, req, why):
    """The refusal as a decision move on the request's ticket, folded like any move (its own commit on HEAD)."""
    flag, val = ticket_of(req)
    note = ('Records fold: request %s from %s (%s, at %s) was refused when folded into main, so it did not land: %s. Run the command '
            'again if it still applies.' % (req.get('id'), req.get('session'), req.get('tool'), req.get('at'), why))
    fake = dict(req, id=req.get('id', 'x'), tool='tools/page-audit/support_move.py', env={},
                argv=['record', 'decision', flag, str(val), '--role', 'Records fold', '--session', 'records-fold', '--note', note])
    if not re.match(r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$', str(fake.get('at', ''))):
        fake['at'] = records.now().strftime('%Y-%m-%dT%H:%M:%SZ')
    _, commits, _ = run_one(docs, fake)
    return commits


def put_marker(docs, m, amend):
    """HEAD's last commit amended to carry the marker when it is this request's; else a commit of the marker alone."""
    body = json.dumps(m, indent=1, ensure_ascii=False) + '\n'
    _, head, _ = git(docs, 'rev-parse', HEAD)
    if amend:
        _, parent, _ = git(docs, 'rev-parse', head + '^')
        _, msg, _ = git(docs, 'log', '-1', '--format=%B', head)
        tree = records.tree_with(head, {records.MARKER: body}, docs)
        _, c, err = git(docs, 'commit-tree', tree, '-p', parent, '-m', msg)
    else:
        tree = records.tree_with(head, {records.MARKER: body}, docs)
        _, c, err = git(docs, 'commit-tree', tree, '-p', head, '-m', 'Records fold: marker (%s)' % m['folded'][-1].get('id', ''))
    if not c:
        raise SystemExit('Couldn\'t write the marker commit: ' + err)
    git(docs, 'update-ref', HEAD, c)


def auth():
    """The push's credential, only on the push (FOLD_PUSH_TOKEN, the workflow's GITHUB_TOKEN); the reruns never hold one."""
    tok = os.environ.get('FOLD_PUSH_TOKEN', '')
    if not tok:
        return []
    import base64
    b = base64.b64encode(('x-access-token:' + tok).encode()).decode()
    return ['-c', 'http.https://github.com/.extraheader=AUTHORIZATION: basic ' + b]


def off_paths(docs, since):
    """The paths changed from `since` to HEAD (git diff --name-only against the pre-apply tree) that a fold may not land (records.LANDS)."""
    _, names, _ = git(docs, 'diff', '--name-only', since, HEAD)
    return sorted(n for n in names.splitlines() if n and n not in records.LANDS)


def on_main(docs, rid):
    _, out, _ = git(docs, 'log', '-1', '--format=%H', '--fixed-strings', '--grep', 'Records-Request: %s#' % rid, 'origin/main')
    return bool(out)


def fold(docs, push=True):
    """The number of requests folded and pushed (0: nothing to do)."""
    for attempt in range(5):
        git(docs, 'fetch', '-q', 'origin', 'main')
        git(docs, 'fetch', '-q', 'origin', '+refs/heads/%s:%s' % (records.BRANCH, records.TRACK))
        m = records.marker(docs)
        todo = requests_after(docs, m['last'])
        if not todo:
            return 0
        git(docs, 'update-ref', HEAD, 'origin/main')
        seen = set(e.get('id') for e in m['folded'])
        n = 0
        for rev, req in todo:
            rid = req.get('id')
            if rid in seen or (rid and on_main(docs, rid)):
                m['last'] = rev
                continue
            why = problem(req)
            results, commits = [], []
            _, pre, _ = git(docs, 'rev-parse', HEAD)
            if not why:
                results, commits, why = run_one(docs, req)
                off = off_paths(docs, pre)
                if off:   # the CTO's path limit (move 3278): nothing of this request lands; the batch goes on
                    git(docs, 'update-ref', HEAD, pre)
                    results, commits, why = [], [], 'it would write %s; a fold lands only %s' % (', '.join(off[:5]), ', '.join(records.LANDS))
            if why and not commits:
                _, pre2, _ = git(docs, 'rev-parse', HEAD)
                commits = record_refusal(docs, req, why)
                if off_paths(docs, pre2):
                    git(docs, 'update-ref', HEAD, pre2)
                    commits = []
            e = {'id': rid, 'session': req.get('session', ''), 'at': req.get('at', ''), 'tool': req.get('tool', ''), 'results': results}
            if why:
                e['refused'] = why
            m['folded'] = (m['folded'] + [e])[-records.KEEP:]
            m['last'] = rev
            m.setdefault('about', 'The records fold\'s marker (sm-records-off-main): tools/page-audit/records_fold.py writes it; '
                                  'don\'t edit by hand.')
            seen.add(rid)
            put_marker(docs, m, amend=bool(commits))
            n += 1
        _, head, _ = git(docs, 'rev-parse', HEAD)
        _, base, _ = git(docs, 'rev-parse', 'origin/main')
        if head == base:
            return 0
        bad = off_paths(docs, base)
        if bad:   # never reached (each request is checked above); kept so no push can carry another path
            raise SystemExit('refused: the fold would land %s; nothing pushed' % ', '.join(bad[:5]))
        if not push:
            return n
        rc, _, err = git(docs, *(auth() + ['push', '-q', 'origin', HEAD + ':refs/heads/main']))
        if rc == 0:
            return n
        if 'rejected' not in err and 'non-fast-forward' not in err and 'fetch first' not in err:
            raise SystemExit('Couldn\'t push the fold to main: ' + err)
        print('main moved: folding again on the new main (try %d)' % (attempt + 2))
    raise SystemExit('Main kept moving: the fold didn\'t land after 5 tries; the next dispatch (the next request), or the schedule, runs it again.')


def allow_problem(req, allow):
    """'' when the request's tool and command are on the job's --allow list ({'support_move.py:result', …}); else why not."""
    tool = os.path.basename(str(req.get('tool') or ''))
    cmd = records.command_of(req.get('tool'), req.get('argv') or [])
    if '%s:%s' % (tool, cmd) in allow or '%s:*' % tool in allow:
        return ''
    return '%s %s is not one this job may record (its --allow list)' % (tool[:40], str(cmd)[:40])


# R&Q's No-go 3693: who a record names travels in its flags too, so an agent job's request may name only its own dispatched identity.
# FOLD_BIND (the pusher job's environment, from the dispatch it was started by, never from the hand-off) is JSON {flag: [values]}: a
# request naming such a flag with another value is refused. '@task' binds a support task's own id (result, cannot, done: the first word).
# These are never taken from an agent job: a gate is a reviewer's, recorded by a session on the ticket (support_gates), never a workflow agent's.
NEVER = ('--gate', '--verdict', '--sha', '--self')


def flag_values(argv):
    """[(flag, value)] of the request's words, both `--f v` and `--f=v` (a flag with no value gives '')."""
    out, i = [], 0
    while i < len(argv):
        w = argv[i]
        if w.startswith('--'):
            if '=' in w:
                f, v = w.split('=', 1); out.append((f, v)); i += 1; continue
            nxt = argv[i + 1] if i + 1 < len(argv) and not argv[i + 1].startswith('--') else None
            out.append((w, nxt if nxt is not None else '')); i += 2 if nxt is not None else 1; continue
        i += 1
    return out


def bind_problem(req, bind):
    """'' when every identity the request names is the job's own (bind); else why not."""
    argv = req.get('argv') if isinstance(req.get('argv'), list) else []
    for f, v in flag_values(argv):
        if f in NEVER:
            return 'it names %s, which an agent job never records (a gate is a reviewer\'s, on the ticket)' % f
        if f in bind and v not in bind[f]:
            return 'its %s is not this job\'s own (%s)' % (f, ', '.join(str(x)[:60] for x in bind[f]) or 'none')
    cmd = records.command_of(req.get('tool'), argv)
    if '@task' in bind and os.path.basename(str(req.get('tool'))) == 'support_move.py' and cmd in ('result', 'cannot', 'done'):
        task = argv[0] if cmd == 'done' else (argv[1] if len(argv) > 1 else '')
        if task not in bind['@task']:
            return 'its task (%s) is not this job\'s own (%s)' % (task[:20], ', '.join(bind['@task']))
    if '@work' in bind and os.path.basename(str(req.get('tool'))) in ('run_record.py', 'queue.py'):
        # the first word after the command is the Work ticket (flags' values are skipped: positional words come first in these tools)
        first = argv[1] if len(argv) > 1 and not argv[1].startswith('--') else ''
        if first.lstrip('#') not in bind['@work']:
            return 'its Work ticket (%s) is not one of this job\'s own (%s)' % ((first or 'none')[:20], ', '.join(bind['@work']))
    return ''


def bind_from_env():
    raw = os.environ.get('FOLD_BIND', '')
    if not raw:
        return {}
    try:
        b = json.loads(raw)
    except ValueError:
        raise SystemExit('refused: FOLD_BIND is not JSON; nothing folded')
    if not isinstance(b, dict) or not all(isinstance(v, list) for v in b.values()):
        raise SystemExit('refused: FOLD_BIND is {flag: [values]}; nothing folded')
    return {str(k): [str(x) for x in v if str(x)] for k, v in b.items()}


def requests_in(folder):
    """[(file name, request)] in the folder, in seq order (the file name's number); a file that is not a request is one that is refused."""
    got = []
    names = sorted((n for n in os.listdir(folder) if n.endswith('.json')), key=lambda n: (int(n.split('-', 1)[0]) if n.split('-', 1)[0].isdigit() else 10 ** 9, n)) \
        if os.path.isdir(folder) else []
    for name in names[:MAX_ARGS]:
        path = os.path.join(folder, name)
        try:
            req = json.load(open(path)) if os.path.isfile(path) and not os.path.islink(path) and os.path.getsize(path) < 400000 else None
        except ValueError:
            req = None
        if not isinstance(req, dict):
            req = {'bad': 'not a request (%s)' % name[:60]}
        if not re.match(r'^\d{4,}-[0-9]{8}T[0-9]{6}Z-[0-9a-f]+\.json$', name) or '%04d-%s.json' % (req.get('seq') or 0, req.get('id')) != name:
            req.setdefault('bad', 'its file name is not its seq and id (%s)' % name[:60])
        got.append((name, req))
    return got


def fold_dir(docs, folder, allow, push=True):
    """An agent job's pusher: (landed, refused) for the requests in `folder` (see the docstring). 0, 0: nothing to do."""
    _from_dir['on'] = True
    bind = bind_from_env()
    todo = requests_in(folder)
    for attempt in range(5):
        git(docs, 'fetch', '-q', 'origin', 'main')
        git(docs, 'update-ref', HEAD, 'origin/main')
        n = bad = 0
        for name, req in todo:
            rid = req.get('id')
            if rid and re.match(r'^[0-9]{8}T[0-9]{6}Z-[0-9a-f]+$', str(rid)) and on_main(docs, rid):
                continue
            why = problem(req) or allow_problem(req, allow) or bind_problem(req, bind)
            results, commits = [], []
            _, pre, _ = git(docs, 'rev-parse', HEAD)
            if not why:
                results, commits, why = run_one(docs, req)
                off = off_paths(docs, pre)
                if off:
                    git(docs, 'update-ref', HEAD, pre)
                    results, commits, why = [], [], 'it would write %s; a pusher lands only %s' % (', '.join(off[:5]), ', '.join(records.LANDS[:3]))
            if why and not commits:
                bad += 1
                print('refused: %s: %s' % (name[:60], why[:200]))
                if not re.match(r'^[0-9]{8}T[0-9]{6}Z-[0-9a-f]+$', str(rid or '')):
                    req = dict(req, id='%s-000000' % records.now().strftime('%Y%m%dT%H%M%SZ'))
                _, pre2, _ = git(docs, 'rev-parse', HEAD)
                record_refusal(docs, dict(req, session=req.get('session') or 'agent job'), why)
                if off_paths(docs, pre2):
                    git(docs, 'update-ref', HEAD, pre2)
            else:
                n += 1
        _, head, _ = git(docs, 'rev-parse', HEAD)
        _, base, _ = git(docs, 'rev-parse', 'origin/main')
        if head == base:
            return n, bad
        off = off_paths(docs, base)
        if off:
            raise SystemExit('refused: the pusher would land %s; nothing pushed' % ', '.join(off[:5]))
        if not push:
            return n, bad
        rc, _, err = git(docs, *(auth() + ['push', '-q', 'origin', HEAD + ':refs/heads/main']))
        if rc == 0:
            return n, bad
        if 'rejected' not in err and 'non-fast-forward' not in err and 'fetch first' not in err:
            raise SystemExit('Couldn\'t push the records to main: ' + err)
        print('main moved: landing again on the new main (try %d)' % (attempt + 2))
    raise SystemExit('Main kept moving: the records didn\'t land after 5 tries.')


def main(argv=None):
    a = argparse.ArgumentParser(prog='records_fold.py')
    a.add_argument('--docs', default=DOCS)
    a.add_argument('--no-push', action='store_true')
    a.add_argument('--out', default='', help='a file for "landed=<n>" (the workflow\'s output)')
    a.add_argument('--needs-mirror', action='store_true', help='print mirror=1 when a pending request reads the live mirror')
    a.add_argument('--from-dir', default='', help='an agent job\'s request folder (TV_RECORDS_OUT), folded by its pusher job')
    a.add_argument('--allow', default='', help='with --from-dir: the job\'s tool:command list, comma-separated (tool:* for all)')
    x = a.parse_args(argv)
    if x.from_dir:
        allow = set(w.strip() for w in x.allow.split(',') if w.strip())
        if not allow:
            raise SystemExit('refused: --from-dir needs the job\'s --allow list')
        if allow != {'none:none'} and not os.environ.get('FOLD_BIND'):
            raise SystemExit('refused: --from-dir with an allow list needs FOLD_BIND, the job\'s own identity (R&Q, move 3693)')
        n, bad = fold_dir(x.docs, x.from_dir, allow, push=not x.no_push)
        print('landed %d refused %d' % (n, bad))
        if x.out:
            with open(x.out, 'a') as f:
                f.write('landed=%d\nrefused=%d\n' % (n, bad))
        return 0
    if x.needs_mirror:
        line = 'mirror=%d' % int(needs_mirror(x.docs))
        print(line)
        if x.out:
            with open(x.out, 'a') as f:
                f.write(line + '\n')
        return 0
    n = fold(x.docs, push=not x.no_push)
    print('landed %d' % n)
    if x.out:
        with open(x.out, 'a') as f:
            f.write('landed=%d\n' % n)
    return 0


if __name__ == '__main__':
    sys.exit(main())
