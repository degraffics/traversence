# Session manager hand-off, 2027-01-01 16:05 UTC

From session_01CXLi5i9BvotZMgLbweXvpN (about 760k context; handing off under R6). The standing state also lives in the hourly
trigger trig_01J1tm3sdp7gKyikRiuKVUUb; point it at the new session.

## Rulings in force (Jason)
- Start builders yourself, 2-3 at a time (2026-12-31 14:30). Merge gated PRs yourself at the reviewed head (~18:15).
- Queue to zero (18:32). At most 6 sessions at once (move 1398); six means session runs, not Batch waits (CTO 3548).
- Each CTO, Guard and Release & QA gate goes to a FRESH, small session; never keep a standing gate session (the old CTO and R&Q
  sessions reached about 790k and 520k context and were archived 16:03, move 3863).
- A guard-rail PR merges only once every gate it was sent for is recorded on its exact head (lesson 3473).
- Only call a release live from its "Delivery <stem>: live" line, byte-check its files on the traverse-3way-sync mirror
  (app/migrations/ isn't mirrored: check those against deliveries/<stem>.json), and verify behaviour changes by effect (#953).
- Don't delete live-read runs (auto mode refuses). Don't route around a refusal; tell Jason.

## Today
- Live (mine): releases #937-#958 and #960-#967, all byte-checked. Queue stalled 11:11-14:15 UTC (Batch waits held all 6
  places); fixed by #965 (#572), proved. Records fold ON since 10:56 (#3151); no session writes main directly (#3153).
- Queue at 15:50: Incoming 3, Diagnosing 340 (rising). Measure Diagnosing's share of the 6 places after ~19:00 UTC (CTO 3541);
  if #963/#964/#966 don't bring it down, a reserved share goes to Jason as a Decision Brief (CTO 3465).

## In flight (16:05)
- sm-batch-no-place PR #3168 (zip 9d5733c8): all gates Go (3845, 3851, 3856, 3859); release-send sends it; byte-check on
  Live; builder session_01CXLi5gh6WFSgaQ4AFzxAwu measures after Live, then sends the 0184 §5 note as a docs PR.
- sm-agent-job-split: PR #3164 (head 4e6c3506, R&Q Go 3709) then PR #3167 (head 69f2dc5d, R&Q Go 3849); both wait for the
  fresh CTO gate session_01CXLi5mD6Qwq3L9PEH5fXxv. Merge #3164 first, then #3167 (rebase if needed; new head = new gates).
- sm-liveread-concurrency PR #3166 (head f9d398a7, R&Q Go 3698): waits for the same fresh CTO session; builder
  session_01CXLi5gcm4DFJAJLR8ptyCA.
- sm-claims-on-live builder session_01CXLi5i3Xc13jZ6w6Dqy11b (claims not returned on Live for archived builders).
- After #3164 and #3167 merge: send Jason ONE Decision Brief from handoffs/main-by-pr-founder-steps.md (step 1 a Write-role
  account for sessions; steps 2-5 the two GitHub Apps, .env names, repo variable and environment, default workflow
  permissions read; step 6 the ruleset), with full URLs (R21).

## Waiting on Jason (don't chase)
- History scrub (sm-scrub-ba-history, move 1977). He was told at ~12:05 to SKIP removing Administration from the Claude app.
- Yes/no on deleting about 70 leftover live-read runs (ids in the moves that name them) and branch claude/env-expr-probe-562.

## Next tickets, as slots free
sm-refusal-test-hang (3767); sm-incoming-new-family (3475); sm-journeys-card-390 (3433) with Journeys::remove (3463);
sm-token-cache-0600 (3496); sm-sess-of-cse (2881); sm-thread-words (2828); sm-market-tests-tv (2617); sm-related-test (2567);
#322 follow-ups 881, 950; sm-wake-nozip follow-up (2973).

## What the system learned
- A byte check proves files arrived, not that they work (#953 never fired on live).
- Long-lived gate and manager sessions cost far more than fresh ones; hand off on the rule, not when convenient.
- The site-share number counts the queue's own work: a sharp drop can mean the queue stopped.
