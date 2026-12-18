# Support queue step 5: hand-off after r4a (2026-12-18 ~17:45 UTC; r3c live #792, r4a sent as release #793) — READ "After r4a" at the bottom first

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


## After r4a (this session, 2026-12-18 ~17:45 UTC)
**State:** r3c (the blank Support page fix: `SupportQueue::DDL`, no migration file at run time) is LIVE (#792, byte-checked). r4a is merged to `main` and in release #793 (`handoffs/support-step5-r4a.md` says what was built, `handoffs/support-step5-r4a/` screenshots); confirm "Release #793: Live" and the delivery line in `git log origin/main`, then record the result on #2263 (`queue.py record 2263 result …`). The Senior CEO checks r4a independently: do not verify your own releases.
**Environment (my scratch, gone with the session):** MariaDB at `$S/m.sock` (see "How to work"); `$S/lay` = mirror + the r1 migration file (for engine.php only); a tree WITHOUT `app/migrations` (`layz`) is the one that matters for everything else. Edits were done with small Python scripts (`str.replace` with an assert on the match count) on `build/` copies, then `sync.sh` (cp build over lay). Run order: engine, api, page, ticket, related, r4a, route (php, with the lay dir; engine needs the migration file), then page/ticket/related/r4a .mjs (`node x.mjs <out dir> <lay>/website`).
**Gotchas met:** (1) the live app has no `app/migrations/`; (2) `tv-ask.js` replaces every empty `[data-tv-status]` with a visible Success note at load: never use it as a placeholder; (3) a closed `<details>` menu's buttons still have an offsetParent; (4) the page reloads 900ms after a success (`setTimeout(…,900)`): stub it in browser tests; (5) `TvAsk.gate` is yes/no only: a reason uses `TvAsk.ask` (`required`, `multiline`); (6) the shell safety check refuses `rm -rf dir/*`: make fresh dirs instead; (7) local `main` may be stale: branch from `origin/main`; the Check-out holder's old claims release themselves when their release is live.

### r4b (next): Respond, Go only when delivered (plan Done-when r4b; 0184 §5)
- **Library:** `SupportQueue::reply($pdo,$id,$body,$who,$tz,?callable $send=null)`: privacy check first (nothing private, no 0066 held names: see `Landmarks`/`decisions/0066`; a held name blocks with the reason), then `Notify::send($pdo,'support.reply',['users'=>[sender_uid]],['thing'=>'support:'.ticket_no.':'.n,'thread'=>'support:'.ticket_no,'url'=>'/user/dashboard.php#pulse','from'=>['staff',uid,'Traversence support']],['title'=>…,'body'=>…])`. Read the message's route (`comms_route` rows, stages: pulse created/addressed/delivered; email sent/failed/held) to set `delivered` and the `delivery` text: delivered only when the Pulse row is delivered AND the email route is `sent` (email held by quiet hours or an off switch is "not yet delivered", not a bounce); store it with `SupportQueue::line($pdo,$id,'reply',$who,$body,'','',$tz,1|0,$deliveryText)`. A failed or bounced send is a No-go: `escalate` (tier+1) with the reason. A test seam `$send` returns the route result (the plan's "test-delivery seam"; no real person is emailed in tests or the live proof, R29's spirit).
- **Notify needs a kind:** `Notify::KINDS` has no member-facing reply kind (only `notice.*` by SES). Add one entry in place, e.g. `'support.reply' => ['A reply from our team', 'Our team replied to your request.', 'alert', 'member', 'Messages', true, false, 'system', '']` (columns: name, what, level, for, group, email default, email can be off, engine, cap); check `promiseKinds()/promiseProblems()` and any test that lists kinds (git grep `founder.batch` in tools/) before and after. `Notify.php` is big and shared: claim only that entry, byte-diff it against the live copy.
- **A ticket with no `sender_uid`** (a Founder/System/Agent channel, or an anonymous sender) has nobody to email: Respond is greyed with that reason (R26: say what to do instead).
- **Inbound:** `SupportQueue::inbound($pdo,$id,$body,$from,$tz)`: a thread line kind `inbound`; if Pending · Requester reply, `apply(...,'action_done',…)` (the engine already allows it); a staff API act `inbound` to record a reply that arrived by mail until a real channel exists (no inbound channel is built or decided yet: say so in the release and flag it as a gap with suggestions, don't invent one).
- **Page:** Respond (desktop `.st-acts` and the phone ⋯ menu) opens a composer: at 1280 in place under the buttons, at 390 a bottom sheet that closes with ×, Esc and an outside click (R24); it shows the privacy block's reason in words; after sending, the thread shows "Delivered." or "Not delivered." (already drawn from `delivered`). The disabled title now reads "Comes in the next release of the support queue": replace it with the real reason or enable it.
- **Engine already has:** `verify_pass` refuses without a delivered reply; `hasDeliveredReply()`.
- Tests: `r4b.php/.mjs` in `tools/support-step5-tests/`; the plan's r4b Done-when 1–5; `release.json` `"more": "r5"`.

### r5: unchanged (plan Done-when r5)
`SupportQueue::tick()` (time allowed `ALLOWED` → `time_exceeded`; Pending reminders at 2 days and close at 7 for Requester reply via `closed_no_reply`; Scheduled date resumes by `action_done`; `resumeWaiters` retry for waits), `Scheduler::JOBS` + `AUTO` (R35, R38: events first, the job as backstop), then the one proof ticket on live through every status (channel System, category Request, subject "Support queue live check"; use a verifier name that is not the owner or the Mark Done agent). Live-site actions only the release and the read of its pages.

## After r4b (2026-12-18)
r4b is built and sent (see `handoffs/support-step5-r4b.md`; map `handoffs/2263-r4b-map.json`). Next: r5 with its own map `handoffs/2263-r5-map.json` (map_check.py must pass it before sending; the zip's release.json names `"map"`). Build and test on `python3 tools/page-audit/layover.py <zip> --mirror <checkout> --out <dir>`.

## From the Senior CEO after r4b (2026-12-18 ~17:50 UTC), for r5's session
- comms_messages and comms_route exist on live (migrations ran); map_check's rule on them is being corrected. Confirm Notify::ready() reads the live database (it does: a SELECT on the tables), so Respond isn't silently off.
- r5's proof ticket must show a real reply reaching the test member's account inbox, read on live.
- Gap 2 means "delivered" is confirmable only for the account inbox: change the reply line's wording to say so (e.g. "In their Pulse; email accepted by the mail server") instead of plain "Delivered." (a small r5 change to `SupportQueue::reply` words and the r4b tests).
- The 4 gaps are recorded on #2263.
