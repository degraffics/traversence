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

## Not run: `queue.py clean 2030` (the new CEO, 2026-12-16 ~15:20 UTC)

The CEO wants the guard-rail (~663) and loop (~72) consolidation but the ~791 "Proving set" holds kept (lifting them would hand
those tickets to the stage-dispatch relay being retired; the new deciding PM triages them). `cleanQueue` lifts them whenever the
proving-set file lists none, and listing a ticket there would re-gate pm-task.yml, so the move was not sent. The follow-up, if
the CEO tickets it: a `"lift": false` option on the clean_queue move (queue.py `clean 2030 --keep-holds`) that skips step (3).
No ticket on live was changed by #2030.

## What the system learned

- A pause message can arrive after a zip is merged: the inbox takes a release within a minute and publishes it once its checks
  pass, so "send nothing" after a merge means withdraw on the Releases page; say the state plainly instead of assuming it.
- The zip check blocks on another session's claims that name a release not yet sent (#2031's one-ticket-per-cause-2031); the
  order is the CEO's to name, and the other session releases its claims; never `--allow-pending` a zip that doesn't exist.
- send.py's e2e chain test needs DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD set (a local MariaDB in a session); it fails the
  same 8 checks on the live code (flow r2 stall, flow r3 console reading).
- A rebase conflict in deliveries/README.md is fixed by regenerating it (`deliveries.write_readme()`), not by hand.
