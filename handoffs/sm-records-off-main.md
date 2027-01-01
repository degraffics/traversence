# sm-records-off-main: the sessions' records off direct pushes to main (design note, Part 1)

Support ticket `sm-records-off-main` (move 2666; the CTO's step (3) in move 2664; routed in 2667). Builder, session
`session_01CXLi5m9cK7WazGm7KMwTRz`, 2027-01-01. The design came first. The owner said go for C on 2027-01-01, and the build
is in §4. No GitHub setting is changed.

## 1. Every writer to main today

Read with `git log origin/main --first-parent --since=2026-12-25` (7,013 commits) and with GitHub's push record,
`gh api repos/degraffics/traversence/activity?ref=refs/heads/main` (its last 300 events, 2027-01-01). A ruleset's bypass
list matches the **pusher**, not the commit's author name, so the second read is the one that counts.

| Commit author (git) | Commits since 12-25 | Who pushes it (activity API) | What it writes | From |
|---|---|---|---|---|
| `Claude <noreply@anthropic.com>` | 3,248 | **degraffics** (User) | only `releases/support-moves.json` (1,396), `releases/queue-moves.json` (1,216), `releases/checkouts.json` (636) | sessions: `support_move.py`, `queue.py` (`commit()`), `checkout.py`, all via `checkout.commit_to_main()`, pushed through the session git proxy |
| `Traversence.com <jason@degraffics.com>` (committer the same) | 1,485 | **degraffics** (User) | `releases/…` (support numbers, release jobs), `deliveries/…`, `releases/inbox/` deletes, ADR saves | the live site: `DocsRepo` (contents API) with `GITHUB_DOCS_TOKEN`, a fine-grained PAT owned by degraffics |
| `Traversence.com`, committer `GitHub` | 86 direct + 34 merges | degraffics (`pr_merge`) | PR merges (squash and merge commits) | sessions merging their own approved PRs (R19) and Jason in the web UI, same account |
| `Support task call` / `claude[bot]` | 638 / 637 | **github-actions[bot]** | support-moves.json (task started, done, nogo, cannot), plan pool, checkouts | `support-task.yml` (its `claude-code-action` step writes, the job's `GITHUB_TOKEN` pushes) |
| `release-send` | 378 | github-actions[bot] | queue/support moves (refusals), claims, merges of handover PRs | `release-send.yml` pick and land |
| `github-actions[bot]`, committer `GitHub` | 101 merges | github-actions[bot] | handover PR merges | `release-send.yml` land, `release_send.py reviewed` |
| `gauge-requests`, `site-checks`, `support-live-read`, `claims-on-live`, `search-probe`, `Failed runs`, `PM run`, `pm-task`, `before-after`, `site-audit`, `Outside heartbeat`, `lexicon` | 299, 29, 38, 27, 7, 6, … | github-actions[bot] | their results and records | the workflows of the same names (each `contents: write`) |

No other writer: the 3-way sync writes `degraffics/traverse-3way-sync`, never this repository (the site only dispatches
its workflow there, with `GITHUB_SYNC_TOKEN`). `claude.yml` holds `contents: write` through the Claude app, but pushed
nothing to main in the window read.

**The finding that changes the plan in 2664:** the sessions do **not** push as the Claude app. Through the session git
proxy their pushes arrive as **degraffics**, the same account as the live site's PAT and as Jason. So "bypass the site's
token, never the Claude app" can't be written as a ruleset: any bypass that lets the site through (the account, or the
Repository admin role it holds) lets every session through too, and the ruleset stops nothing.

## 2. The bypass list

| Writer | On the bypass list? | Why |
|---|---|---|
| GitHub Actions (github-actions[bot], the Actions app) | **Yes** | 15 workflows record on main directly (table above), release-send among them. Through a PR each would lose its order and speed. |
| The live site | **Yes, but only under its own identity** | The site writes release records, support numbers, deliveries and inbox deletes, and the queue's loop depends on them. Today it pushes as degraffics, which can't be listed without listing the sessions. First it needs its own identity: a GitHub App for the site, installed only on this repository with Contents read and write (DocsRepo mints an installation token from the app's key in `.env`; no other call changes), or, second best, a deploy key, which would mean git over SSH from Bluehost. The Founder creates it (a Tier 5 setting), then a site release. |
| Claude sessions (degraffics through the proxy) | **No** | That's the point of the ruleset. Their records move off main (below). Their PR merges still work with 0 approvals. |
| claude[bot] (support-task's agent, claude.yml) | No (nothing needed) | Its main writes are pushed by the job's `GITHUB_TOKEN`, so Actions covers them. |
| Jason, the degraffics account, the Repository admin role | **No** | Listing either would let the sessions back in. Jason's own changes go through PRs like everyone's (the Founder's call). |
| The 3-way sync | Not needed | It never writes to this repository. |

A risk the CTO should weigh, not this ticket's: with Actions on the bypass list, a workflow that a `claude/` branch
edits runs from that branch on its own `pull_request` and gets a write token, so it could push to main as github-actions.
Setting the repository's default workflow permissions to read narrows this, but doesn't close it.

## 3. Options for the sessions' records

The records this covers are only the three files the sessions write: `support-moves.json`, `queue-moves.json` and
`checkouts.json`. Every option must keep each move's content and order, the rule that `n` is taken on main's copy and
never reused, the append-only rule, and main's git history of one commit per move. That history matters because
`release_send.py` finds gates with `git log -G` on queue-moves.json, and `support_gates.py` reads support-moves.json on
main.

**A. The site's API commits them.** A session POSTs the move to a new site endpoint, and the site commits it as itself.
- Against: every session record becomes a mutating request to the live site, which the session hook (`align.py pre`) refuses today. Sessions
  would need a site credential, a new secret. Bluehost's bot check and ModSecurity (R32) stand in the path. A site outage
  stops every record, and 0184 §8 makes the site the thing being watched, so the watcher shouldn't depend on it. It also
  still needs the site's own identity (§2). **Not recommended.**

**B. A records branch that main doesn't protect, and the readers read it.** The three files live on `records`, not main.
- Against: every reader moves to the branch: release_send's and support_gates' git-history reads, `queue.py`'s `n`,
  `pm-run.yml`, `align.py`, zipcheck's in-flight claims, `session_tell.py`, the release-send and queue-ping triggers, and
  the site's `fromGit` (a site release). Actions' 15 writers must move too, or the same file forks into two copies with
  two sets of `n`. It has the biggest blast radius, and main stops being the one copy (R2). **Not recommended.**

**C. A records branch, folded into main by a workflow as github-actions. (Recommended.)**
- A session's tool (through `checkout.commit_to_main`, the one function all three already use) first runs the same
  apply function against `origin/main`, as a dry run. A refusal is shown at once, as today. It then pushes one new file to
  the unprotected branch `records`: `records/<session>/<utc stamp>-<rand>.json`. The file carries the target file, the
  apply call and its arguments, the session and the moment (`at`, so the move keeps the session's time). It is only ever
  added, never edited, so two sessions never conflict, and a fast-forward retry is all a race needs (as today).
- A new `records-fold.yml` (on push to `records`, one concurrency group, never cancelled, `contents: write`,
  `actions: write`) runs a new `tools/page-audit/records_fold.py` with main's code. It takes each request not yet folded,
  in the branch's commit order. It applies it with the same apply function on main's copy, which takes `n` there. It
  writes **one commit per move** with today's message, pushes to main with the usual retry, and records the last folded
  request in `releases/records-folded.json` so each request is folded once (safe twice). A request refused at fold time
  (main moved) becomes a `decision` move on the same ticket naming the request and the reason, so it's never silently
  lost. The request files stay on `records`. The branch's own ruleset (non-fast-forward, no deletion) is a Founder
  option: add `records` to the targets of ruleset 30449394.
- The session's tool then waits for its move to land on main. This is a real check, not a timer (R38): it fetches main
  until the fold's commit with its request id is there, about 30–60 s, at most 120 s. Then it prints `move <n>` as today.
  Past 120 s it prints `queued <request id>` and exits 0, and the fold still lands it.
- Actions' writers don't change: they still write main directly as github-actions. In Actions, `commit_to_main` keeps
  today's path, keyed on `GITHUB_ACTIONS`.

### What C changes, reader by reader

| Reader | Change |
|---|---|
| `release-send.yml` / `release_send.py` / `support_gates.py` | **No reader change**: gates stay on main, one commit per move, with the same `session` field for the "not the builder's own session" check. One change to the trigger: pushes made with `GITHUB_TOKEN` start no workflow, so the fold dispatches `release-send.yml` (it already has `workflow_dispatch`) after each push. The 15-minute schedule stays as the fallback. |
| `queue-ping.yml` and the site's `fromGit` (queue-pull.php) | No change to the site. The fold dispatches `queue-ping.yml`, or pings `queue-pull.php` itself as `support-task.yml` does, because its push starts no workflow. |
| `live-read.yml`, `support-live-read.yml` | None: live-read is read-only and dispatched through the Actions API (a ruleset doesn't touch it), and support-live-read records as github-actions. |
| `checkout.py` claims and zipcheck's in-flight check | A claim is on main once folded. R10's "claim before writing" now waits for the fold (the wait above). |
| `tools/session-hooks/align.py` | `stop` also counts the session's requests on `origin/records` not yet folded as records on the ticket. `pre` already refuses a raw `git push` to anything but a `claude/` branch, so `records` is reached only through the tools. |
| `pm-run.yml`, `pm-task.yml`, `session_tell.py`, `claims-on-live.yml`, `ticket.py`, `lock.py` | None: they read main, and they write as github-actions. |
| Every other reader of `releases/*.json` (the site, gauges, the board) | None: main still holds every record, in the fold's order. |

Tests (Build): `records_fold.py` folds in order and takes `n` on main. It's safe twice (the marker). It turns a
fold-time refusal into a move. It writes one commit per move. A session's tool refuses in the dry run as today. The wait
prints `move <n>`, or `queued` on its limit. `commit_to_main` under `GITHUB_ACTIONS` is unchanged. `align.py stop` counts a
pending request. Existing `test_checkout*.py`, `test_claims_*`, `refusal_reasons_test.py` and the release-send tests
pass unchanged.

**Order of switching on.** (1) C is built and live, and the sessions' records land through the fold. (2) The site gets
its own identity (the Founder's app, then a site release to `DocsRepo`). (3) Only then the Founder adds "main by PR"
with its bypass list set to the Actions app and the site's app. Undo for (1): `commit_to_main`'s records path would be switched
by `releases/rules.json` (`session_hooks.records_fold`), so false sends the sessions back to main directly.

## 4. What was built (the owner's go for C)

- `tools/page-audit/records.py`: the three ways (`mode()`: fold, main, records), the request, the wait (real, at most 120 s,
  then `queued <id>`, exit 0) and `now()` (TV_RECORD_AT, so a folded move keeps the session's moment).
- `tools/page-audit/checkout.py` `land()`: `commit_to_main` and `queue.py`'s `commit_switch` go through it. The direct path
  is today's code. `support_move.py` and `queue.add` stamp `at` with `records.now()`.
- `tools/page-audit/records_fold.py` and `.github/workflows/records-fold.yml`: each request is rerun with main's code, a clean
  environment and no token. The push's token is given to the push alone. One commit per move carries a `Records-Request`
  trailer, and the marker rides in the request's last commit. It is safe twice. A refusal becomes a decision move (role
  "Records fold") on the ticket the request names, else on this ticket. After a landing it dispatches release-send.yml and
  queue-ping.yml.
- `releases/rules.json` `session_hooks.records_fold: false`. **Off in this PR.** Turning it on is a one-line PR of its own,
  after one request is proven with `TV_RECORDS_FOLD=1`.
- `tools/session-hooks/align.py` `stop`: a request of this session's on `records` counts as a record made.
- The CTO's Tier 4 Go (move 3229) set four conditions, and all four are met. (1) Whitelisted and schema-checked:
  `records.SCHEMA` names each tool's record commands and their flags (support_move.py's record, record void, new,
  result, started and cannot; queue.py's moving commands; checkout.py's claim, release, renew and expire). A request off
  the schema is refused twice: in the session before it's pushed, and in the fold, where it becomes its refusal move. A
  claim's `--mirror` points at the fold's own read-only checkout of the live mirror, made only when a pending request
  needs it (`records_fold.py --needs-mirror`). (2) One concurrency group, safe twice, dispatching release-send and
  queue-ping. (3) The switch is off. (4) `align.py` counts pending requests.
- The push token comes from one place (the CTO, move 3229): `records-fold.yml`'s job `fold-app` mints the records-writer
  app's token (`actions/create-github-app-token`, key `RECORDS_WRITER_KEY` in the main-only environment `records-writer`)
  once the repository variable `RECORDS_WRITER_APP_ID` is set. Until then, job `fold` uses `GITHUB_TOKEN`. Both run
  `.github/actions/records-fold` with the token as their only difference, so the switch-over is a settings change. The
  CTO's revised order for the bypass list (no GitHub Actions on it) is in move 3229.
- The No-gos on 697f6b84 (the CTO's, move 3278; Release & QA's, move 3287) are fixed. A fold lands only
  `records.LANDS`: the three record files and the marker. `fold_commit` refuses any other path, and `records_fold.py`
  checks each request's commits (`off_paths`) and once more before the push. A request that would write another path is
  rolled back and recorded as its refusal move, and the rest of the batch lands. Subcommands and flags are whitelisted per
  tool. `queue.py batch` (it reads a runner file) and `switch` (it writes `proving-set.json`) are off the list. A claim's
  `--mirror` never reads the path the request names: it reads the fold's own checkout of the live mirror.
  `TV_RECORD_AT` is honoured only inside a fold.
- Only the three tools record through the fold (`records.TOOLS`). With the switch on, another tool that calls
  `commit_to_main` from a session (`deliveries.py`, `support_verify.py`) is refused by name. Today those run in Actions,
  which is unchanged.
- Not proven here: whether the session git proxy lets a session push a branch named `records`. The proving request
  answers it. If the proxy refuses, the branch needs a name the proxy allows, a one-line change (`records.BRANCH`).
- Tests: `tools/workflow-tests/test_records_fold.py` (13). The existing checkout, claims, support-move, gate, release-send and
  session-hook tests pass unchanged. Five older queue tests fail the same way on main without this change
  (`test_queue_new_goal`, `test_queue_plan`, `test_queue_corrections`, `test_queue_brief`, `test_verifier_closed_2067`).

## 5. The proving request (2027-01-01, support moves 3374, 3386)

- The session's push to `records` was accepted through the git proxy, so `records.BRANCH` keeps its name.
- `on: push: branches: [records]` never fired. A push runs the workflow file in the pushed commit's own tree, and
  `records` holds only request files. Dispatched by hand on main, run 53126943272 folded the request as one commit,
  9c9badfc. It took n 3381, main's next. It touched only support-moves.json and records-folded.json, and it dispatched
  release-send and queue-ping. A second run, 53127115542, landed 0.
- The fix: after it pushes a request, the tool dispatches `records-fold.yml` on ref main (`records.dispatch()`, through
  `gh api`; a failure is a warning and the wait goes on). The push trigger is gone, with the reason in the workflow's comment.
- This repository's crons barely run: release-send's every-15-minute schedule ran at 19:05, 00:23 and 09:54 UTC. The
  schedule is a late fallback, never the path.

## What the system learned

- A ruleset's bypass list matches the pusher, and the git history's author names hide it. Read the pusher with GitHub's
  activity API (`/repos/{o}/{r}/activity`). Here the sessions push as the owner's own account, not as the Claude app.
- A push made with `GITHUB_TOKEN` starts no workflow. Anything that moves writes into Actions has to dispatch its
  followers itself (support-task.yml already learned this in #407 r3).
- A workflow's push trigger on a branch fires only if that branch's own tree holds the workflow file. A data-only branch
  needs its workflow dispatched on main. Putting the file on the branch would run the branch's code instead.
- GitHub runs this repository's scheduled workflows hours apart, whatever their cron says. Nothing that waits may count on a schedule.

## 5. queue.py switch joins the fold (sm-queue-switch-fold, move 3423)

§4 left `queue.py switch` as a direct push to main, because it also wrote `proving-set.json`. Only `front-off` and
`front-on` still run: `open` and `undo` have been refused since the proving set was retired (#2035), and neither live act
writes `proving-set.json`. So `switch` is now on `records.SCHEMA` as `switch 1126 front-off|front-on` only (`records.WORDS`,
with `--as` as its one flag). `commit_switch` writes only its queue move and lands it through `land()` like every record.
`land(direct=…)` is gone. `records.LANDS`, the fold's path allowlist, is unchanged. Tests:
`test_records_fold.py` `test_schema`, `test_switch_goes_through_the_fold` and `test_switch_off_and_actions_still_straight_to_main`.
