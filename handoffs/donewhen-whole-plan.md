# A support ticket's Done-when is never cut silently: Planning

Work ticket: queue move 21221 (machinery, Jason's rule move 20950). Builder: session_01CXLi5jkxGNj998PySqXg77.
PM / session manager: session_01CXLi5i9BvotZMgLbweXvpN. Read on the live mirror `degraffics/traverse-3way-sync` e9109d1
(Sync 2026-12-24 18:34 UTC), and this repo's `main` 7521f8f.

## The bug

`SupportRun::applyActions` set_field done_when (sync-app/lib/SupportRun.php:1356) keeps `mb_substr(trim($v), 0, 2000)` and says
nothing. Ticket TRV-20261218-00002's 9-item Done-when (support move 243) was stored as its first 2,000 characters (5 items), and its
Verify (move 283) read 5 items: it would have resolved the ticket on half its checks. The column is `TEXT` (SupportQueue.php:190),
so 2,000 is not the column's limit; nothing on the ticket says a cut happened.

## Integration map: every place a support ticket's Done-when is cut or capped (live mirror e9109d1 and main)

| # | Where | What it does now | Change |
|---|---|---|---|
| A | `SupportRun::applyActions` set_field done_when (SupportRun.php:1356) | cuts to 2,000 chars, silently | limit raised to `DONE_WHEN_MAX` = 8,000 characters (fits `support_tickets.done_when` TEXT at 4 bytes a character, and old + new in `support_thread.undo_data` TEXT); over it, or over what Verify reads (B), **refused** with the limit named and nothing cut: "the Done-when is N characters; the limit is 8,000 …". The Undo record (old + new JSON) is checked against TEXT's 65,535 bytes; over it, refused (an Undo is never lost). |
| B | `SupportRun::verifyItems` (SupportRun.php:802) | each item cut to 1,000 chars, list capped at 20 items, silently | kept as Verify's read size (`VERIFY_ITEMS_MAX` 20, `VERIFY_ITEM_MAX` 1,000); new `SupportRun::doneWhenProblem(string): string` names what is over (count, the item and its length). set_field refuses such a Done-when (A). For one that came from elsewhere (its Work ticket's, the request's words) `verifyWhy` greys Verify with that reason ("Its Done-when has 23 items; Verify reads 20: shorten or split it first (Details, Done-when ✎)"), so Verify never reads part and resolves on it. |
| C | The thread line of set_field (SupportRun.php:1359) and Undo | new and old each shown to 600 chars, silently | the line keeps its 600-char preview and says when it is a preview: "… (2,960 characters, 9 items in all: the whole Done-when is in Details, and this line's Undo keeps it)". `undo_data` already keeps both whole (A's byte check guarantees it). |
| D | `SupportIntake::takeDoneWhen` (SupportIntake.php:218) | cuts a Work ticket's or a session record's Done-when to 2,000, silently | over `DONE_WHEN_MAX` or with `doneWhenProblem`: not taken; one thread line says why, with the limit, and the next step (the Project Manager sets it with a cited set_field). Otherwise taken whole (no 2,000 cut). **Waits on #2380**: SupportIntake.php is claimed whole by session_01CXLi5iArtAUWbgwh2groM2 for support-follow-2380.zip; this change is built on #2380's live copy once it is live, with a function claim on `takeDoneWhen`. |
| E | `SupportRun::packet` / `packetJson` / `packetText` (SupportRun.php:1194-1300) | carries the whole Done-when; when over PACKET_MAX (50,000) it drops file texts, then shortens old thread lines to 160 | no change: the Done-when is never shortened there (checked: neither loop touches `ticket.done_when`). The thread lines it shortens are history, each marked by the packet's own rule; with A's 8,000 cap a packet always carries it. Test asserts the packet's Done-when equals the ticket's. |
| F | `SupportRun::verifyNow` (SupportRun.php:849) | sends `verifyItems($dw)`, says "N Done-when items" | unchanged code path; with B the count it says is the whole count. Its payload's `items` (JSON, ≤ 20 × 1,000 chars + pages) is well under repository_dispatch's limit. |
| G | `support-ticket-console.php` Done-when form (line 143) | `<textarea maxlength="2000">`: the browser cuts a pasted Done-when at 2,000, silently | `maxlength` = `SupportRun::DONE_WHEN_MAX`; a live count "N characters, M items (Verify reads up to 20 items of up to 1,000 characters; the limit is 8,000)" under it; the server's refusal (A) shows in the form's note as today (`[data-st-dw]`). "Done-when now" (line 172) lists `verifyItems`; when `doneWhenProblem` is not empty it adds one line saying so. **Page change → design gate (stage 2).** |
| H | `tools/page-audit/support_move.py` add_new (line 235) and check_actions (line 73) | session door cuts done_when to 2,000; set_field actions not checked for size | add_new: no cut; over 8,000 / over Verify's read refused before sending (same words as the site); check_actions: the same check on a set_field done_when value. |
| I | `tools/page-audit/support_verify.py` ticket_items (line 147) and merged_dw (line 426) | each item cut to 1,000, list cut to 20; the merged Done-when cut to 2,000, so `verifier_read.reads()` never sees items past 2,000 chars (a "report" / "expected" item 6-9 would not start its read) | ticket_items: no cut (the site refuses past its limits; anything over is read whole, never dropped); merged_dw: whole. |
| J | `tools/pm-task/verifier_read.py` dw_input (line 47) | done_when cut to 2,000; over GitHub's 60,000 input limit, quoted words cut to 3 a page, pages to 20, then the JSON string cut (invalid JSON) | done_when kept whole while it fits; over the limit it is the text that is shortened first (it is context: the reader's checks are the pages), then quoted words, each recorded in a `cut` note; `one()` turns a read whose input was cut into `unread` naming what was not carried, never a pass. The JSON is never sliced. (Shared with the Work queue's verify: a strict improvement there too.) |

Out of this ticket (found, ticketed separately by the PM, R0): the Work queue's own Done-when cuts on `control_gauge_tasks.done_when`
(GaugeTasks::edit 2,000 at GaugeTasks.php:132/141 and :1700, TaskCall.php:1918, DecidingPm.php:1794, TicketIntake.php:293 4,000).
A support ticket reads its Work ticket's Done-when only through `doneWhenOf` → B guards what Verify reads from it.

## Done-when for this ticket: each item a defined check

1. `tools/support-step5-tests/done_when_whole.php` (new, MariaDB like b2_verify.php) — scenario: a set_field done_when of 9 items,
   ~3,000 characters, through `applyActions` (source page and source code): stored byte-equal; `verifyItems` returns 9 items, each
   byte-equal to its line; `verifyNow` (sender stood in) sends 9 items whose texts join to the whole; the thread line says
   "9 items in all"; Undo restores the old value whole. PASS count = checks, 0 FAIL.
2. Same test: 8,001 characters → refused, the thread's "Refused" line names "8,000", the ticket's Done-when unchanged; 21 items →
   refused naming 20; one item of 1,001 characters → refused naming 1,000 and the item's number.
3. Same test: a Done-when over Verify's read arriving from the Work ticket (doneWhenOf) → `verifyWhy` names it and `verifyNow` throws
   it; nothing is sent (sent.jsonl empty).
4. Same test: `packet()`'s `ticket.done_when` equals the stored Done-when for the 3,000-char case, and `packetJson` at a small max
   still carries it whole.
5. Same test (after #2380 is live): `takeDoneWhen` with a 2,500-char session Done-when stores it whole; one over 8,000 is not taken
   and its thread line names the limit and the next step.
6. `tools/support-step5-tests/test_donewhen_whole.py` (new, pytest): support_move add_new keeps a 3,000-char done_when whole and
   refuses 8,001 / 21 items / a 1,001-char item; check_actions refuses an over-limit set_field; support_verify.ticket_items keeps 9
   long items whole; merged_dw carries all 3,000 chars and `verifier_read.reads()` sees a "report" word in item 9;
   verifier_read.dw_input keeps the text whole under the limit, marks `cut` over it, never returns invalid JSON, and `one()` judges a
   cut input unread.
7. The page (stage 2's design gate, then Verify): `/admin/dashboard/support/<ticket 2's id>` as the test Executive at 1280 and 390:
   the Done-when textarea's `maxlength` is 8000 and "Done-when now" lists 9 items after the PM's reset (live-read:support).
8. Regression on a copy of the live mirror (no pause file): b1_actions.php, b2_verify.php, verify_by_code_paths.php, no_dead_ends.php,
   next_step.php, session_door.php, test_support_verify_ticket.py and test_support_move_*.py give the same lines before and after,
   except the lines this release changes on purpose (listed in the build record).
9. After it is live (the PM's step, not this release): ticket TRV-20261218-00002's full 9-item Done-when is set again through
   set_field and its next Verify by code says "9 Done-when items".

## Stages

- Planning (this): ADR manager + CTO (Prior Ruling Check, this map) → PM Go.
- Design: G changes the ticket page (the textarea's limit and count line, the "Done-when now" note): design gate (DesignGate: mockup
  at 1280 and 390, named specialists, PM approval). FAQ: `0060-support-verify-now.md` (Verify reads every item; the limits) once
  #2385's claim on it is returned, else a new FAQ file under `app/ui/faq/180-work-queue/` (R16).
- Build: claims `app/lib/SupportRun.php::applyActions,verifyItems,verifyWhy,doneWhenProblem(add)`,
  `app/admin/support-ticket-console.php::tv_support_ticket_page`, then `app/lib/SupportIntake.php::takeDoneWhen` once #2380 is live;
  built on #2380's live copy (its SupportRun hunks are other functions: batchFailed, followed, onTask, onWork, wakeFollowers,
  watchdog). CTO and Release & QA review with test 1's scenario.
- Send: one zip through send.py once every gate is Go; repo tools (H, I, J) on a claude/ branch PR.

## Draft built ahead (for the reviewers; not sent)

- Site draft (A, B, C, F, G) on a copy of the live mirror e9109d1: `handoffs/donewhen-whole-release/site.diff` (SupportRun.php:
  `verifyItems` now over a private `doneWhenLines`; new `DONE_WHEN_MAX`, `VERIFY_ITEMS_MAX`, `VERIFY_ITEM_MAX`, `doneWhenProblem`,
  `doneWhenPreview`; `verifyWhy` greys a partial read; set_field refuses past a limit and checks the Undo's 65,535 bytes; previews at
  500 so the line keeps its cite and why under `said()`'s 2,000. support-ticket-console.php: `maxlength` from the constant, a size line
  with a live count, the "Done-when now" held note). D (takeDoneWhen) waits on #2380, as above.
- Repo tools (H, I, J) on branch `claude/donewhen-whole`: support_move.py, support_verify.py, pm-task/verifier_read.py.
- Tests: `done_when_whole.php` 24 checks, 0 failed on the draft; on the live copy it fails (stored 2,000, 5 items, then a fatal on
  the missing `doneWhenProblem`), as it should. `test_donewhen_whole.py` 9/0 (fails on main: no `dw_cut`). Regression, base vs draft,
  identical PASS/FAIL lines: b1_actions 35/0, b2_verify 30/1, verify_by_code_paths 17/0, next_step 26/0, ticket 26/1, page 36/0,
  session_door 96/2, no_dead_ends 7/7 (live pause file) and 25/6 without it; test_support_verify_ticket 19/0, test_support_move_result
  0 failed, test_support_move_session all pass, pytest tools/pm-task 92 passed. (The base failures are the same lines before and
  after: environment, not this change.)
- map_check (map + draft zip vs mirror e9109d1): Go. rules_check: Go (32 gaps, no refusal).
