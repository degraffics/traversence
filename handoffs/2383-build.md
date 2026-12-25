# #2383 build: gated releases go out without a person

Ticket #2383 (move 21132). Planning Go: move 21166 (PM), on plan r3 (move 21165). The plan is the PM's option (c) (move 21159), with the ADR manager's r2 conditions (21163) and the CTO's r2 conditions (21164).

## What this build adds (machinery only, no site page, so no design gate)

| Done-when | What | Check |
|---|---|---|
| 1 (rewritten in 21159) | `.github/workflows/release-send.yml` and `tools/page-audit/release_send.py`. A builder hands a release over on a claude/ PR as `releases/handover/<stem>.zip` and `<stem>.json` (`ticket`, `note`, `session`, plus optional `drops`, `callers_checked`, `allow_pending`, `team_ticket`). The workflow runs send.py's door, holding MIRROR_READ_TOKEN. It merges the PR through `land.py` (head sha pinned) once every gate on the ticket is Go. | `tools/workflow-tests/release_send_test.py`, `tools/rules-tests/test_session_hooks.py` (ReleaseSendOnly) |
| 2 | `tools/test-db.json` (committed, loopback only), `tools/test-db.local.json` (gitignored), `tools/page-audit/testdb.py`, `tools/test-db.php`. Precedence is env, then the local file, then the committed file, one group at a time. send.py's chain test and donewhen's named tests use them, and so do the 30 support-step5 PHP tests. The never-matching `MYSQL_TEST_DSN=*` allow rule is removed. | `tools/workflow-tests/test_db_config_test.py` |
| 3 | Gates come from the git history of `releases/queue-moves.json`, latest record per gate. Recorded with `queue.py record <id> decision --gate planning\|adr\|build\|tier4 --verdict go\|nogo [--sha <zip sha256>]`. Design gates come from DesignGate's own records (approve/notpage). Build and Tier 4 must cite the zip's sha256. Planning and Tier 4 must come from a session other than the builder's. Tier 4 is required only when the release is high-risk: data_reason, drops, a migration, a send.py PIPELINE file, or release.json `high_risk`. | `tools/workflow-tests/gates_test.py` (fixtures: #2379's gates re-recorded with the new fields) |
| 4 (live) | `tools/page-audit/no_person.py <ticket>`: release-send's "Sent and merged by code" record, `merged_by` github-actions[bot], the Live byte-checked record, and the session manager's record "no person: 0 permission_response events in <session>". | the first release through the workflow |

## The way back

`releases/rules.json` `session_hooks.release_send_only` is **false** in this build. While it is false, sessions still send as before, and the hook's new refusals and handover start text stay off. The session manager flips it to true once the first release through release-send.yml is Live; setting it back to false undoes it. A merged release is withdrawn on staging, or reverted by a PR.

## r2 (after the Build reviews: Release & QA No-go 21181, CTO No-go 21182)

- **The builder is the session that started the build.** The handover's session must have recorded a `start` on the ticket (`builder_problem`).
- **adr is no longer a required gate.** Plan r3 (7) requires planning, build and tier4; adr is still recorded.
- **Gate roles are checked.** A build Go must be the Release & QA Engineering Lead's, and a tier4 Go must name an executive role.
- **The workflow is three jobs.**
  - `pick` runs main's code with write access: it reads the gates and records refusals.
  - `send` is read only: the PR's tests run there, and no write token exists in that job.
  - `land` runs main's code with write access. It takes the handover facts from pick's artifact, and only send's verdict markers and send.py's three outputs, as files.
- **A sent-but-unmerged PR is found again.** release-send's own commit carries `Handover: {json}` and lands on the next run, so it is never stranded.
- **A refused head is skipped** until a new push. *(#2448, CTO Tier 4, 2026-12-25: a merge refused only for a passing reason gets one automatic retry, with no push, on a later run: GitHub's head read lagging the head this workflow just pushed, or main moving between the verify and the merge. `land.py` `PASSING`; the retry is recorded by the zip's sha256 before it is sent. However that retry ends, killed or refused, the head it leaves waits for a push, past the 6-hour trim too, and the ticket asks the session manager.)*
- **`land()` takes the PR number** rather than looking it up, and **refuses before any rebuild if the head moved** after verification.
- **The hook also refuses a session's `land.py`**, plus `./send.py`, `env python3 …` and `python3 -B -I …`. Its refusal text follows the switch.
- **New tests:** put_outputs (lease on the verified head) and the sent-PR recovery.

## r3 (after the Build reviews r2: Release & QA No-go 21189, CTO No-go 21190)

- **The land job checks the zip before committing.** It refuses an inbox zip whose sha256 isn't the gated zip's, and re-reads the gates before pushing, so a No-go recorded during the send stops it.
- **`land.rebuild()` leases on the verified head** (`lease=`). A rebuilt head is marked too, so it is never stranded.
- **Still untested:** `cmd_send`, `claims_on_main` and a successful `cmd_land` end to end. They need send.py, the mirror and the GitHub seam together.

## r4 (after the r3 reviews: Release & QA No-go 21193, CTO No-go 21195)

- **No "already sent" trust at all.** Any workflow's token makes github-actions[bot] statuses, so r3's mark was forgeable; it is removed. A PR whose pair was already replaced by send.py's outputs is sent again, through send.py's whole door, from main's tree (its delivery record is on the branch only), and every gate and the PR-files rule apply. A forged "sent" commit gains nothing but a fresh send.
- **The recovery reads only this PR's own commits** (`origin/main..head`), never main's history. `land.rebuild()` carries the Handover line into its rebuild commit.
- **Since #2397** a refusal's log and record are built from reason codes, never from send.py's output, and the `refused` marker carries those reasons (20,000 characters, checked again by land). See `handoffs/2397-refusal-reasons-plan.md`.
- **Dedupe window:** the refused-head skip reads the 6-hour trimmed queue file, so after the trim a refused head is tried and recorded again (one setup every 6 hours, not every run). Stated, not fixed.
- **An unmerged resend is skipped until someone pushes, or until the 6-hour trim** of the queue file (then it is tried once more), but for #2448's one retry above. Its "sent, not merged" record is keyed `release-send <head12>` on the last head this run pushed itself (its outputs, or land's rebuild), never a head someone else pushed meanwhile (CTO r5). `cmd_land` is tested with its seams stood in for these cases: the key, the skip, a marker other than "now", a swapped zip, and landed. The resend commit is made with `--allow-empty`, so identical outputs never crash it. Release & QA r4 found this retry loop.
- **Untested end to end** (Done-when 4's first live release is the proof): `cmd_send`, `claims_on_main`, `cmd_land` against real git and GitHub, the gate re-read, the rebuild carrying the Handover line, and the forged-commit case run through `cmd_next` (its test only reads the source).

## r7–r8

- **`land()` merges and keys only the sha its own rebuild pushed** (`rebuild(pushed=)`), never a tip fetched afterwards (CTO r6). `test_land`'s `test_a_push_right_after_a_pinned_rebuild_is_never_merged_or_keyed` pushes inside that window. It fails when `expect` comes from `pushed_tip()` again, so it is mutation-checked (Release & QA r7).
- **An unmerged PR's next step:** a new push that touches `releases/handover/` is tried at once; any other is tried at the next 15-minute run.

## r9 (Tier 4 No-go, move 21224: three must-fixes)

1. **The land job runs send.py's data-only door itself** (`send.py --door-only`), with main's code, on pick's sha-checked copy of the zip. That covers the package gate, the map and failure checks, guard's static checks and the zip check (`--no-service-defs`). It also takes the claims (main's checkout.py) and writes the delivery record and the inbox copy (main's deliveries.py). From the send job it takes only the verdict marker. The PR's tests and map are laid over as files, never run in land. `claims_on_main` is removed.
2. **`high_risk()` reads `TeamRunner::TERRITORIES` from the mirror** (`territories()`), matching its paths and libs against the zip's paths. It also counts a zip touching the SERVICE_DEFS files (their php check isn't run on a handover). Land recomputes it and refuses when the Tier 4 gate is missing. Only mission and deadlock stay self-declared.
3. **Gates come only from identified makers.** Planning, build and Tier 4 count only from a move whose session names a `session_` id or a pm-run run id. queue.py refuses an `--as`/`QUEUE_AS` that names a `session_` id other than `CLAUDE_CODE_REMOTE_SESSION_ID`: a session may act as another role, never as another session.

**r10 (CTO r9 No-go, move 21230):**
- `parse_territories()` reads each territory's libs and paths with PHP comments stripped, so an apostrophe in a comment can't flip the quotes. It is tested on the shipped constant, from the copy in `handoffs/team-wave-4/build`.
- `in_territory()` maps site routes to `website/` and `trvgo/`, admin routes to `app/admin/`, and `/api/` to website and app.
- An unreadable constant, or one missing any of the five territories, fails closed and counts as high-risk.
- pick reads the mirror's TeamRunner.php (sparse checkout), so a high-risk handover waits there for its Tier 4.
- land's gate refusal is keyed on the head.
- queue.py also refuses a session naming a pm-run id.

Follow-ups ticketed (see the ticket's records): the site keeps gate/verdict/sha (QueueDispatch drops them); gate records attested by a workflow; the hook reads the PR's files for `gh pr merge`. Jason's recommended branch ruleset (no force push or deletion on main) is in move 21224.

## Done-when 4 (live)

#2380's release went from handover to live with no person approving a step:
- PR #2881 was sent and merged by release-send.yml at 20:01:06 and 20:01:15 UTC, merged_by github-actions[bot] (moves 21305, 21306).
- It went Live as release #847, byte-checked (commit f73fb9f).
- The session manager's read found 0 permission_response events in the builder session (move 21308).

`no_person.py 2380` now reads the Live byte-check from main's commit "Delivery <stem>: live (release #N, byte-checked)", which is how the sync writes it; it isn't a ticket move. The check holds. `release_send_only` is set to true after that run. The way back is false.

## Known limits (for the Tier 4 session, move 21166)

- **Not done (CTO M9):** nobody has read QueueDispatch on the mirror, so it is unknown how the site keeps the new record keys `gate`, `verdict` and `sha`. The Go/No-go words are also in each body. For the Tier 4 session.
- **High-risk detection** (since r9–r10) is read from code: data_reason, drops, migrations, the send.py PIPELINE, the SERVICE_DEFS files, and TeamRunner::TERRITORIES from the mirror (fails closed when unreadable). Only the mission and deadlock territories stay declared in release.json.
- **The send job's named tests can be forged** by a PR's own test code. Since r9 everything else in send.py's door runs again in land with main's code (`--door-only`, allowed only in GitHub Actions); the staging look re-runs the named tests (Tier 4 accepted this, move 21224).
- **Background processes in the send job:** a process a PR test leaves running could rewrite the send job's verdict files (`sent`/`refused` and the three outputs) before the artifact upload. Land re-checks the zip's sha, the gates and the claims, but not send.py's door itself (zip check, named tests). Options: run the named tests isolated (another user or a container), or accept it as stated. CTO r4.
- **Hook gap:** `gh pr merge <n>` from a checkout that isn't the release branch still passes, because the hook reads only the local branch diff (15 s, fails open).
- **Stopping the workflow** takes `gh workflow disable release-send.yml`. `release_send_only` is the sessions' side only.
- **Root-only local MariaDB:** send.py's chain test now fills DB_USERNAME/DB_PASSWORD as tv/tv. A session whose local database has only root writes `tools/test-db.local.json`.
- **Pre-existing:** `tools/support-step5-tests/engine_child.php` connects with an empty password, so engine.php can't pass under tv/tv.


- **The PR's named tests run in the send job, which has the private mirror on disk** and is read only, with no write token. That job is thrown away afterwards; its `sent` artifact (path `ho/`, one day, public) and its logs are writable by those tests. A malicious test could therefore print mirror files into them, or forge send.py's verdict. The land job refuses an inbox zip whose sha256 isn't the gated zip's. This is the same exposure as beforeafter.yml today, limited to same-repo claude/ authors.
- **Conventions until Tier 4 rules:** `queue.py --as` / `QUEUE_AS` lets any session record under any session id and role. The builder check, the rule that Planning and Tier 4 come from another session, and the build-role check all rest on those self-written fields.
- main has no branch protection, so the session hook is the only fence.
- This ticket's own PR changes `.github/`, so the workflow token can't merge it. It is merged once, the old way.
- The gate check doesn't cross-check that the site applied a gate move rather than refused it.
- **Not run:** the support-step5 tests with no environment set. There is no site mirror in these sessions; MariaDB itself ran in the Release & QA r1 review, and `test-db.php` connected with no env set. They run in CI under site-test-setup.

## What the system learned

- An env-prefixed command (`MYSQL_TEST_DSN='…;…' python3 …`) never matches a `Bash(VAR=* cmd *)` allow rule when the value holds `;`, because the shell reads it as two commands. Config belongs in a file the tool reads.
- `degraffics/traversence` is public. Any workflow export (artifact, log, ref) of the private mirror publishes it, so a mirror-read workflow is not a read-only path.
- This session's proxy refuses artifact downloads (blob.core.windows.net).
- A one-repo cloud session reads `.claude/settings.json`: its SessionStart hook ran here, and `queue.py record` ran with no prompt.
- `git log -G` on the queue file finds a ticket's moves after the 6-hour trim, as long as each move is appended (as queue.py does).
- A commit status or check made by `github-actions[bot]` proves nothing about which workflow made it: every workflow run's token creates as that bot, including a workflow a writer pushes on another branch. State that can be forged is never trusted; the safe design is to re-do the work (r4: a recovered PR is sent again through the whole door).
- Anything that runs a PR's code in a job can rewrite the tools that run after it in that job. Only a separate job running main's code, with the facts it needs taken from a job that ran no PR code, can trust its own checks (r2 three jobs; r9 land re-runs `send.py --door-only`).
- A refused head that is re-tried on every event loops for ever unless its refusal is keyed to that head, and only to a head the workflow itself pushed (r5–r7).
- A fetched tip is not the sha a run pushed: someone can push in between. Pin every merge and every key to the sha the run produced (`rebuild(pushed=)`, r7), and prove the race with a test that pushes inside that window, mutation-checked (r8).
- Parsing a PHP constant by quotes alone breaks on an apostrophe in a comment. Strip comments, read per key, test on the shipped file, and fail closed when it can't be read (r10).
- The sync's Live byte-check is a commit on main ("Delivery <stem>: live (release #N, byte-checked)"), not a ticket move. A check that reads only the queue never sees it (Done-when 4).
- A GitHub concurrency group keeps one pending run; newer pending runs cancel older pending ones. Every run must therefore scan all the work, never only its own event's.
- Reviewers run as subagents of the builder share its session id, so "never the builder" rests on the role label. The Tier 4 review from a separate session found three must-fixes the in-session reviews missed (move 21224).
- The rules check fails on every PR today on two quoted moves trimmed out of the queue file. That is a standing fault, ticketed as move 21318.

## End

#2383 is complete. All four Done-when items hold:
- Done-when 1–3 are in `main` through PR #2874 (8cfebac).
- Done-when 4 was shown live by #2380 (release #847).
- `release_send_only` is on (PR #2883, 0bce73c).

Follow-ups: moves 21226, 21227, 21228, 21237 and 21318. This session held no claims (`checkout.py release`: 0).
