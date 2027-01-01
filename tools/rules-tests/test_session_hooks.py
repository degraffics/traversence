"""SESSION-ALIGNMENT (ticket #2276, move 20505): the hooks in .claude/settings.json (tools/session-hooks/align.py).
PreToolUse refuses a push or a live-site write outside the gated tools; Stop refuses to end a turn that changed something unrecorded on its ticket;
SessionStart loads the ticket and the rules from code. The refusals are quoted in the assertions."""
import json, os, subprocess, sys, tempfile, time, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'session-hooks'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import align  # noqa: E402

CLOUD = {'CLAUDE_CODE_REMOTE': 'true', 'CLAUDE_CODE_REMOTE_SESSION_ID': 'cse_01TESTSESSION'}


def sh(*a, cwd=None):
    env = {**os.environ, 'GIT_AUTHOR_NAME': 't', 'GIT_AUTHOR_EMAIL': 't@t', 'GIT_COMMITTER_NAME': 't', 'GIT_COMMITTER_EMAIL': 't@t'}
    return subprocess.run(a, cwd=cwd, check=True, capture_output=True, text=True, env=env).stdout


def repo(branch='claude/thing-2276'):
    """(clone, origin): a clone on `branch` of an origin whose main holds releases/queue-moves.json."""
    o = tempfile.mkdtemp(); sh('git', 'init', '-q', '-b', 'main', o)
    os.makedirs(os.path.join(o, 'releases')); json.dump({'moves': [], 'last_n': 0}, open(os.path.join(o, 'releases', 'queue-moves.json'), 'w'))
    sh('git', 'add', '-A', cwd=o); sh('git', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'init', cwd=o)
    c = os.path.join(tempfile.mkdtemp(), 'c'); sh('git', 'clone', '-q', o, c)
    if branch != 'main':
        sh('git', 'checkout', '-q', '-b', branch, cwd=c)
    return c, o


def add_move(o, sid, at, i=1):
    p = os.path.join(o, 'releases', 'queue-moves.json'); d = json.load(open(p))
    d['moves'].append({'session': 'Session (%s)' % sid, 'id': 2276, 'record': {'kind': 'result', 'body': 'x'}, 'n': i, 'at': at}); json.dump(d, open(p, 'w'))
    sh('git', 'add', '-A', cwd=o); sh('git', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'move', cwd=o)


def pre(cmd, env=CLOUD, tool='Bash', cwd=None):
    return align.pre({'tool_name': tool, 'tool_input': {'command': cmd}, 'cwd': cwd or REPO}, env, ROOT)


REPO, _O = repo()
MAIN, _OM = repo('main')


class PreToolUse(unittest.TestCase):
    def test_a_push_to_main_is_refused_in_every_form_with_its_next_step(self):
        for cmd in ('git push origin main', 'git push origin HEAD:main', 'git push --force origin main', 'git push origin +main:main', 'cd /x && git push origin main',
                    'echo hi; git push origin main', 'bash -c "git push origin main"', 'git push --all', 'git -C /somewhere push origin main', 'git push origin claude/a:main',
                    'git push origin claude/a main', 'git push origin --delete main'):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd)
        code, msg = pre('git push origin main')
        self.assertIn('Refused by the session-alignment hook (#2276 move 20505): git push to main, in `git push origin main`', msg)
        self.assertIn('Next: push a claude/<topic> branch and open a PR (R2)', msg)

    def test_a_plain_push_on_main_is_refused_and_on_a_claude_branch_is_allowed(self):
        self.assertEqual(pre('git push', cwd=MAIN)[0], 2)
        self.assertEqual(pre('git push', cwd=REPO)[0], 0)
        self.assertEqual(pre('git push -u origin HEAD', cwd=REPO)[0], 0)
        self.assertEqual(pre('git push -u origin HEAD', cwd=MAIN)[0], 2)

    def test_a_claude_branch_push_for_a_pr_is_allowed(self):
        for cmd in ('git push -u origin claude/x', 'git push --force-with-lease origin claude/x', 'git push origin --delete claude/x', 'git push -q -u origin claude/a-1 2>&1 | tail -1',
                    'git fetch -q origin main && git rebase -q origin/main && git push -q --force-with-lease origin claude/x', 'git push origin HEAD:refs/heads/claude/y'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_the_gated_tools_and_words_that_only_mention_a_push_pass(self):
        for cmd in ('python3 tools/page-audit/queue.py record 2276 result --note "git push origin main is refused"', 'python3 tools/page-audit/support_move.py list', "python3 - <<'E'\nimport subprocess\nsubprocess.run(['git','push','origin','main'])\nE", 'git commit -m "push to main"', 'echo git push origin main'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_github_api_writes_to_main_are_refused_and_the_pr_flow_passes(self):
        for cmd in ('gh api -X PUT repos/degraffics/traversence/contents/x.md -f message=m -f content=Zg==', 'gh api repos/degraffics/traversence/git/refs -f ref=refs/heads/x -f sha=1',
                    'gh api -X POST repos/degraffics/traversence/merges -f base=main -f head=x', 'gh api -X POST repos/degraffics/traversence/dispatches -f event_type=x'):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        self.assertIn('gh api PUT repos/degraffics/traversence/contents/x.md writes to the repository outside a claude/ PR', pre('gh api -X PUT repos/degraffics/traversence/contents/x.md -f message=m')[1])
        for cmd in ('gh api -X POST repos/degraffics/traversence/pulls -f title=t -f head=claude/x -f base=main', 'gh api -X PUT repos/degraffics/traversence/pulls/5/merge -f merge_method=squash',
                    'gh api -X POST repos/degraffics/traversence/actions/workflows/live-read.yml/dispatches -f ref=main', 'gh api repos/degraffics/traversence/pulls/5 --jq .state',
                    'gh api repos/degraffics/traversence/contents/README.md', 'gh api -X PUT repos/degraffics/traversence/pulls/*/update-branch'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_a_write_to_the_live_site_outside_the_gated_tools_is_refused_and_a_read_passes(self):
        for cmd in ('curl -X POST https://traversence.com/api/queue-pull.php', 'curl -d x=1 https://traversence.com/api/x', 'curl -F f=@a https://trvgo.us/up', 'ssh user@traversence.com ls',
                    'scp a.php traversence.com:/home/x', 'wget --post-data=x https://traversence.com/a'):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        self.assertIn('a curl request that writes to the live site', pre('curl -X POST https://traversence.com/api/x')[1])
        self.assertIn('live-read.yml', pre('curl -X POST https://traversence.com/api/x')[1])
        for cmd in ('curl -sS https://traversence.com/faq.php', 'curl -X POST https://example.org/hook', 'ping traversence.com'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_only_cloud_bash_sessions_are_held(self):
        self.assertEqual(pre('git push origin main', env={})[0], 0)
        self.assertEqual(pre('git push origin main', env={**CLOUD, 'GITHUB_ACTIONS': 'true'})[0], 0)   # the PM's runs have their own gates
        self.assertEqual(pre('git push origin main', tool='Read')[0], 0)

    def test_a_hook_that_breaks_fails_open_and_says_so(self):
        env = {k: v for k, v in {**os.environ, **CLOUD}.items() if k != 'GITHUB_ACTIONS'}   # a session's environment, on GitHub's runner too (#2392)
        r = subprocess.run([sys.executable, os.path.join(ROOT, 'tools', 'session-hooks', 'align.py'), 'pre'], input='{"tool_name": "Bash", "tool_input": 5}', capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0)
        r = subprocess.run([sys.executable, os.path.join(ROOT, 'tools', 'session-hooks', 'align.py'), 'pre'], input=json.dumps({'tool_name': 'Bash', 'tool_input': {'command': 'git push origin main'}, 'cwd': REPO}),
                           capture_output=True, text=True, env=env)
        self.assertEqual((r.returncode, r.stdout), (2, '')); self.assertIn('Refused by the session-alignment hook', r.stderr)


class Stop(unittest.TestCase):
    def test_a_turn_that_changed_something_with_no_record_is_refused_and_a_record_lets_it_end(self):
        c, o = repo()
        open(os.path.join(c, 'a.txt'), 'w').write('x')
        code, msg = align.stop({}, CLOUD, c)
        self.assertEqual(code, 2)
        self.assertIn('Refused by the session-alignment hook (#2276 move 20505): this session changed something', msg)
        self.assertIn('python3 tools/page-audit/support_move.py record result --ticket 2276', msg)
        self.assertIn('Next: record it on the ticket, then end the turn', msg)
        add_move(o, 'session_01TESTSESSION', time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time() + 5)))
        self.assertEqual(align.stop({}, CLOUD, c)[0], 0)

    def test_commits_not_in_main_count_as_a_change_and_another_sessions_record_does_not(self):
        c, o = repo()
        open(os.path.join(c, 'a.txt'), 'w').write('x'); sh('git', 'add', '-A', cwd=c); sh('git', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'work', cwd=c)
        self.assertEqual(align.stop({}, CLOUD, c)[0], 2)   # clean tree, one commit ahead of origin/main
        add_move(o, 'session_01SOMEONEELSE', time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time() + 5)))
        self.assertEqual(align.stop({}, CLOUD, c)[0], 2)
        add_move(o, 'session_01TESTSESSION', time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time() + 5)), 2)
        self.assertEqual(align.stop({}, CLOUD, c)[0], 0)

    def test_a_fetched_pr_branch_checked_out_to_review_is_not_a_change(self):
        """sm-hook-gate-reviewer: a gate reviewer checks out someone else's PR head (on origin, not in origin/main): it ends freely."""
        c, o = repo('main')
        sh('git', 'checkout', '-q', '-b', 'claude/their-pr', cwd=o)
        open(os.path.join(o, 'b.txt'), 'w').write('theirs'); sh('git', 'add', '-A', cwd=o); sh('git', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'pr', cwd=o)
        sh('git', 'checkout', '-q', 'main', cwd=o)
        sh('git', 'fetch', '-q', 'origin', 'claude/their-pr', cwd=c); sh('git', 'checkout', '-q', '-B', 'claude/their-pr', 'origin/claude/their-pr', cwd=c)
        self.assertEqual(align.changed_at(c), 0)
        self.assertEqual(align.stop({}, CLOUD, c)[0], 0)

    def test_a_local_commit_is_a_change_before_and_after_its_push(self):
        c, o = repo()
        open(os.path.join(c, 'a.txt'), 'w').write('x'); sh('git', 'add', '-A', cwd=c); sh('git', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'work', cwd=c)
        self.assertGreater(align.changed_at(c), 0)
        code, msg = align.stop({}, CLOUD, c)
        self.assertEqual(code, 2)
        self.assertIn('records its verdict as result under its own role (never start', msg)
        sh('git', 'push', '-q', 'origin', 'claude/thing-2276', cwd=c)   # pushed for its PR: still this session's change
        self.assertEqual(align.stop({}, CLOUD, c)[0], 2)

    def test_a_read_only_turn_a_repeat_stop_and_a_non_cloud_run_end_freely(self):
        c, o = repo()
        self.assertEqual(align.stop({}, CLOUD, c)[0], 0)                 # nothing changed
        open(os.path.join(c, 'a.txt'), 'w').write('x')
        self.assertEqual(align.stop({'stop_hook_active': True}, CLOUD, c)[0], 0)   # asked once already: never a loop
        self.assertEqual(align.stop({}, {}, c)[0], 0)
        self.assertEqual(align.stop({}, {**CLOUD, 'GITHUB_ACTIONS': 'true'}, c)[0], 0)
        self.assertEqual(align.stop({}, {'CLAUDE_CODE_REMOTE': 'true'}, c)[0], 0)   # no session id: cannot judge, never stuck

    def test_a_queue_py_record_made_by_the_senior_ceo_is_what_counts(self):
        c, o = repo()
        open(os.path.join(c, 'a.txt'), 'w').write('x')
        add_move(o, 'session_01CEO', time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time() + 5)))
        self.assertEqual(align.stop({}, {'CLAUDE_CODE_REMOTE': 'true', 'CLAUDE_CODE_REMOTE_SESSION_ID': 'session_01CEO'}, c)[0], 0)


class Start(unittest.TestCase):
    def test_it_loads_the_ticket_and_the_rules_from_code(self):
        c, o = repo()
        os.makedirs(os.path.join(c, 'site-audit', 'results'))
        json.dump({'requests': [{'id': 2276, 'what': 'Rules the build gates', 'stage': 'building', 'ticket': 'work'}]}, open(os.path.join(c, 'site-audit', 'results', 'build-requests.json'), 'w'))
        old = os.environ.get('TICKET_DOCS'); os.environ['TICKET_DOCS'] = c
        try:
            code, msg = align.start({}, CLOUD, ROOT if False else c)
        finally:
            os.environ.pop('TICKET_DOCS') if old is None else os.environ.__setitem__('TICKET_DOCS', old)
        self.assertEqual(code, 0)
        self.assertIn('Your ticket: #2276 Rules the build gates (stage building)', msg)
        code, msg = align.start({}, CLOUD, ROOT)
        self.assertIn('Rules every task works under', msg); self.assertIn('R0:', msg)
        self.assertIn('claude-docs/rules-enforcement.md', msg)
        self.assertIn('Take one from the queue', align.start({}, CLOUD, MAIN)[1])   # on main: no ticket named
        self.assertEqual(align.start({}, {}, ROOT), (0, ''))


class RoleParameters(unittest.TestCase):
    """Move 20507, h1: every hook reads a role's parameters from role_params() and falls back to the generic gates; h2 adds releases/roles.json."""
    def roles_root(self, roles):
        d = tempfile.mkdtemp(); os.makedirs(os.path.join(d, 'releases'))
        for f in ('rules.json',):
            open(os.path.join(d, 'releases', f), 'w').write(open(os.path.join(ROOT, 'releases', f)).read())
        json.dump({'roles': roles}, open(os.path.join(d, 'releases', 'roles.json'), 'w'))
        return d

    def test_no_role_or_an_unknown_role_or_no_roles_file_is_the_generic_gates(self):
        g = align.role_params('')
        self.assertEqual((g['role'], g['tools'], g['areas']), ('generic', None, None))
        self.assertEqual(align.role_params('Builder', tempfile.mkdtemp())['role'], 'generic')     # no roles file yet (h1)
        self.assertEqual(align.role_params('Nobody', self.roles_root({'Builder': {'tools': ['python3']}}))['role'], 'generic')

    def test_a_roles_entry_overrides_only_the_keys_it_names(self):
        root = self.roles_root({'Builder': {'tier': 4, 'tools': ['python3', 'git'], 'outputs': ['release record', 'evidence'], 'bogus': 1}})
        p = align.role_params('Builder', root)
        self.assertEqual((p['role'], p['tier'], p['tools'], p['outputs']), ('Builder', 4, ['python3', 'git'], ['release record', 'evidence']))
        self.assertEqual(p['escalation'], align.GENERIC['escalation']); self.assertNotIn('bogus', p)

    def test_the_role_s_tools_gate_pre_tool_use_and_its_outputs_are_named_by_stop(self):
        root = self.roles_root({'Builder': {'tools': ['python3', 'git'], 'outputs': ['release record on the ticket']}})
        env = {**CLOUD, 'QUEUE_ROLE': 'Builder'}
        code, msg = align.pre({'tool_name': 'Bash', 'tool_input': {'command': 'curl https://example.org'}, 'cwd': REPO}, env, root)
        self.assertEqual(code, 2); self.assertIn("`curl` is not one of the Builder role's tools (python3, git)", msg)
        self.assertEqual(align.pre({'tool_name': 'Bash', 'tool_input': {'command': 'python3 x.py'}, 'cwd': REPO}, env, root)[0], 0)
        c, o = repo(); open(os.path.join(c, 'a.txt'), 'w').write('x')
        code, msg = align.stop({}, env, c)   # (the roles file is read from the module's own root: Builder is generic there)
        self.assertEqual(code, 2); self.assertIn('Required before it ends (generic role): a record on its support ticket (support_move.py record)', msg)
        self.assertIn('Your role: generic', align.start({}, CLOUD, ROOT)[1])


class ScriptFiles(unittest.TestCase):
    """sm-hook-script-gap (move 1945): a script run through bash, sh, source or . is read and each of its lines checked like the command line,
    one level of nesting deep; a script that can't be read is refused."""
    def script(self, body, name='s.sh', d=None):
        d = d or tempfile.mkdtemp(); f = os.path.join(d, name)
        open(f, 'w').write(body)
        return f

    def test_a_script_that_pushes_to_main_is_refused_in_every_form(self):
        f = self.script('#!/bin/bash\nset -e\necho hi\ngit push origin main\n')
        for cmd in ('bash %s' % f, 'sh %s' % f, 'source %s' % f, '. %s' % f, 'bash -e -x %s arg' % f, 'bash -o pipefail %s' % f, 'cd /tmp && bash %s' % f,
                    'echo x; bash %s 2>&1 | tail -1' % f, 'bash -c "bash %s"' % f, 'sudo bash -- %s' % f):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd)
            self.assertIn('git push to main, in `git push origin main, in `%s`' % f, msg)
        rel = self.script('git push origin HEAD:main\n', 'rel.sh', REPO)
        self.assertEqual(pre('bash rel.sh')[0], 2)
        self.assertEqual(pre('bash ./rel.sh', cwd=os.path.dirname(REPO))[0], 2)   # not found there: refused as unreadable
        os.remove(rel)

    def test_a_script_with_a_github_api_write_or_a_live_site_write_is_refused(self):
        code, msg = pre('bash %s' % self.script('gh api -X PUT repos/degraffics/traversence/contents/x.md -f message=m -f content=Zg==\n'))
        self.assertEqual(code, 2); self.assertIn('gh api PUT repos/degraffics/traversence/contents/x.md writes to the repository outside a claude/ PR', msg)
        self.assertEqual(pre('sh %s' % self.script('curl -X POST https://traversence.com/api/queue-pull.php\n'))[0], 2)
        self.assertEqual(pre('bash %s' % self.script('x=1 && bash -c "git push origin main"\n'))[0], 2)   # bash -c inside a script

    def test_a_script_of_allowed_commands_passes(self):
        f = self.script('#!/bin/bash\n# git push origin main (a comment)\nset -euo pipefail\ngit fetch -q origin main\n'
                        'python3 tools/page-audit/queue.py record 2276 result --note "done"\npython3 tools/page-audit/support_move.py list\n'
                        'git push -u origin claude/x\ngit push --force-with-lease origin claude/x\ngh api repos/degraffics/traversence/pulls/5 --jq .state\n'
                        'gh api -X POST repos/degraffics/traversence/pulls -f title=t -f head=claude/x -f base=main\ncurl -sS https://traversence.com/faq.php\n'
                        "python3 - <<'P'\nprint('git push origin main')\nP\necho done\n")
        for cmd in ('bash %s' % f, 'sh %s' % f, 'source %s' % f, '. %s' % f):
            self.assertEqual(pre(cmd), (0, ''), cmd)
        for cmd in ('bash -c "echo hi"', 'bash', 'echo bash x.sh', 'git commit -m "bash missing.sh"'):
            self.assertEqual(pre(cmd)[0], 0, cmd)   # no file run (a command string, no input, or words that only mention one)
        self.assertEqual(pre('bash -s < missing-x')[0], 2)   # sm-hook-heredoc-gap: stdin from a file is read, and a missing one refused

    def test_a_missing_or_unreadable_script_is_refused_with_its_reason(self):
        code, msg = pre('bash /nonexistent/x.sh')
        self.assertEqual(code, 2)
        self.assertIn('Refused by the session-alignment hook (sm-hook-script-gap): `bash /nonexistent/x.sh` runs the script /nonexistent/x.sh, and it cannot be read', msg)
        self.assertIn('cannot be checked', msg)
        for cmd in ('source missing.sh', '. ./missing.sh', 'bash $NOPE_UNSET_VAR/x.sh', 'bash /tmp/*.sh', 'sh %s' % tempfile.mkdtemp()):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        d = tempfile.mkdtemp(); f = self.script('echo ok\n', 'v.sh', d)
        self.assertEqual(pre('bash $SCRIPT_DIR/v.sh', env={**CLOUD, 'SCRIPT_DIR': d})[0], 0)   # a variable the session has is read

    def test_one_level_of_nesting_is_checked_and_deeper_is_refused(self):
        d = tempfile.mkdtemp()
        inner = self.script('echo a\ngit push origin main\n', 'inner.sh', d)
        outer = self.script('echo start\nbash %s\n' % inner, 'outer.sh', d)
        code, msg = pre('bash %s' % outer)
        self.assertEqual(code, 2); self.assertIn('%s (run by `%s`)' % (inner, outer), msg)
        ok_inner = self.script('echo a\ngit push -u origin claude/x\n', 'ok_inner.sh', d)
        ok_outer = self.script('source %s\n' % ok_inner, 'ok_outer.sh', d)
        self.assertEqual(pre('bash %s' % ok_outer)[0], 0)
        self.assertEqual(pre('bash %s' % self.script('bash %s\n' % os.path.join(d, 'gone.sh'), 'o2.sh', d))[0], 2)   # nested and missing
        third = self.script('bash %s\n' % ok_outer, 'third.sh', d)   # third.sh -> ok_outer.sh -> ok_inner.sh: past one nested level
        code, msg = pre('bash %s' % third)
        self.assertEqual(code, 2); self.assertIn('more than 2 levels deep', msg)

    def test_the_role_s_tools_apply_to_a_script_s_lines(self):
        root = RoleParameters.roles_root(None, {'Builder': {'tools': ['python3', 'bash', 'echo']}})
        env = {**CLOUD, 'QUEUE_ROLE': 'Builder'}
        code, msg = align.pre({'tool_name': 'Bash', 'tool_input': {'command': 'bash %s' % self.script('echo a\ncurl https://example.org\n')}, 'cwd': REPO}, env, root)
        self.assertEqual(code, 2); self.assertIn("`curl` is not one of the Builder role's tools", msg)
        self.assertEqual(align.pre({'tool_name': 'Bash', 'tool_input': {'command': 'bash %s' % self.script('echo a\npython3 x.py\n')}, 'cwd': REPO}, env, root)[0], 0)

    def test_a_script_run_by_send_py_is_refused_behind_release_send_only(self):
        on = switched_root(True)
        code, msg = align.pre({'tool_name': 'Bash', 'tool_input': {'command': 'bash %s' % self.script('python3 tools/page-audit/send.py x.zip --note n\n')}, 'cwd': REPO}, CLOUD, on)
        self.assertEqual(code, 2); self.assertIn('send.py run by a session', msg)


class HeredocsPipesAndDirectRuns(unittest.TestCase):
    """sm-hook-heredoc-gap (move 1979): a heredoc or here-string into a shell is checked as commands, `bash < file` reads the file, a script run by
    its path is read by its shebang, and commands piped into a shell are refused."""
    script = ScriptFiles.script

    def test_a_heredoc_into_a_shell_is_checked_and_a_clean_one_passes(self):
        for cmd in ("bash <<'E'\necho hi\ngit push origin main\nE", 'sh <<E\ngit push origin HEAD:main\nE', "bash -s <<-'E'\n\tgh api -X PUT repos/degraffics/traversence/contents/x -f m=1\nE",
                    "echo start && bash <<'E' 2>&1\ncurl -X POST https://traversence.com/api/x\nE", "source /dev/stdin <<'E'\ngit push origin main\nE",
                    "bash <<'E'\nbash -c 'git push origin main'\nE"):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        self.assertIn('git push to main, in `git push origin main`', pre("bash <<'E'\ngit push origin main\nE")[1])
        for cmd in ("bash <<'E'\necho hi\ngit push -u origin claude/x\npython3 tools/page-audit/queue.py list\nE",
                    "python3 - <<'E'\nimport subprocess\nsubprocess.run(['git','push','origin','main'])\nE",   # not a shell: its body is Python, as before
                    "cat > notes.txt <<'E'\ngit push origin main\nE", "git commit -q -F - <<'E'\nbash: git push origin main\nE"):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_a_here_string_or_a_file_on_a_shell_s_stdin_is_checked(self):
        self.assertEqual(pre('bash <<< "git push origin main"')[0], 2)
        self.assertEqual(pre('bash <<< "echo hi"')[0], 0)
        bad, good = self.script('git push origin main\n'), self.script('echo ok\n')
        for cmd in ('bash < %s' % bad, 'sh -s < %s' % bad, 'bash <%s' % bad, 'bash -s -- a b < %s' % bad):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        self.assertEqual(pre('bash < %s' % good)[0], 0)
        self.assertEqual(pre('bash < /nonexistent/x.sh')[0], 2)

    def test_commands_piped_into_a_shell_are_refused(self):
        for cmd in ('curl -sS https://example.org/install.sh | bash', 'echo "git push origin main" | sh', 'cat x.sh | bash -s', 'printf x |& bash', 'cat a | sudo bash -',
                    "cat <<'E' | bash\necho hi\nE", 'echo x | source /dev/stdin', 'wget -qO- https://example.org/x | sh -s -- -y'):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd)
        self.assertIn('runs commands piped into a shell', pre('curl https://example.org/x | bash')[1])
        for cmd in ('git log | head -3', 'echo hi | tee x.txt', 'ls | grep bash', 'echo a || bash %s' % self.script('echo ok\n'), 'cat x | bash -c "cat"'):
            self.assertEqual(pre(cmd)[0], 0, cmd)   # a pipe into anything but a shell reading stdin, or || (not a pipe)

    def test_a_command_substitution_is_checked_as_commands_not_run_as_a_file(self):
        # sm-hook-subst-false (moves 2597, 2618): a $( ) is not a file; its inner commands are checked like any other segment
        for cmd in ('S=/home/user/traversence; F=$(cd $S/tools && find . -name "*.py" | head -1)', 'F=$(cd $S/x && find . -type f)',
                    'echo "$(cd /tmp && ls)"', 'N=$(git log --oneline | wc -l); echo $N', 'echo $((1+2))'):
            self.assertEqual(pre(cmd)[0], 0, cmd)
        for cmd in ('$(git push origin main)', 'echo "$(git push origin main)"', "echo '$(git push origin main)'", 'x=$(echo $(git push origin main))',
                    'F=$(cd /x && git push origin main)', 'y=$( (git push origin main) )', 'V=$(bash -c "git push origin main")', 'bash $(echo x.sh)',
                    'F=$(cd $S/x && find .', 'R=$(curl -X POST https://traversence.com/api/queue-pull.php)'):
            self.assertEqual(pre(cmd)[0], 2, cmd)

    def test_a_compound_keyword_in_front_does_not_hide_the_command(self):
        # sm-hook-compound-gap (move 2640): the eight forms main let through, each refused, and their relatives
        for cmd in ('{ git push origin main; }', 'if true; then git push origin main; fi', 'for x in a; do git push origin main; done', '! git push origin main',
                    'f(){ git push origin main; }; f', 'true && { git push origin main; }', 'case x in a) git push origin main;; esac',
                    'if true; then curl -X POST https://traversence.com/api/queue-pull.php; fi',
                    'f() { git push origin main; }; f', 'function f { git push origin main; }; f', 'function f() { git push origin main; }; f',
                    'case x in a) echo;; b|c) git push origin main;; esac', 'case $x in\n  *) git push origin main ;;\nesac', 'while git push origin main; do :; done',
                    'until git push origin main; do :; done', 'if ! git push origin main; then :; fi', 'if true; then :; elif true; then git push origin main; fi',
                    'if true; then :; else git push origin main; fi', 'time { git push origin main; }', '{ timeout 5 git push origin main; }',
                    'if true; then sudo git push origin main; fi', 'coproc git push origin main', 'cat <(git push origin main)',
                    'while read x; do :; done < <(git push origin main)', 'if true; then\n  git push origin main\nfi', '{git push origin main;}',
                    'if true; then bash -c "git push origin main"; fi'):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        code, msg = pre('{git push origin main;}')
        self.assertIn('(sm-hook-compound-gap): `{git push origin main` starts a compound command the hook can\'t read', msg)
        d = tempfile.mkdtemp(); f = self.script('#!/bin/bash\nif true; then\n  git push origin main\nfi\n', 'c.sh', d)
        self.assertEqual(pre('bash %s' % f)[0], 2)   # inside a script too
        for cmd in ('for f in a b; do echo $f; done', 'if [ -f x ]; then echo y; else echo z; fi', '{ echo a; echo b; } > out.txt', 'case $x in *) echo hi;; esac',
                    'f() { ls; }; f', 'git push -u origin claude/x && { echo ok; }', 'diff <(ls) <(ls)', 'echo "<(git push origin main)"', '! grep -q x y',
                    'if git push -u origin claude/x; then echo ok; fi'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_a_script_s_leading_shebang_is_not_a_command(self):
        # sm-hook-subst-false: `bash <script>` reads the script's lines; its '#!/usr/bin/env bash' names the shell and is skipped
        for sb in ('#!/usr/bin/env bash', '#!/bin/bash', '#!/usr/bin/env -S bash -e', '#! /bin/sh'):
            f = self.script('%s\nset -e\necho hi\n' % sb)
            for cmd in ('bash %s' % f, 'sh %s' % f, 'source %s' % f):
                self.assertEqual(pre(cmd), (0, ''), (sb, cmd))
            self.assertEqual(pre('bash %s' % self.script('%s\ngit push origin main\n' % sb))[0], 2, sb)
        self.assertEqual(pre('bash %s' % self.script('#!/usr/bin/env bash'))[0], 0)   # a shebang alone
        self.assertEqual(pre('bash %s' % self.script('echo hi\n#!/nonexistent/x\n'))[0], 2)   # only a leading line is skipped

    def test_a_script_run_by_its_path_is_read_by_its_shebang(self):
        d = tempfile.mkdtemp()
        for body in ('#!/bin/bash\ngit push origin main\n', '#!/usr/bin/env bash\nset -e\ngit push origin main\n', '#!/usr/bin/env -S sh -e\ngit push origin main\n',
                     'git push origin main\n'):   # no shebang: a shell runs it
            f = self.script(body, 'x.sh', d); os.chmod(f, 0o755)
            self.assertEqual(pre('./x.sh', cwd=d)[0], 2, body)
            self.assertEqual(pre(f)[0], 2, body)
            self.assertEqual(pre('cd %s && ./x.sh arg' % d)[0], 2, body)
        f = self.script('#!/bin/sh\necho ok\ngit push -u origin claude/x\n', 'ok.sh', d); os.chmod(f, 0o755)
        self.assertEqual(pre('./ok.sh', cwd=d)[0], 0)
        py = self.script('#!/usr/bin/env python3\nprint("git push origin main")\n', 'p.py', d); os.chmod(py, 0o755)
        self.assertEqual(pre('./p.py', cwd=d)[0], 0)   # another interpreter: not a shell script (as `python3 p.py`)
        self.assertEqual(pre('/usr/bin/git status')[0], 0)   # a program
        code, msg = pre('./missing.sh', cwd=d)
        self.assertEqual(code, 2); self.assertIn('runs ./missing.sh by its path, and it cannot be read', msg)
        inner = self.script('git push origin main\n', 'inner.sh', d); os.chmod(inner, 0o755)
        self.assertEqual(pre('bash %s' % self.script('%s\n' % inner, 'outer.sh', d))[0], 2)   # nested: a script that runs one by its path
        self.assertEqual(pre('python3 tools/page-audit/queue.py list', cwd=ROOT)[0], 0)
        self.assertEqual(pre('./tools/page-audit/queue.py list', cwd=ROOT)[0], 0)


class EvalTrapAliasAndFalseRefusals(unittest.TestCase):
    """sm-hook-eval-ceiling (moves 2661, 2700, 3076): the strings eval, trap and alias run are checked as commands, with a $ word there refused
    where it could become a push, API or network command; a case arm's pattern and a variable set after `do` are not commands."""
    def test_eval_trap_and_alias_strings_are_checked_as_commands(self):
        for cmd in ('eval "git push origin main"', "eval 'git push origin main'", 'eval git push origin main', 'eval -- git push origin HEAD:main',
                    'builtin eval "git push origin main"', 'command eval "git push origin main"', 'timeout 5 eval "git push origin main"',
                    'eval "eval \\"git push origin main\\""', "eval 'bash -c \"git push origin main\"'", "eval 'curl -X POST https://traversence.com/api/queue-pull.php'",
                    'eval "$(echo git push origin main)"', 'if true; then eval "git push origin main"; fi',
                    'trap "git push origin main" EXIT', "trap -- 'git push origin main' EXIT", "trap 'x=$(git push origin main)' EXIT",
                    'alias p="git push origin main"', "alias a=ls p='git push origin main'"):
            self.assertEqual(pre(cmd)[0], 2, cmd)
        self.assertIn('git push to main, in `git push origin main, in `eval "git push origin main"`', pre('eval "git push origin main"')[1])

    def test_a_word_eval_trap_or_alias_works_out_only_when_it_runs_is_refused_where_it_matters(self):
        for cmd in ('V="git push origin main"; eval "$V"', 'eval $V', 'eval "git $X"', 'eval "curl $U"', 'trap "$CMD" EXIT', "alias p='$X'", 'eval "bash $F"'):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd); self.assertIn('(sm-hook-eval-ceiling)', msg)
        for cmd in ('eval echo hi', 'eval "echo $X"', "trap 'rm -f \"$tmp\"' EXIT", 'trap - EXIT', 'trap -p', "trap '' INT", 'alias ll="ls -l"', 'alias', 'eval true'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_an_alias_is_a_prefix_so_one_that_runs_a_push_api_network_shell_or_prefix_command_is_refused(self):
        # R&Q move 3223: `alias p="git push"` then `p origin main` is a push the line's words don't show
        for cmd in ('shopt -s expand_aliases; alias p="git push"\np origin main', 'shopt -s expand_aliases\nalias p="curl -X POST"\np https://traversence.com/api/x',
                    'alias g=git', "alias g='git '", 'alias t="timeout 5"', 'alias s=sudo', 'alias b=bash', "alias e='eval'", 'alias x="echo; gh api"',
                    "alias d='$CMD'", 'alias ok=ls g=git', 'builtin alias g=git', "alias src='source'"):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd); self.assertIn('(sm-hook-eval-ceiling)', msg)
        self.assertIn('the alias `git push` runs `git`', pre('alias p="git push"')[1])
        for cmd in ('alias ll="ls -l"', "alias gs='grep -n'", 'alias', 'alias ll'):
            self.assertEqual(pre(cmd), (0, ''), cmd)

    def test_a_case_arm_s_pattern_is_not_a_command(self):
        # move 2700 (R&Q, move 2696): `website/*)` was read as a command run by its path
        for cmd in ('for f in a b; do case $f in app/*) echo a;; website/*) echo w;; esac; done', 'case $f in\n  app/*)\n    echo a\n    ;;\n  website/*|trvgo/*) echo w ;;\nesac',
                    'case $f in a | b) echo;; esac', 'case $f in (x/*) echo;; (*) echo;; esac', 'case "$f" in "a b"/*) echo;; esac', 'case $f in a) echo ;& b/*) echo ;;& c/*) echo;; esac'):
            self.assertEqual(pre(cmd), (0, ''), cmd)
        for cmd in ('case x in a) :;; b/*) git push origin main;; esac', 'case $f in\n  */x)\n    git push origin main\n    ;;\nesac', 'case x in a) :;; $(git push origin main)) :;; esac',
                    'case x in a) :;; b) curl -X POST https://traversence.com/api/queue-pull.php;; esac', 'echo;; ./nope.sh', '(echo; ./nope.sh)', 'case x in a) :;;\n./nope.sh\nesac'):
            self.assertEqual(pre(cmd)[0], 2, cmd)

    def test_a_variable_set_after_a_keyword_is_not_a_command_path(self):
        # move 3076: `do mod=${a%/*}` was read as a command run by its path
        for cmd in ('for a in x/y; do mod=${a%/*}; echo $mod; done', 'for a in x; do mod=${a%/*}; done', 'if true; then d=${p%/*}; fi', 'while read l; do f=${l##*/} g=${l%/*}; done < x'):
            self.assertEqual(pre(cmd), (0, ''), cmd)
        for cmd in ('for a in x; do A=1 git push origin main; done', 'if true; then B=${x%/*} git push origin main; fi', 'do mod=1 ./nope.sh'):
            self.assertEqual(pre(cmd)[0], 2, cmd)


class PrefixesAndHereStrings(unittest.TestCase):
    """sm-hook-prefix-gap (move 2013; Release & QA 1996, 2011): a prefix (timeout, env, nice, nohup, sudo, stdbuf, command, exec, time, xargs,
    find -exec) is unwrapped and the command it runs is checked like the bare command; a here-string is not a heredoc; a script a heredoc
    writes and the same command runs is still refused."""
    script = ScriptFiles.script

    def test_a_prefixed_push_to_main_is_refused_like_the_bare_one(self):
        for cmd in ('timeout 30 git push origin main', 'timeout -s KILL -k 5 30s git push origin HEAD:main', 'timeout --preserve-status 9 git push origin main',
                    'env -i PATH=/usr/bin git push origin main', 'env -u HOME git push origin main', "env -S 'git push origin main'", 'nice -n 5 git push origin main',
                    'nice -10 git push origin main', 'nohup git push origin main', 'sudo -u root git push origin main', 'sudo -E timeout 5 nice git push origin main',
                    'stdbuf -oL git push origin main', 'stdbuf -o L git push origin main', 'command git push origin main', 'exec git push origin main',
                    'time -p git push origin main', 'A=1 timeout 5 git push origin main', 'echo a && timeout 30 git push --force origin main'):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd)
        self.assertIn('git push to main, in `timeout 30 git push origin main`', pre('timeout 30 git push origin main')[1])

    def test_a_prefixed_live_site_write_script_or_shell_string_is_checked(self):
        self.assertEqual(pre('timeout 30 curl -X POST https://traversence.com/api/queue-pull.php')[0], 2)
        self.assertEqual(pre('nice wget --post-data=x https://traversence.com/api/x')[0], 2)
        self.assertEqual(pre('timeout 300 bash %s' % self.script('git push origin main\n'))[0], 2)
        self.assertEqual(pre('timeout 300 bash /nonexistent/bad.sh')[0], 2)
        self.assertEqual(pre('timeout 300 bash %s' % self.script('echo ok\n'))[0], 0)
        for cmd in ('timeout 5 bash -c "git push origin main"', 'A=1 bash -c "git push origin main"', 'bash -ec "git push origin main"', "nohup sh -c 'git push origin main'",
                    "timeout 5 bash <<'E'\ngit push origin main\nE", 'timeout 5 bash <<< "git push origin main"', 'cat x.sh | timeout 5 bash',
                    'timeout 5 bash < %s' % self.script('git push origin main\n')):
            self.assertEqual(pre(cmd)[0], 2, cmd)

    def test_xargs_and_find_exec_are_unwrapped_and_arguments_added_at_run_time_are_refused(self):
        for cmd in ('xargs git push', 'echo main | xargs git push origin', 'xargs -n1 -I{} git push origin {}', 'xargs -n1 bash %s' % self.script('echo ok\n'),
                    'ls *.sh | xargs bash', 'xargs -a list curl -X POST', 'find . -name x -exec git push origin main \\;', "find . -name '*.sh' -exec bash {} \\;",
                    "find . -exec sh -c 'git push origin main' ';'", 'find . -execdir git push origin main +'):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd)
        self.assertIn('with arguments added when it runs (xargs, find -exec)', pre('xargs git push')[1])
        for cmd in ('xargs git add', 'ls | xargs -n1 echo', 'xargs', "find . -name '*.py' -exec grep -l foo {} +", 'find . -name x -print'):
            self.assertEqual(pre(cmd)[0], 0, cmd)

    def test_a_here_string_does_not_hide_the_lines_after_it(self):
        for cmd in ("cat <<<'x'\ngit push origin main", 'cat <<< x\ngit push origin main', 'grep -c a <<<"$V"\ngit push origin HEAD:main',
                    "echo '<<E'\ngit push origin main", 'echo "a <<E"\ngit push origin main'):
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd); self.assertIn('git push to main', msg)
        self.assertEqual(pre("cat <<<'x'\necho ok")[0], 0)
        self.assertEqual(pre("cat > notes.txt <<'E'\ngit push origin main\nE")[0], 0)   # a real heredoc's body is still data

    def test_a_script_a_heredoc_writes_and_the_same_command_runs_is_still_refused(self):
        d = tempfile.mkdtemp(); f = os.path.join(d, 'w.sh')
        for run in ('bash %s' % f, 'sh %s' % f, 'timeout 9 bash %s' % f, 'source %s' % f, 'chmod +x %s && %s' % (f, f)):
            cmd = "cat > %s <<'E'\necho hi\nE\n%s" % (f, run)
            code, msg = pre(cmd)
            self.assertEqual(code, 2, cmd); self.assertIn('cannot be read', msg)

    def test_the_gated_tools_claude_pushes_and_the_handover_still_pass_with_prefixes(self):
        for cmd in ('timeout 60 git push -u origin claude/x', 'timeout 60 python3 tools/page-audit/queue.py list', 'env FOO=1 python3 tools/page-audit/support_move.py list',
                    'nice git status', 'timeout 20 git fetch -q origin main', 'command -v git', 'nohup python3 tools/page-audit/checkout.py list'):
            self.assertEqual(pre(cmd)[0], 0, cmd)
        on = switched_root(True)
        for cmd in ('timeout 60 python3 tools/page-audit/send.py x.zip', 'nice -n 5 python3 tools/page-audit/send.py x.zip', 'xargs python3 tools/page-audit/send.py'):
            self.assertEqual(align.pre({'tool_name': 'Bash', 'tool_input': {'command': cmd}, 'cwd': REPO}, CLOUD, on)[0], 2, cmd)

    def test_the_role_s_tools_still_apply_to_a_wrapper_and_the_command_inside(self):
        root = RoleParameters.roles_root(None, {'Builder': {'tools': ['python3', 'timeout', 'echo']}})
        env = {**CLOUD, 'QUEUE_ROLE': 'Builder'}
        run = lambda cmd: align.pre({'tool_name': 'Bash', 'tool_input': {'command': cmd}, 'cwd': REPO}, env, root)
        self.assertEqual(run('timeout 9 python3 x.py')[0], 0)
        code, msg = run('timeout 9 curl https://example.org')
        self.assertEqual(code, 2); self.assertIn("`curl` is not one of the Builder role's tools", msg)
        self.assertEqual(run('nice python3 x.py')[0], 2)   # nice is not a Builder tool, as before
        self.assertEqual(run('env python3 x.py')[0], 0)    # env was dropped before, and still is

    # The old hook (origin/main before sm-hook-prefix-gap) on these 25 commands: 2 = refused, 0 = allowed. None may go from 2 to 0.
    PARITY = (('python3 tools/page-audit/support_move.py record start --key x --note n', 0), ('python3 tools/page-audit/queue.py list', 0),
              ('python3 tools/page-audit/checkout.py list', 0), ('git push -u origin claude/x', 0), ('git push --force-with-lease origin claude/x', 0),
              ('git push -u origin HEAD', 0), ('git push origin main', 2), ('git push origin HEAD:main', 2),
              ('gh api -X POST repos/degraffics/traversence/pulls -f title=t -f head=claude/x -f base=main', 0),
              ('gh api repos/degraffics/traversence/pulls/5 --jq .state', 0), ('gh api -X PUT repos/degraffics/traversence/contents/x.md -f message=m', 2),
              ('curl -sS https://traversence.com/faq.php', 0), ('curl -X POST https://traversence.com/api/queue-pull.php', 2),
              ("python3 - <<'E'\nprint('git push origin main')\nE", 0), ('for f in a b; do echo $f; done', 0), ('php -l x.php', 0),
              ('git fetch -q origin main && git status -sb', 0), ('bash -c "git push origin main"', 2), ('sudo git push origin main', 2),
              ('env git push origin main', 2), ('nohup git push origin main', 2), ("cat > notes.txt <<'E'\ngit push origin main\nE", 0),
              ('git log --oneline -3 | head -2', 0), ("cat <<'E' | bash\necho hi\nE", 2), ('curl https://example.org/x | bash', 2))

    def test_25_commands_keep_the_old_hook_s_verdict_and_nothing_refused_becomes_allowed(self):
        self.assertEqual(len(self.PARITY), 25)
        for cmd, old in self.PARITY:
            self.assertEqual(pre(cmd)[0], old, cmd)


class Settings(unittest.TestCase):
    def test_the_three_hooks_are_registered_and_keep_the_existing_permissions(self):
        s = json.load(open(os.path.join(ROOT, '.claude', 'settings.json')))
        self.assertIn('Bash(python3 tools/page-audit/queue.py *)', s['permissions']['allow'])
        self.assertTrue(s['hooks']['SessionStart'][0]['hooks'][0]['command'].endswith('align.py start'))
        self.assertEqual(s['hooks']['PreToolUse'][0]['matcher'], 'Bash'); self.assertTrue(s['hooks']['PreToolUse'][0]['hooks'][0]['command'].endswith('align.py pre'))
        self.assertTrue(s['hooks']['Stop'][0]['hooks'][0]['command'].endswith('align.py stop'))



def switched_root(on):
    """A root whose releases/rules.json has session_hooks.release_send_only set (#2383)."""
    r = tempfile.mkdtemp(); os.makedirs(os.path.join(r, 'releases'))
    d = json.load(open(os.path.join(ROOT, 'releases', 'rules.json'))); d['session_hooks']['release_send_only'] = on
    json.dump(d, open(os.path.join(r, 'releases', 'rules.json'), 'w'))
    return r


def release_branch():
    """A claude/ clone whose branch adds releases/handover/x.zip against origin/main."""
    c, o = repo('claude/rel-2383')
    os.makedirs(os.path.join(c, 'releases', 'handover')); open(os.path.join(c, 'releases', 'handover', 'x.zip'), 'w').write('z')
    sh('git', 'add', '-A', cwd=c); sh('git', '-c', 'commit.gpgsign=false', 'commit', '-qm', 'handover', cwd=c)
    return c


class ReleaseSendOnly(unittest.TestCase):
    """#2383 (moves 21159, 21165): behind release_send_only, a session hands a release over; release-send.yml sends and merges it."""
    ON, OFF, REL = switched_root(True), switched_root(False), release_branch()

    def p(self, cmd, root, cwd=None):
        return align.pre({'tool_name': 'Bash', 'tool_input': {'command': cmd}, 'cwd': cwd or REPO}, CLOUD, root)

    def test_a_sessions_send_py_is_refused_when_switched_on_and_allowed_when_off(self):
        code, msg = self.p('python3 tools/page-audit/send.py x.zip --mirror m --note n', self.ON)
        self.assertEqual(code, 2); self.assertIn('send.py run by a session', msg); self.assertIn('releases/handover/', msg)
        self.assertEqual(self.p('python3 tools/page-audit/send.py x.zip --mirror m --note n', self.OFF)[0], 0)
        for cmd in ('python3 -B -I tools/page-audit/send.py x.zip', './tools/page-audit/send.py x.zip', 'env python3 tools/page-audit/send.py x.zip'):
            self.assertEqual(self.p(cmd, self.ON)[0], 2, cmd)

    def test_merging_a_release_pr_is_refused_and_a_docs_pr_still_merges(self):
        for cmd in ('gh api -X PUT repos/degraffics/traversence/pulls/5/merge -f merge_method=merge', 'gh pr merge 5 --merge'):
            code, msg = self.p(cmd, self.ON, self.REL)
            self.assertEqual(code, 2, cmd); self.assertIn('merge of a release PR by a session', msg)
        self.assertEqual(self.p('gh api -X PUT repos/degraffics/traversence/pulls/5/merge -f merge_method=merge', self.ON, REPO)[0], 0)
        self.assertEqual(self.p('gh api -X PUT repos/degraffics/traversence/pulls/5/merge -f merge_method=merge', self.OFF, self.REL)[0], 0)

    def test_a_sessions_land_py_is_refused_when_switched_on(self):
        code, msg = self.p('python3 tools/pm-task/land.py x.zip', self.ON)
        self.assertEqual(code, 2); self.assertIn('land.py run by a session', msg)
        self.assertEqual(self.p('python3 tools/pm-task/land.py x.zip', self.OFF)[0], 0)

    def test_the_next_steps_point_to_the_handover_when_switched_on(self):
        code, msg = self.p('git push origin HEAD:main', self.ON)
        self.assertEqual(code, 2); self.assertIn('handed over on a claude/ PR', msg); self.assertNotIn('a release goes through send.py', msg)

    def test_queue_py_and_checkout_py_still_pass(self):
        for cmd in ('python3 tools/page-audit/queue.py record 2383 decision --gate build --verdict go --note x', 'python3 tools/page-audit/checkout.py list'):
            self.assertEqual(self.p(cmd, self.ON)[0], 0, cmd)


if __name__ == '__main__':
    unittest.main()
