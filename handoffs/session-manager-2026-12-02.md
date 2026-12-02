# Session manager hand-off, 2026-12-02 ~12:50 UTC

From session_01CXLi5mGX2sg5QS11gg3Wrh (context 617k, replaced on Jason's "go"). Read with `handoffs/session-manager.md` (standing rules, the stopping point of 2026-11-28, overage, notifications).

## In flight
- **Release line** (session_01CXLi5jUERktaQyfVHekd5i): agents one at a time, each uploaded only once the one before is Live (cause of the #351/#353/#355 stalls: a release uploaded while another is pending can't publish over a live file that moved; `Releases::movedOnLive`, silent; IT ticket "A passed after-look verdict isn't acted on" is in the queue). #365 is agent 30 (Order & Fulfillment) in its looks; then wave 4 (agents 31–42) in order, code only (levels already given by #357).
- #351 (agent 04) and #353/#355 (agent 02's earlier fixes) are **Withdrawn**, replaced: agent 04's code went live inside #352; agent 02's fix went live as #356.
- **Every Live → one Founder notification** in `releases/batch.json` "messages" (id `sm-<date>-live-<N>`, link to /admin/config/releases), `gauges.py`, merge. Done through #364.
- Mirror sync: the twice-daily run; a code release's byte-check needs a run after it (`gh api -X POST repos/degraffics/traverse-3way-sync/actions/workflows/sync.yml/dispatches -f ref=main`). Migrations never reach the mirror (deliveries.py's gap, ticket logged, fix #1715).
- Batch: $96.38 of the $108 stop spent (w5-agent-steps $7.02 on top of $89.36). New jobs need a ticket each.

## Open for Jason
- Nothing pressing. He approved the tree (19:57 UTC Nov 28) and raised it to Implementation; levels are given by the system under his 20:15 delegation (0180 §2).
- The agents' paid AI path stays off (`AGENTS_API_LIVE = false`) until the agents' $40 key is in `.env` (his, a separate release for his yes).

## Scheduled tasks (this session; take them over or recreate)
- `trig_01FT8bSFrBG8U3sPMKYamEEj`: holiday check every 4 h at :41 (sessions, unsynced Lives, Founder news).
- `trig_01PaTy3Upd9jtodAjE6MncFr`: Dec 18, the 1A unsourced count to the CEO.
- `trig_01UZRZdsRjbtEkgp5ujedrw9`: the gate table.
- `trig_01MK74nWXVk1ripunEAtRLYD`: fired Dec 2 01:10 (done).

## The 42 agents, from the host side (from git's release records and the line's reports; **not** a live read of the Team page)
"Runs" = its step can run with `AGENTS_API_LIVE = false`: every step is code-first ($0) and runs on staging's runner, proposing within its ceiling. "Test ticket" isn't recorded in git: read /admin/config/team on staging (Run a test ticket) to confirm.

| # | Agent (role) | Release live | Level | Runs |
|---|---|---|---|---|
| 01 | Project Manager (8) | #346 | Manager · Operations | yes |
| 02 | Staging & Release Workers (22) | #349, fix #356 | Staff · Engineering | yes, from the first nightly copy after #356 |
| 03 | Operations & Policy (16) | #350 | Staff · Operations | yes |
| 04 | IT Manager (11) | in #352 | Manager · Engineering | yes |
| 05 | COO (3) | #352 | Executive · Operations | yes |
| 06 | Build & QA (21) | no step (a session) | as before | n/a |
| 07 | Schema & Migration Guards (24) | #354 | Staff | yes (reads only migrations still on staging) |
| 08 | Privacy & 0066 Guards (25) | #358 | Staff | yes |
| 09 | System Architect (20) | live step, unchanged | as before | yes |
| 10 | Operations & Reconciliation (23) | live step (auditor), unchanged | as before | yes |
| 11 | Executive Translator (28) | live step, unchanged | as before | yes |
| 12 | Editorial Director | #359 | Manager | yes |
| 13 | Front-End Content Writers (26) | #360 | as before | yes |
| 14–25 | the 12 advocates | no step (they look; the independent audit is unbuilt) | n/a | n/a |
| 26 | Simplicity Guardian (15) | #361 | Staff | yes |
| 27 | Public UI/UX (27) | #362 | Staff | yes |
| 28 | Customer Service Manager (9) | #363 | Manager | yes (advocate tickets only once the audit names them) |
| 29 | Customer Support (18) | #364 | Staff | yes |
| 30 | Order & Fulfillment (17) | #365 in its looks | Staff | on Live |
| 31–42 | wave 4 (CTO, CIO, CMO, CFO, Accounting, Finance Ops, Marketing, Sales, and roles 29–32) | to come, one at a time | given by #357 | on Live |

**Count:** 17 agents with a working step live (13 by new releases, 01–05, 07, 08, 12, 13, 26–29, plus 09, 10, 11 already live; 04 counted once), all able to run code-first now; 12 advocates and Build & QA have no step by design; 1 in its looks; 12 to come.
