VERDICT: PASS

Pass:
- Fix 1 (`PmCommand.php:steer`, 'ask'): the `pm_approvals` upsert now comes first. The Brief is created only when `$had['brief_id']` is empty, and `brief_id` is set `WHERE brief_id IS NULL`. A failure after the upsert still leaves a row, so the next event reads 'wait' or 'chase' and never asks a second time. A failure between `GaugeTasks::add` and the `brief_id` update can leave one orphan Brief and a row without `brief_id`. That is a narrow window, and it does not loop.
- Fix 2 ('chase'): `chased_at` and `chases` are written before `QueueDispatch::record`, so a failed record cannot re-chase on every event. The `$busy` guard still blocks the nested `onEvent`.
- Fix 3 ('act'): `dispatch` is wrapped in try/catch, the stage is re-read via `GaugeTasks::task`, and `acted_at` is written once the stage is no longer `planning`. The task also stays 'act' until it really moves, which is correct. One small point: if the re-read returns null, the `?? 'planning'` default treats the ticket as not moved, which fails safe.
- Fix 4 (`backstop`): the first pass, with an empty `pm_watch`, seeds every open Work ticket and raises nothing. The `seen_at` values are staggered by `id` seconds, so the seeded tickets are due one pass later, in a stable order. Later passes take 25 oldest-first, with never-seen tickets first (`w.seen_at IS NOT NULL, w.seen_at`). The `GET_LOCK` is held for the pass. A ticket created after seeding has no `pm_watch` row and is picked up as unseen. No flood.
- Fix 5 (`reconcile`): `INCIDENTS_A_RUN = 5` is applied per request. Past the limit the flag row is still written, so the stall stands and is not re-flagged, and only its incident waits. Raising the stall incident only after a full stall window is covered by `mismatches()` (the `stalled()` test).
- Fix 6 (`BYTE_CHECK`): the regex now matches the verbatim ReleaseWatch outcome 'Release #n synced and byte-checked by the site (…)' on the `outcome` kind, which both `mismatches()` and `byteChecked()` read. Writer and reader agree on text.
- `tierOf` now fails closed to 4. This was a suggestion, and it is taken.
- Unchanged and still holding: the `$busy` re-entry guard with its `finally`, the Tier 5 refusal in `approve()`, no money moved in `spend()`, every hook wrapped in try/catch, and the add-only migration.

Fix before live:
(none)

Suggested, not blocking:
- The `BYTE_CHECK` first alternative, `synced and byte-?checked`, matches 'synced and byte-checked' anywhere, including in a failed-check message like 'not synced and byte-checked'. The ReleaseWatch outcome is written only on success, so this is low risk. If failure text is ever added, anchor the pattern to `^Release #\d+ synced and byte-checked`.
- In `backstop()`, the first pass returns before anything else when the watch is empty. If `pm_watch` is ever emptied deliberately, it will reseed silently. That is probably intended; say so in the release note.
- Still open from the first review, and a decisions matter, not a code one. Suggest a change to decisions/0182 R3a: an approved plan covers its chain only up to the tier the approver holds, so an approved Tier 3 parent does not approve a Tier 5 child. The `spend()` cap source is the other open item, and the cap should come from the task's brief.

Prior Ruling Check:
- decisions/0182 Settled 1: events plus a 5-minute backstop, and stall times of 1h, 4h and 12h. Met, and the backstop now paces itself at 25 a pass.
- Settled 2: the PM spends only inside the set limits, with every call counted. Met in `spend()`.
- Settled 3: the PM approves Tiers 1–2 itself and obtains the approval for Tiers 3–5, and an approved plan authorizes its chain (R3a). Met, with the ask now once-only.
- Settled 7: the PM moves a stage only on evidence and reconciles on every event. Met, now with the byte-check evidence matched to the writer's text.
- decisions/0180 note of 2026-12-03 item 1: the Release & QA Engineering Lead is a Tier 4 reviewer under the CTO. I approved no Tier 5 matter, wrote no code and moved no money.
- Bootstrap note in 0182 (2026-12-04): this verdict is a role-written batch verdict recorded as the Release & QA Lead's. Nothing ships on "the system will approve" beyond release 0.