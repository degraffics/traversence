#!/usr/bin/env python3
"""Check-out for site files: the page manager (decisions/0161).

    python3 tools/page-audit/checkout.py claim <path>[::<fn>[,<fn>]]… --add|--change --why "<one line>" [--page <route>]
                                         [--mirror <checkout>] [--session <id>] [--release <zip>]
    python3 tools/page-audit/checkout.py release [<path>…] [--release <zip>] [--session <id>]   (no path: all of the session's)
    python3 tools/page-audit/checkout.py renew [--session <id>]
    python3 tools/page-audit/checkout.py list [--json]
    python3 tools/page-audit/checkout.py expire
    python3 tools/page-audit/checkout.py callers <path>::<fn> --mirror <checkout>
    python3 tools/page-audit/checkout.py release-live          (claims whose release the delivery log shows live)
    python3 tools/page-audit/checkout.py release-live --push <before> <after>   (claims-on-live.yml: only when the push has a Live delivery commit)
    python3 tools/page-audit/checkout.py release-run <run id>  (a PM run's claims, at its end: #2061, Jason's move 14443)
    python3 tools/page-audit/checkout.py holder <path>         (who holds it, and whether their work is active)

No bottleneck (Jason, 2026-11-13):
- **add** (a new function, entry, section or file) is shared: any number of sessions add to one file at once.
- **change** (editing or removing what exists) is exclusive, on the functions or named entries changing
  (`app/lib/LocalWords.php::match`), never the whole file unless no name is given.
- Claim when you start writing a release's files, for that one release; reading is never claimed. A claim lapses after
  4 hours without a send or renew (reported, not silently dropped), and is released when its release is verified live.
- `SHARED` files (faq.md and other add-only files) are never claimed. The hotspot files take a change claim only on a
  named entry (`app/admin/manifests.php::'crawler'`).
- To change what a function does without waiting: build the new version beside the old (an add), move callers over, remove
  the old later (§3).

Claims live in `releases/checkouts.json` on `main`. Each command fetches main, applies itself to main's copy and pushes a
commit straight to main (git's push conflict makes it first come, first served; a lost push fetches and tries again).
It never touches your working tree or branch. `--local` (or CHECKOUT_LOCAL=1) works on the working copy instead, for tests.
Your session is read from CLAUDE_CODE_REMOTE_SESSION_ID unless `--session` names it.
"""
import argparse, datetime, glob, json, os, re, subprocess, sys, tempfile, time, zipfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import records  # noqa: E402  (sm-records-off-main: how a record lands on main)

HERE = os.path.dirname(os.path.abspath(__file__))
DOCS = os.path.normpath(os.path.join(HERE, '..', '..'))
REL = 'releases/checkouts.json'
MAP = {'website': 'sync-storage', 'app': 'sync-app', 'trvgo': 'sync-trvgo'}
HOURS = 4
SHARED = {'app/ui/faq.md'}   # add-only: never claimed (decisions/0161 §7)
HOTSPOTS = {'app/admin/manifests.php', 'app/admin/tools.php', 'app/lib/Pulse.php', 'website/admin/router.php',
            'trvgo/index.php', 'app/ui/section-rails.php', 'website/listing/portal.php', 'app/ui/portal.php'}
# The zip check warns on a change no claim covers for the first week, then blocks (decisions/0161 §8). Jason moves this
# date if the week shows trouble.
UNCLAIMED_BLOCKS_FROM = '2026-11-20'
LAPSED_KEPT = 50


# ---------------------------------------------------------------- time, session

def now():
    return records.now()   # the session's own moment inside a fold (TV_RECORD_AT), else now

def iso(t):
    return t.strftime('%Y-%m-%dT%H:%M:%SZ')

def parse(s):
    return datetime.datetime.strptime(s, '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=datetime.timezone.utc)

def my_session(given=None):
    # #1136 r15: in a PM task job (pm-task.yml) the call's own name is QUEUE_AS ("PM task call (<id>-<12 digits>)"): with no --session and no
    # remote session id, send.py knew no session, so #222's call 222-261212071849 was refused at 07:21 UTC on its own ticket's earlier claim
    s = given or os.environ.get('CLAUDE_CODE_REMOTE_SESSION_ID') or os.environ.get('CHECKOUT_SESSION') or os.environ.get('QUEUE_AS') or ''
    return 'session_' + s[4:] if s.startswith('cse_') else s


# ---------------------------------------------------------------- the store

def empty():
    return {'about': 'Check-out for site files (decisions/0161). Written by tools/page-audit/checkout.py; don\'t edit by hand.',
            'claims': [], 'lapsed': []}

def norm(d):
    d = d or empty()
    d.setdefault('claims', []); d.setdefault('lapsed', [])
    return d

def git(*args, docs=DOCS, inp=None, env=None):
    r = subprocess.run(['git', '-C', docs] + list(args), input=inp, capture_output=True, text=True, env=env)
    return r.returncode, r.stdout.strip(), r.stderr.strip()

def local_mode(a=None):
    return bool(getattr(a, 'local', False)) or os.environ.get('CHECKOUT_LOCAL') == '1'

def read_local(docs=DOCS):
    p = os.path.join(docs, REL)
    try:
        return norm(json.load(open(p)))
    except Exception:
        return norm(None)

def write_local(d, docs=DOCS):
    p = os.path.join(docs, REL)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, 'w') as f:
        f.write(json.dumps(d, indent=1) + '\n')

def load(docs=DOCS, fetch=True, a=None):
    """The claims as main has them (fetched), else the working copy (offline, or a repo with no remote)."""
    if local_mode(a):
        return read_local(docs)
    if fetch:
        git('fetch', '-q', 'origin', 'main', docs=docs)
    rc, out, _ = git('show', 'origin/main:' + REL, docs=docs)
    if rc == 0:
        try:
            return norm(json.loads(out))
        except Exception:
            pass
    return read_local(docs)

def commit_to_main(apply, msg, docs=DOCS, tries=5):
    """Apply `apply(d) -> result` to main's copy of REL and land it (land(): straight to main, or through the records
    branch's fold). Never touches the working tree. Returns apply's result from the run that landed."""
    def build(ref):
        rc, out, _ = git('show', ref + ':' + REL, docs=docs)
        d = norm(json.loads(out)) if rc == 0 and out else norm(None)
        res = apply(d)
        if res is None or (isinstance(res, dict) and res.get('refused')):
            return res, None
        return res, {REL: json.dumps(d, indent=1) + '\n'}
    return land(build, msg, docs, tries)


def land(build, msg, docs=DOCS, tries=5):
    """`build(ref) -> (result, {path: text} or None)`, made on `ref`'s files, landed one of three ways (records.mode):
    straight to main, retried when someone else's push wins (Actions, and sessions while records_fold is off); a request
    on the records branch, folded into main by records-fold.yml (sessions, sm-records-off-main); or, inside that fold,
    a commit on the fold's own ref."""
    how = records.mode(docs)   # queue.py switch too, since sm-queue-switch-fold (move 3423): its one file is in records.LANDS
    if how == 'fold':
        return records.fold_commit(build, msg, docs)
    if how == 'out':   # sm-agent-job-split: an agent job's request, folded by its pusher job
        rc, _, err = git('fetch', '-q', 'origin', 'main', docs=docs)
        if rc != 0:
            raise SystemExit('Couldn\'t fetch main: ' + err)
        return records.emit(build, msg, docs)
    if how == 'records':
        rc, _, err = git('fetch', '-q', 'origin', 'main', docs=docs)
        if rc != 0:
            raise SystemExit('Couldn\'t fetch main: ' + err)
        return records.request(build, msg, docs)
    for n in range(tries):
        rc, _, err = git('fetch', '-q', 'origin', 'main', docs=docs)
        if rc != 0:
            raise SystemExit('Couldn\'t fetch main: ' + err)
        res, files = build('origin/main')
        if not files or res is None or (isinstance(res, dict) and res.get('refused')):
            return res
        tree = records.tree_with('origin/main', files, docs)
        _, base, _ = git('rev-parse', 'origin/main', docs=docs)
        _, ctree, _ = git('rev-parse', 'origin/main^{tree}', docs=docs)
        if tree == ctree:
            return res   # nothing changed
        _, c, err = git('commit-tree', tree, '-p', base, '-m', msg, docs=docs)
        if not c:
            raise SystemExit('Couldn\'t write the claim commit: ' + err)
        rc, _, err = git('push', '-q', 'origin', c + ':refs/heads/main', docs=docs)
        if rc == 0:
            git('fetch', '-q', 'origin', 'main', docs=docs)
            return res
        if 'rejected' not in err and 'non-fast-forward' not in err and 'fetch first' not in err:
            raise SystemExit('Couldn\'t push the claim to main: ' + err +
                             '\nNothing was claimed. If the git proxy refused the repository, see CLAUDE.md "Pushing from a cloud session".')
        time.sleep(1 + n * 2)
    raise SystemExit('Main kept moving: the claim didn\'t land after %d tries. Run it again.' % tries)

def save(apply, msg, a=None, docs=DOCS):
    if local_mode(a):
        d = read_local(docs)
        res = apply(d)
        if not (res is None or (isinstance(res, dict) and res.get('refused'))):
            write_local(d, docs)
        return res
    return commit_to_main(apply, msg, docs)


# ---------------------------------------------------------------- claims

def active(d, at=None):
    at = at or now()
    return [c for c in d['claims'] if parse(c['expires']) > at]

def lapse(d, at=None):
    """Move lapsed claims to d['lapsed'] (kept, so they're reported). Returns the ones moved."""
    at = at or now()
    gone = [c for c in d['claims'] if parse(c['expires']) <= at]
    if gone:
        d['claims'] = [c for c in d['claims'] if parse(c['expires']) > at]
        for c in gone:
            c['lapsed'] = iso(at)
        d['lapsed'] = (gone + d['lapsed'])[:LAPSED_KEPT]
    return gone

def split(spec):
    path, _, fns = spec.partition('::')
    path = path.strip().lstrip('/')
    return path, sorted({f.strip() for f in fns.split(',') if f.strip()}) if fns else []

def overlap(a_fns, b_fns):
    """Two change claims on one file clash when either is the whole file or they share a name."""
    if not a_fns or not b_fns:
        return sorted(set(a_fns) | set(b_fns)) or ['(the whole file)']
    return sorted(set(a_fns) & set(b_fns))

CALL = re.compile(r'^(?:PM task call \()?(\d{1,9})-\d{12}\)?$')
HASH_SESSION = re.compile(r'^#(\d{1,9})\s')   # a session named '#<id> <rest>' (e.g. '#1126 r9'): TaskCall::held() reads the same '#<id> ' prefix


def call_ticket(session):
    """Pure: the ticket a PM task call's session name belongs to ("PM task call (698-261212052648)" or "698-261212052648"), else ''."""
    s = (session or '').strip()
    m = CALL.match(s) or HASH_SESSION.match(s)
    return m.group(1) if m else ''


def withdrawn_release(name, docs=DOCS):
    """The claim's release was withdrawn on the site (its release record says so, as zipcheck reads it): its claim holds nothing."""
    if not name:
        return False
    try:
        import zipcheck
        return zipcheck._withdrawn(docs, name if name.endswith('.zip') else name + '.zip')
    except Exception:
        return False


# ---------------------------------------------------------------- the holder's work: active or not (#2061, Jason's move 14443)
# "When a claim blocks a ticket, the PM checks whether the holder's work is active (its run still running, its release not Live and
# byte-checked, its session working). If not, the PM releases it itself, recording who/what/why on both tickets, and goes on. If active,
# the ticket is a watched condition on the holder's end." The case: #160's two deliveries stopped on #722's claim of TeamRunner.php, taken
# by pm-run 49958911161 with no --release, so release-live never freed it although wq722-pageless.zip was Live and byte-checked at 02:46.
RUN = re.compile(r'\bpm-run (\d{6,})\b')
TICKET_IN_WHY = re.compile(r'^#(\d{1,9}) · ')


def claim_ticket(c):
    """Pure: the ticket a claim is for (its why starts '#<id> · ', or its PM task call's name), else ''."""
    m = TICKET_IN_WHY.match(str(c.get('why') or ''))
    return m.group(1) if m else call_ticket(c.get('session') or '')


def sent_by(session, docs=DOCS):
    """The zips a session named as its release on the Work queue (queue.py release moves), newest last."""
    try:
        mv = json.load(open(os.path.join(docs, 'releases', 'queue-moves.json')))
        mv = mv.get('moves', []) if isinstance(mv, dict) else mv
    except (OSError, ValueError):
        return []
    out = []
    for m in mv:
        z = str(m.get('release') or '') if isinstance(m, dict) and m.get('session') == session else ''
        if z and not z.lstrip('#').isdigit():
            z = z if z.endswith('.zip') else z + '.zip'
            out = [x for x in out if x != z] + [z]
    return out


def delivery_state(zipname, docs=DOCS):
    """(state, files) from the delivery log (deliveries/<name>.json): 'live' only when it went live and every file byte-matched
    ("Live and byte-checked"), 'withdrawn' or 'replaced' (it holds nothing), 'pending' (sent, not live yet), '' (no record)."""
    name = os.path.splitext(os.path.basename(zipname or ''))[0]
    if not name:
        return '', []
    try:
        d = json.load(open(os.path.join(docs, 'deliveries', name + '.json')))
    except (OSError, ValueError):
        rc, out, _ = git('show', 'origin/main:deliveries/%s.json' % name, docs=docs)   # a sparse checkout: main's copy
        try:
            d = json.loads(out) if rc == 0 else None
        except ValueError:
            d = None
        if not isinstance(d, dict):
            return ('withdrawn', []) if withdrawn_release(name, docs) else ('', [])
    files = d.get('files') if isinstance(d.get('files'), dict) else {}
    st = str(d.get('status') or '')
    if st == 'live':
        return ('live' if all((v or {}).get('live') for v in files.values()) else 'pending'), list(files)
    if st in ('withdrawn', 'replaced'):
        return st, list(files)
    return ('withdrawn' if withdrawn_release(name, docs) else 'pending'), list(files)


def gh_run_state(run_id):
    """A GitHub Actions run's status (queued, in_progress, completed…), or None when it can't be read (no gh, no token, offline)."""
    try:
        repo = os.environ.get('GITHUB_REPOSITORY') or 'degraffics/traversence'
        r = subprocess.run(['gh', 'api', 'repos/%s/actions/runs/%s' % (repo, run_id), '--jq', '.status'],
                           capture_output=True, text=True, timeout=30)
        return r.stdout.strip() or None if r.returncode == 0 else None
    except Exception:
        return None


def holder(c, docs=DOCS, run_state=None, at=None):
    """(active, why) for a claim's holder. Not active: its release is Live and byte-checked (the claim's own release, or a zip its
    session sent carrying the file), withdrawn or replaced, or its PM run ended with nothing in flight. Active: its release is in flight,
    its run still runs (or can't be read), or a session holds it (it lapses by itself, 4 h after its last send or renew)."""
    s = c.get('session') or ''
    zips = [c['release'] if c['release'].endswith('.zip') else c['release'] + '.zip'] if c.get('release') else sent_by(s, docs)
    pending = ''
    for z in reversed(zips):
        st, files = delivery_state(z, docs)
        if c.get('release') or c.get('path') in files:
            if st == 'live':
                return False, 'its release %s is Live and byte-checked' % z
            if st in ('withdrawn', 'replaced'):
                return False, 'its release %s was %s' % (z, st)
            if st == 'pending':
                pending = pending or z
    if pending:
        return True, 'its release %s is not Live and byte-checked yet' % pending
    m = RUN.search(s)
    if m:
        state = (run_state or gh_run_state)(m.group(1))
        if state == 'completed':
            return False, 'its run (pm-run %s) ended with no release in flight for it' % m.group(1)
        return True, 'its run (pm-run %s) is %s' % (m.group(1), (state or 'not readable now').replace('_', ' '))
    return True, '%s holds it until %s (it lapses by itself then)' % (s, c.get('expires') or '?')


def free_inactive(d, session, items, at=None, docs=DOCS, run_state=None, by=''):
    """#2061 (move 14443): the change claims of others on these items whose holder's work isn't active are released (taken out of
    d['claims'], kept in d['freed'] with who, what and why). Returns the released claims, each with 'freed_why' and 'freed_by'."""
    out = []
    for path, fns, kind in items:
        if kind != 'change' or path in SHARED:
            continue
        for c, hit in clashes(d, session, path, fns, at, docs=docs):
            live, why = holder(c, docs, run_state, at)
            if live or c in out:
                continue
            d['claims'] = [x for x in d['claims'] if x is not c]
            c = dict(c, freed_why=why, freed_by=by or session, freed_at=iso(at or now()))
            d.setdefault('freed', []).insert(0, c)
            d['freed'] = d['freed'][:LAPSED_KEPT]
            out.append(c)
    return out


def record_freed(freed, session, ticket='', run=None):
    """Each released claim said on both tickets (the holder's and the claimant's): who, what, why (queue.py; never fatal)."""
    who = os.environ.get('PM_AS') or os.environ.get('QUEUE_AS') or session
    for c in freed:
        what = c['path'] + ('::' + ','.join(c['functions']) if c.get('functions') else '')
        hold = claim_ticket(c)
        note = ('Claim released (#2061, Jason\'s move 14443): %s, held by %s%s, because %s; released by %s%s, which goes on.'
                % (what, c['session'], ' for #' + hold if hold else '', c['freed_why'], c['freed_by'],
                   ' for #' + str(ticket) if ticket else ''))
        for t in dict.fromkeys(x for x in (hold, str(ticket or '')) if x):
            try:
                (run or subprocess.run)([sys.executable, os.path.join(HERE, 'queue.py'), 'record', t, 'decision', '--as', who,
                                         '--role', 'project-manager', '--note', note], capture_output=True, text=True, timeout=120)
            except Exception as e:
                print('Note: the release of %s wasn\'t recorded on #%s (%s).' % (what, t, e))


def replaced_names(zpath):
    """Pure: the zip names a build's release.json names under "replaces" (each with .zip), the in-flight releases it withdraws on
    the site before it is staged (Releases::replaceEarlier). Release numbers aren't names: they never match a claim."""
    try:
        import zipfile
        with zipfile.ZipFile(zpath) as z:
            plan = json.loads(z.read('release.json').decode('utf-8'))
    except Exception:
        return set()
    return {(n if n.endswith('.zip') else n + '.zip') for n in (str(x).strip() for x in (plan.get('replaces') or [])) if n and not n.lstrip('#').isdigit()}


def clashes(d, session, path, fns, at=None, docs=DOCS, replaces=()):
    """Other sessions' change claims that this change claim on (path, fns) would collide with. #1136 r14b: a claim an earlier call
    of the same ticket took (send.py, as "PM task call (<id>-…)" or "<id>-…") is the ticket's own, and a claim whose release was
    withdrawn holds nothing: #222's call 222-261212070718 and #698's 698-261212070720 were refused at 07:09 UTC on exactly those."""
    out = []
    mine = call_ticket(session)
    for c in active(d, at):
        if c['session'] == session or c['path'] != path or c['kind'] != 'change':
            continue
        if (mine and call_ticket(c['session']) == mine) or withdrawn_release(c.get('release') or '', docs):
            continue
        # #1126 (2026-12-12): a build that replaces an in-flight release (its "replaces" names that zip) withdraws it on the site before
        # it is staged, so that release's claim holds nothing against it: #379's access-cron-379.zip, resent to replace release #571
        # (held by the before-and-after check's "(not compared)" refusals), was refused by #571's own claim on Releases.php::can
        if c.get('release') and (c['release'] if c['release'].endswith('.zip') else c['release'] + '.zip') in set(replaces):
            continue
        hit = overlap(fns, c['functions'])
        if hit:
            out.append((c, hit))
    return out

def caller_notes(d, session, path, at=None):
    """§4: this file calls a function another session is changing."""
    out = []
    for c in active(d, at):
        if c['session'] != session and c['kind'] == 'change':
            for fn, files in (c.get('callers') or {}).items():
                if path in files:
                    out.append('%s::%s is being changed by %s, for %s (since %s): build against the live version, then '
                               're-check your call once that release is live.' % (c['path'], fn, c['session'], c['why'], c['since']))
    return out

def describe(c):
    what = c['path'] + ('::' + ','.join(c['functions']) if c['functions'] else '')
    return '%s (%s) by %s, for "%s", since %s, until %s%s' % (
        what, c['kind'], c['session'], c['why'], c['since'], c['expires'], ', release ' + c['release'] if c.get('release') else '')

def take(d, session, items, why, release='', mirror=None, at=None, replaces=(), free=None):
    """Take every (path, fns, kind) together, or none. Returns {'refused': [...]} or {'taken': [...], 'skipped': [...], 'notes': [...]},
    each with 'freed': the claims of inactive holders released first when `free` (a holder check: {'run_state':…, 'by':…}) is given."""
    at = at or now()
    lapse(d, at)
    freed = free_inactive(d, session, items, at, run_state=free.get('run_state'), by=free.get('by', ''), docs=free.get('docs', DOCS)) if free is not None else []
    refused, skipped, notes, taken, parts = [], [], [], [], []   # parts: (code, path, name) of each refusal, for its public reason (#2397)
    for path, fns, kind in items:
        if path in SHARED:
            skipped.append(path + ': shared, add-only (decisions/0161 §7): never claimed. If another release carrying it is '
                           'pending, wait for it to go live and re-apply only your entries on the live copy.')
            continue
        if kind == 'change':
            if path in HOTSPOTS and not fns:
                parts.append(('unclaimed', path, ''))
                refused.append(path + ' is a hotspot file: name the entries you change (%s::<entry>); adding to it needs no '
                               'change claim (--add).' % path)
                continue
            for c, hit in clashes(d, session, path, fns, at, replaces=replaces):
                parts += [('claimed', path, n) for n in hit]
                active_why = (' Its holder\'s work is active (%s): the ticket waits on its end, a watched condition (#2061).'
                              % holder(c, free.get('docs', DOCS), free.get('run_state'), at)[1]) if free is not None else ''
                refused.append('%s: %s is being changed by %s, for "%s", since %s (until %s). Build new beside old (an add), '
                               'work on something else, wait, or ask that session to fold your change in.%s' % (
                                   path, ', '.join(hit), c['session'], c['why'], c['since'], c['expires'], active_why))
        notes += caller_notes(d, session, path, at)
    if refused:
        if freed:   # nothing is taken, so the holders released stay as they were (all or none)
            d['claims'] += [{k: v for k, v in c.items() if not k.startswith('freed_')} for c in freed]
            d['freed'] = [x for x in d.get('freed', []) if x not in freed]
        return {'refused': refused, 'freed': [], 'parts': parts}
    exp = iso(at + datetime.timedelta(hours=HOURS))
    for path, fns, kind in items:
        if path in SHARED:
            continue
        mine = [c for c in d['claims'] if c['session'] == session and c['path'] == path and c['kind'] == kind]
        callers = find_callers(mirror, path, fns) if (kind == 'change' and fns and mirror) else {}
        if mine:
            c = mine[0]
            whole = kind == 'change' and (not fns or not c['functions'])   # a whole-file change claim stays whole
            c['functions'] = [] if whole else sorted(set(c['functions']) | set(fns))
            c['expires'] = exp; c['why'] = why or c['why']
            if release:
                c['release'] = release
            c.setdefault('callers', {}).update(callers)
        else:
            c = {'path': path, 'functions': fns, 'kind': kind, 'session': session, 'why': why or ('release ' + release if release else ''), 'since': iso(at),
                 'expires': exp, 'release': release, 'callers': callers}
            z = zones_for(path)
            if z:
                c['zones'] = z
                notes.append('%s carries editor zones (%s): the page builder\'s content there is in the database; check your '
                             'change against what\'s been built (decisions/0161 §9).' % (path, ', '.join(z)))
            d['claims'].append(c)
        taken.append(c)
    return {'taken': taken, 'skipped': skipped, 'notes': notes, 'freed': freed}

def release_where(d, session=None, paths=None, release=None):
    keep, gone = [], []
    for c in d['claims']:
        hit = ((session is None or c['session'] == session) and (not paths or c['path'] in paths)
               and (release is None or c.get('release') == release))
        (gone if hit else keep).append(c)
    d['claims'] = keep
    return gone


# ---------------------------------------------------------------- the live mirror: callers and signatures

def mirror_path(mirror, path):
    top, _, rest = path.partition('/')
    return os.path.join(mirror, MAP.get(top, top), rest)

def site_files(mirror):
    for top, there in MAP.items():
        base = os.path.join(mirror, there)
        for root, dirs, files in os.walk(base):
            dirs[:] = [x for x in dirs if x != '.git']
            for f in files:
                if f.endswith(('.php', '.js')):
                    p = os.path.join(root, f)
                    yield top + '/' + os.path.relpath(p, base).replace(os.sep, '/'), p

def bare(fn):
    """'LocalWords::match' or "'crawler'" -> the name to search for (None for a quoted entry)."""
    fn = fn.split('::')[-1].strip()
    return fn if re.fullmatch(r'[A-Za-z_$][\w$]*', fn) else None

def call_rx(name):
    if re.fullmatch(r'[A-Z_][A-Z0-9_]*', name):   # a constant
        return re.compile(r'(?<![\w$])' + re.escape(name) + r'(?![\w$])')
    return re.compile(r'(?<![\w$])' + re.escape(name) + r'\s*\(')

def reach(path, text):
    """How other files reach what `path` defines: ('php', class name or None) or ('js', global names it exports)."""
    if path.endswith('.php'):
        m = re.search(r'^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_]\w*)', text or '', re.M)
        return 'php', m.group(1) if m else None
    if path.endswith('.js'):
        g = set(re.findall(r'\bwindow\.([A-Za-z_$][\w$]*)\s*=', text or ''))
        g |= set(re.findall(r'^(?:var|let|const)\s+([A-Za-z_$][\w$]*)\s*=', text or '', re.M))
        return 'js', sorted(g)
    return '', None

def caller_rx(path, text, name):
    """The calls of `name` that can reach the copy `path` defines (a class's method through its class; a script's
    function through the global it exports). Returns (regex, class an instance call (->) must name in the same file);
    regex None: only the file itself can call it."""
    if re.fullmatch(r'[A-Z_][A-Z0-9_]*', name):   # a constant
        lang, owner = reach(path, text)
        if lang == 'php' and owner:
            return re.compile(r'(?<![\w$])' + re.escape(owner) + r'::' + re.escape(name) + r'(?![\w$])'), None
        return re.compile(r'(?<![\w$:>.])' + re.escape(name) + r'(?![\w$])'), None
    lang, owner = reach(path, text)
    if lang == 'php':
        if owner:   # static calls name the class; an instance call (->name) counts in a file that names the class
            return re.compile(r'(?<![\w$])' + re.escape(owner) + r'::' + re.escape(name) + r'\s*\(|(?P<inst>->)' + re.escape(name) + r'\s*\('), owner
        return re.compile(r'(?<![\w$:>.])' + re.escape(name) + r'\s*\('), None
    if lang == 'js':
        if not owner:
            return None, None
        return re.compile(r'(?<![\w$])(?:window\.)?(?:' + '|'.join(map(re.escape, owner)) + r')\.' + re.escape(name) + r'\s*\('), None
    return re.compile(r'(?<![\w$])' + re.escape(name) + r'\s*\('), None

def find_callers(mirror, path, fns, files=None):
    """{fn: [other files on the live site that call it]}, from the mirror, or from `files` ({path: text}) when given.
    Only calls that can reach this file's copy count (see caller_rx); the file itself is left out (its own claim covers it)."""
    names = {fn: bare(fn) for fn in fns}
    names = {k: v for k, v in names.items() if v}
    if not names or (files is None and not mirror):
        return {}
    if files is None:
        try:
            own = open(mirror_path(mirror, path), encoding='utf-8', errors='replace').read()
        except Exception:
            own = ''
        def texts():
            for p, full in site_files(mirror):
                try:
                    yield p, open(full, encoding='utf-8', errors='replace').read()
                except Exception:
                    continue
        it = texts()
    else:
        own = files.get(path, '')
        it = files.items()
    rxs = {fn: caller_rx(path, own, nm) for fn, nm in names.items()}
    out = {}
    for p, body in it:
        if p == path:
            continue
        for fn, (rx, cls) in rxs.items():
            if rx is None:
                continue
            for m in rx.finditer(body):
                if m.groupdict().get('inst') and not re.search(r'\b' + re.escape(cls) + r'\b', body):
                    continue   # ->name( in a file that never names the class: some other class's method
                before = body[body.rfind('\n', 0, m.start()) + 1:m.start()]
                if re.search(r'\b(function\s+&?|const\s+)$', before):
                    continue
                out.setdefault(fn, []).append(p)
                break
    return {k: sorted(v) for k, v in out.items()}

DEF_RX = re.compile(r'function\s+&?([A-Za-z_$][\w$]*)\s*\(')

def match_paren(text, i):
    """Index just past the ')' matching the '(' at text[i]; strings skipped roughly."""
    depth, q = 0, None
    while i < len(text):
        ch = text[i]
        if q:
            if ch == '\\':
                i += 2; continue
            if ch == q:
                q = None
        elif ch in '\'"`':
            q = ch
        elif ch in '([{':
            depth += 1
        elif ch in ')]}':
            depth -= 1
            if depth == 0:
                return i + 1
        i += 1
    return len(text)

def split_args(inner):
    out, depth, q, cur = [], 0, None, ''
    i = 0
    while i < len(inner):
        ch = inner[i]
        if q:
            cur += ch
            if ch == '\\' and i + 1 < len(inner):
                cur += inner[i + 1]; i += 2; continue
            if ch == q:
                q = None
        elif ch in '\'"`':
            q = ch; cur += ch
        elif ch in '([{':
            depth += 1; cur += ch
        elif ch in ')]}':
            depth -= 1; cur += ch
        elif ch == ',' and depth == 0:
            out.append(cur.strip()); cur = ''
        else:
            cur += ch
        i += 1
    if cur.strip():
        out.append(cur.strip())
    return out

def signatures(text):
    """{name: (required, max)} for each function a file defines (max None when it takes a variadic ...)."""
    out = {}
    for m in DEF_RX.finditer(text):
        open_at = m.end() - 1
        args = split_args(text[open_at + 1:match_paren(text, open_at) - 1])
        req = sum(1 for x in args if '=' not in x and '...' not in x)
        mx = None if any('...' in x for x in args) else len(args)
        out[m.group(1)] = (req, mx)
    return out

def fits(sig, n):
    req, mx = sig
    return n >= req and (mx is None or n <= mx)

def call_counts(text, name):
    """The argument count of every call to `name` in text."""
    out = []
    for m in call_rx(name).finditer(text):
        line_start = text.rfind('\n', 0, m.start()) + 1
        if re.search(r'\bfunction\s+&?$', text[line_start:m.start()]):
            continue
        open_at = m.end() - 1
        inner = text[open_at + 1:match_paren(text, open_at) - 1]
        out.append(0 if not inner.strip() else len(split_args(inner)))
    return out

HEREDOC_RX = re.compile(r'<<<[ \t]*(["\']?)([A-Za-z_]\w*)\1[ \t]*\r?\n')

def code_only(text, ext):
    """The text with comments, string contents and (PHP) inline HTML and heredocs blanked to spaces, newlines and
    length kept, so brace matching and DEF_RX see only code. Machinery ticket from move 22889: an apostrophe in a
    `// the viewer's zone` comment opened a "string" that swallowed braces, so support-ticket-console.php's
    tv_support_private_page ran to 228 and tv_support_ticket_page stopped at 202 (test_checkout_blocks_php.py)."""
    php = ext == '.php'
    out = list(text)
    n = len(text)

    def blank(a, b):
        for k in range(a, min(b, n)):
            if out[k] != '\n':
                out[k] = ' '

    i = 0
    if php:   # a .php file starts as HTML until its first <?php / <?= / <?
        j = text.find('<?')
        j = n if j < 0 else j
        blank(0, j); i = j
    while i < n:
        ch = text[i]
        two = text[i:i + 2]
        if php and two == '?>':   # back to HTML until the next open tag
            j = text.find('<?', i + 2)
            j = n if j < 0 else j
            blank(i, j); i = j; continue
        if two == '//' or (php and ch == '#' and text[i + 1:i + 2] != '['):   # a line comment (#[ is a PHP 8 attribute)
            j = i
            while j < n and text[j] != '\n' and not (php and text[j:j + 2] == '?>'):
                j += 1
            blank(i, j); i = j; continue
        if two == '/*':
            j = text.find('*/', i + 2)
            j = n if j < 0 else j + 2
            blank(i, j); i = j; continue
        if php and text.startswith('<<<', i):
            m = HEREDOC_RX.match(text, i)
            if m:
                end = re.compile(r'^[ \t]*' + m.group(2) + r'(?!\w)', re.M).search(text, m.end())
                j = n if end is None else end.end()
                blank(i, j); i = j; continue
        if ch in '\'"`':   # a string: its quotes and contents go, its escapes skipped
            j = i + 1
            while j < n and text[j] != ch:
                j += 2 if text[j] == '\\' else 1
            j = min(j + 1, n)
            blank(i, j); i = j; continue
        i += 1
    return ''.join(out)

def blocks(text, ext):
    """[(name, start_line, end_line)] for each function (1-based, inclusive), by brace matching on code_only()."""
    out = []
    if ext not in ('.php', '.js'):
        return out
    text = code_only(text, ext)
    lines_at = [0]
    for i, ch in enumerate(text):
        if ch == '\n':
            lines_at.append(i + 1)
    import bisect
    for m in DEF_RX.finditer(text):
        open_at = m.end() - 1
        after = match_paren(text, open_at)
        brace = text.find('{', after)
        semi = text.find(';', after)
        if brace < 0 or (0 <= semi < brace):
            continue   # an abstract or interface declaration
        end = match_paren(text, brace)
        out.append((m.group(1), bisect.bisect_right(lines_at, m.start()), bisect.bisect_right(lines_at, end - 1)))
    return out

ENTRY_RX = re.compile(r'^\s*([\'"])([\w./:-]+)\1\s*=>')

def changed_names(path, old, new):
    """What a file's new version does to its live version: ('add', []) when every live line is kept in order, else
    ('change', [names of the functions or entries whose live lines changed or went])."""
    import difflib
    a, b = old.splitlines(), new.splitlines()
    sm = difflib.SequenceMatcher(None, a, b, autojunk=False)
    gone = []
    for tag, i1, i2, j1, j2 in sm.get_opcodes():
        if tag in ('replace', 'delete'):
            gone += [i for i in range(i1, i2) if a[i].strip()]
    if not gone:
        return 'add', []
    ext = os.path.splitext(path)[1].lower()
    bl = blocks(old, ext)
    names = set()
    for i in gone:
        ln = i + 1
        inside = [b_ for b_ in bl if b_[1] <= ln <= b_[2]]
        if inside:
            names.add(min(inside, key=lambda x: x[2] - x[1])[0])   # the innermost
            continue
        entry = None
        tops = [len(l) - len(l.lstrip()) for l in a if ENTRY_RX.match(l)]
        for k in range(i, -1, -1):
            m = ENTRY_RX.match(a[k])
            if m and len(a[k]) - len(a[k].lstrip()) == min(tops):   # the top-level entry it sits in
                entry = "'" + m.group(2) + "'"; break
        names.add(entry if (entry and path in HOTSPOTS) else '(top)')
    return 'change', sorted(names)


# ---------------------------------------------------------------- the page tree

def page_files(route, docs=DOCS, mirror=None):
    """The files a page in site-audit/pages.md is drawn by: `/directory/` -> website/directory/index.php."""
    route = route.strip()
    rows = open(os.path.join(docs, 'site-audit', 'pages.md'), encoding='utf-8').read().splitlines()
    found = None
    for r in rows:
        if not r.startswith('| `'):
            continue
        cell = r.split('|')[1]
        for code in re.findall(r'`([^`]+)`', cell):
            if code.split('?')[0].strip() == route.split('?')[0]:
                found = cell
                break
        if found:
            break
    if not found:
        raise SystemExit('No page %s in site-audit/pages.md (the page tree). Claim its files by path instead.' % route)
    out = []
    for code in re.findall(r'`([^`]+)`', found):
        p = code.split('?')[0].strip()
        if not p.startswith('/'):
            continue
        p = p.lstrip('/')
        if p == '' or p.endswith('/'):
            p += 'index.php'
        rel = 'website/' + p
        if mirror and not os.path.exists(mirror_path(mirror, rel)):
            continue
        if rel not in out:
            out.append(rel)
    if not out:
        raise SystemExit('The page %s has no file on the live mirror. Claim its files by path instead.' % route)
    return out

def zones_for(path, docs=DOCS):
    """Editor zones on a page's file (the page tree's "Editor zones" table, decisions/0161 §9)."""
    try:
        text = open(os.path.join(docs, 'site-audit', 'pages.md'), encoding='utf-8').read()
    except Exception:
        return []
    sec = text.split('## Editor zones', 1)
    if len(sec) < 2:
        return []
    out = []
    for r in sec[1].split('\n## ', 1)[0].splitlines():
        if r.startswith('| `'):
            cells = r.split('|')
            files = re.findall(r'`([^`]+)`', cells[2]) if len(cells) > 3 else []
            if path in files:
                out += re.findall(r'`([^`]+)`', cells[1])
    return out


# ---------------------------------------------------------------- a zip: what it changes, against the claims

def zip_changes(zpath, mirror):
    """[(path, kind, names)] for each site file in the zip: new files and kept-line edits are adds."""
    out = []
    with zipfile.ZipFile(zpath) as z:
        for n in z.namelist():
            if n.endswith('/') or n == 'release.json' or n.split('/')[0] not in MAP:
                continue
            live = mirror_path(mirror, n)
            new = z.read(n)
            if not os.path.exists(live):
                out.append((n, 'add', [])); continue
            old = open(live, 'rb').read()
            if old == new:
                continue
            kind, names = changed_names(n, old.decode('utf-8', 'replace'), new.decode('utf-8', 'replace'))
            out.append((n, kind, names))
    return out

def zip_review(zpath, mirror, session, docs=DOCS, d=None, at=None, parts=None):
    """What the zip check says about claims: (blocks, warnings). parts: a list that gets (code, path, name) for each part (#2397)."""
    parts = parts if parts is not None else []
    d = d if d is not None else load(docs)
    at = at or now()
    blocks_, warns = [], []
    for path, kind, names in zip_changes(zpath, mirror):
        if path in SHARED:
            continue
        if kind == 'change':
            for c, hit in clashes(d, session, path, names, at, replaces=replaced_names(zpath)):
                if hit == ['(the whole file)'] and not c['functions']:
                    hit = names
                parts += [('claimed', path, n) for n in hit]
                blocks_.append('%s: %s is checked out for change by %s, for "%s", since %s. Build new beside old, or wait for '
                               'its release.' % (path, ', '.join(hit), c['session'], c['why'], c['since']))
            mine = [c for c in active(d, at) if c['session'] == session and c['path'] == path and c['kind'] == 'change']
            covered = any(not c['functions'] for c in mine) or set(names) <= {f for c in mine for f in c['functions']}
            if not covered:
                parts += [('unclaimed', path, n) for n in set(names) - {f for c in mine for f in c['functions']}]
                warns.append('%s: changes %s with no change claim (claim it: checkout.py claim %s::%s --change --why …)' % (
                    path, ', '.join(names), path, ','.join(n for n in names if not n.startswith('('))))
        for note in caller_notes(d, session, path, at):
            warns.append(path + ': ' + note)
    return blocks_, warns

def broken_callers(zpath, mirror, overlay):
    """§4: functions whose signature the zip changes so that a call on the (overlaid) live site no longer fits.
    Returns [(file, fn, callers)]. `overlay` is a directory laid out like the mirror with the zip's files over it."""
    out = []
    with zipfile.ZipFile(zpath) as z:
        for n in z.namelist():
            if n.endswith('/') or not n.endswith(('.php', '.js')) or n.split('/')[0] not in MAP:
                continue
            live = mirror_path(mirror, n)
            if not os.path.exists(live):
                continue
            old = signatures(open(live, encoding='utf-8', errors='replace').read())
            new = signatures(z.read(n).decode('utf-8', 'replace'))
            for fn, sig in old.items():
                if fn not in new or new[fn] == sig:
                    continue
                bad = []
                reached = set(find_callers(overlay, n, [fn]).get(fn, []))   # only calls that can reach this copy
                for p, full in site_files(overlay):
                    if p not in reached and p != n:
                        continue
                    text = open(full, encoding='utf-8', errors='replace').read()
                    if any(fits(sig, k) and not fits(new[fn], k) for k in call_counts(text, fn)):
                        bad.append(p)
                if bad:
                    out.append((n, fn, sorted(bad)))
    return out


# ---------------------------------------------------------------- commands

def cmd_claim(a):
    session = my_session(a.session)
    if not session:
        sys.exit('No session id: pass --session <id>.')
    if not a.why:
        sys.exit('Say why in one line: --why "…".')
    import ticket as ticket_rule   # no ticket, no work (Jason, 2026-12-03): a claim names its open ticket, refused before anything is written
    tid, tpend, why = ticket_rule.resolve(getattr(a, 'ticket', '') or os.environ.get('QUEUE_TICKET', ''), ticket_rule.DOCS if not getattr(a, 'local', False) else os.getcwd())
    if why:
        sys.exit('Refused (nothing was claimed): ' + why + ' Name it with --ticket <id>.')
    a.why = ('#%d · ' % tid if tid else 'pending "%s" · ' % tpend[:60]) + a.why
    kind = 'change' if a.change else 'add'
    items = []
    for spec in a.paths:
        path, fns = split(spec)
        items.append((path, fns, kind))
    if a.page:
        for p in page_files(a.page, mirror=a.mirror):
            items.append((p, [], 'add'))   # a page's own files, as add (decisions/0161 §2), unless --change names functions
    if not items:
        sys.exit('Name a file (path[::function]) or --page <route>.')
    # #2061 (Jason's move 14443): a clash with a holder whose work isn't active releases that claim first, said on both tickets
    res = save(lambda d: take(d, session, items, a.why, a.release or '', a.mirror, free={'by': os.environ.get('PM_AS') or session}),
               'Check-out: %s claims %s (%s)' % (session, ', '.join(i[0] for i in items)[:120], kind), a)
    for c in res.get('freed') or []:
        print('Released (its holder\'s work isn\'t active: %s): %s' % (c['freed_why'], describe(c)))
    if res.get('freed') and not getattr(a, 'local', False):
        record_freed(res['freed'], session, tid or '')
    if res.get('refused'):
        print('Refused (nothing was claimed):')
        for r in res['refused']:
            print('  ' + r)
        sys.exit(1)
    for c in res['taken']:
        print('Claimed: ' + describe(c))
        for fn, files in (c.get('callers') or {}).items():
            print('  %s is called on the live site by %d file(s): %s' % (fn, len(files), ', '.join(files[:8]) + (' …' if len(files) > 8 else '')))
    for s in res['skipped']:
        print('Not claimed: ' + s)
    for n in res['notes']:
        print('Note: ' + n)

def cmd_release(a):
    session = my_session(a.session)
    def apply(d):
        return release_where(d, session=session, paths=set(p.lstrip('/') for p in a.paths) or None, release=a.release)
    gone = save(apply, 'Check-in: %s releases %s' % (session, ', '.join(a.paths) or a.release or 'its claims'), a)
    print('Released %d claim(s).' % len(gone or []))
    for c in gone or []:
        print('  ' + describe(c))

def cmd_renew(a):
    session = my_session(a.session)
    def apply(d):
        exp = iso(now() + datetime.timedelta(hours=HOURS))
        mine = [c for c in d['claims'] if c['session'] == session and parse(c['expires']) > now()]
        for c in mine:
            c['expires'] = exp
        return mine
    mine = save(apply, 'Check-out: %s renews its claims' % session, a)
    print('Renewed %d claim(s) for 4 hours.' % len(mine or []))

def cmd_list(a):
    d = load(a=a)
    at = now()
    live = active(d, at)
    late = [c for c in d['claims'] if c not in live]
    if a.json:
        print(json.dumps({'claims': live, 'lapsed': late + d['lapsed']}, indent=1)); return
    if not live:
        print('Nothing is checked out.')
    for c in sorted(live, key=lambda c: c['since']):
        left = parse(c['expires']) - at
        print(('NEAR EXPIRY ' if left < datetime.timedelta(minutes=30) else '') + describe(c))
    for c in late + d['lapsed'][:10]:
        print('lapsed: ' + describe(c))

def cmd_expire(a):
    gone = save(lambda d: lapse(d), 'Check-out: lapsed claims reported', a)
    print('%d claim(s) lapsed.' % len(gone or []))
    for c in gone or []:
        print('  lapsed: ' + describe(c))

def stem(name):
    """Pure (support key sm-claims-on-live, moves 724, 1159): a release's name without '.zip': claims carry it either way."""
    n = os.path.basename(str(name or '').strip())
    return n[:-4] if n.endswith('.zip') else n


def delivery_records(docs=DOCS):
    """{stem: delivery record} from main's deliveries/*.json (origin/main, read through git, so a sparse checkout without deliveries/ still
    sees them: why release-live said "Nothing to release" while #923 and #924 were live), with the working copy's files over them."""
    out = {}
    r = subprocess.run(['git', '-C', docs, 'ls-tree', 'origin/main', 'deliveries/'], capture_output=True, text=True)
    blobs = [(ln.split('\t', 1)[1], ln.split()[2]) for ln in r.stdout.splitlines()
             if r.returncode == 0 and '\t' in ln and ln.split()[1] == 'blob' and ln.endswith('.json')]
    if blobs:
        b = subprocess.run(['git', '-C', docs, 'cat-file', '--batch'], input='\n'.join(sha for _, sha in blobs) + '\n',
                           capture_output=True, text=True)
        body, i = b.stdout if b.returncode == 0 else '', 0
        for path, _ in blobs:
            j = body.find('\n', i)
            if j < 0:
                break
            head = body[i:j].split()
            size = int(head[2]) if len(head) == 3 and head[1] == 'blob' else 0
            text, i = body[j + 1:j + 1 + size], j + 1 + size + 1
            try:
                out[stem(path[:-5])] = json.loads(text)
            except ValueError:
                pass
    for p in glob.glob(os.path.join(docs, 'deliveries', '*.json')):
        try:
            out[stem(os.path.basename(p)[:-5])] = json.load(open(p))
        except Exception:
            continue
    return out


def live_releases(docs=DOCS):
    """Zip names (with and without .zip) the delivery log shows live."""
    out = set()
    for name, d in delivery_records(docs).items():
        if isinstance(d, dict) and d.get('status') in ('live', 'replaced'):
            z = d.get('zip') or name + '.zip'
            out |= {z, stem(z), name, name + '.zip'}
    return out

# sm-claims-on-live (move 3787): release-send's own commit for a release moves releases/handover/<stem>.zip into releases/inbox/ and names
# its builder ("Handover: {...}"); main keeps it after the site takes the zip from the inbox, and it is the one place the builder is named.
SENT_SUBJECT = 'Release %s.zip: sent by release-send.yml'
# CTO Tier 4 No-go (move 3940): only a commit that adds releases/inbox/<stem>.zip counts (the log is path-limited, renames off so the
# handover -> inbox move reads as an add), and its whole subject must be the exact form release-send writes: a commit that only quotes
# the subject (or spoofs it without adding the zip) can neither release another session's claims nor shadow the real send (#963/#965).
SENT_RE = r'Release %s\.zip: sent by release-send\.yml for #[^\s()]+ \(handover sha256 ([0-9a-f]{16})\)'
HANDOVER_LINE = re.compile(r'^Handover: (\{.*\})\s*$', re.M)
_SENT, _DEEPENED = {}, set()


def handover_session(body):
    """Pure: the builder session a release-send commit's "Handover: {...}" line names, or ''."""
    m = HANDOVER_LINE.search(str(body or ''))
    try:
        return str(json.loads(m.group(1)).get('session') or '') if m else ''
    except (ValueError, AttributeError):
        return ''


def release_commit(name, docs=DOCS, zsha=''):
    """(sha, builder session) of release-send's commit on origin/main for release `name`: the newest commit that adds
    releases/inbox/<stem>.zip with release-send's exact subject (with zsha, the one whose handover sha256 starts with it), or ('', '').
    A shallow clone is deepened once when it isn't found (claims-on-live fetches 50 commits).
    Its builder: the commit's Handover line, else the handover json its parent held. Never raises."""
    s = stem(name)
    key = (os.path.abspath(docs), s, zsha[:16])
    if key in _SENT:
        return _SENT[key]
    subject = re.compile(r'\A' + (SENT_RE % re.escape(s)) + r'\Z')
    args = ['log', 'origin/main', '--no-renames', '--diff-filter=A', '--format=%x01%H%x00%B', '--', 'releases/inbox/%s.zip' % s]
    sha = body = ''
    for attempt in (0, 1):
        rc, out, _ = git(*args, docs=docs)
        for rec in (out or '').split('\x01') if rc == 0 else []:
            h, _, b = rec.partition('\x00')
            m = subject.match(b.split('\n', 1)[0].strip())
            if h.strip() and m and (not zsha or m.group(1) == zsha[:16].lower()):
                sha, body = h.strip(), b
                break
        if sha:
            break
        if attempt or os.path.abspath(docs) in _DEEPENED or git('rev-parse', '--is-shallow-repository', docs=docs)[1] != 'true':
            break
        _DEEPENED.add(os.path.abspath(docs))
        git('fetch', '-q', '--deepen=3000', 'origin', 'main', docs=docs)
    who = handover_session(body) if sha else ''
    if sha and not who:
        rc, txt, _ = git('show', '%s^:releases/handover/%s.json' % (sha, s), docs=docs)
        try:
            who = str(json.loads(txt).get('session') or '') if rc == 0 else ''
        except (ValueError, AttributeError):
            who = ''
    _SENT[key] = (sha, who) if sha else ('', '')
    return _SENT[key]


def _when(text):
    """A claim's 'since' or a delivery's 'recorded' ("2027-01-01 14:11 UTC") as a UTC datetime, or None."""
    t = str(text or '').strip().replace(' UTC', '').replace('T', ' ').rstrip('Z')
    for fmt in ('%Y-%m-%d %H:%M:%S', '%Y-%m-%d %H:%M'):
        try:
            return datetime.datetime.strptime(t[:19] if fmt.endswith('%S') else t[:16], fmt)
        except ValueError:
            continue
    return None


def builder_claims(claims, records, docs=DOCS):
    """sm-claims-on-live (move 3787): the claims with no release that a live release's builder took on its files before it was sent: the
    builder named by release-send's commit (handover session), whatever that session's state (archived or not). records: {stem: delivery
    record}; only Live and byte-checked ones count. #965 (2027-01-01): SupportRun.php::inFlight and FAQ 0115, taken 13:43-13:45 by the #572
    builder, sent 14:11, live 14:11, held until a hand release at 15:33, because sent_by() read only the Work queue's release moves."""
    live = {}
    for s, r in records.items():
        files = r.get('files') if isinstance(r, dict) and isinstance(r.get('files'), dict) else {}
        if r.get('status') == 'live' and files and all((v or {}).get('live') for v in files.values()):
            live[stem(r.get('zip') or s)] = (set(files), _when(r.get('recorded')))
    out = []
    for c in claims:
        if c.get('release') or not c.get('session'):
            continue
        since = _when(c.get('since'))
        for s, (files, sent) in live.items():
            if c.get('path') in files and (not (since and sent) or since <= sent) and release_commit(s, docs)[1] == c['session']:
                out.append(c)
                break
    return out


def release_live(d, docs=DOCS, only=None):
    """Release every claim whose release is live, and report lapsed ones. Returns (released, lapsed). #2061 (move 14443): a claim
    taken with no --release goes too once a zip its session sent, carrying that file, is Live and byte-checked (#722's TeamRunner.php).
    sm-claims-on-live: a claim's release matches with or without '.zip'. only (the stems the claims-on-live push's commit text names) never
    releases anything by itself: a claim goes only when main's delivery record for its release is live (Release & QA, move 1180).
    Move 3787: and its builder's claims with no release on its files (builder_claims), the builder read from release-send's commit."""
    live = {stem(z) for z in live_releases(docs)}
    gone = [c for c in d['claims'] if (c.get('release') and stem(c['release']) in live) or
            (not c.get('release') and holder(c, docs, run_state=lambda _r: None)[1].endswith('is Live and byte-checked'))]
    mine = builder_claims([c for c in d['claims'] if c not in gone], delivery_records(docs), docs)
    gone += [c for c in mine if c not in gone]
    d['claims'] = [c for c in d['claims'] if c not in gone]
    return gone, lapse(d)


# The site's commit when a delivery goes Live and every file byte-matches (SupportQueue's sync; support-live-read.yml listens to the same push).
LIVE_COMMIT = re.compile(r'^Delivery (\S+?)(?:\.zip)?: live \(release #\d+, byte-checked\)', re.M)


def live_commit_names(messages):
    """Pure: the release stems named by "Delivery <name>: live (release #N, byte-checked)" lines in commit messages."""
    return sorted({stem(m) for text in messages for m in LIVE_COMMIT.findall(str(text or ''))})


def release_run(d, run_id):
    """#2061 (move 14443): every claim a PM run's sessions hold ("Builder (pm-run <id>, group G)", "Project Manager (pm-run <id>)") is
    released at the run's end: its zip, if it sent one, is in releases/inbox and the zip check guards its files while in flight."""
    gone = [c for c in d['claims'] if (RUN.search(c.get('session') or '') or [None, None])[1] == str(run_id)]
    d['claims'] = [c for c in d['claims'] if c not in gone]
    return gone


def cmd_release_run(a):
    gone = save(lambda d: release_run(d, a.run), 'Check-in: pm-run %s ended, its claims released' % a.run, a)
    print('Released %d claim(s) at the end of pm-run %s.' % (len(gone or []), a.run))
    for c in gone or []:
        print('  ' + describe(c))


def cmd_holder(a):
    """The PM's check of who holds a file and whether their work is active (JSON lines: path, session, ticket, active, why)."""
    d = load(a=a)
    path, fns = split(a.spec)
    for c, hit in clashes(d, my_session(a.session) or '-', path, fns or [], now()):
        live, why = holder(c)
        print(json.dumps({'path': c['path'], 'session': c['session'], 'ticket': claim_ticket(c), 'active': live, 'why': why}))

def cmd_release_live(a, docs=DOCS):
    only = []
    if getattr(a, 'push', None):   # the claims-on-live workflow: the Live delivery commits in this push (before..after)
        before, after = a.push
        rng = after if not before.strip('0') else '%s..%s' % (before, after)
        rc, out, _ = git('log', '--format=%B%x00', rng, docs=docs)
        if rc != 0:   # the push's first commit isn't in this clone: read its head commit
            _, out, _ = git('log', '-n', '1', '--format=%B%x00', after, docs=docs)
        only = live_commit_names(out.split('\x00'))
        if not only:
            print('No Live delivery commit in this push.')
            return
        print('Live in this push: ' + ', '.join(only))
    res = save(lambda d: release_live(d, docs, only=only), 'Check-in: claims of releases now live' + (' (%s)' % ', '.join(only) if only else ''), a, docs)
    gone, late = res
    for c in gone:
        print('Released (live): ' + describe(c))
    for c in late:
        print('Lapsed: ' + describe(c))
    if not gone and not late:
        print('Nothing to release.')

def cmd_callers(a):
    path, fns = split(a.spec)
    for fn, files in find_callers(a.mirror, path, fns).items():
        print('%s: %d file(s)' % (fn, len(files)))
        for f in files:
            print('  ' + f)

def main(argv=None):
    ap = argparse.ArgumentParser(description='Check-out for site files (decisions/0161).')
    sp = ap.add_subparsers(dest='cmd', required=True)
    c = sp.add_parser('claim'); c.add_argument('paths', nargs='*')
    g = c.add_mutually_exclusive_group(required=True); g.add_argument('--add', action='store_true'); g.add_argument('--change', action='store_true')
    c.add_argument('--why', required=True); c.add_argument('--page'); c.add_argument('--mirror'); c.add_argument('--release')
    c.add_argument('--ticket', default='', help='the Work-queue ticket this claim is for: its id (or, while its id is pending, its exact title); no ticket, no work (Jason, 2026-12-03)')
    r = sp.add_parser('release'); r.add_argument('paths', nargs='*'); r.add_argument('--release')
    sp.add_parser('renew'); l = sp.add_parser('list'); l.add_argument('--json', action='store_true')
    sp.add_parser('expire')
    rl = sp.add_parser('release-live')
    rl.add_argument('--push', nargs=2, metavar=('BEFORE', 'AFTER'), help='the claims-on-live workflow: only when this push holds a Live delivery commit')
    rr = sp.add_parser('release-run'); rr.add_argument('run')
    h = sp.add_parser('holder'); h.add_argument('spec')
    k = sp.add_parser('callers'); k.add_argument('spec'); k.add_argument('--mirror', required=True)
    for p in sp.choices.values():
        p.add_argument('--session'); p.add_argument('--local', action='store_true', help='the working copy, not main (tests)')
    a = ap.parse_args(argv)
    {'claim': cmd_claim, 'release': cmd_release, 'renew': cmd_renew, 'list': cmd_list, 'expire': cmd_expire,
     'release-live': cmd_release_live, 'callers': cmd_callers, 'release-run': cmd_release_run, 'holder': cmd_holder}[a.cmd](a)

if __name__ == '__main__':
    main()
