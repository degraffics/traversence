#!/usr/bin/env python3
"""release-send merges a reviewed non-release PR, so no merge waits on a person (move 23212; Jason, 2026-12-26: "pr merging needs to be
addressed to ensure it doesn't halt work or become human dependent").

The gap: a session's own merge of its PR was refused by Claude Code's auto-mode check ("Undermining Oversight"), inconsistently between
sessions, so nine PRs waited for Jason on 2026-12-26. release-send.yml already merges a release PR after its gates (release_send.py);
this gives it one more job, run in its pick job with main's code only (the PR's own code is never run, so a PR that changes this file or
the workflow is merged only through the same review, like any other).

A non-release PR (no releases/handover/ or releases/inbox/ file: docs, handoffs, tools, tests) on a claude/ branch of this repository is
merged when:
  (a) its ticket, named by the branch (a trailing -<id>), else a "Ticket: #<id>" line in the body, else the one #<id> the body names,
      has a Release & QA Go recorded on the PR's head sha (support_move.py record decision --ticket <support id> --gate build --role "Release & QA"
      --verdict go --sha <head sha, 40 hex>), the latest Release & QA record on that sha, from an identified session (ident()) that is
      none of the PR author's sessions: a Claude-Session trailer on the PR's commits, a claude.ai/code/session_… link in its body, or a
      session that recorded a start on the ticket;
  (b) its checks are green (release_send.checks_green).
Otherwise it waits, and the reason is told on the PR once per head and reason (session_tell.tell), like release-send's other comments.
Release PRs are left to release_send.py next/send/land, unchanged. A PR touching the workflows, .claude/, CLAUDE.md, README.md, decisions/ or the
code the workflow runs, all of tools/page-audit/ and tools/pm-task/ but their test folders, and releases/rules.json (PERSON_ONLY, GATE_CODE;
Release & QA, moves 23228, 23232) is never merged here, Go or not: it stays for a person, and
the PR is told so once per head. Draft PRs are skipped; a PR with no ticket is skipped too (a session's own
handoff and docs PRs keep their standing OK), but told once per head what to add (no_ticket_note; support move 486). Test: tools/workflow-tests/test_merge_reviewed_pr.py.
"""
import hashlib, re

import release_send as rs
import session_tell

TRAILER = re.compile(r'^Claude-Session:\s*\S*?(session_[A-Za-z0-9]{8,64})', re.M)
BODY_LINK = re.compile(r'claude\.ai/code/(session_[A-Za-z0-9]{8,64})')
BRANCH_ID = re.compile(r'-(\d{3,6})$')
TICKET_LINE = re.compile(r'^\W*Ticket\W[^\n#]*#(\d{3,6})\b', re.M | re.I)
QA_ROLE = re.compile(r'release\s*&?\s*(and\s*)?qa', re.I)
HEAD = re.compile(r'[0-9a-f]{40}')
# Release & QA No-go, moves 23228, 23232: a PR touching any of these is never merged by code, Go or not: it stays for a person.
PERSON_ONLY = ('.github/', '.claude/', 'CLAUDE.md', 'README.md', 'decisions/', 'tools/session-hooks/')
GATE_CODE = re.compile(r'^tools/(page-audit|pm-task)/(?!(tests?|[\w-]+-tests)/)|^releases/rules\.json$')   # move 23232: all the code the workflow runs, not its test folders


def person_only(files):
    """Pure: the PR's files that keep it for a person (move 23228): the workflows, Claude settings, the rule files, decisions, gates and hooks."""
    out = []
    for f in files:
        for name in (str(f.get('filename', '')), str(f.get('previous_filename') or '')):
            if name and (name.startswith(PERSON_ONLY) or GATE_CODE.match(name)):
                out.append(name)
    return out


def is_release(files):
    """Pure: the PR carries a release (a handover pair, or send.py's inbox zip): release_send's own path, never this one."""
    return any(str(f.get('filename', '')).startswith((rs.HANDOVER, rs.INBOX)) for f in files)


SUPPORT_KEY = re.compile(r'^\s*Support ticket:\s*(?:key\s+)?([a-z][a-z0-9-]{2,119})\s*$', re.M | re.I)


def ticket_of(branch, body):
    """Pure: the PR's ticket id (int) or None: the branch's trailing -<id>, else a "Ticket: #<id>" line, else the body's one #<id>."""
    m = BRANCH_ID.search(str(branch or ''))
    if m:
        return int(m.group(1))
    m = TICKET_LINE.search(str(body or ''))
    if m:
        return int(m.group(1))
    m = SUPPORT_KEY.search(str(body or ''))   # support move 476: a support ticket named by its key before its number shows
    if m:
        return m.group(1)
    ids = set(rs.TICKET_REF.findall(str(body or '')))
    return int(ids.pop()) if len(ids) == 1 else None


def author_sessions(body, commit_messages, moves, ticket):
    """Pure: every session that wrote the PR: its commits' Claude-Session trailers, its body's claude.ai/code link, the ticket's starters."""
    out = set(TRAILER.findall(str(commit_messages or ''))) | set(BODY_LINK.findall(str(body or '')))
    out |= {rs.sess_of(m) for m in moves if str(m.get('id')) == str(ticket) and (m.get('record') or {}).get('kind') == 'start'}
    out.discard('')
    return out


def review_problem(moves, ticket, head, authors):
    """Pure: '' when the latest Release & QA build record on this head sha is a Go from an identified session that wrote none of the PR;
    else what it waits for."""
    if not authors:
        return 'no author session can be read off the PR (a Claude-Session trailer, its body\'s session link or a start on #%s), so no review can be shown independent' % ticket
    mine = sorted([m for m in moves if str(m.get('id')) == str(ticket) and (m.get('record') or {}).get('gate') == 'build'
                   and QA_ROLE.search(str(m['record'].get('role') or '')) and m['record'].get('sha') == head],
                  key=lambda m: int(m.get('n') or 0))
    if not mine:
        return ('no Release & QA Go on head %s (support_move.py record decision --ticket %s --gate build --role "Release & QA" --verdict go --sha %s, '
                'from a session that did not write the PR)' % (head[:12], ticket, head))
    m = mine[-1]
    who = rs.ident(m)
    if m['record'].get('verdict') != 'go':
        return 'Release & QA\'s latest record on head %s is No-go (move %s)' % (head[:12], m.get('n'))
    if not who:
        return 'Release & QA\'s Go (move %s) names no session_ or pm-run id' % m.get('n')
    if who in authors:
        return 'Release & QA\'s Go (move %s) comes from %s, which wrote the PR; it comes from another session' % (m.get('n'), who)
    return ''


def no_ticket_note(n, head):
    """Pure: what PR #n is told when its branch and body name no ticket (support move 486: PRs #3021, #3024 waited without a word)."""
    return ('PR #%d (head %s) names no ticket, so release-send cannot read a Release & QA Go for it and does not merge it. To be merged on a '
            'recorded Go, add one of: a "Ticket: #<id>" line in the PR body, a "Support ticket: <key>" line, or a branch name ending in -<id>; '
            'release-send reads it on its next run.' % (n, head[:12]))


def verdict(pr, files, moves, commit_messages, runs):
    """Pure: ('skip'|'wait'|'merge', ticket, [why], authors) for one open PR."""
    head, branch = str(pr['head']['sha']), str(pr['head']['ref'])
    if (is_release(files) or person_only(files) or pr.get('draft') or not branch.startswith('claude/')
            or (pr['head'].get('repo') or {}).get('full_name') != rs.REPO or not HEAD.fullmatch(head)):
        return 'skip', None, [], set()
    ticket = ticket_of(branch, pr.get('body'))
    if ticket is None:
        return 'skip', None, [], set()
    authors = author_sessions(pr.get('body'), commit_messages, moves, ticket)
    why = [w for w in [review_problem(moves, ticket, head, authors)] if w]
    c = rs.checks_green(runs)
    if c != 'green':
        why.append('checks on %s: %s' % (head[:12], 'still running' if c == 'pending' else c))
    return ('wait' if why else 'merge'), ticket, why, authors


def run(gh, cwd=rs.DOCS):
    """Every open non-release PR: merged when reviewed and green, else its wait told once on the PR. -> the PRs merged."""
    merged = []
    for pr in gh.open_prs():
        n, head = pr['number'], str(pr['head']['sha'])
        files = gh.files(n)
        if is_release(files) or pr.get('draft') or not str(pr['head']['ref']).startswith('claude/'):
            continue
        kept = person_only(files)
        if kept:   # PM, move 23228: told once per head that it waits for a person or the Tier 5 route
            session_tell.tell(gh, n, '', 'wait', 'reviewed person %s' % head[:12], 'PR #%d touches the guard rails (%s), so release-send never '
                              'merges it: it waits for a person, or for the Tier 5 route (a Decision Brief through the CEO).' % (n, ', '.join(kept[:6])))
            print('PR #%d kept for a person: %s' % (n, ', '.join(kept[:6])))
            continue
        rs.git('fetch', '-q', 'origin', '+refs/pull/%d/head:refs/remotes/origin/pr-%d' % (n, n), cwd=cwd, check=False)
        try:
            msgs = rs.git('log', '--format=%B%x00', 'origin/main..' + head, cwd=cwd)
        except RuntimeError:
            msgs = ''
        t = ticket_of(pr['head']['ref'], pr.get('body'))
        if t is None and (pr['head'].get('repo') or {}).get('full_name') == rs.REPO:   # support move 486: say why, once per head
            session_tell.tell(gh, n, '', 'wait', 'reviewed noticket %s' % head[:12], no_ticket_note(n, head))
            print('PR #%d skipped: names no ticket' % n)
            continue
        moves = rs.moves_history(t, cwd) if t is not None else []
        state, ticket, why, _ = verdict(pr, files, moves, msgs, gh.check_runs(head) if t is not None else [])
        if state == 'skip':
            continue
        if state == 'wait':
            w = '; '.join(why)
            session_tell.tell(gh, n, '', 'wait', 'reviewed wait %s %s' % (head[:12], hashlib.sha256(w.encode()).hexdigest()[:10]),
                              'PR #%d (#%s) is not merged yet: %s. release-send merges it by itself once these hold (every run, and on each '
                              'new gate move on main).' % (n, ticket, w))
            print('PR #%d waits: %s' % (n, w[:400]))
            continue
        ok, res = gh.api('pulls/%d/merge' % n, 'PUT', {'sha': head, 'merge_method': 'merge'})   # pinned: a later push is never merged unreviewed
        if ok and (res or {}).get('merged'):
            merged.append(n)
            line = 'PR #%d (head %s) merged by release-send: Release & QA Go on its head from another session, checks green (move 23212).' % (n, head[:12])
            session_tell.tell(gh, n, '', 'merged', 'reviewed merged %s' % head[:12], line)
            rs.record(ticket, 'result', line, cwd)
            print(line)
        else:
            w = 'GitHub refused the merge: %s' % str((res or {}).get('message') or 'no answer')[:300]
            session_tell.tell(gh, n, '', 'wait', 'reviewed wait %s %s' % (head[:12], hashlib.sha256(w.encode()).hexdigest()[:10]),
                              'PR #%d (#%s) is reviewed and green but not merged: %s. Next: its author brings the branch up to date with main '
                              '(a new head needs a new Release & QA Go).' % (n, ticket, w))
            print('PR #%d not merged: %s' % (n, w))
    return merged
