# Editor's audit: the words on the support queue

Seen in the kit by clicking at 1280 and 390, checked against the live page text. Widths and sizes are measured in the kit.

## 1. Tasks I did

1. **Find the overdue ticket about support replies (1280).** Ten or so letters of each subject show, so five of the first eleven rows read the same: "Support qu…". No tooltip. I had to open rows one at a time.
2. **Find out what ticket 7 is stuck on (1280).** The list says "Escalated", not to whom. The ticket says "The Tier IV executive (the Senior CEO), 120 minutes in Escalated, 120 allowed".
3. **Read what ticket 6 asks (390).** The request stops in the middle of a word: "treats a migration as l". Dead end.
4. **Answer as Jason on ticket 5 (390).** The question and Record ruling are on the first screen, and the form opens in one tap with the question repeated. But the question names two file paths with no link, so I couldn't read what I was approving. I gave up there.
5. **Catch up on ticket 5 (both widths).** The newest line begins "Its turn is over (Pending: Requester reply (Jason)…". "Show all (110)" makes one block 8,763 px tall at 1280. Decisions are buried in lines written for machines.
6. **Open a ticket by its title (390).** Tapping the title does nothing. The arrow opens the row, and "Open ticket" then sits at 925 px on an 844 px screen, so I had to scroll too.

## 2. Findings, ranked

**1. The list doesn't say what each ticket is.** List, 1280. *Blocks.* The Subject column is 128 px; Status is 277 px, sized by one long value. The table still runs past the screen (1,343 px wide in the kit) and cuts off the Priority heading.
Fix: Subject gets the spare width on two lines; drop Category from the row (it is in the opened row); shorten the status (finding 4).

**2. Subjects are paragraphs, not titles.** Both pages. *Blocks.* On live, 4 of the 25 subjects are exactly 255 characters and end mid-word or mid-sentence ("with: acti", "returns by itsel"). The ticket page then sets them in bold capitals: ticket 5's fills four lines at 1280.
Fix: a required short title of 70 characters or fewer, with the full request below. Replacements:
- 5: "Write a playbook for each ticket category"
- 6: "Releases with a migration are never marked live"
- 7: "File email replies and bounces on their ticket"
- 4: "Check the integration map by code"

**3. The request itself is cut off.** Ticket, both widths. *Blocks.* On live, 5 of the 8 tickets read (4, 5, 6, 7, 11) have a part that stops at exactly 400 characters ("treats a migration as l", "Nothing is bui"), with no "…" and no link. I didn't trace which step cuts it.
Fix: keep and show the whole request. Until then, end it with: "The rest of this request wasn't carried over. Read the original." (a link).

**4. Status words don't say who acts next.** Both pages. *Slows.* Of the 25 live rows, 12 say only "Escalated". "Pending · Requester reply (Jason)" makes the reader work out that Jason is the requester.
Fix: keep the nine statuses, add the person:
- "Pending · Requester reply (Jason)" → "Waiting for Jason"
- "Escalated" → "Escalated to the Senior CEO"
- "The Tier IV executive (the Senior CEO), 120 minutes in Escalated, 120 allowed" → "Waiting for the Senior CEO. Time allowed (2 hours) is used up."

**5. Jason's question can't be judged from the page.** Ticket 5, both widths. *Blocks.* The paths are plain text, there is no summary, and no recommendation. 0184 §5 asks for the options, a recommendation and his choices as buttons.
Fix, whole box: "**Jason, your decision is needed.** Do you approve the playbooks draft? It sets the steps for each kind of ticket. *Read the draft.* If yes, this ticket can close. If not, say what to change." Buttons: "Approve" and "Ask for changes".

**6. The waiting box explains the machinery.** Ticket 5, both widths. *Slows.* "A reply to an email moves nothing", "The brief's task then runs with your words when this ticket's turn comes", "Status is greyed…", and the page's own address.
Fix: keep one line: "Answer here. Email replies aren't recorded." For staff: "Only Jason can answer this." with a "Copy link for Jason" button. Drop the rest.

**7. The Agent column doesn't name an agent.** Ticket tasks, 1280. *Slows.* On live its cells read "Done · Checked by code", "Done · Plan", "No-go · Question to Jason…". The next column repeats "Done".
Fix: Agent holds only a name ("Project Manager", "CTO", "The system"). Move the result into the opened row, headed "Result".

**8. The thread is a machine log.** Ticket, both widths. *Slows.* Real decisions sit among lines such as "Applied (agent, session_01CXLi5i9…): task_withdraw: task #452".
Fix: open on "Decisions and replies", with "Show system activity" beside it. Rewrite the templates:
- "Its turn is over (…). Next: …00006." → "Paused until Jason answers. The queue moved on to …00006."
- "Applied (…): task_withdraw: task #452 …" → "Project Manager withdrew task #452: it repeated task #503."

**9. Nothing says "late".** List, both widths. *Slows.* On 12/25 the first ten open rows were due 12/19 or 12/20, and those dates look like any other.
Fix: "Late 6 days" in the Due column and on the phone line, in words as well as colour.

**10. The priority badge needs a key.** List, both widths. *Slows.* A red shape with "IV" means "Critical, tier IV", but the words are only in a hover title, which a phone doesn't have.
Fix: write "Critical" beside the shape; show tier in the ticket as "Tier IV (executive decides)".

**11. The same task contradicts itself.** Ticket 5, both widths. *Slows.* It says "Tier IV: decided here, never sent to Jason"; the box above says "Only Jason can answer".
Fix: title it "Answer the open question", and state who answers once, from the ticket's present state.

**12. Labels that assume you know the system.** Ticket. *Slows.* Replacements:
- "Diagnostic" → "Run checks"
- "Record ruling" → "Answer" for Jason, "Record someone's words" for staff
- "Done-when" → "Finished when"
- "Resolution tasks (12/15 complete)" → "Tasks: 12 of 15 done"
- "Finished hand-offs (8: withdrawn or answered…)" → "Closed questions (8)"
- "No-go" → "Stopped: needs an answer"

"Suggest a change to 0184: 'Done-when' and 'No-go' stay in the records; the page shows the plain words."

**13. Capitals slow the reading.** Both pages. *Annoys.* Panel heads, field labels and buttons are all capitals at about 12.5 to 13 px. `table-standard.md` item 4 already asks for sentence case.
Fix: sentence case everywhere; the ticket's title at 20 px or more.

**14. The ticket page is titled "Support ticket".** Both widths. *Annoys.* The largest words on the 1280 page, and the browser tab, are the same on every ticket.
Fix: heading is the short title; tab is "00006 Releases with a migration… | Support queue".

**15. Greyed buttons are faint and silent on a phone.** Ticket, 390. *Annoys.* Save and Mark done measure about 2.1:1 and hold the fixed bar. Their reasons ("1 task not done") are hover titles only.
Fix: print the reason: "Can't mark done yet: 1 task left". Show Save only after a change.

## 3. The one change

**Give every ticket a short plain title and a "now" line, and use both everywhere:** list, ticket heading, tab and phone row. Example: "Write a playbook for each ticket category. *Waiting for Jason to approve the draft. Late 6 days.*" That answers findings 1, 2, 4, 9 and 14.

**Remove:** the repeated subject at the start of the request; Status, Priority and Tier shown twice on the 1280 ticket; the page's own address in Jason's box; session and call numbers from the default thread view.

## 4. Keep

- Body text at 16 px and strong contrast: apart from greyed buttons, no text I measured fell below 4.5:1.
- The waiting box at the top of a ticket, and its first sentence.
- The ruling form: the question repeated above the box, "Your answer, in your own words", and the plain warning to staff that their note isn't Jason's approval.
- The phone row: subject first, then status and due date.
