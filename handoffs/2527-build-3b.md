# #2527: support queue release 3b, the ticket page as drawn (built, not handed over yet)

**Status (04:50 UTC, session_01CXLi5jmB9i6j5S5bJetcW3): rebuilt for Release & QA's No-go 23006 and handed over again.** PR #2988, `releases/handover/support-ticket-layout-2527.zip` sha256 273cc14be0f6316d6a7effcc0932e0d4c5e45dcb4ebf498073135438c88f4b7c, on live c3f228b (Sync 04:20 UTC; the console file unchanged since d0d55bd); preflight and zipcheck pass. (1) The Done fold counts what taskCounts counts: a "Resolve task #" resolver stays in the fold, named "and N resolving step(s) not counted" (ticket_true: '2 of 3 done' over 'Done 2 tasks, and 1 resolving step not counted'); `$left` removed. (2) `.st-dd.stat select` loses its 16rem cap (never wider than its column); ticket.mjs measures 'Pending · Requester reply (now)' with room for its arrow at 1280 (fails on 18772d4c). ticket.mjs now also takes `<site root>/app`, so the release check can run it. Claims re-taken by this session. Waits on: build (Release & QA) and tier4 (the CTO) on 273cc14b.

First build: on live 57ecf82 (Sync 2026-12-26 03:10 UTC). Zip `handoffs/2527-release-3b/support-ticket-layout-2527.zip`, sha256 ca61a357…1225.
Handover pair kept off the branch until #2527 leaves confirmation (zipcheck refuses a ticket at confirmation; PM asked, 22949).
Gates asked: planning (ADR manager), build (Release & QA), Tier 4 (CTO; privacy: the tab), design (PM, shots in `2527-release-3b/shots/`).
Claims: `tv_support_ticket_page` (change), `tv_support_thread_sys,tv_support_task_row` (add; task_row unused, return it), `website/admin/support-ticket.php`, FAQ 0160.
**Others on the same file:** release 4 (#2528) checked in `support-ticket-console.php` at c25e383; 6a (#2530) holds `tv_support_private_page`. The first with every gate Go lands; the second rebuilds on the new live copy.

## To hand over
1. `cp handoffs/2527-release-3b/support-ticket-layout-2527.zip releases/handover/`, write `releases/handover/support-ticket-layout-2527.json` (ticket 2527, note "… built on Sync: 2026-12-26 03:10 UTC", session), `python3 tools/page-audit/release_send.py preflight`, push, open the PR, subscribe to it.
2. Rebuild (it will be needed: 4 changes the script block into `tv_support_ticket_script`; the `sys` listener goes there): by re-running `python3 handoffs/2527-release-3b/edit.py <copy>/app/admin/support-ticket-console.php` on the newest live copy, rerun the tests, new sha, new gates.

## Proposed 3c
The title's pencil with a reason, a thread line with old and new (B15) and Undo: needs a stored `title` column and a save path.

## What the system learned
- **A ticket left at confirmation blocks its next release.** After 3a the PM staged #2527 to confirmation; zipcheck then refuses 3b. A split release needs its ticket back at Building before the second half zips (or its own ticket).
- **Stale checks hide in the suite.** ticket.php's Respond check (#2531 replaced the button) and ticket_true.mjs's `#st-wait` (3a moved it) failed on live without any change; run each test on the live copy first, and fix stale ones in the release that touches them.
- **The release check passes only `<root>/app`.** A new test takes the website as `dirname(app)/website` by default.
- **Some browser tests need the website argument** (`ticket.mjs <out> <site>/website`) for tv-time.js; without it R27 checks fail on any copy.

## Gates so far
Planning Go with conditions (ADR manager, 22938; applied). Tier 4 Go on the first zip ca61a357… (the CTO, 22954): re-gate on the rebuild's sha. Design approved with conditions (PM, ~03:34): 1 gap Who/Run, 2 No-go reads "Stopped", 3 the phone's chevron on closed blocks and padding above the bar, 4 the Status select cut off at 1280, 5 "None set yet". 1, 2, 5 and 3's padding are in edit.py; **4 and 3's chevron: check in the rebuild's own shots** (in the test shell they may be the site CSS that the shell lacks).

- **An admin page under website/ reads as a public page to rules_check**: a change to `website/admin/*.php` asks for a public placement and a non-/admin live read. Keep admin changes in `app/admin/` until the ticket (move 23002) lands.
- **A screenshot taken at once catches CSS transitions mid-way** (the phone's folded chevrons): wait ~800 ms before a shot a reviewer reads.
- **Rebuilds rerun the next release's tests too**: b1_actions (named by release 4) caught raw ISO times in the new fold (R27).

## Release & QA No-go on 18772d4c (move 23006): for the next session
Tier 4 Go on 18772d4c (the CTO, 23005); re-ask both after the fix.
1. Tasks' heading "N of M done" (taskCounts) leaves out "Resolve task #" resolvers, but the Done fold counts them ("2 of 3 done" over "Done 3 tasks"). Make them one count (e.g. the Done fold says "N tasks, M kept for the record" for resolvers and answered hand-offs, or leaves resolvers out of the fold's number), and remove the dead `$left` closure in `tv_support_ticket_page`. Update ticket_true.php/.mjs and ticket_layout.php.
2. The Status select is cut off at 1280 ("Pending · Requester reply (now"): `.st-dd select{max-width:16rem}`; widen it for the status (e.g. `.st-dd.stat select{max-width:none}` with the row wrapping) and check at 1280 with a Pending ticket (ticket.php's fixture) in the shots.
Then: `python3 handoffs/2527-release-3b/edit.py` on a fresh copy of the newest live mirror, add the two fixes to edit.py, rerun the named tests, rezip (the python block in this branch's history writes it), replace `releases/handover/support-ticket-layout-2527.zip`, preflight, push to PR #2988, ask Release & QA (session_01CXLi5hgcFpJ5NJt2QHnXyS) and the CTO with the new sha.

## What the system learned (rebuild for 23006)
- **A `//` comment inside an edit script's PHP replacement swallows the rest of the line**: the first try commented out `else $trs .= $row;` and dropped every open task; keep notes in the script's own `#` comments.
- **A select is cut by its arrow, not its box**: the old cap left 240px of box for a 227px status and still cut it; a check measures the text plus ~24px for the arrow.
- **preflight reads the committed HEAD**, and wants the builder's own `queue.py record <id> start` before it passes.
