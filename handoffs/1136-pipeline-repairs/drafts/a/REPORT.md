# #1136 Pipeline repairs — items 7 and 6 (draft for the build session)

Built on the live mirror 00c5b9b (Sync 2026-12-11 15:18 UTC). Nothing committed, pushed, claimed or sent.
Files: `app/lib/TicketIntake.php`, `app/lib/QueueTruth.php` (full); `shared.diff` (GaugeTasks, QueueDispatch, TeamRunner, QueueTruth, staging-tables; applies clean with `patch -p1`; applied copies in `work/app/lib/`); `TicketIntake.diff`, `queue.py.diff` (for review); `tools/page-audit/queue.py`; two migrations; two tests; `release-2-target/SPEC.md`.

## Behaviours and sources
Item 7
- A session's ticket at Tier 1–4 is queued and dispatched whatever its conflicts or territory; only Tier 5 waits for the Founder (`TicketIntake::fromSession` → `settle`). Source: Jason 2026-12-11, queue move 7899; decisions/0180 note of 2026-12-03 (7).
- Conflicts stay on the ticket (`AdrCheck::record`, the flag, both already in `approve()`); Tier 3–4 are held at Planning by `QueueDispatch::scope` for their approve call. Source: 0180 §1, §4; R20. No code change needed there.
- A duplicate (dup conflict or `GaugeTasks::openFor`) makes no second ticket: the draft is discarded with its reason (Undo a day), the move goes on with ticket #N ("already task #N … not made twice"). Source: #618, GaugeTasks::add's one-task rule.
- A territory is Tier 4 in `plan()` (was 5 from `TeamRunner::tier`'s legacy answer). Source: 0180 §4; same mapping as `QueueDispatch::scope:102` and `PmCommand::tierOf:175`. NOTE: this also changes the tier a page draft shows for a territory (5 → 4) and the ADR check's words ("Tier 4, it touches …" instead of "a Founder ruling (Tier 5)"). Without it every territory ticket stayed a Founder hold. Veto = revert the one line in plan() (then territory tickets wait for him again).
- The catch-up (CEO scope addition 2026-12-11): `TicketIntake::catchUp`, run by `QueueDispatch::drain` (one guarded line). Session-opened drafts (uid 0, not Type rules, older than 5 min) are planned again and settled the same way: duplicate of an open ticket → discarded with reason + Undo; Tier 1–4 → queued by tier; Tier 5 stays. A person's drafts (uid > 0, the Founder's) are never read. Mechanism chosen: the existing drain tick, idempotent, no one-time flag: queueing needs `approve()` (PHP), which a SQL migration can't do, and it doubles as the backstop for a draft a crashed move left behind. A draft that can't be queued gets its reason in last_act and isn't retried.
- Words kept true: TicketIntake header and docblocks, start()'s logbook line for a session draft, GaugeTasks comments at ~932 and ~949.
Item 6
- Expedite = a flag (new columns `expedited_at`, `expedited_why`; add-only migration + `QueueTruth::ensure`). Nothing existing meant "ahead of the order": Critical is band 0 and emails Jason; asked_by only starts Urgent. Source: CEO with the Founder 2026-12-11 on move 7895's suggestion.
- Order: `QueueTruth::sortKey` band -1 (covers TeamRunner::order → pick, setLanes, draftBatch); `TeamRunner::draftBatch` re-fronts expedited after its rotate (`QueueTruth::ahead`); `QueueDispatch::drain` both ORDER BYs; `GaugeTasks::report` exports `expedited_utc`/`expedited_why` for sessions (queue.py take/list compute no order).
- Set only with a citation naming the Founder and where recorded (move N, decisions/NNNN or a date); refused for a task call (0182 §2.5), a closed or unknown ticket. '' clears it (Undo). Sets dispatch now (R38). Order only: no gate, tier or level changes; nobody emailed.
- queue.py: `expedite <id> "<citation>"|none`, `new … --expedite "<citation>"`.

## Founder holds found (live lib; admin read-only)
Changed: TicketIntake.php:536-564 (fromSession); GaugeTasks.php:930-933, 949 (words).
Left, Tier 5: GaugeTasks.php:523, 607, 651, 747; QueueDispatch.php:95, 105; PmCommand.php:196, 252; QueueTruth waitingOn; Releases.php:1796, 1876; TeamRunner.php:1149, 2225, 2389; Orders.php:591 and TeamRunner 1159/2929 (refunds, 0178 §1, 0180 §4.1).
Left, set by a decision / not mine to change:
- TicketIntake.php:513 `approve()` Founder-only on the page: his own drafts (0180 notes of 2026-12-02 and 2026-12-03 (7)); UI at admin/control-console.php:2179-2181.
- The reach fence: TeamRunner.php:93-95, 363, 427-440; TaskCall.php:396-415; ItManager.php:127; TeamContent.php:220; admin/control-console.php:1535 (0179's note of 2026-11-26; 0180 §2; narrowed by #1014 move 6005). A non-Tier-5 Founder hold: open point.
- Releases.php:1779 (a data_reason migration "waits in the daily batch for the Founder", ruling 1 of 2026-11-28, only with rule2_autopublish on) — conflicts with R5 "data fixes too"; Releases.php:1065-1071, 2024-2031 (review email, before-and-after incomplete). Not in my files: open point.
- TeamRunner.php:955 (audit when every role is on standby); TeamRunner.php:1910 and admin/team-console.php:24, 27 ("Until R3 … goes to the Founder"): stale words, UI.
- ApprovalMatrix.php:76, 251-254 (founder_only routes; matrix locked, 0180 note 2026-12-03).
- Founder-only actions, not ticket holds: Switches.php:94, StagingSite.php:125, CompanyIdentity.php:110, Releases.php:97, admin/sections.php:1577.
- UI, later release: the PM's thread answer and AI prompt in TicketIntake::answer() say "the Founder"/"Approve it" for session drafts too; faq.md:529; "Approve the target" (release-2-target/SPEC.md).

## Migrations
- `2026-12-11-pipeline-repairs-1136-expedite.sql`: two guarded ADD COLUMNs, no rows changed.
- `2026-12-11-pipeline-repairs-1136-drafts.sql`: discards the three drafts of moves 7093/7193/7496, matched by exact title + opener `Session (session_01CXLi5i9BvotZMgLbweXvpN)` + state 'draft' + uid 0 + no ticket. Ids #16/#18/#19 could NOT be confirmed (move results live only in the site's control_gauge_task_git, not exported); the match is by title, so ids don't matter. It must publish with or before the code: otherwise the catch-up queues those three as Tier ≤4 tickets (migrations run first at Publish, so one release is safe).
  - data_reason (for release.json): "Discards three drafts under Work queue → New tickets that ticket #1136 replaces (queue moves 7093, 7193, 7496; state draft only, by title and opener). Backed up first in pipeline_1136_drafts_discarded; nothing deleted; safe twice."
  - Backup: `pipeline_1136_drafts_discarded` (id, what, who, state/prev/last_act/updated_at before); classed OWN in staging-tables.php (in shared.diff).
  - Undo: on the draft for a day (TicketIntake::undo), or the UPDATE written in the file's header (exact restore).

## Tests (MariaDB 10.11, own instance on port 3317; `DB_HOST="127.0.0.1;port=3317" php <test> <live sync-app> a a/work`)
- intake-tier5.php: 62 passed, 0 failed (on the live code: 30 passed, 20 failed, before the catch-up part was added).
- expedite.php: 50 passed, 0 failed (fatal on the live code).
- Existing, edited files vs live baseline (same results line for line): create-new-ticket-tests/intake.php 39 ok, 4 FAIL then a fatal at line 124 on both (stale test: it approves as a non-Founder); queue-dispatch-tests/dispatch.php 48/3 on both; adr-check-tests/check.php 23/0; queue-truth-tests/queue_truth_test.php 39 ok, 5 FAIL on both (files the folder lacks).
- Not run: queue_truth_db.php (its migration isn't in the repo), queue-tests/queue-moves.php (fatal on live too: class declared twice), anything in a browser, send.py/zipcheck, staging. php -l clean on every edited file; PHP 8.0 syntax by inspection and a regex, not a real 8.0 binary (bench is 8.3).

## Open points
- Suggest a change to decisions/0180 (note of 2026-12-03 (7)): a session-filed ADR / Vision / Rules ticket that only records the Founder's own recorded direction (R20: "his stated direction is the ruling") is queued at Tier 4 for its executive's Prior Ruling Check instead of waiting as Tier 5. Not built: no decision says how the citation is verified; Type rules still waits.
- Suggest a change to decisions/0179's note of 2026-11-26 (the reach fence): its "waits for the Founder" for front-end builds isn't a Tier 5 hold under move 7899.
- Suggest a change to Releases.php:1779's rule (ruling 1, 2026-11-28) to match R5: a data_reason migration goes live on its checks.
- Suggest a change to decisions/0182: expedite also skips cadence waits (the drain's 60-minute recheck). Built: order only.
- Suggest a change to decisions/0182 on who sets the Work queue's target (release-2-target/SPEC.md).
- PmCommand::backstop's order (PmCommand.php:146) is a watch rotation, left as is.
- R16: no faq.md entry drafted (staff-only); faq.md:529 describes the page's Approve, still true.
- Side effects of my run: `git fetch --deepen=1300 origin main` in /home/user/traversence (history only, no working-tree change); sparse-checkout added sync-app/ui, data, scripts in the mirror; mariadb-server installed by apt.
