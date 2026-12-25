# #2540 + #2541: preflight runs release-send's checks; live-read reads the site share (built, 2026-12-25)

**Release:** docs-repo tooling, one PR on branch `claude/2540-2541-preflight-site-share`. No site zip. Plan: `2540-plan.md` r1. Made by queue moves
22691 and 22692, expedited (0184 §8). Gates: start (22702, 22703), ADR Go with conditions (22715, 22716; all met), design notpage (22709, 22710),
Planning Go (the session manager), Build: #2540 Go (22725), #2541 No-go r1 (22726): the page ran `readSiteShare`'s source without its module's `ENDPOINT`, fixed in r2 with a test that runs the source alone; Tier 4 Go (the CTO) on r1, asked again on r2.

## What it does
- **#2540:** `send.py --check-only` runs `main()` as release-send's send job does, through the guard, the named tests and the chain test. It stops
  before the claims, with no mirror put-back, zip check, delivery record or inbox copy. It is refused with `--door-only`.
  `release_send.preflight()` runs it on the handover zip after `handover_refusals()`, using the handover json's flags (`send_args()`, which
  cmd_send and door now use too) and cmd_send's environment. A refusal reads `send.py (<code>): <send.py's words>`. The mirror is `--mirror`,
  else `$TV_MIRROR`, else `../traverse-3way-sync`. If none is found, that's a refusal, never a pass. `--no-door` runs the pre-door checks
  only and says it's not a pass. The git-push hook keeps `door=False` (its 8 seconds; ADR condition 3).
- **#2541:** `live-read.yml` gets `read=site-share` and `hours` (default 1, 1–720, checked in the workflow and in `live-read-site-share.mjs`). As the
  test Executive, in the signed-in page, it does a GET of `/api/site-share.php?hours=N`. It writes `site-share.json` and a `::notice` with the counts. With
  `to_log` it also prints the JSON between `=== SITE-SHARE BEGIN/END ===` as `SITESHAREB64` lines (decode them; GitHub masks the JSON secret's `{` runs, #151).
  A non-200 or non-JSON answer is `::error::` and exit 1. Registry: `check-tools.json`.
  **This replaces 2534-build.md's route** (the check-in reading it through option verify). The session manager has been told. The check-in's prompt
  is theirs to change: `gh workflow`-dispatch `live-read.yml` with `read=site-share hours=1`, and delete the run's log after reading if `to_log` was set.
- Tests: `tools/release-tests/preflight-parity-test.py` (7: the AST order of send.py's refusals vs the stop; 13 refusal codes, each refused by the send job
  and by preflight with the same code; a clean zip passes and leaves the mirror untouched; no mirror; check-only plus door-only).
  `tools/release-tests/live-read-site-share-test.py` (5). `release-send-refusal-test.py` was updated for `door=False`/`--no-door` (17 pass).

## Open
- Codes made at or after the claims (the zip check's own, delivery-log, team-ticket's fence) stay with `zipcheck.py`, which preflight's pass line names.
  It holds claims, so it doesn't run inside preflight.
- The named tests run inside preflight, as the send job runs them, so a slow test makes preflight slow.
- Release & QA's should-fixes: `--no-door` exits 0 (it prints that it isn't a pass); preflight runs the branch's send.py where the send job runs main's. stderr and stdout are now read together.
- Not run against the live site: the site-share read needs a dispatch once merged.

## What the system learned
- **A function sent into a page by `toString()` loses its module.** Test it the way the page runs it (eval of its source alone), not by import.
- **Parity by construction beats parity by list.** Two callers of "the same checks" drift. One code path (`send.py --check-only`, `send_args()`)
  with an AST test of where it stops catches a new refusal added after the stop.
- **A test the ticket's Done-when names is run by send.py itself.** A parity test that builds a clean zip for that ticket gets run inside its own
  named-test step. Guard against the recursion (an env flag) and give `unittest.main` its own argv.
