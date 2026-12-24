# #2393: the Reply step never blocks Resolved silently: handoff

Builder: session_01CXLi5i2iF2ayR9akzNhTjQ (2026-12-24). Queue move 21328 (machinery, move 20950). Support ticket TRV-20261224-00018.

## State: live
- **Site release `support-reply-step-2393`:** handover PR #2886, sent and merged by release-send.yml (run 51677814639, moves 21406, 21407),
  live in the mirror's Sync 2026-12-24 22:30 UTC (a90cecf). Its four files are byte-identical to the zip, sha256
  74a683175096cd632e21a8bb6c8019ebf4c0d32aced24b74e7c44c2a92b01501 (SupportRun.php fa6c7659…, SupportQueue.php 9f2cacae…,
  support-queue-playbooks.json 4e8eacc8…, FAQ 0060 d5f08b16…). Claims returned.
  - The Reply step's runner (by code): in Verifying, once the round's Go stands, the reply is drafted from the ticket's request, Done-when and
    the Go, and delivered (Pulse and email), emailed to a contact address with no account (Tier IV 21337), or recorded on the thread with
    nobody to write to. Before the Go it waits (Queued, "waiting for"), never a No-go. The Verify result's own event drafts it, so an all-Go
    Verify plus the reply resolves the ticket in one step (`reply_step.php` (a)).
  - A Go stands for a round back from Escalated or Pending when the Done-when is unchanged and no changing task, field or delivery went live
    since, within 24 h (Tier IV 21336): no new Verify.
  - An address a reply failed to is never written to again by code; a bounce's Reply task is withdrawn into its escalation; one question.
  - A reply sent outside never carries Verify evidence (Tier 4, 21377); the thread record keeps it.
- **Docs:** this handoff, `handoffs/2393-plan.md` (Planning rounds 1-5), `handoffs/2393-map.json`, `handoffs/2393-release/`; the design shots on
  branch `claude/design-2393` (kept); `releases/support-queue-playbooks.json` brought byte-identical to live in this PR.
- **Not done here:** the 0184 §5 note texts for 21336 and 21337 (in those moves) go in the ADR manager's PR to decisions/0184; the Suggest a
  change to `claude-docs/support-queue-actions.md:234` (Reply's Go when recorded or emailed, ADR manager 21348); the CTO's four tidy-ups
  (21374: unused `$auto` in draftReply, a misplaced docblock, two run-together comments, `$inVerify` computed inline).
- **Follow-up ticketed (move 21366):** the thread's long run URL clips at 390 (a row-width check), the Agent column wraps at 1280, and
  Respond's delivery words run on after the reply (a "Sent:" line).

## Done-when
1. Built and tested (`reply_step.php` (a), (b), (i)). 2. Built and tested ((a) the scenario, (c), (c2), (d)). 3. Ticket 2 resolves only once
#2387 is live and its full Done-when is re-saved and read all Go; this release's Live re-reads it (an engine release, #2385) and its Reply
step will record its reply on the thread (Founder, no account, no address). Read on live after #2387 (live-read:support, /admin/dashboard/support/2).

## Reviews (queue moves)
- Planning: ADR manager 21333 → 21339 → 21341 → 21345 → 21348 (Go); CTO 21334 → 21338 → 21343 → 21346 → 21349 (Go); Tier IV 21336, 21337; PM 21351.
- Design: mockup 21335 → 21365 (→ 21396 links); six roles 21359-21364 → 21367-21370, content editor 21380 → 21386; PM approval 21371.
- Build: CTO 21374 → 21381 → 21387; Release & QA 21375 → 21382 → 21388; Tier 4 21377 (No-go, privacy) → 21379 → Go on 74a68317.
- Door refusals: 21394 (design/ and releases/ files on a handover PR), 21400/21404 (a file in flight in #2387's zip; PM 21401: this one first).

## What the system learned
- **A step whose owner is "code" needs code behind it.** The playbook named the Reply step code-owned (`SupportQueue reply through
  Notify::send`) but nothing drafted the text, so the stop rule's question escalated the ticket each round and a fresh Verify ran each time.
  A check worth adding: every playbook step with owner.kind "code" names a function that exists on live.
- **A wait is not a No-go.** Before its input exists a step waits (Queued, "waiting for …") with the event that wakes it named; only a real
  failure takes the stop rule.
- **Never re-send to an address that failed, from any path:** the task's retry, the PM's answer, the clock, the 2-day reminder. Each path
  had to be found separately (CTO rounds 2-4); the rule now sits in one place (`draftReply` and `remind` read the newest reply).
- **What goes out to a person carries no internal evidence.** A live read as the test Executive can hold other people's names; `privacy()`
  doesn't catch names, so the sent copy has the item words only (Tier 4).
- **Run `zipcheck.py` with `--session` at the Build gate,** against the newest main: it reads claims and other releases in flight. The
  release-send refusal (a file in #2387's zip) would have been found before the handover (move 21404).
- **A handover PR carries only its pair, handoffs/ and tools/<area>-tests/:** design shots go on their own kept branch, and repo copies of
  shipped data (`releases/support-queue-playbooks.json`) in a docs PR after Live.
- **A test that moves the live pause file aside must put it back even if it dies** (a shutdown function): one crash on the old code left the
  mirror without it.
