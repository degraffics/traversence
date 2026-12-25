# #2487: design review of the support queue list and ticket page (brief for every role)

Jason, 2026-12-25: "yes start the design review". Pages: `/admin/dashboard/support` and `/admin/dashboard/support/<id>`, at 1280 and
390. Start from what people do there: find a ticket, see where it stands, act on its next step, answer a Founder brief.
No code changes in this ticket: a mockup, its reviews, then the build split into releases, each its own ticket.

## Sources
- Jason's wireframes `design/support-queue-wireframes/`; mockup v3 `design/support-queue-mockup.html` (approved 2026-12-18).
- Live code: `traverse-3way-sync/sync-app/admin/support-console.php`, `support-ticket-console.php`, `sync-app/lib/SupportQueue.php`, `SupportRun.php`.
- Standards: `brand.md`, `design/css-theme-brand.md`, `design/table-standard.md`, `decisions/0058` §11, `decisions/0184`, CLAUDE.md R15, R17, R20, R23, R24, R26, R27.

## Faults to fold in
| # | Source | Fault |
|---|---|---|
| F1 | #2484 (format #2452), move 22166 (Jason) | A waiting brief is links and a long box. His ruling: "Working link vs review/approve process so I dont bounce around random pages but instead follow steps to complete the request and continue moving the ticket along." The ruling's reading, written by the session manager (not Jason's words): four steps on the ticket: 1 what's asked and why; 2 review each item in place (its content or summary inline, with evidence and checks); 3 the options and the recommendation; 4 approve, or name what to change, in one press. Each step is marked done as he goes; the last moves the ticket on. Links only as a fallback inside a step. |
| F2 | #2476, move 22147 | The list is 1398 wide at 1280 (status cell never wraps; a header's filter button ends at 1363). |
| F3 | #2446, move 21848 | The ticket page is 1404 wide at 1280 with every fold open, from the tasks table. |
| F4 | #2438, move 21818 | A folded thing's text can't be read by the live read (at 390 the ticket's Details and thread are folded). The tool's half is `live-read.yml`; the page's half is what a person sees while it is folded. |
| F5 | #2433, move 21792 | A greyed button's reason is only in its title (nothing on a tap); Undo is 26px high; lines show code words (`task_withdraw`) and cut words mid-word. |
| F6 | live, ticket 5; no ticket found (near #2457, #2404) | Task rows that confuse: "Answer the escalation: read the ticket's open question… · No-go · Question to Jason (via the CEO, Decision Brief, Tier 5) RUN · No-go". A question that was asked reads as a failure, with a Run button beside it. |
| F7 | #2482, move 22161 | Three wordings: "The Tier V question (task #n), the CEO asks: …"; the words for a Tier V question already answered while a brief is open; "No task is made: Jason answers it on his own login." |
| F8 | #2330 (Jason, quoted in adr-planning.md §3) | Short titles; the title opens the ticket; less text, more on demand. |

## Seen on live, 2026-12-25 ~10:55 UTC (tickets 5 and 6, as the test Founder and the test Executive)
- **List:** 131 tickets at 1280. Subjects are whole paragraphs cut mid-word ("…each an ordered list of tasks (…) with: acti"), so nothing can be found by eye. The first words after the title are "Filtered: Clear all filters", which doesn't say what is filtered. "Critical IV" on nearly every top row.
- **Ticket 5 (waits for Jason), 390, in order:** number, badge and status; Change status, Diagnostic; Details; Related tickets (59); Priority; then the waiting box in seven lines (the question, "Answer on this page, with Record ruling…", "A reply to an email moves nothing. This page: <url>", "Status is greyed…"); Record ruling; the subject in capitals, cut mid-word; the request; Done-when; the tasks. The files he must approve are named in the question but shown nowhere.
- The same request is said three times: subject, request's first line, thread. Capitals make the long subject harder to read.
- "Resolution tasks (12/15 complete)" lists 7 rows; the other 8 sit in "Finished hand-offs (8: withdrawn or answered, kept for the record)", so the count and the list never agree. Ticket 6: 9/11, 7 rows and 4 hand-offs.
- "Confirm category and area" appears twice, both Done, both "Checked by code".
- Two Record ruling buttons on ticket 5 at 1280 (the box's and the row's), Status said three times.
- Ticket 6 (running): what is running now is the last of seven rows, under six done ones; its row has a call id ("call rel-st581-261225100858").
- Thread lines: "Applied (agent, session_01… (as Project Manager)): task_add: …", session ids as the agent, the same text three times in a row.
- The Founder and the Executive see the same page except the waiting box.
