#!/usr/bin/env python3
"""The sessions' records, folded into main by Actions (support ticket sm-records-off-main, move 2666; design:
handoffs/sm-records-off-main.md, option C, the owner's go of 2027-01-01).

Sessions record on three files on main: releases/support-moves.json, releases/queue-moves.json and
releases/checkouts.json. Each is written through checkout.land() (support_move.py, queue.py and checkout.py all use it).
land() calls mode() here, which gives one of three ways:

- 'main': today's way. A commit pushed straight to main, retried when another push wins. This is the way in GitHub
  Actions, and for sessions while the switch is off.
- 'records': a session with the switch on (releases/rules.json session_hooks.records_fold, or TV_RECORDS_FOLD=1 for
  one command). The same apply runs on origin/main as a dry run, so a refusal shows at once. Then one new file,
  records/<session>/<id>.json, is pushed to the `records` branch. It holds the tool, its arguments, the session and
  the moment, and is only ever added, never edited. The tool waits for the fold's marker on main and returns the real
  result. This is a real check, fetched every STEP s, at most WAIT s. Past that it prints `queued <id>` and exits 0.
- 'fold': tools/page-audit/records_fold.py reruns the request's command with TV_FOLD_HEAD set. Each land() then
  commits on that local ref, one commit per move with a `Records-Request: <id>#<k>` trailer, and pushes nothing.
  records_fold.py adds the marker, releases/records-folded.json, and pushes the ref to main as github-actions.

TV_RECORD_AT carries the session's moment into the fold, so a move's `at` is when the session made it (now()).
"""
import datetime, json, os, re, secrets, subprocess, sys, tempfile, time

BRANCH = 'records'
TRACK = 'refs/remotes/origin/' + BRANCH
MARKER = 'releases/records-folded.json'
TOOLS = ('tools/page-audit/support_move.py', 'tools/page-audit/queue.py', 'tools/page-audit/checkout.py')
ENV_KEEP = ('CLAUDE_CODE_REMOTE_SESSION_ID', 'CHECKOUT_SESSION', 'QUEUE_AS', 'QUEUE_TICKET')
WAIT = 120
STEP = 3
KEEP = 500          # the marker keeps its newest KEEP entries; `last` says where the fold reached on the branch
_state = {'id': None, 'k': 0}


def now():
    """The moment a record is made: the session's (TV_RECORD_AT, in a fold), else now."""
    at = os.environ.get('TV_RECORD_AT', '')
    if re.match(r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$', at):
        return datetime.datetime.strptime(at, '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=datetime.timezone.utc)
    return datetime.datetime.now(datetime.timezone.utc)


def git(docs, *args, inp=None, env=None):
    r = subprocess.run(['git', '-C', docs] + list(args), input=inp, capture_output=True, text=True, env=env)
    return r.returncode, r.stdout.strip(), r.stderr.strip()


def mode(docs, env=None):
    """'fold', 'main' or 'records'. It reads the switch from origin/main as last fetched (the caller fetches before
    every write), so a change to the switch takes effect by the next command."""
    env = os.environ if env is None else env
    if env.get('TV_FOLD_HEAD'):
        return 'fold'
    if env.get('GITHUB_ACTIONS'):
        return 'main'
    force = env.get('TV_RECORDS_FOLD', '')
    if force in ('0', '1'):
        return 'records' if force == '1' else 'main'
    rc, out, _ = git(docs, 'show', 'origin/main:releases/rules.json')
    try:
        on = rc == 0 and bool((json.loads(out).get('session_hooks') or {}).get('records_fold'))
    except ValueError:
        on = False
    return 'records' if on else 'main'


def tree_with(base, files, docs):
    """The tree of `base` (a commit, or None for an empty tree) with `files` ({path: text}) written in it."""
    idx = tempfile.mktemp(prefix='records-index-')
    env = dict(os.environ, GIT_INDEX_FILE=idx)
    try:
        if base:
            git(docs, 'read-tree', base, env=env)
        else:
            git(docs, 'read-tree', '--empty', env=env)
        for path, body in files.items():
            _, blob, _ = git(docs, 'hash-object', '-w', '--stdin', inp=body)
            git(docs, 'update-index', '--add', '--cacheinfo', '100644,%s,%s' % (blob, path), env=env)
        _, tree, _ = git(docs, 'write-tree', env=env)
    finally:
        if os.path.exists(idx):
            os.remove(idx)
    return tree


def refused(res):
    return res is None or (isinstance(res, dict) and bool(res.get('refused')))


# ------------------------------------------------------------------------------------------------ the fold's side

def fold_commit(build, msg, docs):
    """In a fold: one commit on TV_FOLD_HEAD for this move, with its request's trailer; its result goes to TV_FOLD_OUT."""
    head = os.environ['TV_FOLD_HEAD']
    _state['k'] += 1
    k = _state['k']
    res, files = build(head)
    commit = None
    if files and not refused(res):
        tree = tree_with(head, files, docs)
        _, ctree, _ = git(docs, 'rev-parse', head + '^{tree}')
        if tree != ctree:
            _, base, _ = git(docs, 'rev-parse', head)
            body = '%s\n\nRecords-Request: %s#%d' % (msg, os.environ.get('TV_FOLD_REQUEST', '?'), k)
            _, commit, err = git(docs, 'commit-tree', tree, '-p', base, '-m', body)
            if not commit:
                raise SystemExit('Couldn\'t write the fold commit: ' + err)
            git(docs, 'update-ref', head, commit)
    out = os.environ.get('TV_FOLD_OUT')
    if out:
        with open(out, 'a') as f:
            f.write(json.dumps({'k': k, 'res': res, 'commit': commit}, default=str) + '\n')
    return res


# ------------------------------------------------------------------------------------------------ the session's side

def session_name(env=None):
    env = os.environ if env is None else env
    s = env.get('CLAUDE_CODE_REMOTE_SESSION_ID') or env.get('CHECKOUT_SESSION') or env.get('QUEUE_AS') or ''
    s = 'session_' + s[4:] if s.startswith('cse_') else s
    return re.sub(r'[^A-Za-z0-9_.-]', '-', s)[:80] or 'unknown'


def tool_path(docs, argv0=None):
    p = os.path.relpath(os.path.abspath(argv0 or sys.argv[0]), os.path.abspath(docs)).replace(os.sep, '/')
    return p if p in TOOLS else ''


def new_request(docs, msg, argv=None, env=None):
    env = os.environ if env is None else env
    tool = tool_path(docs, (argv or sys.argv)[0])
    if not tool:
        raise SystemExit('refused: only %s record through the fold (this is %s)' % (', '.join(TOOLS), (argv or sys.argv)[0]))
    t = now()
    rid = '%s-%s' % (t.strftime('%Y%m%dT%H%M%SZ'), secrets.token_hex(3))
    return {'id': rid, 'session': session_name(env), 'at': t.strftime('%Y-%m-%dT%H:%M:%SZ'), 'tool': tool,
            'argv': [str(a) for a in (argv or sys.argv)[1:]], 'env': {k: env[k] for k in ENV_KEEP if env.get(k)}, 'msg': str(msg)[:300]}


def push_request(req, docs, tries=5):
    """Adds records/<session>/<id>.json to the records branch (a new file: two sessions never conflict; a lost push tries again)."""
    path = 'records/%s/%s.json' % (req['session'], req['id'])
    body = json.dumps(req, indent=1, ensure_ascii=False) + '\n'
    for n in range(tries):
        git(docs, 'fetch', '-q', 'origin', '+refs/heads/%s:%s' % (BRANCH, TRACK))
        rc, base, _ = git(docs, 'rev-parse', '-q', '--verify', TRACK + '^{commit}')
        base = base if rc == 0 and base else None
        tree = tree_with(base, {path: body}, docs)
        args = ['commit-tree', tree] + (['-p', base] if base else []) + ['-m', 'Records: request %s (%s)' % (req['id'], req['session'])]
        _, c, err = git(docs, *args)
        if not c:
            raise SystemExit('Couldn\'t write the request commit: ' + err)
        rc, _, err = git(docs, 'push', '-q', 'origin', c + ':refs/heads/' + BRANCH)
        if rc == 0:
            return path
        if 'rejected' not in err and 'non-fast-forward' not in err and 'fetch first' not in err:
            raise SystemExit('Couldn\'t push the request to the records branch: ' + err + '\nNothing was recorded.')
        time.sleep(1 + n * 2)
    raise SystemExit('The records branch kept moving: the request didn\'t land after %d tries. Run it again.' % tries)


def marker(docs, ref='origin/main'):
    rc, out, _ = git(docs, 'show', '%s:%s' % (ref, MARKER))
    try:
        d = json.loads(out) if rc == 0 and out else {}
    except ValueError:
        d = {}
    d.setdefault('last', '')
    d.setdefault('folded', [])
    return d


def wait(rid, k, docs, limit=None, step=None):
    """(landed, result). The real check: main's marker names the request."""
    if limit is None:
        try:
            limit = max(0, min(int(os.environ.get('TV_RECORDS_WAIT', WAIT)), WAIT))   # tests only shorten it; never past WAIT
        except ValueError:
            limit = WAIT
    step = STEP if step is None else step
    end = time.time() + limit
    while True:
        git(docs, 'fetch', '-q', 'origin', 'main')
        for e in marker(docs)['folded']:
            if e.get('id') == rid:
                rs = e.get('results') or []
                if k <= len(rs):
                    return True, rs[k - 1]
                raise SystemExit('refused at the fold: ' + (e.get('refused') or 'the fold made no record for this step'))
        if time.time() >= end:
            return False, None
        time.sleep(step)


def request(build, msg, docs):
    """A session's write with the switch on: the dry run on origin/main, then the request, then the wait."""
    _state['k'] += 1
    k = _state['k']
    res, files = build('origin/main')
    if not files or refused(res):
        return res
    tree = tree_with('origin/main', files, docs)
    _, ctree, _ = git(docs, 'rev-parse', 'origin/main^{tree}')
    if tree == ctree:
        return res   # nothing changes
    if _state['id'] is None:
        req = new_request(docs, msg)
        push_request(req, docs)
        _state['id'] = req['id']
    landed, got = wait(_state['id'], k, docs)
    if not landed:
        print('queued %s: records-fold.yml lands it on main' % _state['id'])
        sys.exit(0)
    return got


def pending_for(docs, session, fetch=True):
    """align.py stop: this session's request stamps (epoch) on the records branch; folded or not, each is a record made."""
    if fetch:
        git(docs, 'fetch', '-q', 'origin', '+refs/heads/%s:%s' % (BRANCH, TRACK))
    rc, out, _ = git(docs, 'ls-tree', '-r', '--name-only', TRACK, 'records/%s/' % re.sub(r'[^A-Za-z0-9_.-]', '-', session))
    got = []
    for line in (out.splitlines() if rc == 0 else []):
        m = re.search(r'/(\d{8}T\d{6}Z)-[0-9a-f]+\.json$', line)
        if m:
            got.append(datetime.datetime.strptime(m.group(1), '%Y%m%dT%H%M%SZ').replace(tzinfo=datetime.timezone.utc).timestamp())
    return got
