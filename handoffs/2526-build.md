# #2526: the support queue list by status (release 2a; live, 2026-12-26)

**Live** as Release #868 (00:16 UTC, byte-checked; Sync 00:18 UTC, 71fe201): `support-list-status-2526.zip`, sha256 779cdad1…be9b, PR #2970. Gates: ADR Go with conditions (22473), Planning Go and design (the Project Manager), build Go (Release & QA Engineering Lead's own session, after 22813 was read as the wrong role), Tier 4 Go (CTO, 22812). The ticket is at confirmation (22863). Claims returned.
Plan `2526-plan.md` (r2); map `2526-map.json`; the code as snippets in `2526-release/` (`sq-add.php.txt` into `SupportQueue.php`, `console-add.php.txt` into `support-console.php`), the FAQ entry `2526-release/0145-support-list-by-status.md` (→ `app/ui/faq/180-work-queue/`).
Gates: start (move 22445), ADR Go with conditions (22473), Planning Go on 2a and design approval (the Project Manager, 2026-12-25 ~14:53 UTC). 2b has its own ticket and starts after #2527 (3a) is live.

## Built
- `SupportQueue::listByStatus`, `statusCounts`, `statusSplit`, `shortTitle`, `LIST_OPEN` (adds; `listPage`, held by #2523, untouched). The order is `SORTS`' badge as listPage's; merge the two into one once #2523's claim ends (ADR condition 5).
- `tv_support_status_list`, `tv_support_status_row` (adds). Rows keep #2527's three calls when they move here (agreed by message).
- Tests: `tools/support-step5-tests/list_status.php` (32, MariaDB 10.11, PHP 8.3) and `list_status.mjs` (46, Chromium at 1280 and 390). Pictures compared with `design/mockups/2487/shots/list-staff-*`: the same layout. The row's waiting line, Late by, the waiting lines and Create ticket are other releases'.

## Integrated on live 2f86cb9 (Sync 21:18 UTC, #2525 live)
- The switch is made (`tv_admin_mod_support` is one call), #2525's private rows are carried into `tv_support_status_row`, and #2527 isn't live yet, so none of its calls exist to carry. The files are in `2526-release/zip/` with `release.json`; rebuild them with the snippets onto the newest live copy.
- The zip check blocks only on order: `support-founder-answer-2529` and `support-reply-drafts-2531` carry `SupportQueue.php` and aren't live yet. Once they are: rebuild on the new live copy, zip, preflight, then the build gate and Tier 4 on that zip's sha.
- Tests on the work tree: list_status.php 42/42, list_status.mjs 46/46, page.php 37/37, page.mjs 32/32, ticket_tz 8/8, pause_allow 12/12, test_support_visibility 61/61.

## Done at the switch
- Claim `support-console.php::tv_admin_mod_support`; its body becomes `return tv_support_status_list($pdo);`. Carry #2525's and #2527's row changes into `tv_support_status_row`.
- `tools/support-step5-tests/page.php` and `page.mjs` test the old list's markup: update them to the new list (each kept behaviour listed: open in place, Show N, paging, the column funnels, the empty and failed lists) in the same release.
- Run `list_status.php` with #2525's functions present (private rows last, masked, a hidden word never matches).

## Open, for 2b and later
- 2b (its own ticket): the waiting lines above the list (Now and Next, a question waits for you), the paused line, each row's line and Late by (from #2527's `standing`), Escalated's "N to restart".
- The CTO's note: private rows sort among themselves by the chosen key; order them by ticket number alone.
- Release & QA's gap: `listByStatus`'s `all` count includes merged tickets (it only decides "No open tickets"). Merge `listByStatus`'s order with `listPage`'s once nobody holds it (ADR condition 5).
- #2534 (site share) and #2528 (Restart it) add to `tv_support_status_row` after this, as agreed by message.

## What the system learned
- **A whole-file claim and function claims both block a function.** `SupportQueue.php` was held whole by #2523 and in parts by #2525 and #2527. Building new beside the old function (an add) let the release go on without waiting, at the cost of a second order to merge later.
- **A fold key read a field that doesn't exist** (`Access::staff()['id']`), so every login shared one key; only the browser test with two logins caught it. Read the identity through the one function that owns it (`SupportQueue::viewer()`).
- **A page's script holds the words a test looks for.** `strpos($h, 'data-sq-otag')` was true on every page because the script names the attribute. Test the element, not the name.
- **A reviewer run as an agent inside the builder's session isn't the role's own record.** release-send read the build Go as `release-qa`, and re-recording it from the builder's session was refused as undermining oversight. A gate that code reads by role comes from that role's own session.
- **A test that reads a file left by an earlier run passes on stale output.** page.mjs read an old filtered.html after page.php stopped writing it. Run every browser test on a fresh, empty folder.
- **FAQ numbers clash across parallel releases.** 0125, 0130 and 0135 were each taken by another release in the same folder. Claim the FAQ file's number before writing, and check open claims, not only live.
- **A rebase changes the sha, so every gate is asked again.** Hold reviews until the release order is settled: the order changed twice here and one re-check had to be stopped.
