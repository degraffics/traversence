# #2487: the support queue list and ticket page, redrawn (version 5)

Design only: no site code. Open `support-queue-2487.html`; the dark bar at the top picks a state and isn't part of the page (`?bare` hides it).
Each state has its own address, such as `support-queue-2487.html#t5-review`. Rulings: moves 22183, 22186, 22217, 22223, 22268, 22274, 22279, 22285, 22289, 22301, 22313, 22354 and 22358.

## The idea
One line says where a ticket stands and who acts next. It is the same line on the list and at the top of the ticket. For the person asked, that line becomes the question and its answer.

**Jason's flow is two steps, then a result: Review, Decide, Done.** His words (move 22166): "Working link vs review/approve process so I dont bounce
around random pages but instead follow steps to complete the request and continue moving the ticket along." The four steps written earlier are the
Project Manager's reading, not his (move 22184). He can skip straight to Decide, nothing is chosen for him, and one press sends.

**Changed in version 5:** each status section on All open folds (Jason's direction on #2487, after move 22384), and the final reviews' small points are drawn (moves 22386 to 22394).

**Changed in version 4:** the list's top row is the queue's statuses, with priority and tier inside each one, and nothing mixes them (Jason, move 22354). The mixed views of the earlier versions are gone.

**Added in version 3:** Create ticket (Jason, move 22289; the rules are the CTO's, moves 22301 and 22313).

**Taken out:** the repeated Status, Priority and Tier; the 59 related tickets; the box's lines about how the system works; the withdrawn tasks from the
count; the system's own lines from the thread's first view; the row of greyed buttons on the phone; and, while a ticket waits for Jason, the other actions, which sit under one "Actions" fold.

## States
Each shot is in `shots/` as `<name>-1280.png` and `<name>-390.png`. At 390 the shot is one tall screen, so the bottom bar sits at the page's end.

| Address | State | Shot |
|---|---|---|
| `#list-staff` | All open, grouped by status, as the Project Manager: where every list opens | `list-staff` |
| `#list-folded` | All open with Incoming and Evaluating folded: their headings still say what they hold | `list-folded` |
| `#list-folded-all` | Every section folded, and Open all | `list-folded-all` |
| `#list-incoming` | Incoming chosen, with new tickets, page 1 of 5 | `list-incoming` |
| `#list-escalated` | Escalated chosen, as the Project Manager, with a row open and Restart it in it | `list-escalated` |
| `#list-escalated-ceo` | Escalated chosen, as the CEO, with Answer in the open row, straight to the choices | `list-escalated-ceo` |
| `#list-status-none` | A status with nothing in it, and what that status means | `list-status-none` |
| `#list-jason` | As Jason: one line links the ticket that waits for his answer (example) | `list-jason` |
| `#list-jason-two` | As Jason, two tickets waiting, both linked (example) | `list-jason-two` |
| `#list-jason-none` | As Jason, nothing waiting (example) | `list-jason-none` |
| `#list-filter` | Resolving with a filter on, and its tag, seen by someone who isn't on a private ticket's work | `list-filter` |
| `#list-open` | A row open | `list-open` |
| `#list-filters` | The filters open: a column's menu at 1280, the panel at 390 | `list-filters` |
| `#list-nomatch` | No match | `list-nomatch` |
| `#list-empty` | An empty queue | `list-empty` |
| `#list-fail` | The list failed to load | `list-fail` |
| `#list-paused` | The queue paused | `list-paused` |
| `#t5-signin` | Arriving from the email signed out | `ticket-t5-signin` |
| `#t5-review` | Step 1: review | `ticket-t5-review` |
| `#t5-decide` | Step 2: decide, nothing chosen | `ticket-t5-decide` |
| `#t5-yes` | "Approve" chosen, not sent | `ticket-t5-yes` |
| `#t5-change` | "Change something" chosen, its box empty | `ticket-t5-change` |
| `#t5-sending` | Sending: the button is off until there is a result | `ticket-t5-sending` |
| `#t5-approved` | Step 3: approved, and what happens next | `ticket-t5-approved` |
| `#t5-more-waiting` | Step 3: approved, and another ticket waits | `ticket-t5-more-waiting` |
| `#t5-changes-sent` | Step 3: changes sent, and what happens next | `ticket-t5-changes-sent` |
| `#t5-fail` | Changes not sent: the connection dropped | `ticket-t5-fail` |
| `#t5-approve-fail` | Approval not sent: the connection dropped | `ticket-t5-approve-fail` |
| `#t5-fail-unknown` | Not known whether it arrived: look first, then send again | `ticket-t5-fail-unknown` |
| `#t5-fail-signedout` | Not sent: signed out, words hidden | `ticket-t5-fail-signedout` |
| `#t5-fail-ours` | Not sent: our fault, with the team's task listed and counted | `ticket-t5-fail-ours` |
| `#t5-draft` | A saved draft restored | `ticket-t5-draft` |
| `#t5-two` | Two questions at once: a founder ruling and an approval | `ticket-t5-two` |
| `#t5-ruling` | The founder ruling, opened | `ticket-t5-ruling` |
| `#t5-two-answered` | The ruling answered, the approval still open | `ticket-t5-two-answered` |
| `#t5-staff` | As staff, waiting for Jason | `ticket-t5-staff` |
| `#t5-withdrawn` | Withdrawn tasks, with Undo for those who may use it | `ticket-t5-withdrawn` |
| `#t5-thread` | What has happened, without system steps | `ticket-t5-thread` |
| `#t5-thread-system` | What has happened, with system steps | `ticket-t5-thread-system` |
| `#t6-running` | Ticket 6 as staff, running | `ticket-t6-running` |
| `#t6-changed` | A field changed, not saved yet | `ticket-t6-changed` |
| `#t6-leave` | Leaving with a change not saved | `ticket-t6-leave` |
| `#t6-changed-by-other` | Someone else changed the ticket while it was open | `ticket-t6-changed-by-other` |
| `#t6-save-conflict` | Two people changed the same field | `ticket-t6-save-conflict` |
| `#t6-greyed` | A greyed action pressed | `ticket-t6-greyed` |
| `#t6-stopped` | A stopped task, with its next step | `ticket-t6-stopped` |
| `#t6-noaccess` | A staff member who can't act on it | `ticket-t6-noaccess` |
| `#action-sending` | Any action, on Run checks: sending | `ticket-action-sending` |
| `#action-done` | The same: done | `ticket-action-done` |
| `#action-failed` | The same: failed | `ticket-action-failed` |
| `#action-unknown` | The same: not known | `ticket-action-unknown` |
| `#t7-answer` | An escalation, as the role asked | `ticket-t7-answer` |
| `#t7-answer-open` | The same, Answer open | `ticket-t7-answer-open` |
| `#t7-answer-chosen` | The same, an answer chosen | `ticket-t7-answer-chosen` |
| `#t7-answer-other` | The same, "Something else" chosen | `ticket-t7-answer-other` |
| `#t7-answered` | The same, answered | `ticket-t7-answered` |
| `#t7-other` | The same, seen by another role | `ticket-t7-other` |
| `#t4-late` | A late step with no open question, as the Project Manager, with Restart it | `ticket-t4-late` |
| `#x-ticket` | A member's ticket: who saw each reply and note, and who can see the ticket | `ticket-x-ticket` |
| `#x-reply` | Reply open | `ticket-x-reply` |
| `#x-reply-filled` | Reply written | `ticket-x-reply-filled` |
| `#x-reply-held` | Reply held back by the check | `ticket-x-reply-held` |
| `#x-reply-failed` | Reply not sent | `ticket-x-reply-failed` |
| `#x-reply-sent` | Reply sent, now waiting for the member | `ticket-x-reply-sent` |
| `#x-record` | Record open | `ticket-x-record` |
| `#x-record-filled` | Record written | `ticket-x-record-filled` |
| `#x-record-kept` | The note kept | `ticket-x-record-kept` |
| `#x-private` | A private ticket, seen by someone not working on it | `ticket-x-private` |
| `#t2-resolved` | Resolved, as the person who asked | `ticket-t2-resolved` |
| `#t2-long` | A long ticket, every fold open | `ticket-t2-long` |
| `#new-empty` | Create ticket open, its button off with the reason | `ticket-new-empty` |
| `#new-filled` | Both boxes filled, More folded | `ticket-new-filled` |
| `#new-more` | More open: category and priority chosen, area left at Not sure | `ticket-new-more` |
| `#new-member` | About a member, with the line on who will see it | `ticket-new-member` |
| `#new-file-fail` | One file refused: why, and what to do | `ticket-new-file-fail` |
| `#new-sending` | Creating | `ticket-new-sending` |
| `#new-made` | Created: the new ticket's own page | `ticket-new-made` |
| `#new-made-pm` | The same new ticket as the Project Manager sees it: what to settle comes first | `ticket-new-made-pm` |
| `#new-made-member` | Created for a member: its maker sees what they sent, and nothing added after | `ticket-new-made-member` |
| `#new-made-list` | Back on the list, with the new ticket in its place and counted | `ticket-new-made-list` |
| `#new-made-list-member` | The same for a member's ticket: the maker's own row | `ticket-new-made-list-member` |
| `#new-fail` | Not created: the connection dropped, words kept | `ticket-new-fail` |
| `#new-fail-ours` | Not created: something failed on our side, words kept, with a way to reach the team | `ticket-new-fail-ours` |
| `#new-unknown` | Not known whether it was created: look first | `ticket-new-unknown` |
| `#new-draft` | A saved draft restored | `ticket-new-draft` |
| `#new-signedout` | Signed out while typing | `ticket-new-signedout` |
| `#new-staff` | A login without the permission: the button is off, and says why | `ticket-new-staff` |

### Rare states: how to reach them on a built page
| State | How to reach it | Words to find |
|---|---|---|
| `list-empty` | A test queue with no open ticket | No open tickets |
| `list-status-none` | Choose a status whose count is 0 | Nothing is in |
| `list-nomatch` | Subject has "zebra" | No open ticket has |
| `list-fail` | Make the list's request fail on staging | The list didn't load |
| `list-paused` | Pause the queue on staging | The queue is paused |
| `t5-sending` | Slow the send on staging | Sending… |
| `t5-fail`, `t5-approve-fail`, `x-reply-failed` | Go offline, then send | Not sent |
| `t5-fail-unknown`, `action-unknown` | Drop the answer for 20 seconds | We can't tell if |
| `t5-fail-signedout` | End the session in another tab, then send | You were signed out |
| `t5-fail-ours` | Make the send return an error on staging | Something failed on our side |
| `t5-signin` | Open the email's link signed out | Sign in to answer |
| `action-failed` | Make Run checks return an error on staging | Not done. Nothing changed. |
| `t6-stopped` | A test task whose check fails | Stopped: the fix failed its test |
| `t6-changed-by-other`, `t6-save-conflict` | Change the ticket in a second login | This ticket changed at; Keep theirs |
| `new-fail` | Go offline, then create | Not created. Your connection dropped |
| `new-fail-ours` | Make the create return an error on staging | Not created. Something failed on our side |
| `new-unknown` | Drop the answer for 20 seconds; Cancel and Create ticket then show it again | We can't tell if your ticket was created |
| `new-file-fail` | Add a file over 5 MB | Not added |
| `new-signedout` | End the session in another tab, then create | You were signed out |
| `new-staff` | Take the permission from a test login | can't create tickets |
| `x-reply-held` | Write an email address in a reply | Not sent yet: it includes an email address |

## What is real and what is an example
The list is a snapshot from before 11:10 AM UTC on 12/25/26.

**Real, in that snapshot:** tickets 1 to 13 and the list's rows: numbers, categories, status, dates, tiers (priorities: see below). The task counts for 2, 4, 5, 6 and 7, by move
22183's rule. What was asked on 2, 4, 5, 6 and 7, word for word as stored. The playbooks: 9, with 79 steps, 49 run by code and 30 by a named role; 48 tools to build, 11 of them for steps;
`playbook_check.py` passes and its 20 tests pass (run 12/25/26). All open is 129. The first 25 tickets' statuses are real: 9 Incoming, 1 Evaluating, 2 Resolving, 12 Escalated, 1 Pending.

**An example: every state where ticket 5 waits for Jason, or where Jason has answered.** They are drawn from the ticket as it stood before 11:10 AM UTC on 12/25/26. The CTO approves the real one
now, at Tier IV, and task #503 is withdrawn (support move 349). The states stay because a Tier V brief needs this flow.

**The CEO's words:** ticket 5's recommendation (Change something, corrected by the CEO for this version) and "What changes if you approve". The CEO gave them for the CTO's approval line; they are used here in the example.

**Titles** are the content editor's, except 20261218-00009 and 20261218-00011, which are the Project Manager's (move 22274). Plain rewordings of task and thread lines are suggestions.

**Examples, not facts:**
- The second question (task #510), its options and its recommendation; the second ticket waiting for Jason.
- Ticket 7's question, options and answer. Live records no open question there, so today it would show "Late step", as ticket 4 does.
- What each result, failure, conflict and draft says, and their times. Where Jason's words would be, there is a bracketed placeholder.
- Ticket 6 stopped, changed by someone else, or with its checks run; the queue paused; the empty and failed lists; the member's ticket 20261225-00098 and the private ticket 20261225-00099.
- The priority of tickets whose pages weren't read is worked out from their due dates.
- **The count on each status.** All open is 129; the split isn't in the audit. The 25 tickets read keep their real status, one example ticket is put in Resolving, and the 103 not read are counted as Incoming and Routine: 112 + 0 + 1 + 3 + 12 + 1 + 0 = 129. Resolved shows 1, and isn't part of it.
- The sixteen tickets in Incoming whose titles begin "Example:" (they fill its first page), and Jason's second ticket in `list-jason-two`, which makes All open 130.
- Last activity for tickets other than 1, 2, 4, 5, 6, 7, 11 and 13; the "Queued" lines on 20261218-00003 and 20261219-00005; and "Late step" on the escalated rows whose pages weren't read.
- On ticket 2: the 15 answered questions and 17 withdrawn tasks stand in for the real ones, to give its true length. Its thread shows 5 of 471 lines.
- The new ticket: its words, number (20261225-00081), times and tasks' numbers, and that its tier is I. Its list position and due date follow from the rules.
- What each action leaves behind: its time (11:30 AM UTC), its new task's number and its thread line.
- Exact minutes on a few older task and thread lines.

## Audit map
| # | What changed, and where to see it |
|---|---|
| A1 | A line on each row and at the top of the ticket, worked out on each load: what is happening, who it waits for, since when, what is next. The list opens on All open by status, with a count on each (`list-staff`, `list-escalated`; move 22354) |
| A2 | Short titles in the widest column, on up to two lines, in sentence case (`list-staff`) |
| A3 | The whole decision on the ticket: the question, the CEO's recommendation, what approving changes, what isn't finished, what was checked, the nine playbooks to read in place, then the choice (`t5-review`, `t5-decide`) |
| A4 | "Late by 6 days" in words under Due and on the ticket. It is never a view: inside each status the most urgent come first, and late tickets there say so (`list-staff`, `list-escalated`; move 22354) |
| A5 | The question, who answers, how far over, and Answer for that role only; with none open, "Late step" and who restarts it. Display only, moves 22223 and 22274 (`t7-answer`, `t7-other`, `t4-late`) |
| A6 | Words kept and restored within limits, each failure with its next step, one press sends once (`t5-draft`, `t5-sending`, `t5-fail`) |
| A7 | "Skip to content" comes first, and Tab reaches the content; `check.mjs` tests it in every state. The shared header's own fix stays on its ticket, move 22218 |
| A8 | The line gives the time it began and how far over it is, worked out on each load, never a frozen count (`t4-late`) |
| B1 | One name for who is asked, everywhere; "Why it's yours" is one line at the end of Review (`t5-review`, `t5-staff`) |
| B2 | Decisions, replies, results, starts, stops and escalations first; "System steps too" is a switch; the raw line is in its fold (`t5-thread`, `t5-thread-system`) |
| B3 | The title is the link (`list-staff`) |
| B4 | The phone's bar holds the one action that applies now; the rest are under Actions with their reasons (`t6-greyed`, `t5-decide`) |
| B5 | All eight columns fit at 1280 with no sideways scroll (`list-staff`) |
| B6 | The question, the choices and what happens next; the lines about the system are gone (`t5-decide`, `t5-approved`) |
| B7 | `#st-wait` lands clear of the header at both widths (`t5-review`) |
| B8 | Run checks, Test the result, Record what someone said, Finished when, Stopped; both widths say what each action does (move 22217; `t6-running`, `t6-greyed`) |
| B9 | Withdrawn tasks leave both numbers, and the fold says so: ticket 2 reads 29 of 29 (`t2-long`) |
| B10 | A cut request says so and names its original (`t6-running`). Keeping the whole request stays on its ticket, move 22219 |
| B11 | Last activity under Date with its zone, and each row's last event in its fold. The status counts say where the work stands, and one line tells Jason what waits for him (`list-staff`, `list-open`, `list-jason`; move 22354) |
| B12 | One line above the list links the ticket that runs and the one next, and says what the next one waits for; a paused queue says who starts it again (`list-staff`, `list-paused`) |
| B13 | Stays on its own ticket, move 22220, because the fault is in the data. Jason's review names the leftover example (`t5-review`) |
| B14 | Failures that differ: not sent, not known, signed out, our fault, and an approval that didn't go (`t5-fail` and those after it) |
| B15 | The thread keeps the old title, the new one and the reason, with Undo (`x-ticket`) |
| B16 | Stays with #2456, because telling Jason that a wait has begun is a message, not part of these pages |
| C1 | Linked tickets and likely duplicates only; the rest by search (`t5-staff`) |
| C2 | The page ends above the bar; `check.mjs` tests it (`t2-long`) |
| C3 | Status and Priority once, by the actions, with the badge beside the title; Tier's own control once, in Details (`t6-running`) |
| C4 | Sentence case; the ticket's title is its heading and its tab (`t6-running`) |
| C5 | Esc closes the open menu, panel or box, and focus goes back (`list-filters`, `x-reply`) |
| C6 | One line names the filter; the headings and filters stay (`list-nomatch`) |
| C7 | The statuses and one search come first; the other choices are under Filters (`list-staff`, `list-filters`; move 22354) |
| P1 | A staff member who can't act sees every action greyed, with the reason at the top and the way to ask for the role (`t6-noaccess`) |
| P2 | Reply and Record are two actions, and each opens by saying who will see it (`x-reply`, `x-record`) |

**Added, not from the audit:** Create ticket, asked for by Jason (move 22289): every `new-*` state.

The audit's "Keep" list stands: the phone's cards, rows that open in place, badges that differ by shape, Critical first, Undo, evidence in each task.

## Fault map
| # | Change, or why it stays |
|---|---|
| F1 | Changed: the brief is Review, Decide, Done, all on the ticket; links to the files are only a fallback (`t5-review`) |
| F2 | Changed: the list is 1139 px wide and fits, with Subject the widest column (`list-staff`) |
| F3 | Changed: no sideways scroll with every fold open, on ticket 2's 46 tasks too; `check.mjs` tests it (`t2-long`) |
| F4 | Stays on #2438 for the live read's half, which is a tool's. The page's half changed: every closed fold says what it holds, and what matters now is never folded (`t5-staff`) |
| F5 | Changed: reasons show on a tap, Undo is at least 30 px high, code words are only in the raw line, and no word is cut (`t6-greyed`, `t5-withdrawn`) |
| F6 | Changed: an asked question reads "Waiting for Jason", with no Run button beside it, and says only Jason can answer it; the record keeps No-go (`t5-staff`) |
| F7 | Changed, in the content editor's words: "Founder ruling (Tier V), asked by the CEO in task #510:" and "Approval, asked by the CEO in task #503:"; one answered says which is left; "Only Jason can answer this, signed in as himself." (`t5-two`, `t5-two-answered`, `t5-staff`) |
| F8 | Changed: short titles, the title opens the ticket, and detail is one press away (`list-staff`) |

## Behaviours
**The list**
- The line is worked out by one function on each load, for the list and the ticket: audit A1, A8.
- **The top row is the queue's statuses** (Jason, move 22354), in 0184 §2's order: All open, Incoming, Diagnosing, Evaluating, Resolving, Escalated, Pending, Verifying, then Resolved, set apart. Each shows its count, 0 included, and still opens at 0 (`list-status-none`). Closed is under Filters.
- **Resolved is done, not open** (move 20669, `SupportQueue::listPage`): All open is the sum of the other seven, and holds no Resolved ticket.
- **Inside a status:** priority first (Critical, Urgent, Due, Routine), then tier, highest first, then the due date, as live's badge sort. A line above the rows gives the split. There is no view or filter for whose a ticket is or how late it is: it would mix the statuses.
- **All open is where every list opens.** Its rows sit under a heading for each status, so they never mix. It shows the first 5 of each, with "See all" to open that status, so a long one never pushes the others off the page. A status with none has no heading.
- Sorting a column, and the phone's order, sort inside each status. On the phone a changed order shows as a tag, and × goes back to most urgent first: move 22393. Search and filters work inside the chosen status, or across All open, and stay on when the status changes.
- **For anyone a question waits for,** one line above the statuses links the ticket: Jason, the CEO or any other role. It counts down as soon as one is answered, and then says nothing waits. It is a line, not a view: move 22388.
- **Each status section on All open folds** (Jason's direction on #2487, after move 22384). Its whole heading is the button, for the mouse, a finger and the keyboard, and "See all" is a separate one beside it. Folded, it still shows the name, the count, the split and See all, and no count changes. Fold all and Open all are in the row above the table.
- Sections start open. What a person folds stays folded for that login on that device: after a reload, a ticket, another status, a sort or Create ticket. A search or a filter opens the sections with a match while it is on; clearing it folds them again. The foot line says how many tickets show and how many sections are folded. A single status has nothing to fold.
- **Restart it** on a row: the ticket leaves Escalated for the status it goes back to. It finishes even if another status is chosen while it runs, and its result shows there (move 22391). Both counts change, one line at the top of Escalated, only the latest (move 22392), says where it went and when, its row there says the same, and the next late step opens. The line goes when the list reloads. A late ticket still reads late; only the late step goes: moves 22223 and 22354. An answer from the CEO does the same.
- "Late by N days" uses the ticket's own due date, in words under Due. "Late step" means a step ran out of time with no question open; no filter, count or clock reads that label. A step's own overrun reads "N hours over": moves 22223, 22274.
- The line under the title says who a ticket waits for: moves 22217, 22274.
- An escalated ticket's stored status stays Escalated: move 22223. After Jason answers it is Escalated "until the CEO's work runs", and says so beside the status; so on the list it moves from Pending to Escalated. The Status filter holds what the top row doesn't: "Pending: waiting for Jason" (moves 22183 (5), 22186 (7)), Closed, and Open and closed, which is grouped by status too.
- Each column's heading holds its sort and filter, and stays in view at 1280: move 22183 (3). Status has only its filter, because the statuses always run in 0184 §2's order.
- Pause: the Project Manager or Jason directs it, and only a release starts or stops it; its tasks read Queued, held by the pause: 0184 §1's note.

**Create ticket** (move 22301, Tier IV)
- For staff logins only. Every active staff login may use it, as its own permission. A login without it sees the button off, with the reason (`new-staff`).
- Under the statuses at 1280, in the bottom bar at 390. The form opens in place; ×, Esc, Cancel and an empty part of the page close it. Controls on the list keep working while it is open.
- **Asked:** what it is about (255 characters at most) and what you need, both with spell check (R25). **Optional:** files, through the one uploader, with the types and limit of today's New ticket (R31); category, area, priority; about a member.
- Categories carry their meaning, shortened from 0184 §1's note; the chosen one's meaning stays under the box. Area is typed to find: the admin's modules and pages, from `app/admin/manifests.php`; only a name from the list counts. Due dates follow `SupportQueue::DUE_DAYS`: Urgent 1 day, Due 3, Routine 7. Critical isn't offered: the Project Manager sets it, on evidence.
- Anything left at Not sure is flagged for the Project Manager to confirm. Until then the ticket holds a provisional value, and the form, the ticket and the list say so: category Request, priority Routine, due in 7 days, in Routine's place on the list. Area stays blank.
- **About a member:** Not sure (where it starts), No, a member picked from accounts, or "A member, but I can't find them". Not sure puts "Whether it's about a member" under Still to confirm; No clears it. The last two restrict the ticket.
- A line above Create ticket always says who will see it.
- **Set by code, never asked:** number, dates, sender, status Incoming, channel (Staff, or Founder when Jason is signed in), tier, first tasks and who can see it. The form never makes a Tier V ticket.
- A member is picked from accounts, never typed: on the built page by searching, here from a list of one example. The ticket is restricted from its first save, and nothing is sent to the member.
- **The maker of a restricted ticket** always sees what they sent (subject, request, files) with its number, status and owner, and nothing added after: no thread, tasks or results. Holding one of its tasks makes them a working role, who reads it all: move 22313 (`new-made-member`, `new-made-list-member`). Everyone else outside it sees what `x-private` shows.
- Files follow the ticket's own rule on who can see it.
- The form gets a one-time key when it opens, and its draft keeps that key. Sending the same form again finds the ticket already made; a new form makes a new ticket.
- **After a send with no answer,** closing the form and opening it again shows "We can't tell if your ticket was created" with Look now, never a plain draft. Once the ticket is found, the draft is dropped, and Create ticket opens an empty form (`new-unknown`).
- Opening and closing the form keeps the login, status, search, filters, page, open row and place on the list.
- A test login makes a test ticket: move 22301.
- Nobody approves a ticket's entry. Its page shows its number, what was chosen, what is still to confirm, what was set, and its first three tasks, from its category's playbook, which run when its turn comes. With no category yet, they are the Request's.
- The Project Manager sees first what only they can settle (`new-made-pm`). It stays in Incoming until it is picked up; it isn't Escalated, and asks nobody a question (moves 22354, 22358). Two answers given quickly are both kept.
- Its words are a draft like any other. About a member, they are kept only until the tab closes. Choosing a member removes the copy already on the device.

**Answers**
- Review, Decide and Done are marks only; they approve nothing, and make no thread line: move 22186 (1).
- Changes from Jason make exactly one CEO task with the words as typed; the revised draft comes back as a new question: move 22186 (2).
- Only Jason's own answer, signed in as himself, approves. Words passed on are kept as a note: 0184's #2445 note.
- **"Why it's yours" says where that came from**, taken from the record: which line asks for it, who wrote that and when. Jason can then see when something was made his by mistake: queue move 22191.
- A wait on Jason never closes by time: move 22199. His ticket says once "This ticket is N days late. You were asked <when>.": move 22274.
- A newer answer replaces the last one until the work starts (Change my answer: `t5-approved`, `t7-answered`); there is no Undo for an answer yet, and the page says so: 0184.
- Ask again and Withdraw the question work for the CEO, the Project Manager and the Founder, inside the task, away from the answer: move 21931 (1).

**Drafts** (moves 22268 and 22274; the stricter limits of 22274 hold; R26)
- One draft per login, ticket and box, on that device only, never in an address or a log, and never for passwords, one-time secrets or payment details.
- After sign-out the words are hidden until the same person signs in. On a restricted ticket, sign-out hides everything but its number and Sign in. They go when sent, thrown away, when the ticket closes, or after 7 days.
- Replies to members, and Record on a member's ticket, are kept only until the tab closes.
- A form closed with Esc or Cancel keeps its words, says so when it opens again, and offers Throw it away (`t6-running`, Escalate).

**Actions**
- **Every action follows one pattern:** the button goes off and says it is sending; then done, with what changed; failed, with "Nothing changed" and Try again; or, after 20 seconds, not known, with Look now before any second try. It is drawn on Run checks (`action-*`) and answers in place on every other live button: R23, R24, R26.
- **When an action succeeds, everything that spoke of the old state changes with it:** the line, status, badge, tasks, count, buttons and thread. The mockup does this on every action that shows a result.
- **Not known always ends the same way:** Look now, then "It isn't there", which tries again. Until then the action is off, and says why.
- **An unsaved change:** Save works only after one, and a line says what isn't saved. Leaving asks: save and leave, leave without saving, or stay. If someone else changed the same field, choose theirs or yours; neither wins by itself: R15, R24.
- A greyed action stays in reach of the keyboard and says why when pressed: 0109, R23.
- Undo on the title: whoever may use its pencil: move 22186 (4). On a tier or on who can see a ticket: the Project Manager or the Founder. On a withdrawn question: also the CEO. On others: any role that can act on the ticket: move 21931, 0184 §2.
- A stopped task is tried once more; then it stops and asks the Project Manager one question: 0184's note of 2026-12-23.
- Restart it sends a ticket back at once to where it was; only its tasks wait for the turn: 0184 §2, move 22223.
- Asking for a role goes to the CIO as a ticket: 0180's note (6).
- A reply that waits for the member reminds them after 2 days, and closes the ticket after 7 with no answer: 0184 §2.
- A resolved ticket closes when the requester confirms, or after 3 days; it opens again if the same problem is reported: 0184 §2.
- A withdrawn task leaves both numbers; an answered question counts as done: move 22183 (8).
- The title is given at intake, or else is the Subject's first sentence cut at a word; the pencil changes it with a reason, and the Subject stays as the record: move 22186 (4).
- A reply the check holds back is edited, then sent; there is no way past the check: move 22274.
- Only the ticket page goes without the command strip: move 22186 (6). Times show their zone: R27.

**Who can see a ticket** (moves 22279 and 22285, Tier IV)
- Code sets it; nobody types it. A ticket that involves a member is restricted; every other ticket is open to staff. Details says which in one line.
- By itself it can only narrow. Narrowing: code, or any role working the ticket. Widening: only the Project Manager and the Founder, with a cited reason and Undo: move 22285 (`x-ticket`; `t5-review` has the pencil for Jason).
- On the list, a private ticket sits last in its status for those other staff, whatever its priority and whichever way a column sorts (move 22386), and is counted as "private" in the line above.
- A restricted ticket shows in full to the roles holding its tasks, its owner, the Project Manager, the Founder and the role named for its category. Other staff see its number, status and owner, and one sentence (`x-private`, `list-filter`).
- For those other staff the same holds in search results, Linked tickets, likely duplicates, the tickets behind each count, and Now and Next above the list: the number stands in for the title.
- For other staff, search, filters and sorting use only a private ticket's number, status and owner. Hidden words and fields never match.
- Before sign-in, a ticket link shows nothing about the ticket.

## Not drawn
**Buttons.** On press these say "Not drawn: opens in place like Reply", and what they are:
- `Open ticket`: a ticket this mockup only lists.
- `Find a ticket to link`
- `Add files`: the site's one uploader, with the Gallery.
- `Review and answer`, `Answer the next one`: the second example ticket.
- `2`, `3`, `4`, `5` and `›`: Incoming's other pages.

**Links that lead nowhere here.** The titles of tickets this mockup only lists:
`Keep the tier badge accurate; time alone never raises it`, `Draw the queue list and ticket page mockup`, `Short titles, and the title opens the ticket`, `Show a progress wheel while a ticket's work is running`,
`Fix the release path`, `Move the Project Manager's sorting and planning to the site's batch service`, `Send pages the check can't read to an auditor`, `Don't repeat a check until something changes`,
`Run the final test's judging step on the site's batch service`, `Keep broken queue files off main`, `Build the queue list and ticket page as approved`, `Move the old Work queue over, ten tickets at a time`,
`Closed Work tickets don't wake the tasks that follow them`, `Open a ticket for the playbook fix`, `Fix four gaps in support intake`, `Eight session checks fail on the live code`,
`A "changes" row in design review looks like "to come"`, `Installing the test browser can use up the live read's time`, `A claim on one function must not allow edits to others`, `Release approved builds without a person`,
`Example: a second ticket with a question for you`, `Example: a question about a member's account`, and the sixteen example titles in Incoming.

**Links that leave the mockup:** `Email the team`, `the document`, `the data file`.

**The admin around the page**, as on live and not drawn: `Back` in the module bar, and the ten modules: `1. Dashboard & Pulse`, `2. Get Local 360°`, `3. Let's Explore 360°`, `4. Market 360°`,
`5. Social 360°`, `6. Sales & Growth`, `7. White Glove Concierge`, `8. Back-Office`, `9. Insights & Research`, `10. System Configuration`.

Kept from live, and where each opens:
- Merge a duplicate, with its Undo, and add one task to several tickets: in Linked tickets, under Find a ticket to link, on the tickets ticked there.
- "They replied to us": on a ticket waiting for a reply, as "They replied another way" (`x-reply-sent`).
- The change to "Finished when": beside its heading. Withdraw a task, and mark one done with its proof: in the task's own fold.
- The admin's search, shortcuts and module menu are the live ones, drawn closed; the live bar's row of quick icons is left out.

## Each role's Musts (`review-notes-v1.md`)
| Role | Must | What was done |
|---|---|---|
| UI/UX | 1 | The badge is beside the title at 1280 and the number at 390, with its words |
| UI/UX | 2 | Rows are 58 px, or 66 with a title on two lines, and the number takes two lines; `check.mjs` counts at least 8 with the status headings (move 22354) |
| UI/UX | 3 | `t6-leave` |
| UI/UX | 4 | `list-escalated`, `list-status-none`, and the rules above (move 22354) |
| Cognitive load | 1, 3 | On Decide, the question, what isn't finished, both choices and the undo line are on the phone's first screen |
| Cognitive load | 2 | `t5-review` in the ruled order, the playbooks in one closed fold |
| Cognitive load | 4 | One line: the ticket's days late, and when Jason was asked |
| Editorial | 1 | "What was asked" is the stored text; the summary is labelled "In short" |
| Editorial | 2 | `t4-late`, after Restart it, says no task is left, and to add the next one |
| Editorial | 3 | The thread always shows starts, stops and escalations |
| Editorial | 4 | "Late step: no question is open." |
| Editorial | 5 | "What changes if you approve", in the CEO's words |
| Content editor | 1 | "1218-00001" on the phone; sentences name tickets by title |
| Content editor | 2 | "Late step", as ruled |
| Content editor | 3 | An empty Change box can't be sent, and says why |
| Content editor | 4, 5 | The approval's words, and F7's, as given |
| Staff views | 1, 2 | Every status is a button with its count, and nothing mixes them (move 22354); a row's fold shows its last event and time |
| Staff views | 3 | "Late step", with "You restart it" for the Project Manager |
| Staff views | 4 | `t7-answer-chosen`, `t7-answer-other`, `t7-answered`; "No recommendation was given." |
| Founder's view | 1 | Step names run full width on the phone, with who and how long beneath |
| Founder's view | 2, 3 | Both choices clear the bar; what isn't finished is above them, linked to Review |
| Release & QA | 1, 2 | `t5-fail-unknown` offers only Look now, then send again; `t5-sending` |
| Release & QA | 3, 4 | `action-*`; `t6-changed-by-other`, `t6-save-conflict` |
| Release & QA | 5 | "Rare states" above |
| Privacy | 1 | Reply and Record are drawn written, with their buttons working |
| Privacy | 2 | Reply sent, reply not sent, and note kept are drawn |
| Privacy | 3 | Each reply and note on the thread says who saw it |
| Privacy | 4 | `x-private`, and its row in `list-filter` |
| Privacy | 5 | Drafts follow the limits above, with "Throw it away" beside them |

`adr-review.md`, 1 to 16: all done in the states each names; 17 is ruled by moves 22268 and 22274.

## The check
`node design/mockups/2487/check.mjs` compares this table, the page and `shots/`, presses every live control, and uses `tools/page-audit/design-rules.mjs` for contrast and emoji. It also follows the main paths, and checks what the page says after each.
`result.json` holds the last full pass and the files it was run on. `--self` puts one fault at a time into a copy of the page, and each must be reported.

`shots.py` keeps the shots to 256 colours each, and compares them with what the page draws now. `manifest.json` holds each file's SHA-256, and the mockup's move on the ticket carries its own, so what was reviewed is what is here.
