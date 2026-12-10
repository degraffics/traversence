# #618 One organized queue (item 10): hand-off, 2026-12-10

Ticket #618, item 10 of `research/discussions/2026-12-09-batch-stall-and-scheduler.md` (Jason, 2026-12-09: "every one needs
to be reviewed, slotted as under review and then once a new ticket consolidating like actions gets a new ticket issued in
proper priority and the old tickets should be phased out"; "Retire them, don't delete"; 2026-12-10: "Lets get our list pushed
and confirmed… the agents consistently working on the queue by morning"). Builder session_01CXLi5kee2p5XsJsxGoy6Rs, started
by the CEO session (session_01CXLi5ikaekh9wqHbiZfE3e).

## Release 1: Live (#479, queue-review-1.zip; Sync 2026-12-10 07:45 UTC, byte-matched)

- `app/lib/QueueReview.php` (new): `pause` (Under review: `review_at`, `review_why`), `resume`; `consolidate` (closed as
  withdrawn with done_how "Consolidated into #N", `merged_into`, History on both), `unconsolidate`; `retireDone` (the new
  ticket done → its old ones get `retired_at`: in no list, never deleted), `unretire` (back open). Exempt from the pause:
  a release named or Implementation/Confirmation, a Resolution at waiting, level critical, and the live draft loop (an
  ai_batches row sending/sent; a "Draft check: pass" not yet reviewed; a "Plan set:" record with site files in in_scope).
  `paused()` reads the row now, so a paused ticket that becomes Critical or gets a release runs.
- `GaugeTasks::queue`: state `review`; retired rows left out; `retireDone` on every read. `counts` has `review`.
  `fromGit`: moves `review`, `unreview`, `consolidate` (new id), `unconsolidate`, `unretire`; a PM task call can't send them.
- `QueueDispatch`: `dispatch`/`gateRun` skip a paused ticket (no agent step); the drain's two queries skip `review_at`.
- `control-console.php`: row word "Under review" (held tone) and "Consolidated into #N"; the page's pill "Under review" /
  "Consolidated" (Design reviewer: pass, its wording tweaks taken).
- `app/migrations/2026-12-10_queue_review.sql`: five columns only, safe twice. No rows changed.
- queue.py: `review <id> --note`, `unreview`, `consolidate <id> <new>`, `unconsolidate`, `unretire`.
- Tests: `php tools/queue-review-tests/queue_review_db.php <live sync-app with the build over it>` (MariaDB; all pass);
  queue_truth_db and queue-dispatch tests unchanged from the live baseline (47/4, 44/5: the bench's).

## Step 2: the batch review (sent)

- Export: live-read `queue-review` (new; `tools/page-audit/live-read-queue.mjs` deep mode): each open ticket's words,
  creator, level, owner, lane, and its newest 15 History lines (each read from its own control_log row: data.php's `rows`
  carry only `_pk`, the label, which for control_log is `tz`, and the time). Printed base64 in 60,000-character lines.
  Run 48497277300: 625 open tickets, 479 release records → `research/ai-results/618-queue-review/queue-review-export.json`.
- Jobs: `build_jobs.py` → 13 jobs by area (Opus 5.5, effort medium, 40,000 output tokens), each with the index of all open
  tickets and the release list. Batch msgbatch_012jVSqAjT7pMymPPnf75W2E, limit $8 (estimate ≤ $6.70).
- Fetch: `python3 tools/batch/batch.py fetch msgbatch_012jVSqAjT7pMymPPnf75W2E --jobs research/ai-results/618-queue-review/jobs.jsonl --out research/ai-results/618-queue-review/`
  then `python3 research/ai-results/618-queue-review/summarize.py` (proposals.json, proposals.md, the coverage check), and
  message the CEO the path. The CEO reviews first (step 3); nothing is applied before the review is recorded on #618.

## Step 2 result (2026-12-10)

Batch ended 13/13, real cost $3.80. `summarize.py`: 81 new consolidated tickets replacing 364 (15 urgent, 26 due, 40
routine; none Critical), 63 already done (evidence), 77 no longer needed (why), 121 kept; 625/625 answered, coverage clean;
24 flags for the CEO (Jason's tickets or exempt ones proposed done or not needed). For the CEO's review:
`research/ai-results/618-queue-review/proposals.md` (and `proposals.json`). Nothing applied.

## Next (release 2, a fresh session, after the CEO's recorded review)

1. `TeamRunner::pick` (or `mayWork`) skips `QueueReview::paused($t)` (the Team's backstop; the file was claimed by #628's
   redraft-feedback.zip when release 1 went out).
2. A `new` move with `"replaces": [ids]`: the new ticket is made, then each old one is consolidated into it in the same move
   (so the apply needs no second round for ids). The apply script then writes the reviewed groups as such moves (`queue.py
   batch`, ≤110 moves a commit: the 400-move window), plus `review` moves for every other non-exempt open ticket only once the
   consolidation is ready, `withdraw` with reason for "no longer needed" / "already done (evidence)" as the CEO decided.
3. Clearing on reviewed tickets: stale claims (`free`), open proposals and repeated asks (answered with their reason), and the
   inboxes restocked by the corrected area-to-role mapping (#159; `TeamRoster::LANE_ROUTES`, RETIRED_LANES), at the right
   stage, in item 8's order.
4. Step 4: a new ticket names its goal and passes the duplicate check (R3/R20; `GaugeTasks::add` / `TicketIntake`).
Any bound (how similar is a duplicate, how many moves at once) is a Thresholds setting suggested for Tier 4 on #618.

## Release 2: Live (#482, queue-review-2-2.zip, 08:25 UTC; #481 withdrew itself: staging's database refused connections during its after look; applied by move 1786) (queue-review-2.zip, built on Sync 2026-12-10 08:00 UTC; builder session_01CXLi5jJZWjYzTVUmYXAnbC)

- `QueueReview::apply` (the reviewed apply): reads its plan from main (`research/ai-results/618-queue-review/apply.json`, by
  its sha1) when a queue move asks (`queue.py apply-review 618 research/ai-results/618-queue-review/apply.json`). The tables
  copied first (DbCopies, 0162); Under review only while it runs; per group: an in-flight anchor kept (plan, drafts, review
  untouched) or a new ticket issued (title, goal, Done when, level, tier, due, lane through RETIRED_LANES, the brief as a
  record) and the old ones consolidated; done only with a live cited release; retired as History; kept. Any ticket exempt at
  apply time (a release in flight, the draft loop, a Resolution waiting, Critical) is kept, with why. Clearing: closed
  tickets' open proposals settled and asks answered with the reason; on open ones the older of repeated asks/proposals and
  claims silent past QueueDispatch::SILENT_MINUTES. Restock: lane, then the gate (dispatch with no agent step during the
  apply: `QueueReview::$applying`), in item 8's order. Safe twice (`control_queue_apply`, one row per step); Undo:
  `queue.py undo-review 618 618-r2` (each ticket back from its row before; issued ones withdrawn, kept).
- `TeamRunner::pick` skips state `review`. `new` moves: `replaces` (consolidated in the same move), a plain move names its
  goal, the same title as an open ticket isn't made twice (`QueueReview::duplicates`; the intake flags it as `dup`).
- The plan: `tools/queue-review-tests/build_apply.py` applies the CEO's move 1764 to proposals.json: 67 new, 9 anchored,
  354 consolidated, 44 done, 79 retired, 139 kept (625). Seven "already done" were kept because their cited release isn't
  live (#215 #405, #274/#275 #408, #298 #426, #603/#646 #440, #273 none named): listed in apply.json's problems.
- Tests: `php tools/queue-review-tests/queue_review_apply_db.php <app>` (all pass), release 1's queue_review_db (all pass),
  queue_truth_db, dispatch (47/4) and silence (44/5) the same as the live baseline. A bench run of the real plan on the
  exported 625 tickets: the tally equals `expect`, twice the same, Undo back.
- **Suggest for Tier 4 on #618 (Thresholds):** how similar a different title may be before it's a duplicate (today: only the
  same title, folded), and how many moves at once (the apply runs as one move, resumable).
- Next after Live: the apply move, then a live read (`queue-review`) comparing the counts with `expect` and the anchors' plans.

## Release 2 verified on live (live read run 48505766348, 08:37 UTC)

240 open tickets = 67 new (all 67 titles open) + 9 anchors (open, at Building, their scope/plan kept) + 139 kept (all open)
+ 25 made since the export (#683–#774). Of the plan's 354 consolidated, 44 done and 79 retired, none is open. Matches `expect`.

## What the system learned (release 2)

- A before-and-after look can fail on "Database connection failed." (staging's PDO connect) for every account at once: that is
  staging unreachable, not the release; #481 withdrew itself on it and the same files passed as -2 twelve minutes later.
- The apply's own History lines read "Task #618: …" (a colon), which the ticket History's filter ("Task #618 ") doesn't show;
  the tally is in control_queue_apply and the move's result. Follow-up wording, not a fault.
- The artifact host (blob.core.windows.net) isn't reachable from a session: read the live-read export through its log (to_log).

## What the system learned

- The admin data API's `rows` returns only `_pk`, a label column picked by name (else the first string column: `tz` for
  control_log) and a time; any export needing a column reads `row` per id. #151's export lacked words for the same reason.
- live-read's log export must be encoded (base64), never raw JSON (GitHub's masking turns `{` runs into `***`).
- A run's log holding ticket text can't be deleted from a session (refused as oversight); it expires with the repo's
  log retention. Prefer the artifact where the proxy allows it.
