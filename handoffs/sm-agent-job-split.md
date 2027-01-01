# sm-agent-job-split: the agent jobs off main (releases 1 and 2)

Support ticket `sm-agent-job-split` (move 3493, from #562's moves 3485, 3489 and 3494). Builder, session
`session_01CXLi5mE3wsnc2nFSGeWEVQ`, 2027-01-01. Design move 3606; the CTO's Tier 4 Go, move 3609 (release 1 as designed; release
2 on one condition, below). No GitHub setting is changed. A precondition of step 6 in `handoffs/main-by-pr-founder-steps.md`.

## The problem

Six jobs run an agent (`anthropics/claude-code-action`) and held `GITHUB_TOKEN` with `contents: write`: pm-run's triage, review,
deliver and plan; pm-task's task; support-task's task. The agent reads ticket text, which anyone can prompt-inject. A token is
job-scoped, and GitHub's runners give sudo, so anything in the job can reach it. With `id-token: write`, claude-code-action also mints
the Claude app's own installation token, which can write too. Once "main by PR" is on, those jobs' records would also be refused.

## What was built (release 1)

- **records.py, a fourth way, `out`.** An agent job sets `TV_RECORDS_OUT` (`/tmp/tv-records-out`). `checkout.land()` runs today's
  dry run on origin/main (a refusal shows at once), writes the request (the records branch's shape, plus `seq`) as
  `<folder>/<seq>-<id>.json`, prints `queued <id>` and exits 0, as the records way does. The whole command is the request, so a
  command's later writes are folded with it.
- **`records.SCHEMA`** gains `run_record.py record <Work id> <kind>` (its flags; not `batch`, which reads a runner file; not `--local`)
  and support_move.py's done form (`<task> --ticket … --evidence … --session …`). In `out` and in a fold, the done form and a `cannot`
  without `--push` land through `land()` (`support_move.lands_here()`), where a read-only job's local file would reach nobody.
  `run_record.py` joins `records.TOOLS`.
- **The pusher, `records_fold.py --from-dir <folder> --allow <tool:command,…>`.** The requests are taken in seq order. Each is checked
  by the same `problem()` (schema, words, moment), by the job's allow list, and by its file name (`<seq>-<id>.json`, matching its
  contents). Each is rerun with main's code in a clean environment with no token, under the same `records.LANDS` path limit, one commit
  per move with its `Records-Request` trailer, so the pusher is safe twice (`on_main`). A refused request is a decision move on its
  ticket (role "Records fold"), and the rest land. Who a run record names (`QUEUE_AS`, `AS`, `PM_AS`, `GITHUB_WORKFLOW`, `GITHUB_RUN_ID`,
  `GITHUB_ACTIONS`) comes from the pusher's own job environment (the same run), never the request. The records branch's marker is not touched.
- **Its own identity only (Release & QA's No-go, move 3693).** The flags that name who (`--session`, `--ticket`, `--as`, `--role`)
  and a support task's id, or a run record's Work ticket (`@task`, `@work`), must be the job's own. These are given to the pusher as `FOLD_BIND` by a step that
  reads the dispatch (support-task: its call, ticket and task; a plan group: its `QUEUE_AS`, the PM's role, its tickets and #2035),
  never the hand-off. `--gate`, `--verdict`, `--sha` and `--self` are never taken from an agent job. An allow list other than
  `none:none` without `FOLD_BIND` is refused outright. support-task's list dropped `support_move.py record` (no task call ever made
  one), and the plan group's is the plan brief's own four queue.py commands and `run_record.py record`.
- **Two composite actions.** `.github/actions/agent-handoff` puts the requests, the execution file and any named files in one folder
  and uploads it sealed to `LIVE_READ_KEY`. `.github/actions/agent-land` opens it in the pusher and folds it.
- **The jobs.**
  - `support-task.yml`: `start` (our code: the packet, its cannot, and the run's `started` before the session; the packet goes on
    sealed), `task` (the agent) and `land` (the fold with `ALLOW`: `result, cannot, done, record`; the plan pool; the queue ping, last).
  - `pm-run.yml`: `triage` and `triage-land` (the plan pool, the Batch-lane record and dispatch, and the verdict check with main's
    code; `verdicts-<b>` is uploaded from here, so review reads checked verdicts), and `review` and `review-land` (the same for the
    review; `apply` needs `review-land` and reads its `waits`). Their agents make no records (`allow: none:none`: any request is refused and recorded).
  - `plan` calls `.github/workflows/pm-run-plan.yml` per group (the same `max-parallel: 1`). That workflow has three jobs:
    `plan-start` (the take and route records), `plan` (the agent) and `plan-land` (the fold with `queue.py:*, run_record.py:record`,
    then the result on #2035). One group's records land before the next group starts, as before.
  - Each agent job has `permissions: contents: read` only (no `id-token`, `actions` or `pull-requests`), `persist-credentials: false`
    on every checkout, `github_token: ${{ github.token }}` given to claude-code-action (so it mints no Claude-app token), no
    main-writer and no environment. Each pusher job takes main-writer right after its checkout, as every main writer does (#3155).
    The loop guard from #3155 is unchanged.
- **Tests.** `tools/workflow-tests/test_agent_job_split.py`, nine tests:
  - the workflow rules above, release 2's list shrinking only;
  - the agent job pushes nothing;
  - a dry-run refusal writes no request;
  - seven bad requests are refused and recorded, with nothing else landing;
  - the run's names come from the pusher;
  - a forged gate, session, task, ticket, `--as`, role or Work ticket is refused, and an allow list without its identity is refused (3693);
  - each command the jobs use lands the same move as today, in order, safe twice.

  `test_main_writer.py`'s `AGENT_JOBS` is now release 2's two jobs, and a reusable-workflow call is skipped, because its own jobs are
  checked. `test_support_task_ping.py` reads the `land` job, and `test_runs_to_support.py` reads pm-run-plan.yml with pm-run.yml.

## Not proven here

- That claude-code-action@v1 runs with a read-only `github_token` and no `id-token` in these automation calls (a prompt, no PR or issue).
  The first run of each workflow proves it. If it fails, the agent step fails, its records are not made, and the land job records the
  plan pool and the result as a failed call.
- GitHub's expression rules for a matrix over a reusable workflow (`plan`): checked by the YAML tests only, proven on the first pm-run.

## Release 2: the landers (built)

Builder session `session_01CXLi5ktRkFHSgfu8RqxJ1Z`, 2027-01-01 (start move 3776), on `claude/sm-agent-job-split-2`, built on release 1's
head 4e6c3506 (it needs release 1's fold and actions) and rebased onto main once #3164 merges. Under the CTO's condition (move 3609):

- **pm-task.yml**: `gate` (unchanged), `prep` (new, our code, verify only: the Done when's pages and verifier_read.py's own live read,
  which dispatches live-read.yml and records on the ticket, handed to the task job sealed), `task` (the agent: contents read only,
  `persist-credentials: false`, the read-only `github_token`, `TV_RECORDS_OUT`, `CHECKOUT_LOCAL=1`), `land` (new) and `report` (the fold,
  `ALLOW: queue.py:release, queue.py:record, run_record.py:record`, bound to the call's `as` and ticket; the verdict read here from the
  execution file with main's code; the claims given back; the outcome). land.py's merge and checkout.py's release left the agent job.
- **pm-run.yml's deliver** calls `.github/workflows/pm-run-deliver.yml` per group (`max-parallel: 1`, as plan): `deliver-start` (the
  route and the PM's plan records), `deliver` (the agent, as above), `deliver-land`, `deliver-report` (the fold, `ALLOW: queue.py:release,
  run_record.py:record`, bound to the group's QUEUE_AS, the PM's role, its tickets and #2035; the claims; the results on each ticket and #2035).
- **The hand-off.** After the agent, the agent job puts its local branches with commits of their own in a git bundle (main too, when the
  agent committed on it) and the zip send.py wrote, its delivery record and its tests under tools/*-tests/ when uncommitted, in the
  sealed hand-off. Nothing in the agent job pushes.
- **The landers** (`land`, `deliver-land`: our code, GITHUB_TOKEN, `contents: write` and `pull-requests: write`, no main-writer, no
  environment) run `tools/pm-task/handoff_land.py`. The bundle's heads are read first: only `refs/heads/claude/*` and
  `refs/heads/pm-task-*` (git check-ref-format), so a bundle that carries main, HEAD, a tag or any other ref is refused whole and nothing of
  it is pushed. Its commits are fetched into `refs/agent/*` with hooks off and never checked out or run; files are read as blobs. A
  tools-only branch (land.py's rule: tools/, workers/, .github/ but no workflow) is pushed under its own name, never forced, and a PR is
  opened for it (never merged here: release-send's reviewed step merges it on R&Q's Go). A branch with a release (releases/inbox/,
  releases/handover/ or deliveries/) is never pushed: its zip, or the uncommitted one, goes out on `claude/handover-<stem>` made from
  main as `releases/handover/<stem>.zip` and `.json` (ticket from release.json, its `team_ticket` one of the call's own tickets, the
  delivery record's note ending "built on Sync: … UTC", session `session_call<call id>`) with its tests, on a PR for release-send's
  gates. `push()` refuses any destination outside the two prefixes, whoever asks. One zip a call.
- **The call's start** (the PM's condition on #3167, so an agent-built handover passes release-send exactly as a session's): before the
  agent, a job of our code with the writer's token (pm-task's `gate`, deliver's `deliver-start`) runs `handoff_land.py start`. It finds
  the support ticket linked to the call's first Work ticket that has one (support_move.find on main's moves), records the build's start
  there as the call's session (`session_call<call id>`, role "Builder (agent call)", from the dispatch, never the agent's words) and
  outputs its number. The agent's prompt names it as release.json's ticket; the lander hands over only a zip whose release.json names
  it (and whose team_ticket is one of the call's own), with that session in its json. No support ticket linked: no start, and the
  handover is refused, said on the ticket.
- **plan-out bounded** (the CTO's note): `until` at most 8 hours ahead (`PLAN_OUT_MAX_HOURS`), a `resetsAt` that overflows is ignored,
  the why cut to 200 characters, run and step to 40, no other key.
- **Tests.** test_agent_job_split.py 21 (an agent-built handover through release_send's handover_refusals and gates() as a session's, refused without its start; a zip naming another support ticket refused; release 2's list is empty: the generic rules now hold every agent job; the landers write no
  main; the bundle refusals (main, tag, HEAD, another prefix, `..`, `.lock`, `@{`); push refusing other destinations; a tools branch
  opened and never merged; a branch outside tooling or with a workflow refused; a release as a handover PR made from main; an uncommitted
  zip; another ticket's zip or one with no sync time refused; plan-out's bound). test_main_writer (no writing agent job left; the landers
  exempt with why), test_runs_to_support, test_every_upload_sealed, site_setup_test, test_verifier_read_2067 follow the new jobs;
  test_two_pools_2067 and test_plan_slot_2067 (broken by release 1's move of the pool and plan) read triage-land and pm-run-plan.yml.
  refusal_reasons_test.py hangs on main regardless (sm-refusal-test-hang, move 3767): not run.

## Not proven here (release 2)

- The outcome and DecidingPm read "handed over for review: PR #N" where they read "landed on main" before; until a merged handover is
  read back as the ticket's release, an apply call's outcome says it is not landed yet.
- The first pm-task apply and pm-run deliver runs prove the bundle's prerequisites (the land job's full history) and the reusable
  deliver workflow's matrix, as release 1's plan.

## What the system learned

- A job's token is the job's, not a step's: any step can reach it (the runner gives sudo). So "the agent holds no write token" means
  a job of its own, and everything after the agent in that job is untrusted too (it could have edited the tools it runs). The checks of the agent's output
  (verdicts, review) belong in the pusher, with main's code.
- claude-code-action with `id-token: write` and no `github_token` mints the Claude app's installation token, which can write. An agent
  job gives it the job's read-only token instead.
- A matrix with `max-parallel: 1` can't be split into three matrix jobs without losing its order (GitHub runs every entry of one job
  before the next job). A reusable workflow called per entry keeps each entry's jobs together.
- Release 2: a lander that merges is a way round review. Handing over is the pusher's whole job: branches under two prefixes, a
  release on a PR, and the gates judge it. An agent's bundle is read as refs first, fetched into a namespace nobody runs, and pushed
  only by a function that refuses every other destination.
- Release 2: a workflow only ever called (workflow_call) has no run of its own for run-failures.yml to watch; its caller's run is watched.
