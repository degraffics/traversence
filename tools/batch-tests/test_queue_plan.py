#!/usr/bin/env python3
"""queue.py's plan move (CEO queue move 1190, 2026-12-09): a ticket's scope (in_scope: the site files it touches) and build brief
(build_brief), what DraftCheck needs to draft it. The site's side (GaugeTasks::fromGit → DraftCheck::setPlan) is proved by
tools/batch-tests/planstep_test.php.
Run: python3 tools/batch-tests/test_queue_plan.py
"""
import json, os, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
PA = os.path.normpath(os.path.join(HERE, '..', 'page-audit'))
T = tempfile.mkdtemp()
os.makedirs(os.path.join(T, 'site-audit', 'results'))
os.makedirs(os.path.join(T, 'releases'))
with open(os.path.join(T, 'site-audit', 'results', 'build-requests.json'), 'w') as f:
    json.dump({'requests': [{'id': 372, 'what': 'Staging collation', 'stage': 'building', 'ticket': 'work'}]}, f)
with open(os.path.join(T, 'releases', 'queue-moves.json'), 'w') as f:
    json.dump({'moves': []}, f)
os.environ['TICKET_DOCS'] = T
sys.path.insert(0, PA)
import queue as q  # noqa: E402  (tools/page-audit/queue.py: first on the path)
import ticket  # noqa: E402
ticket.DOCS = T

SENT = []
q.commit = lambda apply, msg, local: (SENT.append(apply({'moves': []})), SENT[-1])[1]
AS = ['--as', 'PM task call (372-261209203000)', '--local']


def run(*argv):
    SENT.clear()
    q.main(list(argv) + AS)
    return {k: v for k, v in SENT[-1].items() if k not in ('n', 'at')}


class PlanMoves(unittest.TestCase):
    def test_scope_and_brief(self):
        m = run('plan', '372', '--scope', 'app/lib/StagingGate.php, app/lib/DataMove.php', '--brief', 'Compare collations.')
        self.assertEqual(m, {'session': 'PM task call (372-261209203000)', 'id': 372,
                             'scope': 'app/lib/StagingGate.php, app/lib/DataMove.php', 'build_brief': 'Compare collations.'})

    def test_scope_alone_and_brief_alone(self):
        self.assertNotIn('build_brief', run('plan', '372', '--scope', 'website/admin/x.php'))
        self.assertNotIn('scope', run('plan', '372', '--brief', 'Only the brief.'))

    def test_refusals(self):
        for argv in (['plan', '372'], ['plan', '372', '--scope', 'workers/x.py'], ['plan', '372', '--brief', '  '], ['plan', '999', '--scope', 'app/lib/A.php']):
            with self.assertRaises(SystemExit, msg=argv):
                run(*argv)

    def test_tools_only_scope(self):
        # #1136 (decisions/0182 §2.1–2.2, note of 2026-12-11): a fix to the repository's own tooling names its tools/ or .github/ files
        m = run('plan', '372', '--scope', 'tools/pm-task/land.py, .github/workflows/pm-task.yml')
        self.assertEqual(m['scope'], 'tools/pm-task/land.py, .github/workflows/pm-task.yml')


if __name__ == '__main__':
    unittest.main()
