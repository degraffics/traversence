# Support queue step 5, r2: the queue list (Build/Package)

Ticket #2263. Plan: `handoffs/support-step5-plan.md`. Mockup: `design/support-queue-mockup.html` v3. Zip: `releases/inbox/support-step5-r2.zip` (also `handoffs/support-step5-r2.zip`), built on Sync 2026-12-18 16:23 UTC. r1 live as #787 (delivery verified, PR #2689).

## What it is
Back-Office → Support (`/admin/backoffice/support`, R14): `app/admin/support-console.php` (`tv_admin_mod_support`), a `support` section in `manifests.php` (after Work orders, so Orders is still the module's first section), one `require_once` in `sections.php`, `SupportQueue::listPage()` (filters, sort, count, newest thread line). Server-rendered: filter (status, category, priority, sort, order) as the one dropdown; sortable headers; "1–25 of 120 open", Show 10/25/50/100 kept in the browser; page bar (phone: previous, "Page 1 of 5", next); a row opens in place, one at a time; badge hexagon/diamond/square/circle with word and numeral; phone: two-line cards edge to edge. Tests: `tools/support-step5-tests/page.php` (27, MariaDB) and `page.mjs` (25, Chromium at 1280 and 390); `engine.php` still 59.

## Deviations from the plan
- Server-rendered with query links, not an extension of `admin-kit.js`'s List: the list needs no script beyond open-in-place and Show N, and extending the kit's List in place would put a shared file (used by every admin table) in this release. If the kit's List is wanted, it is a follow-up.
- No FAQ entry: the page is staff-only; R16 is from a visitor's view and nothing a visitor sees changed. (Plan's check 10 dropped for that reason.)
- Done-when checks 8 (access for a non-Back-Office staff login and a member) and 7's staging half are read on staging, not in the PHP/Chromium tests: the tests render the page function, not the router.
- The ticket number links to `/admin/backoffice/support/<id>`, which is r3; until r3 is live the link has no page, but the queue has no tickets either.
- The ticket moved to Confirmation by itself when r1 went live; I moved it back to Building (queue move 20421) because it carries r1–r5. Each release will need the same until r5.

## What the system learned
- A release.json that draws pages must name `done_when` checks the staging look can read ({"page","shows"}); named tests in `done_when` are run as `php <test> <app>` with no database, so a test that needs MariaDB or an out dir goes in `tests` only.
- A ticket that carries several releases is moved to Confirmation by the first one going live; the send is then refused ("work goes on a ticket at Planning, Building or Implementation"): `queue.py stage <id> building --note` and wait for the site to apply it (about a minute) before sending.
- Test the page function, not only its HTML: write the HTML to files and read it in Chromium at both widths, including the opened-row and filter-open states (the step 4 lesson); also look at the screenshot.
