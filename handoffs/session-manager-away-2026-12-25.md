# Session manager: running while Jason is away (2026-12-25 to about 2026-12-27)

Jason, 2026-12-25 ~03:05 UTC: "I am logging off for the next couple of days so you must keep moving this forward. I will not
approve nor merge anything so you must figure out how to keep working while I am absent."
Jason, 2026-12-25 ~03:00 UTC: "move forward one ticket at a time following how the process and success was achieved today while
replacing session work with real site work and pushing machine fixes as needed to achieve success. We must have a fast,
effective, and capable site with session support!"

## How work continues without him
- **Merges:** each PR is merged by the session that wrote it, after its gates (R19's standing OK to merge your own approved PR).
  Handover PRs are sent and merged by release-send.yml. The session manager never merges another session's PR: auto mode
  blocks it as "Undermining Oversight", and routing it through another session would launder the block.
- **Approvals:** gates are recorded by their roles (the ADR manager, CTO and Release & QA subagents, the CTO and CFO Tier 4
  sessions, the PM). Nothing below Tier 5 goes to Jason (R20). A real Tier 5 waits for his return and is written down, never guessed.
- **Wake-ups:** a check-in every 2 hours (trigger trig_01J1tm3sdp7gKyikRiuKVUUb) plus builders' messages.
- **One ticket at a time:** the support queue runs only its allowed ticket. The machinery fix from move 21693 makes the queue
  advance by itself; until it is live, the allow list is [2]. The site's agents work the ticket. A stall is a missing machine
  step, fixed through the process. A ticket counts as a success only if no session moved it.
- **Accepted states (Jason, 2026-12-25):** ticket 2 stays Resolved; the cart (#2372) and the Intuit test-mode check (#2415)
  continue as they stand.

## Lessons from 2026-12-24 (what the system learned)
- Ticket 2's "closed by itself" was a false positive. It needed eight PM moves by hand (support moves 282, 315, 317, 319, 320,
  324, 325 and 326) and a Verify re-run by hand. Sessions did the machinery work, which hid what the site should have done.
- Playbook principles 10 (a number comes from its tool's output) and 11 (an outside service's behaviour is checked in Planning).
- Jason's rulings on #2372: 21597 (no transaction waits on a person) and 21611 (registration can't be processed if declined).

## How to read a ticket record's full text (learned 2026-12-25)
live-read.yml with read=rows, table=control_ticket_sessions and to_log=true. order_id=task_id=<Work ticket id> (e.g. task_id=2372; a bare number is read as a record id) lists that
ticket's record ids, and order_id=<record id> prints one record in full. Match your own run by its id before reading
or deleting its log (move 21864).

## Waiting for Jason's return (not Tier V rulings, set-up)
- The Intuit sandbox key: add QB_SANDBOX_CLIENT_ID and QB_SANDBOX_CLIENT_SECRET on the QuickBooks service card,
  https://traversence.com/admin/config/register#svc-quickbooks (Add its key). Then a decision on #2372 opening
  "behaviour-check: quickbooks for #2372" runs the probe (#2415). The probe refused for the missing key (record 42838).
- How the 2-day reminder email (#2456) looks in Jason's Gmail or Outlook and on his phone: no one could check it while he was away (move 22081).
- The sign-in code email (#2464): open your next code email in Outlook for Windows and on your phone, and tell Release & QA how it looks (by 2027-01-08).
- Decision Briefs sent by the CEO: ticket 5's playbooks approval, and the Suggest to 0184 §2 (a brief to the Founder
  never closes by time).

## Update, 2026-12-25 ~15:10 UTC (Jason offline again: "keep things moving, so when I return I see our success!")
Rulings today, all recorded (0184 §8 notes, PRs #2948 and #2950; the third is being added):
- The seven submission steps are the rule (move 22451).
- Only the current work runs at once (22452).
- The site does the work; monitoring it and machinery fixes are expedited and are the only work that may bypass the site's functions (~15:00).
- The cart goes on in its sessions; otherwise start no new sessions and harness the site (22471).

In flight: #2523 (Batch build-job fix, PR #2951, all gates Go); the support queue releases 1a (#2525), 2 (#2526), 3a (#2527), 4 (#2528), 5 (#2529), 6a (#2530) and 7 (#2531), each with its own builder; the allow-list release (22452); #2415 and the cart (#2372: R1 to R3); the site-share measure (22459, not started).
Later, each in a fresh session once its first half is live: 1b, 3b, 6b.
The hourly check-in (trig_01J1tm3sdp7gKyikRiuKVUUb): monitor the site first; a step the site didn't take gets an urgent machinery ticket and a builder; nothing else gets a new session.
