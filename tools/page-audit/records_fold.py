#!/usr/bin/env python3
"""Folds the sessions' record requests from the `records` branch into main (sm-records-off-main, move 2666; design:
handoffs/sm-records-off-main.md, option C). Run by .github/workflows/records-fold.yml as github-actions, with main's code.

    python3 tools/page-audit/records_fold.py [--docs <repo>] [--no-push] [--out <file>]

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


def run_one(docs, req):
    """(results, refused): the request's command rerun with main's code on HEAD."""
    out = tempfile.mktemp(prefix='fold-out-')
    env = {'PATH': os.environ.get('PATH', '/usr/bin:/bin'), 'HOME': os.environ.get('HOME', '/tmp'), 'LANG': 'C.UTF-8',
           'TV_FOLD_HEAD': HEAD, 'TV_FOLD_REQUEST': req['id'], 'TV_FOLD_OUT': out, 'TV_RECORD_AT': req['at'],
           'GIT_TERMINAL_PROMPT': '0'}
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
    a = req.get('argv') or []
    for flag in ('--key', '--ticket'):
        if flag in a and a.index(flag) + 1 < len(a):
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
    """The paths the commits since `since` on HEAD write that a fold may not land (records.LANDS)."""
    _, revs, _ = git(docs, 'rev-list', since + '..' + HEAD)
    off = set()
    for rev in revs.split():
        _, names, _ = git(docs, 'diff-tree', '--no-commit-id', '--name-only', '-r', rev)
        off |= set(n for n in names.splitlines() if n and n not in records.LANDS)
    return sorted(off)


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
    raise SystemExit('Main kept moving: the fold didn\'t land after 5 tries; the next push to records, or the schedule, runs it again.')


def main(argv=None):
    a = argparse.ArgumentParser(prog='records_fold.py')
    a.add_argument('--docs', default=DOCS)
    a.add_argument('--no-push', action='store_true')
    a.add_argument('--out', default='', help='a file for "landed=<n>" (the workflow\'s output)')
    a.add_argument('--needs-mirror', action='store_true', help='print mirror=1 when a pending request reads the live mirror')
    x = a.parse_args(argv)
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
