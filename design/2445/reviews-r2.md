# advocate-staff-views (move 21962)

**Round 2 verdict: changes (two must-changes). Queue move 21962**, role `advocate-staff-views`; the tool says it is on main. I edited no repo files.

## My round 1 must-changes (move 21923): all four met
1. **Staff box names a way on:** met by the Ask the Project Manager button (seen: `waiting-1280`, `ask-form-390`).
2. **Relayed answer has a next step:** met in the form and the thread, with the full link (seen: `ruling-staff-390`, `relayed-thread-390`).
3. **"No answer came" was untrue:** met. Box and thread now say "Jason recorded no ruling on his own login" (seen: `closed` at both widths, `closed-thread-390`). FAQ 0080 matches.
4. **Closed: the order, and the state after he answers:** met (seen: `closed-390`, `closed-answered-390`, `reopened-thread-390`).

## Must change

**1. The waiting box disappears once someone asks the Project Manager or adds a task**
- **Source:** README, open point 2: "Once a task is added the box goes until that task is done". `mockup.php` draws `#st-wait` only for a waiting or closed ticket. Only the thread is drawn for this state (`asked-thread`), never the top of the page.
- **Who gets stuck:**
  - While the queue is paused, that task can sit Queued until the ticket's turn.
  - Until then, the `#st-wait` link we tell staff to send Jason points at nothing.
  - On the phone the thread is folded, so nothing at the top says the brief still needs his answer.
  - The staff button has gone too. This breaks R21 and R26.
- **Change:** keep the box, with the same id, whenever an unanswered brief or Tier V question is still open, and draw this state at both widths.
  - **Line 1:** "Task #{n} runs first, when this ticket's turn comes. The CEO's brief, task #{task} "{name}", still needs Jason's answer."
  - **Line 1, Tier V:** "Task #{n} runs first, when this ticket's turn comes. The question "{question}" still needs Jason's ruling."
  - **Staff:** "Only Jason can answer it, with Record ruling on his own login. He can do that now. If you need anything else, press Ask the Project Manager."
  - **Jason:** the question, then "You can answer now, with Record ruling. A reply to an email moves nothing."
  - **Buttons:** Ask the Project Manager for staff, Record ruling for Jason.
  - **Leave out** the greyed-Status line and the closing date: the ticket isn't Pending then, and the 7 days start again when it is.
- **For the builder to confirm:** that he can answer during this gap. I read that from C5 ("With one open brief the server fills it in"), but the plan doesn't say it outright. If he can't, the box must say when he can.
- With the box kept, the greyed Run and Withdraw words can always end "press Ask the Project Manager, above" while the brief is unanswered.

**2. After he answers, staff still see an open Withdraw on the brief's queued task**
- **Seen:** `answered-task-390`, which shows a live "Withdraw task" button. Pressing it would drop Jason's answer. README lists this as open point 1, and plan r6 (C5a) now refuses it, so the mockup and the plan disagree.
- **Draw it greyed, with:** "Jason has answered this brief, and this task carries his words. Until it has run, only the CEO, the Project Manager and Jason (the Founder) can withdraw it."
- **FAQ 0050:** replace "A brief from the CEO that waits for Jason (the Founder) can be withdrawn only by the CEO, the Project Manager and Jason; for anyone else it is greyed with that reason." with "A brief from the CEO to Jason (the Founder) can be withdrawn only by the CEO, the Project Manager and Jason, from when it starts to wait for him until its task has run with his answer; for anyone else it is greyed with that reason."

## Suggestions, not blocking
- **Success message:** "The Project Manager has it." is said while the task is only queued. Truer: "Added as task #{n}. The Project Manager gets it when this ticket's turn comes."
- **Ask form and Add a task form:** say that the 7 days start again afterwards, since the box has just shown a closing date.
- **Closed box for staff:** if the brief is no longer needed, nothing says they can stop there. Add: "If it is no longer needed, leave it closed."
- **Closed, Withdraw on the brief:** "Reopen it first" sends staff to reopen, only to find Withdraw greyed for them again. For staff on the brief, add: "Then ask the Project Manager."
- **Staff form:** the button "Record ruling" could be "Record his words", matching "Record their words" on Jason's form.

## New since round 1
- **Tier V pages, Reopen, and FAQ 0020 and 3050:** clear for staff. No must-change beyond the Tier V line in 1.
- **Two-brief chooser:** clear in `two-form-390`. It is Jason's form, so I checked only that it doesn't mislead staff.
- **Run in the phone menu of every stopped task:** left to the Project Manager, as the brief says.

# cognitive-load (21961)

**Cognitive-load review, #2445 mockup r2: PASS, move 21961.** No open must-changes. The tool printed "Move 21961 on main"; I didn't check that the site applied it.

**What I looked at**
- **At 390:** every shot except `closed-task`, `email-tier5`, `tier5` (staff) and the FAQ pages.
- **At 1280:** `waiting`, `ruling` and `two-form`.
- **Read only:** FAQ 0020, 0050, 0080 and 3050 as text, and plan r6's C5 to C9.

## My r1 must-changes (move 21924)

| r1 must-change | r2, seen in the shots |
|---|---|
| 1. The question in Jason's box and form | Met in `waiting-jason`, `ruling`, `two`, `two-form` and `closed-jason`; the Tier V question shows in `tier5-jason` and `tier5-form`. On the phone the box hides its copy while the form is open, so it isn't read twice. |
| 2. The staff box opened with a control they can't use | Met in `waiting`. It says who can answer, then offers one button staff can use. This replaces my "Nothing for you to do", and rightly so after the CTO's ruling. |
| 3. A date instead of "7 days" | Met in the box and in `email-390`: "closes on 1/1/27 8:05 AM MST at the earliest". |

"Whose words are these?" is now a small link, and Who, When, Where and Why are no longer asked for his own answer. Both do what I suggested in r1.

## New since r1
Nothing blocks in any of these:
- **Two briefs:** nothing is preselected, and each choice carries its own question.
- **Tier V, and closed after he answered:** each has one clear next step.
- **Reopen:** the thread shows the person's own reason, then what happens next.
- **FAQ:** the entries agree with the page.

## Suggestions, not blocking

1. **Order of the sentences in Jason's box and email.** "A reply to an email moves nothing. The brief's task then runs with your words…" reads as if "then" follows the email reply. Use: `Answer here, with Record ruling. The brief's task then runs with your words when this ticket's turn comes. A reply to an email moves nothing.` Make the same swap in the reminder.
2. **Ask the Project Manager looks like something staff should press.** It is the only filled button in the box, but usually staff need do nothing. Outline it.
3. **Asking also restarts the clock.** By C6 the 2 and 7 days count from the latest entry into Pending, and the form doesn't say so. After "The ticket then waits for Jason again, unless the brief was withdrawn." add **[7]** `The 7 days then start again.` The same applies to Add a task.
4. **Two-brief error.** In `two-form`, "Choose which brief you are answering." sits above the buttons, far from the choices and in plain text. Put it under "Which brief are you answering?" and move the focus there.
5. **The form note repeats the box.** In `ruling-390`, "The brief's task then runs with your words when this ticket's turn comes" shows twice on one screen. For a single brief on an open ticket, `Recorded on your own login, this is your answer.` is enough in the form.
6. **Turn line.** It still repeats the whole wait shown in the line from the same minute. For this kind: `Its turn is over (Pending: Requester reply (Jason)). Next: {no}. Once it resumes, it takes its place in the queue's order again.`

## For the builder
`answered-task-390` still shows a live **Withdraw task** after Jason has answered. Plan r6 C5a now limits it until that run finishes, so follow the plan, not the shot. Suggested reason beside the greyed button: `Jason has answered. Only the CEO, the Project Manager and Jason (the Founder) can withdraw this until it has run with his words.`


# ui-ux-reviewer (21965)

**r2 verdict: changes. Move 21965** (role ui-ux-reviewer). All five of my r1 must-changes are met; two new ones are open. I looked at every r2 shot at both widths, and read the README, `words.php`, `mockup.php` and plan r6 (C5 to C9). I didn't open moves 21931 or 21935; I judged by plan r6, which carries them.

## My r1 must-changes: all met, seen in the shots
| r1 | Now |
|---|---|
| 1 The question in Jason's box and form | `waiting-jason`, `ruling`, `two-form`, `tier5-form`. The 1280 form still opens far from the box, but it now carries the question. |
| 2 Why Status is greyed | In words in both boxes. The staff box's main button is one staff can use. |
| 3 Run and Withdraw on a Closed ticket | Greyed for staff and Jason, with the reason in the fold (`closed`, `closed-jason`, `closed-task-390`). |
| 4 Closed, then he answers | `closed-answered` and `closed-answered-jason`: Reopen is the one filled button in the box. |
| 5 Undo on his own ruling | Greyed for staff with the reason beside it. His panel says what Undo does. |

## Must change (2)

**1. Jason loses his box, and the way to answer, while his question is still open.**
- Read: `mk_ctx()` returns nothing unless the ticket is Pending or Closed. The box, the `#st-wait` anchor and the new form then all go.
- This happens after Ask the Project Manager, after Add a task, after he answers one of two briefs, and after a Tier V Reopen. No shot shows Jason's view in any of these.
- What he meets:
  - The reminder's "Answer on the ticket" link lands on nothing.
  - Record ruling, under the tasks or in ⋯, opens live's old form: no question, no brief named, and who, when and why asked again.
  - With two briefs, he can't answer the second in the same sitting. While the queue is paused, that waits for the ticket's next turn.
- Fix: keep the box, with the same id, on any open ticket that has a brief or Tier V question he hasn't answered. His form stays the new one. Status isn't greyed here, so leave out the Status and closing-date lines.
  - Line 1, Jason: `The CEO's brief, task #{task}, still needs your answer.` Tier V: `The question on this ticket still needs your ruling: "{question}"`
  - Then, for a brief: `The CEO asks: "{question}"`
  - Then: `You can answer now, with Record ruling. A reply to an email moves nothing.` Button: **Record ruling**, filled.
  - Staff: `The CEO's brief, task #{task}, still needs Jason's answer. The ticket works its other tasks first, then waits for him.` Tier V: `The question on this ticket still needs Jason's ruling. The ticket works its other tasks first, then waits for him.` Keep **Ask the Project Manager** here, outlined. That also settles most of README open point 2.
- Draw it as Jason at both widths, after one of two briefs is answered. The builder should confirm that a ruling recorded in this state counts for its brief; plan C5 reads that way but doesn't say it.

**2. After Jason answers, staff can still withdraw the brief's task.**
- Seen: `answered-task`, both widths, has a live Withdraw task. Plan r6 C5a says the limit holds until the run with his words has finished, because withdrawing would drop his answer. README open point 1 still lists this as undecided.
- Grey it. Title, and in words under the button: `Jason has answered this brief. Until its run with his words has finished, only the CEO, the Project Manager and Jason (the Founder) can withdraw it.`
- FAQ 0050, replace "A brief from the CEO that waits for Jason (the Founder) can be withdrawn only by the CEO, the Project Manager and Jason; for anyone else it is greyed with that reason." with: `A brief from the CEO to Jason (the Founder) can be withdrawn only by the CEO, the Project Manager and Jason, both while it waits for his answer and until its run with his words has finished; for anyone else it is greyed with that reason.`

## What is new since r1: works, apart from the two above
- **Ask the Project Manager:** it opens in the box, says what happens next, and hides its own button while open.
- **Two briefs:** nothing is preselected, and the refusal sits right above the button.
- **Tier V:** the pages use their own words throughout and never mention a brief's task.
- **Reopen:** the thread gives the person's reason, then says what the ruling does.
- **FAQ:** 0020 and 3050 match the plan. 0050 needs only the change above.

## Suggestions, not blocking
- **Closed, staff box:** drop Record ruling, as `closed-answered` already does. It sits beside "He records his ruling on his own login", and staff pressing it can't answer. It stays under the tasks. Plan C6 puts it beside Reopen, so this needs a word there.
- **"Which brief" refusal:** also put the cursor on the first choice. On a phone the choices are well above the button.
- **Verify now** is still live while the ticket waits (seen at 1280). The builder should check that pressing it can't write a false line or move the ticket.
- **Someone else's words, on Jason's login:** "When it was said" is empty, while the staff form fills in now. Either is fine, but make them the same.

I edited no files in the repo or the mockup. I made half-size copies of the shots in my scratchpad to view them, and recorded the one move.

# content-editor (21964)

**Verdict: pass. Recorded as move 21964 (content-editor, r2).** I have no open must-changes.

I filled `words.php` with one, two and three briefs, a Tier V question, inner quotes, and reasons ending in a full stop. I also read all five FAQ files.

## My r1 must-changes (move 21925)

| r1 | Now |
|---|---|
| 1 Tier V words | Met. Seen in `tier5`, `tier5-jason`, `tier5-form`, `tier5-closed`, `tier5-reopened`, `email-tier5`. "Your ruling closes the question" is better than my wording. |
| 2 Several briefs | Met by the new answer, one brief at a time. Seen in `two`, `two-form`. The three-brief leftovers are below. |
| 3 A date | Met. "closes on 1/1/27 8:05 AM MST at the earliest"; the email writes the date out. |
| 4 Staff offered a control they can't use | Met. The box now gives Ask the Project Manager. |
| 5 FAQ 0080 | Met. "When the only thing a ticket still waits for is Jason's answer…" |

The r1 punctuation faults (double full stops, quotes inside quotes, a lower-case start to the CEO's quote) are fixed too. The new parts read plainly.

## Suggestions, not blocking

**For the build: rare cases where the filled words come out wrong (read, not in a shot)**
1. **Closed, and he has answered both briefs.** `close7_answered` names only the first task, and `fw_reopened_ruling` says "the CEO's 2 briefs (tasks #452 and #460). Its task runs".
   - Box: "The ticket goes back to Diagnosing, and the briefs' tasks (#452 and #460) run with his words when the ticket's turn comes."
   - Thread: "Jason's rulings go to the CEO's 2 briefs (tasks #452 and #460). Their tasks run with his words when this ticket's turn comes."
2. **Three briefs.**
   - The form says "waits for your answer to the other": use "to the others".
   - The email says "task #460 and task #470, which has its own reminder": use "tasks #460 and #470, which each have their own reminder".
   - `fw_reminded` must be given one brief at a time; with two it prints "2 briefs … has waited".
3. **`fw_ruling` changes the marks in his exact words.** It turns double quotes into single ones, while FAQ 0050 promises "their exact words". Keep the stored words and the run's packet as typed, and change marks only for display, if at all.

**Mockup behind the plan**

4. `answered-task-390` still shows Withdraw task open to staff after he answers. Plan r6 (C5a) limits it until that run has finished. The greyed reason without its second sentence works there: "Only the CEO, the Project Manager and Jason (the Founder) can run or withdraw the CEO's brief to Jason." In FAQ 0050, "A brief from the CEO that waits for Jason (the Founder) can be withdrawn only by…" would become "A brief from the CEO to Jason (the Founder) can be withdrawn, until the run with his answer has finished, only by…".

**Clearer wording**

5. **Email and Jason's box:** "A reply to this email moves nothing. The brief's task then runs with your words…" can be read as the task running after a reply. Put the reply sentence last:
   - Email: "Answer on the ticket, with Record ruling. The brief's task then runs with your words when the ticket's turn comes. A reply to this email moves nothing."
   - Box: the same order, starting "Answer here, with Record ruling."
6. **Undo panel:** "(kept on the thread)" follows the wrong sentence. Use: "Why undo it? (kept on the thread) Your words no longer go to any run that hasn't started, and the ticket stays where it is."
7. **"has recorded no ruling on it on his own login since the CEO last asked"** is heavy. Use: "Since the CEO last asked, Jason has recorded no ruling on it on his own login."
8. **Tier V waiting line and Closed box** start the question in lower case ("may a business…"), while the form and email use a capital. Use `fw_quote` there too.
9. **FAQ 0020:** the button is in the box, not "beside 'Waiting on'". Use: "Ask the Project Manager is a button in the 'Waiting on' box".
10. **Closing date after a task is added:** I read plan C6 as restarting the 7 days when the ticket waits again. If so, FAQ 0080 could add: "If the ticket works a task and then waits again, the date moves."

## What I looked at
- **Shots at 1280:** `waiting`, `two`, `closed-answered`, `reopened-thread`, `asked-thread`, `tier5-reopened`, `email`.
- **Shots at 390:** `ruling`, `ruling-staff`, `two-form`, `ask-form`, `tier5`, `tier5-jason`, `tier5-form`, `tier5-closed`, `closed-jason`, `closed-answered-jason`, `closed-task`, `answered-task`, `undo-panel`, `email-tier5`, `faq-3050`.
- **Read as text only:** FAQ 0020, 0050, 0080 and 0120, and the refusal messages in `FW_REFUSED`.
- **Not opened:** the remaining shots, including `greyed`, `relayed-thread`, `answered-thread`, `closed-thread`, `ruling-other`, and the other width of those above.

# editorial-director (21963)

**#2445 mockup r2, editorial-director: CHANGES. Move 21963.**

Three must-changes are left, all wording. All six of my r1 must-changes (move 21927) are met.

I read the r2 README, `words.php`, four of the five FAQ files (0120 is unchanged since r1), plan r6, and moves 21931 and 21935. I looked at 25 shots: 21 at 1280 and 4 at 390 (waiting, two-form, closed-task, tier5-closed). I read the FAQ entries as text, not in the shots.

## My r1 points
| r1 point | Result |
|---|---|
| 1. Two briefs | Met, by the CTO's better answer: one brief at a time, nothing preselected (seen: two, two-form) |
| 2. Tier V words | Met for a question with no task (seen: tier5, -jason, -form, -closed, -reopened, email-tier5). The other Tier V case is must-change 3 |
| 3. "Ran", "finished", "no answer came" | Met (read; the close line seen in closed-thread) |
| 4. Closed, then he answers | Met (seen: closed-answered, closed-answered-jason) |
| 5. Words chosen by this ticket's turn | Met (read: the README's "Turn" rule and `$turn`) |
| 6. "Kept on the ticket only" | Met (seen: relayed-thread). C5's exception is gone too, so page, form, thread and FAQ 3050 agree |

No line I read says Jason approved something he didn't.

## Must change

**1. "Ask him to record it himself: {link}"** (seen: relayed-thread; the README says "Relayed, by anyone")
- **The CEO's own relay.** C5 says that if Jason answers the CEO directly, the CEO records his words, withdraws the brief and proceeds, and he is never asked twice (R20). This line would tell staff to ask him again.
  - For a line recorded by the CEO: "Kept on the ticket: it isn't Jason's approval on this ticket." Leave out both the "still waits" part and the ask.
- **Someone else's ruling.** If staff record the CTO's words, "him" points at Jason, who never said them.
  - For everyone else: "Kept on the ticket: it isn't Jason's approval, and the ticket still waits for his own ruling. If this is Jason's answer, ask him to record it himself: {link}"
- On a Closed ticket he has already answered, leave the ask out of the line and the staff form note.

**2. Undo of his own ruling at Tier V** (the panel is seen for a brief only, in undo-panel; the Tier V case is read)
- His ruling closes the question, and Undo "moves nothing" (C5). After Undo the question is still closed, with no ruling behind it. "Your words no longer go to any run that hasn't started, and the ticket stays where it is" doesn't tell him that.
- Panel at Tier V: "Why undo it? Your words no longer go to any run that hasn't started. The question stays closed, and the ticket stays where it is. (kept on the thread)"
- FAQ 0050, after "the ticket stays where it is": "A Tier V question his ruling closed stays closed."
- **For the CTO:** should Undo open the question again instead? If so, the words become "The question opens again, and the ticket waits for you." As the plan stands, a Tier V ticket can go on with no ruling from him.

**3. A Tier V question with its own unfinished "Answer the escalation" task** (read; the README's open point 3 says the words are still to write)
- C5a says no person withdraws or finishes that task. The drawn reason, "Only the CEO, the Project Manager and Jason (the Founder) can run or withdraw…", would be untrue there, and so would FAQ 0050 and 0080.
- Greyed Withdraw: "Nobody can withdraw this task: only Jason's ruling, on his own login, closes a Tier V question."
- Run, for staff: "Only the CEO, the Project Manager and Jason (the Founder) can run this task again."
- The server's answer to a direct request is the same as the Withdraw reason; `FW_REFUSED` has none for it.
- FAQ 0050 and 0080, after the sentence on who may withdraw: "At Tier V, nobody can withdraw the task that asks for his answer: only his ruling closes the question."

**I agree with the advocate's two points (move 21962).** The box shouldn't vanish once a task is added. In answered-task, Withdraw is still open to staff (seen), which plan r6 now refuses. For that second one I suggest: "Jason has answered this brief. Only the CEO, the Project Manager and Jason can withdraw it until its run with his words has finished."

## Suggestions, not blocking
- **"Status is greyed until he answers":** a withdrawal or an added task also ends it. Better: "Status is greyed while this ticket waits for Jason: nobody can mark it done."
- **"The Project Manager has it."** The task may only be queued. Better: "Added as a task for the Project Manager."
- **Closed box, bold line:** he may have ruled earlier, on another brief or before the CEO asked again. Better: "Jason recorded no ruling on his own login in that time."
- **More than two briefs:** the form note says "your answer to the other"; use "the others". `fw_reopened_ruling` says "briefs… Its task runs" when two were answered; use "Their tasks run".
- **Email and the closed, answered box:** both always say "when the ticket's turn comes". Apply the "Turn" rule there too, since the task runs at once when the queue isn't paused.
- **Tier V question in the waiting line** starts in lower case ("may a business…"), but with a capital in the form and email. Use the capital everywhere.
- **FAQ 0120:** the exception still names only an Escalated ticket, while ticket 5 is Evaluating. "Escalated or not" would cover both.

The new parts otherwise read true: Ask the Project Manager, the two-brief chooser, the Reopen lines, and FAQ 0020 and 3050.
