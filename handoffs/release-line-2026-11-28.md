# The release line, 2026-11-28: where it stands (kept current so it resumes cleanly)

Session manager: session_01CXLi5mGX2sg5QS11gg3Wrh. Queue order (the CEO): the pause → task-seed-4 → task-seed-5 → the rules release →
task-seed-6-2 → Run a test ticket → agent 01. One at a time; each is sent only after the one before has its before look done.

| Item | Ticket | State at 14:27 UTC | Next step |
|---|---|---|---|
| The pause, `pause-1a-5.zip` (#335) | The pause… (pause-1a-4) | Before look done 14:11; after look next | Report its verdict. #331 (the same pause) is withdrawn by ruling1-holds-3's "replaces" |
| Ruling 1's holds, `ruling1-holds-3.zip` | Data releases that only add rows… / An incomplete look says… | Sent (#1690); replaces -2, #336, #331. Not live | Report when #331 and #336 show Withdrawn, and its verdict |
| task-seed-4, `task-seed-4-2.zip` | task-seed-4: the goals… | Sent (#1691), "replaces": ["#332"]. Not live | Wait for its before look, then send task-seed-5-2 |
| task-seed-5, `task-seed-5-2.zip` | task-seed-5: every current item… | Live as #341 | Nothing |
| task-seed-6, `task-seed-6-2.zip` | Ready to be vetted: /admin/config/team… | Live as #342 | Nothing |
| publish-on-pass, `publish-on-pass.zip` | A release publishes the moment its check passes… | Live as #343 | Nothing |
| Run a test ticket, `team-test-ticket.zip` | Ready to be vetted… | Live as #344 | Nothing |
| The rules release, `team-rules.zip` | Agent online 01… | #345, on staging in its after look at 18:21 UTC; it carries on by itself | When live, tell the session manager (the one allowed notification): the Founder presses at https://traversence.com/admin/config/team#tm-tree on LIVE, signed in with his own staff login (the approval is kept in `team_settings`, set on live, read by staging after catch-up: `staging-tables.php`): Approve the decision tree, then Raise to Building, then Raise to Implementation (fingerprint `c96dc6ae…`). If blocked: read `site-audit/results/beforeafter/345.json`, fix at the cause, resend with "replaces" |
| Agent 01, the Project Manager | Agent online 01… | Built and verified (`handoffs/team-pm-8/`). Held | After the Founder's one approval: rebuild on the rules release (add `sequence`, `stall` to `BUILT`, its Works words), send |

Rules since 14:10 UTC: one send at a time, each after the one before has its before look done; every release.json names its `ticket`
and, for a resend, what it `replaces`; no batch OK is asked for the seeds.

**Bench (this container):** MariaDB with users `t`/`t` and `tv`/`tv`; a test root is the mirror's `sync-app` plus a build plus the
migrations from the build zips in `handoffs/` (`2026-11-25_*`, `2026-11-26_0180_tiers_roster.sql`). `service mariadb start` after a restart.

**Open with the session manager:** the 22 planned steps are not designed (a change from the list needs a new press, told before that
agent's release); tying a role's "Active" to its passed test ticket (the result is kept on staging); the evidence counts include test runs.


## Stopped at 98% usage (2026-11-28 18:38 UTC, the session manager's word)

Nothing is being built. Live today from this line: #338 ruling-1 holds, #339 task-seed-4-2, #340 the pause, #341 task-seed-5-2, #342 task-seed-6-2 (with task-seed-7's seven tickets), #343 publish on pass, #344 Run a test ticket. In the pipeline: #345 the rules release only. No scheduled check is left running. Next, in order: the notification above once #345 is live; then agent 01 (`handoffs/team-pm-8`) waits for the Founder's approval and is rebuilt on the rules release (add `sequence` and `stall` to `BUILT`, its Works words). Bench notes: `tickverdict.php` needs `.env` two folders above its root; MariaDB needs `service mariadb start` after a restart.

## Resumed 2026-11-28 19:55 UTC (Jason: "Ok to push releases. Releases only."; 20 usage credits added, "use them wisely")

- #345 (the rules release) is live. Jason approved the tree at 19:57 UTC and raised to Building and Implementation at 19:58 (live's History).
- Agent 01, `team-pm-8.zip`, sent at about 20:10 UTC: the live rules file plus the Project Manager's `sequence` and `stall` code, both named in `BUILT`; the FAQ's three entries. No rule changes: `tools/team-tests/built-keeps.php` (6 checks) shows the fingerprint is the live one, so the approval stays. team-pm.php and team-pm-db.php ALL PASS, runner.php 85, test-ticket.php 46. `rules.php` is the rules release's own test (4 built, 27 coming) and no longer fits once an agent's steps are built.
- The mirror hasn't synced since 16:04 UTC: agent 01's files were built on #343 to #345's own files (`handoffs/*/build`). The next build should wait for a sync or do the same.
- Not done: the Project Manager's Works words (a data change, its own ticket); Run a test ticket on staging's Team page is the proof agent 01 counts as live.
- Next, one at a time, each its own ticket (task-seed-6's order): agent 02 onward. None is built; their drafts are in `research/ai-results/` and `handoffs/team-agents-rules.md`. Each adds its code and its step to `BUILT`, and runs `built-keeps.php`.
- `team-wave1-levels.zip` sent at about 20:25 UTC under tickets Agent online 02 to 05 (the Founder's ruling through the session manager, 2026-11-28: "Ive set the rules for agents can't you turn on their permissions based on what I've already approved"): one migration gives 22, 16, 11 and 3 the listed levels (`handoffs/team-wave1-levels/`, wave1-levels.php 10). It has UPDATEs, so the pipeline may hold it for the Founder. Agent 01 (#346) was still waiting for its before look when it was sent.
- Waves 2 to 4: each agent's release gives its own role's level (`handoffs/team-agents-rules.md`, the last table).

## Resumed 2026-12-02 (usage reset; the session manager's order: agents 02 to 05, wave 2, then the Team page's wording and deliveries.py)

- #346 (agent 01) and #347 (wave 1's levels) are live. The mirror is current (04c417a, Sync 2026-11-30 18:46 UTC).
- **The agents' part stops:** all 22 agent drafts in `research/ai-results/w4-agents-and-queue/` ended at max_tokens. Each wrote TeamRunner.php in full from the top and was cut off about half way, before `applies()`, `run()`, `accept()` and `undo()`: none holds its step's working code. The session manager was told (the batch again asking for the changed parts only, or the steps written here). Waiting for its word.
- `team-page-words.zip` sent 2026-12-02 (its draft finished): three sentences on the Team page, four strings in the Work queue's batch, two FAQ openings. `tools/team-tests/ruling1-words.php`.
- Next: deliveries.py (`deliveries-migrations.md`, a docs-repo tool, no site release). publish-on-pass's draft is skipped (live as #343).
- The bench: `tt/website` is a link into the mirror clone. Never copy files into it (it left `releases-pull.php` changed there once; restored with `git checkout`).
- deliveries.py (2026-12-02): the draft verified and in main with `tools/page-audit/test_deliveries.py` (7 tests). A docs-repo tool, no site release. The scheduled audit's next verify regenerates `deliveries/README.md`.
- `team-page-words.zip` merged as PR #1714.
- **The agents' batch again (the session manager's (a), 2026-12-02):** `handoffs/batch-jobs/w5-agent-steps-patches-opus.jsonl`, 22 requests, each on its "Agent online NN" ticket, asking for the changed and added functions only against the live TeamRunner.php (#346), its test and FAQ entry. Batch `msgbatch_019M7wq1zamiKMmV8GBwFyst`, at most about $8.81 (limit $15). Fetch: `python3 tools/batch/batch.py fetch msgbatch_019M7wq1zamiKMmV8GBwFyst --out research/ai-results/w5-agent-steps/`; check every answer is end_turn (cost.json), re-ask only those that aren't, within the cap; then verify and send wave by wave (a 3-way check against the live file, `built-keeps.php`, each agent's test, runner.php, zip check). Agents 04, 12 and 13 weren't in either batch: their older drafts are in `research/ai-results/ready/team-it-manager-11`, `team-editorial-12`, `team-data-and-content`.
- 2026-12-02 01:48 UTC: #348 (the Team page's words) is live. The batch came back: 22 of 22 end_turn, $7.02, in `research/ai-results/w5-agent-steps/` (each: its changed and added pieces of TeamRunner.php, a test, a FAQ entry, release.json). Unverified drafts. Next: agent 02, then 03 and 05 (04 from its older draft), one release at a time.
- **Agent 02 sent** (2026-12-02, `team-agent-02.zip`, ticket Agent online 02): release-watch's code on the live TeamRunner.php, its FAQ entry. How each agent is done from here: `python3 handoffs/team-agents/apply_draft.py <draft> <live TeamRunner.php> <out>`; read `diff <live> <out>/TeamRunner.php` line by line against its row; check the draft's "Not verified" lines in the live code; `php tools/team-tests/built-keeps.php <out>/TeamRunner.php <live> <step>`; the bench (`test-ticket.php`, the 0180 roster migration, the wave 1 levels migration), then the draft's test with `STAGING=1` (add a bench part that runs the whole step); runner.php 85, test-ticket.php 46, team-pm tests; faq.md on the live copy; zip; `send.py` (`--allow-pending` for a release that is live and synced but whose delivery record still reads pending). Each agent's TeamRunner.php is built on the one before it once that is live and synced, or on its build.
- Waves 2 to 4 also need their role's level in their own release (a guarded migration like `handoffs/team-wave1-levels/`, the level from the last table of `handoffs/team-agents-rules.md`).
- 2026-12-02 about 02:00 UTC: agent 02 is #349 (waiting for its before look). **Built and tested, not sent, each waiting for the one before it:** agent 03 (`handoffs/team-agent-03/`, policy), agent 04 (`handoffs/team-agent-04/`, triage, with the new `ItManager.php`, from the older draft), agent 05 (`handoffs/team-agent-05/`, tier4-ops). Each TeamRunner.php holds the ones before it. To send one: check the one before has its before look; if it is live and synced, check the build's base still matches the mirror (`diff` shows only this agent's lines); build its zip from `build/` (release.json and app/); `send.py` with `--allow-pending` for the agents before it that are not live yet. `handoffs/team-agents/stack_draft.py` stacks a draft on the agents already built (line-level additions per function); it reproduces agent 02's sent file byte for byte.
- Wave 2 next (07 schema, 08 privacy; 06, 09, 10 and 11 have no new step): each also gives its role its level (the last table of `handoffs/team-agents-rules.md`), by a guarded migration as in `handoffs/team-wave1-levels/`.
- 2026-12-02 02:36 UTC: agent 02 is live as #349 (its before look took about 25 minutes). Agent 03 sent (`team-agent-03.zip`). Next: agent 04 once 03 has its before look (`handoffs/team-agent-04/build`: ItManager.php, TeamRunner.php, faq.md), then agent 05, then wave 2.
- **Found 2026-12-02 02:37 UTC, told to the session manager:** agent 02's release-watch (#349, live) is inert where it runs. It reads `site_releases`, which `staging-tables.php` lists under NEVER (empty on staging); the runner runs on staging only. Harmless, but the step proposes nothing. Fix to build under its ticket, as "replaces": read the releases' records from git (`deliveries/releases/<id>*.json`) through DocsRepo. The bench had the table, so the test passed: before any agent is called done, check every table it reads is one staging has.
- Agent 07 (schema) as drafted doesn't hold: `GaugeTasks::edit` takes no tier, and a migration file is deleted once run. Its code is to be written here (stacked draft kept in the scratchpad only).
- Agents 03, 04 and 05 read only the Work queue's tables, team_runs, team_settings and the roster, which staging has.


- 2026-12-02 about 03:10 UTC: agent 03 is #350 (on staging, its checks passed). Agent 04 sent (`team-agent-04.zip`: ItManager.php, TeamRunner.php, faq.md). Next: agent 05 once 04 has its before look (its zip carries ItManager.php too if 04 is not live by then), then agent 02's fix (A: a read-only release summary that catch-up carries to staging; Tier 4 by the session manager for the IT Manager, recorded in its README), then wave 2.

- 2026-12-02 03:35 UTC: agent 03 is live as #350; agent 04 is #351 (on staging). Agent 05 sent (`team-agent-05.zip`, carrying ItManager.php unchanged since 04 isn't live yet). Wave 1 is then all sent. Next: agent 02's fix (A), then wave 2 (07 written here, 08 from its draft, each with its level migration).

- 2026-12-02 about 04:10 UTC: agent 02's fix is built and tested, not sent (`handoffs/team-agent-02-fix/`, its README has the Tier 4 record): live writes `release_summaries` at each save, staging gets it with the nightly copy (follows live), `releaseFor()` reads it. Send it once agent 05 has its before look, as `team-agent-02-fix.zip` with `"replaces": "team-agent-02"`: zip `build/` (release.json, app/lib/Releases.php, staging-tables.php, TeamRunner.php, app/ui/faq.md); check first that the mirror's Releases.php and staging-tables.php are still the ones it was built on (`fe17889`), else apply the same edits again. Told the session manager its one difference: the copy is nightly, so a proposal can come a day late.

- 2026-12-02 about 04:40 UTC: agent 07 (schema) is built and tested, not sent (`handoffs/team-agent-07/`, its README says how): written here on the fix's TeamRunner.php, with its level migration (schema-guards: Staff, no department) and `tools/team-tests/agent-level.php`, a test any later agent's level migration can use. Order now: the fix, 07, then 08 (privacy, from its draft with `stack_draft.py`, plus its level migration).

- 2026-12-02 about 05:00 UTC: agent 08 (privacy) is built and tested, not sent (`handoffs/team-agent-08/`), on agent 07's file, with its level migration. Unsent, in order: the fix (`team-agent-02-fix`), 07, 08. Wave 2's 06, 09, 10 and 11 have no step of their own. Next to build: wave 3 (agents 12 and 13 from `research/ai-results/ready/`, the rest from `w5-agent-steps` with `stack_draft.py`), each with `agent-level.php` for its level.

- 2026-12-02 03:56 UTC: agent 05 is #352 (on staging); #351 has its after look. Agent 02's fix sent (`team-agent-02-fix.zip`, replaces team-agent-02). Next, each after the one before has its before look: agent 07 (`handoffs/team-agent-07/build`, with its migration), then agent 08. Lives still to tell the session manager: #351, #352, the fix, 07, 08.

- 2026-12-02 04:24 UTC: #352 (agent 05) is live; #353 (agent 02's fix) is on staging; #351's record still reads "staged" after its after look (told the session manager; #352 carried the same files live). Agent 07 sent (`team-agent-07.zip`, with its level migration: an UPDATE with a data_reason, so it may wait for the Founder's batch as #347 did not). Next: agent 08 once 07 has its before look.

- 2026-12-02 04:55 UTC: **the line is waiting on the session manager.** #354 (agent 07) is on staging but won't publish by itself: a level migration is an UPDATE, so `Releases::rule2` reads it as the data territory and holds it for the Founder (`ReleaseKind::territory` gives "data" for 07's and 08's builds; "" for 03, 04, 05 and the fix). Asked: (a) each agent's zip into the Founder's batch, or (b) one release with all of waves 2 to 4's levels (like #347) and the agents code-only; recommended (b). Agent 08 is held. Also told: #351 and #353 passed their after looks but have no Live line, cause not visible from git. Lesson: before sending, run the site's own rule on the build (scratch `terr.php`: ReleaseKind::territory and changesRows over the build against the mirror).

- 2026-12-02 05:00 UTC: the session manager answered. (1) #351 and #353: the site never acted on their passed verdicts; the fix is sent again as `team-agent-02-fix-2.zip` (`"replaces": ["#353", "#351"]`, the same code, plus one INSERT-only ticket for IT's lane: "A passed after-look verdict isn't acted on"). (2) Levels: (b). One release gives waves 2 to 4 their listed levels (under Jason's delegation, 0180 §2, cited as #347 did); 07 is resent code-only with `"replaces": ["#354"]`; every later agent is code-only. If the levels release holds for his batch, tell the session manager. **Send the next only once the one before is Live**, not just staged, until the lost-verdict cause is known.

- 2026-12-02 05:15 UTC: built, not sent: `handoffs/team-levels-waves-2-4/` (the one levels release, 13 checks); agents 07 and 08 are now code-only (07's release.json has `"replaces": ["#354"]`). Order: `team-agent-02-fix-2` (sent) → the levels release → 07 → 08, each once the one before is Live (the levels release may hold for the Founder's batch: then tell the session manager and go on with 07 once the levels release has had its before look). Before any send: `php tools/team-tests/site-rule.php <bench root> <mirror> name=<build dir>` prints what the site's own rule will say (territory, changesRows).

- 2026-12-02 05:22 UTC: **#354 (agent 07) is live** as first sent: it published by itself at 04:59 UTC and its level migration ran first, so the hold I expected from `rule2` didn't happen (the bench's reading of the rule isn't the site's whole answer: the switch or the batch decides too). No resend of 07. #353 and #351 withdrawn, replaced by #355 (`team-agent-02-fix-2`, on staging, in its after look). Lives so far on their verdicts: #350, #352, #354; stalled: #351, #353. Send nothing until #355 is Live or stalls the same way; then the levels release, then agent 08 (code-only; its base, agent 07's TeamRunner.php, is live).

- 2026-12-02 05:55 UTC: **why #351, #353 and #355 stalled, found** (live read of their rows, run 46819871126): each passed its after look, was logged "publishing by itself", and stopped. Each was uploaded while the release before it was not yet live; when that one went live, live's files moved, and publish refuses to write over a live file it hasn't seen (`Releases::movedOnLive`), with no line on the record. #350, #352, #354 were each uploaded with nothing ahead of them. **Rule for this line: upload a release only when the one before it is Live (or withdrawn), never while one is in the pipeline.** Also: the mirror is still at 01:44 UTC, so the zip check doesn't see what went live since: before a send, check by hand that the build holds every live line (the fix's TeamRunner.php would have taken agent 07's step away). Sent: `team-agent-02-fix-3.zip` (replaces #355): only Releases.php, staging-tables.php and the ticket row (`handoffs/team-agent-02-fix/build3`); #354 already holds the fix's TeamRunner.php and FAQ lines. Next, each only once the one before is Live: the levels release, then agent 08.

- 2026-12-02 06:35 UTC: **#356 (team-agent-02-fix-3) is live**, published within a minute of its verdict: uploaded with nothing ahead of it, which confirms the stall's cause. The levels release is sent (`team-levels-waves-2-4.zip`). Next: agent 08 once the levels release is Live (or the session manager says it is held for the Founder's batch). Then wave 3, one at a time, each uploaded only when the one before is Live.

- 2026-12-02 07:17 UTC: **#357 (the levels of waves 2 to 4) is live** (06:41 UTC, by itself). The mirror synced at 06:35 UTC, so the zip check sees agents 02 to 07 and the fix again. Agent 08 sent (`team-agent-08.zip`, code only, -1 +72 against live). Live now: agents 01 to 05, 07 and the fix; wave 2's 06, 09, 10, 11 have no step of their own. Next to build and send, one at a time, each uploaded only when the one before is Live: wave 3 (12 and 13 from `research/ai-results/ready/team-editorial-12` and `team-data-and-content`, by hand; 14 to 25 the advocates, `ready/team-advocates`; 26 to 30 from `w5-agent-steps` with `stack_draft.py` on agent 08's TeamRunner.php), all code only.

- 2026-12-02 08:05 UTC: **#358 (agent 08) is live.** Wave 2 done. Agent 12 sent (`team-agent-12.zip`: EditorialDirector.php from the earlier draft, wired into agent 08's TeamRunner.php; 36 + 20 checks). Next in order, each uploaded only when the one before is Live, built on the one before: 13 (Front-End Content Writers, `content`, from `research/ai-results/ready/team-data-and-content`; the draft names the role "content-writers", the live slug is `content-editor`), 14 to 25 (the advocates: `ready/team-advocates` is marked TRUNCATED, read it and the rule rows first; they may have no step code of their own), then 26 to 30 with `stack_draft.py`.

- 2026-12-02 08:50 UTC: **#359 (agent 12) is live.** Agent 13 sent (`team-agent-13.zip`: TeamContent.php from the earlier draft with the live slug `content-editor`, wired into agent 12's TeamRunner.php; 23 + 19 checks). Next: agents 14 to 25 are the twelve test-account advocates ("an independent audit that raises tickets"): read their rows in `handoffs/team-agents-rules.md` and `research/ai-results/ready/team-advocates` (marked TRUNCATED) before building; if they have no step code of their own, tell the session manager and go on to 26 to 30 (`w5-agent-steps`, `stack_draft.py` on agent 13's TeamRunner.php, each lazily loading nothing new). Always: upload only when the one before is Live.

- 2026-12-02 09:35 UTC: **#360 (agent 13) is live.** Agents 14 to 25 (the advocates) have no step in the runner: no release. Agent 26 sent (`team-agent-26.zip`, simplicity, stacked from its draft on agent 13's file; 24 checks). Next, each uploaded only when the one before is Live, each stacked on the one before with `stack_draft.py`: 27 (flow), 28 (triage-service), 29 (support), 30 (order-check: reading only, never moves money, R29), then wave 4 (31 to 42). For each: read its "Not verified" notes, cap any new ticket's why at 380, make sure it never takes its own child tickets, run its draft test in staging mode plus the earlier agents' tests, built-keeps, site-rule.php.

- 2026-12-02 10:20 UTC: **#361 (agent 26) is live.** Agent 27 sent (`team-agent-27.zip`, flow, placed by hand; Accept uses `GaugeTasks::stepAdd`, the draft's `addStep` doesn't exist; 27 checks). Lesson for the drafts left (28 to 42): `stack_draft.py` stops when a draft re-types an old line; then place the draft's own blocks by hand (new functions, its applies line, its run and accept branches) and check every GaugeTasks/TeamRoster function it calls exists on live. Next: 28 (triage-service), 29 (support), 30 (order-check), then wave 4.

- 2026-12-02 11:00 UTC: **#362 (agent 27) is live.** Agent 28 sent (`team-agent-28.zip`, triage-service, stacked from its draft on agent 27's file; 23 checks; its advocate half waits on the advocates' audit naming them in a ticket's source). Next: 29 (support), 30 (order-check: reading only, R29), then wave 4 (31 to 42).

- 2026-12-02 11:50 UTC: **#363 (agent 28) is live.** Agent 29 sent (`team-agent-29.zip`, support, stacked from its draft on agent 28's file; 20 checks; it reads the open queue through `GaugeTasks::queue`, on live). Next: 30 (order-check: reading only, R29), then wave 4 (31 to 42).

- 2026-12-02 12:30 UTC: **#364 (agent 29) is live.** Agent 30 sent (`team-agent-30.zip`, order-check, stacked from its draft on agent 29's file; 24 checks; reading only, R29; Accept writes Done when through `GaugeTasks::edit` only while empty). Next: wave 4 (31 tier4-eng to 42).

- 2026-12-02 12:52 UTC: **The session manager changed** (hand-off #1755 in main, the old one archived): reports now go to `session_01CXLi5hNdH1ADK777VHnCUJ`. Agents 31 (tier4-eng, placed by hand) and 32 (tier4-data) are prepared on `claude/agent-31` and `claude/agent-32`, unsent; each goes only once the one before is Live. Lesson: the logbook keeps 400 characters a line and the queue 400 of a why, so a review's checks go as one logbook line each.

- 2026-12-02 13:12 UTC: **#365 (agent 30) is live.** Jason's direction of 2026-12-02 (decisions/0179's note): bundle, parallel releases, look only where it matters, agents from the system. **Wave 4 (agents 31 to 42) sent as ONE release** (`team-wave-4.zip`, `handoffs/team-wave-4/`; twelve tests; `logChecks` for the logbook's 400 characters). Next: task-seed-8 (the new tickets; a migration only, so it can ride beside wave 4: `Releases::movedOnLive` skips migrations), then order 1 (releases in parallel), 2, 4, 6+8, 7.

- 2026-12-02 13:30 UTC, **for whoever takes the line next (this session is near 300k of context; the session manager asked for a hand-off before that):**
  - **In the pipeline:** #366 `team-wave-4.zip` (agents 31 to 42) and #367 `task-seed-8.zip` (four tickets). Send the manager (`session_01CXLi5hNdH1ADK777VHnCUJ`) one line per Live.
  - **Ready, unsent:** order 1, `handoffs/releases-parallel/` on branch `claude/releases-parallel` (pushed). Send it only once #366 is Live (its `faq.md` is built on wave 4's; live doesn't read `built_on` until this release is live). Before sending: fetch the mirror, check live `Releases.php` is still the copy it was built from (the mirror's at `5d3999d`) and `faq.md` is wave 4's plus nothing else; else re-apply on the live copies (the Python in this note's commit history, or by hand: five blocks in `Releases.php`, one FAQ entry).
  - **Then, each on its ticket (task-seed-8's titles), in this order:** order 2 "Look only where it matters: no browser looks for releases that touch no page" (read `BeforeAfter::begin`, `ReleaseKind`, `tools/piece3-tests/reach.py`: a release that reaches no page skips `begin()` and goes straight on by its code checks; money, security, private data, access and 0066 checks never skipped; and the add-only check should read statements, not words inside quotes: `CHANGE <word>` in a title refused task-seed-8's first build); order 4 "The PM agent takes and assigns the queue's tickets"; orders 6 and 8 "One daily digest instead of per-release Live emails"; order 7 "Nightly Pre-flight stuck at 0 of 193 since Nov 29".
  - **The session manager also asked** for the agents' `.env` key name and where it's read, for the Decision Brief: `TeamRunner::AGENTS_API_LIVE` is a constant (false) in `app/lib/TeamRunner.php`; `AiClient.php` reads `ANTHROPIC_API_KEY`; no separate agents' key is read anywhere yet (to be confirmed by reading `TeamRunner::route()` and `AiClient`).
  - **Bench:** agents' tests on `lv_main` (`tt` root); pipeline tests only on their own database (`lv_parallel`, or a copy with `lv_main` replaced): `pipeline.php` and its siblings DROP `lv_main`.

## The queue, in order, for the fresh Builder (written 2026-12-02 13:30 UTC; this session stops after order 1 is sent)

Report to the session manager `session_01CXLi5hNdH1ADK777VHnCUJ`: one line per Live, each blocker. Rulings: decisions/0179's
note of 2026-12-02 (the CEO's eight orders), decisions/0180's last notes (no paid-API tier for agents; 12-hour stall; no agent
in the release path), decisions/0181 §2's note (the release line is "Builder").

0. **In the pipeline:** #366 `team-wave-4.zip` (agents 31 to 42, one release; `handoffs/team-wave-4/`). #367 `task-seed-8.zip`
   is Live (four tickets; `handoffs/task-seed-8/`). When #366 is Live every agent's step is built: BUILT holds all 32 steps.
1. **Order 1, releases in parallel:** built and tested, `handoffs/releases-parallel/` (README there says what changed and
   why). Its state is the last dated line of this file. Ticket: "A passed after-look verdict isn't acted on (#351, #353
   stuck at staged)". Once it is Live, a zip stacked on one not yet live names it in release.json `"built_on"`.
2. **"Agents: code-first jobs and the escalation flow"** (NOT seeded yet: seed it first, at Planning, ahead of the PM
   ticket, with the next seed, `task-seed-9`, as `handoffs/task-seed-8/` does it: rows added only, `seed8.php`'s test as
   the model). ONE rules release (it changes `TeamRunner::ruleData()`'s fingerprint once, so the Founder re-approves on
   the Team page: tell the session manager when it lands, not before): `STEP_AI` becomes code → session (no API rung; the
   agents' key ask is withdrawn, there is no paid-API tier: "the session manager is the AI they have access to");
   `STALL_DAYS = 3` becomes a 12-hour stall for the Project Manager; each live agent's runbooks, templates and escalation
   triggers; the help request on the ticket → the COO's rule approval (1 hour escalation) → the session manager assigns
   a session → the release comes back on the same ticket. **Corrected by the CEO (0180's newest note, 2026-12-02 ~13:45
   UTC):** roles (4) and (5) are NOT restored (they stay retired; 0180's 32 roles are Jason's own). Agent 08 (Privacy &
   0066 Guards, role 25) stays and runs as a background auditor (scheduled and after a release, opening tickets), never
   in the release path. In code it isn't in that path today: its step only proposes on tickets, and nothing in
   `Releases.php` or `BeforeAfter.php` calls an agent. The pipeline's own access and 0066 code check stays.
3. **Order 2, "Look only where it matters: no browser looks for releases that touch no page"** (seeded, #367): a release
   that reaches no page (backend only, rules, migrations adding rows) skips the before and after looks and goes live on
   its code tests; one that touches pages gets the look at those pages only; money, security, private data, access and
   0066 checks are never skipped. Read `BeforeAfter::begin()`/`step()`, `ReleaseKind`, `TeamRunner::backendFile()` and
   `tools/piece3-tests/reach.py` first. Same ticket: the "Migrations only add" check (`Releases::migrationChecks`, line
   ~408 of live, and `tools/page-audit/audit.py` R08) reads `CHANGE <word>` inside quoted text: make it read statements.
4. **Order 4, "The PM agent takes and assigns the queue's tickets"** (seeded): after item 2's rules release.
5. **Orders 6 and 8, "One daily digest instead of per-release Live emails"** (seeded): with releases per day and the
   median inbox to Live.
6. **Order 7, "Nightly Pre-flight stuck at 0 of 193 since Nov 29"** (seeded): find why, fix, and tell the session manager
   whether Jason presses Continue or Cancel.

**How this line worked** (all in this file's earlier lines): build on the newest live copy (fetch the mirror before
zipping; `send.py` blocks a stale mirror); drafts in `research/ai-results/w5-agent-steps/` are stacked with
`handoffs/team-agents/stack_draft.py`; the logbook keeps 400 characters a line and the queue 400 of a why
(`TeamRunner::logChecks`); agents' tests run on the bench's `lv_main` (reset recipe above); pipeline tests DROP `lv_main`,
so run them only on their own database (`parallel.php` makes `lv_parallel`). A migration-only release can ride beside
another (`Releases::movedOnLive` skips migrations): #367 went inbox to Live in 8 minutes beside #366.

- 2026-12-02 13:55 UTC: **#366 (wave 4) is live: all twelve wave-4 steps, every agent's step built.** **Order 1 sent** (`releases-parallel.zip`, `handoffs/releases-parallel/`; 20 checks in `tools/piece3-tests/parallel.php`). Other releases are in flight beside it from the Builder (#368 `work-queue-triage.zip`, #369 `task-seed-10.zip`): no shared file. Not in order 1: W6 (the site adding FAQ entries at publish, `handoffs/adr-manager/delay-2026-12-02.md`), the Builder's next step on the same ticket. The CLAUDE.md R10 and playbook words are main's (the ADR manager's); mine were dropped in the rebase. This session stops here; the queue is the section above, "The queue, in order, for the fresh Builder".
