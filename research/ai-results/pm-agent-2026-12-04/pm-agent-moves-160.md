I can't ship this as exact search/replace edits yet. The task needs several files I wasn't given, and writing OLD blocks without them would break the "copied verbatim" rule. I'd rather say that plainly than invent anchors. Below is what I can state exactly, then the open gaps.

## What the attached code already settles

**(1) take.** The lane/owner rule lives in `QueueDispatch::dispatch`:
- the single-owner lock, `UPDATE … SET owner = ? … WHERE id = ? AND owner = ''`, under `GET_LOCK('wq_dispatch_<id>')`;
- the Planning gate, `GaugeTasks::gate()`, which asks for goal, Done when, decision (or "No decision applies") and an owner;
- the lane, resolved by `TeamRoster::lane()`.

Citing "by the lane rules already in GaugeTasks" is slightly off. The lane is not computed in GaugeTasks, only stored (`setLane`, `handOff`). The rule is `TeamRoster::lane` and `laneOf`, which I haven't seen, so I can't cite its line. `GaugeTasks.php` has no `lane()` function to cite.

**(2) stage.** `GaugeTasks::advance` already moves Building→Implementation (release named), Implementation→Confirmation (release live) and Confirmation→Done (steps confirmed) inside `queue()`. It does this as `'the system'`, not as the PM. Planning→Building is `QueueDispatch::dispatch`. So "stage" mostly means attribution plus an event trigger, not new logic. Re-attribution means changing the `setStage` `$who` in `advance` to the PM actor and adding a History line. Note that `setStage` is private and `advance` is called from `queue()`, which is a read path.

**(3) stall.** `QueueDispatch::silent()` already returns claims silent for `SILENT_MINUTES = 720`. This is the "12 hours" in 0180's note. `TeamRunner::STALL_DAYS` and the `stall` step (Priority 1/2, 3 days, opens an Unstick ticket) are a different mechanism. Your ticket says 0180's note "replaces STALL_DAYS=3". That is a rule change for `ruleData` (`stall_days`), and it re-fingerprints the decision tree.

**(4) assign / escalation.** Nothing in the attached code implements a help-request or a COO auto-approval. `TeamRunner::route()` has `'session'` as a rung, and `sessionAsks()` exists. There is no `escalation` table, record kind or COO approval path. `QueueDispatch::RECORD_KINDS` has no `help` kind.

## Why I stopped

I need these to write correct edits, and they weren't attached:
1. `TeamRoster.php` (`lane`, `laneOf`, `doer`, `actor`, and whether a COO "approve by rule" exists).
2. `AiClient.php` (its `allow()`/count API, to keep wording inside the cap per R36).
3. Whatever the release-record change event is (`Releases.php`, which `QueueDispatch::scope` calls via `Releases::held`). I don't know its apply hooks.
4. `CLAUDE.md` itself. R14/R23/R24/R36/R38 are paraphrased from comments only.
5. The real destination of the PM's History actor name. `QueueDispatch::pm()` returns `TeamRoster::actor($r)` = `'system · Project Manager'`. Your required text is `'Project Manager (8) (system agent)'`, so that's an actor-format change in `TeamRoster::actor`, not in the files I have.

## Suggested changes where a rule is missing

- **Suggest a change to decision 0180's note (2026-12-02 13:40):** it should say whether `STALL_DAYS` is removed or kept as a backstop. Two stall clocks (12h claim silence, 3d ticket idle) now coexist, and the PM's History must say which fired.
- **Suggest a change to R38:** name "QueueDispatch's apply path" and "release record change" as the two event hooks, so a session doesn't invent a third.
- **Suggest a change to 0180 §6:** `STEP_AI` becoming `code → session` flips `step_ai`, and `AGENTS_API_LIVE` stays false. The fingerprint changes once, so the existing one-press approval note should be cited on the ticket.

## What I'd draft once the files arrive

- `TeamRunner.php`: edits to `STEP_AI` (drop `'api'`), `STALL_DAYS` (12h as `STALL_HOURS`), and new steps `take`/`stage`/`assign` in `STEPS`, `STEP_AT`, `STEP_COST_MICROS` and `BUILT`, plus code in `applies`/`run`.
- `QueueDispatch.php`: an event entry point `pmMove()` called from `dispatch()` and the release hook, with a `help` record kind added to `RECORD_KINDS`.
- A guarded migration adding `control_ticket_sessions` kind support, via `information_schema` and idempotent.
- `tools/pm-agent-tests/` stub-PDO CLI test, a `faq.md` entry and a `release.json` note naming #160 and #151.

Send those files (or tell me to proceed on stated assumptions, each marked `ASSUMPTION`) and I'll produce the exact edits.