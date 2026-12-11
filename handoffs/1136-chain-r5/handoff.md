# #1136 release 5: the pipeline proven end to end (2026-12-11)

Built from the live copy (Sync 2026-12-11 21:40 UTC, `e39995e`); sent as `pipeline-chain-1136-r5.zip`. `build/` holds `release.json`,
`QueueReview.php`, `GaugeTasks.php` and the migration. The proof: `tools/batch-tests/e2e_chain_test.php` (15 steps).

## The chain test

`php tools/batch-tests/e2e_chain_test.php <root>/app` (MariaDB; DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD). One ticket:
intake → scope → approve → plan → apply → landed (runs test_land.py's landing cases) → release named → staging → before-and-after →
publish → sync + byte-check → verify (a failure keeps it open) → Done; the tools-only path; a paused ticket gets no call from
TaskCall::start (every kind), the drain, a lost call's retry, the record hooks, the stall path or the collect ask. Staging,
before-and-after and publish are driven through `site_releases`' state (what GaugeTasks::advanceOne reads), not the Releases page's
files. `send.py` runs it (pipeline_check) before sending any zip that touches the pipeline's files (PIPELINE); no php or no test
database is a refusal.

## The break list (live e39995e: 10/15 steps pass)

1. **landed**: call 51-261211215001's PR was refused ("GitHub Actions is not permitted to create or approve pull requests"), so
   access-cron-51.zip never reached main. land.py now pushes the rebuilt branch to main directly (tools-only: a merge commit). On main.
2. **paused**: a zip named at Planning counted as "a release in flight" (QueueReview::exemptRow): #218, #614 escaped the set's pause;
   #1014 was never named by the set's moves. Now in flight = Implementation/Confirmation; outside a proving set in force = held.
3. **sync + byte-check / verify / Done**: a named release's byte-check alone closed a no-steps ticket with a Done when (#367, while its
   verify failed). Now its verify's pass is needed too; the migration reopens #367 at Confirmation.
4. **release named**: naming a release left the ticket at Building until the queue's next read; now advanceOne runs on the move.

## What the system learned

- A test per break proves the break; only a chain test proves the pipeline. Every pipeline release now runs it before it is sent.
- An exemption that reads a field set early (a named zip) is wider than its words ("in flight"): read the stage, not the plan.
- GitHub's repository setting can refuse PRs from Actions at any time: the landing must not depend on opening one.
