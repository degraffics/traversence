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
  the moment, and is only ever added, never edited. The tool then dispatches records-fold.yml on ref main (dispatch()):
  a push to `records` can't start it, because a push runs the workflow file in the pushed commit's own tree and the
  branch holds only requests (the proving request, moves 3374 and 3386). The tool waits for the fold's marker on main and returns the real
  result. This is a real check, fetched every STEP s, at most WAIT s. Past that it prints `queued <id>` and exits 0.
- 'fold': tools/page-audit/records_fold.py reruns the request's command with TV_FOLD_HEAD set. Each land() then
  commits on that local ref, one commit per move with a `Records-Request: <id>#<k>` trailer, and pushes nothing.
  records_fold.py adds the marker, releases/records-folded.json, and pushes the ref to main as github-actions.

- 'out' (sm-agent-job-split, move 3493; the CTO's Go 3609): an agent job in Actions, which holds no write token (contents: read),
  sets TV_RECORDS_OUT to a folder. land() runs the same dry run on origin/main (a refusal shows at once), then writes the request
  (the records branch's shape, plus its `seq`) to <folder>/<seq>-<id>.json, prints `queued <id>` and exits 0, as the records way does.
  The job's pusher (records_fold.py --from-dir, our code only, in a job without the agent) folds the folder into main.

TV_RECORD_AT carries the session's moment into the fold, so a move's `at` is when the session made it (now()).
"""
import datetime, json, os, re, secrets, subprocess, sys, tempfile, time

BRANCH = 'records'
TRACK = 'refs/remotes/origin/' + BRANCH
MARKER = 'releases/records-folded.json'
# The CTO's path limit (Tier 4 No-go, move 3278): a fold lands these files and no other.
LANDS = ('releases/support-moves.json', 'releases/queue-moves.json', 'releases/checkouts.json', MARKER)
TOOLS = ('tools/page-audit/support_move.py', 'tools/page-audit/queue.py', 'tools/page-audit/checkout.py', 'tools/page-audit/run_record.py')
OUT_ENV = 'TV_RECORDS_OUT'   # an agent job's folder for its requests ('out'); never read by the fold's reruns
ENV_KEEP = ('CLAUDE_CODE_REMOTE_SESSION_ID', 'CHECKOUT_SESSION', 'QUEUE_AS', 'QUEUE_TICKET')
WAIT = 120
FOLD_WORKFLOW = 'records-fold.yml'
STEP = 3
KEEP = 500          # the marker keeps its newest KEEP entries; `last` says where the fold reached on the branch
_state = {'id': None, 'k': 0}

# The CTO's condition (1) (Tier 4, move 3229): a request is data, never code. The fold reruns only these commands of the three tools,
# with only these flags: {tool: {command: (flags taking a value, flags taking none, most positional words after the command)}}.
# Read-only commands (find, list, report, callers…) and Actions' own (release-live, release-run, batch) are not here.
_SM_RECORD = {'--ticket', '--key', '--note', '--role', '--session', '--link', '--context', '--cost', '--gate', '--verdict', '--sha', '--self'}
_Q_VALUE = {'--replaces', '--type', '--words', '--ref', '--gauge', '--goal', '--what', '--why', '--source', '--due', '--done-when', '--note',
            '--role', '--verdict', '--link', '--scope', '--gate', '--sha', '--priority', '--asked-by', '--expedite', '--brief', '--etype', '--eby',
            '--match', '--adds', '--live-only', '--context', '--cost', '--as'}
_Q_CMDS = ('new', 'take', 'release', 'stage', 'free', 'due', 'adr', 'withdraw', 'lane', 'record', 'ask', 'design', 'goal', 'done-when', 'brief',
           'hold', 'unhold', 'plan', 'priority', 'expedite', 'review', 'unreview', 'consolidate', 'unconsolidate', 'unretire', 'apply-review',
           'undo-review', 'clean', 'correct', 'pm', 'open-work')
# not `batch` (it reads a file on the runner: R&Q, move 3287). `switch` is folded (sm-queue-switch-fold, move 3423) only as
# `switch 1126 front-off|front-on` (WORDS): the two acts left since the proving set's retirement (#2035), each one queue move and no other file.
SCHEMA = {
    'tools/page-audit/support_move.py': {
        'done': ({'--ticket', '--evidence', '--session'}, set(), 1),   # the done form, `<task> --ticket … --evidence … --session …` (sm-agent-job-split)
        'record': (_SM_RECORD, set(), 1),
        'record void': ({'--move', '--reason', '--role', '--session', '--self'}, set(), 0),
        'new': ({'--subject', '--request', '--category', '--area', '--role', '--session', '--done-when', '--asked-by', '--why', '--key', '--tier',
                 '--priority', '--link', '--work'}, set(), 0),
        'result': ({'--ticket', '--outcome', '--evidence', '--actions', '--to', '--question', '--session'}, set(), 1),
        'started': ({'--ticket', '--call', '--run'}, set(), 1),
        'cannot': ({'--ticket', '--why', '--session'}, {'--push'}, 1),
    },
    'tools/page-audit/queue.py': dict({c: (_Q_VALUE, {'--take'}, 3) for c in _Q_CMDS}, switch=({'--as'}, set(), 2)),
    # checkout.py claim --mirror: the session's path is never read; the fold reads its own read-only checkout of the live mirror
    # (records_fold.argv_here), the copy the session's mirror stands for, so the path an argument names is never the runner's
    'tools/page-audit/checkout.py': {
        'claim': ({'--why', '--page', '--mirror', '--release', '--ticket', '--session'}, {'--add', '--change'}, 200),
        'release': ({'--release', '--session'}, set(), 200),
        'renew': ({'--session'}, set(), 0),
        'expire': ({'--session'}, set(), 0),
    },
    # run_record.py record <Work id> <kind> (sm-agent-job-split): a workflow run's record on the support queue. Not batch (it reads a
    # file on the runner) and not --local (a fold lands, it never writes its working copy).
    'tools/page-audit/run_record.py': {
        'record': ({'--note', '--as', '--role', '--link', '--context', '--cost'}, set(), 2),
    },
}
# The words a command may take after it, one set per place ({(tool, command): (words at 1, words at 2, …)}); a command not here takes any.
WORDS = {('tools/page-audit/queue.py', 'switch'): ({'1126', '#1126'}, {'front-off', 'front-on'}),
         ('tools/page-audit/run_record.py', 'record'): (None, {'start', 'end', 'decision', 'question', 'answer', 'files', 'release', 'result',
                                                              'outcome', 'incident'})}   # None: any word (the Work id, checked as a number)
MIRROR_FLAG = '--mirror'   # its path is the session's; the fold puts its own checkout of the live mirror there (FOLD_MIRROR)


def command_of(tool, argv):
    """The schema's command name for argv ('' when none): 'record void' for support_move.py record void."""
    if not argv:
        return ''
    if tool == 'tools/page-audit/support_move.py' and argv[0] == 'record' and len(argv) > 1 and argv[1] == 'void':
        return 'record void'
    if tool == 'tools/page-audit/support_move.py' and re.fullmatch(r'\d{1,9}', argv[0]):
        return 'done'   # the done form's first word is its task id
    return argv[0]


def schema_problem(tool, argv):
    """'' when argv is one of the schema's commands with only its flags; else why not."""
    cmds = SCHEMA.get(tool)
    if cmds is None:
        return 'the tool is not one of ' + ', '.join(TOOLS)
    if not isinstance(argv, list) or not all(isinstance(a, str) for a in argv):
        return 'its arguments are not a list of words'
    cmd = command_of(tool, argv)
    if cmd not in cmds:
        return 'the command %r is not one the fold takes for %s' % (cmd[:40], tool)
    value, none, most = cmds[cmd]
    words = argv[1:] if cmd == 'done' else argv[len(cmd.split()):]
    pos, i = 0, 0
    while i < len(words):
        w = words[i]
        if w.startswith('--'):
            f = w.split('=', 1)[0]
            if f in none and '=' not in w:
                i += 1
                continue
            if f not in value:
                return 'the flag %s is not one the fold takes for %s %s' % (f[:40], os.path.basename(tool), cmd)
            i += 1 if '=' in w else 2
            if '=' not in w and i > len(words):
                return 'the flag %s has no value' % f
            continue
        if w.startswith('-') and len(w) > 1:
            return 'the short flag %s is not one the fold takes' % w[:10]
        allowed = WORDS.get((tool, cmd))
        if allowed is not None and (pos >= len(allowed) or (allowed[pos] is not None and w not in allowed[pos])):
            return 'the word %r is not one the fold takes for %s %s' % (w[:40], os.path.basename(tool), cmd)
        pos += 1
        i += 1
    if tool == 'tools/page-audit/run_record.py' and (not words or not re.fullmatch(r'\d{1,9}', words[0])):
        return 'run_record.py record names its Work ticket by number first'
    if (tool, cmd) in WORDS and pos != len(WORDS[(tool, cmd)]):
        return '%s %s takes exactly %d words after it' % (os.path.basename(tool), cmd, len(WORDS[(tool, cmd)]))
    if pos > most:
        return '%s %s takes at most %d words after it' % (os.path.basename(tool), cmd, most)
    return ''


def now():
    """The moment a record is made: the session's (TV_RECORD_AT, in a fold), else now."""
    at = os.environ.get('TV_RECORD_AT', '') if os.environ.get('TV_FOLD_HEAD') else ''   # R&Q move 3287: only inside a fold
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
    if env.get(OUT_ENV):
        return 'out'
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
    off = sorted(p for p in (files or {}) if p not in LANDS or p == MARKER)
    if off and not refused(res):
        raise SystemExit('refused: the fold lands only %s; this would write %s' % (', '.join(LANDS[:3]), ', '.join(off)))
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
    bad = schema_problem(tool, [str(a) for a in (argv or sys.argv)[1:]])
    if bad:
        raise SystemExit('refused: this command can\'t record through the fold: ' + bad)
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


def github_repo(docs):
    """'owner/name' of origin when it is GitHub (directly or through the session git proxy's /git/ path), else ''."""
    _, url, _ = git(docs, 'remote', 'get-url', 'origin')
    m = re.search(r'(?:github\.com[/:]|/git/)([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$', url or '')
    return '%s/%s' % (m.group(1), m.group(2)) if m else ''


def dispatch(docs, repo=None, run=None):
    """Starts records-fold.yml on ref main, so only main's workflow runs (never the records branch's). True when GitHub took it.
    A failure is a warning, never an exit: the request is on the branch, the wait goes on, and the next dispatch or the
    schedule folds it."""
    repo = github_repo(docs) if repo is None else repo
    if not repo:
        print('records: origin is not a GitHub repository; records-fold.yml was not dispatched', file=sys.stderr)
        return False
    run = run or subprocess.run
    cmd = ['gh', 'api', '-X', 'POST', 'repos/%s/actions/workflows/%s/dispatches' % (repo, FOLD_WORKFLOW), '-f', 'ref=main']
    try:
        r = run(cmd, capture_output=True, text=True, timeout=30)
        ok, why = r.returncode == 0, (r.stderr or r.stdout or '').strip()[:200]
    except (OSError, subprocess.TimeoutExpired) as e:
        ok, why = False, str(e)[:200]
    if not ok:
        print('records: records-fold.yml was not dispatched (%s); the request waits for the next fold' % why, file=sys.stderr)
    return ok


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
        dispatch(docs)
    landed, got = wait(_state['id'], k, docs)
    if not landed:
        print('queued %s: records-fold.yml lands it on main' % _state['id'])
        sys.exit(0)
    return got


def emit(build, msg, docs):
    """An agent job's write ('out'): the dry run on origin/main, then the request in TV_RECORDS_OUT, then `queued <id>` and exit 0.
    The whole command is the request, so its later writes are folded with it when the pusher reruns it with main's code."""
    _state['k'] += 1
    res, files = build('origin/main')
    if not files or refused(res):
        return res
    tree = tree_with('origin/main', files, docs)
    _, ctree, _ = git(docs, 'rev-parse', 'origin/main^{tree}')
    if tree == ctree:
        return res   # nothing changes
    folder = os.environ[OUT_ENV]
    os.makedirs(folder, exist_ok=True)
    req = new_request(docs, msg)
    seq = 1 + max([int(n.split('-', 1)[0]) for n in os.listdir(folder) if re.match(r'^\d{4,}-.*\.json$', n)] + [0])
    req['seq'] = seq
    with open(os.path.join(folder, '%04d-%s.json' % (seq, req['id'])), 'w') as f:
        json.dump(req, f, indent=1, ensure_ascii=False)
        f.write('\n')
    print('queued %s: the job\'s pusher lands it on main' % req['id'])
    sys.exit(0)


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
