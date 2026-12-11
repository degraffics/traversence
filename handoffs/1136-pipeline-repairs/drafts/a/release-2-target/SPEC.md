# Release 2 (visible UI, not built): the Work queue's target is set by its owner and shown, not asked of the Founder

Not built here (time; and no decision names who sets it: see the open point). Specified from the live code (mirror 00c5b9b).

Where it is asked today:
- `app/admin/control-console.php:2040-2043` (Work queue header): "Target: not set · proposed: nothing late" + button `data-cbg="target"` "Approve the target".
- `app/admin/control-console.php:994-999, 1015-1018` (every runtime gauge's setup card: "Approve the target", state "needs you"); comments at :979 and :1040 ("Approve the target is his").
- `app/lib/ControlGauges.php:371-376` (`QUEUE['target_proposed'] = 'nothing late'`; "its target is Jason's approval"), `:443-448` (an approval row sets the target).
- `app/lib/GaugeTasks.php:398-413` `approve(…, 'target', …)`: "Jason's decision", any staff `$who`; row kind `target` in control_gauge_tasks.

Behaviour to build (once its owner is decided):
1. `ControlGauges::queueGauge()`: when no `rt:o-queue` target row exists, record one by the owner role (`GaugeTasks::approve('rt:o-queue', 'target', <value>, 'Work queue', 'system · <owner role>', 0)`), logged "set by <role> under the Founder's ruling of 2026-12-11 (queue move 7899)"; Undo = the row's existing undo (undone_at).
2. `control-console.php:2040-2043`: always the `<p class="wq-tg">Target: <b>…</b> (set by <role>)</p>` branch; drop the button there only (other runtime gauges unchanged unless the decision covers them).
3. Value: either `QUEUE['target_proposed']` ("nothing late") or 0181 §2's note (6) numbers ("open at or under 60 by Dec 6, 0 late P1 by Dec 9"): the decision must say which.
4. Tests: `tools/pipeline-repairs-tests/target.php` (MariaDB): no row → set once by the role, safe twice; page HTML has no "Approve the target" in the Work-queue header; an existing Founder approval is kept; Undo. Design reviewer at 1280 and 390 (R7); faq.md entry if the FAQ mentions it (R16).

Sources found: decisions/0182 line 47 ("The PM (8) owns every ticket from intake to Confirmation"); decisions/0181 §2 note (6) (the executives' targets); the session manager's rulings of 2026-11-23 and gauge-lifecycle §7 ("target: set by Jason"), which the ruling of 2026-12-11 (move 7899: "Tier 5 holds are the only reason something should come to me") now conflicts with. None names which executive sets a runtime gauge's target.

Open: Suggest a change to decisions/0182 (Settled list): "the Work queue gauge's target is set by the COO (or the PM, its owner) and shown to the Founder; a runtime gauge's target is its owning executive's, Tier 4" — and whether the value is 'nothing late' or 0181 §2 (6)'s numbers.
