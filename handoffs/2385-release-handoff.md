# #2385: Live re-reads support tickets; the support clock measures waiting: handoff

Builder: session_01CXLi5jiNEZApTTG4JmCo5Y (2026-12-24). Queue move 21171 (machinery, move 20950).

## State: live
- **Site release `support-live-rederive-2385`:** handover PR #2882, sent and merged by release-send.yml, live in the mirror's Sync 2026-12-24 20:47 UTC. Zip sha256 43afd6b46d2ad30e32afaa55519bf6a217a788a771957782e09978784c90418d.
  - The support clock (`SupportQueue::tick`, `working`, `windowPriority`) measures waiting, never working. It doesn't fire while a task runs or its call waits for its start (90 min), while Verify by code reads (60 min) or a reader does (90 min), or while the pause holds one of the ticket's tasks. The window is the priority a person or intake set; the clock's raises never shorten it (0184 §2 note, Tier IV move 21247).
  - A release's Live event, after the sync is asked for and recorded (`ReleaseWatch::liveSync`), re-reads the open tickets it can unblock (`SupportQueue::onReleaseLive`; all of them for an engine release). The byte check does it again in a later process.
  - Superseded session verify tasks are withdrawn through the applier, with an Undo that stands. A No-go task whose call GitHub refused for good runs once more per engine release.
  - FAQ 0060 and 0020, in the Editor's words.
- **Docs:** this handoff, `handoffs/2385-plan.md` (rounds 1-3), `handoffs/2385-map.json`, `handoffs/2385-release/`. The 0184 §2 note is in its own PR (a handover PR can't carry decisions/).

## Reviews (queue moves)
- Planning: ADR 21203 → 21213 → 21246; CTO 21207 → 21215 → 21248; Tier IV ruling 21247; PM Go 21219, gate 21263.
- Design: notpage 21261; Editor 21254 → 21256.
- Build: CTO 21255 → 21258 → 21284; Release & QA 21271 → 21288 → 21311 → 21314 → 21324 (build gate on the final sha); tier4 21310 → 21313 → 21323.
- Door refusals fixed: 21316 (map had no change kind), 21321 (Done-when named no staging check).

## Ticket 2 after Live (support moves 283-300)
- Its Verify by code now dispatches by itself each round. Every round reads 5 of 5 Go: sv-2-261224190038, …191727, …193759, …200136, …202528, …204515 (move 300).
- It can't reach Resolved: the Reply step ("Delivered reply to the requester") stops No-go each time with "no reply text is written yet". The PM answers, the ticket re-enters Verifying, and a fresh Verify runs again, about every 20 minutes. That's a new gap, outside this ticket's scope: no runner writes the reply text, and the re-run loop spends a Verify each round.

## What the system learned
- **The clock was the root cause, not the missing wake.** A time limit that counts system work as waiting escalates tickets while their own work runs, and raising the priority shrinks the next window, a feedback loop. Every hold now has its own bound.
- **Replay the whole door before handing over.** Run send.py's checks locally on the exact zip: `map_problems` (map_check and the full `rules_check.check`, which needs a change kind), `failure_problems`, `reach.done_when_problems`, `donewhen.problems` (release.json's `done_when` when the ticket's Done-when names no staging check) and the named tests. `failure_problems` alone missed two refusals.
- **A handover PR carries only its pair, handoffs/ and tools/<area>-tests/.** A decision note goes in its own PR.
- **Check-out claims with a release name read as "sent but not live"** to another release's zip check. Claim without `--release` until handover.
- **Fresh databases per test run:** release-watch's watch.php gives lower counts on a database other tests used.
