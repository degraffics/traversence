# #2067 r6i: the verify's judging step on the Batch lane: design and what a fresh builder needs (hand-off, 2026-12-18)

Not built. The builder (session_01CXLi5kBdZvaRs23jnFrHST) reached its context limit after r6e to r6h (releases: #739 live for r6h) and hands this off before touching code.
Read first: handoffs/2067-r6h-gap-parks-verify.md, TaskCall.php `start` (the lane choice, ~l.1280-1335), `viaBatch`, `parseBatchAnswer`, `applyBatchAnswer`,
BatchFeeder.php, UsageMeter::BATCH_KINDS, `.github/workflows/pm-task.yml` (the verify job: live read, named tests, the session, `outcome.py`).

## What exists
- The Batch lane runs only thinking-only kinds (`UsageMeter::BATCH_KINDS = scope, approve`; `BatchFeeder::KINDS` adds `draft`): `TaskCall::viaBatch` submits one job (`BatchRun::submitTask`, name `site:task-<call>`),
  the answer comes back in `BatchRun::finish` and is applied as the records a session would have written (`parseBatchAnswer`: GOAL, DONE WHEN, DECISIONS, QUESTION, DECISION, RESULT).
- A verify is a session call (`KINDS['verify']`): pm-task.yml reads the live site, runs the Done when's named tests (needs MariaDB, pytest), and a Claude session judges and ends "RESULT: pass|fail|unread".

## Design
1. **Split the verify into two steps on one call name.** (a) *Evidence* stays on the plan: the job's live read + named tests run as now, with the Claude step skipped (no session); it posts one
   record "Evidence of call <call>: <digest>" (pages read with their words, each test's pass/fail line, not-read items) and ends the job. (b) *Judging* goes to the Batch lane: a new thinking-only kind
   `judge` (add to `UsageMeter::BATCH_KINDS`, `TaskCall::KINDS`, `BatchFeeder::KINDS`) whose prompt is the Done when (clauses numbered) and the evidence record; its answer is `RESULT: done|failed|unread — <per-clause lines>`.
2. **Apply through the existing readers.** The answer ends as `TaskCall::outcome(..., 'Task call <call>: done|failed|unread · <line>')` as the verifier's outcome, so r6b/r6d/r6h read it unchanged: `doneUnshown`, `passHeld`, `onVerifyUnread`, the live-read gap.
   A clause the evidence doesn't show is `unread`, never a pass (r6d).
3. **Fall back to the session** when the Batch lane holds (`BatchFeeder::why`): the same path as today, so nothing waits on the promotional balance.
4. **Independence:** the batch judge is a different model call from the builder; keep the independent-verifier rule (r6d `independentFail`) as is.

## Cost and the risk
- Saves the Claude session's plan usage per verify (the judging turns); the live read and tests stay on the plan, as the CEO/PM asked (move 18748 c).
- Risks to test (named tests, each failing on live): evidence larger than a job's `files` limit (digest, not raw); a verify whose evidence post is lost (the call must end `call-lost`, not hang); answer that names no RESULT (-> `unread`, not a pass);
  `Corrections::reverify` and the r6h gap still refuse a verify while a gap is open (start() runs first).
- Needs: pm-task.yml change (a verify with `JUDGE=batch` skips the session step and posts the evidence), TaskCall (the split in `start`, `applyBatchAnswer` for `judge`), a DB test like `tools/deciding-pm-tests/r6h_2067_db.php`
  (MariaDB: `apt-get update && apt-get install -y mariadb-server`; users `tv/tv` and `t/t`; `DB_HOST=127.0.0.1 DB_USERNAME=tv DB_PASSWORD=tv DB_DATABASE=lv_main` for send.py's e2e chain test), FAQ entry, one site release. Check `corrections-2.zip`'s claim on Corrections.php (not needed here).
- r6j (move 18773, live-read saves the ticket's thread, page steps from the Done when, planning refuses an unreachable clause) is a separate release; its thread read closes #139's and #2144's gaps.

## What the system learned
- A change to a lane needs its reader read first: r6g's "asked" on a verify looked benign and was a counted failure on the one reader that mattered (fixed in r6h); the judge split changes the same reader again.
- A session near its context limit should hand off a design, not start a release it can't finish: r6i touches the pm-task job, TaskCall and a new batch kind at once.
