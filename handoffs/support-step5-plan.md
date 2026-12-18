# Support queue step 5: build the queue list and ticket page: PLAN (Planning gate; nothing built)

Ticket: "Support queue step 5: build the queue list and ticket page" (queue move 20407; its id is not yet assigned, see "Needs"). Mockup: `design/support-queue-mockup.html` v3, approved by Jason 2026-12-18 ~16:06 UTC ("Approve both"), from `design/support-queue-wireframes/`. Live code read in `degraffics/traverse-3way-sync`: `GaugeTasks`, `TicketIntake`, `Checkouts`, `app/admin/manifests.php`, `direct-upload-console.php` (the model of a new Config/Back-Office section). The migration map is not in this step (Jason's call, after the page exists): the old Work queue keeps working untouched throughout.

## What is already set (cited, never reinvented: R3)
- **decisions/0184 §1** fields (Ticket #, Channel, Category, Area, Badge, Status, Assigned, Date/Due) and their setters; "a ticket can't enter without a category and an area"; queue sorts Critical first, then highest tier first. **§2** nine statuses, who leaves to where, times allowed (C/U/D/R), Pending's four sub-classes (none enters Pending without one and its detail), Delayed kept within the status it was in. **§3** stage checks and the Done-when form. **§4** claims as a task (a Claim files task; not built here). **§5** each action's method; Reply is Go only once delivered; every result is Go/No-go with evidence. **§7** Jason works the queue himself first; Assigned stays open. **§8** until the page exists `queue.py`/`ticket.py` move tickets; the old pipeline stays off.
- **claude-docs/support-queue-design.md** "The badge" (priority shape and colour, Critical is a red hexagon; tier as a Roman numeral; escalation raises the numeral) and "The ticket page" (summary, request, tasks, thread, buttons Diagnostic, Escalate, Respond, Save, Mark Done). **support-queue-actions.md / releases/support-queue-actions.json**: Diagnose, Escalate, Reply, Verify methods.
- **Existing code to extend, not drop (R3):** `GaugeTasks::PRIORITY` (Critical/Urgent/Due/Routine, 1–4), `TicketIntake::TIERS` (I–V), `TicketGuard` (one open ticket per cause), `ControlLog::add` (the log line each move writes), `Notify::send` (the site's own email + the account inbox, `comms_messages`), `Checkouts` (read-only claims view; the Claim files task is a later step), `Scheduler::JOBS`/`AUTO` (R35, for the clock). The old tables `control_gauge_tasks*` are not altered: no new column on them in this step.
- **R14 / decisions/0109:** a section of the Back-Office module in `app/admin/manifests.php` (`support`), the record at `/admin/backoffice/support/<id>` through the manifest's `item` key; no admin page outside the manifests. **0129 / R15:** the command strip does not apply to the support ticket page (Jason's wireframe has its own buttons: Back arrow, Diagnostic, Escalate, Respond, Save, Mark Done). **Suggest a change to 0129: record pages of the support queue use the wireframe's layout (back arrow and title, action buttons above the panels, state in the Status and Priority selects) instead of `tv_command_strip()`; decided by its tier. Built that way meanwhile; one `tv_command_strip()` wrapper is easy to swap in if the answer is no.**
- **R17/R23/R24/R25/R27**, `design/table-standard.md` (§2 columns, §4 headers, §5 rows, §6 open in place, §7 one visible action + ⋯, §9 server paging and count, §12 phone cards): the mockup already applies them; the build matches the mockup.
- Not set, so not built: Assigned ownership by lane (0184 §7); intake forms; the Claim files task; Pulse redesign; the migration map; the old Work queue page's removal.

## Data model (add-only, safe twice, Bluehost MySQL: R34)
The database of the new tables is found first (`DataMove::GROUPS`, 0110): the control tables' database, beside `control_gauge_tasks`. Created by `SupportQueue::ensure()` (`CREATE TABLE IF NOT EXISTS`, as `GaugeTasks::ensure`) and by one migration `app/migrations/2026-12-NN_support_queue.sql`, run oldest first, no `DELIMITER`, no `IF NOT EXISTS` inside `ALTER` (not needed: new tables only; any later column is guarded by `information_schema`). The migration is run twice in its test. No `UPDATE`/`DELETE` (so no `data_reason`).

| Table | Columns |
|---|---|
| `support_tickets` | `id` INT PK; `ticket_no` CHAR(18) UNIQUE (`TRV-YYYYMMDD-NNNNN`); `at` DATETIME (UTC) and `tz`; `channel` VARCHAR(10) (Founder, Staff, Customer, Business, Audit, System, Agent); `category` VARCHAR(12) (Issue, Request, Question, Correction, Account, Billing, Report, Decision, Alert); `area` VARCHAR(60) (`<module>/<section>` key from the manifests); `subject` VARCHAR(255); `request` TEXT; `sent_by` VARCHAR(120) and `sender_uid` INT NULL; `priority` TINYINT (1–4); `tier` TINYINT (1–5); `status` VARCHAR(12); `status_at` DATETIME; `resume_status` VARCHAR(12) (where Escalated/Pending return to); `pending_kind` VARCHAR(12) (`requester`, `ticket`, `service`, `date`) and `pending_detail` VARCHAR(400) and `pending_until` DATETIME NULL; `assigned` VARCHAR(80); `due_at` DATETIME; `delayed` TINYINT (capacity wait, 0183 §4.5); `merged_into` INT NULL and `merged_at` DATETIME NULL (as `QueueReview::consolidate` does on the Work queue); `legacy_task_id` INT NULL (for the later migration map; unused now); `closed_reason` VARCHAR(400). Keys: `(status, priority, tier)`, `(due_at)`, `(area)`. |
| `support_ticket_seq` | `day` CHAR(8) PK, `n` INT: the day's counter, taken with `INSERT … ON DUPLICATE KEY UPDATE n = LAST_INSERT_ID(n + 1)` so two intakes never share a number; the day is UTC (Suggest: say so on the page with `TvTime`). |
| `support_tasks` | `id`, `ticket_id`, `at`, `task` VARCHAR(400), `action` VARCHAR(20) (from the actions catalogue), `agent` VARCHAR(80), `status` VARCHAR(12) (Open, Working, Done, Blocked), `done_at`, `evidence` TEXT. |
| `support_thread` | `id`, `ticket_id`, `at`, `tz`, `kind` VARCHAR(10) (`status`, `action`, `reply`, `note`, `inbound`), `agent` VARCHAR(80), `body` TEXT, `from_status`, `to_status`, `delivered` TINYINT NULL and `delivery` VARCHAR(255) (reply only), `evidence` TEXT. Status lines are written only by the engine. |

| `support_ticket_links` | `id`, `ticket_id`, `other_id`, `kind` VARCHAR(10) (`waits_on` for Pending · Other ticket, `opened` for a fix ticket it opened, `group`), `at`, `who`, `removed_at` NULL. Linked duplicates are read from `merged_into`. Add-only; a link is ended by `removed_at`, never deleted. |

- Badge is derived, never stored: `priority` + `tier` → "Critical III" (a `SupportQueue::badge()` returning label, shape, colour and numeral; shape and colour never alone: the word is always there too, table-standard §2).
- Time allowed (0184 §2's table) is a constant `SupportQueue::ALLOWED[status][priority]` in minutes; `due_at` is set by code at intake from priority: 0184 §1 says "due by priority" but gives no day figures, so the default is Critical same day, Urgent 1 day, Due 3 days, Routine 7 (one constant, asked under Needs).

## The status engine: one function
`SupportQueue::apply(PDO $pdo, int $id, string $event, array $ctx, string $who, string $tz = ''): array` in `app/lib/SupportQueue.php` is the only code that writes `status`. It reads the ticket `FOR UPDATE`, looks the event up in `SupportQueue::TRANSITIONS` (0184 §2 as data: `[from_status][event] => [to_status, guard]`), refuses an event not allowed from that status (throws a plain-words RuntimeException), writes `status`, `status_at`, `resume_status`, the pending fields, and one `support_thread` line (time, agent, reason, from → to) and one `ControlLog::add`, all in one transaction. It returns `['ok', 'from', 'to', 'line']`.

| Event | From → to | Guard / ctx |
|---|---|---|
| `picked_up` | Incoming → Diagnosing | owner named |
| `cause_found` | Diagnosing → Evaluating | category and area confirmed (the ticket may not stay without both) |
| `closed_duplicate` / `closed_set` | Diagnosing → Closed | reason with citation (ADR or ticket #) |
| `tasks_set` | Evaluating → Resolving | at least one task |
| `escalate` | Diagnosing, Evaluating, Resolving, Verifying (couldn't check) → Escalated | tier +1 (max V); reason required; `resume_status` = where it was |
| `higher_tier_acted` | Escalated → `resume_status` | |
| `pend` | Resolving (and a Reply wait) → Pending | `pending_kind` and detail required (the four sub-classes) |
| `action_done` | Pending → `resume_status` | kind `ticket`: its ticket has closed; `date`: the date arrived; `requester`: they replied |
| `all_tasks_done` | Resolving → Verifying | every task Done (Mark Done) |
| `verify_pass` | Verifying → Resolved | every Done-when item Go with evidence; a delivered Reply exists (0184 §5) |
| `verify_fail` | Verifying → Resolving | the gap named |
| `confirmed` / `three_days` | Resolved → Closed | |
| `not_fixed` | Resolved → Diagnosing | |
| `reopen_same` | Closed → Diagnosing | same problem reported again (TicketGuard's match) |
| `time_exceeded` | any open status → Escalated (tier +1) | only from the clock (`SupportQueue::tick()`, r5) |
Delayed is a flag on the row, not a status (0184 §2, 0183 §4.5); it never counts as a failure.

Also in r1: `SupportQueue::open(PDO, array $in, string $who, int $uid, string $tz): int` (intake: channel, category, area required and validated against the manifests; number taken from the sequence; priority/tier; due; first thread line "Received"; status Incoming; passes `TicketGuard` as `GaugeTasks::add` does) and `SupportQueue::note/addTask/reply` are r4.

## Release split (each sized to finish well under 200k context; a fresh session can take any one from this file and the code of the release before it)
Each release is `send.py` with `"ticket"` in release.json; one release at a time (R10); each ends with a handoff section "What the system learned" in `handoffs/support-step5-r<n>.md`. Every release adds its FAQ lines (R16, from a visitor's view: this is staff-only, so the entry is "coming/for staff": see Done-when 0 of r2) and its `tools/support-step5-tests/` files.

**r1: data model and status engine** (no page; nothing visible). Files: `app/lib/SupportQueue.php`, `app/migrations/2026-12-NN_support_queue.sql`, `tools/support-step5-tests/engine.php`. 
**r2: the queue list** `/admin/backoffice/support`. Files: `manifests.php` (section `support`, status live, `[['html','tv_admin_mod_support']]`), `app/admin/support-console.php` (the list and the badge icons), `js/` (list paging/sort/filter, extending `admin-kit.js` List in place: no copy), `css` in the console, a read-only JSON feed through the manifest's own endpoint. Folding, one-dropdown filter, count and page bar per table-standard §9, 390 cards. 
**r3: the ticket page, read-only and Save** `/admin/backoffice/support/<id>` (the manifest `item` key; first step: read how `item` renders a record that is not a bridge to a legacy page: the directupload/team sections only use `html`; if `item` only takes a URL pattern, extend that one function in place so it can name an `html` renderer, with a test that the existing orders item still works). Summary panel, Request, Tasks (count "n of m complete"), Thread, Status and Priority selects shown (a select change goes through `apply()`/priority setter, never a direct write), Save for the editable fields (subject, category, area, priority). 
**r3b: the Related tickets panel** (scope added by Jason, 2026-12-18 ~16:10 UTC, "Add Related panel", relayed by the Senior CEO; his ask: "is there a way to associate other LIKE types of tickets on the left edge so we can jump or group tickets for task or actions?"). **Mockup at 1280 and 390 goes to the Senior CEO before it is built** (Design gate), so r3b starts with `design/support-queue-related.html`. Left column under Details (Details starts open on desktop), a folding "Related tickets" panel; each row one line: badge, ticket #, short subject, status chip; a click opens that ticket. Groups in order: **Linked** (tickets it waits on, fix tickets it opened, duplicates merged into it), **Same Area** (other open tickets), **Same Category** (other open tickets). Ticking several offers **Merge into this ticket**, **Link** (wait on, or group) and **Add the same task to all**. Phone: one folded "Related (n)" section. Built on table-standard §8 (group rows: one row that opens to its members, counted as one row, part of the component) and on `QueueReview::consolidate`/`unconsolidate` semantics (the old ticket leaves the active queue as "Consolidated into #N", its history kept; Undo until retired; refused for a ticket that is itself merged, or merged into itself). **`QueueReview::consolidate` is keyed to `control_gauge_tasks`, so it cannot take a support ticket; it is not copied or changed: `SupportQueue::merge()`/`unmerge()` follow its guards and wording on `support_tickets.merged_into`, the old Work queue's code stays as it is, and the later migration map folds the two.** Merge and Link write a thread line on both tickets (who, what, why); "Add the same task to all" calls the r4a add-task on each ticked ticket in one transaction.
**r4: the actions.** Two sub-releases so each fits: **r4a** Diagnostic (runs Diagnose's steps 1–2 by code: the ADR check over `decisions/` and `faq.md`, and `TicketGuard`'s duplicate check, writing evidence to the thread; rerunnable), Escalate (reason required; tier +1; the decision-tree path recorded), add task / task done, Mark Done (enabled only when every task is Done; calls `all_tasks_done`); **r4b** Respond (Reply: composes in the thread, sends through `Notify::send` to the requester's email and account inbox, stores `delivered` only once the send's route reads delivered; a bounce is No-go and calls `escalate`; the thread shows the delivery line), and the requester's inbound reply (`action_done` for a `requester` Pending).
**r5: the clock and the live proof.** `SupportQueue::tick()` (time allowed → `time_exceeded`; Pending reminders at 2 days and close at 7 for *Requester reply*; *Scheduled date* resumes by itself), registered in `Scheduler::JOBS` and `AUTO` (R35) and, per R38, also run on the events that matter (a status change schedules the next check) with the job as the backstop; then the one ticket made and moved through every status by code, live (the master Done-when).

## Done when, per release (each a defined check: page, account, width, element, expected value, stage)
Accounts are the test accounts (`live-read.yml`, R7): **Test Executive** (staff, sees the Back-Office module), **Test Staff-without-Back-Office** (`Access::canOpen('backoffice')` false) and **Test Member** (no admin). The Founder path is rendered through seams in tests (no test Founder login exists), as step 3 r2 did; Jason's first live use is his call.

**r1** (no page; Build tests, then Verifying reads one record)
1. Engine · `tools/support-step5-tests/engine.php` · n/a · each row of the TRANSITIONS table above: the allowed event moves the ticket and writes exactly one thread line with from, to, agent, time; every other (status, event) pair is refused with a message · Build test.
2. Guards · same · `pend` without a kind or detail refused for each of the four kinds; `verify_pass` refused with no delivered reply; `all_tasks_done` refused with an open task; `cause_found` refused with no category or area · Build test.
3. Number · same · 20 numbers taken in a loop, and two taken in parallel, are unique and match `^TRV-\d{8}-\d{5}$`; the first of a new UTC day is `-00001` · Build test.
4. Migration · same · the SQL file runs twice on MariaDB 10.x without error and leaves the same columns (`information_schema` read); no `DELIMITER`, `IF NOT EXISTS` inside `ALTER`, `UPDATE` or `DELETE` in it · Build test.
5. Old queue untouched · `queue.py list` and `GaugeTasks::queue()` return the same on a fixture before and after the migration; `control_gauge_tasks` columns unchanged · Build test.
6. Live · after Live and the byte check: the new tables exist (`SupportQueue::ensure` read through the next release's smoke read) · Verifying.

**r2**
1. Section · `/admin/backoffice/support` · Test Executive · 1280 · the Back-Office section list has "Support"; page title "Support queue" · staging.
2. Columns · same · 1280 · header cells are exactly Ticket #, Subject, Category, Assigned, Status, Date, Due, and a badge column (as the wireframe); the first ticket's number is a link to `/admin/backoffice/support/<id>`; Date and Due carry `data-tv-time`, no cut text (table-standard §5) · Build test + staging.
3. Order · same · tickets created in the test with Routine I, Critical III, Critical IV, Urgent II list as Critical IV, Critical III, Urgent II, Routine I · Build test.
4. Badge · same · 1280 and 390 · a Critical row's badge is a red hexagon with the word "Critical" and numeral "III" readable (not colour alone); its `title` reads "Critical, tier III" · Build test.
5. Paging, sort, filter, count · same · 1280 · 120 fixture rows: "1–50 of 120"; Show 10/25/50/100 changes the row count and is remembered; a Status filter through the one dropdown reads "n of 120 match"; sorting Status returns to page 1 · Build test.
6. Folding · same · 1280 · each row opens in place (▾) showing the request, one at a time; one visible action + ⋯ per row · Build test.
7. Phone · same · 390 · `document.documentElement.scrollWidth <= 390`, folded and with one row open; each row a two-line card with margin 3px and corners `.5rem`; no table header row; the page bottom bar has at most two buttons and ⋯ · staging.
8. Access · same · Test Staff-without-Back-Office and Test Member · the page is not served (redirect or the admin's refusal; no ticket text in the body) · staging.
9. Empty · same · Test Executive on an empty queue · the text "Nothing here yet" and the way forward (how a ticket is made) · Build test.
10. FAQ · `app/ui/faq/` has an entry "support queue (staff)", marked coming where not live · Build test (zip check).

**r3**
1. Record · `/admin/backoffice/support/<id>` (a seeded ticket) · Test Executive · 1280 · the summary shows Ticket #, Sent by, Channel, Category, Area, Assigned, Status, Date, Due, Priority exactly as stored; the heading is "Support ticket" with a back arrow to the list; no `tv_command_strip` · Build test + staging.
2. Panels · same · 1280 · Request, Resolution tasks ("n of m complete"), Activity & response thread exist, in that order, each folds; thread rows are time, action/response, agent, newest as the wireframe orders them · Build test.
3. Phone · same · 390 · `scrollWidth <= 390` in the default state (Request open, rest folded) and with Tasks open and one task open; the folded Tasks, Thread and Details bars run the full width (the step-4 lesson) · staging.
4. Save · same · Test Executive · changing Priority from Routine to Urgent writes `priority`, one thread line "Priority Routine → Urgent (by …, reason)", and the list's order follows · Build test.
5. Status select is by code · same · choosing a status the engine refuses shows the engine's message in a `TvAsk.say` notice and changes nothing; the select never writes `status` itself · Build test.
6. Access, unknown id · Test Executive on `/admin/backoffice/support/999999` → a "That ticket doesn't exist" page with a link to the list (R26); Test Member → not served · staging.
7. The old Work queue · its page still loads at 1280 as the Test Executive, same row count as before · staging.

**r3b** (after its mockup is approved)
1. Panel · ticket page · Test Executive · 1280 · "Related tickets" sits in the left column under Details; Details is open on load; the panel folds; rows are badge, ticket #, short subject, status chip, one line each at 1280 · Build test + staging.
2. Groups · same · 1280 · for a seeded ticket the groups appear as Linked, Same Area, Same Category, in that order; Same Area and Same Category list only open tickets, never the ticket itself or a ticket already under Linked; a group with none is not drawn · Build test.
3. Jump · same · clicking a row opens `/admin/backoffice/support/<its id>` · Build test.
4. Merge · same · ticking two tickets and "Merge into this ticket" sets their `merged_into`, they leave the list's active rows, show under Linked as "Merged", each thread gets a line, and Undo restores them open at their old status; merging into a ticket that is itself merged, or itself, is refused with the Work queue's wording · Build test.
5. Link · same · "Link · wait on" puts the ticket in Pending · Other ticket through `apply()` (never a direct write) with the other ticket's number as detail, and it resumes by itself when that ticket closes · Build test.
6. Add the same task · same · with three ticked, three `support_tasks` rows, one thread line each; if one fails none is written · Build test.
7. Phone · 390 · one folded "Related (n)" section with the count; open it, `scrollWidth <= 390`; the ticked-rows action bar is at most two buttons plus ⋯ · staging.
8. Old queue · `QueueReview::consolidate` still returns the same on its fixture (the Work queue's consolidate test passes unchanged) · Build test.

**r4a**
1. Diagnostic · ticket page · Test Executive · 1280 · pressing Diagnostic on an Incoming seeded ticket adds a thread line with the ADR citation ("already set: decisions/0184 §2" for a seeded match) or "open: …", plus the duplicate check's result, each with its evidence line; pressing it again adds a second run, never edits the first · Build test.
2. Escalate · same · the button asks for a reason through `TvAsk.gate`; with it, Critical III shows Critical IV, status Escalated, one thread line with reason and the path; with none, refused with the message · Build test.
3. Mark Done · same · disabled with title "2 tasks not done" while any task is open; with all Done, it moves the ticket to Verifying and the thread shows who and when · Build test.
4. Verifying is by the fixed procedure · same · Verify never runs for a ticket whose session-owner is its builder (the owner field is checked) · Build test.
5. Phone · same · 390 · the actions are at most two buttons plus ⋯ in the sticky bottom bar; each 44px tall; `scrollWidth <= 390` · staging.
6. No browser dialogs · page source has no `alert(`, `confirm(` or `prompt(` (R24) · Build test.

**r4b**
1. Respond · ticket page · Test Executive · 1280 · a reply to a seeded Customer ticket is sent through `Notify::send`; the thread shows "delivered" only after the route's delivered stage (a test seam returns it); a seam returning a bounce shows "not delivered", status Escalated, tier +1 · Build test.
2. No Resolved without a delivered reply · same · `verify_pass` on a ticket with no delivered reply is refused with "A reply must be delivered first" · Build test.
3. Privacy · the reply body is checked before sending: nothing private or held (0066 names) is in it; a held name blocks the send with the reason · Build test.
4. Requester reply · an inbound message on a Pending · Requester reply ticket moves it back to where it was · Build test.
5. Phone · 390 · the Respond composer is a bottom sheet that closes (×, Esc, outside click), `scrollWidth <= 390` · staging.

**r5**
1. Clock · `SupportQueue::tick()` · n/a · a Critical ticket past its 15 minutes in Diagnosing becomes Escalated, tier +1, with the thread line "time allowed passed"; a Routine one within time is untouched · Build test.
2. Pending rules · a *Requester reply* ticket gets its reminder at 2 days and closes with a note at 7; a *Scheduled date* ticket resumes by itself on the date · Build test.
3. Registered · `Scheduler::JOBS` lists it, and `Automation::JOBS` skips when automation is off (R35) · Build test.
4. Live proof · `/admin/backoffice/support` and `/<id>` · Test Executive · 1280 and 390 · one ticket made by `SupportQueue::open` on live (channel System, category Request, subject "Support queue live check") is moved by code through Incoming, Diagnosing, Evaluating, Resolving, Verifying, Resolved, Closed (and an Escalated and a Pending visit, back to where it was); the thread shows each line; the list and page render with no server error and no sideways scroll; evidence is the page read at each status · live, in Verifying (the ticket is a test ticket, closed at the end; no real person is emailed: Respond uses the test-delivery seam, R29's spirit).

## Risks and the standard each release follows
- **One thing at a time on live (R10):** r1 to r5 in order, each live and byte-checked before the next starts; claims are on `SupportQueue.php`, `support-console.php`, `manifests.php` (the `support` section only) and the one `item` function in r3, by function.
- **R3:** nothing in the old Work queue is removed or changed; `--drops` is not used; r3's `item` extension is tested against the existing orders item.
- **R5:** the ticket ticks Support queue step 5 (0184's order of work, Jason's urgent order); no tooling beyond the page, its engine and the clock.
- **R7 and R8:** each release is tested end to end with the failure paths (a refused event, a bounced reply, a missing id), and the playbook's rules apply to each.
- **R11:** test files live in `tools/support-step5-tests/`, never in `website/` or `app/`.
- **R37:** PHP 8.0 (no `readonly`, `enum`, first-class callables).

## Needs
- **The ticket id for queue move 20407 is not assigned** (the same gap step 4 hit): `queue.py record` and `take` are refused without it, so I cannot record start, decisions or end on it. The session manager assigns it; I record this plan's start and decisions on it as soon as it exists.
- Planning questions for the Senior CEO, each with a default I will take unless redirected: (1) the intake due dates by priority (Critical same day, Urgent 1 day, Due 3 days, Routine 7), which 0184 does not state; (2) ticket-number day in UTC; (3) new tables, not columns on `control_gauge_tasks` (keeps the old queue untouched, makes the migration map one mapping later); (4) the "Suggest a change to 0129" above, built as the wireframe meanwhile.

## Next gates
This plan to the Senior CEO → r1 Build → Package (`send.py` door) → Release → Verifying (independent) → r2 … r5; the migration map only after r5, on Jason's call.
