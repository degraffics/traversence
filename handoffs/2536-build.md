# #2536: the support queue list, the waiting lines (release 2b)

**Live** as Release #873 (Sync 2026-12-26 04:20 UTC; the ticket at confirmation). Gates on the zip: planning Go (ADR manager, 22985, conditions withdrawn or met), design approved (PM), build Go (Release & QA, 22991), Tier 4 Go (CTO, 22995). Claims returned. Handed over on PR #2987 as `releases/handover/support-list-waiting-2536.zip` (sha256 82d0691e53fce2d85fc511a19e27336c6f9d87a47cbdb8a18c49df61d9b5c29d), built on Sync 2026-12-26 04:01 UTC (d0d55bd). The code is in `2536-release/zip/` (with `release.json`); the adds as snippets `2536-release/sq-add.php.txt` (into `SupportQueue.php`) and `console-add.php.txt` (into `support-console.php`).
Claims (returned): `SupportQueue.php::listByStatus` (change), `::waitingLines` (add); `support-console.php::tv_support_status_row,tv_support_status_list` (change), `::tv_support_waiting_lines` (add); FAQ `0155-support-list-waiting-lines.md` (add).

## Built
- `SupportQueue::waitingLines($pdo, $viewer)`: paused (a full stop), now (the turn while paused with a turn; with no pause, tickets whose call is live), next (`nextInOrder` past now; none with no pause), asks (Pending, Escalated and stopped tickets whose `standing()` waits for this viewer), restart (the PM's late steps in Escalated). Each ticket through `access()`, failing closed: private is its number only. Never throws (a ticket, one id).
- `tv_support_waiting_lines`: the ask line above the statuses, the paused line under them, Now and Next as the bar's first item (folded to its count on a phone). Rows carry #2527's line, wheel, Late by and count; the line script runs on the list.
- `listByStatus`: private rows by ticket number alone (the CTO). `tv_support_status_list`: "No open tickets" from the open count (Release & QA), and `$as` for tests.
- Tests: `list_waiting.php` (38; section 1 is the merged-count test, 7b the together turn holder, ADR 22985 (a)), `list_waiting.mjs` (24, 1280 and 390), `support-list-waiting-test.php` (the Done-when). `list_status.php` and `page.php` read c-st up to the wheel.

## Open for later
- The CEO's ask line needs a 'ceo' viewer (`tv_support_viewer()` returns only founder and pm): ticket move 22989.
- `queue_turn.php` fails one check on the live code too: ticket move 22982.
- `listByStatus` and `listPage` still have two orders (#2526's ADR condition 5): ticket move 22990.
- The PM's wording: a row with no tasks reads "No task is open: it has no tasks" (`standing()`'s phaseWhy, #2527's code); "No tasks yet" is wanted. Take it with the next change to `standing()`.

## What the system learned
- **A doc comment can trip a source check.** queue_turn.php greps for `paused(` without `$pdo`; a comment naming `SupportRun::paused()` failed it. Name functions in comments without the call's brackets.
- **A row regex that ends at `</td>` breaks when a cell gains an element.** list_status.php and page.php read the status cell as text to `</td>`; the wheel span broke both. Read a cell's text up to its first tag.
- **Read the code before rebuilding on a condition.** The ADR condition said Now missed the together turn holder, but `SupportRun::pause($pdo)` already merges it. A test showed that in minutes and needed no rezip, so the gates already given stayed valid. A test-only change keeps the zip sha.
- **release-send renames the release a claim is under** (to `<stem>.zip`). Returning claims with `--release <stem>` then frees 0. Use the name `checkout.py list` shows.
