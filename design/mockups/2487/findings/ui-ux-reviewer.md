# UI/UX reviewer: the support queue and the ticket page

Clicked through in Playwright at 1280x900 and 390x844 on the kit; checked against live's text and the code. Not seen: any action succeeding.

## 1. Tasks

1. **Staff, 1280: "What needs a person now?"** Gave up. 12 of the first 25 open rows say only "Escalated". The list never says to whom, about what, or for how long.
2. **Staff, 1280: "Find the ticket about the progress wheel."** Eight subjects start with "Support" and the column shows about 10 characters ("Support que..."). Clicking the subject does nothing; I had to use the small arrow or the ticket number.
3. **Jason, both widths: answer ticket 5.** A clear path: banner, Record ruling, type, Record my answer. But the two files he must approve are plain text, with no link. At 1280 the button also jumps about 1,500px down the page, away from the banner.
4. **Staff, 390: escalate ticket 6.** Two taps (⋯, Escalate) to a clear box. Then Related tickets, at the page's end, couldn't be tapped: the bottom bar covers it.
5. **Staff, 1280: change a ticket's priority.** Picked "Due" at the top. Nothing said it wasn't saved. Save is 1,730px down. I pressed Back and the change was lost with no warning.
6. **Keyboard only, 1280: reach the first ticket.** Impossible by Tab. The ninth Tab lands on the admin search, which opens its dialog; Esc sends focus back to the top of the page, and it repeats.

## 2. Findings, ranked

**1. The list doesn't say who must act, or why.** Both widths; everyone. *Blocks.*
- Evidence: of the first 25 rows, 16 are assigned "Project Manager" and 9 "Unassigned", with a bare status. Ticket 7's own page says more: "Waiting on: The Tier IV executive (the Senior CEO)". That line is not on the row, nor in the opened row.
- Improve: replace Assigned with **Waiting on** (who, what, since when), from the line the ticket page already has. Open the list with counts that filter: Waiting for you, Waiting for a person, Agents working, Late, All open.

**2. Late tickets look on time.** Both widths; executives. *Blocks deciding what comes first.*
- Evidence: on 12/25, the first ten default rows are due 12/19 or 12/20, in the same ink as every other date. 0184 §2 says a ticket past its time "is shown late". Neither page marks it.
- Improve: "6 days late" in words with a mark, on the row and beside Due; a Late filter.

**3. Subjects can't be told apart.** List, 1280. *Slows every visit.*
- Evidence: Subject is 128px wide, Status 277px. Subjects run to 255 characters and are whole requests, cut mid-word ("with: acti").
- Improve: a short title for every ticket (up to about 70 characters, written at intake, editable), the request kept below. Two lines in the list. Drop the Category and Date columns; the opened row has both.

**4. Priority is cut off at 1280.** List; staff. *Slows.*
- Evidence: the default page is 1,343px wide in a 1,280 window (live's all view 1,398). The badge, which sets the order, is the last column, running from 1,213 to 1,342px. The header scrolls out of sight.
- Improve: badge first, as the phone already does; fit the width; keep the header in view.

**5. The keyboard can't get past the admin search.** 1280, checked on the list; the header is shared, so probably every admin page (a guess). Anyone who can't use a mouse. *Blocks.*
- Evidence: task 6; after Esc, focus is on the page body.
- Improve: open search on Enter, typing or Ctrl K, not on focus; return focus to the box; add "Skip to content".

**6. The task count is wrong and "Done" hides what failed.** Ticket, both widths. *Slows, and costs trust.*
- Evidence: ticket 2 is **Resolved** and says "29/46 complete". The code counts withdrawn tasks in the total but never as done. Its rows titled "Verify Unread … not read" carry a tick and "Done".
- Improve: count only live tasks ("6 of 7 done, 1 No-go; 8 set aside"). Show the result as well as the state: Done, couldn't read.

**7. The page doesn't open with where the ticket stands.** Ticket; staff. *Slows.*
- Evidence: ticket 6 opens with a subject in capitals, a long request and a Done-when in code terms. Its one running task is the last row, below the first screen at both widths; the latest news is last of all.
- Improve: one "Now" box at the top of every ticket: what is happening, who has it, since when, what comes next, and the one button that helps.

**8. Unsaved changes are lost silently.** Ticket, 1280. *Slows; loses work.*
- Evidence: task 5. The page has no leave warning.
- Improve: save priority, category and area when chosen, with Undo; then remove Save.

**9. The bottom bar covers Related tickets.** Ticket, 390. *Blocks that section.*
- Evidence: scrolled fully down on tickets 5 and 6, Related sits at 776 to 812px and the bar starts at 783. A tap lands on Mark Done instead (greyed here).
- Improve: bottom space equal to the bar's height plus 16px.

**10. Jason is asked to approve what he can't open.** Ticket 5, both widths. *Slows the one thing only he can do.*
- Evidence: "Approve the playbooks draft (claude-docs/support-queue-playbooks.md, …)" is plain text; the task's fold says "Evidence None yet." The banner gives him this page's own address, which he is already on.
- Improve: link each named file; add a two-line summary, the recommendation, and Approve / Change something buttons. Drop the self-link.

**11. The words are the machine's.** Ticket, both widths; everyone but its builders. *Slows.*
- Evidence: "Applied (agent, session_01CXLi5i9…(as Project Manager)): task_withdraw: task #452"; "1445 minutes in Resolving, 1440 allowed"; task 503 says "Tier IV: decided here, never sent to Jason" and beside it "Question to Jason … Tier 5".
- Improve: "Project Manager withdrew task 452: duplicate of 503"; "24 hours"; short task titles; the raw line in a fold.

**12. The thread is all or nothing.** Ticket. *Slows.*
- Evidence: three lines, or Show all (110), which takes the 1280 page from 2,571 to 10,591px and the phone from 2,285 to 14,853px (partly kit filler). No filter.
- Improve: default to decisions, replies and status changes; "System steps" as a switch; load 20 at a time.

**13. The action row is mostly dead.** Ticket, both widths. *Annoys.*
- Evidence: on ticket 5 as staff, Escalate, Status, Respond, Save and Mark Done are all greyed; most reasons are only in hover titles, which a phone doesn't show. There, Save and Mark Done, both greyed, fill the bar while usable actions sit behind ⋯.
- Improve: put the action that applies now in the bar; the rest in ⋯. Suggest a change to CLAUDE.md R14: a greyed action prints its reason.

**14. Small targets.** List. *Annoys.*
- Evidence: header filter and sort icons are 20x20px; on the phone, the only link on a closed card is the ticket number, 97x15px.
- Improve: make the subject the link (0058 §11: "name as link") and icons 30px.

## 3. The one change that would help most

**Say who must act, on what, and how late, in one line, and use that same line everywhere**: as the list's Waiting on column, as its opening counts, and as the "Now" box on top of the ticket. The ticket page already works most of it out.

**Remove:** Save (once fields save themselves); "Same Area (50)" and "Same Category (29)" as Related, which list nearly half the queue (show likely duplicates and linked tickets instead); withdrawn tasks from the count; session ids from view.

## 4. Keep

- The waiting banner: it says what is asked, who can answer, and that nothing is approved until then.
- The answer form: question repeated, cursor in the box, text kept if you reopen it, and "Record someone else's words" kept separate.
- The phone's cards: badge first, subject, status and due. Better than the laptop table.
- Badges that use shape as well as colour; rows that open in place.
- Undo on thread lines, finished hand-offs folded away, and tier edits that ask why.
- No sideways scroll at 390.
