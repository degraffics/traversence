# The Team page's words on publishing (ruling 1)

Ticket: "The Team page's words on publishing: live once its checks pass, not 'in the batch the Founder approves' (Jason's ruling 1)".
From the batch's draft `research/ai-results/w4-agents-and-queue/team-page-words.md`, verified against the live copies.

- `app/admin/team-console.php`: Tier 1, Tier 2 and "Always the Founder's" (three sentences).
- `app/admin/control-console.php`: `tv_cb_wq_batch()`'s head, its empty words, Approve the batch's title and note.
- `app/ui/faq.md`: the first sentence of two entries.
- Test: `php tools/team-tests/ruling1-words.php <dir>` (all pass).
