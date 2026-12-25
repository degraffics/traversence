# Staff Views advocate: the support queue as a working day

Clicked through the kit (list, ticket 5 and ticket 6 as staff) at both widths, plus live's page text for tickets 2, 4, 6 and 7, and the code. The kit has the list only as the Test Founder. List counts are its first 25 open rows. Nothing was pressed on live.

## 1. The tasks I did

1. **"What needs me this morning?" Gave up.** The list opens on 129 open tickets. 16 of the first 25 say "Project Manager" and the other 9 "Unassigned". Nothing says which wait for me. Typing a role into the Assigned filter finds the owner, not whoever must act.
2. **"What is stuck?" Half done.** 12 of the 25 rows say "Escalated", with no word on to whom, since when or about what. Ten rows were due 12/19 or 12/20, five or six days ago, and look like any other row.
3. **"What do I do about this one?" (ticket 7, Escalated, live text).** The task reads "Answer the escalation: read the ticket's open question and its thread…". The question isn't quoted in what the page shows. The thread's 3 visible lines are task housekeeping; the rest is behind "Show all (59)". No button says "Answer". Gave up.
4. **"What happened since yesterday?" Gave up on the list.** Each row has to be opened to see its last activity, one at a time. On ticket 6, "Show all (69)" took the page from 2,448 to 7,517 px, with no search or filter.
5. **"Open the ticket I can see."** Clicking the subject does nothing at either width. At 1280 only the number opens it. On the phone it is ▾ then Open ticket (2 taps), or a number 15 px high.
6. **"Is ticket 6 moving?" Worked, slowly.** At 1280 the running task is 1,290 px down, under six finished ones.

## 2. Findings, ranked

**1. The list can't say what is mine.** List, both. *Blocks.* "Assigned" is the ticket's owner. On ticket 7 it isn't who must act: the waiting task belongs to the "CEO". The filters are status, category, priority, dates and text; none reads the open task's agent (`SupportQueue::listPage`).
*Improve:* show "Waiting on" (the open task's agent, or Jason, or a named event) and open staff on **Needs me**, matched to their role. Keep the owner in the opened row.

**2. An escalated ticket doesn't show its question or offer an answer.** Ticket, both. *Blocks.* Ticket 5, waiting for Jason, gets a clear box: who is asked, the question in quotes, what happens next. Tickets 4 and 7, waiting for the Project Manager and the CEO, get only "read the ticket's open question and its thread". The nearest controls are Record ruling, a form for relaying someone else's words ("Their words, quoted exactly"), and Status → "Back to Resolving: the higher tier acted", which asks only for a reason.
*Improve:* give every escalation ticket 5's box: the question, the options, who answers, by when, and an **Answer** button for the role asked.

**3. The subject is unreadable at 1280.** List, 1280. *Slows.* The text gets 108 px, about 10 characters: "Playbooks a…", "Support que…" (four rows look alike). All 25 are cut. The table is also wider than the screen (1,343 px in the kit's open list, 1,398 on live's All list), so Priority runs off the edge. One long Pending status makes that column 277 px wide.
*Improve:* subject first and widest, on two lines; status in one word with its detail under it; drop the Category and Date columns to the opened row. Suggest a change to Jason's wireframe columns: Date gives way to Last activity.

**4. Late looks the same as on time.** List and ticket, both. *Blocks spotting trouble.* No "late" or "overdue" appears anywhere on the list, though 0184 §2 says a ticket past its time "is shown late". The first ten rows are all past due. The Due filter matches one exact day, so "overdue" can't be asked.
*Improve:* "5 days late" in words and colour in the Due cell; an **Overdue** view; time in the current status ("Escalated 6 days").

**5. No view of what changed.** List, both. *Blocks the morning read.* There is no last-activity column, sort or filter; the Date filter is also one exact day. The code already loads each row's last line but shows it only in the opened row.
*Improve:* a **Since yesterday** view: new, moved, answered, resolved, each with one plain line.

**6. A stopped queue looks like a working one.** Both pages, both. *Slows, misleads.* The queue is paused and one ticket at a time has the turn (0184 §1 note). The list doesn't say so. On tickets 4 and 7 the row says only "Queued"; by the code, the reason is inside the task's fold.
*Improve:* one line above the list: "Paused since 12/23. Ticket 00006 has the turn. Next: 00007." (example); mark the turn on its row; say "Queued: waiting its turn" on the task.

**7. The opening screen doesn't answer "where does this stand?"** Ticket, both. *Slows.* At 1280, twelve detail rows, the full request and Done-when come before any work, and status and priority each appear twice. On the phone, the first screen is the request.
*Improve:* a short top block: what it is, where it stands, who has it, what is next, what I can do. Done tasks fold to "6 done"; the live task comes first.

**8. The thread buries people under machinery.** Ticket, both. *Slows.* One new task on ticket 6 makes three long lines repeating the same text ("Task added", "Applied (agent, session_01CXLi5i9…", "Building by…").
*Improve:* one line per event in plain words, the raw record in a fold; filters for Decisions, Replies, Status changes, Everything; show roles, not session ids.

**9. The subject isn't a link.** List, both. *Slows, on every ticket.* On the phone the number is 97 × 15 px, and on the first row it runs off the right edge (starts at 335 px, 97 wide). R17 already sets "name as link".
*Improve:* the subject opens the ticket.

**10. Counts that don't add up.** Ticket, both. *Slows, costs trust.* Ticket 6 says "9/11 complete" over seven rows, six of them done. Ticket 2 is Resolved at "29/46 complete".
*Improve:* count only the tasks that matter: "6 of 7 done, 1 running"; withdrawn ones never count.

**11. The main buttons are often dead.** Ticket, both. *Annoys; slows on the phone.* As staff, Respond, Save and Mark done are all greyed on both tickets. On the phone Save and Mark done hold the fixed bar, greyed, while Escalate, Record ruling and Verify now sit behind "…". The reasons are hover titles, which a phone doesn't show.
*Improve:* the bar carries the one action that can be taken now; Save appears after a change; reasons are written out.

**12. Diagnostic doesn't say what it starts.** Ticket, both. *Annoys.* It is the first button, has no explanation, and sends at once.
*Improve:* "Check again", with what will happen and when it last ran.

**13. Related tickets is noise.** Ticket, both. *Annoys.* Ticket 6 lists 59, by same area (50) and category (29).
*Improve:* show only linked, duplicate, blocking and blocked tickets.

## 3. The one change that would help most

**Open the queue on the reader's own working day:** a row of counted views above the list, **Needs me · Stuck or late · Running now · Since yesterday · All open**, with "Waiting on" and "Last activity" on every row. Saved views, "Needs me now" included, are already Jason's yes for Pulse (`design/table-standard.md`). The escalation box (finding 2) then answers "what do I do about this one?"

**Remove:** the second Status and Priority; Same Category; the Category and Date columns; withdrawn tasks from the counts; session ids and repeated "Applied" lines from the default thread.

## 4. Keep

- Ticket 5's waiting box: who is asked, the question, what a reply does and doesn't do.
- Open in place on the list, one row at a time.
- Critical first, then highest tier; badges that differ by shape too.
- The phone cards: they read far better than the 1280 table.
- Greyed actions with a reason, Undo on the thread, Escalate asking why.
- Done-when beside the request, and evidence inside each task.
