# Founder view: the support queue as Jason meets it

Seen in Playwright on the kit at 390, then 1280, plus the live page text and the live code. "Judgment" marks my view, not Jason's. His recorded words: "the only issues that I need are Tier 5 … should always get my attention. If I need to address an Tier 5 issue I open the ticket and from there … address and proceed" (0184 §7 note) and "no deadends!" (0184 §5 note).

## 1. What I did

1. **Answer from the emailed link (390, ticket 5, `#st-wait`).** The page opened scrolled 307px down, with the wait box at the very top edge, behind the 83px header. The question's start was hidden. I scrolled back, read about 90 words, pressed Record ruling, met the question again, typed "Yes" and pressed Record my answer. I got through, but blind (next task).
2. **Read what I was approving.** I gave up. The page names two files, with no link, summary, options or recommendation. The approval covers a 45 KB document and a 204 KB data file.
3. **Find what needs me, starting from the list (390, 1280).** Ticket 5 was the first row, but only because it is Critical IV. The row says "Pending · Requester reply (Jason)". Nothing says "needs your answer", and no filter picks out only his.
4. **Open that ticket from the list (390).** I tapped the title, then the line under it: nothing happened. Only the ticket number is a link, and on this row it is cut to "202…". The way in was the ⌄ button, then "Open ticket".
5. **One spare minute: is the business moving?** I couldn't tell. The list says "1–25 of 129 open", and about half the first page reads Escalated. Nothing says what finished today or what is stuck.

## 2. Findings, ranked

**1. He is asked to approve something he can't open.** Ticket, both widths. *Blocks.*
Evidence: the question names `claude-docs/support-queue-playbooks.md` and a `.json` "both in main"; no link on the page contains "playbook". R21 requires a full link wherever he acts.
Improve: link the thing itself in a readable page, with a three-line summary of what Yes accepts. Refuse to send a brief whose subject has no link.

**2. The question isn't a Decision Brief.** Ticket, both widths. *Blocks a sound decision.*
0184 §5 sets four parts "enforced by code": the area, options and trade-offs, the recommendation, and his choices as buttons. The page gives one sentence and an empty text box. The CEO's recommendation is missing. So is "Decision (nothing changes on the site yet)", which task #503 has and the box drops.
Improve: show the four parts, then **Approve**, **Change something…** and, where offered, the other options. Keep the text box for his own words. An unanswered brief must stay unapproved.

**3. The ticket contradicts itself on whether he should be asked.** Ticket 5. *Blocks trust.*
A finished task (the CTO's Prior Ruling Check) says "no Decision Brief to Jason". The Plan task says what remains is his approval, "as a Tier V Decision Brief". The task now asking him is titled "decided here, never sent to Jason", and the badge says IV. The Done-when does say "Jason approves the draft", which probably explains the ask (my reading).
Improve: the box needs one line, "Why this is yours", citing the reason. Code should check that line against earlier rulings on the ticket before asking.

**4. The emailed link hides the question.** Ticket, 390 and 1280. *Slows, at the worst moment.*
`#st-wait` lands at 0px, under the fixed header. I found no `scroll-margin-top` for it in the ticket page's code; the shared command strip has one. Shots: `fv/land-390.png`, `fv/land-1280.png`.
Improve: give it the same offset.

**5. On the phone, the row doesn't open the ticket.** List, 390. *Blocks a first try.*
Title and status line are plain text. The only direct link is the number, 15px high; on ticket 5 it starts at 335px and is cut off, leaving roughly 35px. 0058 §11 says the name is the link.
Improve: make the title, or the whole row, open the ticket. Keep ⌄ for the peek.

**6. The list has no "Needs you".** List, both widths. *Slows; blocks once tickets grow.*
His tickets show Assigned "Project Manager" and share "Pending" with every other wait. The Decision Brief process promises a "Tier V filter"; there is no tier filter at all. A waiting ticket that isn't Critical would sink.
Improve: on his login, a strip above the list: "1 needs your answer: Approve the playbooks", opening straight to the question.

**7. No sign that the business is moving.** List, both widths. *Slows; he leaves without what he came for.*
First page in the live text: 12 of 25 Escalated, 7 Incoming, 2 Resolving. The Critical ones were all due 12/19 or 12/20; it is now 12/25. "Escalated" reads as trouble for him, though these belong to the PM or CEO.
Improve: one line of facts from the records: resolved in the last 24 hours, being worked now, past due, oldest wait. It sends nothing, unlike the daily summary he called "ineffective". (Judgment.)

**8. Subjects are specifications, not names.** Both pages. *Slows.*
"ReleaseWatch::markDelivery never marks a delivery live when it carries a migration". At 1280 the list shows about 10 letters ("Support que…" on five rows). At 390 the ticket shows nine capital lines.
Improve: a plain title of up to about 60 characters, with the full request below. Widen Subject.

**9. The box explains the machine more than the decision.** Ticket, 390. *Slows.*
"The brief's task then runs with your words when this ticket's turn comes", "A reply to an email moves nothing", the page's own address, and why Status is greyed.
Improve: keep the question, the choices and "What happens after you answer". Drop the address and the greyed-status line on his login.

**10. The controls he can't use outrank the one he needs.** Ticket, 390. *Annoys.*
The fixed bottom bar holds Save and Mark done, both greyed. Change status is greyed at the top. Record ruling, the only useful action, scrolls away and is otherwise third in the ⋯ menu.
Improve: while the ticket waits for him, the bar's main button is "Answer".

**11. What follows an answer is vague.** Ticket, both widths. *Slows.*
The question says "Yes closes the ticket". The box says a task runs when the ticket's turn comes. The code queues the task again; it doesn't close the ticket. The coded success message is only "Your answer is recorded."
Improve: say "Recorded. The CEO's task runs next; you'll see it here", then offer the next question that needs him, or "Nothing else needs you". (From the code; the kit shows no success.)

**12. I found no code that tells him.** *May block; needs checking.*
In `SupportQueue.php` and `SupportRun.php`, I found no send to Jason when a ticket starts waiting on him; the sends I read go to requesters. The CEO may email by hand. 0184 dates the 2-day reminder as still to come (#2456).
Improve: the wait itself sends the push and email, with the question and the link, and the thread shows it was sent.

## 3. The one change that would help most

**Make the question a real Decision Brief: what it is, a link to it, the recommendation, and choice buttons, at the top of the page.** It fixes 1, 2, 9 and 11 together, and 0184 §5 already decides it. The "Needs you" strip should follow.

**Remove, on his login while a ticket waits for him:** the page's own address, the greyed-status sentence, the greyed Save and Mark done, and "Record someone else's words" (move it to ⋯: it opens a five-field form that doesn't answer the question).

## 4. Keep

- The wait box above everything else, in plain sight, with one filled button.
- "What it asks isn't approved until you record your answer here", and only his own login counting.
- "Write your answer first." when the box is empty.
- His words stay in the form when sending fails.
- A new answer replacing the old one until the task starts (in the code).
- The thread closed on the phone, its latest line shown.
- The ⌄ peek on the list.

**Not tested:** a real email, a real recorded answer, a ticket with two questions, a Tier V ticket. The kit has none.
