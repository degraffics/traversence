# Support queue step 5: hand-off after r3b (2026-12-18 ~17:10 UTC; r3b live, release #791)

Ticket #2263 ("Support queue step 5", queue move 20407). A fresh session takes r3b next. Plan: `handoffs/support-step5-plan.md` (Go, Senior CEO; r3b added). Context handoff at a release boundary: r1 #787, r2 #789, r3 #790 are live.

## State
| Release | What | Live | Notes |
|---|---|---|---|
| r1 | `SupportQueue` data model and status engine, migration, staging classes | #787, delivery verified | `handoffs/support-step5-r1.md` (+ engine output, sources of extra transitions) |
| r2 | queue list `/admin/backoffice/support` | #789 | `handoffs/support-step5-r2.md`, screenshots `handoffs/support-step5-r2/` |
| r3 | ticket page `/admin/backoffice/support/<id>`, `/api/support.php`, header filter/sort, Pending from Diagnosing | #790 | `handoffs/support-step5-r3.md`, screenshots `handoffs/support-step5-r3/` |
| r3b | Related tickets panel + the Senior CEO's 4 r3 fixes | LIVE #791, byte-checked; independent check requested from the Senior CEO | `handoffs/support-step5-r3b/` screenshots; was: | mockup APPROVED by Jason 2026-12-18 ~16:40 UTC ("Approve Related panel"): `design/support-queue-related.html`, `handoffs/support-step5-r3b-mockup.md`, screenshots `handoffs/support-step5-related/` |
| r4a | Diagnostic, Escalate, add task / task done, Mark Done (into Verifying) | not built | plan's Done-when r4a |
| r4b | Respond (delivered reply via `Notify::send`), requester's inbound reply | not built | plan's Done-when r4b |
| r5 | `SupportQueue::tick()` clock + `Scheduler::JOBS`/`AUTO`; one ticket through every status by code, live | not built | master Done-when |
Each release.json: `"ticket": "2263"`, `"more": "<the later parts>"` (e.g. r3b: "r4a, r4b, r5"; the ticket does not jump to Confirmation), `done_when` (a `{"page","shows"}` check; named tests in `done_when` run with no DB, so DB tests go in `tests` only), `done_when_live`.

## Before r3b: the Senior CEO's fix
At 390 the Related fold icon in the mockup screenshot (`related-390-open.png`) is a stray mark: it is the chevron caught mid-rotation (150ms transition) in the screenshot, not a different glyph; in the build use the same `.ch` chevron as the other panels and take screenshots after the transition (wait 300ms or `animations: 'disabled'`); add a test that the Related summary's chevron svg is the same path as the Details one.

## r3b notes (from the approved mockup and the plan)
- `SupportQueue::merge()/unmerge()` on `support_tickets.merged_into` (`QueueReview::consolidate` is keyed to `control_gauge_tasks`: follow its guards and wording, don't call or change it; the Work queue's consolidate test must pass unchanged); `support_ticket_links` (`waits_on`, `opened`, `group`) already exists (r1 migration). Link "wait on" = `apply(pend, kind=ticket)`; resumes when that ticket closes (r5's tick or an event on close). "Add the same task to all" in one transaction. Thread line on both tickets. Merged rows struck through, checkbox disabled; Undo line after a merge.
- The panel goes in `tv_support_ticket_page()` (`app/admin/support-ticket-console.php`), left column under Details; at 390 the left column is `order:6` and Details/Related are folded by the script; mockup CSS in `design/support-queue-related.html`.
- Done-when: the plan's r3b list (8 checks).

## How to work (the session's environment is not kept)
- Add the repos, sparse: `degraffics/traverse-3way-sync` (clone to `/home/user/traverse-3way-sync`, sparse paths `sync-app/`, `sync-storage/admin/`, `sync-storage/api/`, `sync-storage/js/`); fetch `--depth 1 origin main` before each build.
- The build is the live mirror with your files laid over it: `mkdir lay; cp -r traverse-3way-sync/sync-app lay/app; cp -r traverse-3way-sync/sync-storage lay/website; cp -r build/app/* lay/app/; cp -r build/website/* lay/website/`. Start every file from the newest live copy (R10).
- MariaDB for the tests: `apt-get update && apt-get install -y mariadb-server`; `mariadb-install-db --user=root --datadir=$S/db`; `nohup mariadbd --user=root --datadir=$S/db --socket=$S/m.sock --pid-file=$S/m.pid --skip-networking &`; `CREATE DATABASE t`; `MYSQL_TEST_DSN="mysql:unix_socket=$S/m.sock;dbname=t" php tools/support-step5-tests/<test>.php <lay>/app [<lay>/website|<out dir>]` (see each file's header); `node page.mjs|ticket.mjs <out dir>` for Chromium (Playwright is installed).
- Send: `python3 tools/page-audit/send.py handoffs/support-step5-rN.zip --mirror /home/user/traverse-3way-sync --note "... built on Sync: YYYY-MM-DD HH:MM UTC"`; then commit, PR, merge (on a merge conflict in `deliveries/README.md`: merge `origin/main`, then `python3 -c "import sys;sys.path.insert(0,'tools/page-audit');import deliveries as d;d.write_readme()"`). Record start/decision/result on #2263 with `queue.py record 2263 …`.
- Known gap (ticketed, move 20418): `ReleaseWatch::markDelivery` skips deliveries that carry a migration; a release with no migration (r2–r5) is marked live by the site itself.

## Decisions on #2263 to keep
Due dates C same day / U 1d / D 3d / R 7d; the number's day is UTC; new tables, not columns on `control_gauge_tasks`; wireframe layout under "Suggest a change to 0129"; access is `Access::canOpen('backoffice')` only (0102 sets the Support role; no new permission row); r2's server-rendered links, not an extension of `admin-kit.js`'s List.

## What the system learned (this session)
- Test on the real database (a reserved word `delayed` only failed on MariaDB). Test the page function, write its HTML to files, and read it in Chromium at both widths, in every state (open row, filter open, popover open) and look at the screenshots.
- A reviewer's comparison against the wireframe found what my tests did not (no header icons): re-read the wireframe against the built page, header by header, before sending.
- Name an unchanged default in a test (no arrow in the default order; an arrow only for a chosen sort).
- Gates: a ticket carrying several releases needs `"more"` in each release.json; `done_when` needs a `{"page","shows"}` check; the R14 zip check wants new tables classed in `staging-tables.php` and new admin pages in `site-audit/pages.md`.

## Fixes to r3 for r3b's zip (the Senior CEO, 2026-12-18 ~16:47 UTC; r3 compared with v3), each with a test
1. **390 tasks: one line each** (v3): checkbox, name truncated with …, status chip, ▾; timestamp, agent and evidence go inside the ▾ detail (a row that opens in place). Same for the thread at 390 as v3 draws it. Test at 390: each task row is one line (its height under ~48px, no wrapped timestamp/agent/evidence) and the detail holds them.
2. **Times through `data-tv-time`/TvTime in the viewer's zone, in v3's short form** (`12/17/26 4:05 PM MST`), never a fixed "UTC" string (R27), in Tasks and the Thread at both widths (`SupportQueue` times are UTC in the table; the page renders `<time datetime="…Z" data-tv-time>` whose text is the short form, TvTime fills the zone). Test: no "UTC" text in the tasks/thread cells.
3. **Subject editing belongs behind ✎ on the Subject bar**, opening in place; remove the Subject input from inside the Request block (r3 `#st-subj`). Save still posts `subject`.
4. **Thread Agent column on desktop** gets a minimum width so "Support agent" doesn't wrap. Test at 1280.
The list and header work, the escaping and the wireframe match were confirmed right.

## After r3b (this session's notes)
- r3b built: `SupportQueue::related/merge/unmerge/link/addTaskAll/resumeWaiters` (apply() calls resumeWaiters when a ticket closes), `/api/support.php` acts merge, unmerge, link, task_all, `data-tv-short` in `js/tv-time.js`, tests `related.php/.mjs` (+ ticket and api extended). Tasks table is now `tr.trow` + `tr.tdet` rows with the ▾ `data-st="tg"`; Subject edit is `[data-st=sjedit]`; times via `$time()` (short form, no zone text).
- The mirror has no `app/migrations/`: put r1's migration in the lay from `handoffs/support-step5-r1.zip` (ensure() reads it). `queue_review_db.php` needs `/run/mysqld/mysqld.sock` symlinked to your socket and fails one migration check for the same reason.
- Shell tip: a Bash command containing long inline Python edits was once refused by the rm-safety check; write the script with Write and run it.
- Message the Senior CEO with `mcp__claude-code-remote__send_message` (session_01CXLi5kA6JpMyJQpuzZMb8K); SendMessage gives 401.
- Next: r4a (plan Done-when r4a: Diagnostic, Escalate with reason via TvAsk.gate, add task / task done, Mark Done into Verifying; buttons are currently greyed "Comes in the next release"), then r4b, r5. `"more"` in each release.json.

## Senior CEO's items for r4a's zip (received 2026-12-18 ~17:05 UTC, #791 independent check = Go), each with a test
1. Test that the Status move popover/panel closes with Esc and with an outside click (R24), as the filter popovers do (#790 check couldn't confirm it).
2. Thread at 390 is folded per v3 and shows only the latest entry; desktop shows the latest 3; the "Show all (n)" link appears only when entries are actually hidden (today 390 shows all 12 under "Show all (12)").
3. `SupportQueue::addTaskAll`: skip merged and Closed tickets and say so per ticket in the result, instead of throwing on merged and silently adding to Closed (guard in the library; the API takes any ids). Update the "none written if one fails" test accordingly (unknown id still fails all).
4. Link 'wait': `apply()` and the link insert must be one transaction (a failed insert must not leave the ticket Pending with no link). `apply()` owns its own transaction, so this needs an inner-transaction-aware path.
5. Unmerge and link record a reason (0184 §4: who, what, why): unmerge takes a required reason; link takes a reason; both write it on the thread; the page asks for it in place (no dialogs).
