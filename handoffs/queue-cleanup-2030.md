# #2030 The Work queue's cleanup: hand-off, 2026-12-16

Builder session_01CXLi5mBYPWpEVnX5vDUWv8, started by the CEO at Jason's word (Founder-approved ~14:15 UTC: "Yes, queue the
cleanup release"). ADR manager: rests on 0183 (§5 guard rails), 0162 (a copy first), 0182 Settled 7, 0180 §5, and the queue's
own consolidate-and-retire rules (#618; "Retire them, don't delete", Jason 2026-12-09) and #1126 r2's backlog clean.

## Release #603: Live (queue-cleanup-2030.zip, PR #2353; Live 15:21 UTC; Sync 2026-12-16 15:22 UTC 8e407f7, both files byte-match)

- `app/lib/QueueReview.php` (adds only): `cleanQueue()` (key `clean-2030`), `guardOf()`, `cleanPlan()`, `cleanEnd()`,
  `cleanCounts()`. One move does, after a DbCopies copy: (1) each open "Guard rail: #N past its … time" ticket Consolidated into
  #N (through #N's consolidations; a guard's guard to its ticket), retired as History when #N is closed or gone; (2) each open
  Unstick / privacy-check ticket by `backlogPlan`, its root resolved the same way; (3) while `releases/proving-set.json` lists
  none, every ticket under the proving set's review (or with it waiting) back from review. Exempt tickets kept. Resumable
  (200 s per move). Counts before/after recorded on #2030. Undo: `queue.py undo-review 2030 clean-2030`.
- `app/lib/GaugeTasks.php` (+4): fromGit's `{"clean_queue": 2030}` move; a PM task call is refused.
- docs: `queue.py clean 2030`; test `tools/queue-review-tests/queue_clean_2030_db.php` (31/31 on MariaDB).

## The clean ran in full (move 13513, ~15:28 UTC)

Jason's ruling, relayed by the CEO: ~15:22 UTC "if the queue cleanup on staging will help the rebuilt PM with having less noise
you can release it live"; ~15:25 UTC "remove the proving set so it doesn't gate our work any more" (move 13512). Earlier the
CEO had held the move (the ~791 proving holds); that hold was replaced by this ruling, so no skip-lift option was built.

Result (build-requests.json): open 1058 (15:27:34 UTC) → 391 (15:33:51 UTC). None 'Paused for Proving set'; no old guard
rails; 42 Unstick and 7 privacy-check tickets kept by exempt() (Building, in the draft loop or a release in flight), as #618 and
#1126 keep them. Two new guard rails (#2036, #2037, "past its Confirm time") were born at 15:30: the cause is #2031's. Recorded
on #2030 (move 13635). Undo: `queue.py undo-review 2030 clean-2030`; the tables' copy is 'queue-review-clean-2030'.

## What the system learned

- A pause message can arrive after a zip is merged: the inbox takes a release within a minute and publishes it once its checks
  pass, so "send nothing" after a merge means withdraw on the Releases page; say the state plainly instead of assuming it.
- The zip check blocks on another session's claims that name a release not yet sent (#2031's one-ticket-per-cause-2031); the
  order is the CEO's to name, and the other session releases its claims; never `--allow-pending` a zip that doesn't exist.
- send.py's e2e chain test needs DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD set (a local MariaDB in a session); it fails the
  same 8 checks on the live code (flow r2 stall, flow r3 console reading).
- A rebase conflict in deliveries/README.md is fixed by regenerating it (`deliveries.write_readme()`), not by hand.

## r2: the verify's two fails (2026-12-17, builder session_01CXLi5mBF3BsA79D9Z8Ua9X)

The verify (move 17975, live-read run 50138838775) failed on: (1) #1135 "Unstick task #1056: Privacy and 0066 check for task #772:
Unstick task #224" still open, nested; (2) `queue_clean_2030_db.php` refused by #2031's TicketGuard at its own fixture.

Cause of (1), read on live (control_queue_apply rows for task 1135): meta-1136 `merge:1135`, backlog-1126 `retire:1135` and clean-2030
`close:1135` all said "kept: in the draft loop: planned with its files". #1135 carried a plan copied from its root #224, which was Done
and live (release-224-search-csrf.zip), so exempt() kept a ticket with no work of its own three times.

Release queue-cleanup-2030-2.zip (`app/lib/QueueReview.php`, built on Sync 2026-12-17 19:37 UTC 6ce7e60):
- `cleanKeeps()`: a nested ticket about a ticket (its chain's first link is one, or `TicketGuard::nests` on its subject: #2031's own
  rule) is kept only by `applyKeeps` (a release in flight, a Resolution waiting); never by the draft loop or Critical. Others: exempt().
- `subjectOf()`: parent, else "task #N" in its source (`TicketGuard::subject`); used by metaChain, cleanEnd and the meta pass.
- `cleanRun()`/`cleanPending()`: after clean-2030's end, `queue.py clean 2030` runs the next key (clean-2030-2 …) only when something
  is left to close, a copy first; Undo `queue.py undo-review 2030 clean-2030-2`; an undone run is never run over.
- TicketGuard unchanged: it already refuses a new Unstick/check of a ticket about a ticket (the test shows it).
- Test: 47/47 on MariaDB over the live mirror. Its fixture opens legacy rows as a person's ticket (uid 1, never gated) and marks
  them uid 0, as the live rows are. Pre-existing fails on the live code too, not this zip's: queue_review_db.php (the sparse mirror
  has no migrations), queue_conditions_186_test.php and queue_dues_186_test.php (one check each); e2e chain 7 checks (same on live).

**Live:** release #726 (queue-cleanup-2030-3.zip, PR #2578; #719, the -2 zip, withdrew itself on an inverted Done-when page check)
live 2026-12-17 20:36 UTC; Sync 20:39 UTC 08284f1, QueueReview.php byte-matches (sha256 7ca39459…). The move (`queue.py clean 2030`,
move 18255) ran clean-2030-2: before open 299 (guard 0, Unstick 7, privacy 1, proving 0); copy 20261217-203648-c096e8; #1135 retired
20:36:48 UTC ("#1056 went into #224. #224 is closed"); #767 (a release in flight), #772, #877 (draft loop, not nested), #950, #1012,
#1070 kept. Undo: `queue.py undo-review 2030 clean-2030-2`.

Before the move it was expected: #1135 retired as History (its root #224 is Done). #772 (an Unstick of Done #224, not nested) is
kept by exempt() as before: it is #2035's triage to close, not this rule's.

## What the system learned (r2)

- A cleanup's exemption is for a ticket's own work: a ticket about a ticket that copied its root's plan looks "in the draft loop"
  forever. Nested tickets are kept only by what truly can't close (a release in flight), the same line #2035's applyKeeps draws.
- A test fixture that seeds what a guard now refuses must seed it as the data really is (legacy rows), through the guard's own
  allowed path, never by bypassing the guard in the code under test.
- A one-shot move that has "ended" needs a way to finish what a corrected rule now covers: a next key with its own copy and Undo,
  run only when something is left, keeps "safe twice" and "never over an Undo".
- donewhen.parse reads "no ticket says 'X'" as words a page must show (its negation test looks only at the 12 characters before the
  quote), so queue-cleanup-2030-2.zip (release #719) was withdrawn on staging for the inverse of its clause. Resent as
  queue-cleanup-2030-3.zip with `done_when_live` and the named test as its staging check; the parser's negation is for its owner (#2067).
- live-read artifacts are blocked from a session (blob host); `to_log` plus reading and deleting the run's log works, and the run
  must be matched by its title, since other sessions dispatch the same workflow.

## Independent verify: pass (2026-12-17 ~20:50 UTC)

Verifier session_01CXLi5jAudoh3zw1VHmAGi1, started by the CEO/PM session_01CXLi5krRh77NHabCsYD2vG. The queue refused the record ("#2030 isn't open") because the PM task call's pass (commit 438ec5be2, 20:49 UTC) had already closed the ticket, so the evidence is kept here.

**Verify: pass.** All 6 Done-when items pass, and so do both earlier fails (moves 17975–17977).
- **Queue read** (run https://github.com/degraffics/traversence/actions/runs/50153794046, 20:48 UTC): 295 open tickets. None is a "Guard rail … past its plan/build/escalated time" ticket, and none is a privacy check. 6 are Unsticks (#767, #772, #877, #950, #1012, #1070); each points at a real ticket and none is nested. #1135 is not open, and nothing says "Paused for Proving set".
- **Rows** (run https://github.com/degraffics/traversence/actions/runs/50153828721): #1135's row is kept, closed at 20:36:48 as "Retired: … #224 is closed", so it was retired, not deleted. #2037 is the same.
- **Rows** (run https://github.com/degraffics/traversence/actions/runs/50153833197): 11 `control_queue_apply` rows under clean-2030-2, which is its Undo.
- **Test:** `queue_clean_2030_db.php`, re-run on a local MariaDB over mirror 08284f1, gave 47 passed and 0 failed.

**Gap for #2067:** a verifier's result can't be recorded once code has closed the ticket. That's a lost record, not a lost verify.
