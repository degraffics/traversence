# #2263 Release B: ticket page actions (B1) and Verify by code (B2): hand-off, 2026-12-23

From session_01CXLi5ghs8mEtNXpw2bt2R3 (builder). The model is Jason's, approved 2026-12-23 ~16:50 UTC (decisions/0184 §5's note; Planning Go, move 20636). It is built on A1 (#832) and A2 (#833); see `handoffs/2263-release-a.md`.

Release B is split in two:
- **B1** is the four page actions. It is sent alone.
- **B2** is Verify by code: `verify-now-b2-2263.zip`, below.

## B1 = `ticket-actions-b1-2263.zip` (PR #2820): merged and live, byte-checked as release #834 (2026-12-23 ~19:47 UTC)
Item 1 of Release B, on A1's one applier (`SupportRun::applyActions`). There is no second write path.

### DETAILS on `/admin/dashboard/support/<id>`
- **Tier**:
  - It has a ✎ for the Project Manager and the Founder only.
  - `SupportRun::tierWhy()` allows the Founder (`Access::isFounder`) or a staff login whose role or title names the Project Manager. Then `Access::can('support.tier')` must also allow it.
  - For anyone else the ✎ is greyed, with the reason as its title (R14, R23).
  - The endpoint gates both the tier and the Undo of a tier change.
- **Done-when**:
  - The row is one line, such as "2 items · from the ticket". Its ▾ fold holds the whole text and its source (`doneWhenOf`).
  - ✎ sets it. It needs a citation (the ruling or approval it carries out) and a reason.

### Other actions
- **Withdraw task**: in the task's ▾ fold. It asks for a reason in the site's box (TvAsk.ask, R24).
- **Record ruling**: in the buttons under the tasks at 1280, and under ⋯ at 390. It records:
  - the quoted words;
  - who said them and when (ISO, shown in the viewer's zone as a `<time>`, R27);
  - where it was said (optional);
  - why it is recorded.

### Undo and the thread line
- The page sends `{act: actions, one: 1, actions: [one typed action]}`. A refusal comes back as the page's error, in plain words.
- A person's set_field, ruling, task_withdraw and undo need a reason (`PAGE_REASON`).
- Each line holds the old value:
  - The text says "(was: …)".
  - `support_thread.undo_data` holds a JSON record. The column is added once in `ensureTaskColumns`, guarded by information_schema (R34). Note that `undo` is a reserved word in MariaDB.
- The new `undo` action reverses one line:
  - If the value has changed since, it is refused ("undo the later change first"). It can't be undone twice.
  - It writes its own line, and the undone line shows an "Undone" chip.
  - An undone ruling leaves the packet's rulings.

### Fixes from the Design gate's incidents 20563 and 20568
- The DETAILS label column takes its own width (1% instead of 36%), and DETAILS selects are .82rem. "Dashboard & Pulse › Support queue" now shows whole at 390.
- A task row shows who and the state ("Support agent · Queued"). The whole agent line, with its reason, is in the ▾ fold.

### FAQ
- New entry: `app/ui/faq/180-work-queue/0050-support-ticket-changes-and-undo.md`.

### Tests (MariaDB, mirror 999d8ba plus the zip)
- New:
  - `tools/support-step5-tests/b1_actions.php`: 35/35 (applier, endpoint, page HTML).
  - `b1_actions.mjs`: 70/70. It runs in Chromium at 1280 and 390, against a `php -S` router that runs the real endpoint and applier. It does each action as the Founder, then its Undo, and checks the staff view's greyed tier.
- Updated to the new lines: `task_contract` 31/31 (`undo` is excluded from its nine types; it is tested in b1) and `api` 50/50 (the page's ruling now has who, when and why).
- Unchanged and passing:
  - task_states 37, no_dead_ends 22, lost_calls 4
  - r5 45, r5c 9, r5d 13, r5f 40, r5g 6, r5h 9, r5i 16, r5t 58
  - ticket.php 27, ticket.mjs 34, related.mjs 20
  - the four `support-tests`
- These fail the same on the live copy:
  - ticket.mjs 4 (headless UTC has no zone label)
  - r4a 1, r4b 1, related 1, route 1

### Design reviewer
- The look at 1280 and 390 is in `design/2263-b1/`: the Done-when form, the Withdraw fold and the ruling line at each width.
- No Design reviewer has looked at it yet. This was built and sent under the Planning Go's "push to live asap".

## Not verified
- **B1 is not merged.** Merging PR #2820 was refused by this session's permission check (auto mode). The zip is in `releases/inbox/` on the branch only.
- The live site, the byte check, and the person's proof on TRV-20261218-00002 (all four actions at 1280 and 390). Ticket 00002's data was not touched.
- Who on live is "the Project Manager" as a person. No staff role holds it, so on live only the Founder's login can set the tier from the page (see the map's gaps).

## B2 = `verify-now-b2-2263.zip` (session_01CXLi5hxQH92ZBfYy1f9TMw, builder): built, sent through a claude/ branch PR, not merged
Release B's item 2, on A1's one applier. Built on the mirror 39bd9ec (Sync 19:47 UTC, B1 live as #834).

### What it does
- **Verify now** on `/admin/dashboard/support/<id>`: after Mark Done at 1280, under ⋯ at 390. Greyed, with its reason as its title, when the ticket has no Done-when, is Closed or merged, or a verify sent in the last 60 minutes has no result yet (`SupportRun::verifyWhy`). The endpoint (`act: verify`) refuses with the same words.
- **On a release's Live**: `SupportRun::onWork('release_live')` (called by `ReleaseWatch::supportLive` for every release) sends it for each linked ticket that has a Done-when.
- `SupportRun::verifyNow` sends `repository_dispatch support-verify {ticket, no, call sv-<id>-<time>, items, by, why}` (`AuditClock::askGitHub`). The items are the Done-when's lines (`verifyItems`, as A1/B1 keep them, through `doneWhenOf`); a ticket number written in an item is sent as that ticket's page (`verifyPages`). Its thread line says what is read, and that it runs while the queue is paused (Verify is code, not a task). A refused dispatch is the page's error, a thread line and an alert (`alertMove`).
- `.github/workflows/support-live-read.yml` has a new `ticket` job on that event: `tools/page-audit/support_verify.py ticket` reads each item's pages once, as the test Executive at 1280 and 390 (`verifier_read.run_all` → `live-read.yml read=verify` → `live-read-dw.mjs`: the item's own quoted words and the layout checks), and runs the tests the item names on the live mirror with a local MariaDB (`donewhen.run_tests`). Per item: Go, No-go or Unread (could not be read or run, or names nothing the code can read: the machinery's, never the ticket's), with its evidence and the run's link.
- The result is one move, `verify_ticket`, in `releases/support-moves.json` (committed on main). `fromGit` applies it through `applyActions`' new `verify` action, which only `code` may send (`applyVerify`): one thread line per item, then code moves the status through the engine:
  - every item Go: Verifying → Resolved (`verify_pass`, the items as evidence); from Resolving it first takes `all_tasks_done` as "the system (Verify by code)" (so the verifier is never "the one who did the work"). The engine's guards still hold and are said on the line: open tasks, a reply not yet delivered.
  - any No-go: Verifying → Resolving (`verify_fail`), and each No-go item becomes a task for the Project Manager ("Done-when item N (Verify No-go, call …): …"). The round's verify tasks end with the code's result.
  - Unread and no No-go: the status stays, with the Next.
  - Its summary line says "It ran while the support queue is paused" when it did.
- A ticket with its OWN Done-when (`support_tickets.done_when`) is decided by its own Verify: the release's own read (`onWork('verify')`) is kept on it as evidence only.
- FAQ: new `app/ui/faq/180-work-queue/0060-support-verify-now.md`.
- The pause file and `support-task.yml`'s disabled state are untouched.

### Tests (MariaDB 10, lv_main; the mirror 39bd9ec plus the zip)
- New `tools/support-step5-tests/b2_verify.php` 27/27 (with the pause file, as live), `b2_verify.mjs` 18/18 (Chromium, 1280 and 390, the real endpoint and applier behind `php -S`), `test_support_verify_ticket.py` 8/8.
- Updated: `task_contract.php` 31/31 (`verify` is left out of its action types, like `undo`).
- Unchanged and passing on a copy without the pause file: task_states 37, no_dead_ends 22, lost_calls 4, r5 45, r5c 9, r5d 13, r5f 40 (second argument: the repo root), r5g 6, r5h 9, r5i 16, r5t 58, page 36, ticket.php 27, b1_actions.php 35, b1_actions.mjs 70, api 50, test_support_move_result, test_r5t_move.
- Fail the same on the mirror without the zip (not counted): r4a 1, r4b 1, r5a 1, related 1, route 1, engine 1, ticket.mjs 4.
- The page's look at 1280 and 390 (Verify now, and the results) was checked from the test's screenshots; no Design reviewer has looked at it.

### Not verified
- Nothing live: this session never verifies its own release. The person's proof on TRV-20261218-00002 (Verify now → per-item lines → status) is after the byte check.
- The `ticket` job in Actions has not run: it starts on the first press after this PR is on main. It needs `MIRROR_READ_TOKEN` (as pm-task.yml has) and the job token's `actions: write` to start live-read.yml.
- Whether 00002's own Done-when items name pages or tests: an item in prose only ("the status follows") is Unread by code, and says so.

## What the system learned
- B2: verify_pass refuses a verifier who moved the ticket into Verifying ("the one who did the work"). A code verify that walks Resolving → Verifying itself must make that move as the system, not as the verifier.
- B2: the applier's own line starts "Applied (<source>, <who>): …", and `who` may hold brackets ("support-live-read (workflow run 1)"). A pattern like `\([^)]*\)` stops at the first ")"; match `\(.*?\): <type>: `, and look a result up by `%…%`, not by the line's start.
- B2: the ticket page's top row (Diagnostic, Escalate, Status, Priority) is full at 1280: a third button there pushed Priority onto its own row. New page actions go in the row under the tasks (and ⋯ on the phone), and the phone's `.st-top` buttons are hidden, so a test must press the ⋯ menu's copy at 390.
- B2: donewhen's quote pattern takes 3 to 200 characters, so a quoted "Go" is no word to look for; and `donewhen.parse` gives a clause's quoted words only when the clause names a page. An item that names a ticket number needs its words taken from the item itself.
- B2: send.py's door takes a release's named tests only under `tools/*-tests/`.
- B2: the support tests write their HTML into the folder they are run from. Run them from a scratch folder, not the repository.
- `undo` is a reserved word in MySQL and MariaDB, so a column named `undo` fails `ALTER TABLE … ADD COLUMN`. Name such columns `<noun>_data`. A check should list reserved words for guarded column adds (Suggest a change to R34's checks).
- A release check passes a named test only `<root>/app` (`donewhen.run_tests`). A test that needs the website folder or an output folder must default them: `dirname(app)/website` and a temporary directory. `api.php` and `ticket.php` don't default them, so they can't run in send.py's check as written.
- A page test can't use `innerText` on an element inside a closed `<details>` (it returns ""). At 390 the page folds DETAILS by itself. Use `textContent`, or open it first.
- A select's cut value isn't seen by scrollWidth checks. Measure the chosen option's text against the select's width (b1_actions.mjs does this). The live read's "no clipped control in DETAILS" (incident 20568) needs the same measure.
- A2's lesson held again: a `//` comment added at the end of a line that holds more code swallowed that code (in `api.php`). Run `php -l` after every scripted edit.
- Merging your own PR can be refused by a session's permission mode, even under R19's standing OK. The send then stops at "in the inbox on a branch", and the session manager must be told.
