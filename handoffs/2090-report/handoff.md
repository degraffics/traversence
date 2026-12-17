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
