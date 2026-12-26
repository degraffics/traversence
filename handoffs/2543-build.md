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

- On 44e8c4b: details 37/0; visibility 60/61, its one failure (the list page's "4 private" count) failing on the live mirror's own run too, from a change that landed with r7 or 2a, not 1b's. The zip check's only block is the SupportQueue.php claim, released for 2a and 3a (PM, 01:09): claim it again once 3a is live, and rebuild on 3a's Sync if it lands first.

## Left for later
- **Release order:** the zip check blocks while #2531 r7's zip (`support-reply-drafts-2531`, also `SupportQueue.php`) is not live. Whichever has every gate Go first goes first; if r7 lands first, rebuild this zip on the new live copy (three-way merge from a3fcafc), re-run both tests and the zip check, and get the build and Tier 4 gates on the new sha.
- **Fold into `tv_support_ticket_page`.** It was claimed by #2531 r7 (until 01:47 UTC), so 1b is built beside it, at the page's own ids (`st-sum`'s table end, `st-tasks`). Once r7 is live and the claim is back: move the three parts into the page function, call it from `support-ticket.php` again and delete the wrapper. If r7 moves those ids, the 1b test fails (it checks the row sits in `st-sum`'s table and the check block before `st-tasks`).
- The CFO's condition 2 (a refund or credit is only a request, Jason authorizes under 0178 note 2) is policy here, not code; the FAQ says so.
- Task evidence (`support_tasks.evidence`) is written by agents and not masked; a later release can run it through `maskCards()` too.

## What the system learned
- **A function-level claim can block a small change to a big page function for hours.** Building beside it (a wrapper at the page's stable ids, tested to fail if they move) kept the release moving without touching the claim; the fold-in is a named follow-up, not a silent leftover.
- **A default that changes who reads something changes the words that describe it.** 1a's line said "the people working on it" for Billing; once Finance reads Billing by category, the line must say so, or it doesn't tell the truth (R7).
