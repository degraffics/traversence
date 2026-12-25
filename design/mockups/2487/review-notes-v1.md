# #2487: the roles' notes on mockup v1, 2026-12-25

**On hold (Jason, 2026-12-25, about 12:15 UTC, relayed by the session manager).** No redraw has started, and nothing here is a recorded review.
These are working notes, gathered so the mockup is redrawn once. The formal reviews come after the redraw.

Mockup v1 is recorded (move 22260). The ADR manager asked for changes (move 22267, `adr-review.md`). Seven sets of notes are below, and none is a pass.
The privacy notes went to the session manager by message. Release & QA's faults in `design_review_2487.py` and `check.mjs` are as reported:
nothing is fixed yet, so a pass from either isn't proof until they are.

## What several roles found

| Finding | Raised by |
|---|---|
| "Late" has two meanings: a ticket past its due date, and a stopped step | Staff Views, Editorial, Editor, UI/UX, Cognitive load |
| At 1280 only 6 rows fit the list's first screen (live: 14 or 15) | UI/UX, Staff Views, Editorial |
| On a phone, Decide doesn't show both choices at once | Founder's view, Cognitive load |
| Decide doesn't name what isn't finished | Founder's view, Cognitive load |
| "6 days late" sits beside a question asked today | Founder's view, Cognitive load, Editorial |
| "Needs me" for staff isn't drawn | UI/UX, Staff Views |
| Short ticket numbers repeat on the phone | Editor, Editorial |

## To settle before the redraw

- **The name for a stopped step.** "Late step: …" and "Its step is late: …" keep move 22223's word. "Stuck: …" and "Stalled: …" would change it.
- **"Waiting on" under Assigned at 1280.** Two roles would remove the repeat. Move 22217 keeps it.
- **The days late on Jason's card.** Take it off, or say "This ticket is 6 days late. You were asked today."
- **The list's first view for staff.** Needs me when something waits, else All open.
- **What approving the playbooks changes** (`t5-review`). The CEO's words are needed.
- **Titles for 20261218-00009 and 20261218-00011.** The Project Manager confirms the meaning.

# The notes, as each role wrote them

## ui-ux-reviewer

**UI/UX review of the #2487 mockup, v1: changes needed (4 must, 5 should).** I drove it at 1280x900 and 390x844 and compared it with Jason's wireframes. I didn't open every state.

**Now works:**
- Who acts, and how late, is plain on both pages.
- Titles can be told apart and open the ticket.
- All eight wireframe columns fit at 1280.
- Tab reaches the list.
- Jason's Review, Decide, Done runs through at both widths.
- The phone's bar covers nothing.
- The ticket keeps the wireframe's layout.

**Must**
1. **All ticket states, both widths: the priority badge is gone.** The wireframe reads "Critical III"; 0184 §1 sets priority plus tier. On the phone, tier now sits in the closed Details fold; live shows the badge at the top. Fix: put the list's badge beside the ticket number at 390 and beside the title at 1280, labelled "Critical IV".
2. **`list-staff`, 1280: only 6 whole rows fit on the first screen; live shows about 14.** Rows are 76 to 96px because the number takes three lines and Assigned four. Fix: number on two lines at most; "Project Manager" and "Waiting on Jason" on one line each; rows 68px at most, so about 9 show.
3. **`t6-changed`, both widths: Back drops the unsaved change without a word.** The README sets no rule for it. Fix: draw the site's own notice (R24, `TvAsk.gate`): "Priority isn't saved. Save it before you leave?" with "Save and leave", "Leave without saving" and "Stay".
4. **"Needs me" for staff, both widths: not drawn.** It is staff's first task, but pressing it leaves 25 rows under "All open". Fix: add `list-needs-me` with its 11 rows and a none-waiting state: "Nothing needs you now. See what is late." Put the rule for what counts in the README.

**Should**
5. **List, 1280: the headings scroll away.** They hold the column filters and sorts, and the page is 2,444px long. Fix: keep the heading row in view under the admin header.
6. **`list-filters`, 1280: Status offers "Sort A to Z", which means nothing for stages.** Fix: "First stage first" and "Last stage first", in 0184 §2's order.
7. **`t6-running`, `t4-late`: untested "Finished when" items look like radio buttons**, the same shape as Jason's real choices. Fix: a plain dash and "Not tested yet" until the tick.
8. **`t5-approved`, `t5-changes-sent`, `t5-fail*`: no state I checked has a live status region, and after sending, focus lands on the ticket's title.** A screen reader isn't told the result. Fix: focus the result heading ("You approved the playbooks"); mark failures `role="alert"`.
9. **`t4-late` and its list rows: "Late" has two meanings.** "Late: no question is open" sits beside "6 days late", and a row due today can say it while missing from the Late view. *Suggest a change to move 22223:* "Stuck: no question is open. Project Manager restarts it."

**Made worse than live:** items 1 and 2.

I wouldn't pass it until 1 to 4 are redrawn; with those done, I would. Nothing was recorded on the ticket, and no repo files were changed.

## cognitive-load

**Cognitive load: #2487 mockup v1. Not passed yet: 4 musts.**
I clicked list → Review and answer → decide → send → done at both widths. Offsets are measured at 1280x900 and 390x844.

**Works now:** "1 ticket waits for your answer" comes first; one line says where each ticket stands; answers are given in place; the phone bar holds one main action; "Nothing else waits for you."

**Must**
1. **`t5-decide`, `t5-yes`, 390.** The choices don't fit the first screen: "Approve" starts at 731px, partly under the bar; "Change something" is at 838px. Jason can approve without seeing the alternative or "This can't be undone here yet" (1,014px and 1,142px). In step 2, drop the "Waiting for you…" heading, facts line and "Why it's yours", keeping "Decision: nothing changes on the site yet" and the question. Put the undo line directly under the choices.
2. **`t5-review`, both.** Nine playbook rows push what matters down: at 1280 "What isn't finished" is at 1,131px and "Next: decide" at 1,344px. Order it: What you'd be approving, What isn't finished, What has been checked, then one closed fold, "Read the nine playbooks (79 steps)".
3. **`t5-decide`, both.** Someone who goes straight to the answer never sees the gaps; the recommendation says only "what is missing is listed". Add under it: "Not finished: 48 tools still to build, and one example left in the Issue playbook."
4. **`t5-review`, `t5-decide`, both.** "6 days late" sits beside a question asked today, so it reads as if Jason is six days late. Remove it from his card; Details keeps it.

**Should**
5. **`list-jason`, both.** His card is followed by all 129 tickets. Open on Needs me when something waits, All open otherwise. That view isn't drawn (pressing it does nothing in the mockup): draw it.
6. **`list-jason`, 390.** The first ticket starts about 505px down. Move "One ticket runs at a time…" into the Running now view.
7. **List, 1280.** "Waiting on you / the Builder" under Assigned repeats the line under the title. Remove it there. (Suggest a change to move 22217, which set it.)
8. **List, both.** "Late: no question is open. Project Manager restarts it." repeats on most rows I read, so it stops being read. Shorten to "Stalled: Project Manager restarts it". This also ends "Late" meaning two things on rows due today. (Suggest a change to move 22223.)
9. **`t5-*` as Jason, 1280.** Run checks, Escalate, Status, Priority and the lower action row compete with his answer. While it waits for him, put them behind one "Actions" button, as on the phone.
10. **`t6-running`, 1280.** "6 days late" shows twice on one screen. Keep it in the top line; leave the plain date in Details.

**Could still go**
- "The question itself never expires" (move 22199 needs the behaviour, not the sentence).
- The "3 Done" mark: it is a result, not a step.
- "Linked tickets: none" with its explanation: keep only "Find a ticket to link".

With 1 to 4 fixed, I would pass it.

## editorial-director

**Not a pass yet: 5 musts, 5 shoulds.** The story now reads in the right order: title, where it stands, what's next. Voice is plain. Keep the line, titles, Review/Decide/Done and folded tasks.

**Must**

1. **"What was asked", tickets 4, 5 and 7, both widths.** It's a silent paraphrase of the sender's request (ticket 5 drops "0180 roster, TeamRunner step" and "check-tools.json"), so readers take edited words for Jason's. Show the stored text word for word. Any summary goes above it, labelled "In short".

2. **`t4-late`, both.** The story dead-ends: 10 of 11 tasks are done and the last is the restart itself, so "Restart it" leads to no work. Name what runs: "Next: restart it. Then: <next task>." If none: "No task is left. Test the result, or add a task."

3. **`t6-running`, `t6-stopped`, `t4-late`: "What has happened", both.** The default thread omits the event at the top of the page. Ticket 6 ends at 10:08 "Sent the fix to be built", with no start or stop; ticket 4 has no escalation. Always show starts, stops and escalations: "The fix failed its test. The Builder is correcting it." Heading: "Decisions, replies, results and status changes, newest first".

4. **`list-staff`, both.** Six rows say "Late: no question is open" while Due says "today" or "tomorrow". Say what is late: "Late step: no question is open. Project Manager restarts it."

5. **`t5-review`, both.** Jason isn't told what approving changes. The page says tickets 1 and 11 already got steps from this draft, so it looks in use. Add "What changes if you approve", in the CEO's words. Suggested, for the CEO to confirm: "Tickets already use these steps. Approving makes them the standing rule."

**Should**

6. **List, 1280 (simplicity veto).** 6 whole rows fit the first screen; live shows about 15. "Waiting on Jason" under Assigned repeats the line under the title and makes rows 96px tall. Remove it; put the ticket number on two lines at most.

7. **List, 390.** Only "00001" shows, but 20261218-00001 and 20261219-00001 are different tickets. Show "1218-00001".

8. **`t5-review`, `t5-decide`, both.** "6 days late" beside a question asked today blames Jason, then "The question itself never expires" explains it away. Replace both with: "The ticket is 6 days late. Your question has no deadline."

9. **Ticket, 390.** "What was asked" is folded with no hint of its contents. Show its first line on the fold.

10. **Ticket, 1280.** "Run checks" and "Test the result" sound the same, and I found no explanation on the buttons; the phone's Actions list has one. Rename the first "Check for duplicates and past rulings", or show the phone's sentences here too.

**Checked how:** I read 22 states at 1280, mostly as text. At 390 I viewed four screens (`t5-review`, its Decide step, `t6-running`, its Actions list) and read the list's text. Failure, draft, filter, empty and paused states: not reviewed.

## content-editor

**Editor's review of the #2487 mockup, version 1: changes needed (5 musts).**

What works: titles, the "now" line, the question before the choice, sentence case, and size and contrast.

**Must**
1. **Phone list, 390.** Short numbers repeat: open rows include two 00001s and three 00004s. Show "20261218-00004". Use the title, not the number, in "ticket 6 goes first" (`list-paused`), "once ticket 6 finishes" (`t5-approved`, `t5-changes-sent`) and "Tickets 1 and 11" (`t5-review`).
2. **"Late" has two meanings, both widths.** Rows due "today" or "tomorrow" say "Late:", but the Late view leaves them out. Say: "Its step is late: no question is open. The Project Manager restarts it." This keeps move 22223's "Late".
3. **`t5-change`, both widths.** An empty box still sends, then says "Your words are recorded". Grey the button: "Say what should change first."
4. **`t5-decide`, both widths.** "All nine stand as drafted" also approves the leftover example. Say: "All nine stand as drafted, except the leftover example in the Issue playbook. It has its own ticket."
5. **F7 (#2482), exact words:**
   - **Label:** "Founder ruling (Tier V), asked by the CEO in task #510:", then the question. A brief reads "Approval, asked by the CEO in task #503:", or "Decision, …" if it isn't a yes or no.
   - **One answered.** Jason: "You answered the founder ruling, 12/25/26 11:32 AM UTC. The approval still needs your answer." Staff: "Jason answered the founder ruling, 12/25/26 11:32 AM UTC. The approval still needs his answer." Keep "A new answer replaces it until work starts."
   - **Replacing "No task is made…":** "Only Jason can answer this, signed in as himself." Approved as drawn. Show it to staff beside the question, not only in the task's fold.

**Should**
6. **Titles.** All approved except:
   - 20261218-00009: "Move the Project Manager's planning to the site's own batch service"
   - 20261218-00011: "Run a check's judging step on the site's batch service"
   - 20261224-00001: "Open a ticket for the playbook fix"
   - 20261224-00002: "Fix four gaps in support intake"
   - 20261224-00003 and 00004: "Eight session checks fail on the live code"
7. **Phone rows, 390.** Priority is only a coloured shape. Add the word: "Critical · 6 days late · Resolving · …".
8. **Ticket, 1280.** Run checks and Test the result don't say what they do; the phone does. Show the phone's lines under them or on focus. For a usable Test the result: "Tests each 'Finished when' item on the live site."
9. **Small wording, grouped:**
   - `t7-answer`: "4 hours over" → "4 hours late"
   - `t5-review`: "Both files are in the main record" → "Both files are saved in the project's main copy"
   - `t5-review`: under "Read them here", add "Steps are shown in the playbooks' own words."
   - Labels: "Run checks", "Test the result", "Record what someone said", "Finished when", "Stopped" and "What has happened" approved.

I'd pass it once 1 to 5 are fixed. I read every state's text at 1280, but viewed only seven screens, mostly at 390. Titles for 20261218-00009 and 00011 rest on their subjects alone; the Project Manager should confirm the meaning.

## advocate-staff-views

**#2487 mockup v1, Staff Views advocate: changes needed (4 must, 5 should).** Tested in Playwright at 1280 and 390.

**Now works:** readable subjects, the title as the link, days late in words, the one line on every row, "Waiting on", 6 of 7 tasks no longer hiding the live one, a plain thread, one live action on the phone bar, and an escalation that shows its question.

**Must**
1. **`list-staff`, both.** Needs me, Running now and Since yesterday do nothing when pressed; only Late is drawn. These answer the morning's main questions. Draw `list-needs-me` as the Project Manager and as the Senior CEO, and `list-since`.
2. **`list-since` (new), both.** Rows give the current state, not what changed. Under the title show the last event and time: "Tier set from V to II, 12/25/26 3:56 AM UTC".
3. **`list-*`, `t4-late`, both.** "Late" means two things. 11 rows say "Late: no question is open", but 6 of them are due today or tomorrow, so they aren't in the Late view. The Project Manager is also told "Project Manager restarts it" about their own work. Keep the ruled "Late" and name what is late:
   - To the Project Manager: "Late step: no question is open. You restart it."
   - To others: "Late step: no question is open. The Project Manager restarts it."
4. **`t7-answer-open`, both.** The executive's answer can't be followed through. Choosing an option leaves Send greyed, "Something else" opens no box, and no sent state exists. Draw `t7-answer-chosen`, "Something else" with its box, and `t7-answered`: "Answered. This ticket goes back to Resolving now; its tasks run on its next turn." Also show a recommendation, or "No recommendation was given."

**Should**

5. **`list-staff`, both.** Staff land on All open (129), with their 11 buried. Suggest a change to the default filter: open on Needs me when its count isn't 0, else All open. Project Manager to rule.
6. **`list-open`, both.** 11 late tickets mean 11 trips to a ticket. Put the row's one next action beside Open ticket: "Restart it" or "Answer", for the role allowed.
7. **`t4-late`, both.** "Was due back 6:50 AM UTC" sits beside "6 days late", which is the ticket's lateness. Say "4 hours over", as ticket 7 does; the ticket's days stay under Due. Add why: "Its time ran out and nobody asked a question."
8. **`list-staff`, both (made worse).** Six rows fit the first screen at 1280 (live: 15), three at 390 (live: 8). Rows are 76–96 px and 89–131 px. At 1280, put the ticket number on two lines and "Project Manager" on one, and show "Waiting on" only when the line under the title doesn't already name them. At 390, put the turn notice on one line that opens. Aim for at least 9 and 5 rows.
9. **`list-staff`, both.** Now and Next aren't links, and Next hides that ticket 7 is held by an unanswered question. Link both, and say: "Next: File email replies and bounces on their ticket, waiting for the Senior CEO."

I read the Escalate form as not drawn, so I haven't judged it. I left Jason's flow to its reviewer and didn't repeat `adr-review.md`.

## advocate-staff-views: the Founder's view

**Founder view, #2487 mockup v1: changes needed. 3 musts, 6 shoulds.** I walked it at 390 from the queue card to Done, then at 1280. Priorities are my judgment, not Jason's.

**Are three steps too many? No; keep them.** It is two screens and a result: Next, choose, send. That fits his words: he follows steps, never leaves the ticket, and Done says how it moves along. He can skip the reading, and the founder ruling (`t5-ruling`) rightly has no Review step.

**Must**
1. **`t5-review`, 390: an opened playbook can't be read.** Step names are crushed into a strip about 30px wide and overlap the role ("ADR / check / and…"). Issue runs 3,006px, against 578 at 1280. `check.mjs` passes it. Fix: number and full-width step name on one line, "Code · 1 min" beneath. Add an overlap check.
2. **`t5-decide`, 390: only Approve shows.** "Change something" starts at 825px, but the bottom bar covers everything below about 767. In `t5-change` the text box starts at 986. Fix: on Decide, keep the question and "Decision: nothing changes on the site yet"; leave the asked, late and "Why it's yours" lines on Review. Both choices must clear the bar. Choosing Change must scroll its box into view.
3. **`t5-decide`, both widths: he can approve without meeting the known faults.** At 390 "What isn't finished" starts at 1,378px, while "Next: decide" is always in reach. Decide says only "what is missing is listed". Fix, above the choices: "Not finished: 48 tools aren't built, 11 of them needed by steps. The Issue playbook still has an example step in it." Link it to that part of Review.

**Should**
4. **All `t5-*` waiting states:** "6 days late" sits beside a question asked today, so it reads as his lateness. Say "This ticket is 6 days late. You were asked today."
5. **`list-jason-none`:** "Since yesterday: 1 ticket resolved" sits above a "Since yesterday 24" view. Say "Resolved since yesterday: 1" and name the view "Changed since yesterday".
6. **`t5-approved`, `t5-changes-sent`:** draw the case where another ticket also waits. Text: "1 more ticket waits for you: <title>". Main button: "Answer the next one", with "Back to the queue" second.
7. **`list-jason`:** draw two or more tickets waiting. Each gets its question and its own "Review and answer".
8. **Arriving from the email signed out isn't drawn;** only signing out while sending is. After sign-in he must land on the question. Text: "Sign in to answer: approve the playbooks draft".
9. **`t5-review`:** the CEO's recommendation appears only on Decide. With a minute to spare he needs it first. Add under the question: "The CEO recommends: <one line>".

**Now works**
- The question, the reason it is his and the content are all on the ticket.
- The list card opens the question directly, and titles open tickets.
- Nothing is chosen for him, and the send button names his choice.
- An empty send says "Choose an answer first."
- Done says what happens next and "You don't need to come back."
- Failed sends are drawn with his words kept.

**Made worse:** only item 1.

**Not tested:** a real phone keyboard, email or sign-in. I changed no repo files, recorded nothing and made no live requests.

## release-qa-lead

**#2487 v1, release-qa-lead: changes required (5 must, 4 should).**

Now works: keyboard access, live waiting lines, filters kept on no match, and the four failure messages.

**Mockup**
1. **Must. `t5-fail-unknown`, 1280.** "Send my changes" stays live under "We can't tell if your answer arrived", so Jason can send twice. Remove it, as 390 does. After Look now, offer "It isn't there: send again".
2. **Must. No state between press and result, both widths.** Draw the button off, reading "Sending…". After 20 seconds, go to `t5-fail-unknown`.
3. **Must. Only Jason's answer has results and failures.** Run checks and Restart it do nothing in the mockup. Draw one shared pattern for every action:
   - Done: "Checks run: go. 2 lines added below."
   - Failed: "Not done. Nothing changed. Try again."
   - Not known: "We can't tell if it was done. Look at What has happened first."
4. **Must. No "changed while open" state.** Staff act on old facts, and the last save wins. Draw: "This ticket changed at 11:20 AM UTC. Show the changes". On Save: "Priority was changed to Urgent by the CEO. Keep theirs / Use mine".
5. **Must. README gives no way to reach the rare states on a built page.** Add "How to reach it" and "Words to find" for the failures, `list-fail`, `list-empty`, `list-paused` and `t6-stopped`. Otherwise a release can't be checked against them.
6. **Should. Failure after Approve isn't drawn.** All four failures show "Change something". For Approve, say "Your choice is kept", not "Your words are kept".
7. **Should. `list-empty`.** "Every request has been resolved" is false for a new queue. Say "No open tickets. A new one shows here by itself."
8. **Should. `t4-late`.** "Was due back 6:50 AM" sits beside "6 days late": two clocks. Say "4 hours over" there, and "Ticket 6 days late" separately.
9. **Should. An empty Late view isn't drawn.** Say "Nothing is late."

**`design_review_2487.py`**
`--self` passes. Without it, it exits 1 with "no mockup is recorded", correctly. I fed it bad records, and it wrongly passed:
- "changes" from a role that isn't named
- an approval from any session, not only the Project Manager
- a named role dropped by `unname`, with no reason checked
- "TBD" as a fault's reason
- `a-13905.png` as the 390 file; one state is enough

From reading only:
- Files are checked for existence, not content, so a redraw after approval still passes. Record each file's hash.
- Moves aged out of the queue file are trusted from `records.json` unchecked.
- Only F1 to F8 are checked, not audit A1 to C7, P1 and P2.

**`check.mjs`**
All 43 states pass. But on a scratch copy with two states deleted and the working Send, Try again and Restart buttons made dead, it still said "All pass".
- It reads its state list from the page. Compare it with the README's table and `shots/`.
- It doesn't press Send, Try again or Restart, or test Esc, though the README claims C5.
- It tests only the first greyed button per state.
- It never compares `shots/` with the page.
- Its fault-injection run isn't saved as a repeatable test.
- README says 1842 folds; it now counts 1888, so that output is out of date.

I changed no repository files and recorded nothing.
