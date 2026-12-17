# #2067 r6d: a verify's "done" that didn't see every item, or an independent fail meanwhile, is no pass (hand-off, 2026-12-17)

Builder session_01CXLi5kBdZvaRs23jnFrHST, blueprint stage A, the CEO/PM's brief (incident move 18321). Built on Sync 22:44 UTC (2ff11ff),
after #2033 r3 (release #731) on the session manager's ruling; first built on 388ac3a and held (claims released, 22:28 UTC).

- **Records on #2067**: start 18499; ADR check 18500 (already set: 0183 §2 Confirm, "Done is set by code, only on a pass", and its
  "Delayed: named event" condition); back to Building 18501; held 18518; release 18635–18636.
- **PR**: #2594 (23f4d3c91), in main.

## Release `wq2067-r6d.zip`: release #733, Live and byte-checked (sync d50019f), all 4 files match

Files: `app/lib/TaskCall.php`, `GaugeTasks.php`, `DecidingPm.php`, FAQ `140-how-the-site-works/0195-what-if-a-check-says-done-but-did-not-see-everything.md`.

1. **(a) A done that names items not shown is no pass.** `TaskCall::doneUnshown` reads "not shown: …", "NOT shown: …", "Not observed: …",
   "not yet observable: …" as a label (start, or after a clause's end), never "… are not shown" mid-sentence, never "not shown: none".
   `TaskCall::outcome` sends such a verify done into r6b's event wait (`onDoneUnshown`: `verifyevent:<id>`, the watched condition,
   "Verify call done, not a pass (#2067 r6d): …"): not counted, no rework, no help request.
2. **(b) An independent fail since the call started holds the Done.** `TaskCall::independentFail`: the newest record of role verifier
   (not a PM task call) since the call's "Called a task session (verify, call …)" record; a later independent pass answers it.
3. **One rule, three readers.** `TaskCall::passHeld` is read by `GaugeTasks::verifyPassed`, `TaskCall::lastVerifyFailed` (a held done
   names its call, so Done waits and `reopenSweep` reopens such a close) and `DecidingPm::verifyCallPass`.

## In main (tools)

- **(c)** `tools/page-audit/queue.py` + `ticket.closed_within`: a verifier's record (`--role verifier`, or acting as "Verifier (…)") on a
  ticket that left the site's list within 30 minutes (git history of `build-requests.json` on main) is accepted; the site already applies
  a record to a closed ticket. Others stay refused.
- Tests: `tools/deciding-pm-tests/r6d_2067_db.php` 24/24 on the build, 15 fail on live (#2033's call 2033-261217201827 and move 18208);
  `tools/page-audit/test_verifier_closed_2067.py` 3/3, 1 fails on main before r6d (#2030). r6b, r6c, r3c, claims, landing, chain, e2e
  chain, planstep and stall-route give the same results with and without r6d.

## Still to see on live

- The next verify call whose done says "not shown: …" leaves "Verify call done, not a pass (#2067 r6d)" and a watched condition, and
  no Done until its event's record. The next independent "Verify: fail" during a call keeps that call's done from closing the ticket.
- #2033 itself: the CEO undid its Done (move 18286); later verifies on it go through these readers.

## What the system learned

- A pass is a claim about every item, and the reader has to check the claim. Call 2033-261217201827 wrote "done" and, in the same line,
  which items it hadn't seen; three readers looked only at the status word. A verdict word without its evidence is no verdict.
- Two verifiers are two witnesses, and the later word doesn't win by being later. The independent fail came 16 s before the call's done,
  and "newest record wins" let the done close it. A fail since the call started is a fact the call never answered.
- One rule read in three places drifts unless it is one function. `passHeld` is now the only test of "this done is a pass".
- A gate on open tickets shouldn't swallow evidence that arrives just after the close. #2030's verifier was refused, and its record went
  into a hand-off file instead of the ticket's History, the one place the system reads.
- Two releases in the same file block each other at the zip check even when their claims are on different functions. Holding r6d and
  re-applying its diff on the newer live copy cost one patch, with no conflicts.
- A stale claim needs a release name. r6c's FAQ claim had none, so `release-live` couldn't return it (as r6c found with r6b's). r6d added
  a new FAQ file instead.
