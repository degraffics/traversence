#!/usr/bin/env python3
"""tools/workflow-tests/test_merge_reviewed_pr.py — move 23212's Done when (merge_reviewed_pr-test passes): release-send merges a non-release
PR once Release & QA, from a session that did not write it, recorded a Go on its head sha and its checks are green; it waits otherwise and
says why on the PR; a release PR is never touched by this path; a PR changing the gate code gets no way round the review.
  python3 tools/workflow-tests/test_merge_reviewed_pr.py   (exit 0: no check failed)
"""
import os, sys, unittest
from unittest import mock

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(DOCS, 'tools', 'page-audit'))
import merge_reviewed as mr  # noqa: E402
import release_send as rs  # noqa: E402

AUTHOR = 'session_01AUTHORxxxxxxxxxxxxxxxx'
QA = 'session_01RELEASEQAxxxxxxxxxxxxx'
H = '1' * 40
H2 = '2' * 40
T = 2603
BODY = 'Docs fix.\n\nhttps://claude.ai/code/%s' % AUTHOR
MSGS = 'Docs fix\n\nClaude-Session: https://claude.ai/code/%s\x00' % AUTHOR
GREEN = [{'name': 'site-checks', 'status': 'completed', 'conclusion': 'success'}]


def pr(n=9, head=H, ref='claude/docs-fix-%d' % T, body=BODY, draft=False, repo=rs.REPO):
    return {'number': n, 'draft': draft, 'body': body, 'head': {'sha': head, 'ref': ref, 'repo': {'full_name': repo}}}


def qa(n, sess, verdict='go', sha=H, role='Release & QA Engineering Lead', ticket=T):
    return {'n': n, 'id': ticket, 'session': 'Release & QA (%s)' % sess,
            'record': {'kind': 'decision', 'gate': 'build', 'verdict': verdict, 'sha': sha, 'role': role, 'body': 'Gate build'}}


def start(n, sess):
    return {'n': n, 'id': T, 'session': 'Builder (%s)' % sess, 'record': {'kind': 'start', 'body': 'starts'}}


DOCS_FILES = [{'filename': 'handoffs/x.md'}, {'filename': 'tools/x-tests/t.py'}]


class Verdict(unittest.TestCase):
    def v(self, moves, p=None, files=DOCS_FILES, msgs=MSGS, runs=GREEN):
        return mr.verdict(p or pr(), files, moves, msgs, runs)

    def test_reviewed_by_another_session_and_green_merges(self):
        state, ticket, why, authors = self.v([start(1, AUTHOR), qa(2, QA)])
        self.assertEqual((state, ticket, why), ('merge', T, []))
        self.assertIn(AUTHOR, authors)

    def test_no_review_waits_and_names_the_command(self):
        state, _, why, _ = self.v([start(1, AUTHOR)])
        self.assertEqual(state, 'wait')
        self.assertIn('--sha %s' % H, why[0])

    def test_authors_own_go_waits(self):
        for authorship in (dict(), dict(msgs='', p=pr(body='no link')), dict(p=pr(body='no link'))):   # by start, by trailer, by body link
            moves = [qa(2, AUTHOR)] + ([start(1, AUTHOR)] if 'msgs' in authorship else [])
            state, _, why, _ = self.v(moves, **authorship)
            self.assertEqual(state, 'wait', authorship)
            self.assertIn('wrote the PR', why[0])

    def test_no_author_known_waits(self):
        state, _, why, _ = self.v([qa(2, QA)], p=pr(body='nothing'), msgs='')
        self.assertEqual(state, 'wait')
        self.assertIn('no author session', why[0])

    def test_go_on_an_older_head_waits(self):
        state, _, why, _ = self.v([qa(2, QA, sha=H2)])
        self.assertEqual(state, 'wait')
        self.assertIn('no Release & QA Go on head', why[0])

    def test_later_nogo_undoes_and_later_go_restores(self):
        self.assertEqual(self.v([qa(2, QA), qa(3, QA, 'nogo')])[0], 'wait')
        self.assertEqual(self.v([qa(2, QA, 'nogo'), qa(3, QA)])[0], 'merge')

    def test_another_role_or_unidentified_maker_waits(self):
        self.assertEqual(self.v([qa(2, QA, role='cto')])[0], 'wait')
        anon = qa(2, QA)
        anon['session'] = 'Release & QA'
        self.assertEqual(self.v([anon])[0], 'wait')

    def test_another_tickets_go_does_not_count(self):
        self.assertEqual(self.v([qa(2, QA, ticket=999)])[0], 'wait')

    def test_checks_red_or_running_wait(self):
        self.assertEqual(self.v([qa(2, QA)], runs=[{'name': 'x', 'status': 'in_progress'}])[0], 'wait')
        st, _, why, _ = self.v([qa(2, QA)], runs=[{'name': 'x', 'status': 'completed', 'conclusion': 'failure'}])
        self.assertEqual(st, 'wait')
        self.assertIn('red: x', why[0])

    def test_release_prs_are_never_touched(self):
        for f in ('releases/handover/a.zip', 'releases/inbox/a.zip'):
            self.assertEqual(self.v([qa(2, QA)], files=DOCS_FILES + [{'filename': f}])[0], 'skip', f)

    def test_draft_fork_other_branch_and_no_ticket_skip(self):
        for p in (pr(draft=True), pr(repo='someone/fork'), pr(ref='feature/x-%d' % T), pr(ref='claude/x', body='no ticket here')):
            self.assertEqual(self.v([qa(2, QA)], p=p)[0], 'skip')

    def test_gate_rule_and_hook_files_are_never_merged_even_with_a_go(self):
        # Release & QA No-go, move 23228: these stay for a person, whatever the review and checks say
        for f in ('.github/workflows/release-send.yml', '.claude/settings.json', 'CLAUDE.md', 'README.md', 'decisions/0184-support-queue.md',
                  'tools/page-audit/release_send.py', 'tools/page-audit/merge_reviewed.py', 'tools/page-audit/gate_roles.py', 'tools/page-audit/queue.py',
                  'tools/page-audit/send.py', 'tools/page-audit/zipcheck.py', 'tools/page-audit/checkout.py', 'tools/page-audit/test_checkout_hooks.py',
                  'tools/session-hooks/align.py', 'tools/page-audit/session_tell.py', 'tools/page-audit/refusal_reasons.py',
                  'tools/pm-task/land.py', 'tools/pm-task/gate.py', 'releases/rules.json'):   # move 23232: directory-wide
            self.assertEqual(self.v([start(1, AUTHOR), qa(2, QA)], files=DOCS_FILES + [{'filename': f}])[0], 'skip', f)
        renamed = [{'filename': 'handoffs/old.py', 'previous_filename': 'tools/page-audit/queue.py'}]
        self.assertEqual(self.v([qa(2, QA)], files=renamed)[0], 'skip')
        gh = FakeGH([pr(9)], {9: [{'filename': 'tools/page-audit/release_send.py'}]}, GREEN)
        with mock.patch.object(rs, 'git', return_value=MSGS), mock.patch.object(rs, 'moves_history', return_value=[qa(2, QA)]), \
                mock.patch.object(rs, 'record', return_value=True):
            self.assertEqual(mr.run(gh, cwd=DOCS), [])
            self.assertEqual(mr.run(gh, cwd=DOCS), [])   # a second run tells it no second time
        self.assertEqual(gh.merges, [])
        self.assertEqual(len(gh.posted), 1)
        self.assertIn('waits for a person, or for the Tier 5 route', gh.posted[0][1])

    def test_other_tools_and_test_folders_still_merge_with_a_go(self):
        for f in ('tools/batch/batch.py', 'tools/page-audit/tests/t.py', 'tools/pm-task/x-tests/t.py', 'releases/batch.json'):
            self.assertEqual(self.v([qa(2, QA)], files=[{'filename': f}])[0], 'merge', f)


class Ticket(unittest.TestCase):
    def test_branch_then_line_then_sole_ref(self):
        self.assertEqual(mr.ticket_of('claude/x-2603', 'Ticket: #1'), 2603)
        self.assertEqual(mr.ticket_of('claude/x', 'Fixes stuff.\nTicket: #2603, see #1234'), 2603)
        self.assertEqual(mr.ticket_of('claude/x', 'For #2603 (PR #2991 did the rest).'), 2603)
        self.assertIsNone(mr.ticket_of('claude/x', 'For #2603 and #2604.'))
        self.assertIsNone(mr.ticket_of('claude/x', ''))


class FakeGH:
    def __init__(self, prs, files, runs, merge_ok=True):
        self.prs, self._files, self.runs, self.merge_ok = prs, files, runs, merge_ok
        self.posted, self.merges = [], []

    def open_prs(self):
        return self.prs

    def files(self, n):
        return self._files[n]

    def check_runs(self, sha):
        return self.runs

    def comments(self, n):
        return [b for m, b in self.posted if m == n]

    def comment(self, n, body):
        self.posted.append((n, body))
        return True

    def api(self, path, method='GET', fields=None):
        self.merges.append((path, method, fields))
        return (True, {'merged': True}) if self.merge_ok else (False, {'message': 'Head branch was modified'})


class Run(unittest.TestCase):
    def go(self, gh, moves):
        with mock.patch.object(rs, 'git', return_value=MSGS), mock.patch.object(rs, 'moves_history', return_value=moves), \
                mock.patch.object(rs, 'record', return_value=True) as rec:
            return mr.run(gh, cwd=DOCS), rec

    def test_merges_pinned_to_the_head_says_so_and_records_it(self):
        gh = FakeGH([pr(9)], {9: DOCS_FILES}, GREEN)
        merged, rec = self.go(gh, [start(1, AUTHOR), qa(2, QA)])
        self.assertEqual(merged, [9])
        self.assertEqual(gh.merges, [('pulls/9/merge', 'PUT', {'sha': H, 'merge_method': 'merge'})])
        self.assertTrue(any('merged by release-send' in b for _, b in gh.posted))
        self.assertEqual(rec.call_args[0][0], T)

    def test_wait_is_told_once_per_head_and_reason(self):
        gh = FakeGH([pr(9)], {9: DOCS_FILES}, GREEN)
        self.go(gh, [start(1, AUTHOR)])
        self.go(gh, [start(1, AUTHOR)])
        self.assertEqual(len(gh.posted), 1)
        self.assertIn('is not merged yet', gh.posted[0][1])
        self.assertEqual(gh.merges, [])

    def test_refused_merge_is_told(self):
        gh = FakeGH([pr(9)], {9: DOCS_FILES}, GREEN, merge_ok=False)
        merged, _ = self.go(gh, [qa(2, QA)])
        self.assertEqual(merged, [])
        self.assertIn('Head branch was modified', gh.posted[0][1])

    def test_release_pr_is_left_to_release_send(self):
        gh = FakeGH([pr(9)], {9: [{'filename': 'releases/handover/a.zip'}, {'filename': 'releases/handover/a.json'}]}, GREEN)
        merged, _ = self.go(gh, [qa(2, QA)])
        self.assertEqual((merged, gh.merges, gh.posted), ([], [], []))

    def test_no_ticket_is_told_once_per_head_and_names_what_to_add(self):   # support move 486
        gh = FakeGH([pr(9, ref='claude/x', body='Docs only.')], {9: DOCS_FILES}, GREEN)
        self.go(gh, [qa(2, QA)])
        self.go(gh, [qa(2, QA)])
        self.assertEqual(len(gh.posted), 1)
        self.assertIn('names no ticket', gh.posted[0][1])
        self.assertIn('Ticket: #<id>', gh.posted[0][1])
        self.assertEqual(gh.merges, [])
        gh.prs = [pr(9, head=H2, ref='claude/x', body='Docs only.')]
        self.go(gh, [])
        self.assertEqual(len(gh.posted), 2)

    def test_cli_has_the_step(self):
        wf = open(os.path.join(DOCS, '.github', 'workflows', 'release-send.yml')).read()
        self.assertIn('release_send.py reviewed', wf)


if __name__ == '__main__':
    unittest.main()
