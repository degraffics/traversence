# #2445: a ticket that waits for Jason (design gate mockup, round 2)

Plan: `handoffs/2445-plan.md` r5, C5 to C8. The page is the real support ticket page from a copy of live (mirror 241eda1), without the admin's frame; `mockup.php` changes the copy only.
**Nothing is built.** The data is a sample in ticket 5's shape; people, dates, rulings, the second brief and the Tier V ticket are made up. `words.php` holds every word as code. `{task}` is the brief's number, `{no}` a TRV- number, `{link}` the ticket's full address ending `#st-wait`.

**7-day words stand alone.** Each is its own sentence, paragraph or form note, from a `close7_…` function, marked **[7]**. Taking them out touches no other line.

**"Turn":** every "when this ticket's turn comes" becomes "now" (or is left out) when `SupportRun::paused($ticketId, $pdo)` is empty, that is, when *this ticket* has the turn. Whether the queue is paused doesn't decide it.

## 1. The waiting box (new; live shows one line)

| Line | Staff | Jason |
|---|---|---|
| 1, bold | Waiting on: Requester reply (Jason), his answer to the CEO's brief, task #{task} "{name}" | the same |
| 2 | Only Jason can answer this, with Record ruling on his own login. If the brief must change or isn't needed, press Ask the Project Manager. | The CEO asks: "{question}" |
| 3 | | Answer here, with Record ruling. A reply to an email moves nothing. The brief's task then runs with your words when this ticket's turn comes. |
| Button | **Ask the Project Manager** | **Record ruling** |
| 4 | Status is greyed until he answers: nobody can mark this done while it waits. | Status is greyed until you answer: nobody can mark this done while it waits. |
| 5 **[7]** | With no ruling from him, this ticket closes on {date, the site's time element} at the earliest. Nothing is approved by that. | With no ruling from you, … |

- **Two or more briefs:** line 1 "…his answers to the CEO's 2 briefs (tasks #452 and #460)"; staff "If a brief must change…"; Jason one line each, "Task #{task}, the CEO asks: "…"", then "You answer one brief at a time."
- **Tier V, no brief task:** line 1 "…his ruling on the question: "{question}""; staff "If you need anything else on this ticket, press Ask the Project Manager."; Jason "Your ruling closes the question."
- **Status** (header chip, control, Details): Pending · Requester reply (Jason). The control's title is line 4.
- **Ask the Project Manager** opens in the box: "What do you need?" / "This adds a task for the Project Manager. It runs when this ticket's turn comes. The ticket then waits for Jason again, unless the brief was withdrawn." (Tier V: ends at "again.") / **Add the task**, Cancel. Empty: "Say what you need." Done: "The Project Manager has it."
- **Add a task** (live's form, one new line): "The ticket works this task when this ticket's turn comes, then waits for Jason again."

## 2. The greyed controls (title, and in words on the page)

| Control | Words |
|---|---|
| Run, Withdraw task on the brief | Only the CEO, the Project Manager and Jason (the Founder) can run or withdraw the CEO's brief to Jason. If it must change or isn't needed, press Ask the Project Manager, above. (The second sentence only while the box is there.) |
| Run, Withdraw task on a Closed ticket, for everyone | Title, live's words: It is closed: reopen it first. In the ▾: Run and Withdraw task are greyed: the ticket is closed. Reopen it first. |
| Undo on Jason's own ruling | Only Jason can undo his own ruling. |
| Undo on a brief's withdrawal (not in a shot) | Only the CEO, the Project Manager and Jason (the Founder) can undo the withdrawal of a brief to Jason. |

Undo on a ruling asks: "Why undo it? Your words no longer go to any run that hasn't started, and the ticket stays where it is. (kept on the thread)" ("The words…" for another's ruling). Live asks only "Why undo it?" and says the old value comes back.

**What the server answers a direct request** (`FW_REFUSED`, not in a shot):
"The action is done" can't be used while this ticket waits for Jason: only his ruling, on his own login, answers it. /
"The higher tier acted" can't be used on a Tier V question: only Jason's ruling, on his own login, closes it. /
Only the CEO, the Project Manager and Jason (the Founder) can merge away a ticket that waits for Jason. /
This brief can't be marked Done while it waits for Jason: only his ruling, on his own login, answers it. /
Only the clock closes a ticket that waits for Jason.

## 3. Record ruling

- **Jason:** the question, "Your answer, in your own words", then "Recorded on your own login, this is your answer. The brief's task then runs with your words when this ticket's turn comes." **Record my answer**, Cancel, and a small link, "Record someone else's words". Who, when, where and why are not asked: the page sends them ("It answers the CEO's brief, task #{task}").
- **Two or more briefs:** "Which brief are you answering?", one choice each with its question, nothing chosen, no "both". Note: "…Only that brief's task runs with your words, when this ticket's turn comes. The ticket then waits for your answer to the other." None chosen: "Choose which brief you are answering."
- **Tier V:** "The question, as {who} escalated it: "…"" and "…this is your answer. It closes the question."
- **Someone else's words:** "Kept on the ticket as their words. It isn't your answer, and the ticket still waits for you.", live's fields, empty, **Record their words**, and the link "This is my own answer".
- **Anyone else:** "Only Jason's own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: {link}. What you record here is kept with your name on it: it isn't his approval, and the ticket still waits for him."

## 4. Thread lines

| Event | Words |
|---|---|
| Goes Pending | Status Evaluating → Pending: Waiting on a named action: nothing else on this ticket is unfinished, and nothing is approved without Jason's own answer (Requester reply (Jason): his answer to the CEO's brief, task #{task} "…") |
| Turn (live's code) | Its turn is over (Pending: Requester reply (Jason), his answer to the CEO's brief, task #{task} "…"). Next: {no}. Once it resumes, it takes its place in the queue's order again. |
| His ruling | …ruling: by Jason (the Founder), {time}, on his own login: "…" (why: …) |
| Relayed, by anyone | …{time}, passed on by {who}: "…" (why: …). Kept on the ticket: it isn't Jason's approval, and the ticket still waits for his own ruling. Ask him to record it himself: {link} |
| Someone else's words, by him | …{time}, recorded by Jason: "…" (why: …). Jason recorded it as someone else's words: it isn't his answer, and the ticket still waits for his own ruling. |
| Staff ask | Applied (page, {who}): asked the Project Manager, task #{n} (live's "Task added: {who} asks: {words}" is beside it) |

The move back starts "The wait is over", never live's "The action is done":

| Ending | Words |
|---|---|
| Answered | The wait is over: Jason answered the CEO's brief (task #{task}) on his own login. Its task runs with his words when this ticket's turn comes. |
| One of two | The wait is over for now: … The ticket then waits for his answer to task #{other}. |
| Tier V | The wait is over: Jason answered the question on his own login, and it is closed. The ticket takes its place in the queue's order again. |
| Run | The wait is over: {who} pressed Run on the CEO's brief (task #{task}). It runs when this ticket's turn comes. Jason has recorded no ruling on it on his own login since the CEO last asked. |
| Withdrawn | The wait is over: {who} withdrew the CEO's brief (task #{task}). Jason has recorded no ruling on it on his own login since the CEO last asked, and nothing was approved in his name. … (By the CEO: "The CEO withdrew the brief to Jason (task #{task}).") |
| Asked | The wait is over for now: {who} asked the Project Manager (task #{n}). That task runs when this ticket's turn comes. The ticket then waits for Jason again, unless the brief was withdrawn. |
| Task added | The wait is over for now: {who} added a task (#{n}). It runs when this ticket's turn comes. The ticket then waits for Jason again. |

Round 1's "finished the CEO's brief" is gone: Done is refused while it waits. Our own addresses in a thread line are now links (live prints them as text).

**Reopen, on any ticket:** "Status Closed → Diagnosing: Reopened: {the reason the person wrote}"; the menu says "Diagnosing: reopen it". Both replace live's "the same problem…". Then, by the system:
"Jason's ruling goes to the CEO's brief (task #{task}). Its task runs with his words when this ticket's turn comes."
Tier V, no ruling: "Jason has recorded no ruling on the question on his own login. The CEO asks him again with task #{n}, which runs when this ticket's turn comes. The ticket then waits for Jason again."
Tier V, ruled: "The CEO's task #{n} carries Jason's ruling on the question. It runs with his words when this ticket's turn comes."

## 5. Closed after 7 days: all of it **[7]**

- **Thread, the clock:** Status Pending → Closed: Closed: no reply: Jason recorded no ruling on his own login in 7 days for the CEO's brief (task #{task}). Nothing was approved. Reopen takes the ticket back to Diagnosing. (Tier V: "…for the question on this ticket.")
- **Box, staff:** **Closed after 7 days: Jason recorded no ruling on his own login. Nothing was approved.** / It waited for his answer to the CEO's brief, task #{task} "…". / Jason can still answer. He records his ruling on his own login first: {link}. Then press Reopen: the brief's task runs with his words. / Reopened without his ruling, the ticket goes back to Diagnosing and waits for him again.
- **Box, Jason:** the same said to him, with the question, and "You can still answer. Press Record ruling first, then Reopen: the brief's task runs with your words." Record ruling is the main button.
- **After he answers:** **Closed after 7 days with no ruling. Jason has recorded his ruling since, on his own login: {time}.** / Press Reopen to put his words to use. The ticket goes back to Diagnosing, and the brief's task (#{task}) runs with his words when the ticket's turn comes. **Reopen** is the main button. His thread line ends "The ticket is closed: Reopen puts his words to use."
- **Tier V:** "It waited for his ruling on the question: "…"", "Then press Reopen: the CEO gets his words.", and once he has answered "…a task for the CEO runs with his words…".
- **Form notes:** Jason "Recorded on your own login, this is your answer. The ticket is closed: press Reopen after it, and the brief's task runs with your words."; someone else's words "Kept on the ticket as their words. It isn't your answer."; anyone else, as in 3, with "Then press Reopen." and without "still waits".

## 6. The one reminder a brief

Subject **Decide: {name} (reminder)**. Its button is **Answer on the ticket**, {link}.

> Decision (nothing changes on the site yet): the CEO's brief on ticket {no} has waited {n} days for your answer.
>
> The CEO asks: "{question}"
>
> Answer on the ticket, with Record ruling. A reply to this email moves nothing. The brief's task then runs with your words when the ticket's turn comes.
>
> Nothing is approved without your own answer. This is the only reminder for this brief.
>
> **[7]** With no ruling from you, the ticket closes on {Jan 1, 2027, 8:05 AM MST} at the earliest. Nothing is approved by that, and you can reopen it.

- **Tier V:** "ticket {no} (Tier V) has waited {n} days for your ruling." / "The question, as {who} escalated it: "…"" / "…Your ruling closes the question." / "This is the only reminder."
- **Another brief waiting too:** "The ticket also waits for your answer to task #{other}, which has its own reminder."
- An email can't draw the site's time element, so the date is written out with its zone, worked out when it is sent.
- **Thread:** "Reminder sent to Jason: the CEO's brief (task #{task}) has waited {n} days for his answer. In his Pulse; email accepted by the mail server." Failed: "The reminder to Jason was not delivered: {why}. It is tried again by itself." **[7]** "The ticket doesn't close before a reminder is delivered."
- Its name in the notice settings: "A decision still waiting for you".

## 7. FAQ (the five `.md` files here; all else in them is live's text)

| Entry | What changes |
|---|---|
| 180-work-queue/0080 | When Jason is named; "Jason's answer" in Pending's list; one paragraph on this wait; one on the 7 days **[7]** |
| 180-work-queue/0120 | An Escalated ticket whose only wait is Jason's answer goes Pending, and its turn ends |
| 180-work-queue/0050 | Who may withdraw a brief that waits for Jason; what Undo on a ruling does; whose Undo is whose |
| 180-work-queue/0020 | Adding a task while it waits; the Ask the Project Manager button |
| 030-the-directory-get-local/3050 | "Yes, for a brief on the Work queue"; a new last paragraph: not for a support ticket |

## 8. The reviews' must-changes

| Move | Must-change | Where |
|---|---|---|
| 21923 | 1 Staff box names who can help | §1: now a button, by the plan's r5 |
| | 2 A relayed answer has a next step | §3, §4, with the full link |
| | 3 "No answer came" is untrue | §5 |
| | 4 Closed: the order, and the state after he answers | §5; `closed`, `closed-answered` |
| 21924 | 1 The question in his box and form | §1, §3 |
| | 2 Staff box opened with a control they can't use | §1. Not "Nothing for you to do": there is a button now |
| | 3 A date, not "7 days" | §1, §6 |
| 21925 | 1 Tier V words | every section; `tier5…`. "Your ruling closes the question", not "the ticket goes back into the queue" |
| | 2 Several briefs | §1, §3: a choice, not one answer for all (r4) |
| | 3 A date | §1, §6 |
| | 4 Who may run or withdraw | §2, on the controls, not in the box |
| | 5 FAQ 0080 | §7 |
| 21926 | 1 The question in box and form | §1, §3 |
| | 2 Why Status is greyed, for both | §1 line 4 |
| | 3 Closed: Run and Withdraw greyed | §2; `closed`, `closed-task` |
| | 4 Closed, then he answers | §5. For staff the box has Reopen only; Record ruling stays under the tasks |
| | 5 Undo on his own ruling | §2; `answered-thread`, `undo-panel` |
| 21927 | 1 Two briefs | the choice (r4) |
| | 2 Tier V | as 21925's 1; the reopened state is `tier5-reopened` |
| | 3 "Ran", "finished", "no ruling" | §4 |
| | 4 Closed, then he answers | §5 |
| | 5 Words chosen by this ticket's turn | "Turn", at the top |
| | 6 "Kept on the ticket only" | §4: "only" is gone |
| 21935 | Ask button; where he answers; Reopen's reason; FAQ | §1, §1 and §6, §4 (`reopened-thread`), §7 |

## Layout changes

- The phone's status chip wraps; the Status control is wider and leaves off "(now)" in this state. Details says the wait once. "Change status" on the phone is outlined when the box has the main action.
- On the phone, while Jason's form is open, the box hides its copy of the question and its button.
- The box has the same id waiting and closed, so an old link still lands on it.
- **WIDER THAN THE PLAN, for the Project Manager to decide: Run in the ▾ of *every* stopped task on the phone.** Live hides Run at 390, so no stopped task can be run from a phone. Four of five reviewers want it on all; 21924 wants it on the brief only. Drawn on all.

## Shots (`-1280.png` and `-390.png`, deviceScaleFactor 2)

`waiting`, `ask-form`, `asked-thread`, `waiting-thread`, `greyed`; `waiting-jason`, `ruling`, `ruling-other`, `two`, `two-form`; `ruling-staff`, `relayed-thread`; `answered-thread`, `answered-task`, `undo-panel`;
`closed`, `closed-jason`, `closed-task` (390 only), `closed-answered`, `closed-answered-jason`, `closed-thread`, `reopened-thread`; `tier5`, `tier5-jason`, `tier5-form`, `tier5-closed`, `tier5-reopened`; `email`, `email-tier5`; `faq-0080`, `faq-0120`, `faq-0050`, `faq-0020`, `faq-3050`.

Made by `bash run.sh <traverse-3way-sync> <scratch dir>`; database `t_design2445` only. `shots.mjs` checks the words, the greyed controls, the forms and no sideways scroll: 202 checks pass. The blue label is the mockup's; the phone's fixed Save bar is hidden in all shots but `undo-panel`.

## Open, for the reviewers and the builder

1. **After he answers, any staff member can still withdraw the brief's queued task** (seen in `answered-task`), which would drop his answer. The plan limits Withdraw only while the brief waits. Suggest keeping the limit until that run has finished.
2. **Ask the Project Manager is only in the waiting box.** Once a task is added the box goes until that task is done, and someone who may not undo a brief's withdrawal has no such button either. Suggest it beside Add a task too.
3. **A Tier V question that has its own unfinished "Answer the escalation" task** is not drawn. It uses the Tier V words; its Withdraw is greyed for everyone, with words still to write.
4. **On the Closed ticket staff have no filled button:** the useful first step is Jason's, and Reopen pressed first only starts the wait again.
5. **The CEO's own words can mislead.** Ticket 5's brief says "Yes closes the ticket", quoted as written; the line under it says what an answer does.
6. **A long question can be cut:** live keeps 300 characters of it.
7. **The email has no drawn button:** live sends it as plain text, with the title repeated above the body.
8. **Live's FAQ page shows none of `180-work-queue`'s entries** (no `topic.md`); the mockup's copy was given one to draw them. 0020 also says "the +" for Add a task, which live has under ⋯; left alone, as this release doesn't change it.
