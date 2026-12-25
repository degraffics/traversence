# #2487: ADR check (Planning), 2026-12-25

**Go.** Nothing set forbids the review. Read: the records, queue moves 21780–22179, the live mirror's code and FAQ; not live. "Item n" is 0184's note of 2026-12-25 (#2445); § alone in part 3 is table-standard.

**Three corrections to the premises**
- **The wait does close by time.** Requester reply is "closed with a note at 7" days (0184 §2); item 6 gives this wait's reminder to #2456 and its close to #2460 (due 2026-12-31). What is set is "never auto-approved". Until each is live, "No word of a reminder or a closing date" (move 21976).
- **Whose words F1 is.** Jason's are the quoted sentence ("Working link vs review/approve process…"). The four steps, "marked done" and "one press" are the session's reading of it, recorded in 22166 as "the ruling for this ticket".
- **F7's first and third lines are proposed words, not live ones.** Live says "Task #n, the CEO asks: …" and "No task is made: the answer is its Run, a change or its withdrawal."

## 1. Jason answers a brief

| Behaviour | Set by | Must keep / free |
|---|---|---|
| Content | 0184 §5: "a fixed four-part format enforced by code (area or rule; options and trade-offs; recommendation; Jason's choices as buttons), answered by a button". Not enforced yet: #2452 | **Keep** all four parts: part 1 in step 1, parts 2–3 in step 3, part 4 in step 4. Step 2 (evidence) is added |
| Guided steps | R23 (playbook): "finished steps fold to a line with Edit, one "next" button"; "No accounting-only buttons" | **Keep:** Next completes a step; no separate "mark done". **Free:** the look |
| Step marks | No rule against them. Live box: "What it asks isn't approved until you record your answer here" | **Keep:** a mark approves nothing, ends no wait, moves no status. Where it is stored: open 1 |
| One press, no typing | §5 "answered by a button". Code refuses only an empty answer; CTO 21931: "any words are enough" | **Yes, allowed.** The press records its choice as his answer. Record ruling stays for his own words |
| Asking for changes | 22166: "approve, or name what to change". Code keeps what he types "as typed" and "never reads yes or no from it" | **Yes.** On a brief, the CEO's task runs with his words. On a Tier V question: open 2 |
| Who answers | Item 3: "Only a ruling recorded on the ticket from his own login answers it" | **Keep**, server-checked. #2481: the test Founder can record one today, so testers never press it |
| Email reply | Item 3: words passed on "and a reply to an email are kept as a record and approve nothing" | **Keep** the statement and the full link (R21) |
| Several asks | Item 3: "one brief at a time"; 21976: "nothing preselected"; a Tier V question can wait beside a brief | **Keep** a chooser first, then steps for the one chosen |
| "Moves the ticket on" | Item 3: the task runs "when the ticket's turn comes" | **Keep** true: say now, or when its turn comes; name what still waits |
| Changing his answer | Item 3: "His newer answer replaces the older one for work that hasn't started"; Undo refused "until #2460" | **Keep:** say beside the button that it can't be undone yet, and how to change it |
| Opening words | R20: "Decision (nothing changes on the site yet)…" or "Release (…)" | **Keep** in step 1. Live strips the Decision opening (`founderQuote`) |
| Links | R21; 22166: "only a fallback inside a step" | **Keep** one for each item |

## 2. Who sees what

| Behaviour | Set by | Must keep / free |
|---|---|---|
| Same page, two readers | #2445 build list 1: staff read "This ticket waits for Jason's answer…" | **Keep** both meanings, and the form's note that words staff pass on aren't his approval. Staff read the brief, its choices greyed with the reason |
| Run, Withdraw on a waiting brief | 21931: "the CEO, the Project Manager and the Founder"; not built, with #2460 | **Keep** for those |
| Status while waiting | Item 4 refuses "The action is done" | **Keep** greyed with its reason |

## 3. The list

| Behaviour | Set by | Must keep / free |
|---|---|---|
| Columns | Wireframe README: "Ticket #, Subject, Category, Assigned, Status, Date, Due, and a priority badge"; v3 | **Keep** all eight at 1280. Dropping one: R3. Folding: only "where every row is empty" (table-standard §3); a **Columns** chooser is allowed (§9) |
| Fit at 1280 | #2476's Done-when (R17 names only 390); §5: "two lines only for a sub-line" | **Free:** status over its Pending kind on two lines, narrower cells. Sticky columns: nothing set, none needed |
| Header controls | Wireframe: "Every column has a filter and sort control"; §4: "Filters are one dropdown button above the table… not controls in the header" | These conflict. Live has both. Open 3 |
| Headers' case | §4 "sentence case"; v3 draws capitals | Open 3 |
| Active filters | §4 note (Jason, 2026-11-20): "only active filters show, as tags with ×" (Pulse) | **Free:** named tags for "Filtered: Clear all filters" |
| Default filter | Code (20669) | **Keep** Open = not Resolved or Closed; merged ones unlisted |
| Default order | 0184 §1: "Critical first, then highest tier first"; ties by due, then oldest | **Keep**; the queue's turn follows it |
| Status words | 0184 §2's nine; Pending names its kind | **Keep** the words |
| Badge | 0184 §1: "Priority… plus tier I–V, e.g. "Critical III""; table-standard §2: "never colour alone" | **Keep** shape, numeral and words |
| Titles and fold | #2330, Jason: "Make clicking title open ticket. Also we need short titles vs subject descriptions. Also to much text, simple, clean, and well formatted display to deliver enough info to understand with more info available is desired." | **Keep:** the title opens the ticket; the ▾ still opens in place, one at a time (§6). #2330's Done-when: status, tier, due, owner, one next step "of at most ~20 words", the rest behind More. The title's source: open 4 |
| Paging | §9: count, "Show 10 / 25 / 50 / 100", page bar, from the server | **Keep** |
| Waiting for me | Nothing set here; Pulse has saved views ("Needs me now") | Open 5 |

## 4. The ticket page

| Behaviour | Set by | Must keep / free |
|---|---|---|
| Fields | Design doc, "The ticket page": "ticket #, sent by, channel, category, area, assigned, status, date, due and badge"; #2263 added Tier and Done-when | **Keep** each once; repeats may go |
| Order | Wireframe: Details left; request, tasks, Respond/Save/Mark Done, thread | **Keep** the parts, folding. **Free:** what runs now first; the brief on top |
| Ticket number | Support-step5-r5f hand-off (Jason's "Redundancy"): "the number appears exactly once above Change status" | **Keep** |
| Command strip | 0129/R15 want it; the wireframe has none. A suggested change was made; I found no ruling | Open 6 |
| Capitals | No site rule for panel headings; v3 draws them | **Free:** sentence case, above all for the subject |
| Greyed, not hidden | 0109: "greyed out, with the reason"; playbook: "never silently hidden". ("never hidden" is the code comment's, not R23's) | **Keep** Diagnostic, Escalate, Status, Priority, Add a task, Record ruling, Respond, Save, Mark Done, Verify now, Withdraw, Run. ⋯ may hold them |
| Reason on tap | #2433; table-standard's test: the reason shown "under it" | **Keep:** visible on a tap, at both widths |
| Undo | R23: only for actions; #2433: "at least 30px"; the phone bar is 44px | **Keep** on its thread line |
| Task columns | Wireframe: checkbox, timestamp and task, agent, status; #2404 adds #N | **Keep** the data; time and agent may go in a sub-line |
| Task states | 0184 note 2026-12-23: "Queued (with its reason), Running…, Done, No-go, Withdrawn" | **Keep** stored states. "Waiting" isn't one: open 7 |
| RUN on an asked task | FAQ 0080: the wait ends "if the brief is run again…; neither is his approval"; #2457 wants Run in each stopped task's phone menu | **Keep** it reachable. **Free:** in ▾ or ⋯, never beside the question as if it answers it |
| n/m complete | Design doc: "a count of how many are complete". `taskCounts` (Mark Done) already leaves Withdrawn out; the heading doesn't | Count rule: open 8 |
| Thread lines | Blueprint: "every status change, action, reply and ruling, timestamped, with its agent" | **Keep** every line. **Free:** plain words, word-boundary cuts, grouping repeats |
| Who a line is by | FAQ 0090: "It names the role the session acted as and the session" | **Keep** both. **Free:** role on the line, session id in its fold |
| Times | R27; FAQ 0100: "Each time on it names its zone, in one form" | **Keep** |

## 5. F7's wordings (#2482, content editor)

| Line | Set by | Must keep / free |
|---|---|---|
| "The Tier V question (task #n), the CEO asks: …" | 0180: "Founder ruling" beside Tier 5 on every surface | **Free**, if a question and a brief stay told apart |
| Tier V already answered, a brief still open | Build list 2 and 5: "Task #{n} still needs your answer"; "You have answered this. A new answer replaces it." | **Free**, saying both facts |
| "No task is made: Jason answers it on his own login." | 22058: "Run isn't his answer" | **Free**; must not offer Run as his answer |

## Open

1. **Suggest a change to 0184 §5:** step marks are kept for his view only, never as a thread line or ruling. Tier IV (CTO). *Yes.*
2. **Suggest a change to 0184's #2445 note, item 3** ("His ruling on a Tier V question closes that question"): when he names changes, code adds one CEO task carrying his words; the revised brief is a new question. Today that answer closes the question with no task to run. Tier IV (CTO), after the Prior Ruling Check. *Yes.*
3. **Suggest a change to table-standard §4, for this list:** header sort and filter stay (Jason's wireframe is newer), in sentence case. Tier II (PM). *Yes.*
4. **Suggest a change to 0184 §1:** add a short Title beside Subject. It carries out #2330. Tier IV (CTO). *Yes:* given at intake, else the first sentence cut at a word; ✎ edits it; no paid AI (R36).
5. **Suggest a change to table-standard §4:** "Waiting for me" as a choice in the filter. Tier II (PM). *Yes, for Jason only;* staff get "Waiting for Jason", since Assigned by lane isn't settled (0184 §7).
6. **Suggest a change to 0129:** this page keeps the wireframe's layout. Tier IV. *Yes; record it.*
7. **Suggest a change to 0184's note of 2026-12-23:** a waiting brief's chip reads "Waiting for Jason"; the stored state stays No-go. Tier IV (CTO). *Yes.*
8. **Suggest a change to the design doc's task count:** withdrawn tasks leave both numbers; answered hand-offs count, and the fold says so. Tier II (PM). *Yes.*

None needs Jason if its Prior Ruling Check passes (0180 §3); one that fails is Tier V.

## Tickets

F1 #2484 (format: #2452) · F2 #2476 · F3 #2446 · F4 #2438 · F5 #2433 · F6 none found (near: #2457, #2404) · F7 #2482. Also fold in #2330.
