# #2532: the current work runs at once; every other ticket keeps its one turn (built, handed over, 2026-12-25)

**Release:** `support-current-work-2532.zip`, sha256 ff26cb1c…3e59, built on Sync 2026-12-25 19:16 UTC (1c5349b), PR #2960. The first zip (877597d9…, Sync 16:10) was refused by release-send as stale-base once #2523 and #2534 went live; rebuilt with the same patch. Branch `claude/support-current-work-2532`.
Plan `2532-plan.md` (r2); map `2532-map.json`; record `2532-release/release.json`; test `tools/support-step5-tests/test_support_allow_list.php`.
Gates: ADR No-go on r1 (move 22545), Go with conditions on r2 (22558); the Project Manager's rulings (22549: choice (a), the switch; 22560: Planning Go, a later list edit keeps the holder); design notpage (22562); Build Go, Release & QA (22641 on the first zip, 22694 on the rebuild); Tier 4 Go, the CTO's own session (22639, then on the rebuild); allow_pending checked (22649). Ordered ahead of #2523 and #2534 by the Project Manager (first with all gates Go goes first).
Live, sync and byte check: the Project Manager's to record once release-send has sent it.

## What it does
- `app/data/support-paused.json` gets `"together": true` and the 15 tickets of the current work: 5, 6, 169 (#2523), 58 (#2415), 125 (#2481), 171–177 (#2525–#2531), 168 (#2522), 180 (#2534), 178 (#2532). Work #2372 has no support ticket. Read on live with live-read.yml `rows` support_tickets `legacy_task_id=…`.
- The list runs at once; a list ticket that ends pulls in nothing. Every other ticket keeps #2426's one turn: one off-list ticket holds it (the `support_turn` row, read by `SupportRun::offList`), and `advance()` passes it under the same lock with `SupportQueue::nextInOrder($pdo, $skip)`, skipping the list. The holder keeps it at the switch and when a release edits the list, unless it joins the list.
- A held ticket's task says "Only the current work runs at once (15 tickets); of the others, it is TRV-…'s turn; …". FAQ 0120's third paragraph amended in place, one paragraph added.
- Undo: a release restoring the old file.

## Open
- **For #2530 (session_01CXLi5gbPD46jV4SbbBuDji):** its test-ticket filter goes into my live `nextInOrder` after this ships (agreed, not folded in here). Tell it when #2532 is live.
- **For #2523 and #2534:** they rebuild on #2532's Sync.
- The CTO's should-fix is in the rebuilt release.json's evidence: at Live the 15 tickets' ready tasks start at once (each within its own limits) and `support_turn` may change. Watch the first Live.
- Release & QA's non-blocking gaps: (1) the first pass with no earlier off-list holder writes "The turn before it is over", though there was none; (2) `pauseDigest` leaves out `together`, so a release that only removes the key keeps the holder (Undo restores the whole old file, so it is unaffected); (3) no together-mode race test in the suite (Release & QA's six-process race passed 3/3, and failed with `FOR UPDATE` removed); (4) release.json says the new test fails 23 of 28 on live, Release & QA measured 21 (the count depends on the copy's pause file).
- Not run: PHP 8.0, MySQL 5.7, the live site. `r5f.php` and `r5h.php` read the copy's pause file and vary with which test ids it lets run: the same with no pause file.

## What the system learned
- **Check the decision text, not only the brief.** The brief said nothing off the list runs; 0184's note said the #2426 turn "still governs every ticket outside that list". The ADR check caught it before Build (move 22545).
- **A ticket's id is not its number**, and Work items link support tickets by `legacy_task_id`: `live-read.yml rows` with `legacy_task_id=<n>` finds each one; the list read `_label` (TRV number) and `_pk` (id).
- **The zip check names a changed docblock line outside any function as "(top)".** Make doc edits pure insertions to stay inside your function claims.
- **A test that reads the site copy's real pause file varies with that file** (r5f, r5h): compare such tests with the file removed in both copies.
- **The whole-file zip queue is the bottleneck:** nine releases held SupportRun.php or SupportQueue.php at once; the Project Manager's rule "first with all gates Go goes first" unblocked it.
- **A handover waits on whole-file zips:** list the other pending zips in `allow_pending` once their claimed functions are checked against yours; a release that goes live first makes the zip stale-base, so rebuild by re-applying the same patch on the new live copy and re-gate the new sha.
- **The ticket's Done-when name must be a file:** release-send looks for `support-allow-list-test` in tools/; preflight did not catch it. Name the test file as the ticket names it (or add a wrapper).
- **One session for each role:** the session that recorded as the ADR manager on #2526 was that ticket's builder, so the ADR check ran as its own agent here.
