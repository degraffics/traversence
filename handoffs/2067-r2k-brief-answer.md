# #2067 r2k: the Founder's answer from either door; the held work back to the PM; RETAKE_MAX 2 for self-withdrawals (hand-off, 2026-12-17)

Ticket #2067 (Builder), expedited by Jason (move 16303). His direction, recorded on #201 (move 16304): "Even if I answer here in the
session the ticket would still function the same from either place. The ticket holds the brief and I address the brief and the
ticket moves on."

## What changed
1. **One answer, two doors.** `queue.py brief <id> answer a|b|o --note "<the Founder's exact words>"` writes a `brief.answer` move;
   the site applies it with `GaugeTasks::answerRelayed` → `GaugeTasks::answer`, the Decide button's own step, so the stage
   (decided), the precedent ticket (Urgent), the History and the PM's pickup are the button's. Who: `Jason (relayed by <session>)`,
   his words kept as the answer's words. Refused (tools and site) unless the ticket is a Resolution waiting with its brief sent
   (a `brief <id> send` move on main counts while the site's list lags), with his words, and a, b or o; a task call can't relay one
   (fromGit already refuses its `brief` moves); once decided a correction is his own, on the page.
2. **The held work goes back to the PM on that event.** `GaugeTasks::answer` → `releaseHeld`: the Resolution's parent Work ticket gets
   an answer record, `The Founder answered its Decision Brief, task #N: <A/B/his words>. The work it held goes back to the Project
   Manager (#2067 r2k).` That record answers its open approval question, lets `PmCommand::steer` take the Founder's answer as the
   approval, and kicks the deciding PM (`DecidingPm::onRecord`'s answer kick). `DecidingPm::work()` now counts a ticket whose latest
   verdict is Tier 5 and whose answer record is newer than that verdict as triage work; `triage.py answered_ids` puts it back in the
   triage batch with `retriage: the Founder answered its Decision Brief …`, and the triage brief says to carry his ruling out, never
   Tier 5 on the same question again. A brief with no held Work ticket still kicks (its precedent ticket is new work anyway).
3. **RETAKE_MAX for self-withdrawals is 2 on the site too (r2i's site half).** `DecidingPm::RETAKE_MAX_WITHDRAWN = 2`;
   `selfWithdrawn` reads any self-withdrawal (its checks, or its Done when not met on staging), as triage.py's `WITHDRAWN`;
   `inARow` / `withdrawals` read the latest deliveries in a row that withdrew and the PM's `PM replan (#2067): split|rescope|close`
   choice, as `withdrawn_in_a_row` / `replan_choice`. Twice in a row with no choice: still work (the replan step, routed by pm-run);
   split or close: not delivered again; a rescope starts the deliveries (and the count) afresh.

## Release
`brief-answer-2067.zip`: `app/lib/GaugeTasks.php`, `app/lib/DecidingPm.php` (built over `parallel-pm-752.zip`, staged at 12:39 UTC,
which holds `DecidingPm::ask,kick`), FAQ 3040 (team). Claims: `GaugeTasks::answer`, `DecidingPm::work,selfWithdrawn`, adds.

## Tests
- `tools/deciding-pm-tests/brief_answer_2067_db.php` (47, MariaDB): both doors give the same rows (stage, answer, words, precedent,
  the held ticket's records, the Resolution's History, the PM's kick and triage); who differs only as "Jason" / "Jason (relayed by …)";
  the relay's refusals; RETAKE_MAX_WITHDRAWN with split, close and rescope; a Done-when withdrawal is a re-take.
- `tools/needs-founder-tests/test_queue_brief.py` (10; it now runs in its fixture's folder, so its two old failures, the checkout's
  list read through `--local`, pass), `tools/pm-run/test_triage.py` (+1), all of `tools/pm-run/` and `tools/pm-task/` (148), and every
  `tools/deciding-pm-tests/*_db.php` unchanged against the live mirror + #752.

## What the system learned
- A ruling that only one door can record is a fork in the process: the session that hears the Founder had no way to move the ticket
  but to ask him to press a button. The door is now a move like any other, applied through the button's own code, so the two can't drift.
- A Tier 5 verdict was a dead end for the deciding PM: `work()` skipped it for good, and nothing re-read it after the Founder ruled.
  An answer is an event on the held ticket now, so the ruling releases the work the moment it is given (R38).
- Two counters for the same rule (tools RETAKE_MAX_WITHDRAWN 2, site RETAKE_MAX 3, and two readings of "withdrawn by itself") disagree
  silently; the site now reads the same words and the same number as the tools, and the test names both.
