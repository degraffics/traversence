# #1136 release 7: agents give the release reviews (2026-12-12)

Built from the live copy (Sync 2026-12-12 00:50 UTC, `50afe73`), to be sent as `review-calls-1136-r7.zip`. `build/` holds release.json
and the three files. Sent before it: `week-stop-85-1136.zip` (Jason's ruling, ~01:22 UTC: claude_week_stop_pct 75 → 85; PR #2264).

## The gap
- An agent's release that changes what visitors see waits on staging for the Design reviewer's and its Tier 4 executive's reviews
  (Releases::agentGate, Jason's ruling #1014 move 6005). No task call wrote either, so a session wrote them for #545 and #546
  (moves 10039-10042).
- #546 (#222) took the Tier 4 path, which is older than A7. tier4Gate's "Held: it touches privacy" went to sendForReview: a person,
  with an email. agentHold never set its key, so the Design reviewer's "changes" at 01:05 acted on nothing. tier4Review also read
  no "changes" or "tier 5".

## The build
- A `release-review` task call (TaskCall::KINDS). agentHold's hold is the event that starts it (onReviewHold, once per release and
  set of reviews due). It acts as each role due and records exactly agentGate's lines.
- In a territory, the agent's Tier 4 wait is now an AGENT_HOLD. "changes" (T4_CHANGES) goes back to the agent, and "tier 5" stays
  held, with briefFor's Decision Brief for the CEO.
- "changes" → agentBack → TaskCall::onReviewChanges: the passed reviews are kept (`reviewcarry:<ticket>`), and the rework apply
  starts after the review call ends. Its brief carries the changes and `"replaces"`. The resend carries the passes (Releases::carried)
  and is reviewed only for what was asked.
- The tick holds a staged agent release that had no hold of its own (#546), which starts its reviews or decides it.

## What the system learned
- Two paths to one wait (the Tier 4 gate and A7's visitor gate) meant only one of them was given to agents. Put the event where every
  path meets (agentHold), not in one branch.
- A record that names a release decides nothing unless the release is listening (the `agenthold:` key). The review lines for #546
  sat inert, so the tick now looks for agent releases with no hold of their own.
- Releasing another call's stale claim (one whose release was withdrawn) isn't a build session's to do: checkout.py has no rule that
  returns the claims of a withdrawn release. Suggest a change to decisions/0161: a withdrawn release's claims are returned with it.
