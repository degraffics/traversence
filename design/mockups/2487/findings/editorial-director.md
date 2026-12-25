# Editorial Director: audit of the support queue

My people: someone opening a ticket they've never seen, who needs its story, where it stands and what's asked of them. Kit at 1280 and 390, plus live text of eight tickets.

## 1. What I did

**A. Find the ticket I should open (list, 1280).** I couldn't tell tickets apart. Five of the first twelve rows read "Support que…". I clicked a subject and nothing happened; only the ticket number or the arrow responds. The priority column was off the right edge.

**B. The same on the phone.** Better: about 30 characters of subject. Tapping the title does nothing. The way in is the arrow, a scroll, then Open ticket (or the small number, cut to "202…" on ticket 5).

**C. Answer ticket 5 as Jason.** The box says at once that it waits for me. Then I'm asked to approve two files given only as paths: no link, no summary, no recommendation. **I gave up here:** I could type "yes", but not knowing to what. Record ruling opens an empty box. At 1280 it scrolls about 1,500px down, away from the request.

**D. Understand ticket 6 cold (staff).** What is happening now (a build is running) is the seventh task row, below six finished ones. The request stops mid-word.

**E. Find out why ticket 4 is Escalated.** I couldn't. The page says "120 minutes in Escalated, 120 allowed". Its task says "read the ticket's open question", but the page never states a question. The next step was 62 thread lines.

**F. Read ticket 5's history.** Show all gives 110 lines and a page 10,632px tall, with no way to show only decisions or replies.

## 2. Findings, ranked

**1. No ticket tells its story.** Ticket, both widths. **Blocks.** Nothing says in plain words what was asked, what has been done, what is left and who acts next. Agents already write it: a recorded result for ticket 5 (`support-moves.json`) says "Remaining: Jason's approval of the draft… nothing else is to build". It isn't at the top of the page.
*Improve:* a short **Where it stands** block first: Asked, Done so far, Now, Next (who and by when). Required from whoever ends a task, and refused by code if missing.

**2. Jason is asked to decide without what he needs.** Ticket 5, both widths. **Blocks.** "Approve the playbooks draft (claude-docs/support-queue-playbooks.md, releases/support-queue-playbooks.json, both in main) as the Done-when asks?" The document is 7,946 words. The box links only to the page he is on. 0184 §5 already sets the form: area or rule, options and trade-offs, recommendation, choices as buttons.
*Improve:* build that form. Add "What you're approving" in three lines, a link that opens the draft, and Approve / Change something as buttons. Refuse a brief that lacks any part.

**3. Subjects are requests, not titles.** Both pages. **Blocks scanning.** Ticket 5's subject is a 255-character paste ending "WITH: ACTI". Its page shows four lines of capitals, then the request repeats them. `SupportIntake.php:114` copies the request and cuts it at a set length.
*Improve:* a written title of up to about 70 characters saying the outcome ("Approve the playbooks for each kind of ticket"), in sentence case. The full request stays below.

**4. The list gives the subject the least room.** List, 1280. **Blocks.** Subject is 128px wide; Status 277, Ticket # 227, Assigned 196. All 25 subjects on the default list are cut, to about 11 characters. The page is 1,394px wide, so Priority falls off screen. Jason's wireframe makes Subject the widest column by far.
*Improve:* give Subject the spare width and two lines. Shorten the number and status; drop Date. Make the title the link.

**5. "Escalated" doesn't say what is wrong.** Tickets 1, 4, 7, 11 and the list. **Blocks.** Twelve of the first 25 list rows say Escalated. On those four tickets the reason is only a clock: "1445 minutes in Resolving, 1440 allowed". The task text is the same stock sentence each time.
*Improve:* say which it is. "Late: no question is open; the Project Manager needs to restart it", or "Question for the CEO: …". An escalation without a question should be shown as late, not Escalated. Suggest a change to 0184 §2: an escalation must carry its question.

**6. The page contradicts itself about who decides.** Ticket 5. **Slows, and costs trust.** One task reads "Tier IV: decided here, never sent to Jason". Its result reads "Question to Jason (via the CEO, Decision Brief, Tier 5)". The ticket's badge is IV while it waits on Jason, though 0184 §7 says only Tier V reaches him.
*Improve:* name the person, not the tier: "Waiting on Jason". When a question goes up, retitle the task and settle which tier the badge shows.

**7. Requests are cut mid-word.** Tickets 4, 5, 6, 7 and 11, live text. **Slows.** "(form + Go/No", "(2) a build la", "treats a migration as l", "Nothing i". Nothing marks the cut or links to the rest. The cut is in the stored text, or made before the page draws it (I didn't trace where).
*Improve:* restore the full text from the source ticket, never cut a request at intake, and link the source.

**8. The thread is machinery, not a conversation.** Both widths. **Slows.** On tickets 4, 5 and 7 all nine of the newest lines are bookkeeping: turns passing, tiers corrected, tasks withdrawn. They read like "set_field: set tier V → II (was: V) (cite: …)", signed with session ids. Ticket 2 has 471 lines. Ticket 6 prints one long task sentence four times.
*Improve:* open on **Story** (requests, decisions, replies, results), with **Everything** one tap away. One line per event, role names only, ids in the detail.

**9. Lateness is never said.** List and ticket. **Slows.** On 12/25 the first eleven rows are due 12/19 or 12/20 in ordinary type. "120 minutes in Escalated, 120 allowed" reads as on time. 0184 §2 says a late ticket is shown late.
*Improve:* "6 days late" in the Due cell and at the top of the ticket.

**10. What's happening now comes last.** Ticket page. **Slows.** Finished checks come first; the live task is the seventh row on tickets 4, 5, 6 and 7.
*Improve:* the current task first and open; finished ones folded as "6 steps done".

**11. The phone opens without the subject.** Ticket, 390. **Slows.** The header is the ticket number. On ticket 5 the subject starts at 719px, under two buttons, the priority and the box.
*Improve:* the title in the header, the number small beneath it.

**12. Internal language throughout.** **Slows** anyone who isn't an agent. "Done-when", "No-go", "The brief's task then runs with your words when this ticket's turn comes", "needs mapping: area, tier".
*Improve:* "Finished when", "Stopped", "Waiting its turn", "Work starts again after ticket 6". One word list, used by code and agents.

**13. Counts that don't add up.** Tickets 2 and 5. **Annoys.** Ticket 2 is Resolved at "29/46 complete"; withdrawn tasks appear to count as unfinished (a guess).
*Improve:* leave withdrawn tasks out of the total.

**14. A correction points the wrong way.** Ticket 13. **Annoys.** "The status line above says the requester confirmed" sits above that line, because the thread is newest first.
*Improve:* name the line by its time.

## 3. The one change

**Put a plain-words "Where it stands" at the top of every ticket (Asked, Done, Now, Next and who), under a real title, and show its Next line in the list.**

**Remove:**
- the box's web address for the page you're on, and "A reply to an email moves nothing" (belongs in the email)
- session ids in the main view
- the second copy of status and priority (each is in Details and the top controls)
- "Same Area (50)" and "Same Category (29)"; keep Linked, offer the rest as a search

## 4. Keep

- The box's first line: "This ticket waits for your answer."
- "Your answer, in your own words", and "Write your answer first." when it is empty.
- On the phone, the answer form opens directly under the box, with the question beside it.
- Greyed buttons that give their reason ("1 task not done").
- Undo and the full record.
- The phone list's card: title, status, due.
- List rows that open in place.
