# #2427: a support ticket's tier follows its real condition (hand-off)

Builder: session_01CXLi5iR9c4ft2dMT7om8YC. Work #2427, support ticket TRV-20261225-00018 (queue move 21709).

## What is live
- `support-tier-true-2427.zip` (sha256 949a1bef5858022fb14c3297a9442509565d91dea1e19471db4e3baf442cd0c6), handover PR #2904, Release #851,
  sync 065b93c, byte-checked by the site.
  - `SupportQueue::trueTier` (with `clockRaises`, `tierSetOf`, `tierSetAt`): on every derive and clock run it replays an open ticket's thread and
    takes back only the raises the old clock rule made. The line says who and why, and has its Undo (the Project Manager's or the Founder's). A tier a
    person set, or an Undo, is final. A thread that doesn't account for the tier changes nothing and is said on the Control log.
  - `wrongTierTasks`: an unfinished "Answer the escalation" task asking the wrong role is withdrawn, with what only resolves it; each has its Undo.
    A Running task, or one just sent, is never touched.
  - `timeOnly`: an escalation the clock made holds once a person raises the tier, until the new role answers.
  - FAQ 0020: one sentence.
- decisions/0184 §2's dated note: PR #2905 (CEO's Go 21778).

## Read on live after Release #851 (2026-12-25, about 04:55 to 05:25 UTC)
- `support_tickets`: tier 1 on ids 3 and 8, 2 on id 4, 4 on ids 5, 6 and 7. `#st-tierv` reads exactly that on each page at 1280 and 390.
- `support_thread` lines 2081 (ticket 3) and 2088 (ticket 8): the system's line, with its Undo data.
- Ticket 3 went on to Resolving at the first clock run; ticket 8 is Escalated and its question is asked of the Project Manager at Tier I.

## Records
Plan `handoffs/2427-plan.md`, map `handoffs/2427-map.json`, `handoffs/2427-release/release.json`; shots on `claude/design-2427`. Gates: planning 21744,
design 21791, build 21797, Tier 4 21795. CTO reviews: No-go 21770 and 21787, Go 21772 and 21796. Done-when 21782.
Test: `tools/support-step5-tests/tier_true.php`, 90 checks. Not tested: a rollback on a real database deadlock.

## Open, ticketed by the Project Manager
- `SupportRun::briefSent` and `afterAnswered`: whose answer counts at which tier.
- `SupportRun::watchdog` reads at most 30 Escalated tickets a run, in no set order.
- The ticket page: a greyed button's reason is only in its title (a phone never shows it), the small Undo is 26px high, and withdrawal lines show
  `task_withdraw` and cut words.

## What the system learned
- **An Undo is a new event.** It counts from when it was pressed, not from where the line it undoes stands. Code that replays a thread must place it
  there; reading by line id alone let a ticket at Tier V move on unasked.
- **A small late change gets the whole review.** The Undo was added after a Go, for a good reason, and brought a fault that Tier 4 passed and two other
  reviewers found. Every reviewer checks the final zip, not only the difference.
- **Run the release's test on live's exact copy**, `support-paused.json` included, through `donewhen.run_tests`, after every edit of the test. The door
  does; a copy without the file hid a failure.
- **Data changed by code, not by a migration, says so.** Without `data_reason` in release.json, release-send.yml doesn't see the risk and Tier 4 isn't
  required.
- **"Shows 'Tier I'" is no proof**: Tier II, III and IV contain it. Read the table's row, or check the element for what it must not contain as well.
- **A Done-when never relies on a folded line.** The ticket's thread shows its newest 3 lines at 1280 and 1 at 390.
- **A sample ticket left Escalated counts** toward the watchdog's 30: close a test's samples before a step that calls it.
