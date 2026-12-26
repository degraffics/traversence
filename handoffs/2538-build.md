# Hand-off: #2538, site share part 2 (release support-site-share-display-2538)

**Handed over r2, rebuilt on 5b's live Sync 06:08 UTC (e971790); needs Build and Tier 4 on the new sha; not live.** Zip `releases/handover/support-site-share-display-2538.zip`, r1 was built on c04bc1d (05:17 UTC); r2 rebuilt support-ticket-console.php on 5b's copy (e971790). Map `handoffs/2538-map.json`; release record and the change as a diff in `handoffs/2538-release/`;
shots at 1280 and 390 in `handoffs/2538-design/`.

## What it does
- **The list** (`support-console.php`): `tv_support_site_share` (new) draws a small chip under each row's line, "Site 85%", copper while a session made a
  move, green at 100%, with the full words ("Site 3 of 4 moves (75%) · 1 by session") on its title and aria-label. No chip with no moves.
  `tv_support_status_list` reads `SiteShare::forTickets` once for the page's readable rows and `SiteShare::summary(24)` for the line above the sections
  ("Last 24 hours: Site 7 of 11 moves (63%) · 4 by sessions").
- **The ticket** (`support-ticket-console.php::tv_support_top_line`): `SiteShare::html` as a fact beside the task count, only when `access()` is `full`.
- **Private tickets** fail closed: a masked row gets no counts; the top line checks `access()`; `/api/site-share.php` now leaves a restricted ticket's
  counts out of `?ids=` and lists it by number and status in `?hours=` (`private_held`). Ticket: move 23051.
- **Faults**: `SiteShare::forTickets` and `summary` throw on a failed read instead of carrying on with a partial count (move 23052). The page draws no
  chip or line, and its caller opens the one fault ticket (`ticketEvent`). A missing applied-moves table is still not a fault.
- FAQ `0140-support-ticket-site-share.md`: no longer "coming". The question is kept word for word, because the zip check treats a reworded question as a removal.

## Tests
`tools/support-step5-tests/site_share_display.php` (33/0, MariaDB) and `.mjs` (18/0, 1280 and 390). It fails 9 on live. Planted faults it caught: the
access guard removed, and the old catch-and-carry-on. The neighbours are unchanged: test_site_share, list_waiting, list_status, ticket, ticket_true,
founder_wait, one_line, page and visibility_details.

## What's next
- 5b (#2537) holds the whole `support-ticket-console.php`. If 5b goes live first, rebuild `tv_support_top_line` on the new Sync with the 9-line
  change in `handoffs/2538-release/2538.diff`, then re-zip (`pack.sh` steps: copy from the live copy, run both tests, zip) and record the new sha.
- The session manager's check-in can now read the 24 h share on the page itself.

## What the system learned
- **A count that catches its own failure and carries on is a wrong count on a page.** #2534's `forTickets` ticketed a failed read and then
  returned the rest. The API had no page, so this was harmless there. A display needs the read to throw. Write the throw where the number is made,
  not in each display.
- **An endpoint beside a page needs the page's access rule.** The list masked private rows, but `/api/site-share.php` gave their counts to any
  Back-Office login. Test the endpoint with the same viewers as the page (the test runs it as a script with `SupportQueue::$viewerTest`).
- **Claims use `path::fn`, not `path#fn`.** checkout.py takes `#` without complaint, but the zip check doesn't read it as the function.
- **The zip check reads a reworded FAQ question as a removal.** Keep the question and change the answer.
