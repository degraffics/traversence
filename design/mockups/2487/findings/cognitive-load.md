# Cognitive Load & Simplicity Guardian

My people: someone busy, opening these pages between other things, asking: does anything need me, what is it, what do I press? I clicked through the kit pages in Playwright at 1280x900 and 390x844 and read the live text. "Measured" means in the kit.

## 1. Tasks I did

1. **"Does anything need me?" (Jason, list, both widths).** The list shows 129 open tickets, 25 to a page (the kit's total, not live's). Nothing says "waiting for you". I found ticket 5 only by reading the Status column: "Pending · Requester reply (Jason)". It was at the top because it is Critical IV, not because it waits for him; a Routine one would sit pages down.
2. **Answer ticket 5 (Jason).** I pressed the subject: nothing happened, at either width. The way in is the small ticket number, or the arrow then Open ticket. With Record ruling and Record my answer, that is 4 presses plus typing. At 1280, Record ruling moved the page 1,496px down to a form that repeats the question. The draft it asks him to approve has no link on the page. I gave up here.
3. **Interrupted mid-answer.** I typed half an answer and pressed the back arrow. No warning. Coming back, the answer box was closed, with nothing saying a draft existed.
4. **"Is ticket 6 all right?" (staff).** Resolving, due 12/19/26, today 12/25/26. Nothing says it is six days late. What is happening now ("Build the fix in one release…", Running) is the seventh task row, below six finished ones. On the phone it is about 1,240px down.
5. **Change ticket 6's priority (staff, 1280).** I picked Routine. No sign that it wasn't saved; Details still read "Critical IV". Save woke up at 1,516px, off the 900px screen.
6. **Find a ticket by words.** At 1280 every one of the 25 subjects is cut to about ten letters. On the phone the filter is 8 fields and an Apply button, and pushes the first ticket down to about 585px.

## 2. Findings, ranked

1. **The list never says what needs you.** List, both. Hurts Jason most, then executives. The status filter offers nine statuses, Open and All, but no "Waiting for me". 12 of the first 25 rows say "Escalated", without who must act. *Blocks.* **Improve:** open with one line, "1 ticket waits for your answer" (or "Nothing needs you"), its tickets first with an Answer button, everything else below. Staff get the same line by role. The table's order stays 0184's.

2. **Jason is asked to approve something he can't open.** Ticket 5, both. "Approve the playbooks draft (claude-docs/support-queue-playbooks.md, releases/support-queue-playbooks.json, both in main)". Measured: no links to it on the page. The only link in the card goes to the page he is already on. *Blocks.* **Improve:** a "Read the draft" link beside the question, and a two-line summary of what it says.

3. **A yes/no question gets an empty box.** Ticket 5, both. "Yes closes the ticket; or name what to change", then a blank "Your answer, in your own words". No recommendation or trade-offs are shown. 0184 §5 already sets options, a recommendation and choices as buttons, so this is a gap against it. *Slows.* **Improve:** "Yes, approve" and "Change something…", in the card; only the second opens a box.

4. **Record ruling throws you down the page.** Ticket 5, 1280. The button is at 537px; the form opens 1,496px of scroll away, among five other buttons. On the phone it opens under the card, its Record button partly behind the fixed bar. *Slows.* **Improve:** answer inside the card at both widths.

5. **Late work looks normal.** Both pages, both widths. The top ten Critical tickets were due 12/19 or 12/20 and show plain dates. 0184 §2 says a ticket past its time allowed "is shown late". *Slows.* **Improve:** "6 days late" in words beside the date, and in the phone's second line.

6. **The ticket has no "where it stands" line.** Ticket, both. Ticket 6 opens with a code-level description; its running task is below six finished rows. *Slows.* **Improve:** one plain sentence at the top: "Being built now. Six days late. Nothing needed from you." Show the current task first; fold finished ones as "6 done".

7. **Subjects are paragraphs, or stubs.** List and ticket. At 1280 the Subject column is 128px wide (Ticket # 227, Status 277). Opened, ticket 5's subject is four lines of capitals ending "WITH: ACTI", then the request repeats it. *Slows.* **Improve:** a plain title of about 60 characters, set at intake, the full request kept below; the widest column for Subject; no capitals.

8. **Unsaved changes are silent.** Ticket, both. See tasks 3 and 5. There is no leave warning. *Slows; loses work.* **Improve:** save Priority, Category and Area on change, with Undo; reopen a half-written answer as "Your draft".

9. **The subject isn't pressable.** List, both. Pressing the row or subject does nothing. On ticket 5's phone row the ticket number, the only direct link, is cut to "202…". *Slows.* **Improve:** the subject opens the ticket (0058 §11: name as link); the arrow stays for a quick look.

10. **Too many buttons with near-same meanings.** Ticket, 1280. Diagnostic, Escalate, Status, Priority, Record ruling (twice on ticket 5), Respond, Save, Mark done, Verify now, plus Run and Undo in rows. I couldn't tell from the labels what Diagnostic or Verify now would do, and one press sends each with no question first. *Slows.* **Improve:** one main button for the state you're in; the rest under "More", greyed with reasons as now.

11. **The page contradicts itself.** Ticket 5. The last task says "Tier IV: decided here, never sent to Jason", beside a card asking Jason. The status calls him "Requester". *Slows.* **Improve:** status "Waiting for Jason", and task words that match.

12. **System talk in the reader's way.** Ticket, both. "Its turn is over (Pending: Requester reply…", "task_withdraw: task #452", "session_01CXLi5i9BvotZMgLbweXvpN (as Project Manager)", "Go/No". *Annoys.* **Improve:** plain sentences; ids and machine lines behind "Show system entries"; the card holds the question, link and choices only.

13. **Related tickets (59) is not help.** Ticket, both. 50 share an area and 29 a category; that is no lead. Ticking one offers "Merge into this ticket", which goes at once (Undo follows). *Annoys.* **Improve:** show only linked tickets and likely duplicates; put the rest behind a search.

14. **The phone filter is a form.** List, 390. 8 fields where one word or choice would do. *Annoys.* **Improve:** one search box, and three choices: Waiting for me, Late, All open. The rest under "More filters".

## 3. The one change that would help most

**Make both pages open with the answer to "what needs me?"** On the list: "1 ticket waits for your answer", with it first. On the ticket: one card with the question, a link to what is being decided, the recommendation, and Yes / Change something. When nothing is needed, say so. This covers findings 1 to 4 and most of 6.

**I would remove:**
- the card's link to its own page and its lines about email and greyed status;
- the second copy of the question in the answer form;
- the second Status and Priority at 1280 (in Details and again as controls);
- the Same Area and Same Category lists as they stand;
- the "SUPPORT TICKET" heading, for the ticket's title;
- the Date column at 1280, moved into the opened row, to give Subject its room. Suggest a change to 0184 §1's list and Jason's wireframe, which is his to weigh.

## 4. What works and must be kept

- The card on ticket 5: "This ticket waits for your answer" is the clearest line on either page.
- Greyed buttons that say why ("1 task not done", "Change a field first").
- The phone list card: subject, status, due date. Easier to scan than the table.
- Opening a row in place, for a quick look without losing your spot.
- The phone's fixed Save bar and folded Details.
- Done-when beside the request; the task count; finished hand-offs folded.
- Undo on the thread, cut to its newest lines; most-urgent-first order.

**Limits:** the kit shows no success messages or live speed. In the kit the browser kept the half-written answer, but in a closed box; live is untested.
