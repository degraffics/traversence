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
