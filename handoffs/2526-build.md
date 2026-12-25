# #2526: the support queue list by status (release 2a; built, waiting for #2525 to be live)

**State:** built and tested beside the held functions; the handover waits for #2525 (release 1) to be live, then the one-line switch, a rebase on the newest live copy, the zip, Release & QA's build gate and the CTO's Tier 4 (private rows).
Plan `2526-plan.md` (r2); map `2526-map.json`; the code as snippets in `2526-release/` (`sq-add.php.txt` into `SupportQueue.php`, `console-add.php.txt` into `support-console.php`), the FAQ entry `2526-release/0125-support-list-by-status.md` (→ `app/ui/faq/180-work-queue/`).
Gates: start (move 22445), ADR Go with conditions (22473), Planning Go on 2a and design approval (the Project Manager, 2026-12-25 ~14:53 UTC). 2b has its own ticket and starts after #2527 (3a) is live.

## Built
- `SupportQueue::listByStatus`, `statusCounts`, `statusSplit`, `shortTitle`, `LIST_OPEN` (adds; `listPage`, held by #2523, untouched). The order is `SORTS`' badge as listPage's; merge the two into one once #2523's claim ends (ADR condition 5).
- `tv_support_status_list`, `tv_support_status_row` (adds). Rows keep #2527's three calls when they move here (agreed by message).
- Tests: `tools/support-step5-tests/list_status.php` (32, MariaDB 10.11, PHP 8.3) and `list_status.mjs` (46, Chromium at 1280 and 390). Pictures compared with `design/mockups/2487/shots/list-staff-*`: the same layout. The row's waiting line, Late by, the waiting lines and Create ticket are other releases'.

## To do at the switch (after #2525 is live)
- Claim `support-console.php::tv_admin_mod_support`; its body becomes `return tv_support_status_list($pdo);`. Carry #2525's and #2527's row changes into `tv_support_status_row`.
- `tools/support-step5-tests/page.php` and `page.mjs` test the old list's markup: update them to the new list (each kept behaviour listed: open in place, Show N, paging, the column funnels, the empty and failed lists) in the same release.
- Run `list_status.php` with #2525's functions present (private rows last, masked, a hidden word never matches).

## What the system learned
- **A whole-file claim and function claims both block a function.** `SupportQueue.php` was held whole by #2523 and in parts by #2525 and #2527. Building new beside the old function (an add) let the release go on without waiting, at the cost of a second order to merge later.
- **A page's script holds the words a test looks for.** `strpos($h, 'data-sq-otag')` was true on every page because the script names the attribute. Test the element, not the name.
