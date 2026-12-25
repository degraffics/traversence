# Hand-off: #2487, the support queue's design

**The design review is done (2026-12-25); no site code was changed.** Version 5 of the mockup (move 22411, PR #2946) has all eight roles' passes and the Project Manager's approval (move 22429). `python3 tools/support-step5-tests/design_review_2487.py` passes.

**Don't start the build yet.** Jason has put new work on hold. The Project Manager opens the release tickets once he lifts it.

## Where things are
| What | Where |
|---|---|
| The mockup: 87 states, 1280 and 390 | `design/mockups/2487/support-queue-2487.html`; pictures in `shots/` |
| What each state shows, how it behaves and the ruling behind it | `design/mockups/2487/README.md` |
| **Changes the build makes to the drawing** | `design/mockups/2487/build-notes.md`; where the two differ, build the note |
| The mockup's check | `design/mockups/2487/check.mjs` (`--self` plants faults; `--only a,b` runs some states) |
| Every design move | `design/mockups/2487/records.json` |

The split between statuses on the list is partly an example. The total of 129 was real on 2026-12-25.

## The rulings to know first
- **22354 (Jason):** the top row is the queue's real statuses; priority, then tier, inside each. No view or filter may mix the statuses. It replaces "Needs me" (22358).
- **22402 (Jason):** each status section on All open folds.
- **22223, 22274:** what "Late step" and "Late by N days" mean, and what Restart it does.
- **22279, 22285, 22313:** code sets who can see a ticket; only the Project Manager and the Founder widen it; the maker sees what they sent.
- **22301:** Create ticket is for staff logins. The public side isn't designed here.

## The seven releases
The files are from the live mirror at `b550188` and are a first reading: each builder confirms them in planning. Every release ships its FAQ entry (R16) and is compared with the mockup's pictures at 1280 and 390.

| # | Release | Scope | Files | Done when | Needs |
|---|---|---|---|---|---|
| 1 | Who can see a ticket | A stored setting made by code; widening and narrowing with a reason and Undo; what other staff and the maker see | `app/lib/SupportQueue.php`, `SupportAccess.php`, `app/admin/support-console.php`, `support-ticket-console.php`, `website/api/support.php`, a migration | Staff outside a restricted ticket get only its number, status, owner and the sentence, from the page, the list, search and the API; the maker gets what they sent and nothing added later | |
| 2 | The list by status | The status row and split line; All open in sections that fold, the first 5 and See all; sorting inside a status; search and filters; the waiting line; phone rows; **every point in `build-notes.md`** | `SupportQueue.php` (`listPage`, `orderBy`), `support-console.php` | After each status, sort and fold is pressed, every row is in its status and in order, read from the visible words; All open equals the seven open statuses; folds last through a reload, per login | 1, for private rows |
| 3 | The ticket page: one true line and its layout | Who it waits for, what's next and lateness from one function for the list and the page; Details, tasks, thread and titles as drawn | `SupportQueue.php` (`waitingOn`, `nextInOrder`, `taskCounts`), both consoles | For tickets in each status, the list and the page give the same line, counts and lateness | |
| 4 | Every action ends in a result | Sending, done, failed and not known on every button; Restart it; unsaved changes and conflicts; greyed buttons with reasons | both consoles, `api/support.php`; `js/tv-ask.js` only if needed | With its answer cut off, each button offers Look now and never acts twice; after success no old wording is left | 3 |
| 5 | Jason's answer on the ticket | Review, Decide, Done; changes sent back; Change my answer; Ask again and Withdraw; the sign-in return | `SupportQueue.php`, `SupportRun.php`, `support-ticket-console.php`, `api/support.php` | A test Founder question goes from the notice to Done on the ticket; changes make exactly one CEO task; no other login's answer approves | 3, 4 |
| 6 | Create ticket | The "staff" source, the form and its one-time key, the new ticket's page, the Project Manager's view of it | `SupportIntake.php`, `support-intake-map.json` (both copies), `upload-targets.php`, both consoles, `api/support.php` | The same form sent twice, or after a cut-off answer, makes one ticket; an untouched field is flagged; a ticket about a member is restricted from its first save; a test login makes a test ticket | 1, 2 |
| 7 | Replies and drafts | Replies to members; a held reply edited, then sent; Record; drafts and their limits | `SupportQueue.php` (`reply`, `replyWhy`), `support-ticket-console.php`, `api/support.php` | A held reply is sent only after an edit; a member draft is gone when the tab closes; no words show after sign-out | 1 |

Order: 1, 2, 3, 4, then 5, 6 and 7. Releases that change the ticket page aren't built at the same time. The Project Manager holds four more Done-when points for releases 1 and 6, sent by message.

## For the Project Manager
- **Three open tickets already name this work:** 1218-00003 (build the list and page as approved), 1219-00002 (short titles) and 1219-00004 (the progress wheel). Link or merge them; don't ticket the work again.
- **The ADR manager's update** (move 22381) can start: dated notes on 0184 and a rewrite of `claude-docs/support-queue-design.md`.

## What the system learned
- **Show Jason the first screen early.** Eight roles passed a top row of five views that he saw at once were not the queue's statuses. The picture went to him after version 3; it should go after version 1.
- **A view that isn't a status mixes the queue.** Priority and tier order the tickets inside a status; they are never a list of their own.
- **Get his answer before the reviews.** Any redraw resets all eight, so version 4's reviews were spent before he asked about folding. Version 5's waited for him and ran once.
- **Check a page after it's used, not only as it opens.** Two planted faults got through until `check.mjs` pressed every status and sort. Four about folds still do; `build-notes.md` gives them to the build's test.
- **Small suggestions go into build notes** and wait for a redraw that is happening anyway.
- **Test a check before recording it as done.** One was recorded first, was broken, and had to be corrected on the ticket (moves 22302, 22303).
