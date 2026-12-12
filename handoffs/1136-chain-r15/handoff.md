# #1136 release 15: why no agent call started after 07:39 UTC, and why #222's send was refused again (2026-12-12)

Built from the live copy (Sync 2026-12-12 07:33 UTC, `609bc13`). Sent as `chain-r15-1136.zip` (`build/`).

## The causes, from live's records (live-read queue-review and control_ticket_sessions rows, 08:09-08:17 UTC)
- Every Building proving ticket's last call ended on a help request ("An answer here lets the Project Manager start one fresh call"), and
  no role answers one. Each start then said "waiting on the Project Manager's help request" (#370 08:05, #379 07:25, #237 since 12-11).
- Three of those were the machinery's, read as the ticket's failure: #222's call 222-261212071849 (send.py: "is checked out by an earlier
  call on this ticket"), #51's 51-261212070725 (send.py BLOCK "another session's zip, not live yet": r374, now live) and #379's
  379-261212070728 ("draft is stale: … live fingerprint ≠ draft's"). `TaskCall::machinery` and `DraftCheck::staleAtApply` didn't know
  these words. Fix: they do. Such an apply is not counted and gets no help request; it starts again (send-blocked) or is redrafted (stale).
  The drain's `helpSweep` answers such open help requests by code and starts the ticket's call.
- #222's send itself: send.py in the PM task job knew no session (no `--session`, no `CLAUDE_CODE_REMOTE_SESSION_ID`), so zipcheck's
  in-flight read took its own earlier call's claim as another session's (r14b's same-ticket rule needs the caller's name). Fix (tools, on
  main): `checkout.my_session` reads `QUEUE_AS`, the job's call name; `zipcheck.same_ticket` reads both claim shapes. `test_r15_sends.py`.
- e2e: new step 'chain r15' (4 cases). Live 24/25 (3 site cases fail; the tools case fails on main before this PR), build 25/25.

## Still waiting on a real failure's help request (not the machinery's; not answered by r15)
- #10, #370: "the session said pass but named no zip" (evidence calls whose test wasn't committed). #237: send.py's drop check
  (Staging.php viewer renamed; needs the Tier 4 Prior Ruling Check). #47: two lost calls, escalated. #13: escalated (Lead scores missed an hour).

## What the system learned
- A help request that no role answers is a stop, not a step. Every failure the code can tell is the machinery's must be answered by code.
- The words a tool refuses with are part of the interface: when send.py's wording changes, the classifier that reads them must learn it,
  and the e2e test holds both together.
- A same-ticket rule needs the caller's name: a job that runs a tool must give the tool its identity (QUEUE_AS), never rely on a session id.

## r15b (08:55 UTC): the sweep never reached the proving tickets
- r15 went live at 08:33 (release #567, byte-checked), and no call started by 08:51. `helpSweep` read the 20 oldest open help requests,
  and older real failures on other tickets filled them. Fix: it reads every open request, newest first, and answers at most 20 a run.
  #222's 07:10 check-out refusal ("still holds the claim") is now read as a held file too. e2e case added: live 24/25, build 25/25.
- Learned: a sweep with a LIMIT over a backlog nobody clears must filter in SQL or read newest first, or it starves forever.

## State at hand-off (09:43 UTC)
- r15 live as release #567 (08:33), r15b as #568 (09:04), both byte-checked. The drain answered the help requests by code at 09:05, and
  the apply calls started on their own: #222 (222-261212090502, release #569 Live 09:15) and #51 (51-261212090502, release #570 Live 09:27).
  Their verify calls passed (#222 at 09:2x; #51 verify 48957872394), and both left the open queue (Done) by the 09:42 live read.
- #379: its stale draft is being redrafted by batch (09:37); its apply follows the redraft's check.
- Still on a real failure's help request: #10, #370 (evidence named no zip), #237 (drop check: Tier 4 Prior Ruling Check), #47 (2 lost
  calls), #13 (escalated). #367 and #372 wait for their recurring runs (#372 15:27 UTC today).
