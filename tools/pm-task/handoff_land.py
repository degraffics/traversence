#!/usr/bin/env python3
"""An apply call's output, handed over the reviewed way by the pusher job (sm-agent-job-split release 2; the CTO's condition, move 3609).

pm-task.yml's task job and pm-run-deliver.yml's deliver job run an agent with contents: read only. What the agent built leaves the job as
data in its sealed hand-off (.github/actions/agent-handoff): a git bundle of its local branches (files/lander/lander.bundle), the zip send.py wrote and
its delivery record when nobody committed them (files/releases/inbox/, files/deliveries/), and the tests it wrote or changed
(files/tools/<area>-tests/). The land job (our code only, never the agent; GITHUB_TOKEN, never the records-writer app's token) runs:

    python3 tools/pm-task/handoff_land.py --dir <the opened hand-off> --tickets "<the call's Work tickets>" --call <call id>

- The bundle is untrusted input. Its refs are checked before anything is fetched: only refs/heads/claude/* and refs/heads/pm-task-*
  (git check-ref-format), so a bundle that moves main, HEAD, a tag or any other ref is refused whole, and nothing of it is pushed.
  Its commits are fetched into refs/agent/* with hooks off; nothing from it is checked out or run. Its files are only read as blobs.
- A branch that changes only tooling (tools/, workers/, .github/ but never .github/workflows/ or .github/actions/, as land.py's tools-only rule; the CTO's
  follow-up, move 3879: the agent jobs' own actions are workflow code) is pushed
  under its own name, never forced, and a PR into main is opened for it (never merged here: release-send's reviewed step merges it once
  Release & QA's Go is on its head). A branch that changes releases/inbox/, releases/handover/ or deliveries/ is never pushed: its zip
  goes out as a handover. Any other branch is refused.
- The call's one release zip (from the hand-off's files, or added on a branch) goes out as a handover on claude/handover-<stem>, made
  from main: releases/handover/<stem>.zip and <stem>.json (ticket, note, session, team_ticket), with its tests, on a PR for release-send's
  gates (#2383). Its release.json's team_ticket must be one of the call's own tickets; its note is the delivery record's (it must end
  "built on Sync: YYYY-MM-DD HH:MM UTC"); its session is the call's (call_session()).
- Nothing is written to main: every push's destination is checked against REF_OK right before it (push()).

The call's start, before the agent (the PM's and Release & QA's condition on PR #3167, so an agent-built handover passes release-send's
builder check exactly as a session's does): a job of our code with the writer's token runs

    python3 tools/pm-task/handoff_land.py start --tickets "<the call's Work tickets>" --call <call id>

It finds the support ticket linked to the call's first Work ticket that has one (support_move.find, main's moves), records the build's
start there as the call's session (role "Builder (agent call <call>)", session call_session(call), from the dispatch, never the agent's
words) and outputs support=<n>. The lander is given that number (--support) and hands over only a zip whose release.json names it.

Outputs (GITHUB_OUTPUT): zip, landed ('' always: a handover lands only when release-send merges it), why, line, branch, pr.
Exit 0 handed over or nothing to hand over, 1 refused. Tests: tools/workflow-tests/test_agent_job_split.py (Lander).
"""
import argparse, io, json, os, re, shutil, subprocess, sys, tempfile, zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import land   # noqa: E402  (GH, git, out, outside, workflows: the same rules as the lander it replaces)

REF_OK = re.compile(r'refs/heads/(?:claude/|pm-task-)[A-Za-z0-9._-][A-Za-z0-9._/-]{0,150}')
INBOX, HANDOVER, DELIV = 'releases/inbox/', 'releases/handover/', 'deliveries/'
RELEASE_PATHS = (INBOX, HANDOVER, DELIV)
ACTIONS = '.github/actions/'   # the CTO's follow-up (move 3879): the workflows' own actions (agent-handoff, agent-land) run as workflow code
ZIP = re.compile(r'releases/inbox/([A-Za-z0-9._-]{1,120})\.zip')
TESTS = re.compile(r'tools/[\w-]+-tests/[A-Za-z0-9._/-]{1,200}')
NOTE_END = re.compile(r'built on Sync: \d{4}-\d{2}-\d{2} \d{2}:\d{2} UTC\.?')
MAX_BYTES = 30 * 1024 * 1024
ENV = dict(os.environ, GIT_CONFIG_NOSYSTEM='1')


def git(*a, cwd='.', check=True, raw=False):
    p = subprocess.run(['git', '-c', 'core.hooksPath=/dev/null'] + list(a), cwd=cwd, capture_output=True, env=ENV)
    if check and p.returncode != 0:
        raise RuntimeError('git %s: %s' % (' '.join(a[:2]), (p.stderr or p.stdout).decode('utf-8', 'replace').strip()[:300]))
    return p.stdout if raw else p.stdout.decode('utf-8', 'replace').strip()


def ref_problem(ref):
    """Pure but for git check-ref-format: '' when the bundle may carry this ref."""
    if not REF_OK.fullmatch(ref or '') or '..' in ref or '//' in ref or ref.endswith(('/', '.lock', '.')) or '@{' in ref:
        return 'it carries %s: an agent job hands over only claude/* and pm-task-* branches (never main, HEAD, a tag or another ref)' % (ref or '?')[:120]
    if subprocess.run(['git', 'check-ref-format', ref], capture_output=True).returncode != 0:
        return 'it carries %s, which is not a valid branch name' % ref[:120]
    return ''


def bundle_heads(path, cwd='.'):
    """[(sha, ref)] of a bundle, read with git bundle list-heads (no object is fetched yet)."""
    heads = []
    for line in git('bundle', 'list-heads', path, cwd=cwd).splitlines():
        parts = line.split(' ', 1)
        if len(parts) != 2 or not re.fullmatch(r'[0-9a-f]{40,64}', parts[0]):
            raise RuntimeError('the bundle lists a head git can\'t read')
        heads.append((parts[0], parts[1]))
    return heads


def bundle_problem(heads):
    """Pure: '' when every ref is one the agent may hand over, else why the whole bundle is refused."""
    if len(heads) > 20:
        return 'it carries %d refs (at most 20)' % len(heads)
    for _, ref in heads:
        why = ref_problem(ref)
        if why:
            return why
    return ''


def kind_of(paths):
    """Pure: ('release', zipnames) for a branch carrying a release (it changes releases/inbox/, releases/handover/ or deliveries/),
    ('tooling', []) for a tools-only branch, ('refused', why) for any other."""
    if not paths:
        return 'refused', 'it changes nothing'
    if any(p.startswith(RELEASE_PATHS) for p in paths):
        return 'release', sorted(m.group(1) + '.zip' for p in paths for m in [ZIP.fullmatch(p)] if m)
    bad = land.outside(paths) + land.workflows(paths) + sorted(p for p in paths if p.startswith(ACTIONS))
    if bad:
        return 'refused', 'it changes %s: a branch changes only tools/, workers/ or .github/ (never a workflow or an action); a site file goes out as a release' % ', '.join(bad[:5])
    return 'tooling', []


def call_session(call):
    """Pure: the handover's session for an agent call (release_send.SESSION: session_ and 8-64 letters or digits)."""
    s = re.sub(r'[^A-Za-z0-9]', '', str(call or ''))[:56]
    return 'session_call' + (s or 'unknown').ljust(8, '0')


def delivery_note(raw):
    """Pure: the handover's note from the delivery record (deliveries.py adds " Sent through git (releases/inbox).")."""
    try:
        note = str((json.loads(raw or b'{}') or {}).get('note') or '')
    except (ValueError, AttributeError):
        return ''
    m = list(NOTE_END.finditer(note))
    return ' '.join(note[:m[-1].end()].split())[-600:] if m else ''


def handover_json(zb, note, tickets, call, support=''):
    """Pure: (the handover json, '') or (None, why). The zip is read as data: its release.json only. support: the call's support ticket,
    where its start is recorded (start()); the handover names it, or it is refused."""
    try:
        with zipfile.ZipFile(io.BytesIO(zb)) as z:
            plan = json.loads(z.read('release.json'))
    except (ValueError, KeyError, zipfile.BadZipFile):
        return None, 'its zip or its release.json can\'t be read'
    if not isinstance(plan, dict):
        return None, 'its release.json is not an object'
    tt, t = plan.get('team_ticket'), plan.get('ticket')
    if str(tt) not in [str(x) for x in tickets]:
        return None, 'its release.json names team_ticket %r, not one of this call\'s tickets (%s)' % (str(tt)[:20], ', '.join(map(str, tickets)) or 'none')
    if not isinstance(t, int) or isinstance(t, bool) or t <= 0:
        return None, 'its release.json names no ticket number'
    if not str(support or '').isdigit():
        return None, 'no support ticket links this call\'s tickets, so no start was recorded for it (release-send would refuse its builder)'
    if t != int(support):
        return None, 'its release.json names ticket %d, not this call\'s support ticket #%s (where its start is recorded)' % (t, support)
    if not note:
        return None, 'its delivery record\'s note does not end "built on Sync: YYYY-MM-DD HH:MM UTC" (send.py --note)'
    return {'ticket': t, 'note': note, 'session': call_session(call), 'team_ticket': int(tt)}, ''


def push(sha, branch, cwd='.'):
    """Push a commit to a claude/ or pm-task- branch, never forced; every other destination is refused here, whoever asks."""
    ref = 'refs/heads/' + branch
    why = ref_problem(ref)
    if why:
        raise RuntimeError('refused to push: ' + why)
    git('push', 'origin', '%s:%s' % (sha, ref), cwd=cwd)


def changed(base, tip, cwd='.'):
    return [p for p in git('diff', '--name-only', '--no-renames', base, tip, cwd=cwd).splitlines() if p]


def pr_of(gh, branch, title, body):
    pr = gh.pr_for_branch(branch)
    if pr:
        return pr.get('number')
    ok, pr = gh.open_pr(branch, title, body)
    if not ok:
        raise RuntimeError('the PR for %s was not opened: %s' % (branch, str(pr.get('message') or pr)[:200]))
    return pr.get('number')


def collect(folder):
    """The hand-off's loose files: ({zipname: bytes}, {stem: delivery record bytes}, {test path: bytes}); symlinks and odd names skipped."""
    zips, recs, tests = {}, {}, {}
    root = os.path.join(folder, 'files')
    for dp, dns, fns in os.walk(root):
        dns[:] = [d for d in dns if not os.path.islink(os.path.join(dp, d))]
        for fn in fns:
            full = os.path.join(dp, fn)
            rel = os.path.relpath(full, root).replace(os.sep, '/')
            if os.path.islink(full) or not os.path.isfile(full) or os.path.getsize(full) > MAX_BYTES:
                continue
            data = open(full, 'rb').read()
            m = ZIP.fullmatch(rel)
            if m:
                zips[fn] = data
            elif re.fullmatch(r'deliveries/[A-Za-z0-9._-]{1,120}\.json', rel):
                recs[fn[:-5]] = data
            elif TESTS.fullmatch(rel) and '..' not in rel:
                tests[rel] = data
    return zips, recs, tests


def support_ticket(moves, tickets):
    """Pure: the support ticket linked to the first of the call's Work tickets that has one (support_move.find), as a string; '' when none."""
    sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
    import support_move
    for w in tickets:
        for n, _ in support_move.find({'moves': moves}, '', int(w)):
            if n:
                return str(n)
    return ''


def start_argv(support, call, run_url=''):
    """Pure: the start record of an agent call, on its support ticket, as its own session (from the dispatch)."""
    sess = call_session(call)
    return [sys.executable, os.path.join(HERE, '..', 'page-audit', 'support_move.py'), 'record', 'start', '--ticket', str(support),
            '--role', 'Builder (agent call)', '--session', sess, '--self', sess, '--context', '0',
            '--note', 'Agent call %s starts the build (sm-agent-job-split: its handover names this session). %s' % (call or '?', run_url)]


def start(tickets, call, cwd='.', run_url=''):
    """Records the call's start on its support ticket (main's moves read first). -> (support ticket or '', why)."""
    sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
    import support_gates
    git('fetch', '-q', 'origin', 'main', cwd=cwd, check=False)
    t = support_ticket(support_gates.read_main(cwd), tickets)
    if not t:
        return '', 'no support ticket links Work ticket(s) %s: no start recorded, and a handover will be refused' % (', '.join(tickets) or 'none')
    p = subprocess.run(start_argv(t, call, run_url), cwd=cwd, capture_output=True, text=True, env=dict(os.environ, CLAUDE_CODE_REMOTE_SESSION_ID=''))
    if p.returncode != 0:
        return '', 'the start on #%s was refused: %s' % (t, (p.stderr or p.stdout).strip()[-300:])
    return t, ''


def run(folder, tickets, call, gh, cwd='.', run_url='', support=''):
    """-> (ok, facts): facts {zip, why, line, branch, pr}."""
    facts = {'zip': '', 'why': '', 'line': '', 'branch': '', 'pr': ''}
    git('fetch', '-q', 'origin', 'main', cwd=cwd)
    zips, recs, tests = collect(folder)
    opened = []
    bundle = os.path.join(folder, 'files', 'lander', 'lander.bundle')
    if os.path.isfile(bundle) and not os.path.islink(bundle):
        heads = bundle_heads(bundle, cwd)
        why = bundle_problem(heads)
        if why:
            return False, dict(facts, why='the agent\'s bundle is refused: ' + why, line='not landed on main: the agent\'s bundle is refused: ' + why)
        for sha, ref in heads:   # quarantined: fetched under refs/agent/, never checked out
            git('fetch', '-q', '--no-tags', bundle, '+%s:refs/agent/%s' % (ref, ref[len('refs/heads/'):]), cwd=cwd)
        for sha, ref in heads:
            b = ref[len('refs/heads/'):]
            base = git('merge-base', 'origin/main', sha, cwd=cwd, check=False) or 'origin/main'
            paths = changed(base, sha, cwd)
            kind, what = kind_of(paths)
            if kind == 'refused':
                return False, dict(facts, why='branch %s is refused: %s' % (b, what), line='not landed on main: branch %s is refused: %s' % (b, what))
            if kind == 'release':
                for z in what:
                    zips.setdefault(z, git('show', '%s:%s%s' % (sha, INBOX, z), cwd=cwd, raw=True))
                    st = z[:-4]
                    if st not in recs:
                        recs[st] = git('show', '%s:%s%s.json' % (sha, DELIV, st), cwd=cwd, check=False, raw=True)
                for p in paths:
                    if TESTS.fullmatch(p) and '..' not in p:
                        blob = git('show', '%s:%s' % (sha, p), cwd=cwd, check=False, raw=True)
                        if blob:
                            tests.setdefault(p, blob)
                continue
            push(sha, b, cwd)
            n = pr_of(gh, b, 'Tools-only change from %s (handed over for review)' % (call or 'an agent call'),
                      'An agent call\'s tools-only branch, pushed by its land job (sm-agent-job-split; the CTO\'s condition, move 3609). '
                      'It lands only through review: release-send merges it once Release & QA records a Go on its head. %s' % run_url)
            opened.append((b, n))
    if len(zips) > 1:
        why = 'it sent %d zips (%s): one release a call' % (len(zips), ', '.join(sorted(zips))[:200])
        return False, dict(facts, why=why, line='not landed on main: ' + why)
    if zips:
        (zname, zb), = zips.items()
        stem = zname[:-4]
        facts['zip'] = zname
        ho, why = handover_json(zb, delivery_note(recs.get(stem)), tickets, call, support)
        if why:
            return False, dict(facts, why=why, line='not landed on main: %s: %s' % (zname, why))
        b = 'claude/handover-' + stem
        wt = tempfile.mkdtemp(prefix='handover-')
        try:
            git('worktree', 'add', '-q', '--detach', wt, 'origin/main', cwd=cwd)
            files = {HANDOVER + zname: zb, HANDOVER + stem + '.json': (json.dumps(ho, indent=1) + '\n').encode()}
            files.update(tests)
            for p, data in files.items():
                os.makedirs(os.path.dirname(os.path.join(wt, p)), exist_ok=True)
                with open(os.path.join(wt, p), 'wb') as f:
                    f.write(data)
            git('add', '--', *files, cwd=wt)
            git('-c', 'user.name=PM task call', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com', 'commit', '-q',
                '-m', 'Handover %s from %s (sm-agent-job-split): for release-send\'s gates' % (zname, call or 'an agent call'), cwd=wt)
            push(git('rev-parse', 'HEAD', cwd=wt), b, cwd)
        finally:
            git('worktree', 'remove', '--force', wt, cwd=cwd, check=False)
            shutil.rmtree(wt, ignore_errors=True)
        n = pr_of(gh, b, 'Release %s (handover from %s)' % (zname, call or 'an agent call'),
                  'An agent call\'s release, handed over by its land job (sm-agent-job-split; the CTO\'s condition, move 3609): release-send '
                  'sends and merges it once every gate on ticket %s is Go on its zip. %s' % (ho['ticket'], run_url))
        opened.append((b, n))
    if not opened:
        return True, dict(facts, why='nothing to hand over')
    line = 'handed over for review: ' + '; '.join('PR #%s (%s)' % (n, b) for b, n in opened)
    return True, dict(facts, why=line, line=line, branch=opened[-1][0], pr=str(opened[-1][1] or ''))


def main(argv=None):
    if argv is None:
        argv = sys.argv[1:]
    if argv[:1] == ['start']:
        b = argparse.ArgumentParser(prog='handoff_land.py start')
        b.add_argument('--tickets', default=''); b.add_argument('--call', default=''); b.add_argument('--run-url', default='')
        b = b.parse_args(argv[1:])
        t, why = start(re.findall(r'\d{1,9}', b.tickets), b.call, run_url=b.run_url)
        print(('Started on #%s' % t) if t else ('::warning::' + why))
        land.out(support=t, why=why)
        return 0
    a = argparse.ArgumentParser(description='Hand an agent call\'s output over the reviewed way.')
    a.add_argument('--dir', required=True)
    a.add_argument('--support', default='', help='the call\'s support ticket, from start (its output support)')
    a.add_argument('--tickets', default='')
    a.add_argument('--call', default='')
    a.add_argument('--repo', default=os.environ.get('GITHUB_REPOSITORY', 'degraffics/traversence'))
    a.add_argument('--run-url', default='')
    a = a.parse_args(argv)
    tickets = re.findall(r'\d{1,9}', a.tickets)
    try:
        ok, facts = run(a.dir, tickets, a.call, land.GH(a.repo), run_url=a.run_url, support=a.support)
    except (RuntimeError, OSError, subprocess.CalledProcessError) as e:
        ok, facts = False, {'zip': '', 'why': str(e)[:300], 'line': 'not landed on main: ' + str(e)[:300], 'branch': '', 'pr': ''}
    print(('Handed over: ' if ok else 'Refused: ') + (facts['why'] or ''))
    land.out(zip=facts['zip'], landed='', why=facts['why'], line=facts['line'], branch=facts['branch'], pr=facts['pr'])
    return 0 if ok else 1


if __name__ == '__main__':
    sys.exit(main())
