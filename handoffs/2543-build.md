# #2543: support queue release 1b (who can see it on the page, the person's check, Billing → Finance)

- Scope (from `handoffs/2525-build.md`, "Left for later"): the Details line and ✎ (plan item 7: narrow or widen, a reason, Undo on the thread line); the page form for a person's per-item Verify on a private ticket (22519 (4)); Billing → Finance with the CFO's conditions 1 and 3 (22517).
- Design: `handoffs/2543-design/mockup.html`, `mockup-1280.png`, `mockup-390.png` (first committed under design/, move 22819) (move 22819). Build shots of the real page (sample data): `handoffs/2543-design/build-{pm,inside,cfo}-{1280,390}.png`, no sideways scroll at 390.
- Zip: `releases/handover/support-visibility-1b-2543.zip` (sha256 075ad6e147f93ca1bebed7754be9f543739c07d7bcef6d5a37196d371fd1abdd), rebuilt on live Sync 2026-12-26 01:06 UTC (44e8c4b, after #2531 r7; three-way merge from a3fcafc, no conflicts). Map `handoffs/2543-map.json` (map_check Go).
- Tests: `tools/support-step5-tests/support-visibility-details-test.php` (the Done-when; runs `test_support_visibility_details.php`), 37/0; four planted faults each fail it (no mask in `line()`, no `logRead`, widening not greyed, no Billing reader). `test_support_visibility.php` 61/0 (three of 1a's checks changed with the default: Finance now reads Billing by category, and the Details line names it). page.php 36/0 and related.php equal to the live mirror's own run here.

## What it does
- `app/lib/SupportQueue.php`: `READ_DEFAULTS` adds Billing → Finance. `maskCards()` (Luhn, 13 to 19 digits, spaces or dashes) turns a card number into "[card ending 1234, masked]"; `open()` (subject, request), `save()` (subject) and `line()` (every thread line's body and evidence) store it masked. `logRead()` writes `support_reads` (who, department, when, zone) for every full read of a private Billing ticket; `readsShown()` is the Founder and the CFO (role or title "CFO" / "Chief Financial Officer"); `readsOf()`; `ensureReads()` (CREATE TABLE IF NOT EXISTS, safe twice). `seeLine()` names the category's own reader ("…, and Finance (reads Billing)").
- `app/admin/support-ticket-visibility.php` (new): `tv_support_ticket_page_1b()` draws `tv_support_ticket_page()` and adds, for full readers only, the Details rows (Who can see it + ✎; Full reads for the CFO and the Founder), the ✎ form (widening greyed with `visibilityWhy()` for anyone but the PM and the Founder; the category's reader shown fixed), and "Check each Done-when item" before the tasks while a private ticket is in Verifying. It posts the existing acts: `set_field visibility` through `actions`, and `move verify_pass` (items) / `verify_fail` (reason). A full read is the page drawn in full; the API's acts return no ticket's words.
- `app/lib/staging-tables.php`: `support_reads` in `OWN` (each site's own reads, never carried).
- `website/admin/support-ticket.php` calls the 1b page. FAQ `0125` updated (the form is no longer "coming"; card masking; the read log).

## After the gates (moves 22822, 22826)
- PM design conditions: brand checkboxes and radios with a gap; each greyed choice carries its reason; the evidence box wraps at 390.
- PM finding: a request's later "Done when:" lines are items, not prefixes (`SupportRun::doneWhenOf`, `doneWhenLines`).
- CTO Tier 4 No-go on 955012c2 (22826): card numbers stored before 1b. `SupportQueue::maskStored()`, run once from `ensure()` (marked done in `support_mask_backup`, safe twice): masks `support_tickets.subject/request` and `support_thread.body/evidence`, a backup row first with each old value's sha256 (never the number: keeping it would store card data, so this has no Undo by design), a failure opens one system ticket (id support-mask-stored); the count in the Control log ("Support queue: N card numbers stored before masking were masked in M rows"). `readsShown()` matches the CFO by role only.

- CTO ruling 22847 (#2549), from the PM: `tv_support_ticket_page_1b` fails closed: with no `SupportQueue::access`, nobody gets the ticket (a way back, no words, no read logged); tested.

- On 44e8c4b: details 37/0; visibility 61/0 once main's check (d) (per-status private counts, 2a) was merged into this branch (Release & QA, 22882). The zip check's only block is the SupportQueue.php claim, released for 2a and 3a (PM, 01:09): claim it again once 3a is live, and rebuild on 3a's Sync if it lands first.

## Left for later
- **Release order:** the zip check blocks while #2531 r7's zip (`support-reply-drafts-2531`, also `SupportQueue.php`) is not live. Whichever has every gate Go first goes first; if r7 lands first, rebuild this zip on the new live copy (three-way merge from a3fcafc), re-run both tests and the zip check, and get the build and Tier 4 gates on the new sha.
- **Fold into `tv_support_ticket_page`.** It was claimed by #2531 r7 (until 01:47 UTC), so 1b is built beside it, at the page's own ids (`st-sum`'s table end, `st-tasks`). Once r7 is live and the claim is back: move the three parts into the page function, call it from `support-ticket.php` again and delete the wrapper. If r7 moves those ids, the 1b test fails (it checks the row sits in `st-sum`'s table and the check block before `st-tasks`).
- The CFO's condition 2 (a refund or credit is only a request, Jason authorizes under 0178 note 2) is policy here, not code; the FAQ says so.
- Task evidence (`support_tasks.evidence`) is written by agents and not masked; a later release can run it through `maskCards()` too.

## What the system learned
- **A function-level claim can block a small change to a big page function for hours.** Building beside it (a wrapper at the page's stable ids, tested to fail if they move) kept the release moving without touching the claim; the fold-in is a named follow-up, not a silent leftover.
- **A default that changes who reads something changes the words that describe it.** 1a's line said "the people working on it" for Billing; once Finance reads Billing by category, the line must say so, or it doesn't tell the truth (R7).

## Handoff (01:20 UTC, 2026-12-26): for the next 1b session
- State: PR #2973 holds the zip on 44e8c4b, sha256 075ad6e1… Gates on that sha: build Go 22879, CTO Tier 4 Go 22878, design approved 22822; the CFO's Tier 4 is still due. The order (move 22888) is 3a first, then 1b rebuilt on 3a's live Sync, which needs a new sha and new build, CTO and CFO gates.
- The claims went back at this handoff. Claim again for release support-visibility-1b-2543, checking the paths in release.json's "scope": SupportQueue.php::READ_DEFAULTS,ensure,line,open,save,seeLine,viewer (change), ensureReads,logRead,maskCards,maskStored,readsOf,readsShown (add); SupportRun.php::doneWhenLines,doneWhenOf; staging-tables.php::(top),OWN; support-ticket-visibility.php (add); website/admin/support-ticket.php; FAQ 0125.
- The 1b copy of each file is in the zip on PR #2973. Merge it three ways against 44e8c4b onto 3a's live copy (the playbook's rebuild steps), then run both tests, map_check, zipcheck and `release_send.py preflight`. The gates go to Release & QA (session_01CXLi5m6NqGBnwvLYRogYX1), the CTO (session_01CXLi5hT79qEYe9Kewj454P) and the CFO (session_01CXLi5kBbLr8WzVJkKrC5iu).
- Tests run here on a local MariaDB (apt mariadb-server; it stops when the session idles, restart it with mysqld_safe).

## Rebuild (05:10 UTC, 2026-12-26): on live Sync 04:44 (dc77b80, after 6a #871, 4 #872, 2b #873, 3b #874)
- Three-way merge from 44e8c4b: one conflict (staging-tables `OWN`), resolved by keeping live's list and adding `support_mask_backup` and `support_reads`. Zip sha256 85cd00f999052e7e6522980cf31648428b98f1b6cd53a8960e213dd7f5768753.
- CTO 22892/22933: `SupportIntake::receive` writes `made_subject` through `maskCards()`; `maskStored()` masks it (only where the column exists).
- ADR manager 22918 (b): `support_tasks.evidence` is masked on every write that carries free text (`SupportQueue::taskDone`; `SupportRun::onWork`, `applyVerify`, `passVerify`, `founderRuling`) and `maskStored()` lists it (backup tag `task`). The ones left as they are write only code's own words with ids (`taskDone`'s "Not needed: task #n", `endStopTasks`, `unreadTasks`). The Verify form's evidence is a thread line's evidence, masked in `line()`.
- PM 22939: the single "Who can see it" row sits in the slot 3b left at the end of `st-sum` (3b draws none); the shots script counts one row at both widths.
- Tests: details 39/0 (planted faults fail it: no mask in `taskDone`; `made_subject` and task evidence out of `maskStored`; no mask on `made_subject`); visibility 61/0. Shots retaken at 1280 and 390; on the phone the fixed action bar sits at the page's foot.
- Zip check: one block left, support-founder-steps-2537 (#2537 5b) also carries `SupportRun.php` (other functions); whichever goes first, the other rebuilds on its live copy.

## What the system learned
- **A column a later release adds isn't covered by a mask written before it.** `made_subject` came with 6a after 1b's masking was built; the one-time pass now reads the table's columns, so a missing column is skipped, not an error.
