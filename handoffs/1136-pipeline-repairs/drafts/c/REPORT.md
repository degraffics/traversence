# #1136 Pipeline repairs — items 5 (S7), 4 (S8), 3 (S14): what is in this folder

Built on the live mirror at 00c5b9b (2026-12-11 15:18 UTC) and governance origin/main (tools unchanged between HEAD and origin/main).
Nothing committed, pushed, claimed or sent. No admin page changed; no new table; no ruleData change (TeamRunner's fingerprint stays).

## Files
| File | What |
|---|---|
| `teamrunner.diff`, `gaugetasks.diff`, `taskcall.diff`, `draftcheck.diff`, `releases.diff` | Unified diffs (`patch -p1`) against the live copies; re-apply on the newer copies after #1123 / the other agents |
| `app/lib/QueueReview.php` (+ `queuereview.diff`) | Real-path file: `consolidateMeta()`, `metaPlan()`, `metaChain()`; `exempt()` reads `planPaths` |
| `app/lib/*.php` (the other five) | The edited copies the tests ran on (same as the diffs applied) |
| `tools.diff` | Governance repo: `tools/pm-task/{apply_draft,land,outcome}.py` and their tests, `tools/page-audit/queue.py`, `tools/batch-tests/{planstep_test.php,draftcheck_test.php,test_queue_plan.py}` (edited copies under `tools/`) |
| `tools/pipeline-repairs-tests/{meta-loop,withdrawn,tools-only}.php`, `merge.sh` | The new tests (MariaDB) |
| `decision-note-0182.md` | The dated note for decisions/0182 §2.1–2.2 |
No SQL migration: the cleanup is a one-time PHP step (below), the #149/#169 fix is the queue's own read.

## Behaviours, each with its source
Item 5 (S7)
- The privacy step never proposes on an Unstick or check ticket (`TeamRunner::metaKind`, `applies`) — map S7, order 10 ("the privacy step skips Unstick tickets").
- The stall step skips privacy-check tickets as well as Unstick tickets (`stallFor`) — map order 10 ("the stall step skips privacy-check tickets"); #756 "no Unstick of an Unstick".
- A privacy check of a real ticket is still proposed and its Accept still opens the check ticket — decisions/0066, R33 (unchanged code, tested).
- One-time cleanup `QueueReview::consolidateMeta()`, called from `TeamRunner::tick` (one line): each open nested meta ticket, and each first-level Unstick whose ticket is closed, is Consolidated into its root with QueueReview's own `consolidate()` (root withdrawn: retired as History); History line says why, names the root and the Undo; open asks/proposals closed with the reason — map order 10 ("consolidate the meta tickets into their roots (QueueReview's consolidate, with Undo)… the PM, with Undo, as #618's review"); "Retire them, don't delete" (Jason, 2026-12-09, QueueReview header).
- Kept: first-level privacy checks (always; 0066/R33), first-level Unsticks of a ticket still open (0180 §5 role 8: the stall's first step; closed, the stall step would reopen it), anything with a release in flight or in the draft loop (`QueueReview::exempt`).
- Backup: `DbCopies::before` copies control_gauge_tasks, team_runs, control_ticket_sessions first (decisions/0162); it never runs without it. Records: `control_queue_apply`, plan `meta-1136`, one row per ticket with its row before.
- Undo: `python3 tools/page-audit/queue.py undo-review 1136 meta-1136` (existing move → `QueueReview::undoApply`): every ticket open again as it stood, asks/proposals reopened. Runs once; never over its Undo.
- data_reason (if release.json wants one for the PHP step): "Closes the Unstick/privacy meta tickets the loop made (a ticket about a ticket; an Unstick of a closed ticket) by consolidating each into its root; rows kept, copied first, Undo by queue.py undo-review 1136 meta-1136 (#1136, map S7/order 10)."

Counts (site-audit/results/build-requests.json on origin/main, export of 2026-12-11 15:27:51Z; 551 open, 267 meta = 227 Unstick + 40 privacy):
- CLOSED by the rule: 71 = 50 nested (31 privacy checks + 19 Unsticks, depth 2–7; 45 at Planning, 5 at Building, none with a release) + 21 first-level Unsticks whose ticket is no longer open (#761, 762, 769, 779, 780, 792, 793, 819, 829, 872, 895, 984, 991, 992, 1001–1004, 1009, 1034, 1092).
- KEPT: 196 = 187 first-level Unsticks of an open ticket + 9 first-level privacy checks.
- The live run decides from the rows at that moment (the export can't show a closed root's state: done → consolidated then retired with it; withdrawn → retired; consolidated elsewhere → into that ticket), and keeps any in the draft loop (2 of the 50 have a build brief).

Item 4 (S8)
- `GaugeTasks::advance`: a Work ticket at Building/Implementation whose OWN named release's newest site_releases row is `withdrawn` goes back to Building, `rel` cleared; the move's why, a History line and a PM record name the zip, the release number and the release record's last line, and the way back (`queue.py release <id> <zip>`) — map S8, order 13; shape of G24 `TaskCall::notOnMain`.
- The event: `Releases::withdrawAs` (every withdrawal's path) calls `GaugeTasks::onReleaseWithdrawn` (one line, `releases.diff`) — R38.
- Catch-up: the queue's read (`GaugeTasks::queue`), so #149 (releases-parallel.zip, #372) and #169 (pulse-one-dialog.zip, #373) move on the first read after release; no migration.
- `replaces` is not fought: a newer release under the same zip name → left alone; "Replaced by release #N" (Releases::replaceEarlier's note) → `rel` points at #N's zip (chain followed, 5 at most), and on to Confirmation if that one is live.
- Untouched: a pickup's release (gauges.json, not the ticket's own), a release the site never took, rolled back/off states.

Item 3 (S14) — all in `decision-note-0182.md` (map order 4; Tier 2 "Suggest a change to 0182 §2.1–2.2")
- Scope: `DraftCheck::setPlan` and queue.py accept a scope of tools/ or .github/ files when no site file is named (`planPaths`, `toolsOnly`).
- Draft: `collect` carries them from degraffics/traversence main (`repoRead`, via `mirrorRead`'s dispatch, GITHUB_DOCS_TOKEN); a mixed plan's draft carries only the site's files (unchanged).
- Check: same check (untouched `check`, `numbersIn`); `.github/workflows/` → `high-risk` → waits for "Tier 4 review of the draft: pass" (0180 notes of 2026-11-28; the build brief's guard).
- Brief: tools-only apply = `apply_draft.py --repo . --out .`, branch `pm-task-<call>`, no send.py/zip/claims; collect brief lines updated.
- Landing: `land.py --from-call` lands the branch (only tools/ and .github/ files; never rebuilt); `outcome.py` says done + "landed on main with no site release (<sha>)" only when main holds it.
- Evidence and stages: `TaskCall::landed` re-checks with GitHub (`DraftCheck::onMain`), records "Landed on main: <sha>" as the PM's; `advance` moves Building → Implementation → Confirmation, starts verify; Done when steps are confirmed or (no steps) the verify call passed — 0182 Settled 7. GitHub silent: waits, re-asked at the 5-minute backstop (Settled 1). Not in main, or a site/mixed plan: failed call, nothing moves.

## Tests (MariaDB 10.11.14 local, private instance on port 33173)
- New: meta-loop.php 62/62, withdrawn.php 25/25, tools-only.php 52/52.
- tools (pytest, in a copy of tools/): test_apply_draft 13/13 (6 new), test_land 14/14 (5 new), test_outcome 31/31 (3 new); test_queue_plan 3/4 (my new case passes; `test_refusals` fails on unknown ticket 999 on untouched main too).
- Existing, on live+edits: queue_review_apply_db 33/33; stall-route 17/17; sweep 8/8; stale-apply 12/12; task-call-test 48/48; fastlane 24/24; mirrorread 10/10; planstep 45/45 and draftcheck 158/158 after updating the one assertion in each that said "tools/x.py is refused" (in tools.diff; unedited they fail 3 and 1). queue_review_db 32/33 on live and on edits alike (its migration file isn't in the sparse mirror).
- Not run: team-tests/pm-tick.php and team-pm-db.php (fatal on the untouched live copy here too), dispatch.php/silence.php (need a build folder layout), the staging-only team-*-db tests, pm-task.yml itself, anything against GitHub (seams only), php 8.0 itself (php -l on 8.3; syntax kept to 8.0 by reading).

## Left out / follow-ups
1. "A meta ticket inherits its parent's gate instead of re-running design" (order 10): not small (DesignGate, QueueDispatch::scope). The 196 kept meta tickets still hold "a mockup at 1280 and 390". Suggest its own ticket.
2. #756 (Tier 4, Planning) and #735 are existing tickets for this same loop fix (help-plan says "build there"): consolidate #756 into #1136 or name it in the release. #756 also asks "no check on a ticket that names no surface": not built (no source beyond the title).
3. After a withdrawal the ticket is truthfully at Building, but no redraft starts by itself (`decide`: "this batch answer already had its task call", S4). Suggest a change to decisions/0182 §2.4: a withdrawn release's reason rides into a redraft.
4. `META_KEY`'s step runs only when the Team's run isn't blocked (switch on).
5. `DraftCheck::check`/`numbersIn` (claimed by #887) untouched: a tooling draft that adds an upper-case numeric `const` in .js/.mjs gets "questions: add Thresholds.php" unless its line cites a source; and check's words say "the live mirror did not answer" for a repository file. For #887's owner.
6. Order of landing: tools.diff must be on main before or with the site release (old outcome.py fails a zip-less apply as "named no zip").
7. Suggest a change to decisions/0180 §4: name the repository's workflows/secrets in TERRITORIES (today only the draft check guards them).
8. `decision-note-0182.md` needs the queue move number of the CEO's approved scope.
9. R16: no faq.md entry drafted (back-end only; nothing a visitor sees).
