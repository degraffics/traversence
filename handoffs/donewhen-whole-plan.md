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

## Round 2 (ADR manager move 21232 Changes, CTO move 21234 Changes): what changed

- **K (new in the map, CTO must-fix 1): `SupportRun::applyVerify`** never compared a result's items with what its call sent, so 5 of 9 Go
  read "every Done-when item Go (5 of 5)" and resolved. Now the count comes from the call's "Verify sent by code (call …): N Done-when
  items" line (hand-run: the ticket's current `verifyItems`); items the result lacks are added as **Unread** "not in this result: the read
  returned 5 of the 9 items it was sent", so the ticket never resolves on part.
- **L (new in the map, ADR must-fix 1): the silent waits.** `SupportQueue::verifyOnEntry` (SupportQueue.php:1214) returns '' on any
  `verifyWhy` reason, and `onWork` release_live (SupportRun.php:764) skips quietly. Both call `verifyWhy`, so the fix is in `verifyWhy`
  (no change to the other tickets' claimed functions): an over-read Done-when calls the new private `SupportRun::heldOver`, which, once
  for each such Done-when (evidence `{"done_when_held":"<md5>"}`), writes "Question to the Project Manager: Verify by code is held,
  because … Shorten or split the Done-when with a cited set_field …" and opens one system ticket through `SupportIntake::receive`
  (rules_check FAILURE-IS-A-TICKET: Go). The page, a second look and the Verifying tick add nothing more.
- **CTO should-fix 3:** the over-read check now comes after `verifyOpen`, so #2385's `verifyRunning` ("A verify is under way") still
  matches while a call is out.
- **CTO should-fix 4:** the Undo line ("Done-when back to …") uses `doneWhenPreview` too. **5:** the Undo byte check keeps 512 bytes for
  `undo()`'s own `undone`/`undone_at` (65,535 − 512).
- **CTO must-fix 2 (H ahead of D):** support_move.py's session door refuses a Done-when over 2,000 characters (naming it, "set it with a
  cited set_field") until D (takeDoneWhen) is live; set_field actions keep the 8,000 check. The repo PR (H, I, J) merges only after the
  site release is live, so no move reaches the old 2,000 cut with more.
- **ADR suggestions taken:** `test_limits_match_the_site_constants` (support_move's limits = SupportRun's constants, read from the
  mirror; `TV_MIRROR=<copy>` before it is live). FAQ: 0060 (Verify reads every item; the limits; held, with the question) and 0050
  (the limits beside Done-when ✎), both after #2385 returns its claim on 0060 (0050 is unclaimed).
- **Suggest a change to decisions/0184 §3 (Verifying, line 168):** "A Done-when is at most 20 items of at most 1,000 characters, 8,000 in
  all; over it a set_field is refused, never cut, and a Done-when from elsewhere over it holds Verify with one question to the Project
  Manager." For the Tier IV executive's (CTO's) ruling, recorded on this ticket before Design.
- **D (takeDoneWhen) is its own release** after #2380 is live (ADR change 2): this release does not wait for it. D's release also lifts
  support_move.py's `SESSION_DONE_WHEN_MAX` (2,000) to `DONE_WHEN_MAX` (ADR manager, round 2, move 21240).
- Not taken, named: the "Verify item k of N" line keeps 600 characters of the item and a No-go task 300 (both are lines about the item,
  the item itself is whole on the ticket and in the read); `support_tickets.request` worst case (4-byte text) is #2380's intake.

## Done-when for this release (supersedes the list above): each item a defined check with its expected value

1. `php tools/support-step5-tests/done_when_whole.php <copy>/app <copy>/website` on the release's copy: **31 checks, 0 failed**
   (scenario: 9 items, 3,000–4,000 characters, set through set_field from the page and from code, stored byte-equal, verifyItems 9 whole,
   verifyNow sends 9 and says "9 Done-when items", the packet whole at a 6,000-byte packetJson, the set and Undo lines say "9 items in
   all", Undo brings it back whole; 5 of 9 results → 4 Unread "of 9", not Resolved; 8,005 characters / 21 items / a 1,001-character
   item refused naming 8,000 / 20 / 1,000; a 23-item Done-when from elsewhere greys Verify, sends nothing, asks the PM once, opens one
   system ticket; the page's box maxlength 8000 with its limits line). On the live mirror before the release it fails (2,000, 5 items).
2. `python3 tools/support-step5-tests/test_donewhen_whole.py`: **10 passed, 0 failed** (with `TV_MIRROR` = the release's copy).
3. Regression, the live copy vs the release's copy, the same PASS/FAIL lines: b1_actions 35/0, b2_verify 30/1, verify_by_code_paths
   17/0, next_step 26/0, ticket 26/1, page 36/0, session_door 96/2, no_dead_ends 7/7 (pause file) / 25/6 (none), r5t 6/2, lost_calls
   1/3; test_support_verify_ticket 19 passed, test_support_move_result 0 failed, test_support_move_session all pass, pytest
   tools/pm-task 92 passed.
4. Live (stage Verify, after the PM's reset, live-read:support, test Executive): TRV-20261218-00002's page at 1280 and 390 shows
   `#dw-text` with `maxlength="8000"` and "Done-when now (9 items, from the ticket)"; no sideways scroll at 390.
5. Live (stage Verify): the next "Verify sent by code" line on TRV-20261218-00002 says "9 Done-when items".

## Design (Work #2387, support ticket TRV-20261224-00012; Planning Go, PM move 21249)

Mockup = the draft page in Chromium at 1280 and 390 (`tools/support-step5-tests/done_when_whole.mjs`, 20 checks, 0 failed), element shots
in `design/2387/`:
- `donewhen-box-1280.png`, `donewhen-box-390.png`: Details → Done-when ✎ with a 10-item, ~3,900-character paste kept whole; under the box
  the size line, live: "3,884 of 8,000 characters, 10 items" (empty box: "Up to 8,000 characters; Verify reads up to 20 items of up to
  1,000 characters each.").
- `donewhen-over-1280.png`, `donewhen-over-390.png`: 21 items typed: the size line turns to the wait colour and says ": Verify reads up
  to 20 items" before Save; Save's refusal names the limit in the form's note (as today).
- `donewhen-held-1280.png`, `donewhen-held-390.png`: a 23-item Done-when from elsewhere: "Done-when now (23 items, from the ticket)"
  lists every line (items 21–23 in the wait colour) and ends "Verify reads only part of it, so it is held: … ✎ in Details fixes it."
  (Found while drawing it: the list used verifyItems' 20 cap and said "20 items" for 23 — a second silent cap, fixed: it lists
  `doneWhenLines`.)
Also taken in the draft from the CTO's round-2 Build items: heldOver only for Resolving and Verifying tickets (a page view of a
Resolved or early ticket writes nothing), and the system ticket opens before the keyed line; padded Unread items read "item k (not in
the result)". done_when_whole.php now 33 checks, 0 failed.

## Design round 2 (all six asked for changes: ui-ux-reviewer 21266, cognitive-load 21264, content-editor 21265, editorial-director 21267, advocate-staff-views 21268, release-qa-lead 21269)

Taken, one set of words everywhere:
- **No browser cut at all:** the box has no `maxlength` (8,000 still cut a longer paste silently); the server refuses past 8,000, naming it.
- **The size line** (`.st-dwsz`, wraps: `.ts`'s `white-space:nowrap` was what cut it at both widths; en-US numbers; a full stop on every state;
  Grounded Amber #8f5600 when over, brand.md §8 — the page had no `.st-wait` rule, so the "wait colour" was never shown):
  empty "Up to 8,000 characters; Verify reads up to 20 items of up to 1,000 characters each." · fine "3,884 of 8,000 characters, 10 items." ·
  over "8,999 of 8,000 characters: 999 over; shorten it or split the ticket before Save." · items "254 of 8,000 characters, 21 items: Verify
  reads up to 20; join some items or split the ticket before Save." · an item "…, 2 items: item 2 is 1,001 characters, over the 1,000 Verify
  reads; split it before Save."
- **Server reasons:** "the Done-when is N characters; the limit is 8,000: shorten it or split the ticket (nothing was cut)" · "the Done-when
  has 23 items; Verify reads up to 20: join some items or split the ticket (nothing was cut)" · "the Done-when's item 3 is 1,204 characters;
  Verify reads up to 1,000 characters an item: split it (nothing was cut)". support_move.py says the same.
- **Held:** the list marks lines past 20 in words and amber ("check 21 · not read by Verify"); the note reads "Verify is held, because it
  would read only part of this Done-when: <reason>." with a 30px ✎ button that opens the Done-when form right there (R23). Verify now's
  greyed reason opens the same way. The thread question: "… Will you shorten or split the Done-when (Details, Done-when ✎, with its
  citation) so Verify reads it whole?" (no code word); the system ticket's Next likewise.
- **FAQ (R16):** 0080 (the list is whole; items past 20 marked; a longer one holds Verify with one question) and 0050 (8,000; the counting
  line; refused, never cut). 0060 stays with #2385's claim.
- **Mockups retaken** (`design/2387/`, now also `donewhen-long-*`): sections opened, never the ⋯ menu; the phone's fixed bottom bar hidden
  for the element shot only. `done_when_whole.mjs` 34 checks, 0 failed, adding release-qa-lead's: empty wording, an item over 1,000, Save
  with 21 items refused in the form's note, computed colours (amber vs plain), the size line not clipped at 390, a 9,000-character paste not
  cut, Verify now greyed with the reason on the held ticket, the ✎ opening the form. done_when_whole.php 33/0; regression lines unchanged.
- Not taken: a test of the 65,535-byte Undo refusal (needs 8,000 four-byte characters twice; added in Build).

## Design round 3 (round 2: pass from ui-ux-reviewer 21274, advocate-staff-views 21275, content-editor 21278, release-qa-lead 21279; changes from cognitive-load 21276, editorial-director 21277)

- **The held note is its own sentences** (`SupportRun::doneWhenHeld`, also Verify now's greyed reason and the PM's question):
  "Verify is held: this Done-when has 23 items and Verify reads up to 20. Join some items or split the ticket (nothing was cut)." ·
  "Verify is held: item 3 is 1,204 characters and Verify reads up to 1,000. Split it (nothing was cut)." · "Verify is held: this Done-when
  is 8,999 characters; the limit is 8,000. Shorten it or split the ticket (nothing was cut)." Verify now's reason adds " Details,
  Done-when ✎ fixes it." (no double bracket). Refusals (set_field) keep doneWhenProblem's words.
- **A refusal shows once**, in its form's note when the form has one (else as the notice), as a sentence (capital, full stop); **typing in
  the box clears it**, so it never contradicts the size line.
- **FAQ:** 0050 "and Save refuses one over any of these, naming the limit; nothing is cut."; 0080's sentence restored and the new sentence
  added after it, as the editorial director wrote it.
- Tests: done_when_whole.php 33/0; done_when_whole.mjs 36/0 (adds: the refusal once, as a sentence, no second notice; typing clears it);
  b1_actions.mjs 70/0 before and after; regression lines unchanged. Shots retaken in `design/2387/`.
