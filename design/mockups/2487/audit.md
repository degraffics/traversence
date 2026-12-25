# #2487: the open audit of the support queue (2026-12-25)

Asked for by Jason, as recorded in move 22189. Eight auditors used the list and the ticket page at 1280 and 390, each alone and without the
earlier fault list: the seven named roles, plus the Founder's view as its own auditor. Seven of their reports are in `findings/`. The Privacy &
0066 Guards' report goes to the Project Manager directly; only what changes these two pages is here (P1, P2).

**What they used:** live's own text (list; tickets 1, 2, 4, 5, 6, 7, 11, 13), the code (mirror b550188), and the live code's pages run locally with
live's words, so they could click. Not covered: a customer's ticket (none exists), a Tier V question, a real send, real success messages.
**"By"** counts the auditors, of the seven in `findings/`, who raised it. **Checked** means the review lead reproduced or read it as well.

## The answer in one paragraph

The pages hold nearly everything and say almost nothing. Neither tells you what needs you, who must act next, or how late it is, so
people piece it together from fields, tasks and a log. All seven asked for the same thing in their own words: **one plain line saying
where a ticket stands and who acts next**, under a real title, on the list and at the top of the ticket. For Jason that line becomes the
decision itself, answered where it is shown.

## Ranked findings

### Blocks the work
| # | Finding | By | Evidence | Improve |
|---|---|---|---|---|
| A1 | **Nothing says where a ticket stands or who acts next.** | 7 | 12 of live's first 25 rows say only "Escalated". Assigned is the owner, not who must act. Ticket 6's running task is under six done ones. | A "now" line worked out on each load: what is happening, who it waits on, since when, what's next. On the row and at the top of the ticket. The list opens on "needs you" counts. |
| A2 | **You can't tell tickets apart.** Subjects are pasted requests. | 7 | At 1280 Subject is 128 px (Status 277, Ticket # 227): about ten letters. *Checked.* Subjects are cut at a set length (`SupportIntake.php:114`), so 4 of 25 end mid-word or mid-sentence. | A short title (ruled: move 22186, item 4). Subject is the widest column, on two lines. Sentence case. |
| A3 | **Jason can't decide from his brief.** | 5 | Ticket 5 asks him to approve two files. No link to either, no summary, no recommendation, no choices, one empty box. *Checked: 0 links.* 0184 §5 already requires the options, a recommendation and buttons. | The whole decision on the ticket: what it is and why it's his, what he'd be approving, the recommendation, Approve or Change something. |
| A4 | **Late looks on time.** | 7 | The first ten open rows were due 12/19 or 12/20 and look like any other. No "late" anywhere on the list. *Checked.* 0184 §2: "shown late". | "6 days late" in words beside Due, on both pages, and a Late view. |
| A5 | **An escalation doesn't show its question or offer an answer.** | 3 | Tickets 1, 4, 7 and 11 give only a clock line. The person asked has no Answer button. | Jason's box for every role: the question, who answers, by when, Answer. With no question open, say it is late and who restarts it. |
| A6 | **Your work can be lost, or done twice.** | 3 | A typed ruling is gone after pressing Diagnostic. No warning on leaving. A second press half a second later sent the task again. | Keep drafts and restore them. Results stay on the page, with no reload. One press, one action. |
| A7 | **The keyboard can't reach either page's content at 1280.** | 2 | The admin search opens on focus and traps Tab. *Checked: 150 Tabs, none inside the page.* | Open search on typing, click or Ctrl K. Add "Skip to content". The header is shared, so it has its own ticket: move 22218. |
| A8 | **Waiting lines are frozen.** | 1 | "120 minutes in Escalated, 120 allowed" is the moment the limit passed, shown as now. *Checked in live's text on 1, 4, 7, 11.* | Worked out on each load (A1). |

### Slows the work, or costs trust
| # | Finding | By | Evidence | Improve |
|---|---|---|---|---|
| B1 | **The page argues with itself.** | 5 | Ticket 5's task is "never sent to Jason", beside a box asking Jason; the badge says IV; an earlier ruling says "no Decision Brief to Jason". | Name the person from the ticket's present state. "Why this is yours" in one line. |
| B2 | **The thread is a machine log.** | 5 | "Applied (agent, session_01…): task_withdraw: task #452". One event makes three lines. Show all takes ticket 5 past 10,000 px. | Open on decisions, replies and status changes; "System steps" as a switch; one plain line per event, roles only, the raw line in its fold. |
| B3 | **The title doesn't open the ticket.** | 5 | Only the number does: 97 × 15 px on the phone, and clipped on ticket 5's row. | The title is the link (0058 §11; #2330). |
| B4 | **The buttons shown are the ones you can't use.** | 5 | On the phone, greyed Save and Mark done fill the bar; what works is behind ⋯. The reasons are hover titles. | The bar carries the one action that applies now. A greyed action says why when tapped. |
| B5 | **Priority is off the screen at 1280.** | 5 | The list is 1398 px wide on live. | All columns fit. |
| B6 | **His box explains the machine.** | 4 | The page's own address, "A reply to an email moves nothing", why Status is greyed, the queue's turn. | The question, the choices, and what happens after he answers. |
| B7 | **The emailed link hides the question.** | 1 | `#st-wait` lands at 0 px, under the fixed header, at both widths. *Checked.* | An offset for the header. |
| B8 | **Labels assume you know the system.** | 4 | Diagnostic, Verify now, Record ruling, Done-when, No-go. | Plain labels; say what a press will do. |
| B9 | **Counts don't add up.** | 3 | Ticket 2 is Resolved at "29/46 complete". | Ruled: withdrawn tasks leave both numbers (move 22183, item 8). |
| B10 | **Requests are cut mid-word with no sign.** | 2 | Five of eight tickets stop at 400 characters. *Likely cause: `queue.py:159` trims "what" and "why" to 400.* | Keep the whole request; until then, say it is cut and link the original. Ticketed: move 22219. |
| B11 | **You can't see what changed, or that work is moving.** | 2 | Last activity shows only in an opened row. | Last activity on the row; a Since yesterday view; one line of facts for Jason. |
| B12 | **A paused queue looks like a working one.** | 1 | One ticket at a time has the turn; the list doesn't say so. | One line above the list: which ticket has the turn, and what's next. |
| B13 | **A stray task on real tickets.** | 1 | Tickets 1 and 11 carry a failed "the crawler assigns only Open hubs", a playbook's example. *Checked in live's text.* | Withdraw both, and fix the playbook step. Ticketed: move 22220. |
| B14 | **Failures mislead.** | 1 | A server error reads "The connection dropped. Try again." | Not sent; not known; signed out; our fault. Each with its next step. |
| B15 | **Changing a subject keeps no old value.** | 1 | The thread says only "Subject changed" (code read). | Old and new, with Undo. |
| B16 | **Nothing found that tells Jason a wait has started.** | 1 | No such send in `SupportQueue.php`, `SupportRun.php` or `FounderMail.php`; #2456 is building the reminder. | Check with #2456 first. |

### Annoys
| # | Finding | By | Improve |
|---|---|---|---|
| C1 | Related tickets lists 59, by shared area or category. | 4 | Linked and likely duplicates only; the rest by search. |
| C2 | On the phone, the bar covers Related at the page's end. *Checked: 776–812 px, bar from 783.* | 1 | Space under the page equal to the bar. |
| C3 | Status, Priority and Tier show twice at 1280. | 4 | Once each. |
| C4 | Capitals; every ticket's heading and tab say "Support ticket". | 4 | Sentence case; the title as heading and tab. |
| C5 | Esc doesn't close the page's panels (R24). | 1 | Count only open dialogs. |
| C6 | A filter with no match says two things and hides the filters. | 1 | One line naming the filter; filters stay. |
| C7 | The phone filter is an eight-field form. | 1 | One search and the main views first; the rest under More filters. |

### From the Privacy & 0066 Guards
| # | Change to these pages |
|---|---|
| P1 | Staff who can't act on a ticket see its actions greyed with the reason, before they write anything. |
| P2 | Replying and recording what someone wrote are two separate actions, each saying who will see it. |

## Keep
Jason's box and its first line; only his own login answers; his words kept when a send fails. The phone's cards. Rows that open in place. Badges
that differ by shape. Critical first. Greyed actions with reasons. Undo. Done-when beside the request. Evidence in each task.

## Where the auditors want more than is set (each needs a ruling, or stays out)
1. **Drop Category, Date or both from the list** (5 of 7). Jason's wireframe has all eight columns. *Lead's recommendation: keep all eight and make them fit; put "Waiting on" under Assigned, "late" under Due and last activity under Date. No ruling needed that way. The Project Manager agrees: move 22217.*
2. **Suggest a change to 0184 §2:** an escalation carries its question, or shows as late instead. *With the CTO (Tier IV).*
3. **Suggest a change to 0184:** plain words on the page for "Done-when" and "No-go", the record keeping its own. *Ruled yes: move 22217.*
4. **Suggest a change to table-standard §4:** counted views above the list (Needs me, Late, Running now, Since yesterday, All open). *Ruled yes: move 22217.*
5. **Fields that save themselves**, with Undo, in place of Save. Save is in Jason's wireframe. *Lead's recommendation: keep Save, shown as usable only after a change.*

## Cross-check with the earlier list (made only after the ranking above)
| Earlier | Found again? | Now |
|---|---|---|
| F1 #2484, the brief as steps, not links | Yes, A3 and B6 | Wider: the content is missing as well as the steps. |
| F2 #2476, the list too wide | Yes, B5 and A2 | Confirmed. The bigger harm is Subject's 128 px. |
| F3 #2446, the ticket page too wide with folds open | **Missed** | Not reproduced on tickets 5 and 6 (1280 with every fold open). It was reported on ticket 2, which wasn't in the local pages. Stays: the mockup and its check open every fold on a long ticket. |
| F4 #2438, folded text the live read can't see | **Missed** | A tool's fault, not the page's. Stays on its own ticket. |
| F5 #2433, greyed reasons, 26 px Undo, code words | Reasons and code words: yes, B4 and B2. Undo's size: **missed** | Undo measured at 26 px. Stays. |
| F6, ticket 5's confusing task rows | Yes, B1 and B8 | Confirmed. |
| F7 #2482, three wordings | **Not met** | They show only with a Tier V question, which no ticket has now. Stays, for the content editor. |
| F8 #2330, short titles, the title opens the ticket | Yes, A2 and B3 | Confirmed as a top need. |

**New, and not on the earlier list:** A1, A4 to A8, B7, B10 to B16, C1 to C7, P1, P2. **Nothing on the earlier list stopped mattering.**
