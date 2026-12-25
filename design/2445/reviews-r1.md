# advocate-staff-views

**Verdict: changes (four must-changes). Move 21923**, role `advocate-staff-views`; the tool says it is on main. I didn't check that the site applied it.

I edited no repo files. The status, thread and form words are clear on what a relayed answer is not. They don't tell staff what to do next.

## Must change

**1. The waiting box names nobody to turn to** (seen: `waiting-390`, `greyed-1280`, `greyed-status-390`)
- Now: "\"The action is done\" can't be used while the CEO's brief waits for Jason. The way on: Jason records his ruling on his own login, or task #452 is run again or withdrawn."
- Problem: it opens with a control staff can't see, because the whole Status control is greyed. It offers "run again" to someone whose Run is greyed. It never says who can help (R26).
- Replace with: **"Only Jason can answer this, with Record ruling on his own login. If the brief is no longer needed or must change, ask the Project Manager: the CEO, the Project Manager or Jason can run task #{task} again or withdraw it."**
- This wording assumes (a) is built. "The action is done" can stay in the greyed control's title and in `apply()`'s refusal.

**2. A relayed answer has no next step** (seen: `ruling-staff` and `relayed-thread`, both widths)
- Someone Jason has just phoned learns that the ticket "still waits for him", and nothing more. The plan says a relayed line moves nothing, and no words say Jason is told about it.
- Form note, replace with: **"Only Jason's own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: https://traversence.com/admin/dashboard/support/{id}#st-wait. What you record here is kept with your name on it: it isn't his approval, and the ticket still waits for him."**
- Thread line, replace the ending "Kept on the ticket only: it isn't Jason's approval, and the ticket still waits for his own ruling." with: **"Kept on the ticket only: it isn't Jason's approval. The ticket waits until he records his ruling on his own login: https://traversence.com/admin/dashboard/support/{id}#st-wait"**
- The full link is R21's rule, and staff can forward it.

**3. The close says something untrue after a relayed answer** (seen: `closed` at both widths, `closed-thread-390`; the combined case is read from the plan and `words.php`, no shot shows it)
- If staff passed on "Yes, go ahead" on day 1, the ticket still closes on day 7 saying "no answer came from Jason", above a thread line quoting his answer.
- Box: **"Closed after 7 days: Jason recorded no ruling on his own login for the CEO's brief, task #{task} \"…\". Nothing was approved."**
- Thread: **"Jason recorded no ruling on his own login for the CEO's brief (task #{task}) in 7 days. Nothing was approved. Reopen takes the ticket back to Diagnosing."**
- Closed form note for staff, replace with: **"This ticket closed with no ruling from Jason on his own login. If he told you his answer, ask him to record it himself: {the same link}. Then press Reopen. What you record here is kept with your name on it: it isn't his approval."**
- FAQ 0080, replace "If no answer comes in 7 days, the ticket closes with a note that says so" with: **"If he records no ruling in 7 days, the ticket closes with a note that says so"**.

**4. The closed ticket is a loop, then a dead end** (R23, R26)
- **The loop** (seen: `closed-390`, `closed-1280`): Reopen is the filled button, but pressed first it only starts the same wait again. The box doesn't give the order. Replace staff lines 2 and 3 with: **"To carry on, Jason records his ruling on his own login (he still can), then anyone on the team presses Reopen: the brief's task gets his words. Reopened without his ruling, the ticket goes back to Diagnosing and waits for him again. If the brief is no longer needed, ask the Project Manager."**
  - "Anyone on the team" follows the mockup, which gives staff an open Reopen. I didn't trace the server's permission, so the builder should confirm it.
- **The dead end** (read; no shot or words): once Jason records his ruling on the Closed ticket, nothing says the box changes. It would still say no answer came, and nobody is told to reopen, so his answer sits there. Draw this state:
  - Line 1: **"Jason answered after this ticket closed. Reopen it to carry on: the brief's task then runs with his words."**
  - Reopen is the filled button, for staff and for Jason.
  - The thread line for his ruling ends: **"The ticket is closed: Reopen sends his words to the brief's task."**

## Suggestions, not blocking
- Show the close as a date in the viewer's zone, e.g. "closes on 1/1/27", instead of "in 7 days". Staff can't tell from the box when the count began. Say it can be later if the reminder wasn't delivered.
- Adding a task also ends the wait (plan C3, and README's "Task added" ending). Staff can do this now: live refuses a new task only on a merged or Closed ticket. Someone adding a "please chase Jason" task would restart the ticket without knowing. Say beside Add task: "Adding a task ends the wait for Jason and puts the ticket back in the queue."
- Give staff a secondary Record ruling button in the waiting box, as the Closed box has. On the phone it is in the ⋯ menu.
- The phone cuts off the brief's name in the task list. The box gives it in full, so nobody is stuck.
- The form's success message is "Ruling recorded." For a relay, "Kept on the ticket. It still waits for Jason's own ruling." would be truer.

## The three additions
- **(a) Withdraw limited to the same three people: yes, in this release.** In `greyed-1280` and `greyed-run-390`, Withdraw is open to staff right beside a greyed Run, and nothing warns that it ends the wait. Enforce it in code, not only on the page. Grey it with: **"Only the CEO, the Project Manager and Jason (the Founder) can run or withdraw the CEO's brief to Jason. Ask the Project Manager."** Apply the same limit to Undo of that withdrawal. Marking the brief's task Done also ends the wait, so check who can do that too.
- **(b) Run in every No-go task's menu on the phone: yes.** Without it, phone users can't run any stopped task. For staff on this brief, it is also where they see the greyed Run and its reason.
- **(c) "Whose words are these?" on Jason's form: yes.** It only appears on his login and stops someone else's words counting as his answer. Staff keep the simpler form, which is right.

## README's open points that affect staff
- **Point 2** (Reopen with no answer): must-change 4 covers it.
- **Point 3** (Run on a Closed ticket): agree, grey it with "It is closed: reopen it first". For staff the permission reason should come first, or they will reopen the ticket and still be refused.

# cognitive-load

**Cognitive-load review, #2445 mockup r1: CHANGES. Recorded as move 21924** (the tool printed "Move 21924 on main"; I didn't check that the site applied it).

I viewed all the 390 shots except `email-tier5`, `faq-0080` and `faq-0120`. At 1280 I viewed `waiting`, `waiting-jason`, `greyed` and `ruling`. The rest I read in the README, `words.php`, both FAQ files, the plan and live code.

## Must change

**1. Jason's box and form never show the question he must answer.**
- Seen in `ruling-390` and `waiting-jason-1280`. The box gives only the task's title, "Decision Brief to Jason: approve the playbooks draft".
- The real question ("…as the Done-when asks? Read … Yes closes the ticket; or name what to change.") is only in the task's ▾ and the thread. On the phone the thread is folded and the task's name is cut to "approve t…". He has to find the question, remember it and come back. The email quotes it, but the page its link opens doesn't.
- Add as line 2 of his box, above the button, using `fw_quote()` as the email does: **`The CEO asks: "{the question}"`**
- With several briefs, one such line each. For a Tier V question, line 1 already quotes it.
- Add the same line to the Closed box on his login (`closed-jason-390`), because he can still answer there.
- At 1280 the shot shows the form with no box in view. Repeat the line at the top of the form, in place of the repeated note (suggestion B).

**2. The staff box starts with a control they can't use, then suggests a step most of them can't take.**
- Seen in `waiting-390`, `greyed-status-390` and `greyed-run-390`. The words are: `"The action is done" can't be used while the CEO's brief waits for Jason. The way on: Jason records his ruling on his own login, or task #452 is run again or withdrawn.`
- "The action is done" isn't visible anywhere on the page, because the whole Status control is greyed. "Run again" is refused to everyone but three people, and the reader learns that only by opening the task.
- For staff: **`Nothing for you to do: only Jason can answer, with Record ruling on his own login. The CEO or the Project Manager can also run or withdraw task #{task}.`**
- For the CEO and the Project Manager: **`Jason answers with Record ruling on his own login. You can also run or withdraw task #{task}.`**
- The greyed Status title can be shorter: **`It waits for Jason's answer: see "Waiting on"`**. Keep the "The action is done" wording for `apply()`'s refusal only.
- These words assume (a) is accepted. If it isn't, "withdraw" must be offered to all staff.

**3. "7 days" leaves the reader to work out the date.**
- Seen in `waiting-390`, `ruling-390` and `email-390`. The box doesn't say 7 days from when. The email says "7 days after it began to wait", but by then the brief has already waited 2 days or more.
- Box **[7]**: **`With no answer, this ticket closes on {date} at the earliest. Nothing is approved by that.`**
- Email **[7]**: **`With no answer, the ticket closes on {date} at the earliest. Nothing is approved by that, and you can reopen it.`**
- "At the earliest" stays true when an undelivered reminder holds the close. Show the date in the site's usual labelled zone (R27). The 7-day rule is unchanged, and the sentences can still be taken out on their own.

## Suggestions, not blocking

- **A. Shorter thread lines.** At 390 (`waiting-thread-390`) two lines from the same minute take 5 and 6 rows and repeat the same 20 or so words.
  - Drop "Decision Brief to Jason: " from the quoted task, as the email's subject already does: `his answer to the CEO's brief, task #452 "approve the playbooks draft"`. This one change in `fw_detail()` shortens the box, Details and both thread lines.
  - For this kind, end the turn line with the label only: `Its turn is over (Pending: Requester reply (Jason)). Next: {no}. Once it resumes, it takes its place in the queue's order again.`
- **B. The form's note repeats the box.** In `ruling-390` the sentence "The brief's task runs again with your words, and the ticket goes back into the queue" appears twice, one above the other. When open, the form's note could be just `Recorded on your own login, this is your answer.`
- **C. Fields Jason needn't see for his own answer.** "When it was said" (now) and "Why it is recorded here" (already filled in) can be hidden and sent as they are. He would then see the question, one box and one button.
- **D. Say when it runs.** While the queue is paused his answer waits its turn (README point 7), but the box and form say "runs again". Use `The brief's task runs with your words when this ticket's turn comes.` when paused.
- **E. Answered line.** "…when this ticket's turn comes. The ticket takes its place in the queue's order again." says one thing twice. Drop the second sentence for this event.
- **F. Closed box.** Seen in `closed-390`: line 1 is four bold rows. Bold only `Closed after 7 days with no answer from Jason. Nothing was approved.` and put the brief's name on the next line in normal weight.
- **G. Close line.** "Status Pending → Closed: Closed: no reply: No answer came…" says closed twice and no answer twice. The opening is live's form, so a reason starting `Jason didn't answer the CEO's brief (task #{task}) in 7 days.` reads better.
- **H. "Run is greyed: only the CEO, …"** The button already shows it is greyed. `Only the CEO, the Project Manager or Jason can run this.` is enough.

## The three additions

- **(a) Withdraw limited to the same three people: yes, in this release.** In `greyed-run-390`, Run is greyed beside a live Withdraw task, which also ends Jason's wait. One rule for both is easier to remember, and must-change 2 depends on it. Suggested reason under both: `Only the CEO, the Project Manager or Jason can run or withdraw this brief.` The plan limits only Run, so C5 needs a line for it.
- **(b) Run in every No-go task's menu on the phone: only the brief's Run belongs here.** The new box tells the CEO and the Project Manager to run the brief, so they need it at 390. Run on every other No-go task is a real gap, but it is separate from this wait and needs its own ticket.
- **(c) "Whose words are these?": keep the ability, not the question.** Plan C5 needs his login to be able to record someone else's words. But "Mine" is almost always right and is already chosen, so he shouldn't have to read a choice before answering. Open the form as his answer, with a small link under it, **`Record someone else's words instead`**, that switches to the `ruling-other` form; that form's link back reads **`This is my own answer`**. Not blocking, because the default is already right.


# ui-ux-reviewer

**Verdict: changes. Move 21926** (role ui-ux-reviewer). I looked at all 36 shots, both widths. `waiting-jason` has no 390 shot; `ruling-390` shows the same box on the phone.

"Seen" means in a shot. "Read" means in `mockup.php`, `words.php`, the README or live code.

## Must change (5)

**1. Jason is asked to answer a question he can't see.**
- Seen: in `waiting-jason-1280` and `ruling-390` his box names the brief but not the question. In `ruling-1280` the form has no question and sits far from the box.
- Seen: the question appears only in the brief's folded task and in the thread. Read: the phone closes the thread on load.
- Fix, box, after line 1: `The CEO asked: "{question}"`, cleaned with `fw_quote()` as the email does. Tier V already quotes its question in line 1.
- Fix, 1280: either open the form directly under the box when it is pressed from there, or repeat that line at the top of the form.

**2. The greyed Status reason is unclear for staff and missing for Jason (R14, R23).**
- Seen, staff: `"The action is done" can't be used while…`. That choice sits inside the greyed control, so nobody can see what the words refer to.
- Seen, staff: "or task #452 is run again or withdrawn" offers two actions without saying who may do them. Run is greyed for this reader.
- Seen, Jason: Status is greyed in `waiting-jason-1280`, and his box gives no reason. Read: Change status on his phone is greyed too, with the reason only in a title.
- Staff line: `Status is greyed while the CEO's brief waits for Jason. The ticket moves when Jason records his ruling on his own login, or when the CEO, the Project Manager or Jason runs task #{task} again or withdraws it.`
- Jason's line: `Your answer goes in Record ruling. The brief's task runs again with your words, and the ticket goes back into the queue. Status is greyed until then.`
- Use the same words in the control's title. If (a) is refused, the staff line must say anyone on staff can withdraw it.

**3. On a Closed ticket, Run is still live for Jason.**
- Seen: `closed-jason-1280`. Read: live's `rerun()` doesn't check for Closed (README open point 3). Withdraw task is drawn there too, because the fold only checks the task's own status.
- Grey both on any Closed ticket, for everyone. Title, live's own words: `It is closed: reopen it first`.
- In the fold, replacing the "only the CEO…" line: `Run and Withdraw task are greyed: the ticket is closed. Reopen it first.`

**4. There is no state for a Closed ticket after Jason records his ruling.**
- Read: `mk_box()` checks only Closed plus an open brief. After he answers, the box would still say "no answer came from Jason" and "You can still answer". His words then reach nobody until someone reopens, and nothing says that is the next step (R23).
- Add this state and a shot at both widths:
  - Line 1: `Closed after 7 days with no answer. Jason has answered since, on {time}.` For Jason: `…You have answered since, on {time}.`
  - Line 2: `His words reach the brief's task once the ticket is reopened.` For Jason: `Your words…`
  - Buttons: **Reopen** filled, Record ruling outlined.

**5. Undo on Jason's own ruling.**
- Read: live's Undo is limited only for a tier change. Any staff member could undo Jason's ruling and take his words out of the packet.
- Read: the effect is said only in the button's title, which a phone doesn't show. The panel asks just "Why undo it?".
- Limit Undo on an "own login" ruling to Jason. For others, grey it and say `Only Jason can undo his own ruling`, in words beside the button as well as in the title.
- Panel, for a ruling: `Why undo it? The words no longer go to the task, and the ticket stays where it is. (kept on the thread)`

## The three additions
- **(a) Withdraw limited to the same three people: yes, in this release.** Withdrawing ends the wait just as Run does. `greyed-1280` and `greyed-run-390` still show it live beside a greyed Run, so redraw them. One line for both: `Run and Withdraw task are greyed: only the CEO, the Project Manager and Jason (the Founder) can run or withdraw the CEO's brief to Jason.` FAQ 0080: `Only the CEO, the Project Manager and Jason can run the CEO's brief again or withdraw it.`
- **(b) Run in every No-go task's menu on the phone: yes.** The box names Run as a way on, and live hides it at 390 (R26). It is the same button with the same rule, so limiting it to the brief would make two kinds of No-go task. Record it on the ticket as added scope and test it on an ordinary No-go task.
- **(c) "Whose words are these?": yes.** It defaults to "Mine", the note and fields change to match (seen), and it can only reduce what his login does. Without it, someone else's words typed on his login would count as his answer.

## Suggestions, not blocking
- **Closing date:** give the date beside "7 days", e.g. `With no answer by {date}, this ticket closes with a note.` Someone reading on day 5 can't tell what is left. A held reminder can move it, so compute it.
- **Jason's form:** hide "When it was said" and "Why" under "Mine", since the system knows both (R23). Put the cursor in the answer box; live's `pane()` focuses the first field, which is now the "Whose words" choice.
- **Closed, Jason's view:** "the ticket waits for Jason again" becomes `the ticket waits for you again`.
- **Closed at 390:** Change status and the box's main button are both filled (seen). Outline Change status when the box has a main action.
- **Reminder link:** it ends in `#st-wait`, but the Closed box's id is `st-closed7`. Keep one id so a late click still lands on the box.
- **Closed box:** show it only when the 7-day close of this wait closed the ticket. As drawn, a ticket closed as a duplicate with this brief open would show it too.
- **Verify now** is live while the ticket waits (seen at 1280). The plan doesn't say what a result does then; the builder should check it can't produce a false line.
- **The CEO's question** names a file with no link (seen). R21 asks for a full URL. That is the CEO's text, not this release's.

## What works
- The full status shows at both widths. The chip wraps cleanly, and Status and Priority stay on one line at 1280.
- The box sits above the request, where live puts "Waiting on". While the ticket waits, Jason's box has one filled button.
- Panels, buttons and thread rows match the live ticket page, and Reopen uses the site's own panel (read in the shot script; no shot shows it).
- No shot shows sideways overflow.

I edited no files. The only thing I changed is move 21926.

# content-editor

**Verdict: changes. Recorded as move 21925 (content-editor, r1).** There are five must-changes, all to words. With one brief, the text is plain and grammatical. The problems show up with a Tier V question, with two briefs, and on the 7-day date.

`words.php` prints nothing when run by itself. I filled its functions from a driver kept in my scratchpad, using one, two and three briefs, a Tier V question, quotes inside quotes, and reasons ending in a full stop. No project file was edited.

## Must change

**1. Tier V question: most lines still talk about a brief that isn't there (read in the code; no shot shows this page).**
- `fw_detail`, `fw_over` ("ruling_q" only) and `fw_mail` have Tier V words. `fw_way`, `fw_done_why`, `fw_form_note`, `fw_form_why`, `close7_reason`, `close7_note` and `fw_reminded` don't.
- With no brief, the mockup's box would say "task #0", and its Closed note wouldn't show at all.

Add these variants:

| Line | Tier V words |
|---|---|
| Box, for staff | "The action is done" can't be used while the question waits for Jason. This ticket moves on when he records his ruling on his own login. |
| Box, for Jason | Your answer goes in Record ruling. It closes the question, and the ticket goes back into the queue. |
| Form, his own | Recorded on your own login, this is your answer. It closes the question, and the ticket goes back into the queue. |
| Form, his own, Closed | Recorded on your own login, this is your answer. The ticket is closed, so your words are used once it is reopened. |
| Form, anyone else, Closed | End with: "Only a ruling on his own login answers the question." |
| Why, filled in | It answers the question escalated to Jason |
| Thread, close | No answer came from Jason to the question in 7 days. Nothing was approved. Reopen takes the ticket back to Diagnosing. |
| Closed box, line 1 | Closed after 7 days: no answer came from Jason to the question: "{question}". Nothing was approved. |
| Closed box, line 2 | Reopen takes the ticket back to Diagnosing. If the question still has no answer, the ticket waits for Jason again. |
| Closed box, line 3, staff | Jason can still answer: a ruling he records on his own login is kept, and is used once the ticket is reopened. |
| Closed box, line 3, Jason | You can still answer. Record ruling keeps your words, and they are used once the ticket is reopened. |
| Thread, reminder | Reminder sent to Jason: the question has waited {n} days for his ruling. |

The builder should confirm two things: that a Closed Tier V ticket really uses his words after Reopen (the plan says so only for a brief's task), and that adding a task also ends this wait.

**2. Two or more briefs: only the "Waiting on" line is plural (read).** Plan C5 runs *each* open brief's task again with his words, so the singular lines are untrue. The form also doesn't tell him that one answer goes to both.

| Line | With several briefs |
|---|---|
| Box, for Jason | Your answer goes in Record ruling. It goes to all {n} briefs, so say which brief each part answers. Their tasks run again with your words, and the ticket goes back into the queue. |
| Form, his own | Recorded on your own login, this is your answer to all {n} briefs. Say which brief each part answers. Their tasks run again with your words, and the ticket goes back into the queue. |
| Why, filled in | It answers the CEO's briefs, tasks #452 and #460 |
| Thread, wait over | Jason answered the CEO's briefs (tasks #452 and #460) on his own login. The tasks run again with his words when this ticket's turn comes. |
| Close and Closed box | …to the CEO's briefs, tasks #452 "…" and #460 "…" |
| Email | "This is the only reminder." becomes "This is the only reminder for this brief." (There is one reminder per brief, plan C6.) |

**3. "With no answer in 7 days, this ticket closes with a note." (seen in `waiting` and `ruling`).** The line reads the same on day 6 as on day 1, so it looks like 7 days from today.
- **Box:** "With no answer by {date}, this ticket closes with a note. Nothing is approved by that."
- **Email:** "With no answer by {date}, the ticket closes with a note. Nothing is approved by that, and you can reopen it." The current "7 days after it began to wait" could already be past if the reminder goes out late.
- `{date}` must be the date the clock will really use, including when it holds the close for an undelivered reminder.

**4. Staff box: "The way on: … or task #452 is run again or withdrawn." (seen in `waiting-390`, `greyed-1280`).** It offers Run to a reader whose Run is greyed.
- **If (a) is taken:** "'The action is done' can't be used while the CEO's brief waits for Jason. This ticket moves on when Jason records his ruling on his own login, or when the CEO, the Project Manager or Jason runs task #452 again or withdraws it."
- **If (a) is not taken:** end with "…or Jason runs task #452 again, or when anyone on the team withdraws it."

**5. FAQ 0080: "A ticket can wait for Jason himself. Its status is then 'Pending · Requester reply (Jason)'" (seen).** This is untrue while other tasks on the ticket are unfinished. FAQ 0120 has it right.
- **Replacement:** "When the only thing a ticket still waits for is Jason's answer, its status is 'Pending · Requester reply (Jason)', and the 'Waiting on' line names the brief or the question; the ticket's tier doesn't change."
- **If (a) is taken:** also "Only the CEO, the Project Manager and Jason can run the CEO's brief again or withdraw it."

## Suggestions, not blocking

**Punctuation where one text goes inside another (from filled lines)**
- A typed reason ending in a full stop gives "(why: ….). Kept on". A failure reason gives "refused it.. It is tried again". Trim the final stop from `{why}` in both places.
- Quotes inside quotes come out as `"Do we keep the "Free" plan after launch?"`. Turn inner double quotes into single ones, or use curly outer quotes. This affects the waiting line, thread and emails.
- "(cite: …) (why: …)" side by side is clear enough.

**Emails (both read in full, and seen)**
- The quote starts in lower case once the CEO's opening is cut: `The CEO asked: "approve the playbooks draft…`. Capitalise its first letter, in the Tier V email too.
- "only a ruling from your own login does" would read better as "only a ruling recorded on your own login does".

**Thread**
- When Jason himself finishes or withdraws the brief, the line repeats his name: "Jason withdrew the CEO's brief (task #452). Jason recorded no ruling on it". Use "He", as the Run line already does.
- "The task runs again with his words now." could be "The task now runs again with his words."
- After his answer, "when this ticket's turn comes" and "takes its place in the queue's order again" say nearly the same thing. Drop the second.
- "Closed: Closed: no reply: No answer came" stutters. The prefix is live's; only the repeat of "no reply" is new.
- "Next: {no}. Once it resumes, it takes its place…" can be read as the next ticket. "Once this ticket resumes" is clearer. This is live's shared line (`SupportRun.php:151`), so it may belong to another ticket.

**Page and form**
- On his own login, the Closed box says "the ticket waits for Jason again" and then "You can still answer". Use "waits for you again" there.
- "When it was said (your time)" is odd above his own answer. "When you decided (your time)" fits.
- His box and form name the brief but don't show the question. It is only in the task's fold further down. Adding the CEO's question to his box would save him the scroll.

**FAQ**
- 0080: its list of what a Pending ticket waits on leaves out Jason. Add "Jason's answer".
- 0080: after "Reopen brings it back", add "to Diagnosing; with still no answer, it waits for Jason again".
- 0120 is clear as written.

## The three additions
- **(a) Limit Withdraw to the same three people: yes, in this release.** Withdrawing also ends the wait, so limiting only Run leaves the gap open. Reason line: "Only the CEO, the Project Manager and Jason (the Founder) can run the CEO's brief to Jason again or withdraw it." Phone: "Run and Withdraw task are greyed: only the CEO, …". The plan doesn't have this limit, so it needs adding there.
- **(b) Run in every No-go task's menu on the phone: yes.** Without it the phone has no Run, and the greyed reason would explain a button that isn't there. I took "live hides Run at 390" from the README and didn't check it. It reaches tasks beyond this wait, so the release record should say so.
- **(c) "Whose words are these?": yes.** The question and both choices are plain, and the note changes with the choice (seen in `ruling-390` and `ruling-other-390`). It keeps someone else's words from counting as his answer.

## What I looked at
- **Shots at 390:** `waiting`, `ruling`, `ruling-other`, `ruling-staff`, `greyed-run`, `closed`, `closed-jason`, `email`, `faq-0080`.
- **Shots at 1280:** `waiting-jason`, `greyed`, `relayed-thread`, `answered-thread`, `closed-thread`, `email-tier5`, `faq-0120`.
- **Not opened:** the other shots, including `greyed-status`, `answered-task` and each of these at its other width.
- **No shot exists** for two briefs or for the Tier V ticket page. r2 should add one of each.

# editorial-director

**#2445 mockup r1, editorial-director: CHANGES. Move 21927.**

There are six must-changes, each a line that is untrue in a state the plan allows. I read the README, `words.php`, plan r3 and the live code at mirror 241eda1. I looked at 16 shots: waiting-390, waiting-thread-1280, greyed-1280, greyed-run-390, ruling-1280, ruling-other-390, ruling-staff-390, relayed-thread-1280, answered-thread-1280, answered-task-1280, closed-390, closed-jason-390, closed-thread-1280, email-1280, email-tier5-390 and faq-0080-1280. The live site was not read. No shot shows two briefs or a Tier V page, so points 1 and 2 come from reading.

The 7-day close is treated as settled; the PM withdrew the change to it in move 21913.

## Must change

**1. Two briefs: one yes would be taken as his answer to both** (read: plan C5, "Each open brief's task runs again with his words")
- Only the "Waiting on" line is plural. The box, form note, Why, thread and close note all name one brief.
- A yes he means for one brief therefore reaches both, and reads as an approval he didn't give.
- Box and form note, for Jason: "Your answer goes to both of the CEO's briefs, task #{a} and task #{b}. Say which answer is for which. Both tasks run again with your words, and the ticket goes back into the queue."
- Why: "It answers the CEO's briefs, tasks #{a} and #{b}".
- Return line: "Jason answered the CEO's 2 briefs (tasks #{a} and #{b}) on his own login. Both tasks run again with his words…"
- Close note and close line: "…to the CEO's 2 briefs, tasks #{a} and #{b}…"
- Reminder, when another brief waits on the same ticket: "Another brief on this ticket also waits for you, task #{b}. Your ruling goes to both: say which answer is for which." Also "This is the only reminder for this brief." The plan sends one per brief, so he gets two emails that each say "the only reminder".
- Staff line: withdrawing one of two briefs does not end the wait. See the words in 2.

**2. Tier V: "The brief's task runs again with your words" is untrue** (read: C5)
- At Tier V his ruling closes the escalation, and an unfinished answer task is set Done with his words.
- In case (b) there is no brief task at all. `mockup.php` line 23 would then print "task #0".
- The box, form notes, Why, close note, close line and reminder thread line need Tier V words. The return line and email have them only for case (b), so case (a) at Tier V must use them too.
- Box and form, for Jason: "Recorded on your own login, your ruling closes the question, and the ticket goes back into the queue."
- Why: "It answers the question on this ticket".
- Staff box, Tier V with no task: "Only Jason can answer this, with Record ruling on his own login."
- Staff box, one brief: "Only Jason can answer this, with Record ruling on his own login. The CEO, the Project Manager or Jason can also run task #{task} again or withdraw it." For two briefs: "…or withdraw them."
- Reminder line: "Reminder sent to Jason: the question on this ticket has waited {n} days for his ruling."
- Close line: "Jason recorded no ruling on the question on his own login in 7 days. Nothing was approved. Reopen takes the ticket back to Diagnosing."
- Closed box, case (b): leave out "If the brief still has no answer, the ticket waits for Jason again" and "they reach the brief's task". Say "Record ruling keeps your words on the ticket."
- **Plan gap for the builder and CTO:** in case (b), reopening leads to Diagnosing. C2 needs a brief task to pend from a phase, so the ticket would not wait for him again, and a late ruling has no task to reach. The plan doesn't say what happens then.

**3. The return lines claim things that didn't happen, or sound like approval**
- **"{who} ran the CEO's brief again."** While another ticket has the turn, Run only queues the task. Replace with: "{who} pressed Run on the CEO's brief (task #{task}). It runs when this ticket's turn comes." If it can start at once: "It runs now." Then: "Jason has recorded no ruling on it since the CEO last asked."
- **"{who} finished the CEO's brief."** This reads as approved, and only the Withdrawn line says nothing was. Replace with: "{who} marked the CEO's brief (task #{task}) Done. Jason has recorded no ruling on it since the CEO last asked, and nothing was approved in his name."
- **"Jason has recorded no ruling on it"** (Run, Done, Withdrawn) is untrue if he ruled, the task ran and the CEO asked again. Add "since the CEO last asked" to all three.
- **"No answer came from Jason"** (close line, box, form) is untrue when staff passed his words on. Replace with: "Jason recorded no ruling on his own login in 7 days." The advocate raised this too, in move 21923.

**4. Closed, and then he records his ruling: no words exist for this state**
- The box (seen in closed-390 and closed-jason-390) would still say "no answer came from Jason" and "You can still answer".
- Replace with: "Closed after 7 days without a ruling. Jason has since recorded his ruling on his own login, {time}. Reopen the ticket, and the brief's task runs again with his words."
- Reopen becomes the filled button.
- Add to his thread line: "The ticket is closed: his words reach the brief's task once it is reopened."

**5. The ending of his answer's line depends on the wrong thing**
- `fw_over` checks whether the queue is paused. If no other ticket could take the turn, this ticket still has it. Its task then runs at once, and "when this ticket's turn comes" and "takes its place in the queue's order again" are both untrue.
- Choose the words from `SupportRun::paused($ticketId, $pdo)`. An empty result means "now", with no sentence about the order.

**6. "Kept on the ticket only: it isn't Jason's approval"** (seen: relayed-thread-1280)
- The words also go into the next run's packet, marked as relayed (C5; live's `packet()` already carries rulings).
- Replace with: "Kept on the ticket: it isn't Jason's approval, and the ticket still waits for his own ruling."
- **Conflict to settle:** C5 lets the CEO's run count a relayed line when a session passed on his exact words. That contradicts this line, the staff form and FAQ 0080, and your brief says only his own login answers. If the exception stays, all three need it. If not, take it out of C5.

## Does it suggest Jason approved something?
The relayed, "Someone else's", withdrawn and closed lines are careful and don't. The risks are points 1 and 3.

## Do the page, thread, email and FAQs agree?
Mostly. The status words, "on his own login", "nothing was approved" and the 2 and 7 days match. The exceptions are above and in the FAQ suggestions below.

## Suggestions, not blocking
- **FAQ 0080:**
  - Add to the Pending list: "(the requester's reply, Jason's answer, another ticket, an outside service or a date)".
  - "one reminder" → "one reminder for each brief".
  - Add: "The wait also ends if the brief is run again, finished or withdrawn, or a task is added; none of these is his approval."
  - Last line: "Jason can still record his ruling; it reaches the brief once the ticket is reopened."
- **FAQ 0120:** the exception covers only Escalated, but ticket 5 is Evaluating. Say: "A ticket whose only open item is Jason's answer to a Decision Brief, Escalated or not, goes Pending, and its turn ends."
- **Email, 7 days:** a late reminder can arrive after day 7, so "closes with a note 7 days after it began to wait" would name a past date. If a date is used, as cognitive-load asks, recalculate it when the email is sent.
- **"Nothing is approved until you answer"** can read as if any answer approves. Better: "Nothing is approved without your own answer." The same goes for the thread's "until Jason answers".
- **Undo on a ruling:** "the words no longer go to the task" is untrue once the task has run. Say: "the words no longer go to any run that hasn't started".
- **Undo on Jason's own ruling:** live lets any staff press it. I agree with ui-ux-reviewer (move 21926) that it should be his alone. That is a rule change, so it needs the plan.
- **"Waiting on" line:** live cuts the detail at 200 characters, so two briefs can lose the second number. Put the task numbers before the titles.

## The three extras
- **(a) Withdraw limited to the same three people: yes, in this release.** Otherwise any staff member can take a question away from Jason. Code must refuse it, and the plan must say so. greyed-1280 and greyed-run-390 still show Withdraw live for staff. Reason: "Only the CEO, the Project Manager and Jason (the Founder) can run or withdraw the CEO's brief to Jason."
- **(b) Run on every No-go task on the phone: yes.** FAQ 0040 already says the owner answers with Run, which is untrue on a phone today.
- **(c) "Whose words are these?": yes.** C5 needs a way to tell his words from someone else's. Suggestion: make the button say "Record my answer" when "Mine" is chosen, so another person's words aren't saved as his by default.
