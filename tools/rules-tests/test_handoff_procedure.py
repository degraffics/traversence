"""HANDOFF-NO-PROCEDURE (ticket #2276, move 20500): a hand-off carries state and pointers, never procedures.
A changed handoffs/senior-ceo-*.md with steps to run is refused (file:line, what to do, Next) unless the line points to the catalogue or a playbook."""
import os, sys, tempfile, unittest
ROOT = os.path.normpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))
import rules_check as rc  # noqa: E402
import rules_drift as rd  # noqa: E402

STATE = """# Senior CEO hand-off, 2026-12-19

## State
- #801 r5f live, byte-checked; #802 live; #803 live.
- Open, in order: r5d (builder session_01X), r5e (SupportIntake::failure).
- Verify: the catalogue's fixed procedure (releases/support-queue-actions.json 'verify') reads each Done-when page; run 50374014344 is the last.
- Re-run the verifier by hand: no. See claude-docs/support-queue-playbooks.md.
"""
PROCEDURE = STATE + """
## How to run it
1. Re-run an independent verifier on #2263 if no result is recorded.
2. Run `gh api -X POST repos/degraffics/traversence/actions/workflows/live-read.yml/dispatches -f ref=main`, then read the job log.
- Start a session and ask it to verify the release.
"""


class HandoffProcedure(unittest.TestCase):
    def test_state_and_pointers_pass(self):
        self.assertEqual(rc.handoff_problems('handoffs/senior-ceo-2026-12-19.md', STATE), [])

    def test_steps_to_run_are_refused_with_file_line_and_next(self):
        r = rc.handoff_problems('handoffs/senior-ceo-2026-12-19.md', PROCEDURE)
        self.assertEqual([x.split(' carries')[0] for x in r], ['handoffs/senior-ceo-2026-12-19.md:%d' % n for n in (10, 11, 12)])
        self.assertIn('Re-run an independent verifier', r[0]); self.assertIn('state and pointers only', r[0])
        self.assertIn('Next: rework in Planning, owner the hand-off\'s author, before its PR merges', r[0])

    def test_a_pointer_to_the_catalogue_or_a_playbook_on_the_line_passes(self):
        t = '- Re-run the verifier only through releases/support-queue-actions.json, never by hand.\n- Start a session per the playbook for Issue.\n'
        self.assertEqual(rc.handoff_problems('handoffs/senior-ceo-x.md', t), [])

    def test_code_fences_and_headings_are_not_read(self):
        self.assertEqual(rc.handoff_problems('handoffs/senior-ceo-x.md', '# Run it\n```\n- Run the thing\n```\n'), [])

    def test_the_pr_check_reads_only_the_changed_handoff(self):
        root = tempfile.mkdtemp(); os.makedirs(os.path.join(root, 'handoffs'))
        for f in ('releases', 'tools'):
            os.symlink(os.path.join(ROOT, f), os.path.join(root, f))
        for f in ('CLAUDE.md', 'master-aos.md'):
            os.symlink(os.path.join(ROOT, f), os.path.join(root, f))
        for d in ('decisions', 'site-audit'):
            os.symlink(os.path.join(ROOT, d), os.path.join(root, d))
        open(os.path.join(root, 'handoffs', 'senior-ceo-2026-12-18c.md'), 'w').write(open(os.path.join(ROOT, 'handoffs', 'senior-ceo-2026-12-18c.md')).read())   # a rule's source
        open(os.path.join(root, 'handoffs', 'senior-ceo-bad.md'), 'w').write(PROCEDURE)
        open(os.path.join(root, 'handoffs', 'senior-ceo-ok.md'), 'w').write(STATE)
        errs = rd.drift_errors(['handoffs/senior-ceo-bad.md', 'handoffs/senior-ceo-ok.md'], root)
        self.assertEqual(len([e for e in errs if 'carries a procedure' in e]), 3)
        self.assertEqual(rd.drift_errors([], root), [])   # an earlier hand-off nobody changed is never refused retroactively
        self.assertEqual([e for e in rd.drift_errors(['handoffs/senior-ceo-ok.md'], root) if 'procedure' in e], [])


if __name__ == '__main__':
    unittest.main()
