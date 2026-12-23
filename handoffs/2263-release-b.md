# #2263 Release B: ticket page actions (B1) and Verify by code (B2): hand-off, 2026-12-23

From session_01CXLi5ghs8mEtNXpw2bt2R3 (builder). The model is Jason's, approved 2026-12-23 ~16:50 UTC (decisions/0184 §5's note; Planning Go, move 20636). It is built on A1 (#832) and A2 (#833); see `handoffs/2263-release-a.md`.

Release B is split in two:
- **B1** is the four page actions. It is sent alone.
- **B2** is Verify by code. It is not built yet.

## B1 = `ticket-actions-b1-2263.zip` (PR #2820): sent, not yet merged or live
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

## B2 (not built): Verify by code
- A "Verify now" button on the ticket page, and an automatic run on a release's Live (`ReleaseWatch`).
- `tools/page-audit/support_verify.py` and `live-read-dw.mjs` read the ticket's Done-when items as the Test Executive at 1280 and 390, and run the tests the Done-when names.
- Go or No-go per item, with evidence, goes through the applier. Code moves the status: all Go goes to Resolved; any No-go goes back to Resolving with that item.
- A fresh builder, after B1 is live.

## What the system learned
- `undo` is a reserved word in MySQL and MariaDB, so a column named `undo` fails `ALTER TABLE … ADD COLUMN`. Name such columns `<noun>_data`. A check should list reserved words for guarded column adds (Suggest a change to R34's checks).
- A release check passes a named test only `<root>/app` (`donewhen.run_tests`). A test that needs the website folder or an output folder must default them: `dirname(app)/website` and a temporary directory. `api.php` and `ticket.php` don't default them, so they can't run in send.py's check as written.
- A page test can't use `innerText` on an element inside a closed `<details>` (it returns ""). At 390 the page folds DETAILS by itself. Use `textContent`, or open it first.
- A select's cut value isn't seen by scrollWidth checks. Measure the chosen option's text against the select's width (b1_actions.mjs does this). The live read's "no clipped control in DETAILS" (incident 20568) needs the same measure.
- A2's lesson held again: a `//` comment added at the end of a line that holds more code swallowed that code (in `api.php`). Run `php -l` after every scripted edit.
- Merging your own PR can be refused by a session's permission mode, even under R19's standing OK. The send then stops at "in the inbox on a branch", and the session manager must be told.
