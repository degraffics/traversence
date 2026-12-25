# Release & QA Engineering Lead: audit of the support queue list and ticket page

**How I tested.** I used the kit pages in Playwright at 1280 and 390, by mouse and keyboard. To see what a success or failure looks like, I replaced the kit's network answer with my own: success, a server error page (500), an expired sign-in (401), no answer. Those are marked *simulated*; server behaviour I only read is marked *code read*. Nothing was pressed on live.

## 1. Tasks I did

1. **Answer Jason's ticket by keyboard only (ticket 5, 1280).** Tab 9 lands on the search box, and a search panel opens over the page. Esc closes it, but the next pass opens it again. I gave up after 250 Tabs. At 390 it took 17 Tabs.
2. **Find what is late (list, 1280 and 390).** Nothing says late. By eye, 11 of the 25 rows were due before today, one of them Resolved.
3. **Work out why tickets 1, 4, 7 and 11 are stuck.** Each says who it waits on, then a minute count that never moves.
4. **Add a task, then press again (ticket 6, 1280, simulated success).** The task was sent twice.
5. **Lose the connection or the sign-in while recording a ruling (simulated).** My words stayed in the box, which is good. A server error was reported as "The connection dropped."
6. **Write a ruling, then press Diagnostic (ticket 6, simulated success).** The page reloaded and the ruling was gone.

## 2. Findings, ranked

1. **The keyboard can't reach either page's content at 1280.** *Blocks* anyone who works by keyboard or switch.
   - Evidence: `js/admin-search.js` line 96 opens the search overlay whenever the box gets focus. On the list and on ticket 5, 500 Tabs never reached the content. There is no skip link.
   - Fix: open the panel on click, Ctrl K or typing, never on focus alone. Return focus to the box on Esc. Add "Skip to content". Probably every admin page with this bar has it (a guess).

2. **Lines about waiting are frozen and read as current.** Ticket page, both widths. *Blocks* trust.
   - Evidence: tickets 4 and 7 say "120 minutes in Escalated, 120 allowed". Tickets 1 and 11 say "1445 minutes in Resolving, 1440 allowed" while their status is Escalated. `waitingOn()` repeats the thread line written when the limit passed; it doesn't count.
   - Fix: work it out on each load: "Waiting on the Project Manager since 12/25 4:50 AM (6 h; 2 h allowed)", then the question in one line.

3. **A sample task from the playbook sits on real tickets as a failure.** Tickets 1 and 11. *Blocks* trust and progress.
   - Evidence: both show "Fix the cause: the crawler assigns only Open hubs", No-go, with RUN. Ticket 1 is release-path fixes; ticket 11 is the Batch lane. The words are the Issue playbook's step `issue.r0`, whose worked example is a crawler fault.
   - Fix: withdraw both (Undo kept). Make the step say "Fix the cause: <this ticket's cause>", and refuse to add it until Diagnosing has written a cause.

4. **Results vanish before they can be read.** Ticket, both widths. *Slows*, and hides partial failures.
   - Evidence: every success reloads after 900 ms (1.2 s from the press, measured), and the message doesn't return. "Task added to 1 ticket. Skipped: …" is the only place the skipped tickets are listed.
   - Fix: carry the message across the reload and keep it until closed.

5. **Another action throws away what you were writing.** Ticket, both widths. *Blocks*: it can cost Jason his answer.
   - Evidence: a typed ruling was empty after pressing Diagnostic. Leaving with a changed Priority gave no warning.
   - Fix: update in place instead of reloading. Until then, keep and restore drafts, and warn before leaving.

6. **A second press sends again.** Ticket. *Slows*; makes duplicate work.
   - Evidence: the button comes back to life between the success and the reload. Pressing Add again at about 500 ms sent a second `task_add`. `addTask()` has no duplicate check and starts an agent on each task (code read). Respond has the same gap, so a customer could get a reply twice (code read, not tested).
   - Fix: keep the button off until the page has refreshed. Send a one-time key with each action, and have the server answer a repeat with the first result.

7. **Failure messages tell the wrong story.** Ticket, both widths. *Blocks* recovery.
   - A server error page says "The connection dropped. Try again." (simulated). The action may have gone through, so trying again can double it.
   - With no answer, the button spins with no time limit.
   - An expired sign-in says "Sign in with your staff login." with no link.
   - Fix: four messages: not sent, not known ("Check the thread before trying again"), signed out (link, draft kept), our fault (logged, with a number). Stop waiting at about 20 s.

8. **Lateness isn't shown on the list.** Both widths. *Blocks* deciding what to do first.
   - Evidence: 0184 §2 says a late ticket "is shown late". Tickets due 12/19 look the same as those due 12/31.
   - Fix: "6 days late" in words beside Due, plus a Late filter.

9. **Esc doesn't close the page's own panels.** Ticket. *Annoys*, and breaks R24.
   - Evidence: with Record ruling, Done-when or the status panel open, Esc does nothing at 1280. The code first looks for any `role=dialog`, and the header's hidden phone menu always matches. With that role removed, Esc worked.
   - Fix: count only visible dialogs.

10. **The pages never say they are out of date.** Both. *Slows*.
    - Evidence: agents change tickets while you read; neither page's own script checks for changes or shows when it was drawn. If two people change the same field, the last save wins, unsaid (code read).
    - Fix: "Changed since you opened it: Show", and refuse a save over a newer value, showing both.

11. **Changing the subject can't be undone.** Ticket. *Slows* recovery.
    - Evidence: `save()` writes only "Subject changed" to the thread and the control log. The old words are kept in neither, and the line carries no Undo data (code read). Category, area and priority keep their old values but have no Undo either.
    - Fix: record old and new, with Undo, as Tier and Done-when already do.

12. **Merging several can stop halfway and report only a failure.** Ticket, Related. *Slows*.
    - Evidence: tickets merge one by one, each saved separately. If the second is refused, the first stays merged but you see only the error, and no Undo line appears (code read).
    - Fix: check all first, then merge all or none.

13. **An empty result is confusing.** List. *Annoys*. "Nothing here yet." sits above "No ticket matches this filter." At 1280 the headers, which hold the filters, disappear. Fix: keep them, and say "No ticket has 'zebra' in its subject".

14. **Priority falls off the right edge.** List, 1280. *Slows*.
    - Evidence: the page is 1394 px wide in the kit (1398 live). Priority starts at 1265 px. Subject gets 128 px, about nine letters.
    - Fix: put the badge first, let Subject have the space.

## 3. The one change that would help most

**Make every line and every press tell the truth now.** One small status strip at the top of the ticket, worked out when the page is drawn: what is happening, who it waits on, since when, late or not, and what happens next. Every action then ends there with a lasting result (done, not done, or not known), without a reload that wipes the message and your drafts.

If one small fix ships first, make it finding 1.

**Remove:** the frozen minute counts; the crawler sample task; the automatic reload; the second copy of "Waiting on"; "Nothing here yet" on a filtered list.

## 4. What works and must be kept

- Greyed buttons say why: "1 task not done", "Change a field first", "Only the Project Manager or the Founder sets the tier".
- Jason's waiting box: the question, that nothing is approved until he answers, and the button beside it.
- A failed send keeps the typed answer.
- A reply counts as delivered only when it really was, and a failed one escalates.
- Undo with a reason on tier, Done-when, withdrawn tasks and merges.
- Tasks carry evidence.
- Two-line cards on the phone.
