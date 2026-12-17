# #2090: the standard Report (Builder hand-off)

Jason, 2026-12-17 ~12:30 UTC: "We need a standard format for report … generated from site actual data and available from
session or site request." Then: "Reports are different from status checks" (not #311, left alone).

## What was built (report-2090.zip, PR #2498)

- `app/lib/Report.php`: `Report::read()` (the live records) → `Report::compose()` (pure) → `text()` / `html()`. Five fixed
  sections in order: Objectives, Done, In progress, Needs attention, Numbers. Read only (no write of its own; the queue's own
  steps that run on any read of it run as on the Board, as `QueueRead::export`).
- The Control Board's rail: **Report** (`/admin/config/control?tab=report`), its part loaded in place from
  `/admin/config/control?sreport=1` (`tv_cb_sreport_page`); `admin-control.js` shows it alone, marks the rail, names it in the
  phone's ☰. No page outside the manifests (R14).
- `/api/report.php` (HEALTH_TOKEN, as queue-read.php): JSON, or `?format=text`.
- Sessions: `python3 tools/page-audit/queue.py report`: with HEALTH_TOKEN it reads the endpoint; otherwise it runs
  `live-read.yml` READ=report (curl, no browser), reads the Report from the run's log between markers, then deletes the log.
- FAQ: "I'm on the Traversence team: what is the Report?" (030 topic, 3030).
- Tests: `tools/report-tests/` (report-test, report-numbers-test on MariaDB, test_queue_report.py).
- Screenshots of the built view at 1280 and 390 (fixture data): `report-2090-1280.png`, `report-2090-390.png`.

## Definitions (read from records, nothing new decided)

- Verified Done: closed Done with a verify call's outcome `done` (TaskCall::parseOutcome) or the PM's confirm "closed"
  (DecidingPm::CONFIRM). First time right: its first final verify (done/failed/refused/asked; timeout and stale are the
  machinery's) passed; over the last 30 days.
- Past expected time: the queue's own Late or Stalled flags. Expected time: its due date, else the event its condition waits on.
- Objectives: `decision` records opening "Founder's direction|ruling|word|spec" or "Jason's direction|ruling", with the
  record's "Measure:"; "Now:" shows the number that is that measure, else "no number on the site measures it yet".
- "Since the last report": the last daily report sent (`daily_reports`), else 24 hours.

## What the system learned

- A cloud session can't download a workflow artifact (its blob host is outside the network policy) but can read a run's log
  through `gh api`: a session-facing read goes in the log between markers, and the log is deleted once read.
- `send.py` resets a mirror edited in place, so the build copy must live outside the mirror (handoffs/<ticket>/build) before
  sending; a test that runs PHP against the mirror can leave `sync-app/storage/` behind, which must not be zipped.
- The Founder's directions become measurable only when their record carries "Measure:"; the CEO's records of 2026-12-17 do.
  Records without one show "none recorded with it" in the Report, so the gap is visible, not hidden.
- Open: the Report's Objectives are only as complete as the recorded rulings. Older rulings recorded in other words
  ("Jason, 2026-12-16: …") aren't matched; recording each standing direction as "Founder's direction (Jason, date): '…'
  Measure: …" keeps it in the Report.

## How it ended (2026-12-17 14:15 UTC)

- Live: release #692 (report-2090-5.zip, 13:58 UTC) and #695 (report-2090-6.zip, 14:14 UTC), byte-checked by
  `deliveries.py verify` against Sync 14:15 UTC; claims released. #683, #685, #690 withdrew themselves on staging and
  report-2090-4.zip was never staged (the site matched it to #690).
- Done when (3) and (4) read on live: `queue.py report` returned the Report (`live-report-2026-12-17-1358.txt`);
  Objectives come from the recorded rulings.
- After Jason's steer (recorded on #2090 by the CEO): In progress is one line per stage with its flow since the last
  report, each linking to the Work queue (`#wq-<stage>` opens that section); "Building now" is one table of sessions and
  agent runs (10 rows); only the exceptions are named; the rest is counted.

## What the system learned (from the release's withdrawals)

- The Done-when gate read an admin page's quoted words as every test account (`donewhen.py parse`, who ''), so non-staff
  sign-in pages "missed" words the Executive's page showed. Fixed (PR #2514) with a chain-test case, gate r16 (PR #2517).
  Before deciding a withdrawal is your page's fault, read `site-audit/results/beforeafter/<id>.json`'s blocks by `who`
  and the after screenshot.
- A re-send whose zip is byte-identical to a withdrawn release is silently deduplicated by the site ("already release
  #N"). Change release.json (e.g. "replaces") so it's a new release; recorded on #2067 with two fixes to choose from.
- A zip never staged stays "pending" for the zip check: name it in the next release.json's "replaces".
- A page lazily framed on the board (data-cb-lazy) showed as a different page to the look (`?sreport=1`: "fewer cards").
  Draw a view in place (fetch into the page), and never name a query variant of a board page as a Done-when check.
- The 406 from `/api/stg-csp.php` on the phone board (#683, #690) is open on #58: ModSecurity refused the CSP report,
  so nothing says what was blocked.
- Most recorded Founder directions carry no "Measure:"; the Report now says so instead of guessing.

## The CEO's verify (move 17865) failed two items: r6 (report-2090-8.zip, built on Sync 2026-12-17 19:37 UTC)

- (2) Stage counts: the Report counted the Work queue table's folds (`tv_cb_wq_sections`: Planning 140, Building 2,
  Confirmation 120 at 19:20) while the queue's stage records said planning 89, building 96, confirmation 67, hold 40. Now
  `Report::read` reads the open tickets' stored stage (`control_gauge_tasks.stage`, `kind = 'fix'`, the same rows and key
  `GaugeTasks::report` exports as build-requests.json's `stage`); `stageCounts()` counts by that key and `stageLabel()`
  names it with `GaugeTasks::stageName` (On hold, Audit · Found, Resolution · Brief…). In progress and Numbers say the same
  counts; Open is the sum. Needs Founder is its own line in Numbers ("Waiting on Jason").
- (4) Objectives: only rulings carrying "Measure:" (not "Measure: none"), each with its measure and Now; the rest counted in
  "Directions with no measure set: N (… the CEO sets one when recording the direction)" (`Report::MEASURE_OWNER`).
- Test: `tools/report-tests/report-stages-2090.php` (the exported build-requests.json snapshot, pure; then the 19:17 shape on
  MariaDB against a direct GROUP BY and `GaugeTasks::report`'s export); report-numbers-test and report-founder-late-2090
  updated to the new rules. Screenshots (fixture: the 19:37 export's stages): `report-2090-r6-1280.png`, `report-2090-r6-390.png`
  (no sideways scroll at 390).

## What the system learned (r6)

- The Work queue has two stage readings: the stored stage (`stage`, what the gates and build-requests.json read) and the
  table's fold (`shown`, `QueueTruth::stageTruth`'s reading of the records: 56 stored Building rows show at Confirmation, 38
  at Planning). A report quoting "the queue's numbers" must name which one; the Report now uses the stored stage, and the gap
  between the two is itself a reading worth a check (QueueTruth::odd already names each row's contradiction).
- A Report section that lists every recorded ruling turns into a log; an objective is a direction with a measure. Recording
  "Measure:" with each standing direction is what puts it in the Report; the count of those without one is now visible.

## Where r6 stands (2026-12-17 20:10 UTC)

- Sent twice, withdrawn twice on staging by the same finding, not by its lines: report-2090-8 (#715) and its unchanged resend
  report-2090-9 (#716, Resend fast path): "Access or privacy (0066 included): An error on a view that worked: 406
  /api/stg-csp.php (executive, /admin/config/control, desktop)". Every named test and every Done-when check passed on
  staging. The same 406 withdrew #612, #683, #690 and #699; its fix ticket is #2142 (asked to be taken next, move 18130).
- Next: once #2142 is live, resend `build-r6/` as report-2090-10.zip with `"replaces": ["report-2090-9.zip"]`. Claims on
  Report.php and the FAQ entry are held for it.
- What the system learned: an Access finding blocks on every page whatever its cause, so a board-wide 406 from the CSP
  report endpoint blocks every release that reaches /admin/config/control; resending doesn't help (the fast path re-checks
  the same finding). The fix belongs to the endpoint (#2142), not to the release.

## Resend after #2142 and #58 (the CEO, 20:32 UTC): for whichever builder does it

- Three sends of the same build, all withdrawn on findings outside it: report-2090-8 (#715) and -9 (#716) on the stg-csp
  406 (not this change: `tools/report-tests/report-csp-2090.php`, #2090 move 18153); -10 (#721, the CEO's single resend)
  passed that check but hit "Fewer rows: 233 before, 209 after" on the board's phone view. The check counts `tbody tr`, and
  the Report's only table body is Building now (≤10 rows, unchanged), so the drop is the Work queue moving between the
  looks (#58). Recorded on #2090 (moves 18131, 18153, 18163, 18234).
- The CEO: wait. Once #2142 (stg-csp 406) and #58 (staging's live-data false blocks) are both live (builder
  session_01CXLi5kk7RuUPKte8WzvQbE), send report-2090-11 and tell the CEO (session_01CXLi5krRh77NHabCsYD2vG), who starts the
  independent verify. Don't verify it yourself.
- How: fetch the mirror; check `sync-app/lib/Report.php` is still sha 2e66069e… (report-2090-7) and the FAQ entry unchanged
  (if not, re-apply `build-r6/`'s changes on the new live copy). Set `build-r6/release.json`'s `"replaces": ["report-2090-10.zip"]`,
  zip `release.json`, `app/lib/Report.php` and the FAQ file from `build-r6/` as report-2090-11.zip, then
  `tools/page-audit/send.py <zip> --mirror <checkout> --note "…built on Sync: <time>"`, PR, merge, watch
  `deliveries/releases/` for Live. Claims on Report.php and the FAQ entry run to 23:45 UTC (`checkout.py renew`).
- Tests (MariaDB; `php <test> <live sync-app with build-r6/app over it>`): report-test, report-numbers-test,
  report-founder-late-2090, report-stages-2090, report-csp-2090: all pass on build-r6.
