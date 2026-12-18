# Support queue step 5, r3: the ticket page (Build/Package)

Ticket #2263, `"more": "r3b, r4a, r4b, r5"`. Plan: `handoffs/support-step5-plan.md`. Mockup: `design/support-queue-mockup.html` v3. Zip: `releases/inbox/support-step5-r3.zip` (also `handoffs/support-step5-r3.zip`), built on Sync 2026-12-18 16:36 UTC (r2 live). Screenshots (dsf 1): `handoffs/support-step5-r3/` (`ticket-1280.png`, `ticket-move-1280.png`, `ticket-390.png`, `ticket-move-390.png`, `ticket-390-details.png`, `queue-headers-1280.png`, `queue-headers-390.png`).

## What it is
- **Ticket page** `/admin/backoffice/support/<id>`: the manifest's `item` key points at `website/admin/support-ticket.php` (the router draws an item page whole, as it does for orders and content templates); the body is `tv_support_ticket_page()` in `app/admin/support-ticket-console.php`. Details (Category and Area are selects), Subject/Request (a Subject field), Resolution tasks (n/m complete, read only), Activity & response thread (newest first, 3 then Show all), the Status control and Priority, Save. Diagnostic, Escalate, Respond, Mark Done and "+" are greyed with the reason (R23), r4. 390: header with number, badge and status, Change status, Details folded, sticky bar Respond/Save.
- **Status is by code**: the control lists `SupportQueue::moves()` (the legal next statuses, labelled), asks for what the engine needs (owner, cite, kind and detail, date) and always a reason; `/api/support.php` (`move`, `save`) calls `SupportQueue::apply()` / `save()`; the endpoint has no SQL. Same audience as the page (`Access::canOpen('backoffice')`), CSRF, signed in.
- **The Senior CEO's fixes to r2** (2026-12-18 ~16:38 UTC): every desktop header has a filter funnel (a popover with that column's one control: Esc and an outside click close it) and a sort control; the one Filter and sort dropdown is the phone's; the default Priority order (Critical first, then the highest tier) is named in the header's title with no arrow; an arrow only for a chosen sort. New filters: ticket, subject, assigned (contains, `%` and `_` literal), date and due (on that day).
- **Engine**: `pend` allowed from Diagnosing (the blueprint's "can't be reproduced"), `moves()`, `save()`.
- Tests (`tools/support-step5-tests/`, MariaDB 10.11): engine 71, page 35, page.mjs 32, ticket 18, ticket.mjs 21, api 15 (the endpoint run in a child PHP with the site's Auth/Response/Access stubbed). 

## Deviations and notes
- At 390 Priority stays an inline control (a `Priority` select row under Change status) rather than inside the ⋯ menu of the mockup, so the phone has Priority without a menu; Diagnostic is the greyed second button. The ⋯ menu returns with r4's actions.
- Timestamps in Tasks use the long form (`Dec 18, 2026 4:42 PM UTC`, shown in the viewer's zone by `data-tv-time`), not v3's short one.
- The Done-when check for the page is the list's headers; a ticket's own page needs a ticket, so it is read on live in r5 (a ticket made by code).
- Added `/admin/support-ticket.php` to `site-audit/pages.md` (the zip check's R09 note).

## What the system learned
- The router draws an `item` page whole: a new record page is a file in `website/admin/` plus the section's `item` key; it must redirect its own address to the clean one when not routed (`$tvItemRoute`).
- A flex item that is a header row in a column needs `width:100%;max-width:100%` or a long ticket number widens the page (398px at 390): find the culprit with a script listing elements whose right edge is past the viewport.
- `proc_open` drops an empty environment value: use a sentinel in a child-process test.
- A "keep the same defaults, show no arrow" ask is a test: assert the arrow count in the default and in a chosen sort.
