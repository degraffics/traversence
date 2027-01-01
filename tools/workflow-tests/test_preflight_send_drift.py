#!/usr/bin/env python3
"""tools/workflow-tests/test_preflight_send_drift.py — sm-preflight-send-drift (support move 2962, its cause move 2972): #516 r3 (PR #3138)
passed `release_send.py preflight`, then release-send's send.py refused it ("failure-no-ticket: app/lib/SupportIntake.php, line 192").
  (a) preflight read the --mirror working tree as live, so a builder who edits inside its mirror tested against its own edits;
  (b) the failure-no-ticket check matched only SupportIntake::receive('system', so self::receive inside SupportIntake opened no ticket.
Each test here fails on the code before the fix and passes after.
  python3 tools/workflow-tests/test_preflight_send_drift.py   (exit 0: no check failed)
"""
import ast, os, subprocess, sys, tempfile, unittest

DOCS = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
HERE = os.path.join(DOCS, 'tools', 'page-audit')
sys.path.insert(0, HERE)
sys.path.insert(0, os.path.join(DOCS, 'tools', 'pm-task'))
import rules_check as rc  # noqa: E402

SI = 'app/lib/SupportIntake.php'
LIVE_SI = """<?php
final class SupportIntake {
    public static function receive(string $source, array $f, PDO $pdo): int { return 1; }
    public static function sweep(PDO $pdo): void {
        $n = 1;
    }
}
"""
# r3's shape: a new failure path inside SupportIntake that logs and opens its ticket through its own door
def with_failure(door):
    return LIVE_SI.replace("        $n = 1;\n", "        $n = 1;\n        try {\n            $n = 2;\n        } catch (Throwable $e) {\n"
                           "            error_log('intake sweep failed: ' . $e->getMessage());\n"
                           "            " + door + "('system', ['id' => 'sweep', 'what' => 'Intake sweep failed'], $pdo);\n        }\n")


LOG_ONLY = LIVE_SI.replace("        $n = 1;\n", "        $n = 1;\n        try {\n            $n = 2;\n        } catch (Throwable $e) {\n"
                           "            error_log('intake sweep failed: ' . $e->getMessage());\n        }\n")


def git(d, *a):
    subprocess.run(['git', '-C', d, '-c', 'user.email=t@t', '-c', 'user.name=t'] + list(a), check=True, capture_output=True)


def mirror(si=LIVE_SI, extra=None):
    """A mirror checkout whose HEAD holds SupportIntake.php = si."""
    d = tempfile.mkdtemp(prefix='drift-mirror-')
    git(d, 'init', '-q')
    os.makedirs(os.path.join(d, 'sync-app', 'lib'))
    with open(os.path.join(d, 'sync-app', 'lib', 'SupportIntake.php'), 'w') as f:
        f.write(si)
    for rel, text in (extra or {}).items():
        os.makedirs(os.path.dirname(os.path.join(d, rel)), exist_ok=True)
        with open(os.path.join(d, rel), 'w') as f:
            f.write(text)
    git(d, 'add', '-A')
    git(d, 'commit', '-qm', 'live')
    return d


def edit(d, rel, text):
    with open(os.path.join(d, rel), 'w') as f:
        f.write(text)


class SelfReceive(unittest.TestCase):
    """(b): inside SupportIntake its own door is self::/static::receive('system', …: a ticket event."""

    def test_self_and_static_receive_open_a_ticket_inside_supportintake(self):
        for door in ('self::receive', 'static::receive', 'SupportIntake::receive'):
            self.assertEqual(rc.failure_problems({SI: with_failure(door)}), [], door)

    def test_self_failure_opens_a_ticket_inside_supportintake(self):
        src = with_failure('self::receive').replace("self::receive('system', ['id' => 'sweep', 'what' => 'Intake sweep failed'], $pdo)",
                                                     "self::failure($pdo, 'Intake sweep failed', 'rerun the sweep')")
        self.assertEqual(rc.failure_problems({SI: src}), [])

    def test_a_log_only_path_in_supportintake_is_still_refused(self):
        r = rc.failure_problems({SI: LOG_ONLY})
        self.assertEqual(len(r), 1)
        self.assertIn(SI + ':', r[0])

    def test_self_receive_in_another_class_is_no_ticket(self):
        other = with_failure('self::receive').replace('class SupportIntake', 'class OtherThing')
        self.assertEqual(len(rc.failure_problems({'app/lib/OtherThing.php': other})), 1)


class DirtyMirror(unittest.TestCase):
    """(a): the mirror's working tree is a builder's workspace; live is its HEAD."""

    def test_a_builders_edit_in_the_mirror_is_not_read_as_live(self):
        m = mirror()
        edit(m, 'sync-app/lib/SupportIntake.php', LOG_ONLY)   # the builder's own edit, the same as the zip's
        r = rc.failure_problems({SI: LOG_ONLY}, m)   # before: the working tree held the call, so it was "live" and passed
        self.assertEqual(len(r), 1, 'the zip\'s new log-only path must be refused, as release-send\'s clean mirror refuses it')
        clean = mirror()
        self.assertEqual(len(rc.failure_problems({SI: LOG_ONLY}, clean)), len(r), 'dirty and clean mirrors give the same verdict')

    def test_live_code_at_head_is_still_not_refused(self):
        m = mirror(LOG_ONLY)
        edit(m, 'sync-app/lib/SupportIntake.php', LIVE_SI)   # a working-tree change never makes live code new
        self.assertEqual(rc.failure_problems({SI: LOG_ONLY}, m), [])

    def test_mirror_view_reads_head_and_leaves_the_working_tree(self):
        import mirror_view as mv
        m = mirror()
        edit(m, 'sync-app/lib/SupportIntake.php', LOG_ONLY)
        edit(m, 'sync-app/lib/New.php', '<?php // untracked\n')
        self.assertEqual(mv.read(m, 'sync-app/lib/SupportIntake.php'), LIVE_SI)
        self.assertIsNone(mv.read(m, 'sync-app/lib/New.php'))
        self.assertEqual(sorted(mv.dirty(m)), ['sync-app/lib/New.php', 'sync-app/lib/SupportIntake.php'])
        with mv.committed(m) as v:
            self.assertNotEqual(os.path.realpath(v), os.path.realpath(m))
            with open(os.path.join(v, 'sync-app', 'lib', 'SupportIntake.php')) as f:
                self.assertEqual(f.read(), LIVE_SI)
            self.assertFalse(os.path.exists(os.path.join(v, 'sync-app', 'lib', 'New.php')))
        self.assertFalse(os.path.exists(v), 'the worktree is removed')
        with open(os.path.join(m, 'sync-app', 'lib', 'SupportIntake.php')) as f:
            self.assertEqual(f.read(), LOG_ONLY, 'the builder\'s edit is kept')
        clean = mirror()
        with mv.committed(clean) as v:
            self.assertEqual(v, clean, 'a clean mirror (release-send\'s fresh checkout) is read in place')

    def test_a_folder_that_is_not_a_checkout_is_read_from_disk(self):
        import mirror_view as mv
        d = tempfile.mkdtemp()
        os.makedirs(os.path.join(d, 'sync-app', 'lib'))
        edit(d, 'sync-app/lib/SupportIntake.php', LIVE_SI)
        self.assertEqual(mv.read(d, 'sync-app/lib/SupportIntake.php'), LIVE_SI)
        with mv.committed(d) as v:
            self.assertEqual(v, d)

    def test_territories_and_refusal_facts_read_head(self):
        import release_send as rs, refusal_reasons as rr
        src = "<?php\nfinal class TeamRunner {\n    const TERRITORIES = [];\n}\n"
        m = mirror(extra={'sync-app/lib/TeamRunner.php': src})
        edit(m, 'sync-app/lib/TeamRunner.php', '<?php // the builder\'s edit\n')
        edit(m, 'sync-app/lib/SupportIntake.php', LOG_ONLY)
        self.assertEqual(rs.territories(m), rs.parse_territories(src))
        self.assertEqual(rr.Facts('', m, DOCS).live(SI), LIVE_SI)

    def test_send_runs_main_on_the_mirror_at_head(self):
        import send
        m = mirror()
        edit(m, 'sync-app/lib/SupportIntake.php', LOG_ONLY)
        seen = {}

        def fake_main(a):
            with open(os.path.join(a.mirror, 'sync-app', 'lib', 'SupportIntake.php')) as f:
                seen['text'] = f.read()
            seen['live'] = a.live_mirror
        real, send.main = send.main, fake_main
        try:
            a = type('A', (), {})()
            a.mirror = m
            send.run(a)
        finally:
            send.main = real
        self.assertEqual(seen['text'], LIVE_SI)
        self.assertEqual(seen['live'], m)
        self.assertEqual(a.mirror, m)


class OneDoor(unittest.TestCase):
    """Preflight (send.py --check) and release-send's send (send.py) reach the same door, through run(), on the mirror at HEAD."""

    def _fn(self, tree, name):
        return next(f for f in tree.body if isinstance(f, ast.FunctionDef) and f.name == name)

    def test_cli_sends_both_paths_through_run_and_main_through_door_problems(self):
        with open(os.path.join(HERE, 'send.py')) as f:
            tree = ast.parse(f.read())
        calls = [ast.unparse(n.func) for n in ast.walk(self._fn(tree, 'cli')) if isinstance(n, ast.Call)]
        self.assertEqual(calls.count('run'), 2)
        self.assertNotIn('main', calls)
        main_calls = [ast.unparse(n.func) for n in ast.walk(self._fn(tree, 'main')) if isinstance(n, ast.Call)]
        self.assertIn('door_problems', main_calls)
        for direct in ('failure_problems', 'map_problems', 'package_gate.problems'):
            self.assertNotIn(direct, main_calls, direct + ' is reached only through door_problems')
        door = [ast.unparse(n.func) for n in ast.walk(self._fn(tree, 'door_problems')) if isinstance(n, ast.Call)]
        for c in ('failure_problems', 'map_problems', 'package_gate.problems'):
            self.assertIn(c, door)

    def test_preflight_and_the_send_job_both_run_send_py(self):
        with open(os.path.join(HERE, 'release_send.py')) as f:
            tree = ast.parse(f.read())
        for fn in ('send_check', '_send'):
            src = ast.unparse(self._fn(tree, fn))
            self.assertIn("'send.py'", src, fn)


if __name__ == '__main__':
    unittest.main(argv=sys.argv[:1])
