VERDICT: CHANGES

Pass:
- BeforeAfter.php:retake, the no-item branch only fires when `isset($waiting[$id])` is false and `self::on($pdo)` is true, then falls through to the unchanged paused-pipeline skip (`Releases::held`), the `after-done` + pass/block + named-run test, and the once-only `ba-retake:<id>` guard. That keeps CTO fix 3's intent (retake only what nothing else will read) and adds no new decision path.
- BeforeAfter.php:retake, the `str_contains($item[2] ?? '', $v['run'])` test is null-safe for a missing item (`$item[2] ?? ''` on null). That is inside the retake() diff and works as written.
- BeforeAfter.php:lockLine is read-only (IS_USED_LOCK, processlist SELECT), wrapped in try/catch, and the string is cut to 80 chars. advance() still returns without deciding anything, so a busy lock cannot publish or re-enter.
- retake-410.php: 17 cases cover the narrowed rule (no item and nothing waiting is decided; not while waiting; not with the check off; not on a before verdict). The paused-pipeline case and the throw-once case are intact.
- Nothing in the diff moves money, calls outside, takes a person's ticket, or touches a Founder ruling.

Fix before live:
1. BeforeAfter.php:retake, the diff does not show the order of the once-only guard relative to `decideFn`, and the new branch widens how many releases reach it (every staged release with no item). Confirm the 'ba-retake:<id>' run is written before `decideFn` is called (the throw test passes for the item-null-pointing case via 410, so write one more case with the no-item row throwing and run it 3 times, asserting a single decide). Without that case a throwing no-item decision could repeat each run.
2. BeforeAfter.php:retake, a staged release with no item that is still being built or has not yet reached its first look has no `ba:<id>` entry either, so it is retake-eligible. It is only decided if a verdict file for its id on main says after-done with a named run, so the exposure is stale verdicts (an old after-done file for a re-used or re-staged release id). Add a test or a check that the verdict's run is newer than the release's staging time, or else state in the decision that ids are never reused. Until that is shown, "can it publish anything unchecked" cannot be answered no.
3. retake-410.php: the test stub `Releases::all`/`held` and the `self::on()` path are exercised, but there is no case for `waiting()` throwing or returning a non-array. retake() now calls `self::waiting($pdo)` before the loop, outside any try. A failure there would abort retake() for every release, including the ones it handled before. Wrap it (`try { ... } catch (Throwable) { return []; }`) and test it.

Suggested, not blocking:
- lockLine truncates INFO to 80 characters in SQL and again in PHP; one is enough.
- Add an evidence line to the ticket timeline when retake decides a no-item release, so the case in #426 is visible on the Work queue page (decisions/0182 item 6 and 7).
- The cause of #426 stays unproven between (a) lock busy and (b) a cleared waiting entry. The new lock line will answer (a) on the next occurrence; do not close #218's root cause until it does.

Prior Ruling Check:
- decisions/0182 §7 (Accuracy): the PM reconciles a ticket against reality and fixes or raises a mismatch at once. This patch is that for a pass on main with no item. It holds, subject to fix 2 (the evidence must belong to this staging).
- decisions/0182 Note (2026-12-04) item 4 (#410: re-fire the existing verdict event, no hand publish; a read-only look names the gate; the cause becomes a P1 code fix): consistent, since retake decides from the verdict already on main and nothing here publishes by hand.
- decisions/0182 Note item 1 (bootstrap): the verdict is still recorded as the role's, and no session submits it, so this change adds none.
- TeamRunner::CHARTERS (never list): 'moves a ticket past a stage the system moves by its own check' is not breached, because retake only feeds the check's own verdict to its own decision function. 'answers a Founder ruling' and 'spends' are not touched.
- decisions/0180 note 2026-12-03 item 1: my lane is release correctness and regressions, and I wrote no code.