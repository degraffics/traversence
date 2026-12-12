# #1136 release 14: why so few agent calls started at Building (2026-12-12)

Built from the live copy (Sync 2026-12-12 06:27 UTC, `982962c`; r13b live as release #562). Sent as `chain-r14-1136.zip` (`build/`).

## The causes, from live's records (live-read rows of control_ticket_sessions and control_gauge_tasks)
- #698 and #222 waited on claims their own earlier calls took at send. send.py's claims say `release <zip>`, and `TaskCall::held` only
  treated `#<id> ·` claims as the ticket's own. #370 waited on #698's withdrawn claim (control-console.php). Fix: `held` skips claims of
  the ticket's own calls and claims whose release is withdrawn or live (`claimsGone`).
- #367, #370 and #372 were back at Building on a failed verify's rework. Their first rework apply failed, and `reworkOf` allows one rework
  only, so the next apply hit the old batch answer or draft gate. Fix: `start` treats `verifyRework` as the rework on every apply. No old
  draft gate or answer refuses it.
- #10's workers/ change landed at 04:57 ("Landed on main: 13e9dd0"). `GaugeTasks::landedOnMain` and `advance` only looked for tools/ and
  .github/, so #10 never moved. Fix: `namesTooling` (tools/, .github/, workers/).
- #13 closed at 05:43:40 in the same second its failed verify sent it back. The move re-read the ticket while its byte-checked release
  was still named, so r13b's reopen (which reads verifies since Confirmation) never saw that verify. Fix: `onVerifyFailed` clears the
  release before the move. Done also waits while a task call works the ticket. `reopenSweep` reads the latest verify whenever it ran and
  names the release again. An early verify is set aside and its help request answered, so the verify starts with no rework.
- Every wait was said once a day (`sayOnce`), so the tickets still showed their 04:50 reasons. Fix: a wait is said again when its reason
  changes.
- The finished r11 session's claims (Releases.php, QueueDispatch.php, QueueReview.php) held #51, #374 and #379. r13b's claims were for a
  live release. Both were returned at 06:51 through checkout.py.
- e2e: new step 'chain r14' (7 cases). Live 23/24 (all 7 fail), build 24/24.

## What the system learned
- A claim names its owner in two shapes: a session's `#<id> ·` and send.py's `release <zip>` by the call. Every reader of claims has to
  know both, and a release's state on the site decides whether its claim still holds.
- One rework allowed per failure isn't enough: a rework stays due until the ticket leaves Building, and only the escalation count bounds it.
- A move's own event re-reads the ticket, so state the move depends on (its release) must be cleared before the move, not after.
- A wait that is said once a day hides the wait that replaced it. Say it again when the reason changes.
- Suggest a change to decisions/0182: Done waits while a task call is working the ticket.

## r14b (tools only, 07:20 UTC): send.py's check-out refused the calls r14 started
- After r14 went live (release #563, 07:06), 10 calls started within 6 minutes. send.py's check-out (checkout.py `clashes`) then refused
  #222 (222-261212070718) on its own earlier call's claim and #698 (698-261212070720) on its withdrawn #559's claim. Fix: `call_ticket`
  (a claim taken by an earlier call of the same ticket never clashes) and `withdrawn_release` (zipcheck's release record). Tests in
  `tools/page-audit/test_r14_claims.py`, run by the e2e step 'chain r14'.

## State at hand-off (07:25 UTC, near 200k context)
- r14 live as release #563 (07:06, byte-checked); r14b (tools) in main (PR #2286). Escalation done recorded on #10, #222, #698, #370,
  #372, #367, #51, #374, #379 (07:07), and on #222 and #698 again after r14b (07:22).
- Calls flowed at once: 10 calls from 07:07 to 07:12 (before r14: 2 since 06:00). #367 sent fix-367-scan.zip and #374 sent r374.zip
  (both at Implementation). #372's evidence landed and it is back at Confirmation on release 530. #222 and #698's reworks are running
  again (07:18).
- #13 was reopened by the drain with spread-hourly-13.zip named again. Its verify 13-261212071002 then failed for a real reason: Lead
  scores (:17) last ran 2 hours ago. That is its second failure, so it is with the escalation flow (a rework of the Scheduler for that job).
- #10: r14 moved it to Confirmation. Its verify 10-261212070717 failed: a workers/ change can't be shown live until Railway runs a load.
  Its rework call named no zip. Escalated. Open: what makes a workers/ change "live" (a Railway deploy and a load run), for its Done when.
- #370: the evidence call 370-261212070721 named no zip (its test wasn't committed on pm-task-<call>), so it failed again.
- Verify waits to watch: #372's and #367's Done when name the nightly run, so recurringWait holds the verify until Live + 24 h 10 min
  (#372: 12-12 15:27 UTC). Suggest a change to decisions/0182: the wait ends at the job's first real run after Live (Scheduler's last
  run), not at the period's upper bound.
- Next: watch r374.zip, fix-367-scan.zip, #222's and #698's releases to Live and their verifies. #51 rebuilds once r374 is live (same
  Releases.php).
