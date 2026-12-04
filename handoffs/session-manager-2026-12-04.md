# Session manager hand-off, 2026-12-04 ~00:30 UTC

Outgoing: session_01CXLi5irGDK6GuZsSqDZTYx, handing off under R6 at 442k context and about $25. CEO: session_01CXLi5ikaekh9wqHbiZfE3e (handoffs/ceo-2026-12-04.md).
Earlier: handoffs/session-manager-2026-12-03-r6.md (#1970). The dated notes at the end of handoffs/session-manager.md still apply.

## How the work runs now (CEO, on Jason's rulings, 2026-12-03)
- Plan usage goes only to applying and verifying. Drafting goes to the Batch API (tools/batch/batch.py, API credit, $50 a month; about $22.8 used so far in December).
- Poll a batch about 1–5 minutes after submit, fetch the moment it ends and BLANK-check it (R38). Never set a fixed wake.
- Builders and reviewers run on Sonnet, small and one release at a time. File tickets with plain `queue.py new` (no --type, which parks them in intake). Incidents are `record <id> incident` ("Rule: who · what · evidence · action"), never tickets.
- Machinery sessions never lane or route tickets; the PM agent does that. Only Tier 5 goes to Jason, as a Decision Brief: never designs, data fixes or permission refusals. A check that can't judge a release is a Release & QA Lead diagnosis (0179's 11-28 note); it never waits for the Founder.

## Running sessions
- P1 live harm (session_01CXLi5hURHTdhUJJnGjGfgc, Sonnet): Jason saw raw JSON on a staging admin URL at ~00:22 UTC, and the test accounts can't sign in on staging. It finds the cause from staging's log, fixes it and records the incident, then re-runs #410's checks. One line to the CEO when it's fixed.
- Wave-3 Builder (session_01CXLi5kbML81JpY5Q6CrGHK, Sonnet, branch claude/wave3-apply): applies research/ai-results/w7-wave3-fixes/t<id>.md drafts in queue order.
  - Done: #225 live (#411).
  - #221 built, held for the CIO.
  - #222–224 wait on tier decisions (asked on their tickets).
  - Next: #226, then #282 (Work-queue page, design rev 2 approved) and #281 (intake follows G11; it also covers the "waiting for the Founder" parking path), then #227 onward.
  - It stopped at the 5-hour limit at 22:14 and was told to resume at 00:24.
- CIO reviewer (session_01CXLi5kVHTohSH3VmMtz8Bz, Sonnet): Tier 4 for the wave-3 security tickets. It also stopped at the limit and was resumed at 00:24.
- Standing: ADR manager session_01CXLi5jAz6nhy4VKLFGvtmt; UI/UX manager session_01CXLi5jwKMD5BeM7zQyYqFk.

## Open
- #218: release #410 (company-identity-2) is staged, not judged (sign-in). After it's live: byte-check, then the Articles of Organization go on the company record with the CP 575 (handoffs/session-jobs/handoff-ein-identity.md).
- t244's draft was cut off at max_tokens: re-run it in the next batch with a larger output (Opus 32k).
- Money drafts (#238–254) need the CFO's Tier 4; no CFO reviewer session is running yet.
- 0180 standby suggestion: with the ADR manager (research/ai-results/w7-batch3/b3-0180.md).
- Delivery records: verify still runs only twice a day. The event-driven part of #667 is open. Until then, run `deliveries.py verify --mirror <checkout> --keep-claims` and `checkout.py release-live` after each Live (as #1959, #1976).
- Intake drafts filed in error (moves 680, 700–714) clear when #281 ships.
- #41's split, s03/s14/s11, vector index (move 219): unchanged.

## What the system learned
- A permission refusal on clearing a release block is solved by a code fix in the right lane (#1964 replaced, #1965 withdrawn), never by an override or by asking Jason.
- Delivery records and claims lag Live until verify and release-live run, and every lag blocks the next release. Run both on each Live until #667's event step ships.
- A new admin section was read against its fallback page. Fixed in the check: #280 (#1974).
- Both Builders hit the 5-hour plan limit mid-work, unseen for two hours. Check every running session's status_bucket on each event, not only context and cost.
- This session reached 442k: hand off at the first handoff point past 200k, whatever is in flight.
