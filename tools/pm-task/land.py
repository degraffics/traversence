#!/usr/bin/env python3
"""An apply call's release, landed on main by code (#628; R2: work counts only once it is in main; R0: code does the routine work).

    python3 tools/pm-task/land.py <zip>           # land the PR (or the committed branch) that carries releases/inbox/<zip>
    python3 tools/pm-task/land.py --from-call     # pm-task.yml: the zip this call named on its ticket (env AS), landed if it isn't yet

Call 21-261210163003 posted "done · … zip sent, PR #2175 open to merge": the PR conflicted on the generated deliveries/README.md
because main moved meanwhile, and nothing reached releases/inbox until the CEO merged it by hand. So:
- the release reaches main through its PR, merged here (as claude[bot] merged #2149 and #2120);
- when the PR can't merge, its branch is rebuilt on main: main's copy of every generated file (deliveries/README.md, other
  zips' delivery records) is kept, the branch's own files are put back on top, and deliveries/README.md is regenerated with
  deliveries.py; a file both changed that isn't generated is a real conflict and is refused, never guessed;
- a zip send.py wrote that nobody committed (only in the job's working tree) is committed with its delivery record on
  claude/<zip stem>, made from main, and landed the same way (#1032, help plan G33), with the new or changed tests under
  tools/*-tests/ the session left beside it, so the staging look finds the test its Done when names (#2067 r2h);
- a zip whose ticket's Done when ("<name>-test passes", a tools/…-tests/ path) or release.json names a test that the commit being
  landed doesn't hold is refused, naming the test: the refusal is the builder's result ("not landed on main: …"), never a
  withdrawal on staging (#2067 r2i; #677, #678);
- "Landed" only when main's history has releases/inbox/<zip> (the site deletes the zip from the inbox once it takes it, so
  the history, not the folder, is the proof). Otherwise "Refused: <why>". Exit 0 landed, 1 refused.

A tools-only call (#1136; decisions/0182 §2.1–2.2, note of 2026-12-11) names no zip: its ticket's plan names only this repository's
tooling, and the session committed its change on the branch pm-task-<call>. --from-call lands that branch the same way (its PR
opened and merged here), but only when every file it changes is under tools/ or .github/ (anything else reaches the site through
a release, never this way), and a branch that doesn't merge is refused, never rebuilt. A branch that changes a workflow file is
refused (the run's GitHub App can't push one; a session lands it), and a branch made before main changed a workflow file has its own
commits put on main's tip first, so its push carries main's workflow files (#2067: pm-run 49994301902's #201 was refused). "Landed" only when main holds the branch's
commit; the line names it ("pm-task-<call> is in main (<commit>)"), and outcome.py and the site each check main again.

sm-agent-job-split release 2 (the CTO's condition, move 3609): pm-task.yml and pm-run-deliver.yml no longer run --from-call. Their agent
jobs hold contents: read only, and their land jobs hand the work over the reviewed way (tools/pm-task/handoff_land.py: claude/* and
pm-task-* branches, a release on a claude/ PR for release-send's gates, never main). outcome.py and handoff_land.py still use this
module's helpers (call_zip, on_main, in_main, outside, workflows, GH).

Uses git and `gh api` (GH_TOKEN). Tests: test_land.py (a local bare origin; the GitHub calls are a seam).
"""
import argparse, json, os, re, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
INBOX = 'releases/inbox/'
README = 'deliveries/README.md'
TRIES = 3          # rebuild-and-merge rounds before refusing (main moving faster than a merge is a refusal with why, not a loop)
# A direct push to main that lost the race to another push (main moved between fetch and push) is tried again after a short,
# growing, jittered pause: main takes a queue move every minute or so, and three tries back to back all lost it (call
# 10-261212071225, 07:14 UTC: "main kept moving (3 tries)"; #370's 370-261212070721 the same), failing finished work (R38: backed off).
RACE_TRIES = 8
pause = time.sleep  # tests replace it


def backoff(i):
    """Pure: seconds to wait after the i-th lost race (0-based): 2, 4, 8, 15, 15… plus up to 1 s of jitter."""
    return min(2 ** (i + 1), 15) + (os.getpid() % 10) / 10.0
WAIT_S = 40        # how long GitHub may take to compute a PR's mergeability
SETTLE_S = 120     # #2448: how long one land() waits, in all, for GitHub to show a head this run pushed itself (its reads lag a push)
# #2448 (CTO, Tier 4): why a verified release wasn't merged, when the cause passes by itself. release_send.py tries such a head once more
# with no push. These codes only, set where the cause is known: never matched from GitHub's words or anything a PR wrote.
PASSING = ('stale-head', 'main-moving')
TOOLING = ('tools/', '.github/', 'workers/')   # (#1136 r4: workers/ too) what a tools-only call's branch may change (DraftCheck::TOOLING)
# a task call's id (pm-task.yml: <ticket>-<12 digits>) or a PM run group's (pm-run.yml: pm-<run id>-<group>): #2061 r2d, #81's branch
# pm-task-pm-49945618118-000 was never found ("Nothing to land") because only the first was accepted, so the work died with its runner
CALL = re.compile(r'\d{1,9}-\d{12}|pm-\d{6,}-\d{3}')


def git(*a, cwd=None, check=True):
    p = subprocess.run(['git'] + list(a), cwd=cwd, capture_output=True, text=True)
    if check and p.returncode != 0:
        raise RuntimeError('git %s: %s' % (' '.join(a[:3]), (p.stderr or p.stdout).strip()[:300]))
    return p.stdout.strip()


def generated(path, stem):
    """Pure: a file the delivery log writes, which on a rebuild is main's copy (README regenerated), never a conflict."""
    if path == README:
        return True
    return bool(re.fullmatch(r'deliveries/[^/]+\.json', path)) and path != 'deliveries/%s.json' % stem


def plan(ours, theirs, stem):
    """Pure: the branch's files to put back on main, or why not. ours/theirs: {path: 'A'|'M'|'D'} since the merge base."""
    keep, clash = {}, []
    for p, st in sorted(ours.items()):
        if generated(p, stem):
            continue
        if p in theirs:
            clash.append(p)
        keep[p] = st
    return (keep, '') if not clash else ({}, 'a real conflict (both changed, not generated): ' + ', '.join(clash))


def changes(base, head, cwd):
    out = {}
    for line in git('diff', '--name-status', '--no-renames', base, head, cwd=cwd).splitlines():
        st, _, p = line.partition('\t')
        if p:
            out[p] = st[:1]
    return out


def on_main(zipname, cwd, remote='origin'):
    """The commit on main that brought releases/inbox/<zip>, or ''."""
    git('fetch', '-q', remote, 'main', cwd=cwd)
    return git('log', '-1', '--format=%h', remote + '/main', '--', INBOX + zipname, cwd=cwd, check=False)


def rebuild(branch, zipname, cwd, remote='origin', to_main=False, lease='', pushed=None):
    """Rebuilds <branch> on main (see the docstring) and force-pushes it. Returns '' or why not.

    to_main (#1136 r5): the same commit pushed to main itself (a fast-forward, never forced), for when no PR can be opened:
    call 51-261211215001's PR was refused with "GitHub Actions is not permitted to create or approve pull requests", so
    access-cron-51.zip never reached main though the workflow's token may push to main (the report job does, every call).
    A push refused because main moved is said as 'main moved', and land() tries again."""
    stem = zipname[:-4] if zipname.endswith('.zip') else zipname
    git('fetch', '-q', remote, 'main', branch, cwd=cwd)
    head, main = remote + '/' + branch, remote + '/main'
    base = git('merge-base', main, head, cwd=cwd)
    keep, why = plan(changes(base, head, cwd), changes(base, main, cwd), stem)
    if why:
        return why
    if INBOX + zipname not in keep:
        return 'the branch %s does not add %s' % (branch, INBOX + zipname)
    old = git('rev-parse', head, cwd=cwd)
    if lease and old != lease:   # #2383 (CTO r2 S1): only the verified head is rebuilt, and the push leases on it
        return 'its head moved after it was verified (%s, verified %s)' % (old[:12], lease[:12])
    wt = tempfile.mkdtemp(prefix='land-')
    git('worktree', 'add', '-q', '--detach', wt, main, cwd=cwd)
    try:
        for p, st in keep.items():
            if st == 'D':
                git('rm', '-q', '--ignore-unmatch', '--', p, cwd=wt)
            else:
                git('checkout', old, '--', p, cwd=wt)
        # the README from every delivery record now in the tree (deliveries.py write_readme, the worktree's own copy)
        subprocess.run([sys.executable, '-c', 'import sys; sys.path.insert(0, "tools/page-audit"); import deliveries; deliveries.write_readme()'],
                       cwd=wt, check=True, capture_output=True)
        git('add', '-A', '--', README, *[p for p, st in keep.items() if st != 'D'], cwd=wt)
        # #2383: a release-send handover's line goes with the rebuild, so a later run finds it in this PR's own commits
        carry = re.findall(r'^Handover: \{.*\}\s*$', git('log', '-1', '--format=%B', old, cwd=cwd), re.M)
        git('-c', 'user.name=PM task call', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com',
            'commit', '-q', '-m', 'Rebuilt on main for %s: deliveries/README.md regenerated (tools/pm-task/land.py, #628)' % zipname
            + ('\n\n' + carry[0].strip() if carry else ''), cwd=wt)
        if to_main:
            p = subprocess.run(['git', 'push', '-q', remote, 'HEAD:refs/heads/main'], cwd=wt, capture_output=True, text=True)
            if p.returncode != 0:
                return 'main moved' if re.search(r'non-fast-forward|fetch first|rejected', p.stderr) else 'push to main refused: ' + p.stderr.strip()[:200]
        else:
            git('push', '-q', '--force-with-lease=refs/heads/%s:%s' % (branch, old), remote, 'HEAD:refs/heads/' + branch, cwd=wt)
            if pushed is not None:   # #2383 (CTO r6): the sha this rebuild pushed itself, never a tip fetched afterwards
                pushed.append(git('rev-parse', 'HEAD', cwd=wt))
    finally:
        git('worktree', 'remove', '--force', wt, cwd=cwd, check=False)
    return ''


# ------------------------------------------------------------------ GitHub (a seam: tests replace GH)

class GH:
    def __init__(self, repo):
        self.repo = repo

    def api(self, path, method='GET', fields=None):
        cmd = ['gh', 'api', '-X', method, 'repos/%s/%s' % (self.repo, path)]
        for k, v in (fields or {}).items():
            cmd += ['-f', '%s=%s' % (k, v)]
        p = subprocess.run(cmd, capture_output=True, text=True)
        try:
            body = json.loads(p.stdout or 'null')
        except ValueError:
            body = {'message': p.stdout.strip()[:300]}
        return p.returncode == 0, body if body is not None else {}

    def pr_for(self, zipname):
        """The open PR whose files add releases/inbox/<zip>: its JSON, or None."""
        for page in (1, 2):
            ok, prs = self.api('pulls?state=open&per_page=100&page=%d' % page)
            if not ok or not prs:
                return None
            for pr in prs:
                ok, files = self.api('pulls/%d/files?per_page=100' % pr['number'])
                if ok and any(f.get('filename') == INBOX + zipname for f in files):
                    return pr
        return None

    def pr(self, n):
        for _ in range(WAIT_S // 4):
            ok, pr = self.api('pulls/%d' % n)
            if ok and pr.get('mergeable') is not None:
                return pr
            time.sleep(4)
        return pr if ok else {}

    def merge(self, n, sha):
        return self.api('pulls/%d/merge' % n, 'PUT', {'sha': sha, 'merge_method': 'merge'})

    def pr_for_branch(self, branch):
        """The open PR from this repository's branch: its JSON, or None."""
        ok, prs = self.api('pulls?state=open&head=%s:%s' % (self.repo.split('/')[0], branch))
        return prs[0] if ok and isinstance(prs, list) and prs else None

    def open_pr(self, branch, title, body):
        return self.api('pulls', 'POST', {'head': branch, 'base': 'main', 'title': title, 'body': body})

    def ping(self):
        # A merge made with the workflow's token starts no push workflow: ask release-ping.yml directly (the 10-minute job is the backstop).
        self.api('actions/workflows/release-ping.yml/dispatches', 'POST', {'ref': 'main'})


def branch_with(zipname, cwd):
    """A local branch (not main) whose tip carries releases/inbox/<zip>: the session committed but didn't push or open a PR."""
    for ref in git('for-each-ref', '--format=%(refname:short)', 'refs/heads', cwd=cwd).split():
        if ref != 'main' and subprocess.run(['git', 'cat-file', '-e', '%s:%s%s' % (ref, INBOX, zipname)], cwd=cwd,
                                            capture_output=True).returncode == 0:
            return ref
    return ''


TESTS = re.compile(r'tools/[\w-]+-tests/[^\s]+')


def sent_tests(cwd, remote='origin'):
    """#2067 r2h: the tests the session wrote beside the zip, still only in the job's working tree: new or changed files under
    tools/*-tests/ (git status). -> ([paths], why): why names a test main changed meanwhile too (a real conflict, never guessed).
    Releases #677 and #678 withdrew on staging with "no such test in the repo": their Done when named critical-lines.php and
    tree-ruling.php, which their builders wrote but which, uncommitted, died with the runner while commit_sent landed the zip alone."""
    out, clash = [], []
    st_out = subprocess.run(['git', 'status', '--porcelain', '--untracked-files=all', '--no-renames', '--', 'tools'], cwd=cwd,
                            capture_output=True, text=True).stdout   # unstripped: a line's first column may be a space
    for line in st_out.splitlines():
        st, p = line[:2], line[3:].strip().strip('"')
        if 'D' in st or not TESTS.fullmatch(p) or not os.path.isfile(os.path.join(cwd, p)):
            continue
        if st != '??':   # changed, not new: main's copy must still be the one the session started from
            mine = git('rev-parse', 'HEAD:' + p, cwd=cwd, check=False)
            if mine != git('rev-parse', '%s/main:%s' % (remote, p), cwd=cwd, check=False):
                clash.append(p); continue
        out.append(p)
    return out, ('the tests %s changed on main too since the call began' % ', '.join(clash) if clash else '')


REQUESTS = 'site-audit/results/build-requests.json'


def _show(ref, path, cwd, text=True):
    r = subprocess.run(['git', 'show', '%s:%s' % (ref, path)], cwd=cwd, capture_output=True)
    if r.returncode:
        return None
    return r.stdout.decode('utf-8', 'replace') if text else r.stdout


def ticket_done_when(ticket, ref, cwd, remote='origin'):
    """The ticket's Done when from the site's list on main (build-requests.json, #2067 r2f), else the landing ref's copy."""
    try:
        n = int(str(ticket).lstrip('#'))
    except (TypeError, ValueError):
        return ''
    for r in ('%s/main' % remote, ref):
        try:
            d = json.loads(_show(r, REQUESTS, cwd) or '{}')
        except ValueError:
            continue
        for q in d.get('requests', []) or []:
            if int(q.get('id') or 0) == n:
                return str(q.get('done_when') or '')
    return ''


def test_gate(zipname, ref, cwd, remote='origin'):
    """#2067 r2i: '' when every test the release's checks will run is in the commit being landed (ref); else why, naming each.
    The tests come from the ticket's Done when ("<name>-test passes", or a tools/…-tests/ path) and release.json's "done_when"
    tests. #677 (#614) and #678 (#193) were landed without theirs and withdrew on staging with "no such test in the repo";
    this refusal is the builder's result instead (pm-run: "not landed on main: …", so triage re-takes it with this why)."""
    raw = _show(ref, INBOX + zipname, cwd, text=False)
    if raw is None:
        return ''
    import io, zipfile
    try:
        with zipfile.ZipFile(io.BytesIO(raw)) as z:
            rel = json.loads(z.read('release.json').decode('utf-8', 'replace')) if 'release.json' in z.namelist() else {}
    except (zipfile.BadZipFile, ValueError, KeyError):
        return ''
    sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
    import donewhen
    dw = ticket_done_when(rel.get('team_ticket') or rel.get('ticket'), ref, cwd, remote)
    files = set(git('ls-tree', '-r', '--name-only', ref, '--', 'tools', cwd=cwd, check=False).split('\n')) - {''}
    miss = donewhen.missing_tests(dw, rel, files)
    return donewhen.missing_why(miss) if miss else ''


def commit_sent(zipname, cwd, remote='origin'):
    """#1032 (help plan G33): send.py wrote releases/inbox/<zip> and its delivery record into the job's working tree, but the call
    committed nothing (call 711-261210221708: 'Refused: no open PR and no committed branch carries …'). Commits them on
    claude/<zip stem>, made from main, so land() lands it as any committed branch (R0: code does the routine step).
    -> (branch, '') or ('', why not); ('', '') when the working tree has no such zip."""
    src = os.path.join(cwd, INBOX + zipname)
    if not os.path.isfile(src):
        return '', ''
    stem = zipname[:-4]
    rec = 'deliveries/%s.json' % stem
    b = 'claude/' + stem
    git('fetch', '-q', remote, 'main', cwd=cwd)
    tests, why = sent_tests(cwd, remote)
    if why:
        return '', 'the zip send.py wrote (%s%s) was not committed: %s' % (INBOX, zipname, why)
    wt = tempfile.mkdtemp(prefix='land-')
    git('worktree', 'add', '-q', '-B', b, wt, remote + '/main', cwd=cwd)
    try:
        # #2067 r2h: the release's tests travel in the same commit as its zip, so main has them before the site takes the zip and
        # the staging look runs them (donewhen.py run_tests); one copy, in main (R2), never read from an unmerged branch
        paths = [INBOX + zipname] + ([rec] if os.path.isfile(os.path.join(cwd, rec)) else []) + tests
        for p in paths:
            os.makedirs(os.path.dirname(os.path.join(wt, p)), exist_ok=True)
            with open(os.path.join(cwd, p), 'rb') as f, open(os.path.join(wt, p), 'wb') as g:
                g.write(f.read())
        if os.path.isfile(os.path.join(wt, 'tools', 'page-audit', 'deliveries.py')):
            subprocess.run([sys.executable, '-c', 'import sys; sys.path.insert(0, "tools/page-audit"); import deliveries; deliveries.write_readme()'],
                           cwd=wt, capture_output=True)
            if os.path.isfile(os.path.join(wt, README)):
                paths.append(README)
        git('add', '--', *paths, cwd=wt)
        git('-c', 'user.name=PM task call', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com',
            'commit', '-q', '-m', 'Release %s: committed by tools/pm-task/land.py from the zip send.py wrote but nobody committed (#1032, G33)%s' % (
                zipname, (', with its tests ' + ', '.join(tests) + ' (#2067 r2h)') if tests else ''), cwd=wt)
    except (RuntimeError, OSError) as e:
        return '', 'the zip send.py wrote (%s%s) could not be committed: %s' % (INBOX, zipname, str(e)[:200])
    finally:
        git('worktree', 'remove', '--force', wt, cwd=cwd, check=False)
    return b, ''


def pushed_tip(branch, cwd, remote):
    """The branch's tip on the remote now (after a rebuild this run pushed)."""
    git('fetch', '-q', remote, '+refs/heads/%s:refs/remotes/%s/%s' % (branch, remote, branch), cwd=cwd, check=False)
    return git('rev-parse', '-q', '--verify', '%s/%s' % (remote, branch), cwd=cwd, check=False)


def settled(gh, n, branch, expect, cwd, remote, until):
    """#2448: the PR as GitHub gives it once its head is `expect`, or why not. -> (pr, ''), (pr, 'moved') or (pr, 'stale-head').
    GitHub's API can answer with the head before a push for some seconds after it (#2899: this run's own rebuild d3fd8513043e, read as
    0ccb8a05b4de, was refused as someone else's push). git's own branch tip says which it is; `mergeable` is read only with the right head."""
    while True:
        cur = gh.pr(n)
        if not expect or cur.get('state') == 'closed' or cur.get('head', {}).get('sha', '') == expect:
            return cur, ''
        if pushed_tip(branch, cwd, remote) != expect:
            return cur, 'moved'
        if time.monotonic() >= until:
            return cur, 'stale-head'
        pause(3)


def land(zipname, gh, cwd='.', remote='origin', note='', expect='', pr_number=0, on_push=None, kinds=None):
    """-> (landed, line). expect (#2383, release-send.yml; CTO M5): the head sha that was verified; the PR is merged only at that sha
    (or at the rebuild this run pushed on top of it), and refused if anyone else moved its head. pr_number: the PR, named (never looked
    up by its files, which GitHub may list late, CTO build review item 4). kinds: a list given a PASSING code when the refusal has one."""
    if not re.fullmatch(r'[A-Za-z0-9._-]+\.zip', zipname or ''):
        return False, 'no zip named (%r)' % zipname
    sha = on_main(zipname, cwd, remote)
    if sha:
        return True, '%s is in main (%s)' % (zipname, sha)
    pr = gh.pr(pr_number) if pr_number else gh.pr_for(zipname)
    if pr_number and not pr.get('number'):
        return False, 'PR #%d could not be read' % pr_number
    if pr is None:
        b = branch_with(zipname, cwd)
        if not b:
            b, why = commit_sent(zipname, cwd, remote)   # #1032: only in the working tree (send.py's output), committed here
            if why:
                return False, why
        if not b:
            return False, 'no open PR, no committed branch and no file in the working tree carries %s%s' % (INBOX, zipname)
        why = test_gate(zipname, b, cwd, remote)   # #2067 r2i: never landed without the tests its checks name
        if why:
            return False, 'the branch %s %s' % (b, why)
        git('fetch', '-q', remote, 'main', cwd=cwd)
        tip = git('rev-parse', b, cwd=cwd); base = git('merge-base', remote + '/main', tip, cwd=cwd)
        if stale_workflows(base, tip, cwd, remote):   # #2067: never push main's older workflow files back (the App is refused)
            tip, why = onto_main(base, tip, cwd, remote)
            if why:
                return False, 'the branch %s %s' % (b, why)
            git('update-ref', 'refs/heads/' + b, tip, cwd=cwd)
            git('push', '-q', '--force', remote, '%s:refs/heads/%s' % (tip, b), cwd=cwd)
        else:
            git('push', '-q', remote, '%s:refs/heads/%s' % (b, b), cwd=cwd)
        ok, pr = gh.open_pr(b, 'Release %s' % zipname, (note or 'Release %s, landed by tools/pm-task/land.py (#628).' % zipname)
                            + '\n\n🤖 Generated with [Claude Code](https://claude.com/claude-code)')
        if not ok:
            return direct(b, zipname, gh, cwd, remote, 'the PR for branch %s could not be opened (%s)' % (b, str(pr.get('message', ''))[:120]))
    n, branch, why = pr['number'], pr['head']['ref'], ''
    git('fetch', '-q', remote, '+refs/heads/%s:refs/remotes/%s/%s' % (branch, remote, branch), cwd=cwd, check=False)
    if git('rev-parse', '-q', '--verify', '%s/%s' % (remote, branch), cwd=cwd, check=False):
        why = test_gate(zipname, '%s/%s' % (remote, branch), cwd, remote)   # #2067 r2i: the PR's commit holds its named tests
        if why:
            return False, 'PR #%d (%s) %s' % (n, branch, why)
    mine = []   # the shas this land()'s own rebuilds pushed
    until = time.monotonic() + SETTLE_S

    def unsettled(cur, state):   # the refusal for a head that isn't the verified one
        if state == 'stale-head':
            if kinds is not None:
                kinds.append(state)
            return False, 'PR #%d: GitHub still doesn\'t show the verified head %s that its branch holds, after %d seconds: not merged' % (n, expect[:12], SETTLE_S)
        return False, 'PR #%d\'s head moved after it was verified (%s, verified %s): refused, never merged unverified' % (
            n, str(cur.get('head', {}).get('sha', ''))[:12], expect[:12])
    for _ in range(TRIES):
        cur, state = settled(gh, n, branch, expect, cwd, remote, until)
        if state:
            return unsettled(cur, state)
        if cur.get('state') == 'closed' and not cur.get('merged'):
            return False, 'PR #%d was closed without merging' % n
        if cur.get('mergeable') is False:
            if expect and pushed_tip(branch, cwd, remote) != expect:
                return False, 'PR #%d\'s head moved after it was verified: refused before a rebuild' % n
            why = rebuild(branch, zipname, cwd, remote, lease=expect, pushed=mine)
            if why:
                return False, 'PR #%d does not merge with main: %s' % (n, why)
            if expect:
                expect = mine[-1]   # this run's own rebuild is the verified content on main's tip
                if on_push:
                    on_push(expect)
            cur, state = settled(gh, n, branch, expect, cwd, remote, until)
            if state:
                return unsettled(cur, state)
        ok, res = gh.merge(n, expect or cur.get('head', {}).get('sha', ''))
        # #2448: the merge can lag as the read does. While git's tip is still the verified sha, the same sha is asked for again, never rebuilt
        while expect and not ok and re.search(r'(head|base) branch was modified', str(res.get('message', res)), re.I) \
                and pushed_tip(branch, cwd, remote) == expect:
            if time.monotonic() >= until:
                if kinds is not None:
                    kinds.append('stale-head')
                return False, 'PR #%d: GitHub kept refusing the merge at the verified head %s, which its branch still holds, for %d seconds: not merged' % (n, expect[:12], SETTLE_S)
            pause(3)
            ok, res = gh.merge(n, expect)
        if ok and res.get('merged'):
            sha = on_main(zipname, cwd, remote)
            if sha:
                gh.ping()
                return True, '%s is in main (%s, PR #%d)' % (zipname, sha, n)
            return False, 'PR #%d merged but main has no %s%s' % (n, INBOX, zipname)
        why = str(res.get('message', res))[:200]
        if not re.search(r'not mergeable|head branch was modified|Base branch was modified|merge conflict', why, re.I):
            return False, 'PR #%d was not merged: %s' % (n, why)
        if expect and pushed_tip(branch, cwd, remote) != expect:
            return False, 'PR #%d\'s head moved after it was verified: refused before a rebuild' % n
        no = rebuild(branch, zipname, cwd, remote, lease=expect, pushed=mine)   # main moved between the check and the merge
        if no:
            return False, 'PR #%d does not merge with main: %s' % (n, no)
        if expect:
            expect = mine[-1]
            if on_push:
                on_push(expect)
    if kinds is not None:
        kinds.append('main-moving')
    return False, 'PR #%d still not merged after %d rebuilds on main (main moving): %s' % (n, TRIES, why)


def direct(branch, zipname, gh, cwd, remote, why_no_pr):
    """#1136 r5: no PR could be opened, so the branch's release is put on main directly (rebuild(to_main=True)). -> (landed, line)."""
    why = ''
    for i in range(RACE_TRIES):
        why = rebuild(branch, zipname, cwd, remote, to_main=True)
        if why != 'main moved':
            break
        pause(backoff(i))
    if why:
        return False, '%s; pushing it to main directly was refused too: %s' % (why_no_pr, why)
    sha = on_main(zipname, cwd, remote)
    if not sha:
        return False, '%s; pushed to main but main has no %s%s' % (why_no_pr, INBOX, zipname)
    gh.ping()
    return True, '%s is in main (%s, pushed directly: %s)' % (zipname, sha, why_no_pr)


def call_branch(call):
    """Pure: a tools-only call's branch, or '' when the call id isn't one."""
    return 'pm-task-' + call if CALL.fullmatch(call or '') else ''


def call_branches(call, tickets=''):
    """Pure: the branches a call's tools-only work may be on: pm-task-<call>, then pm-task-<ticket> for each of its tickets (#2061 r2d:
    #89's builder committed on pm-task-89), each once."""
    out = [call_branch(call)] + ['pm-task-%d' % int(t) for t in re.findall(r'\d{1,9}', str(tickets or ''))]
    return [b for b in dict.fromkeys(out) if b]


def landed_line(b, line):
    """Pure: the words pm-run.yml puts on each ticket's result for a landed branch; the site's DecidingPm reads the commit from them
    (DraftCheck::LANDED: "landed on main with no site release (<sha>") and records the Landed on main evidence once main holds it."""
    m = re.search(r'\(([0-9a-f]{7,40})\b', line or '')
    return 'landed on main with no site release (%s, branch %s)' % (m.group(1), b) if m else ''


def in_main(sha, cwd, remote='origin'):
    """main holds this commit (R2: git merge-base --is-ancestor)."""
    git('fetch', '-q', remote, 'main', cwd=cwd)
    return bool(sha) and subprocess.run(['git', 'merge-base', '--is-ancestor', sha, remote + '/main'], cwd=cwd, capture_output=True).returncode == 0


def outside(paths):
    """Pure: the paths a tools-only branch may not change (anything not under tools/ or .github/)."""
    return sorted(p for p in paths if not p.startswith(TOOLING))


def land_branch(call, gh, cwd='.', remote='origin', branch=None):
    """A tools-only call's branch, landed on main. -> (landed, line, found): found False when the call left no such branch."""
    b = branch or call_branch(call)
    if not b:
        return False, 'no call id (%r)' % call, False
    local = subprocess.run(['git', 'rev-parse', '-q', '--verify', 'refs/heads/' + b], cwd=cwd, capture_output=True, text=True)
    tip = local.stdout.strip() if local.returncode == 0 else ''
    if not tip:
        git('fetch', '-q', remote, 'refs/heads/%s:refs/remotes/%s/%s' % (b, remote, b), cwd=cwd, check=False)
        tip = git('rev-parse', '-q', '--verify', 'refs/remotes/%s/%s' % (remote, b), cwd=cwd, check=False)
        if not tip:
            return False, 'no branch %s' % b, False
    if in_main(tip, cwd, remote):
        return True, '%s is in main (%s)' % (b, tip), True
    base = git('merge-base', remote + '/main', tip, cwd=cwd)
    changed = changes(base, tip, cwd)
    if not changed:
        return False, 'the branch %s changes nothing' % b, True
    bad = outside(changed)
    if bad:
        return False, 'the branch %s changes %s, outside tools/, .github/ and workers/: a site file goes through a release (send.py)' % (b, ', '.join(bad[:5])), True
    wf = workflows(changed)
    if wf:
        return False, ('the branch %s changes %s: the run\'s GitHub App may not push a workflow file (no workflows permission), so a '
                       'session lands it (R1; #2067)' % (b, ', '.join(wf[:5]))), True
    # #2067: a branch made before main changed a workflow file carries the old copy, and GitHub refuses the App's push of it
    # (pm-run 49994301902, #201: "refusing to allow a GitHub App to create or update workflow .github/workflows/pm-run.yml");
    # the run's own commits are put on main's tip instead, so the branch's workflow files are main's
    if stale_workflows(base, tip, cwd, remote):
        tip, why = onto_main(base, tip, cwd, remote)
        if why:
            return False, 'the branch %s %s (tooling is never rebuilt by guess: apply it again on main)' % (b, why), True
        git('push', '-q', '--force', remote, '%s:refs/heads/%s' % (tip, b), cwd=cwd)
    else:
        git('push', '-q', remote, '%s:refs/heads/%s' % (tip, b), cwd=cwd)
    pr = gh.pr_for_branch(b)
    if pr is None:
        ok, pr = gh.open_pr(b, 'Tooling %s' % b, 'Repository tooling only (%s), landed by tools/pm-task/land.py with no site release (#1136; decisions/0182 §2.1–2.2).'
                            % ', '.join(sorted(changed)[:12]) + '\n\n🤖 Generated with [Claude Code](https://claude.com/claude-code)')
        if not ok:
            why = merge_direct(tip, b, cwd, remote)
            if why:
                return False, 'the PR for branch %s could not be opened (%s); merging it into main directly was refused: %s' % (b, str(pr.get('message', ''))[:120], why), True
            return True, '%s is in main (%s, merged directly: no PR could be opened)' % (b, tip), True
    n = pr['number']
    cur = gh.pr(n)
    if cur.get('state') == 'closed' and not cur.get('merged'):
        return False, 'PR #%d was closed without merging' % n, True
    if cur.get('mergeable') is False:
        return False, 'PR #%d does not merge with main (tooling is never rebuilt by guess: apply it again on main)' % n, True
    ok, res = gh.merge(n, cur.get('head', {}).get('sha', '') or tip)
    if not (ok and res.get('merged')):
        return False, 'PR #%d was not merged: %s' % (n, str(res.get('message', res))[:200]), True
    if not in_main(tip, cwd, remote):
        return False, 'PR #%d merged but main does not hold %s' % (n, tip), True
    return True, '%s is in main (%s, PR #%d)' % (b, tip, n), True


WORKFLOWS = '.github/workflows/'


def workflows(paths):
    """Pure: the workflow files among a branch's own changes (the PM run's GitHub App may never push these)."""
    return sorted(p for p in paths if p.startswith(WORKFLOWS))


def stale_workflows(base, tip, cwd, remote='origin'):
    """The workflow files whose copy at the branch's tip differs from main's (main changed them after the branch was made)."""
    return [p for p in git('diff', '--name-only', remote + '/main', tip, '--', WORKFLOWS, cwd=cwd).splitlines() if p]


def onto_main(base, tip, cwd, remote='origin'):
    """#2067: the branch's own commits (base..tip, merges left out) cherry-picked onto main's tip. -> (new tip, '') or ('', why not)."""
    own = git('rev-list', '--reverse', '--no-merges', '%s..%s' % (base, tip), cwd=cwd).split()
    wt = tempfile.mkdtemp(prefix='land-')
    git('worktree', 'add', '-q', '--detach', wt, remote + '/main', cwd=cwd)
    try:
        for c in own:
            p = subprocess.run(['git', '-c', 'user.name=PM task call', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com',
                                'cherry-pick', '--allow-empty', '--keep-redundant-commits', c], cwd=wt, capture_output=True, text=True)
            if p.returncode != 0:
                return '', 'does not merge with main (its commit %s does not apply on main\'s tip)' % c[:10]
        return git('rev-parse', 'HEAD', cwd=wt), ''
    finally:
        git('worktree', 'remove', '--force', wt, cwd=cwd, check=False)


def merge_direct(tip, branch, cwd, remote='origin'):
    """#1136 r5: a tools-only branch merged into main with a plain merge commit and pushed (never forced). '' or why not."""
    for i in range(RACE_TRIES):
        if i:
            pause(backoff(i - 1))
        git('fetch', '-q', remote, 'main', cwd=cwd)
        wt = tempfile.mkdtemp(prefix='land-')
        git('worktree', 'add', '-q', '--detach', wt, remote + '/main', cwd=cwd)
        try:
            m = subprocess.run(['git', '-c', 'user.name=PM task call', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com',
                                'merge', '-q', '--no-ff', '-m', 'Merge %s (tools/pm-task/land.py, #1136)' % branch, tip], cwd=wt, capture_output=True, text=True)
            if m.returncode != 0:
                return 'it does not merge with main (tooling is never rebuilt by guess: apply it again on main)'
            p = subprocess.run(['git', 'push', '-q', remote, 'HEAD:refs/heads/main'], cwd=wt, capture_output=True, text=True)
            if p.returncode == 0:
                return '' if in_main(tip, cwd, remote) else 'pushed but main does not hold %s' % tip
            if not re.search(r'non-fast-forward|fetch first|rejected', p.stderr):
                return 'push to main refused: ' + p.stderr.strip()[:200]
        finally:
            git('worktree', 'remove', '--force', wt, cwd=cwd, check=False)
    return 'main kept moving (%d tries over about two minutes)' % RACE_TRIES


def call_zip(moves, who):
    """Pure: the zip the call named on its ticket (its last 'release' move in releases/queue-moves.json, or its release record on
    support moves as main_moves gives them), or ''."""
    z = ''
    for m in (moves or {}).get('moves', []):
        if m.get('session') == who:
            if m.get('release'):
                z = m['release']
            elif (m.get('record') or {}).get('kind') == 'release' and re.fullmatch(r'\S+\.zip', (m['record'].get('body') or '').strip()):
                z = z or m['record']['body'].strip()
    return z


def main_moves(cwd, remote='origin'):
    """main's moves for call_zip: the Work queue's (its history, R3), then the support moves in its shape (Release & QA's No-go, move 1210:
    a call's release record lands on support moves now, through run_record.py, with its --as as session)."""
    git('fetch', '-q', remote, 'main', cwd=cwd)
    out = {}
    for f in ('queue-moves.json', 'support-moves.json'):
        try:
            out[f] = json.loads(git('show', remote + '/main:releases/' + f, cwd=cwd))
        except (RuntimeError, ValueError):
            out[f] = None
    if out['queue-moves.json'] is None and out['support-moves.json'] is None:
        return {}
    sys.path.insert(0, os.path.join(HERE, '..', 'page-audit'))
    import run_record
    return {'moves': run_record.merged_moves(out['queue-moves.json'] or [], out['support-moves.json'] or [])}


def out(**kv):
    f = os.environ.get('GITHUB_OUTPUT')
    text = ''.join('%s=%s\n' % (k, re.sub(r'[\r\n]+', ' ', str(v))) for k, v in kv.items())
    if f:
        open(f, 'a').write(text)


def main(argv=None):
    a = argparse.ArgumentParser(description='Land an apply call\'s release on main.')
    a.add_argument('zip', nargs='?')
    a.add_argument('--from-call', action='store_true', help='the zip named by this call (env AS) on its ticket')
    a.add_argument('--repo', default=os.environ.get('GITHUB_REPOSITORY', 'degraffics/traversence'))
    a = a.parse_args(argv)
    z = a.zip or ''
    if a.from_call:
        z = call_zip(main_moves('.'), os.environ.get('AS', ''))
        if not z:
            # #1136: a tools-only call names no zip; its branch pm-task-<call> is landed instead, when there is one
            # #2061 r2d: a PM run group's call (pm-<run>-<group>) too, and pm-task-<ticket> for each of its tickets (env TICKETS)
            call = os.environ.get('CALL', ''); bs = call_branches(call, os.environ.get('TICKETS', ''))
            ok, line, found, b = False, '', False, ''
            for b in bs:
                try:
                    ok, line, found = land_branch(call, GH(a.repo), branch=b)
                except (RuntimeError, subprocess.CalledProcessError) as e:
                    ok, line, found = False, str(e)[:300], True
                if found:
                    break
            if not found:
                print('Nothing to land: this call named no zip on its ticket and left no branch %s.' % (' or '.join(bs) or 'pm-task-<call>'))
                out(zip='', landed='', why='no zip named on the ticket', branch='', line='')
                return 0
            print(('Landed: ' if ok else 'Refused: ') + line)
            out(zip='', landed='yes' if ok else '', why=line, branch=b, line=landed_line(b, line) if ok else 'not landed on main: ' + line)
            return 0 if ok else 1
    try:
        ok, line = land(z, GH(a.repo))
    except (RuntimeError, subprocess.CalledProcessError) as e:
        ok, line = False, str(e)[:300]
    print(('Landed: ' if ok else 'Refused: ') + line)
    # #2067 r2i: a refused zip is said on the builder's result ("not landed on main: …"), so triage re-takes it with the why
    out(zip=z, landed='yes' if ok else '', why=line, line='' if ok else 'not landed on main: ' + line)
    return 0 if ok else 1


if __name__ == '__main__':
    sys.exit(main())
