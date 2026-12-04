VERDICT: CHANGES

Pass:
- Re-entry guard: `PmCommand::onEvent` sets a static `$busy[$id]` and clears it in `finally`, so a QueueDispatch::record → onEvent → record chain on the same ticket cannot nest. The resolution-ticket redirect unsets `$busy` before the parent call, which is correct.
- No Tier 5 self-answer: `approve()` throws at tier ≥ 5. The Founder path in `steer()` accepts only a Brief whose `answer` is non-empty; the approver is recorded as the Founder. Tier 3/4 approvals are recorded only through `approve()`, called from the move's `approve` key with the real `$who`.
- No money moved: `spend()` only inserts into `pm_spend` and refuses past a limit. Limits are batch $50, platform $40, and a session capped per task (no cap means $0, refused). Refusals are kept with `refused=1` and raised as an incident. Matches Settled 2.
- Reconciliation (Settled 7): `mismatches()` is pure, flags are raised once (`pm_flags` open row) and cleared with a History line. `GaugeTasks` Done now needs a byte-check when a release is named.
- Stall rule: `QueueDispatch::silent` uses 60/240/720 minutes by priority. Settled 1 is met, assuming the agreement test covers it.
- Migration: all four tables use `IF NOT EXISTS`, add-only, matching `ensure()`.
- Every hook is wrapped in try/catch, so a PmCommand failure cannot break `record` or `setStage`.
- CHARTERS: `never` now drops "spends: every step is $0", and `spends` carries the Settled 2 wording.

Fix before live:
1. `PmCommand.php:steer` ('ask' at Tier ≥ 5) and `GaugeTasks::add`: the Decision Brief is created before the `pm_approvals` row is inserted. If the process dies between them, or the insert fails, the next event sees no row, asks again and creates a second Brief and another "Approval asked" record. Insert or upsert the `pm_approvals` row first (or inside one transaction), then add the Brief and update `brief_id`. Re-check the row before adding.
2. `PmCommand.php:steer` 'ask' and 'chase': these call `QueueDispatch::record`, which calls `PmCommand::onEvent` on the same ticket. The `$busy` guard blocks the nested call, so no loop. But `asked_at` and `chased_at` are written after `record`. The 'ask' insert is covered by fix 1. For 'chase', write `chased_at` before `record` so a failure in `record` cannot re-chase on every event.
3. `PmCommand.php:onEvent` → `steer` → 'act' → `QueueDispatch::dispatch` → `setStage` → `pmEvent` → `onEvent` on the same ticket: the guard blocks it, which is fine. However, `acted_at` is written only when `state === 'ready'`. If dispatch moves the stage and then throws, `acted_at` stays null, and the 'act' step repeats on the next event. Make the `acted_at` write idempotent against the stage actually having moved: after dispatch, re-read the task and treat stage ≠ planning as acted.
4. `PmCommand.php:backstop` and `QueueDispatch::drain`: the backstop runs inside the drain's `queue_drain` lock, and it takes up to 200 tickets and runs `onEvent` on each (several queries, plus possible records and incidents). On the first run after deploy, `pm_watch` is empty, so every open Work ticket is reconciled at once and may raise stall flags and incidents together. That is a flood on the live queue. Cap each backstop pass (for example 25 tickets, oldest `seen_at` first) and seed `pm_watch` in the migration or on the first pass without raising, so legacy stalls surface gradually.
5. `PmCommand.php:reconcile`: `stall` raises an incident for every stalled ticket, but the 'stall' action text promises that a silent session is "returned by the drain", and it also fires for tickets with no session. Tickets already stalled for days will each raise an incident the moment this ships. Raise a stall flag only for tickets at least one stall window past their last activity, and cap incidents per pass (tied to fix 4), or make the first pass flag-only.
6. `PmCommand.php:BYTE_CHECK`: the release comments mark the evidence wording as an ASSUMPTION. If ReleaseWatch or checkout.py writes the byte-check in different words, every Confirmation ticket with a named release will sit at Confirmation forever, and `live-no-bytecheck` incidents will flood. Verify the exact recorded text from the writers against the regex before live, and attach the verification; or accept an explicit `release`-kind marker the writers are known to emit.

Suggested, not blocking:
- `tierOf` falls back to 2 on exception, which means the PM would approve something itself. Fail closed to 4 instead, as `QueueDispatch::scope` does.
- `approved()` follows `parent_id` up to 3 levels (R3a, an approved plan authorizes its chain). Say in the decision whether a Tier 5 child under an approved Tier 3 parent is covered. Today it is, since `scope` skips the tier check when `$okd` is true. That seems too broad for Tier 5, so suggest a change to decisions/0182 R3a: an approved plan covers its chain only up to the tier the approver holds.
- `spend()` with `$cap` coming from the move JSON means the caller sets its own cap. Take the cap from the task's brief instead.
- Add `pm_spend` and `pm_flags` retention or an index review once volume is known.

Prior Ruling Check:
- decisions/0182 Settled 1: events and the 5-minute backstop (met, but see fix 4), and stall times 1h/4h/12h (met).
- Settled 2: spending only inside the set limits, every call counted (met; the cap source is a suggestion).
- Settled 3: Tiers 1–2 the PM itself, 3–5 it obtains the approval, and an approved plan covers its chain (met in `steer` and `approve`; fix 1 needed for exactly-once asking).
- Settled 7: moves only on evidence, with reconciliation on every event (met in design; fix 6 needed for the byte-check evidence).
- decisions/0180 note of 2026-12-03 item 1: Release & QA Lead is Tier 4 under the CTO; I did not approve any Tier 5 matter.
- Bootstrap note (0182, 2026-12-04): this verdict is a role-written batch verdict; nothing ships on "the system will approve" beyond release 0.