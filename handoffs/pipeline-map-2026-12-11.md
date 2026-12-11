# Traversence agent work pipeline: a verified map (2026-12-11, ~01:05 UTC)

Read-only. Sources: the live mirror `degraffics/traverse-3way-sync` at Sync 2026-12-10 22:21 UTC (`ec77d13`, no release
since #523), so `sync-app/lib/*` line numbers below are the live code. The governance repo at `main` 2026-12-11 01:02 UTC
(`site-audit/results/build-requests.json` written 01:01:38Z; `releases/queue-moves.json` moves 4537–4936). Older moves were
rebuilt from the file's git history (3,620 consecutive moves, 1317–4936, no gaps).

"Last 12 hours" means since 2026-12-10 13:05 UTC. The server's clock is America/Phoenix-style UTC−7. Evidence: the DocsRepo
commits are stamped −0700, and `Scheduler.php:101` says "Every day at 6:13 am" for 13:13 UTC. So MySQL `CURDATE()` and every
"today" counter roll over at **07:00 UTC**.

What git can't show: the site's own ticket records (`control_ticket_sessions`: draft checks, "Called a task session…",
incidents, help requests) and its tables (`ai_batches`, `ai_jobs`, `team_runs`, `site_release_settings sw:*`) are not exported.
Where a link depends on them, it is marked **unverified**, with the live read that would settle it.

---

## 1. The intended flow, stage by stage

Shared machinery:
- The site's records go through `QueueDispatch::record` (`QueueDispatch.php:317`). Every outcome, result, answer and decision
  record is passed to `TaskCall::onRecord` (`QueueDispatch.php:344` → `TaskCall.php:132`).
- Every stage move calls `PmCommand::onEvent` (`GaugeTasks.php:622` setStage → `pmEvent`, `GaugeTasks.php:1026`).
- The backstops:
  - `team_tick`, every 5 minutes (`Scheduler.php:22`): `TeamRunner::tick`, `TeamRunner.php:602`, with a 40 s budget and at most 15 steps (`:652`).
  - `queue_drain_tick`, every 5 minutes (`Scheduler.php:21`): `QueueDispatch::drain`, `QueueDispatch.php:239`. It also runs `PmCommand::backstop`, `PmCommand.php:134`.
  - `batch_tick`, every minute (`Scheduler.php:20`).
  - `releases_tick`, every 10 minutes (`Scheduler.php:63`; its cron line had drifted to `*/21`, fixed in G27).
  - `control_tick`, every 5 minutes.
- The session side writes moves with `tools/page-audit/queue.py` into `releases/queue-moves.json`. The file keeps the last
  `KEEP = 400` moves (`queue.py:84`). `queue-ping.yml` (on push, every 10 minutes, and dispatched by pm-task's report job) calls
  `/api/queue-pull.php`, which runs `GaugeTasks::fromGit` (`GaugeTasks.php:886`). That applies **50 moves per pull**
  (`GaugeTasks.php:898`) and refuses a task call's stage, lane and take moves (R0).
- Switches (`Switches.php:13`):
  - `team_runner` gates the Team's runner (`TeamRunner::blocked`, `:592`).
  - `pm_task_calls` gates every task call (`TaskCall::on`, `:117`).
  - `before_after` and `rule2_autopublish` gate staging and publishing.

### 1.1 Intake
- **Owner:** the system (alarms and audits), sessions (`queue.py new`), the Founder (Create new ticket).
- **Trigger and code:**
  - `GaugeTasks::add` (`GaugeTasks.php:70`).
  - Alarms and the control watch (source "The system: an alarm (…)").
  - `GaugeTasks::fromGit` `new` moves (`:930–950`; the session way goes through `TicketIntake::fromSession`).
  - Agent proposals the Team accepts: the stall step's Unstick (`TeamRunner.php:2038`) and the privacy check ticket (`TeamRunner.php:2826`).
- **Records:** `control_gauge_tasks` row, a move in `control_gauge_task_moves`, ControlLog.
- **Check:** a duplicate-title check (`GaugeTasks.php:926–928`, `QueueReview::duplicates`). A plain move must name a goal (`:922`, G29).
- **Failure path:** a refused move is kept in `control_gauge_task_git.result`. Nothing else.
- **Limits:** none on count or rate.

### 1.2 Lane, owner, dispatch (the Pre-Build Scope Gate run)
- **Owner:** the Project Manager (code).
- **Trigger:**
  - `TeamRunner::setLanes` (`TeamRunner.php:2490`, each tick and each event).
  - `QueueDispatch::dispatch` → `gateRun` (`QueueDispatch.php:120`, `:136`): the single-owner lock "system · Project Manager", per ticket `GET_LOCK('wq_dispatch_<id>')`.
  - The drain rechecks held Planning tickets once an hour each (`CADENCE_MIN 60`, `:47`; 40 a run).
- **Output:** `hold` text (`setHold`). `TaskCall::onHeld` starts the gate call (`QueueDispatch.php:165` → `TaskCall.php:233`).
- **Check:** `GaugeTasks::gate` (`GaugeTasks.php:590`) and `QueueDispatch::scope` (tier, money, Tier 4/5 holds).
- **Failure path:** "The dispatch stopped: …" written as the hold (`QueueDispatch.php:180`).

### 1.3 Planning gate: goal, Done when, decision, owner (scope call)
- **Owner:** the PM, by a **scope** task call (`TaskCall::KINDS`, `TaskCall.php:76`: 25 turns, 20 minutes, $3.50).
- **Trigger:** `onHeld` → `gateKind` / `gateKindOf` (`:200–216`) → `start` (`:311`) → `send` (`:442`, `AuditClock::askGitHub` repository_dispatch `pm-task`).
- **Runs in:** `.github/workflows/pm-task.yml` (claude-code-action on the Max token; concurrency group `pm-task-<ticket>`).
  The session records with `queue.py record` and the gate fields (`adrs`, `goal`, `done_when`). The site accepts those only
  from the running scope call (`TaskCall::mayGate`, `:597`; `GaugeTasks.php:909–912`).
- **Output:** "Called a task session (scope, call …)" decision, then the gate fields, then the outcome "Task call <call>: done|asked|failed".
- **Check:** `TaskCall::gateUnmet` (`:891`): a "done" scope call that left the gate unmet with no question becomes failed.
- **Failure path:**
  - `TaskCall::outcome` (`:788`) writes an incident (rule 0182) and a help request (`helpWords`, `:781`).
  - Two failures of one kind since the last resolution escalate (`MAX_FAILS = 2`, `:60`).
  - An "asked" result is not a failure (`onAsked`, `:875`, G17). The next gate call waits for its answer (`decide`, `:460`).
- **Limits:** `gate_calls_running_max` 3 (`Thresholds.php:119`); once a day per kind per ticket (`TaskCall.php:243–245`);
  `pm_task_calls`; Claude Max (about $10 an hour, 0182 Settled 2).

### 1.4 Approvals by tier
- **Owner:**
  - Tiers 1–2: the PM itself (`TeamRunner::settles`, `:2441`; `settleOpen`, `:2467`).
  - Tiers 3–4: an **approve** call as the lane manager or executive (`TaskCall::reviewer`, `:220`; money is always the CFO).
  - Tier 5: the Founder, by a Decision Brief.
- **Trigger:**
  - `gateKindOf` returns `approve` for holds "Tier 3:", "Tier 4 review:", "Its words suggest" (`TaskCall.php:206`).
  - `PmCommand::steer` (`PmCommand.php:190`) asks, chases and acts. `ask` (`:228`) makes the Decision Brief at Tier 5. `approve` (`:245`) writes `pm_approvals`.
- **Output:** a verdict record "<role> Tier N review: pass|changes|tier 5" (`VERDICT`, `TaskCall.php:94`; `verdict`, `:615`), then `pm_approvals.approved_at`, then the dispatch moves the ticket to Building.
- **Check:** `gateUnmet` (no verdict means failed).
- **Failure path:** chases ("Chase n"); an incident and help request as in 1.3.
- **Limits:**
  - 0180's escalation note says an approval unanswered for 1 hour escalates (`decisions/0180…md:441–446`). Code only chases; no escalation was found.
  - Real money always keeps a person's check (`0180 §4.1`, hold "Real money: …").

### 1.5 Design: mockup, review, approval (decisions/0180 §8)
- **Owner:**
  - The UI/UX designer (27) by a **mockup** call.
  - The named specialists by a **design-review** call (`TaskCall::KINDS`).
  - The PM's approval by code: `DesignGate::autoApprove` (`DesignGate.php:261`).
- **Trigger:** `gateKindOf` sees "a mockup at 1280 and 390" or "a design review from the …" (`TaskCall.php:204–205`). A new
  design record allows the next call the same day (`designSince`, `:269`).
- **Output:** `control_design_reviews` (mockup, review, approve, notpage), through `DesignGate::fromMove` (`:291`, only the
  running call's kind, `TaskCall::mayDesign`, `:374`).
- **Check:**
  - `DesignGate::missing` (`:205`).
  - `autoApprove` needs every role passed, no ADR-manager question (`AdrCheck::waiting`), and `testsPassed` (`:282`).
- **Failure path:**
  - After `design_rounds_max` rounds (3, `Thresholds.php:120`) there is one help request "design rounds" (`TaskCall::roundsLeft`, `:286`).
  - "changes" verdicts today post as failed (G31).
- **Limits:** `gate_calls_running_max`, `design_rounds_max`.

### 1.6 Collect and plan (scope files and build brief)
- **Owner:** the PM, by a **collect** call (20 turns, 20 minutes, $3.50).
- **Trigger:**
  - In `TeamRunner::draftBatch` (`TeamRunner.php:2514`), `DraftCheck::mayDraft` (`DraftCheck.php:641`) is false while an open "Draft needs the Project Manager" ask exists. Then `$plan()` → `DraftCheck::askCollect` → `TaskCall::start('collect')`.
  - A collect failure (`backToPm`, `DraftCheck.php:674`) raises that ask.
- **Output:** `queue.py plan` → `GaugeTasks::fromGit` (`:985`) → `DraftCheck::setPlan` (`DraftCheck.php:707`) writes `in_scope` and `build_brief`, closes the ask, then `TeamRunner::onPlan` (`TeamRunner.php:2576`) drafts at once (R38).
- **Check:** the scope must name an `app/`, `website/` or `trvgo/` file (`sitePaths`, `DraftCheck.php:696`; setPlan throws otherwise).
- **Failure path:** "Collect call not started: …" once a day (`askCollect`); a collect escalates after 2 failures (`TaskCall.php:465–467`).
- **Limits:** `collect_per_day` 3, `collect_per_run` 3, `collect_running_max` 3, `draft_collects` 3, `draft_wait_min` 30 (`Thresholds.php:116–122`).

### 1.7 Draft: the fast lane and the batch
- **Owner:** the PM (code). There is no session (0182 §2.1).
- **Trigger:**
  - `team_tick` → `draftBatch` (`TeamRunner.php:620`), or the plan event `onPlan`.
  - Candidates are `wantsDraft` (`:2613`): a Work ticket at Building, open, with a goal. Ordered by `QueueTruth::order` and rotated after `tick_draft_after`.
  - Then `mayDraft` (`DraftCheck.php:641`), the wait key `tick_draft:<id>`, and `DraftCheck::collect` from the live mirror (20 s reads).
- **Fast lane:** `BatchRun::fastDraft` (`BatchRun.php:198`, called at `TeamRunner.php:2555`) on the Messages API, then
  `AiClient::claudeMessage('pm_draft')`. It saves `research/ai-results/site-draft-<n>[-rN]/` to main through
  `DocsRepo::saveAnswer`, records "Fast draft … sent by the site" then "Batch fast-… ended", and checks at once (`DraftCheck::onAnswer`, `DraftCheck.php:800`).
- **Batch fallback:** when fastDraft returns "Not sent fast: …" (`TeamRunner.php:2556–2557`), it calls
  `BatchRun::submitDraft` (`BatchRun.php:180`). That gives a Message Batch, polled by `batch_tick` (1, 2, 4… minutes for three
  hours); answers are saved with back-off (`BatchRun.php:395`) and then `onAnswer`.
- **Records:** `ai_batches` row, `ai_jobs` / `ai_call_log` (fast), the "Draft context:" decision (`keepContext`), and the answer files on main.
- **Limits:**
  - Fast lane: `pm_draft` feature `per_day` **20** (`AiClient.php:107`, a code default, not in Thresholds), counted by `CURDATE()` on the server's date (`AiClient.php:155`).
  - The month's AI cap `ai_month_usd` $40 (`Thresholds.php:49`) less `FAST_RESERVE` 10% (`BatchRun.php:22`, `:211`).
  - $2 a draft (`TeamRunner.php:2555`); one send at a time (`GET_LOCK('tv-batch-cap')`, `BatchRun.php:212`).
  - Batch: `CAP_USD` $50 a month (`BatchRun::send`).
  - **One draft request per run** (`TeamRunner.php:2562`); draft_max 3 checked drafts per ticket (`Thresholds.php:114`).
- **Failure path:**
  - Fast: `$fail` → incident and the `ai_batches` row failed (`BatchRun.php:225–230`). A save failure loses the paid answer (`:239`).
  - Batch: `trouble()` back-off, then an alarm and a ticket.

### 1.8 Draft check
- **Owner:** code (`DraftCheck::onAnswer` → `check`, `DraftCheck.php:468`).
- **Output:** "Draft check: pass|questions|stale|redraft|high-risk|budget" decision records. A redraft goes at once (G22).
- **Check:** `DraftCheck::RULES`, scope fingerprints, `draft_max_files` 12, `draft_change_chars` 40000, references carried, staging tables classed.
- **Failure path:** `backToPm` (collect), redraft (at most draft_max), escalation.
- **Gate to apply:** `DraftCheck::applyGate` (`DraftCheck.php:891`): pass, or high-risk plus "Tier 4 review of the draft: pass" recorded.

### 1.9 Apply (send.py, land.py)
- **Owner:** the PM, by an **apply** call (40 turns, 45 minutes, $7.50).
- **Trigger:**
  - `TaskCall::onRecord`: "Draft check: pass" or "Draft review: approved" (`startsApply`), or a "Batch … ended" result → `onReady` (`:124`) → `start('apply')`.
  - The drain re-offers Ready tickets hourly (`QueueDispatch::offer`, `:225`).
  - Guards: `applyGate`, `fenced` (G20), `held()` claims (`:429`; `releases/checkouts.json`, claims lapse after `HOURS = 4`, `checkout.py:34`), and `decide` (`:455`).
- **Runs in:** pm-task.yml: `apply_draft.py`, tests, `send.py` (zip check, claims, `releases/inbox/`), then `land.py --from-call`
  (merges the call's PR or rebuilds it), then `outcome.py read/post` (truth: "done" only when the zip is in main's history).
- **Output:** "release" move (`GaugeTasks::release`) → `advance` moves Building to Implementation once `rel` is named (`GaugeTasks.php:674`).
- **Failure path:**
  - Stale goes to redraft (`DraftCheck::onStaleApply`, G15).
  - Not on main means back to Building (`notOnMain`, `TaskCall.php:830`, G24).
  - Otherwise an incident and a help request; 2 failures escalate.

### 1.10 Staging, before-and-after, publish
- **Owner:** the site's release pipeline (`Releases.php`) and the advocates (`BeforeAfter`, `beforeafter.yml`). Rule 1 and rule 2 (decisions/0179).
- **Trigger:**
  - `release-ping.yml` on a zip in `releases/inbox/` → `/api/releases-pull.php` → `Releases::fromGit` (`Releases.php:863`) → `BeforeAfter::begin` (`:923`) → staging → checks.
  - `Releases::rule2` (`:1750`, switch `rule2_autopublish`) publishes. `Releases::tick` is part of `releases_tick`.
- **Check:** zip checks and before-and-after verdict (`checkedByAdvocates`, `:1921`). A block withdraws the release (`selfWithdraw`, `:1954`). Tier 4 gate for high-risk areas (`tier4Gate`, `:1846`).
- **Failure path:** "Withdrawn by itself" → a ReleaseWatch stuck/withdrawn ticket for the Release & QA lead (`ReleaseWatch::stuck`, `:342`).
- **Limits:** release window (`inWindow`), pipeline pause, `ba_signin_tries`, `ba_before_looks` (`Thresholds.php:126–128`).

### 1.11 Sync and byte check (ReleaseWatch)
- **Owner:** code (`ReleaseWatch.php`); the Release & QA Engineering Lead for tickets.
- **Trigger:**
  - The Live event `Releases.php:1552` → `ReleaseWatch::onLive` (`:186`) asks `sync.yml`.
  - The sync's commit pings `/api/releases-pull.php` (mirror PR #12, G27).
  - `releases_tick` → `tick` (`:373`) → `check` (`:262`) per waiting release (`MAX_WAITING` 12, `:48`; `live_at` within 2 days, `:391`).
- **Output:**
  - The release note "Live, byte-checked: …".
  - An outcome on every ticket the release carries (`ticketsOf`, `:437`, from wqticket / ticket settings and `rel`).
  - "Release #n (zip) synced and byte-checked by the site" (G21b).
- **Check:** each file's git blob compared with the Sync commit (`compare`, `:244`).
- **Failure path:**
  - No run after 3 minutes: one more ask (`NOSTART_MINUTES`).
  - No Sync commit after 60 minutes: a ticket and an R10 incident.
  - A mismatch: one more sync, then a ticket.
  - A refused dispatch: a ticket for the session manager (`onLive`, `:205–214`).

### 1.12 Advance to Confirmation, verify call, Done
- **Owner:** code (`GaugeTasks::advance`, `GaugeTasks.php:664`, run on every `GaugeTasks::queue()` read, `:226`); a **verify** call (15 turns, 15 minutes, $2.50).
- **Trigger:**
  - Implementation becomes Confirmation when the `rel` zip is live in `site_releases`, and then `TaskCall::onLive` (`:157`) fires at once (`GaugeTasks.php:675–678`).
  - At Confirmation, one verify call if none since `stage_at` (`:683–689`).
- **Runs in:** pm-task.yml runs `live-read.mjs` with READ `verify` (queue export, Alarms, Scheduled tasks, Thresholds, Switches; `ticket.json`, G16), with a MariaDB service for tests. Exit 2 means the reader's fault (G25).
- **Output:** the outcome. Done (`cleared_at`, `done_how`) when no step is open **and** `PmCommand::byteChecked` (`PmCommand.php:293`, regex `:33`) finds the byte-check line on the ticket.
- **Failure path:**
  - Site unreachable: retried, not counted (G15).
  - Reader fault: a Release & QA ticket (`onReaderFault`, `:848`).
  - Otherwise an incident and a help request.
  - `PmCommand::reconcile` (`:265`) flags `live-no-bytecheck`, `stall`, `answer-not-applied` (at most 5 incidents a run, `:42`).
  - "wait until <event>" for verifies is ruled (#678, 0182 §2.4) but not built.

### 1.13 Stalls, help requests, escalation to a session
- **Owner:** the PM (code). The COO approves by rule, then the session manager assigns a session (`decisions/0180…md:441–446`).
- **Trigger:**
  - `TeamRunner::stallFor` (`:1852`) by `stallHours` (P1 1 hour, P2 4 hours, else 12 hours). First an Unstick child ticket (`unstick`, `:2038`); later a session ask.
  - `askHelp` (`:2666`) → `TaskCall::forStall` (`:299`), or "Stall: no task call".
  - Failed calls raise help requests (`TaskCall::outcome`).
- **Output:** help request records. "Escalation done" from a session resumes the ticket (`TaskCall.php:135–139`).
- **Who answers:** no code assigns a session. Help requests are answered by sessions the CEO starts (help-intake rounds r1–r4, 2026-12-10).

---

## 2. The state of each link today

| # | Link | State | Evidence (last 12 hours unless said) / what would show it |
|---|---|---|---|
| 1 | Intake: alarms | **working** | #1036 made 01:00:04Z from alarm `joblate:pulse_followup` (build-requests.json 01:01:38Z) |
| 2 | Intake: sessions | **working** | #1030–#1033 made 23:24Z (help plan G31–G34); goals kept since G29 (PR #2213) |
| 3 | Lane, owner, hold, dispatch | **working** | every open ticket owned "system · Project Manager"; #1037's hold written at 01:00:24Z |
| 4 | Scope call (gate fields) | **working, with a defect** | #709 call 709-261211005501 done 00:57:15Z (move 4898); #718 00:57:35Z (4899); 257 done, 80 asked, 56 failed outcomes since 13:00Z. Defect: 2 calls reported the mirror missing in their checkout (#959 move 4648/4662; #718 move 4895/4899); ticket #891 ("A task call couldn't read the live mirror") is open at Building |
| 5 | Approve call (Tiers 3–4) → Building | **working** | #709 Tier 3 pass 00:59:41Z (move 4909) → Building, Ready at 01:01Z; #690 COO Tier 4 pass 21:29Z (3699) |
| 6 | Tier 5 Decision Brief | **unverified** | no brief sent in the window; a live read of Resolution tickets at stage `waiting` would show it |
| 7 | Mockup call | **working** | #718 01:00:14Z (4910), #903 00:50:12Z (4841), #848 00:48:21Z (4820) |
| 8 | Design review → auto-approve → Building | **working, with two defects** | #903: all five roles passed 00:52:42Z (4878) → Building, Ready at 01:01Z. **G31:** "changes" verdicts post *failed* (#847 00:40Z move 4766, #717 00:52Z 4877, #718 01:02Z 4936) and raise help requests (help open on #717, #718, #815, #848). **G34:** rounds don't converge (#815, #848 in round 3+) |
| 9 | Mockup call "changes no page" | **broken (no answerer)** | ≥22 mockup calls ended `asked … changes no page; the Project Manager decides (queue.py design N notpage)` (moves 3546, 3565, 3580, 3863, 3882, 3904, 3906, 3963–3965, 4051, 4052, 4243, 4244, 4371, 4633, 4634, 4696, 4698, 4747 …). No code records `notpage` (only a person or session can: `DesignGate.php:226–229`). These tickets wait at Planning |
| 10 | Questions a call asks (R5 link etc.) | **broken (no answerer)** | 80 "asked" outcomes since 13:00Z (e.g. #813, #814 00:01Z; #1035 00:32Z; #710 00:57Z; #780 01:02Z). `decide()` holds the next gate or collect call until answered (`TaskCall.php:460`); no agent answers. G18 (the R5 question is already ruled, #628 move 1990 (3)) is open |
| 11 | Collect call (plan) | **working** | #1031 and #1033 scope and brief at 00:52Z (4875–4876); #90, #678, #690 at 00:17Z (4663–4666); #1024 23:57Z (4537) |
| 12 | Plan → draft (onPlan) | **working (batch only)** | #1024 planned 23:57Z → batch `msgbatch_01KnQgmSJgnicCMs3yohnFgi` answers on main 00:51Z |
| 13 | **Fast-lane draft** | **broken since 13:40Z** | last "Fast draft … sent" was fast-864-261210134…; its save failed (GitHub 504). Cause in §2.1 |
| 14 | Batch draft | **working** | batches every ~17–20 minutes from 14:34Z (first after the stop: `msgbatch_01X74UABKKwqXsVWW9HcQkVL` #864) to 00:51Z; release #524's record counts ai_batches 127–151 |
| 15 | Draft check | **unverified in the window** | its records are site-only. Last cited: check 6016 on #379 at 20:34Z (help-intake r4). A live read of `control_ticket_sessions` `body LIKE 'Draft check:%'` since 13:00Z, by result, would show it |
| 16 | Apply call → send.py → land.py | **idle since 22:20Z; partly broken** | last apply #711 22:17Z, failed: zip never committed (move 3913) = **G33**, ticket #1032. Last good apply→land→live: #370 17:54Z (move 2557) → release #506 live 18:02Z. Whether any draft passed its check since 22:20 is unverified (see 15). G33's ticket #1032 itself is held: "touches no site file" (move 4874) |
| 17 | Staging → before-and-after → publish | **working** | #523 on staging 22:16Z → live 22:19:57Z; withdrawals by the check work (#511 18:49Z, #514 19:13Z). Release #524 (`fastlane-1014.zip`) **planned 00:57:00Z**, not yet on staging at 01:02Z: unverified, not yet stuck (`STUCK_MINUTES` 20) |
| 18 | Sync and byte check | **working** | #522 "Live, byte-checked" 22:01:42Z on Sync e1cb96b through the sync's own ping (G27). Sync commits continue to 22:21Z (ec77d13). #483–#508 backfilled by 21:21Z (G21b handoff) |
| 19 | Live → Confirmation → verify call | **working when fed, idle now** | #42 verify 42-261210195642 done 20:02Z (3146). #370 verify failed correctly 20:02Z (3148). No agent release went Live since #506, so no verify since 20:02Z |
| 20 | Done | **working** | #42 Done 20:42:30Z ("r42-migration-log-only.zip is live and byte-checked") |
| 21 | Confirmation waiting on nightly pass (G7) | **waiting** | #367, #667 at Confirmation (help open); nightly pass 2026-12-11 09:13Z; "wait" verdict (#678) not built |
| 22 | Stall → Unstick / privacy tickets | **broken (runaway)** | 196 of 472 open tickets are "Unstick task #…" or "Privacy and 0066 check for task #…", nested up to 7 deep. #1037 (privacy check of Unstick #1026) made 01:00:24Z; #1034 23:45Z; #1035 00:30Z. See §3 S7 |
| 23 | Help request → session | **manual** | help-intake rounds r1–r4 (2026-12-10) and builder sessions; StepLedger 2026-12-10: agent 2,711, escalation 96, substitution 246, person 43 (`steps.days`); agent_share 0.847 |
| 24 | Implementation with a withdrawn release | **broken (silent)** | #149 (`releases-parallel.zip`, release #372 withdrawn) and #169 (`pulse-one-dialog.zip`, #373 withdrawn) at Implementation since 2026-12-02/03 |

### 2.1 The fast-lane draft stop: what starts it, what stops it, the most likely cause

**What starts a fast draft:** `team_tick` → `TeamRunner::tick` (`TeamRunner.php:620`) or `onPlan` (`:2576`) → `draftBatch`
(`:2514`) → `BatchRun::fastDraft(...)` (`:2555`). Every condition that stops it from starting, in order:

1. The Team's runner is off or not set up: `blocked()` (`TeamRunner.php:592–598`), switch `team_runner`.
2. Another run holds the lease (`lock`, `:672`; stale after 180 s) or the 40 s budget is spent (`over()`, `:669`).
3. No ticket qualifies: `wantsDraft` (`:2613`), meaning Building, open, with a goal.
4. `DraftCheck::mayDraft` false (`DraftCheck.php:641–664`): an open "Draft needs" ask, an escalation, a batch still out,
   `draft_max` checked drafts reached, or the last check was not stale/questions/redraft.
5. Waiting `draft_wait_min` (30) after an unanswered mirror or an unsent draft (`TeamRunner.php:2540–2541`, `:2559`).
6. `draft_collects` (3) per run reached (`:2534`); `collect()` failed (`:2542–2548`).
7. Inside `fastDraft` (`BatchRun.php:198–247`), each of these returns "Not sent fast: …" and falls back to the batch with no
   word on the ticket (`TeamRunner.php:2556–2557`):
   - `build()` made no request (`:203`).
   - The estimate is over $2 (`:207`).
   - `AiClient::allow('pm_draft')` refuses (`:208`; `AiClient.php:162–179`): Claude not connected, Automation paused,
     the month's AI cap reached, the feature switched off, **its `per_day` runs used today** (`:175`), its month_usd, its workflow share.
   - Month spend plus the estimate exceeds 90% of the $40 cap (`:211`).
   - The `tv-batch-cap` lock is busy (`:212–213`).
8. A draft for that ticket is already out (`BatchRun.php:218`).

**Ruled out by the evidence:**
- 1–6 and 8: the same `draftBatch` path kept sending **batch** drafts after 13:40Z (14:34Z onward, `msgbatch_01X74UAB…` for
  #864; 25 batches, ai_batches 127–151). That path runs only after 1–6 pass and only when fastDraft returned "Not sent fast"
  (`TeamRunner.php:2556–2557`).
- `build()` or the estimate: the batch built the same job under the same $2 limit.
- The 13:40 GitHub 504: it hit `DocsRepo::saveAnswer` *after* the call (`BatchRun.php:237–239`). It marks that row failed and
  leaves no hold; the next fast attempt would go regardless.

**Most likely cause (verified count, matches exactly):** `pm_draft`'s default `per_day = 20` (`AiClient.php:107`), counted by
`SUM(created_at >= CURDATE())` on the server's date (`AiClient.php:155`), which rolls over at 07:00 UTC. The fast drafts
committed on main since 07:00 UTC Dec 10:
- 19 of them: fast-6 07:05, fast-22 07:50, fast-42 07:59, fast-8 08:05, fast-21 08:50, fast-842 10:40, fast-843 10:40, fast-864 10:57,
  fast-843 11:18, fast-842 12:25, fast-843 12:30, fast-864 12:35, fast-888 13:22, fast-889 13:23, fast-887 13:23, fast-889 13:27,
  fast-890 13:27, fast-891 13:27, fast-842 13:35.
- The 20th: fast-864 at 13:40, whose save failed (it was still called and paid, so it counts in `ai_jobs`).

After it, `allow()` refuses every fast draft with "Ticket drafts (the quick lane) has had its 20 runs today" (`AiClient.php:175`).
`draftBatch` drops that reason and sends a batch. Release #524's record (`deliveries/releases/2026-12-10-524-…json`) reached
the same cause from `ai_jobs` (20 rows on the server's Dec 10).

The other `allow()` and reserve conditions (AI cap reached, 90% reserve, paused) can't be excluded from git alone, because
month-to-date AI spend isn't exported. A falsifiable check: if the cause is `per_day`, fast drafts resume by themselves at
**07:00 UTC Dec 11** (the server's new day) and stop again after 20. If they don't resume, the cap or reserve is the cause.
The fix is built and **planned, not live**: release #524 (`fastlane-1014.zip`, ticket #1014). It changes `TeamRunner.php`
and `AiClient.php`, sets no daily limit for pm_draft, and records "Drafted by batch, not the fast lane: <why>".

---

## 3. Single points of failure and silent failure modes

| # | Where | What happens | Alarm? |
|---|---|---|---|
| S1 | `TeamRunner.php:2556–2557` | A fast-lane refusal falls back to the batch; the reason is discarded. Drafts slow from ~1 minute to up to an hour with no record (the 13:40 stop) | none until #524 |
| S2 | `AiClient.php:107`, `:155` | A pipeline limit (pm_draft 20 a day) lives in code defaults or `ai_features`, not the Thresholds register; it resets at 07:00 UTC, not UTC midnight | none; invisible on the Thresholds page |
| S3 | `BatchRun.php:237–239` | A fast draft whose save to main fails loses the paid answer (it is not kept for a retry, unlike the batch's back-off at `:395`); the next draft pays again | an incident only |
| S4 | `TaskCall.php:474`; `QueueDispatch.php:394–418` | **A lost task call** (dispatch accepted, but the run never started, was cancelled, or its report job failed): no outcome is posted. The claim is returned after the stall time with an **R6** incident, not counted under 0182. An apply then reads `calls > fails_since` and says "this batch answer already had its task call" forever. A verify is called once per Confirmation (`GaugeTasks.php:683–689`) and never again | R6 incident only; the hold is silent |
| S5 | `QueueDispatch.php:421–432` (G32) | `sweep` returns a task call's claim on its own `end`; the call's later gate or design moves are refused (`GaugeTasks.php:909–912`), and the return is labelled "was silent" (#959 "Returned … 00:21 UTC: PM task call (959-261211001955) was silent") | refused move result only |
| S6 | `TaskCall.php:460`; `DesignGate.php:226–229` | A call's question ("asked") holds the next gate or collect call until "the role it names" answers it, but no agent answers questions, and no agent records `notpage` | none (no age alarm on open questions) |
| S7 | `TeamRunner.php:815` (privacy step excludes only its own `PRIVACY_SOURCE`) and `:1855` (stall excludes only `PM_SOURCE`) | **Runaway ticket loop:** a privacy-check ticket stalls, gets an Unstick ticket, that gets a privacy check, and so on. 196 of 472 open tickets, depth 7. Each copy runs the full Planning and design gate and competes for `gate_calls_running_max` 3 | none |
| S8 | `GaugeTasks.php:674–675` | A ticket whose named release is **withdrawn** stays at Implementation forever (#149, #169 since Dec 2–3). Only `notOnMain` (G24) reverts, and only for an apply call's zip | stall Unstick only |
| S9 | `ReleaseWatch.php:269`, `:293` | GitHub unreadable (token expired, API down) means `check()` returns '' on every tick with no ticket. Unread files likewise | none |
| S10 | `ReleaseWatch.php:403` | A live release with no watch row older than 60 minutes (a lost Live event) is marked `before` (= done) without a check. Its tickets never get the byte-check line, so they sit at Confirmation | `live-no-bytecheck` flag, at most 5 incidents a run (`PmCommand.php:42`) |
| S11 | `ReleaseWatch.php:391` | Releases leave the watch after 2 days (`live_at > NOW() - INTERVAL 2 DAY`) whether or not checked | none |
| S12 | `queue.py:84` (`KEEP = 400`); `GaugeTasks.php:898` (50 a pull) | Moves are dropped from the file assuming the site applied them. Observed rate: **400 moves in 65 minutes** (moves 4537→4936, 23:57→01:02Z). A pull gap over about an hour (GitHub's schedule lagged an hour on 2026-12-09, per pm-task.yml) loses moves without a trace | none |
| S13 | `DraftCheck.php:899`; `TaskCall.php:317–320` | A **high-risk** draft waits for "Tier 4 review of the draft: pass" at Building. Approve calls run only at Planning, and `onRecord` says "Apply call not started" only for "Draft review: approved" (`TaskCall.php:149–150`), so nothing says why or asks the executive | none |
| S14 | `DraftCheck.php:696–700`, `:718` | **Tools-only tickets have no path:** a scope must name `app/`, `website/` or `trvgo/`. Fixes to the pipeline's own runner (land.py, outcome.py, pm-task.yml, live-read.mjs: G33 #1032, #82, #89, #700, #47) can't be drafted or applied by agents; each ends in a question (move 4874) | none |
| S15 | `tools/pm-task/outcome.py` (`final()` → 'timeout'); `TaskCall.php:64` | A Claude Max limit or action error is posted as the ticket's timeout or failure. `MACHINERY` lists only 4 types, so 2 such failures escalate a healthy ticket | help request (misattributed); unverified frequency |
| S16 | `TaskCall.php:429–437`; `checkout.py:34` | An apply waits while another release's claim holds a scope file (claims lapse after 4 hours). The refusal isn't recorded on the ticket (`onReady`'s caller `offer()` just re-offers hourly) | none |
| S17 | the escalation flow (`decisions/0180…md:441–446`) | Help request → COO approval → session assignment is done by hand (CEO-started intake rounds). Between rounds, help requests wait | none in code (StepLedger counts after the fact) |
| S18 | `DesignGate.php:261`, `:282–288` | Auto-approval needs `testsPassed` when the Done when says "test", which can't pass at Planning. **Unverified** as the cause: #959 had all five roles passed (00:21Z, move 4697) and still waits "design approval from the Project Manager" (it also carries a Real-money hold) | none |
| S19 | build-requests.json `hold` at Confirmation | Planning-era hold text is shown on Confirmation tickets (#367 "Still missing: a decision attached", #667 "a goal"), which misleads readers of the export | n/a |

Already fixed today and verified live, so not open:
- Byte check stalled at #483: G21b, #516 live 20:34Z.
- Verify read 0 tickets: PR #2193 and G25, #518 live 20:59Z.
- releases_tick `*/21` drift: G27, #521 live 21:51Z.
- Byte check never reaching the ticket: G21b.

---

## 4. What the pipeline can't see about itself (no liveness signal)

1. **Fast-lane share and fallback reasons.** No counter of fast versus batch drafts and no reason on the ticket (S1). A gauge on `ai_batches.by_who LIKE '%(fast lane)'` per hour would show it.
2. **pm_draft's daily runs left and the AI cap's headroom.** The fast lane stops at 90% of $40 (`BatchRun.php:211`) and at 20 a day. Neither is on the Thresholds page or the Work-queue page.
3. **Draft-check outcomes:** pass, questions, stale or redraft rates, and the time from answer to check to apply. Nothing exported; no alarm for "answers arriving, no pass in N hours".
4. **Apply cadence.** No alarm for "Ready tickets with a passed draft and no apply call in N hours" (today: none since 22:20Z).
5. **Task-call dispatch acceptance.** `AuditClock::askGitHub` treats a 204 as success. Nothing checks that a run started or that an outcome came back within the kind's minutes (ReleaseWatch has `NOSTART_MINUTES` for the sync; task calls have no equivalent) (S4).
6. **Moves applied versus moves in the file:** no lag or loss gauge (S12).
7. **Open questions by age and by answering role,** including `notpage` asks (S6). The export's `help` lists only help requests, not "asked" questions.
8. **Meta-ticket growth** (Unstick and privacy chains) (S7).
9. **Claims blocking applies** (S16).
10. **Escalation latency:** help request opened to session assigned (S17).
11. **Scheduler cron drift beyond releases_tick.** The Dispatcher is still in measure mode (#744, G12); only `tickPace` re-reads its own line (G27).
12. **ReleaseWatch reading GitHub** (S9): no "unread for N minutes" signal.

---

## 5. Fixes in dependency order, for tickets to flow with agents only and sessions only on help requests

Legend: **T#** is a ticket; **G#** is a releases/help-plan.json group; **new** means not ticketed or planned. The tier is the
one a rule requires (R20 / decisions/0180): code fixes inside the pipeline with no high-risk territory are Tier 1–2
(the PM's), as G31–G33 were classed "tier none"; Thresholds values say "Tier 4 to confirm" (`Thresholds.php:112–122`).

| Order | Fix | Unblocks | Status | Tier |
|---|---|---|---|---|
| 1 | **Publish release #524** (`fastlane-1014.zip`: pm_draft without a daily limit; record "Drafted by batch, not the fast lane: <why>") and confirm a "Fast draft … sent" record after it | S1, link 13 | **planned**: release #524 (T#1014), planned 00:57Z | 2 (Jason's direction of 2026-12-09 22:40Z; R36 still bounds it through the AI cap) |
| 2 | Move pm_draft's `per_day` (and the 10% `FAST_RESERVE`) into the Thresholds register, and show the AI cap's month-to-date use next to them | S2, §4.2 | **new** | Tier 4 to confirm (as `Thresholds.php:112–122`) |
| 3 | **G32:** `QueueDispatch::sweep` leaves a `PM task call (…)` claim to its outcome; fix the "was silent" label | S5; gate and design moves stop being refused | **ticketed** T#1031 (Building, scope and brief set 00:52Z) | 2 |
| 4 | **A path for tools-only tickets:** a plan may name `tools/` and `.github/` files; their draft and apply land on main with no site release (land.py already lands; send.py is not needed). Without it, steps 5 and 9 can't be done by agents | S14; #1032, #82, #89, #700, #47 | **new** (G33's #1032 is held on exactly this, move 4874) | 2 (Suggest a change to decisions/0182 §2.1–2.2: the apply scope covers repo tooling) |
| 5 | **G33:** `land.py --from-call` commits and lands a zip send.py wrote but nobody pushed; one brief line in `TaskCall.php` | link 16 (#711) | **ticketed** T#1032 (blocked by order 4) | 2 |
| 6 | **G31:** a design-review call whose roles ask for changes is "done", not "failed"; the brief's result line says so | link 8; stops help requests on #717, #718, #815, #848, #847 | **ticketed** T#1030 (Planning, missing a decision) | 2 |
| 7 | **G34:** re-reviews check only what they asked for and what changed | design rounds converge (#201, #837, #815, #848) | **ticketed** T#1033 (Building, scope set) | 3 (PM's lane, 0180 §8 note) |
| 8 | **"Changes no page" decided by code:** a mockup call ending on the "no page" question, with no page path in the words (`DesignGate::paths`), records `notpage` as the PM's with its reason (Undo by `page`) | S6 / link 9 (≥22 tickets) | **new** | 3 (the PM's lane, 0180 §8) |
| 9 | **An answerer for call questions:** route each open "asked" question to its role's call (the approve call's kinds, "answer" mode, within the role's authority; Tier 5 to a Decision Brief). Answer the R5 link question from Jason's ruling (#628 move 1990 (3)) as "already set" | S6 / link 10 (80 asks since 13:00Z) | **partly planned:** G18 (open, records only); the routing is **new** | R5 wording: Suggest a change to CLAUDE.md R5 (R20); routing Tier 3 |
| 10 | **Stop the meta-ticket loop:** the privacy step skips Unstick tickets (`TeamRunner.php:815`), the stall step skips privacy-check tickets (`:1855`), and an Unstick or check ticket inherits its parent's gate instead of re-running design. Then consolidate the 196 meta tickets into their roots (QueueReview's consolidate, with Undo) | S7; frees gate-call capacity | **new** (code); the cleanup **new** | code 2; cleanup 3 (the PM, with Undo, as #618's review) |
| 11 | **Lost task calls:** a call with no outcome past its kind's minutes plus a margin gets a machinery outcome ("call-lost", typed in `MACHINERY`), not counted, one retry. Treat Claude Max limits and action errors as machinery too (outcome.py) | S4, S15 | **new** | 2 |
| 12 | **High-risk drafts at Building:** an approve call (Tier 4 executive) may run at Building for "Tier 4 review of the draft", and `onRecord` says "Apply call not started: <why>" for any check result that holds the apply | S13 | **new** | 4 (who reviews: decisions/0180 §4) |
| 13 | **Withdrawn release:** `advance` (or `ReleaseWatch::stuck`) moves an Implementation ticket whose `rel` zip was withdrawn back to Building, clearing `rel`. Data fix for #149 and #169 | S8 | **new** | 2 (data fix backed up, with Undo, R5) |
| 14 | **Verify "wait until <event>"** (0182 §2.4 ruling on #678), then #367 and #667 verify after the 09:13Z nightly pass; #843 apply again | link 21, G7 | **ticketed** T#678 (Building, scope set 00:17Z); G7 open | ruled (CEO, #678) |
| 15 | **ReleaseWatch alarms:** GitHub unread for over N minutes is a ticket; a release about to leave the 2-day window unchecked is a ticket; `before` is never set on a release that carries tickets (check it instead) | S9–S11 | **new** | 2 |
| 16 | **Moves-window guard:** queue.py (or queue-ping) refuses to drop moves the site hasn't applied (the site's last applied `n` exported in build-requests.json); the pull drains until empty, not 50 | S12 | **new** | 2 |
| 17 | **Mirror checkout in scope and collect calls** (#959, #718 reported it empty or missing) | link 4 | **ticketed** T#891 ("A task call couldn't read the live mirror", Building, Ready) | 2 |
| 18 | **Throughput:** more than one draft request per run (`TeamRunner.php:2562`), as a Thresholds value, while 87 tickets are Ready | link 13/14 | **new** | Tier 4 to confirm (draft_* settings) |
| 19 | **Claims holds said on the ticket** (apply waits on another release's claim), once a day | S16 | **new** | 1–2 |
| 20 | **Liveness gauges** for §4.1–4.10 on the Work-queue page (fast vs batch, check pass rate, last apply, task-call outcome overdue, moves lag, open questions by role, meta-ticket count, escalation latency) | §4 | **new** (0182 Settled 6 names the page; the gauges aren't built) | 2 |
| 21 | **Escalation flow in code:** a help request goes to the COO's rule (launch gate and in budget: automatic; money: CFO), then a session is assigned by the site, not by intake rounds | S17; "sessions only on help requests" | **planned:** the ticket "Agents: code-first jobs and the escalation flow" (decisions/0180 note) | 4 (COO/CFO by rule, 0180 note) |
| 22 | **Tier-held groups, records not code:** G5 (CFO Tier 4 on money tickets), G9 (#637, #717 Tier 4, now possible by approve calls), G19 (#222, #224, #755 security Tier 4), G6 (#113, #259, #260, #263, #273: Tier 5 briefs), G12 (#744 switch to run, Tier 3), G8 (PM closes #366, #603, #276, #278, #311, #41) | the tickets in each | **planned** (help-plan.json G5, G6, G8, G9, G12, G19, all "open") | as each group states |
| 23 | **Design auto-approval and tests:** check whether `testsPassed` (`DesignGate.php:282`) blocks Planning tickets whose Done when names tests (#959); if so, require tests at Confirmation, not at design | S18 | **new** (verify first) | 3 (0180 §8 note) |
| 24 | **Keep a fast draft's paid answer when its save fails** (store it; retry the save as the batch does) | S3 | **new** | 2 |
| 25 | Export the hold as the current stage's gate, not Planning's | S19 | **new** | 1 |

Ordering notes:
- 1–2 restore draft speed.
- 3–5 let calls' own records land and let agents fix the runner side. 4 must precede 5, and any fix in tools/ or .github/.
- 6–10 empty the Planning gate's no-answerer holds.
- 11–16 close the silent holds downstream.
- 17–25 are signals and capacity.
- 21 is what removes the CEO's manual intake rounds; it depends on 11 and 20 so escalations are real, not machinery.
