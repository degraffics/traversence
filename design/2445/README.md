# #2445: a ticket that waits for Jason (design gate mockup)

Plan: `handoffs/2445-plan.md` r3, C5 to C8. The page is the real support ticket page from a copy of live (mirror 241eda1), without the admin's frame;
`mockup.php` changes the copy only. **Nothing is built.** The data is a sample in ticket 5's shape (its number, badge, brief and question; the other
tasks, people, dates and rulings are made up). `words.php` holds every word as code. `{task}` is the brief's number, `{no}` a TRV- number.

**7-day words stand alone.** Each is its own sentence or paragraph, from a `close7_…` function, marked **[7]** below. Taking them out touches no other line.

## 1. While it waits

| Where | New words | Replaces |
|---|---|---|
| Status: header chip (390), Status control, Details | Pending · Requester reply (Jason) | new `PENDING` label |
| "Waiting on" box, line 1; Details | Waiting on: Requester reply (Jason), his answer to the CEO's brief, task #{task} "{the task's words}" | nothing (live's form, new detail) |
| … several briefs | …his answers to the CEO's 2 briefs, task #… "…" and task #… "…" | |
| … a Tier V question | …his ruling on the question: "{question}" | |
| Box, line 2, for staff | "The action is done" can't be used while the CEO's brief waits for Jason. The way on: Jason records his ruling on his own login, or task #{task} is run again or withdrawn. | new |
| Box, line 2, for Jason, with a **Record ruling** button | Your answer goes in Record ruling. The brief's task runs again with your words, and the ticket goes back into the queue. | new |
| Box, line 3 **[7]** | With no answer in 7 days, this ticket closes with a note. Nothing is approved by that. | new |
| Thread, the system | Status Evaluating → Pending: Waiting on a named action: nothing else on this ticket is unfinished, and nothing is approved until Jason answers (Requester reply (Jason): his answer to the CEO's brief, task #{task} "…") | live's form, new reason and detail |
| Thread, the system | Its turn is over (Pending: Requester reply (Jason), his answer to the CEO's brief, task #{task} "…"). Next: {no}. Once it resumes, it takes its place in the queue's order again. | none: live's own code wrote it |

## 2. The greyed controls

| Control | Reason (its title, and in words on the page: a phone shows no title) |
|---|---|
| Status, and Change status on the phone | Box line 2 for staff, above. It is the only move from this state, so the whole control is greyed. |
| Run on the brief | Only the CEO, the Project Manager and Jason (the Founder) can run the CEO's brief to Jason. In the task's ▾: "Run is greyed: only the CEO, …" |

## 3. Record ruling

| Who | Note at the top of the form |
|---|---|
| Jason, "Mine: this is my answer" | Recorded on your own login, this is your answer. The brief's task runs again with your words, and the ticket goes back into the queue. |
| Jason, "Someone else's" | Kept on the ticket as their words. It isn't your answer, and the ticket still waits for you. |
| Anyone else | This ticket waits for Jason's own ruling, recorded on his own login. What you record here is kept with your name on it: it isn't his approval, and the ticket still waits for him. |

On his login: "Whose words are these?" (new); "Your answer, in your own words" for "Their words, quoted exactly"; Who and Where are hidden; Why is filled in:
"It answers the CEO's brief, task #{task}". "Someone else's" brings live's fields back, Who said it empty ("Their name or role").

Thread lines (live's "Applied (page, {who}): ruling: by {name}, {time}: "{words}" (why: {why})", plus the server's mark):

- **His own:** "…by Jason (the Founder), {time}**, on his own login**: "…" (why: …)", then by the system: "Status Pending → Evaluating: **The wait is over:** Jason answered
  the CEO's brief (task #{task}) on his own login. The task runs again with his words when this ticket's turn comes. The ticket takes its place in the queue's order again."
  With the queue not paused: "…with his words now.", and no sentence on the order.
- **Relayed:** "…{time}**, passed on by {who}**: "…" (why: …). Kept on the ticket only: it isn't Jason's approval, and the ticket still waits for his own ruling." No other line.
- **Someone else's, recorded by him:** "…{time}**, recorded by Jason**: "…" (why: …). Jason recorded it as someone else's words: it isn't his answer, and the ticket still waits for his own ruling."

"The wait is over" replaces live's "The action is done" for this kind only: when a task is only added or withdrawn, no action was done. Its other endings, each then "The ticket takes its place in the queue's order again.":

| Event | After "The wait is over: " |
|---|---|
| Tier V question answered | Jason answered the question on his own login, and the escalation is closed. |
| Run | {who} ran the CEO's brief again (task #{task}). Jason has recorded no ruling on it. (Jason himself: "He has recorded no ruling on it.") |
| Done | {who} finished the CEO's brief (task #{task}). Jason has recorded no ruling on it. |
| Withdrawn | {who} withdrew the CEO's brief (task #{task}). Jason recorded no ruling on it, and nothing was approved. |
| Task added | {who} added a task, so there is work to do. The CEO's brief (task #{task}) still has no answer from Jason. |

A ruling's Undo button says "Undo this: the words no longer go to the task, the ticket stays where it is, and the Undo is its own line" (live: "the old value comes back").

## 4. Closed after 7 days: all of it **[7]**

- **Thread, the clock:** "Status Pending → Closed: Closed: no reply: No answer came from Jason to the CEO's brief (task #{task}) in 7 days. Nothing was approved. Reopen takes the ticket back to Diagnosing."
- **Box:** "Closed after 7 days: no answer came from Jason to the CEO's brief, task #{task} "…". Nothing was approved." / "Reopen takes the ticket back to Diagnosing. If the brief still has no
  answer, the ticket waits for Jason again." / for staff "Jason can still answer: a ruling he records on his own login is kept, and reaches the brief's task once the ticket is reopened."; for Jason "You can still
  answer. Record ruling keeps your words, and they reach the brief's task once the ticket is reopened."
- **Buttons:** Reopen, Record ruling. Reopen asks "Why reopen it? (kept on the thread)" in the site's own panel.
- **The form's notes when Closed:** Jason: "Recorded on your own login, this is your answer. The ticket is closed, so your words reach the brief's task once it is reopened."; someone else's: "Kept on the ticket as their
  words. It isn't your answer."; anyone else: "This ticket closed with no answer from Jason. What you record here is kept with your name on it: it isn't his approval. Only a ruling on his own login answers the brief."
- **For the builder, not in a shot:** Reopen here writes "Reopened: {why}" and its Status choice reads "Diagnosing: reopened"; live's "The same problem was reported again" would be untrue.

## 5. The one reminder

Subject: **Decide: {the brief, without "Decision Brief to Jason:"} (reminder)**. Body:

> Decision (nothing changes on the site yet): the CEO's brief on ticket {no} has waited {n} days for your answer.
>
> The CEO asked: "{the question}"
>
> To answer, open the ticket and press Record ruling. The brief's task then runs again with your words, and the ticket goes back into the queue. A reply to this email can't answer it: only a ruling from your own login does.
>
> Nothing is approved until you answer. This is the only reminder.
>
> **[7]** With no answer, the ticket closes with a note 7 days after it began to wait. Nothing is approved by that, and you can reopen it.

Button: **Answer on the ticket**, https://traversence.com/admin/dashboard/support/{id}#st-wait

- **Tier V question:** subject from the ticket's; "ticket {no} (Tier V) has waited {n} days for your ruling." / "The question, as {who} escalated it: "…"" / "…Your ruling closes the question, and the ticket goes back into the queue."
- The CEO's own opening "Decision (nothing changes on the site yet):" is left off the quote, so it isn't said twice. `{n}` is counted, not fixed at 2: a late send stays true.
- **Thread, the clock:** "Reminder sent to Jason: the CEO's brief (task #{task}) has waited {n} days for his answer. In his Pulse; email accepted by the mail server." Failed: "The reminder to Jason was not delivered: {why}. It is
  tried again by itself." **[7]** "The ticket doesn't close before a reminder is delivered."
- Its name in Notify's settings, shown in the footer: "A decision still waiting for you" (a new kind; "A Founder ruling for you (Tier 5)" isn't true of a Tier IV ticket).

## 6. FAQ (the two `.md` files here; all else is live's text)

- **0080:** "Only a Tier V question names Jason…" becomes "Jason (the Founder) is named only for a Tier V question, or while a brief from the CEO waits for his answer; both reach him as a Decision Brief." One new paragraph on this wait, one on the 7 days **[7]**;
  "Staff only" moves to its own last line.
- **0120:** "An Escalated ticket keeps its turn while it waits for an answer" gains ", unless the only thing it waits for is Jason's answer to a Decision Brief: it then goes Pending, and its turn ends."

## Layout changes, all small

- The phone's status chip wraps (live cuts it at 9rem, so "(Jason)" would not show). The Status control is wider, and leaves off "(now)" in this state, so it stays on one line with Priority.
- Details says the wait once (live says a Pending ticket's detail twice).
- **Run in a stopped task's ▾ on the phone.** Live hides the Agent column at 390 and Run with it, so nobody can run a task from a phone.

## Shots (`-1280.png` and `-390.png`, deviceScaleFactor 2)

`waiting`, `waiting-thread`; `greyed` (1280), `greyed-status` and `greyed-run` (390); `waiting-jason` (1280), `ruling`, `ruling-other`, `ruling-staff`; `relayed-thread`, `answered-thread`, `answered-task`;
`closed`, `closed-jason`, `closed-thread`; `email`, `email-tier5`; `faq-0080`, `faq-0120`.

Made by `bash run.sh <traverse-3way-sync> <scratch dir>`; database `t_design2445` only. `shots.mjs` checks the words, the greyed controls and no sideways scroll: 93 checks pass. The blue label is the mockup's; the phone's fixed Save bar is hidden in the shots only.

## Open, for the reviewers

1. **Withdraw task on the brief is open to any staff.** Run is limited, but withdrawing it also ends the wait. The plan doesn't limit it. Suggest the same three people.
2. **Reopen with no answer.** By C2 a reopened ticket whose only open task is still the brief goes Pending again at once, with a new 2 and 7 days. The box says so; the plan doesn't.
3. **Run on a Closed ticket:** live doesn't refuse it. It should be greyed there ("It is closed: reopen it first").
4. **The email has no drawn button.** Live sends a Founder notice as plain text: the button is the line "Answer on the ticket: {link}", and the title is repeated above the body, so "Decision (…" is the body's first line but the email's second.
5. **A long question can be cut.** Live keeps 300 characters of a question; the reminder can only quote what was kept.
6. **"Whose words are these?"** comes from the request, but can only take his login's power away: "Mine" counts only with `Access::isFounder()`.
7. **While the queue is paused, his answer doesn't run at once**: the task waits, Queued, for the ticket's turn. The words say so on the thread; the form says "goes back into the queue".
8. **Other FAQ entries:** 0040 ("The owner answers with Run") and 0050 (Record ruling) stay true for other tasks but don't mention this wait. Not changed here.
9. **Live's FAQ page shows none of `180-work-queue`'s entries** (no `topic.md`); the mockup's copy was given one to draw them, as #2426's was.
