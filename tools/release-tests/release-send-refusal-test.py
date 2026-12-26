#!/usr/bin/env python3
"""tools/release-tests/release-send-refusal-test.py — #2522's Done-when (plan handoffs/2522-plan.md): a refused handover is told on its PR,
once per head, and the same refusal is caught by the builder's pre-flight (release_send.py preflight, and the git-push hook) before the push.
#2934 waited 30 minutes for a missing start record and #2951 for its note's placeholder, each told only on the ticket.
  python3 tools/release-tests/release-send-refusal-test.py   (exit 0: no check failed)
"""
import json, os, subprocess, sys, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
for p in (('tools', 'page-audit'), ('tools', 'pm-task'), ('tools', 'workflow-tests'), ('tools', 'session-hooks')):
    sys.path.insert(0, os.path.join(DOCS, *p))
import release_send as rs  # noqa: E402
import release_send_test as rst  # noqa: E402  (its git fixture: main holds #2379's gate moves, the clone's claude/ branch the handover)
import gates_test as gt  # noqa: E402
import align  # noqa: E402

PLACEHOLDER = 'The fix, built on Sync: YYYY-MM-DD HH:MM UTC'   # #2951's note


class CommentingGH(rst.FakeGH):
    """GitHub stood in, with the PR's comments."""
    def __init__(self, *a, **k):
        super().__init__(*a, **k); self.posted = {}

    def comments(self, n):
        return list(self.posted.get(n, []))

    def comment(self, n, body):
        self.posted.setdefault(n, []).append(body); return True


class Fixture(rst.Next):
    """rst.Next's real git history, without its own tests."""
    test_all_gates_go_writes_the_handover_for_send = test_pending_checks_wait_and_red_checks_refuse_once = None
    test_a_handover_naming_a_session_that_never_started_the_build_is_refused = test_a_pr_without_a_handover_is_left_alone = None

    def setUp(self):
        self.saved = {k: getattr(rs, k) for k in ('record', 'recorded')}
        super().setUp()
        self.addCleanup(lambda: [setattr(rs, k, v) for k, v in self.saved.items()])

    def handover(self, **ho):
        """A new commit on the claude/ branch with this handover json; the PR's head follows it."""
        open(os.path.join(self.c, 'releases', 'handover', 'x.json'), 'w').write(json.dumps(dict(rst.HO, **ho)))
        rst.sh('git', 'add', '-A', cwd=self.c); rst.sh('git', 'commit', '-qm', 'handover %s' % sorted(ho), cwd=self.c)
        self.pr['head']['sha'] = self.head = rst.sh('git', 'rev-parse', 'HEAD', cwd=self.c)

    def told(self, gh):
        return gh.posted.get(7, [])


class ToldOnThePR(Fixture):
    def test_a_missing_start_record_is_told_on_the_pr_once_per_head(self):
        self.handover(session=gt.PM)   # #2934: the session named never recorded a start on the ticket
        gh = CommentingGH([self.pr], self.fs)
        self.run_next(gh); self.run_next(gh)
        self.assertEqual(len(self.told(gh)), 1, 'one comment for one head, however many runs')
        body = self.told(gh)[0]
        self.assertIn('recorded no start on #2379', body); self.assertIn('support_move.py record start --ticket 2379', body)   # the reason and its exact fix
        self.assertIn('<!-- release-send %s ' % self.head[:12], body)   # its key: one comment per head and reason
        self.assertIn('push a new commit', body)
        self.assertEqual(len(self.recorded), 1, 'the ticket record stays as it was')
        self.assertIn(self.recorded[0][2].strip()[:200], body, 'the comment is the ticket record\'s own text (ADR condition 1)')
        self.handover(session=gt.PM, note='The fix again, built on Sync: 2026-12-25 15:00 UTC')   # a new head, still refused: told again
        self.run_next(gh)
        self.assertEqual(len(self.told(gh)), 2)

    def test_a_placeholder_note_is_told_on_the_pr(self):
        self.handover(note=PLACEHOLDER)   # #2951
        gh = CommentingGH([self.pr], self.fs)
        self.run_next(gh)
        self.assertEqual(len(self.told(gh)), 1); self.assertIn('still holds the placeholder "YYYY-MM-DD HH:MM"', self.told(gh)[0])

    def test_a_pr_files_refusal_with_no_ticket_is_still_told(self):
        gh = CommentingGH([self.pr], self.fs + rst.files('website/x.php'))
        self.run_next(gh)
        self.assertEqual(self.recorded, [], 'no ticket to record on'); self.assertEqual(len(self.told(gh)), 1)
        self.assertIn('website/x.php', self.told(gh)[0])

    def test_a_ready_handover_and_a_wait_post_nothing(self):
        gh = CommentingGH([self.pr], self.fs)
        self.run_next(gh)
        self.assertEqual(self.told(gh), [])
        gh = CommentingGH([self.pr], self.fs, [{'name': 'smoke', 'status': 'queued'}])
        self.run_next(gh)
        self.assertEqual(self.told(gh), [])

    def test_a_github_that_cannot_comment_never_stops_the_run(self):
        class Broken(CommentingGH):
            def comments(self, n):
                raise RuntimeError('down')
        self.handover(note=PLACEHOLDER)
        self.run_next(Broken([self.pr], self.fs))
        self.assertEqual(len(self.recorded), 1, 'the ticket is still told')

    def test_the_land_jobs_refusal_is_told_too(self):
        gh = CommentingGH([], [])
        h = {'pr': 7, 'head': self.head, 'ticket': 2379, 'stem': 'x', 'zsha': self.zsha, 'ho': rst.HO, 'branch': 'claude/x-2379'}
        saved = {k: getattr(rs, k) for k in ('looked_up', 'resolved', 'rel_of')}
        self.addCleanup(lambda: [setattr(rs, k, v) for k, v in saved.items()])
        rs.looked_up = lambda reasons, *a, **k: (reasons, None)
        rs.resolved = lambda reasons, *a, **k: reasons
        rs.record_refusal(h, '', '', 1, None, [{'code': 'ticket', 'tool': 'send.py'}], self.c, gh)
        rs.record_refusal(h, '', '', 1, None, [{'code': 'ticket', 'tool': 'send.py'}], self.c, gh)
        self.assertEqual(len(self.told(gh)), 1); self.assertEqual(len(self.recorded), 1)
        self.assertIn(rs.TOLD % rs.refusal_key(self.head, rs.refusal_reasons.dump([{'code': 'ticket', 'tool': 'send.py'}])), self.told(gh)[0])


class ToldLater(Fixture):
    """Release & QA must-fixes and untested paths (move 22546)."""

    def as_moves(self):
        return [{'n': i, 'id': t, 'session': rs.WORKFLOW, 'record': {'kind': k, 'body': n}} for i, (t, k, n) in enumerate(self.recorded)]

    def test_a_refusal_whose_comment_failed_is_told_on_a_later_run(self):
        class Down(CommentingGH):
            def comment(self, n, body):
                return False
        self.handover(note=PLACEHOLDER)
        down = Down([self.pr], self.fs)
        self.run_next(down)
        self.assertEqual(len(self.recorded), 1); self.assertEqual(self.told(down), [])
        saved = rs.main_moves
        self.addCleanup(lambda: setattr(rs, 'main_moves', saved))
        rs.main_moves = lambda cwd=None: self.as_moves()
        gh = CommentingGH([self.pr], self.fs)
        self.run_next(gh); self.run_next(gh)
        self.assertEqual(len(self.told(gh)), 1, 'told once, from the record')
        self.assertIn(self.recorded[0][2].strip()[:200], self.told(gh)[0]); self.assertEqual(len(self.recorded), 1, 'no second record')
        self.handover(note='The fix, built on Sync: 2026-12-25 15:00 UTC', session=gt.PM)   # another head's record is not this one's
        rs.main_moves = lambda cwd=None: self.as_moves()[:1]
        fresh = CommentingGH([], [])   # a PR with no comments yet, so the once-per-key check can't hide a wrong match (Release & QA r2)
        rs.told_again(fresh, 7, self.head, self.c)
        self.assertEqual(self.told(fresh), [])

    def test_an_already_recorded_door_refusal_is_told(self):
        saved = {k: getattr(rs, k) for k in ('looked_up', 'resolved')}
        self.addCleanup(lambda: [setattr(rs, k, v) for k, v in saved.items()])
        rs.looked_up = lambda reasons, *a, **k: (reasons, None)
        rs.resolved = lambda reasons, *a, **k: reasons
        h = {'pr': 7, 'head': self.head, 'ticket': 2379, 'stem': 'x', 'zsha': self.zsha, 'ho': rst.HO, 'branch': 'claude/x-2379'}
        reasons = [{'code': 'ticket', 'tool': 'send.py'}]
        rs.record_refusal(h, '', '', 1, None, reasons, self.c, None)   # recorded with no comment (before #2522)
        gh = CommentingGH([], [])
        rs.record_refusal(h, '', '', 1, None, reasons, self.c, gh)
        self.assertEqual(len(self.recorded), 1); self.assertEqual(len(self.told(gh)), 1)

    def test_lands_missing_gate_is_told(self):
        import tempfile
        d = tempfile.mkdtemp()
        h = {'pr': 7, 'head': self.head, 'ticket': 2379, 'stem': 'x', 'zsha': self.zsha, 'ho': rst.HO, 'branch': 'claude/x-2379'}
        json.dump(h, open(os.path.join(d, 'handover.json'), 'w')); open(os.path.join(d, 'sent'), 'w').write('now')
        open(os.path.join(d, 'x.zip'), 'wb').write(self.zb)
        saved = {k: getattr(rs, k) for k in ('territories', 'moves_history')}
        self.addCleanup(lambda: [setattr(rs, k, v) for k, v in saved.items()])
        rs.territories = lambda m: (); rs.moves_history = lambda t, cwd=None, **k: []
        gh = CommentingGH([], [])
        self.assertEqual(rs.cmd_land(type('A', (), {'dir': d, 'mirror': ''})(), gh, self.c, landing=object()), 1)
        self.assertEqual(len(self.told(gh)), 1); self.assertIn('not merged', self.told(gh)[0]); self.assertIn('no gate record', self.told(gh)[0])


class CaughtBeforeThePush(Fixture):
    def reasons_of_candidate(self):
        return rs.candidate(self.pr, rst.FakeGH([self.pr], self.fs), self.c)

    def test_the_preflight_refuses_what_release_send_refuses(self):
        for ho, says in (({'session': gt.PM}, 'recorded no start on #2379'), ({'note': PLACEHOLDER}, 'still holds the placeholder'),
                         ({'ticket': '2379'}, 'names its ticket as a number')):
            self.handover(**ho)
            why, _ = rs.preflight(self.c, fetch=False)
            state, info = self.reasons_of_candidate()
            self.assertEqual(state, 'refused', ho); self.assertTrue(why, ho)
            self.assertEqual(why, info['why'], 'the pre-flight and the workflow give the same reasons (%s)' % ho)
            self.assertIn(says, '; '.join(why))
            self.assertEqual(rs.cmd_preflight(type('A', (), {'ref': 'HEAD', 'no_fetch': True})(), self.c), 1)

    def test_a_good_handover_passes_and_lists_what_it_will_wait_for(self):
        why, waits = rs.preflight(self.c, fetch=False, door=False)   # #2540: send.py's part is preflight-parity-test.py's
        self.assertEqual(why, []); self.assertEqual(waits, [])   # the fixture's gates are all Go
        self.assertEqual(rs.cmd_preflight(type('A', (), {'ref': 'HEAD', 'no_fetch': True, 'no_door': True})(), self.c), 0)

    def test_a_branch_that_hands_nothing_over_is_not_checked(self):
        rst.sh('git', 'checkout', '-q', '-b', 'claude/docs-only', 'origin/main', cwd=self.c)
        self.assertEqual(rs.preflight(self.c, fetch=False), (None, []))

    def test_the_push_hook_refuses_the_push_and_lets_a_good_one_through(self):
        c = {'release_send_only': True}
        self.assertEqual(align.handover_preflight(self.c, c), '')
        self.handover(note=PLACEHOLDER)
        self.assertIn('still holds the placeholder', align.handover_preflight(self.c, c))
        self.assertEqual(align.handover_preflight(self.c, {'release_send_only': False}), '')
        root = os.path.join(self.o)   # a root whose rules.json switches release_send_only on
        d = json.load(open(os.path.join(DOCS, 'releases', 'rules.json'))); d['session_hooks']['release_send_only'] = True
        os.makedirs(os.path.join(root, 'releases'), exist_ok=True); json.dump(d, open(os.path.join(root, 'releases', 'rules.json'), 'w'))
        env = {'CLAUDE_CODE_REMOTE': 'true', 'CLAUDE_CODE_REMOTE_SESSION_ID': 'cse_01TESTSESSION'}
        code, msg = align.pre({'tool_name': 'Bash', 'tool_input': {'command': 'git push -u origin claude/x-2379'}, 'cwd': self.c}, env, root)
        self.assertEqual(code, 2); self.assertIn('#2522', msg); self.assertIn('YYYY-MM-DD', msg)

    def hook(self, cmd, cwd):
        root = self.o
        d = json.load(open(os.path.join(DOCS, 'releases', 'rules.json'))); d['session_hooks']['release_send_only'] = True
        json.dump(d, open(os.path.join(root, 'releases', 'rules.json'), 'w'))
        env = {'CLAUDE_CODE_REMOTE': 'true', 'CLAUDE_CODE_REMOTE_SESSION_ID': 'cse_01TESTSESSION'}
        return align.pre({'tool_name': 'Bash', 'tool_input': {'command': cmd}, 'cwd': cwd}, env, root)

    def test_the_hook_checks_the_branch_the_push_sends_not_the_one_checked_out(self):
        self.handover(note=PLACEHOLDER)
        rst.sh('git', 'branch', 'claude/docs-only', 'origin/main', cwd=self.c)
        self.assertEqual(self.hook('git push origin claude/docs-only', self.c)[0], 0, 'a docs-only push is never blocked (ADR condition 2)')
        self.assertEqual(self.hook('git push origin :claude/old', self.c)[0], 0, 'a delete sends nothing')
        rst.sh('git', 'checkout', '-q', 'claude/docs-only', cwd=self.c)
        self.assertEqual(self.hook('git push origin claude/x-2379', self.c)[0], 2, 'the refused handover named, from another branch')
        self.assertEqual(self.hook('git push', self.c)[0], 0)
        rst.sh('git', 'checkout', '-q', 'claude/x-2379', cwd=self.c)
        self.assertEqual(self.hook('git -C %s push -u origin claude/x-2379' % self.c, DOCS)[0], 2, 'git -C is honoured')

    def test_the_hook_gives_up_in_time_and_on_a_failed_fetch(self):
        import time
        self.handover(note=PLACEHOLDER)
        saved = (rs.preflight, align.PREFLIGHT_SECONDS)
        self.addCleanup(lambda: (setattr(rs, 'preflight', saved[0]), setattr(align, 'PREFLIGHT_SECONDS', saved[1])))
        rs.preflight = lambda *a, **k: (time.sleep(3), (['slow'], []))[1]
        align.PREFLIGHT_SECONDS = 0.5
        t = time.time(); self.assertEqual(align.handover_preflight(self.c, {'release_send_only': True}), ''); self.assertLess(time.time() - t, 2)
        rs.preflight, align.PREFLIGHT_SECONDS = saved
        rst.sh('git', 'remote', 'set-url', 'origin', '/nonexistent', cwd=self.c)   # origin/main can't be read fresh: a stale start record never refuses
        self.assertEqual(align.handover_preflight(self.c, {'release_send_only': True}), '')

    def test_the_hook_fails_open(self):
        saved = rs.preflight
        self.addCleanup(lambda: setattr(rs, 'preflight', saved))
        rs.preflight = lambda *a, **k: 1 / 0
        self.assertEqual(align.handover_preflight(self.c, {'release_send_only': True}), '')


class Workflows(unittest.TestCase):
    def test_the_prs_push_starts_release_send_on_main_with_no_pr_code(self):
        import yaml
        k = yaml.safe_load(open(os.path.join(DOCS, '.github', 'workflows', 'release-send-kick.yml')))
        on = k.get('on', k.get(True))
        self.assertIn('pull_request', on); self.assertNotIn('pull_request_target', on)
        self.assertIn('releases/handover/**', on['pull_request']['paths'])
        self.assertEqual(k['permissions'], {'actions': 'write'})
        steps = k['jobs']['kick']['steps']
        self.assertEqual(len(steps), 1); self.assertNotIn('uses', steps[0])   # no checkout: no PR code, no secret
        self.assertIn('gh workflow run release-send.yml', steps[0]['run']); self.assertIn('--ref main', steps[0]['run'])
        self.assertNotIn('secrets.', open(os.path.join(DOCS, '.github', 'workflows', 'release-send-kick.yml')).read())
        y = yaml.safe_load(open(os.path.join(DOCS, '.github', 'workflows', 'release-send.yml')))
        on = y.get('on', y.get(True))
        self.assertNotIn('pull_request_target', on); self.assertIn('workflow_dispatch', on)
        self.assertEqual(y['jobs']['pick']['permissions'].get('pull-requests'), 'write', 'pick tells the PR')
        self.assertEqual(y['jobs']['land']['permissions'].get('pull-requests'), 'write', 'land tells the PR')


if __name__ == '__main__':
    unittest.main(verbosity=1)
