# Help intake, round 2, 2026-12-10

By the help-intake session, round 2 (session_01CXLi5ij1f15yiKegULrDkc), sent by the CEO (session_01CXLi5ikaekh9wqHbiZfE3e) on Jason's direction of 2026-12-10 (#628 move 2002): every open help request taken in at once, its failed call's outcome read, the verified cause classified, made non-redundant and grouped. Nothing was built. The machine-readable record is `releases/help-plan.json`: `round2` (each ticket's cause and evidence) and groups G17-G20. Round 1 is `handoffs/help-intake-2026-12-10.md`.

## Sources

- `site-audit/results/build-requests.json` at 2026-12-10T17:55:29Z: 27 tickets with open help (29 requests; #761 and #801 carry two).
- `releases/queue-moves.json` and its history on main (moves 1616-2561): each call's start, result, end and outcome records.
- The live mirror `degraffics/traverse-3way-sync` Sync 2026-12-10 17:26 UTC (19d1b3e): `sync-app/lib/TaskCall.php`, `TeamRunner.php`, `sync-storage/api/search.php`; `tools/page-audit/send.py` on main.
- No live read was needed: every outcome is in the moves.

## Causes (27 tickets)

| Cause | Tickets | Where it goes |
|---|---|---|
| Machinery (PR create failed) | #6 | the R5 builder (session_01CXLi5hn9dYXJwpnmMNrRTn) |
| Done when not observable from the job | #21 (sandbox, no release record in queue.json), #42 (bench DB), #367, #667 (the nightly pass) | the R5 builder (G16); #367 and #667 also round-1 G7 and #678's "wait" |
| Stale draft | #4, #843, #891 (fingerprint or anchor), #373 (escalation on stale draft checks) | the R5 builder (#504 live 17:25 UTC; G15); #373 also G3 |
| A real failure of the ticket's own work | #372, #744 | answered here (below); #744 stays in G12 |
| Other | #84, #86, #199, #222, #224, #637, #702, #752, #753, #761, #800, #801, #802, #864 (a planning call that ended on its question); #220 (the fence); #22 (a stall request on shipped work) | G17-G20; G8, G6, G13 of round 1 |

The covered tickets were not rebuilt or answered here.

## The new groups, in order

| Order | Group | Tickets | Tier | Size |
|---|---|---|---|---|
| 17 | **G17** A planning call that ends on its one precise question is recorded as a failed call and raises a help request | 14: #84, 86, 199, 222, 224, 637, 702, 752, 753, 761, 800, 801, 802, 864 | none | one short session, TaskCall.php, with G15 and G20 after G4's claim |
| 18 | **G18** The R5 link question is already ruled (#628 move 1990 (3)) | 7: #84, 86, 199, 637, 702, 752, 753 | none | records only (ADR manager, PM) |
| 19 | **G19** Two security drafts wait on a Tier 4 security answer | #222, #224 | Tier 4 | no build until the answers |
| 20 | **G20** An apply call starts on a ticket the fence holds for the Founder | #220 | Tier 3 | one short session, TaskCall.php, with G15 and G17 |

**G17.** TaskCall.php 563 (collect) and 574 (scope) tell the call to record its question "and end with RESULT: fail"; outcome() (622-640) turns every non-done call into an incident and a help request, though line 603 names "one precise question" as a scope call's result and gateUnmet (642-652) accepts it. So 14 calls that did their job became 15 help requests, and a second one escalates. Fix: end "pass" when the one question is recorded; no incident, no help request; the question stays open for the decider it names. Done when a scope call with one question ends pass with no help-request row (a test), and none of the 14 gets a new one.

**G18.** Seven calls asked which Launch Checklist item the ticket ticks. Jason ruled 2026-12-10 (#628 move 1990, point 3): "no queue filter (launch-only or otherwise) limits what they take." The ADR manager answers each "already set" citing it; the CEO records CLAUDE.md R5's wording against the ruling (R20). Second questions go to their deciders: #86 the response time at 10,000 rows (UI/UX lane); #637 where run #1968's 5 checks are (PM); #702 whether it confirms #612's build (PM; `handoffs/612-corrections.md`); #752 who clears the stale #372 delivery record (Release and QA lead).

**G19.** #222: how a reset is forced after an email revert (no decision sets it; options a/b/c in move 2523; "Suggest a change to decisions/0012"; after #227). #224: the site's CSRF token source and the client script for the suggestion x; the live `search.php` 67-70 still blocks on a GET with no token. The Tier 4 security executive answers both.

**G20.** `send.py` refuses a ticket whose brief_to is "founder" (114-115), set by `TeamRunner::briefFor` (418-424); TaskCall never checks it before an apply, and send.py checks the fence only with `--team-ticket` (176-177): 43 tickets carry brief_to "founder", #370 went live as #506 while #220 was refused. Fix: no apply while briefFor is "founder" and every agent apply fence-checked; for #220, reach.py on Preflight.php, ControlAlarms.php and Vectors.php (unverified whether they reach a public page).

**Round 1 groups these join.** G8 (records close): #22 (the CEO's ruling, move 1968: the PM narrows the Done when and closes it), #761 (unsticks #22), #800 (#276), #801 (#278). G6 (Tier 5): #802 (who the attorney is and the review date; Unstick of #113). G13: #864. G12: #744.

## Answered here

- **#372**, own work: call 372-261210173419 applied the draft cleanly but its in-scope test `tools/tests/staging-tests/collation.php` fails 2 of 7 (it still asserts the old comparisons) and the draft changes no test. Next step: the apply session updates those two checks to the draft's comparison (tests under tools/ are the apply session's, TaskCall.php 560), runs it on MariaDB, then sends.
- **#744**, own work: call 744-261210110458 found the dispatcher live in measure mode, with no switch to run, no cron-line removal and no Thresholds settings. Next step: its lane manager's Tier 3 switch-over decision (G12), with its way back; a verify only after the switch is recorded.
- **#6**, machinery: see the session's message to the CEO; answered only if GitHub's PR create works again (this session's own PR is the check).

## What the system learned

- A brief that tells a call to end "fail" for a correct outcome (a question asked) makes the failure count lie; the result line must match what the code counts as done (G17).
- The same rule (the fence) checked at one end only (send.py, on a flag) lets a call start work that can't ship (G20).
- Questions already ruled by Jason still reach the queue when the CLAUDE.md line they quote isn't updated with the ruling (G18).
