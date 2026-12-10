# #609 Queue truth, part 1 (item 8): hand-off, 2026-12-10

Ticket #609, item 8 part 1 of `research/discussions/2026-12-09-batch-stall-and-scheduler.md` (Jason, 2026-12-09: "Item 8 is
approved to build"; "Go ahead", 2026-12-10 ~04:45 UTC). Builder session_01CXLi5j1ycqRpZGYCBop87Q, started by the CEO session.

## Split into releases (R6: one release per session, under 200k context)

- **Release 1: behaviour, with the words that have to change (built and tested, not sent).** `release-1.patch` here, against
  the live mirror plus `verify-donewhen.zip` (#471). Not sent because #471 was still on staging and claims
  `app/lib/GaugeTasks.php` (R10: one release at a time, start from the newest copy). Next session: once #471 is Live and
  synced, `git apply` this patch onto a fresh mirror clone (sync-app = app, sync-storage = website), check the result against
  the newest live copies, run the tests below, take the Design reviewer's look at 1280 and 390 (R7: the row's status words and
  sub-line, the ticket page's Priority section and its editor), then `send.py` with release.json naming `"ticket": 609` and
  `"data_reason"` (below).
- **Release 2: the page (later, a fresh session).** Late and Stalled as their own chips (today they're added to the status
  word and the row's sub-line), a Stalled filter count on the toolbar, the Special request field shown on the row, and
  deleting `tv_cb_wq_row` (dead: nothing calls it, R11).
- Part 2 (renames: New, Ready, Working, Waiting on…, …) stays as item 8 says: later, if still wanted.

## What release 1 does (cited)

- `app/lib/QueueTruth.php` (new): the levels Critical, Urgent, Due, Routine (Jason's words); flags late and stalled;
  "Waiting on…" (Jason, approval, design, a batch answer, a help request, its scope, the release pipeline); the pick order;
  set/ask/onNew/critical/stallCheck.
- Stall times are not new numbers: Critical = priority 1 → 1 hour, Urgent = priority 2 → 4 hours, read through
  `PmCommand::stallMinutes` / `TeamRunner::STALL_HOURS` (decisions/0182 Settled 1, fingerprinted, unchanged).
- `priority` keeps a number, now the level's (1 Critical, 2 Urgent, 3 Due, 4 Routine), so `QueueDispatch::silent`, the drain
  and `PmCommand` keep working; `level`, `level_at`, `asked_by`, `priority_was` are new columns.
- **Mapping (migration `2026-12-10_queue_truth.sql`, safe twice, tested twice on MariaDB):** old 1 → Urgent; 2, 3 and not
  set → Due with a due date, else Routine; the old number kept in `priority_was`. Nothing becomes Critical by mapping:
  Critical needs its live-harm reason and emails Jason (a bulk P1 → Critical would have emailed him for ~275 tickets).
  Way back: `UPDATE control_gauge_tasks SET priority = priority_was WHERE kind = 'fix' AND level <> ''`.
  release.json `data_reason`: "Maps each ticket's old priority 1–3 onto item 8's levels (#609, approved 2026-12-09); the old
  number is kept in priority_was; safe twice."
- States: Working only with a live claim (QueueDispatch::sweep, #434) or a person/session owner active inside its stall
  time (#377); `taken` and `late` are no longer states; On hold is its own state; Waiting on… named.
- The PM sets a priority on every new ticket (`GaugeTasks::add` → `QueueTruth::onNew`: Due with a date, else Routine, with
  a History line). A special request is a tag (`asked_by`) and starts Urgent. A Founder ruling's precedent ticket is Urgent
  (it was "priority 1").
- Critical: dispatched at once (the event) and Jason told by `FounderMail::critical` (Notify kind `founder.critical`), once
  per Critical; once more if it stalls past its hour (the drain's `QueueTruth::stallCheck`).
- The stale "Still missing…" (move 1123): the row shows "Waiting on its scope: …" from the ticket as it is now, and an edit,
  a decision attached or "No decision applies" rewrites the stored hold's words at once (`GaugeTasks::regate`, words only;
  the move stays the drain's).
- `TeamRunner::order` and the drain take Critical, Urgent, Due by date (overdue first), Routine oldest first.
- queue.py: `--priority critical|urgent|due|routine`, `--asked-by`, and `queue.py priority <id> <level>` (#262); a move's
  old number 1–3 goes through the mapping; a PM task call can't set a level.

## Suggest a change to 0163 (Tier 4, COO/CTO to authorize)

`queue_routine_rise_days`, default 7: a Routine ticket older than this joins the Due order as if due that day ("rising as
it waits"). It's a Thresholds setting, so the default can be changed without a release.

## Tests (all pass on the build; MariaDB 10 on the bench)

- `php tools/queue-truth-tests/queue_truth_test.php <build app> <live sync-app>`: 44 checks (levels, mapping, flags,
  Waiting on…, the pick order, the migration twice on SQLite, the wiring).
- `php tools/queue-truth-tests/queue_truth_db.php <live sync-app with the build over it>`: 17 checks on MariaDB.
- `tools/queue-dispatch-tests/dispatch.php` and `silence.php`: the same results as without the build (47/4 and 44/5; their
  failures are the bench's, not this build's: a missing older migration and the GitHub token).

## Overlapping tickets

#256 (P1–P4 bands): replaced by the four levels. #262 (queue.py priority move): done in release 1. #377 ("Working" rows with
ended sessions): Working now needs activity.

## What the system learned

- A stored reason ("Still missing…") must be rewritten by the events that change it, or computed when read; never left.
- `GaugeTasks::gate` asks for design (a GitHub call) as a side effect: never call it from a read path.
- `tools/queue-tests/queue-moves.php` no longer runs (symlinked libs: "Cannot declare class GaugeTasks"); it needs fixing.

## Release 1 sent (session_01CXLi5k2xvnaQ5S51ohwK9B, 2026-12-10)

`queue-truth-1.zip`, built on Sync 04:59 UTC (after #471 went Live); the patch applied clean; tests 44/44 and 17/17.
Design reviewer (1280 and 390): approved after two fixes in `control-console.php`: a ticket's pill carries the whole state
("Waiting on its scope") with only the detail after it, and a Working row's sub-line says "Needs its scope: …", never a
second state. Also taken: Active rows being fixed say "Being fixed" (as the counts do); the late flag's date as the Due
section shows it ("Dec 1, 2026"); "With Builder (…)" on a working ticket; one form "Urgent · a special request of …";
the header counts "N on hold". Left for release 2 (the reviewer's minors): the editor's meanings indented alike at 390
and its ~11px meaning text checked against brand.md's 4.5:1; the special-request label's bracket as helper text; a
wrapped flag starting its line with "·"; the Due ✎ right-aligned (as before). Bench render scripts: the queue and the
ticket page drawn from `queue_truth_db.php`'s database kept (its last DROP removed), the list served from
`tv_cb_wq_list`, the ticket page inside `#cb-sp-wq .wqp-body` with the queue's styles.

## Release 1 Live (2026-12-10 06:27 UTC)

Live as release #476 (`queue-truth-1d.zip`), synced in `Sync: 2026-12-10 06:27 UTC` (9589025); all 11 files byte-match the
build, the migration ran on staging and live; claims released. The way there: #472 (`queue-truth-1`) withdrawn by the
before-and-after check's contributor sign-in failure (the same block withdrew #369 and #380); `queue-truth-1b` (identical
bytes) taken by the site as #472 again and never run; #474 (`1c`) withdrawn for 225 → 221 table rows on the Development tab,
the intended move of idle "Working" tickets out of Active now (#377), named in 1d's `also_changes` (`fewer: rows`,
`at_least: 200`).

## Next: release 2 (a fresh session, R6)

Unchanged from "Split into releases" above (level and flag chips on rows, a Stalled count on the toolbar, the special request
shown on the row, deleting the dead `tv_cb_wq_row`), plus the Design reviewer's minors from release 1: the editor's four
meanings indented alike at 390; its ~11px meaning text checked against brand.md's 4.5:1; the special-request label's
bracket moved to helper text; a wrapped flag never starting its line with "·"; the Due ✎ right-aligned. Start from the
mirror at or after 9589025; render the bench as in "Release 1 sent" for the 1280/390 look. Name any intended drop in rows
on the Development tab in `also_changes` before sending.

## What the system learned (release 1's send)

- A resend with identical bytes is taken as the withdrawn release again ("taken from the inbox (it was already in)") and
  never runs: change something real in the zip (its release.json's note) when resending.
- The before-and-after check counts `tbody tr` on the open page: moving rows into a folded section reads as "Fewer rows".
  A release that re-sorts the queue names it in `also_changes` up front.
- `deliveries.py verify` puts a withdrawn-by-hand delivery (one never given a release number) back to pending; the zip check
  then blocks the next send on it. Mark it withdrawn after verify, or let the site's release record carry it.
- The before-and-after check's "could sign in before and can't after" has now withdrawn three unrelated releases (#369,
  #380, #472) on different test accounts: a candidate check for the session manager (a sign-in retry before it blocks).
