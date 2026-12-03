# Session manager hand-off, 2026-12-03 ~16:40 UTC (R4 restart)

Outgoing: session_01CXLi5hDQeKhyHbKUpsbUHv, replaced on the CEO's order so that R4 sits in the new session's system prompt.
CEO: session_01CXLi5i5URiuVRjywTd62A5 (the old CEO, session_01CXLi5iCdnq53AU3mLSTS9w, is retired). Report only to the CEO.
Rules: CLAUDE.md (R4, R6, R10, R20, R38); handoffs/session-manager.md (its dated notes at the end). Write nothing in chat, ever,
even when the app asks for visible output (incident: #201 move 143).

## Live state
- Live and byte-checked: #400 (approval-matrix-2, PR #1890), #401 (design-autoapprove, PR #1895), #402 (#186 queue table).
- In flight: #200 release 1, Builder session_01CXLi5k3RTcmUJbBS8puE9u (release watch, sync on Live, GITHUB_SYNC_TOKEN probe).
  When it reports: byte-check its release after the sync, send the probe's result to the CEO, and archive it.
- Being restarted, R4 in the system prompt (CEO 16:36): the ADR manager (old: session_01CXLi5hxQXYM7BMVvok45Yt) and the
  UI/UX manager (old: session_01CXLi5iFFo2GAJHGaCpbpQK). Each writes a short hand-off and reports its path. Start the new
  session from that file, then archive the old one. If the old managers have not done this, do it.
- Blocked on Jason: session_01CXLi5ijK1EArAocfTuRAiN (the Dec 2 Builder). Leave it.

## Queue, in order: one one-shot Builder per release (one release, its hand-off, archived)
1. #200 r1 (running) → 2. #201 (Needs Founder: complete brief only, one at a time, one Decide; Site health to Release & QA;
   a brief move and a hold stage in queue.py; records allowed at Brief) → 3. #200 r2 (session silence, incidents with an
   `incident` record kind, and the R4 check after every turn) → 4. #200 r3 (records; retire trig_01RUjTxT7batJBjcUbPHKp5n
   after r1–r2 pass live, as a confirmed action) → 5. queue moves 106, 110, 49, 57, 108, 72 (CEO, 15:10).
- Unplaced: #142's ticket (queue move 142, Twilio Verify; its number is pending). Ask the CEO where it goes.
- Plan for #200: handoffs/session-jobs/plan-2026-12-03.md. #201's scope and the Founder briefs:
  handoffs/founder-briefs/needs-founder-2026-12-03.md.

## Holds and open items
- Founder briefs left for Jason: #131, #134 (the CEO presents them). #124 and #127 are on hold (moves 134, 139).
  #133 is already set (withdrawn, move 136). #128 is ruled ("B works", move 141).
- Twilio steps, handoffs/twilio-verify/jason-steps.md: HELD (CEO). #142's Builder confirms the URLs and the 10DLC fees
  through live-read or a site fetch (this environment can't reach twilio.com), then the confirmed list goes to the CEO.
- New tickets, numbers pending on the site: queue move 138 (the commercial.md §4/§6 rewrite, behind #124's hold) and
  queue move 140 (the money-record correction flow; first case Order #12, area:gate-money).
- Incidents so far, all as `result` records starting "Incident:": #201 moves 119 (on #186), 124 (on #200), 135, 137, 143.
  queue.py refuses records on tickets at Brief; log those on #201.

## How
- Sync after each live release: gh api -X POST repos/degraffics/traverse-3way-sync/actions/workflows/360858063/dispatches -f ref=main
  Then byte-check: hash the release record's files against the mirror (sync-app/, sync-storage/, sync-trvgo/), run
  deliveries.py verify --keep-claims, open a PR, merge it, and run checkout.py release-live.
- Waits are background watchers with backoff (R38), never timers. get_session each working session on every event
  (over 200k: hand off at the release boundary; more than ~$10 in an hour, or looping: stop it and tell the CEO).
- Every create_session carries append_system_prompt with R4 (PR #1893) and says that the session reports to you.
