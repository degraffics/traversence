# #2487: the support queue list and ticket page, redrawn

Design only: no site code. Open `support-queue-2487.html`; the dark bar at the top picks a state and isn't part of the page (`?bare` hides it).
Each state has its own address, such as `support-queue-2487.html#t5-review`. Nothing here waits for a ruling: moves 22183, 22186, 22217, 22223.

## The idea
One line says where a ticket stands and who acts next. It is the same line on the list and at the top of the ticket. For the person asked, that line opens into the question and its answer.

**Jason's flow is two steps, then a result: Review, Decide, Done.** His words (move 22166): "Working link vs review/approve process so I dont bounce
around random pages but instead follow steps to complete the request and continue moving the ticket along." The four steps written earlier are the
Project Manager's reading, not his (move 22184). Two is the fewest that still puts what he approves before the choice; a third press would decide
nothing. He can skip straight to Decide, nothing is chosen for him, and one press sends.

**Taken out:** the repeated Status, Priority and Tier; the 59 related tickets; the box's lines about how the system works; the withdrawn tasks from the
count; the system's own lines from the thread's first view; the row of greyed buttons on the phone.

## States
Each shot is in `shots/` as `<name>-1280.png` and `<name>-390.png`. At 390 the shot is one tall screen, so the bottom bar sits at the page's end.

| Address | State | Shot |
|---|---|---|
| `#list-staff` | The list as staff (Project Manager), the default | `list-staff` |
| `#list-jason` | As Jason, one ticket waiting | `list-jason` |
| `#list-jason-none` | As Jason, nothing waiting | `list-jason-none` |
| `#list-late` | The Late view | `list-late` |
| `#list-filter` | A filter on, with its tag | `list-filter` |
| `#list-filters` | The filters open: a column's menu at 1280, the panel at 390 | `list-filters` |
| `#list-open` | A row open | `list-open` |
| `#list-nomatch` | No match | `list-nomatch` |
| `#list-empty` | An empty queue | `list-empty` |
| `#list-fail` | The list failed to load | `list-fail` |
| `#list-paused` | The queue paused | `list-paused` |
| `#t5-review` | Ticket 5 as Jason, step 1: review | `ticket-t5-review` |
| `#t5-decide` | Step 2: decide, nothing chosen | `ticket-t5-decide` |
| `#t5-yes` | "Approve" chosen, not sent | `ticket-t5-yes` |
| `#t5-change` | "Change something" chosen | `ticket-t5-change` |
| `#t5-approved` | Step 3: approved, and what happens next | `ticket-t5-approved` |
| `#t5-changes-sent` | Step 3: changes sent, and what happens next | `ticket-t5-changes-sent` |
| `#t5-fail` | Not sent: the connection dropped (words kept) | `ticket-t5-fail` |
| `#t5-fail-unknown` | Not known whether it arrived | `ticket-t5-fail-unknown` |
| `#t5-fail-signedout` | Not sent: signed out | `ticket-t5-fail-signedout` |
| `#t5-fail-ours` | Not sent: our fault | `ticket-t5-fail-ours` |
| `#t5-draft` | A saved draft restored | `ticket-t5-draft` |
| `#t5-two` | Two asks at once: a founder ruling and the brief | `ticket-t5-two` |
| `#t5-ruling` | The founder ruling, opened | `ticket-t5-ruling` |
| `#t5-two-answered` | The question answered, the brief still open | `ticket-t5-two-answered` |
| `#t5-staff` | Ticket 5 as staff, waiting for Jason | `ticket-t5-staff` |
| `#t5-withdrawn` | A withdrawn task, with Undo | `ticket-t5-withdrawn` |
| `#t5-thread` | The thread, default | `ticket-t5-thread` |
| `#t5-thread-system` | The thread with System steps on | `ticket-t5-thread-system` |
| `#t6-running` | Ticket 6 as staff, running | `ticket-t6-running` |
| `#t6-changed` | A field changed, not saved yet | `ticket-t6-changed` |
| `#t6-greyed` | A greyed action tapped | `ticket-t6-greyed` |
| `#t6-stopped` | A stopped task, with its next step | `ticket-t6-stopped` |
| `#t6-noaccess` | A staff member who can't act on it | `ticket-t6-noaccess` |
| `#t7-answer` | An escalation, as the role asked, with Answer | `ticket-t7-answer` |
| `#t7-answer-open` | The same, Answer open | `ticket-t7-answer-open` |
| `#t7-other` | The same, seen by another role | `ticket-t7-other` |
| `#t4-late` | Escalated with no open question: "Late", and who restarts it | `ticket-t4-late` |
| `#x-ticket` | A member's ticket (example) | `ticket-x-ticket` |
| `#x-reply` | Reply open | `ticket-x-reply` |
| `#x-record` | Record open | `ticket-x-record` |
| `#t2-resolved` | Resolved, as the person who asked | `ticket-t2-resolved` |
| `#t2-long` | A long ticket, every fold open | `ticket-t2-long` |

## What is real and what is an example
**Real:** tickets 1 to 13 and the list's 25 rows (live, 12/25/26): numbers, categories, status, dates, tiers (priorities: see below). The task counts for 2, 4, 5, 6 and 7, by move
22183's rule. Ticket 5's request, finish line and brief. The playbooks: 9, with 79 steps, 49 run by code and 30 by a named role; 48 tools to build, 11 of them for steps;
`playbook_check.py` passes and its 20 tests pass (run 12/25/26). Late is 10 and All open is 129.

**Suggested words:** every short title, and every plain rewording of a task or thread line. They are for the content editor.

**Examples, not facts:**
- The CEO's recommendation on ticket 5. The CEO hasn't given one; the text says "Example text".
- The second ask (task 510), its options and its recommendation.
- Ticket 7's question and options. Live records no open question there, so today it would show "Late", as ticket 4 does.
- What a step 3 screen says, all four failures, the draft, and their times. Jason has answered nothing. Where his words would be, there is a bracketed placeholder.
- Ticket 6 stopped, the queue paused, the empty and failed lists, and the member's ticket 20261225-00099.
- The priority of tickets whose pages weren't read is worked out from their due dates.
- Since yesterday (24), and Needs me for the Project Manager (11: the rows on this page that role would restart).
- Last activity for tickets other than 1, 2, 4, 5, 6, 7, 11 and 13; the "Queued" lines on 20261218-00003 and 20261219-00005; and "Late" on the escalated rows whose pages weren't read.
- On ticket 2: the 15 answered questions and 17 withdrawn tasks stand in for the real ones, to give its true length. Its thread shows 5 of 471 lines.
- Exact minutes on a few older task and thread lines.

## Audit map
| # | What changed, and where to see it |
|---|---|
| A1 | The one line on every row and at the top of every ticket, with what's next (`list-staff`, `t6-running`) |
| A2 | Short titles in the widest column, on up to two lines, in sentence case (`list-staff`) |
| A3 | The whole decision on the ticket: the question, why it's his, the nine playbooks to read in place, what was checked, what isn't finished, then the choice (`t5-review`, `t5-decide`) |
| A4 | "6 days late" in words under Due, on the list and the ticket, and a Late view (`list-late`) |
| A5 | The question, who answers, by when, and Answer for that role only; with none open, "Late" and who restarts it. Display only, move 22223 (`t7-answer`, `t7-other`, `t4-late`) |
| A6 | Words kept and restored, each failure with its next step, one press sends once (`t5-draft`, `t5-fail`) |
| A7 | "Skip to content" comes first, and Tab reaches the content; `check.mjs` tests it in every state. The shared header's own fix stays on its ticket, move 22218 |
| A8 | The line gives the time it began and the time it was due, worked out on each load, never a frozen count (`t4-late`) |
| B1 | One name for who is asked, everywhere, and "Why it's yours" in one line (`t5-decide`, `t5-staff`) |
| B2 | Decisions, replies and status changes first; "System steps too" is a switch; the raw line is in its fold (`t5-thread`, `t5-thread-system`) |
| B3 | The title is the link (`list-staff`) |
| B4 | The phone's bar holds the one action that applies now; the rest are under Actions with their reasons (`t6-greyed`, `t5-decide`) |
| B5 | All eight columns fit at 1280 with no sideways scroll (`list-staff`) |
| B6 | The question, the choices and what happens next; the lines about the system are gone (`t5-decide`, `t5-approved`) |
| B7 | `#st-wait` lands 76 px clear of the header at 1280 and 97 px at 390 (`t5-review`) |
| B8 | Run checks, Test the result, Record what someone said, Finished when, Stopped; on the phone each action says what it does (move 22217; `t6-greyed`) |
| B9 | Withdrawn tasks leave both numbers, and the fold says so: ticket 2 reads 29 of 29 (`t2-long`) |
| B10 | A cut request says so and names its original (`t6-running`). Keeping the whole request stays on its ticket, move 22219 |
| B11 | Last activity under Date, a Since yesterday view, and one line of facts for Jason (`list-jason-none`) |
| B12 | One line above the list says which ticket runs and which is next; a paused queue says who starts it again (`list-staff`, `list-paused`) |
| B13 | Stays on its own ticket, move 22220, because the fault is in the data. Jason's review names the leftover example (`t5-review`) |
| B14 | Four different failures: not sent, not known, signed out, our fault (`t5-fail` and the three after it) |
| B15 | The thread keeps the old title, the new one and the reason, with Undo (`x-ticket`) |
| B16 | Stays with #2456, because telling Jason that a wait has begun is a message, not part of these pages |
| C1 | Linked tickets and likely duplicates only; the rest by search (`t5-staff`) |
| C2 | The page ends above the bar; `check.mjs` tests it (`t2-long`) |
| C3 | Status and Priority once, by the actions; Tier once, in Details (`t6-running`) |
| C4 | Sentence case; the ticket's title is its heading and its tab (`t6-running`) |
| C5 | Esc closes the open menu, panel or box, and focus goes back (`list-filters`, `x-reply`) |
| C6 | One line names the filter; the headings and filters stay (`list-nomatch`) |
| C7 | The views and one search come first; four choices are under Filters (`list-filters`) |
| P1 | A staff member who can't act sees every action greyed, with the reason at the top, before writing anything (`t6-noaccess`) |
| P2 | Reply and Record are two actions, and each opens by saying who will see it (`x-reply`, `x-record`) |

The audit's "Keep" list stands: the phone's cards, rows that open in place, badges that differ by shape, Critical first, Undo, evidence in each task.

## Fault map
| # | Change, or why it stays |
|---|---|
| F1 | Changed: the brief is Review, Decide, Done, all on the ticket; links to the files are only a fallback (`t5-review`) |
| F2 | Changed: the list is 1139 px wide and fits, with Subject the widest column (`list-staff`) |
| F3 | Changed: no sideways scroll with every fold open, on ticket 2's 46 tasks too; `check.mjs` tests it (`t2-long`) |
| F4 | Stays on #2438 for the live read's half, which is a tool's. The page's half changed: every closed fold says what it holds, and what matters now is never folded (`t5-staff`) |
| F5 | Changed: reasons show on a tap, Undo is at least 30 px high, code words are only in the raw line, and no word is cut (`t6-greyed`, `t5-withdrawn`) |
| F6 | Changed: an asked question reads "Waiting for Jason", with no Run button beside it; the record keeps No-go (`t5-staff`) |
| F7 | Changed, for the content editor to confirm: "Founder ruling (Tier V)" beside "Approval"; "1 of 2 answered" and "What is left"; "Only Jason can answer this, signed in as himself." (`t5-two`, `t5-two-answered`) |
| F8 | Changed: short titles, the title opens the ticket, and detail is one press away (`list-staff`) |

## Behaviours
- The line is worked out by one function on each load, for the list and the ticket: audit A1, A8.
- The Late view and its count use the ticket's own due date. The "Late" in an escalated ticket's line means its step ran out of time, so a row due today can say it; no filter, count or clock reads that label: move 22223.
- An escalated ticket's stored status stays Escalated: move 22223.
- The Status filter reads the stored status; "Pending: waiting for Jason" is one of its choices for staff, and Jason's own view is "Needs me": move 22183, item 5; move 22186, item 7.
- Counted views sit above the list: move 22217.
- Each column's heading holds its sort and its filter; the whole heading opens them: move 22183, item 3.
- Review, Decide and Done are marks for Jason only; they approve nothing, and make no thread line or record: move 22186, item 1.
- Changes from Jason make exactly one CEO task with his words as typed; his question closes, and the revised draft comes back as a new question: move 22186, item 2.
- A wait on Jason never closes by time: move 22199.
- Only Jason's own answer, signed in as himself, approves. Words passed on are kept as a note: audit "Keep"; P2.
- Nothing is chosen in advance, and the send button names the choice: #2487's brief.
- A newer answer replaces the last one until the work starts; there is no Undo for an answer yet, and the page says so: 0184.
- A draft is kept on the device until it is sent or thrown away: audit A6.
- A send button works once; when the result isn't known, look at the thread before sending again: audit A6, B14.
- A withdrawn task leaves both numbers; an answered question counts as done: move 22183, item 8.
- The title is given at intake, or else is the Subject's first sentence cut at a word; the pencil changes it with a reason, and the Subject stays as the record: move 22186, item 4.
- Save works only after a change, and a line by the field says what isn't saved: audit, "Where the auditors want more", item 5.
- Only the ticket page goes without the command strip: move 22186, item 6.
- "Finished when" and "Stopped" are the page's words; the record keeps Done-when and No-go: move 22217.
- A greyed action stays in reach of the keyboard and says why when pressed: audit B4, P1.
- Times are shown with their zone on the ticket; the list's "Active" time needs its zone in the opened row: CLAUDE.md R27.

**Not drawn:** the forms behind Escalate, Add a task, Find a ticket to link and the title's pencil. They open in place like Reply. The search across the admin, the shortcuts and the module menu are the live ones, drawn closed; the live bar's row of quick icons is left out.

## The check
`node design/mockups/2487/check.mjs` (it uses `tools/page-audit/design-rules.mjs` for contrast and emoji). Its last run:

```
43 states at 1280 and 390 (86 pages), each as opened and with every fold open (1842 folds)
ok   sideways scroll: 0
ok   text under 12px: 0
ok   contrast: 0
ok   targets under 30px: 0
ok   emoji: 0
ok   text cut mid-word: 0
ok   bar covering content: 0
ok   keyboard: 0
ok   greyed without a reason: 0
ok   outside requests: 0
ok   script errors: 0
Not counted: 0 targets under 30px in the admin frame, which this ticket doesn't change
All pass, 7.4 s
```

It was also run on a copy with faults put in (a wide panel, small text, weak contrast, small buttons, an emoji, split words, no space for the bar, no skip link, an outside script) and it reported each one.
