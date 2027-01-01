# 0184: The support queue: a ticket is the request; development is one kind of task

Status: **accepted** (Jason, 2026-12-18, approving the concept in the Claude Doc "Support queue design"; its repo copy is
`claude-docs/support-queue-design.md`). Written under the session ordered in that doc's "Order of work", step 2: documents
only, nothing on the live site changes. Where this decision and an older rule differ, this one governs; each older rule it
replaces is marked "Replaced by 0184" in its own file, its text kept (R3).

ADR check (R3, R20), done first by `git grep` over `decisions/` and `faq.md`: no decision sets a support queue, a ticket
number format, a channel or category field, the nine statuses, the badge, claims as a task, or a direct upload route. 0102
covers roles and support access only. Everything below that is not marked "kept" is new.

Builds on, and keeps: **0180** (the five tiers, roster, money line), **0183** (tiers, guard rails §5, claims §6, capacity §4,
Delayed §4.5, escalation §7, learning §8; converted by its note of 2026-12-18), **0182** (the system runs the work; code
moves status), **0179** (publish authority), `claude-docs/ticket-blueprint.md` (the decision tree, kept).

## Decision

### 1. The queue and the fields

Every request lands in one **support queue**. A ticket is the request; its **status** shows where it stands. Building a change
is one kind of resolution task, beside replying, correcting data, changing a setting and getting a decision. The development
Work queue is converted into it (its tickets and data migrate; nothing is deleted).

| Field | Holds | Set by |
|---|---|---|
| Ticket # | `TRV-YYYYMMDD-NNNNN` | Code, at intake |
| Channel | Founder, Staff, Customer, Business, Audit, System, Agent | Code, at intake |
| Category | Issue, Request, Question, Correction, Account, Billing, Report, Decision, Alert | The channel or requester; confirmed in Diagnosing |
| Area | Admin module and section from `app/admin/manifests.php` | The page or source; confirmed in Diagnosing |
| Badge | Priority (Critical, Urgent, Due, Routine) plus tier I–V, e.g. "Critical III" | At intake; the tier rises on escalation |
| Status | One of the nine below | Code, on events |
| Assigned | The owning agent | Open (Jason works the queue himself at first) |
| Date / Due | Received; due by priority | Code |

A ticket can't enter without a category and an area. A channel whose category Diagnosing keeps correcting gets its intake form
or mapping fixed. A playbook is one per category. Priority keeps 0183's note of 2026-12-12 (§1) definitions; the tier is the
0180 tier of whoever holds authority, and escalation raises the numeral (Tier V is Jason). The queue sorts Critical first,
then highest tier first.

**Note, 2026-12-25 (#2426; Jason: "move forward one ticket at a time following how the process and success was achieved today while
replacing session work with real site work"; the CTO, queue move 21699; the ADR manager, move 21700; the text above is kept):** while the
support queue is paused, one ticket has the turn, and code passes it on.
1. *Order.* The queue list's own: Critical first, then Urgent, Due and Routine; within each, highest tier; ties go to the soonest due, then
   the oldest (0183 §3's Dispatch order).
   The next ticket is the first one that is open (not Resolved or Closed), not merged and not Pending.
2. *A turn ends* when its ticket is Resolved, Closed, merged or Pending. Escalated keeps it, Tier V included. When nothing can be picked, the
   turn stays where it is. A ticket that resumes or is reopened takes its place in the order again.
3. *The file is the switch, the row is the turn.* `app/data/support-paused.json` says whether the queue is paused and who starts; only a release
   changes it, on a recorded Founder or Project Manager direction, and changing it starts the turn again from its list. Whose turn it is now is the
   `support_turn` row (`SupportRun::advance`). An empty list is a full stop.
4. *By code only* (`SupportQueue::passTurn`): at the event that ends the turn or a release of the queue's own code going live, else on
   the clock's next run, never on staging. The next ticket is
   read again at once and its ready tasks run; both threads say so. No session picks the next ticket or edits the list to move it on.

**Note, 2026-12-25 (#2487, the support queue's design, approved as mockup version 5: move 22411, the Project Manager's approval 22429; the ADR manager, move 22381; the text above is kept):** what the design settled for the list, who can see a ticket and how staff make one. Quotes are Jason's own words; a reading is marked with whose it is.
1. *The list is the statuses* (Jason, move 22354): "should the top row show the queue's real statuses: Yes. Mine vs late should be tier and priority by status not separate filters which would commingle the queue wouldnt it?" The Design review lead's reading, recorded with it: the top row is §2's open statuses in order, each with its count, and All open. Inside each status, tickets are ordered by priority, then tier. No view mixes statuses (no Needs me, Mine, Late, Running now or Changed since yesterday). Resolved is set apart as done (#2263, move 20669). Every list opens on All open, grouped by status (the Project Manager, move 22358, which replaces 22274 point 4 and 22284).
2. *Each status section folds* (Jason, move 22402): "confirm each status section is collapsible?" Taken as his direction by the Design review lead: each section on All open folds and opens from its heading, with Fold all and Unfold all. A folded heading keeps its name, count and split. Folds last through a reload and are kept apart for each login. They hold only status names, never a ticket, a search or typed words. The build follows `design/mockups/2487/build-notes.md` where it differs from the drawing (22429).
3. *Who can see a ticket* (Tier IV, the CTO, moves 22279, 22285 and 22313):
   - Code sets each ticket's visibility, never typed: 'restricted' when it involves a member (its source is a member, or it names a member's account), else 'staff'. It's recomputed when the source or category changes, and on its own it only narrows.
   - A restricted ticket shows in full only to the roles holding its tasks, its owner, the Project Manager, the Founder and the role named for its category in `Access::can()`'s rules. Every other staff login sees its number, status and owner, with the agreed sentence.
   - Only the Project Manager and the Founder widen it: their own `Access::can()` action, a cited set_field with its reason and Undo. Code, or any role working the ticket, may narrow it.
   - The maker of a restricted ticket sees what they sent (subject, request, files) with its number, status and owner, and nothing added later: "You can see what you sent. The rest of this ticket is private to the people working on it."
   - The same rule holds in the list, search, the related-tickets panel, dashboards, exports and log lines. Restricted content never goes into a public record or repository.
4. *Create ticket, for staff* (Tier IV, the CTO, move 22301, on Jason's direction in move 22289). One new source, 'staff', is a staff login's form through `SupportIntake::receive`, its use its own `Access::can()` action.
   - *Asked:* the subject and request. *Optional:* files (R31), category, area and priority (Critical is the Project Manager's, on evidence). A field left alone is flagged 'needs mapping', never defaulted.
   - *Set by code:* the number, dates, channel, sent by, Incoming, the first tasks, visibility (item 3) and tier 1-4. Tier V comes only by escalation.
   - *About a member:* picked from accounts, never typed. It's restricted from its first save, the form says so before sending, and nothing is sent to the member.
   - *Sending twice:* a one-time key made when the form opens finds the same ticket, so a second send of the same form makes no second ticket.
   - Intake approves nothing. A member's own form is later, separate work.

**Note, 2026-12-18 (Tier IV decision, senior CEO, ticket #2263 r5t; PR #2762):** 0184 §1 names the nine categories but does not define them. The meanings for the other eight are adopted as written in [claude-docs/support-queue-playbooks.md](../claude-docs/support-queue-playbooks.md), "The other eight categories" (the old text above is kept; Issue is defined by its own playbook there). Each category's playbook is its meaning in practice. A change to a meaning is "Suggest a change to 0184 §1: …", decided by its tier (R3). The meanings, copied from that file:
- **Request:** The Direct upload ticket TRV-20261218-00002: send these files straight to live (0184 §6). The same playbook carries a setting change or a new capability.
- **Question:** A member or staff member asks how something works or what a rule is: the answer is cited from what is already set (R3, R20), never invented.
- **Correction:** A person's record is wrong (a listing's details, a profile field): corrected at the source, backed up, with Undo. Money records are Billing, not this.
- **Account:** Access, a role or a sign-in: a member can't sign in, a staff role needs granting, an account needs changing. Never a lock-out (R26).
- **Billing:** A charge, invoice, credit or refund question. Every refund waits for Jason's OK (0178); an admin only prepares it; no test moves real money (R29).
- **Report:** Something seen and reported (an audit or advocate finding, a staff note) that isn't yet a confirmed problem. Confirm it, then it becomes an Issue or Correction, or is closed with an explanation.
- **Decision:** A ticket whose result is a ruling. Tiers 3-4 decide in their lane; only a Founder ruling (Tier 5) goes to Jason, as a Decision Brief (R20). The ruling ends as the system's knowledge (R0).
- **Alert:** A system-raised notice (a guard rail trip, a drift or health finding). An alert from the environment escalates the ticket it affects and opens no new one (0184 §3); this playbook is for an alert with no such ticket.

### 2. Statuses

Only code changes a status, on the event, and each change writes a line to the thread (time, agent, reason). A ticket past its
time allowed is shown late and handled within its tier; **time alone never changes a tier** and never makes a ticket Tier V
(Jason, 2026-12-19, Work #2328; CEO ruling on TRV-20261219-00001, task #97, 2026-12-23). The tier badge always matches the ticket's real
condition; every tier change names who set it and why. *[Replaces "a ticket past its time allowed escalates one tier (0183 §7)"; 0183 §7's
time trigger is amended to match; text kept in git.]*

| Status | Leaves when (goes to) | Time allowed C / U / D / R |
|---|---|---|
| Incoming | An owner picks it up (Diagnosing) | 1 min / 15 min / 4 h / 1 day |
| Diagnosing | Cause found (Evaluating); duplicate or already set (Closed, with reason) | 15 min / 1 h / 4 h / 1 day |
| Evaluating | Tasks set (Resolving); higher tier needed (Escalated) | 15 min / 1 h / 4 h / 1 day |
| Resolving | All tasks done (Verifying); a named action (Pending); higher tier (Escalated) | 45 min / 2 h / by due date / 1 day |
| Escalated | The higher tier acts (back to where it was) | 30 min / 2 h / 1 day / 1 day, then up another tier |
| Pending · action | The action is done (back to where it was) | By sub-class |
| Verifying | Pass (Resolved); fail (Resolving, the gap named) | 5 min / 15 min / 1 h / 4 h |
| Resolved | Requester confirms or 3 days (Closed); "not fixed" (Diagnosing) | 3-day window |
| Closed | Reopens only if the same problem is reported again | none |

**Pending sub-classes** (none enters Pending without one and its detail): *Requester reply* (reminder at 2 days, closed with a
note at 7); *Other ticket* (its number, linked; ends when it closes); *Outside service* (provider and request; flagged if no
reply when expected); *Scheduled date* (resumes by itself). 0183's condition **Delayed** (capacity, claim, named event) is kept
and maps to Pending: *Other ticket* for a claim, *Scheduled date* or *Outside service* for a named event; a capacity wait stays
Delayed within the status it was in, counted as no failure (0183 §4.5).

**Note, 2026-12-24 (Tier IV, the CTO, queue move 21247, on #2385's suggested change; its trigger is move 21219, the builder's
record move 21241; the table above is kept):** the time allowed measures waiting, never working, and the clock's own raises never
shorten it.
1. *Working holds the clock* (`SupportQueue::working`). No "Time allowed passed" while a task on the ticket runs or its call waits
   for its start (up to `SupportRun::LOST_CALL_MIN`, 90 minutes, then the lost-call rule), while Verify by code reads (up to
   `VERIFY_WAIT_MIN`, 60 minutes, then the lost-call rule) or a reader's session does (90 minutes), or while the queue's pause holds
   one of the ticket's tasks (Queued, not sent; Release & QA move 21271) (ended by the release that edits the pause file, whose Live re-reads every open ticket, or by the ticket's turn (§1's note of 2026-12-25), which reads it again at once). Each hold ends by its
   own rule; Pending's reminders and closes and Resolved's three days are unchanged.
2. *The window is the priority a person or intake set* (`SupportQueue::windowPriority`). The clock still raises a late ticket's
   priority and shows it late (#2328), but the next window is measured at the priority a person or intake set; a person's change
   resets it. Neither line changes the table, the rule that time alone never changes a tier, or Tier V being Jason's (R20).

**Note, 2026-12-25 (#2427; support ticket TRV-20261225-00018, and part 3 of TRV-20261219-00001; the rule above is kept, this says how code carries it out):**
an open ticket's tier follows its real condition, by code.
1. *What the old clock rule raised is taken back* (`SupportQueue::trueTier`, `clockRaises`). Code replays the ticket's thread and removes only the
   raises an old "Time allowed passed: … (now tier N)" line made. A tier a person set is final, and an Escalate's raise stays. If the thread doesn't account for
   the tier, nothing changes and the Control log says so. The line names the system, the reason and who can set another tier.
2. *A task asking the wrong role is withdrawn* (`wrongTierTasks`): an unfinished "Answer the escalation" task that names another tier than the ticket's, when
   another role answers now, when one of the two is Tier V, or when it names Tier III on a Tier IV ticket; and the tasks only resolving it. Each keeps its Undo.
   A task under way is never touched.
3. *A person's raise holds the ticket* (`timeOnly`): an escalation the clock made doesn't end by itself once a person has raised the tier since, until the
   new role answers.
Rulings: ADR manager, queue moves 21731 and 21765; CTO, 21734, 21759 and 21772; the Project Manager, 21744. Tickets 00004 to 00007 and TRV-20261219-00001 were set by
the Project Manager with their cites (support moves 327 to 331).

**Note, 2026-12-25 (#2487; Tier IV, the CTO, move 22223; Tier II, the Project Manager, move 22274; the text above is kept):** how lateness is shown. The CTO's note text, as he gave it: "a ticket in Escalated shows its open question (SupportQueue::questionOpen), who answers it (SupportRun::answerer at its tier) and by when, with an Answer button for that role only. An Escalated ticket with no open question shows 'Late' with who restarts it (the Project Manager, or the clock's catch-up through timeOnly) and the time it was due. The stored status, the clock, the tier and the queue's turn are unchanged: the label is derived by code and read by no filter, count, clock or Verify."
- *The words* (22274): a stopped step reads 'Late step: …' with who restarts it. A late ticket reads 'Late by N days' as words on the ticket and its row, never a view (item 1 of §1's #2487 note). Jason's own card reads 'This ticket is N days late. You were asked <when>.'
- *Restart it* sends the ticket back to the status it was in, by code.
- *Waiting on* stays a column, left blank when it would repeat Assigned.

**Note, 2026-12-31 (support #407, key sm-diagnosing-backlog, move 1655; a suggested change from the CTO's builder, decided at its ADR and Tier 4 gates (Tier IV Go, the CTO, support move 1765); the table above is kept):** code settles what a rule decides in Diagnosing (`app/lib/SupportSettle.php`, release sq-settle-407). The trigger was 339 tickets in Diagnosing at 23:10 UTC (Issue 242, Request 70, Alert 27; move 1664's thread).
1. *A duplicate machine alert* is merged into the oldest open one (the existing merge, with its Undo): a System ticket whose subject and request match another open System ticket's word for word in the same area, category and visibility, apart from dates and times.
2. *An alert whose condition has cleared* leaves Diagnosing for Closed by a new code-only event, `closed_cleared` ("Closed: the alert's condition has cleared"). Its reason names the record read. For now there is one condition: "A support task is stuck" (system:stuck-task-N) once task N is no longer No-go, is gone, or its ticket is closed or merged.
3. *An already-set question* from System, Agent or Audit, where the Diagnostic's ADR check by code answered "set" with sources, is closed as already set (`closed_set`), citing those sources. A Founder's, staff member's or member's question is never closed this way.
Each move writes "Settled by code" on the thread with an Undo on that line. A close's Undo is the code-only event `settle_undone` (Closed → Diagnosing); a merge's Undo is unmerge. No person or agent can make `closed_cleared` or `settle_undone`, and a ticket with a Running task is never settled. It runs at the Diagnostic task's event and in the clock's catch-up (R38).
The catch-up reads only the tickets a rule can reach, past a kept cursor that wraps to the top, so tickets that stay never hold back an older one. Each move is one transaction: the ticket's tasks locked and re-read (none Running), the move and its Undo line together (Tier IV, the CTO, support moves 1706 and 1765).
The Work-queue imports this doesn't reach are settled by §5's note of 2026-12-31 (Tier IV, the CTO, support move 1699), in its own release.

### 3. Stage checks (replaces 0183 §2's table; its tiers and gates' principle kept)

Each check runs as early as it can; a release receives valid files and only applies them. Each item below is a go/no-go with
evidence (§5).

| Stage | Checks | Go/no-go to move on |
|---|---|---|
| Planning | ADR and governance check (cited); rulings obtained, Tier V included; scope; each Done-when item written as a defined check (page, account, element, expected value); files claimed (reserved) | Every decision settled and cited; nothing enters Design with a ruling pending |
| Design | Mockup at 1280 and 390, every state; wording, brand, simplicity, each account type's view, privacy and held names | Approved, plus the Tier IV sign-off for a high-risk territory |
| Build | Render the changed pages against the mockup at 1280 and 390; named tests and access tests; migrations safe twice; from the newest live copy | Every test passes; evidence attached to the package |
| Package | Code check at the door: files in scope, nothing removed, tests and evidence present, approvals present, newest live base | Refusal with the reason; nothing invalid reaches staging |
| Release | Environment pre-check; apply; migrations; smoke check (changed pages load without a server error); publish; sync; byte check | Live and byte-checked; a failed smoke check rolls back automatically |
| Verifying | Each Done-when item, Go or No-go with evidence; the audit team's watch | Go: Resolved. No-go: Resolving, the item named |

**The before-and-after look on staging is retired** (0179 rule 2, 0183 §2's BEFORE and AFTER checks): its work moves to Design
(how it should look) and Build (that it does). The harm checks (access, 0066's held names, server errors, the phone) run in
Build's tests and Release's smoke check. Only pages a release changes can block it; a fault already there is an Audit ticket.
An environment failure is "couldn't check", never "failed"; an alert from it escalates the ticket it affects and never opens
a new one.

**Note, 2026-12-18 (Jason, ~17:25 UTC; the table above is kept):** "planning, design, and build must understand all aspects of what is to be deployed. So no gate ever loaded the page signed in on live is not acceptable. The scope of work must understand how it integrates into the system and data & structures. What tools exist and can be reapplied vs what needs new tools and functions." The case was the blank Support page, releases #789 to #791, fixed in #792. Planning, Design and Build must understand all of what is deployed, so:
- **Planning's Go requires an integration map: the path end to end (for an admin page: manifests, router, section render, endpoint, library, tables); the data and structures it reads and writes, and where they live on live versus in the repo (for example, migrations run at release and aren't kept on live); the existing tools and functions it reuses, cited; the new tools and functions it needs, each built before Design; and, for each Done-when, the tool and account that will run it on live.** A Done-when with no tool to run it is a No-go at Planning.
- **Design and Build each confirm the integration map before they pass their gates.** A mismatch with the map is a No-go there, back to Planning.

### 4. Claims as a task

Approving the plan creates a **Claim files** task listing each part (code by function, `faq.md` by section, a page by section;
0183 §6). Parts are **reserved** at plan approval (others may plan against them, not build) and **locked** at Build start
(only the holder writes). A new plan needing reserved parts joins the holder's release when the changes fit, else goes to
Pending · Other ticket. A Critical ticket may take a reservation (the holder re-plans), never a lock. Claims return at live
plus the byte check, and at once on cancel, escalation past the plan, or close; one held past its stage's time allowed escalates.
Controls: release part, release all, lock to reserve, transfer, extend, add part, each with the guard in the action catalogue
(`claude-docs/support-queue-actions.md`). Allowed to the ticket's owner and the PM, the Tier IV executive for high-risk
territories, and Jason. Every use writes who, what and why to the thread; a release can be undone in a short window if no one
has taken the part.

### 5. Every process has a method

Each action has a trigger, inputs, steps, who runs it, limits, a go/no-go output with evidence, and a failure rule
(`claude-docs/support-queue-actions.md`, `releases/support-queue-actions.json`). Code runs each process to its method; agents
are given access to those tools; agent logic is added one agent at a time later. **Verify** is a fixed code procedure. **The standard for every action (Jason, 2026-12-18):** Every action reports a confirmed result as standard: Go or No-go with its evidence (what was checked, how, and the raw proof, such as the page read, a screenshot or the record). A result without evidence is never a Go. *[Replaces "until it has passed 10 tickets, Jason or a session following the same procedure confirms each result".]* **Reply** is Go only once
delivered (the site's email and the requester's account inbox); a bounce is No-go and escalates; no ticket reaches Resolved
without a delivered reply. **Decision Brief** has a fixed four-part format enforced by code (area or rule; options and
trade-offs; recommendation; Jason's choices as buttons), answered by a button.

**Note, 2026-12-18 (Jason, ~18:20 UTC; the text above is kept):** "I also want to be certain that no gos have steps included to resolve failed instances. no deadends!" So: every No-go, "couldn't check" and time-exceeded result names its next step, with an owner and a time: rework with the gap named, Pending with its sub-class, or escalate with the route. A result with no next step is refused by code (playbook_check, the gate tools). This is R26 (never a dead end) extended to process.

**Note, 2026-12-18 (late; ticket #2276, enforced by code in PR #2744):** the source of two rules, each an entry in [releases/rules.json](../releases/rules.json) and listed in [claude-docs/rules-enforcement.md](../claude-docs/rules-enforcement.md). Jason's words are quoted from #2276's queue moves.
- **NEW-NEEDS-SEARCH** (R3 made a check; `map_check.py`). Jason, ~19:35 UTC (move 20492): "This is another instance of not following established rules or procedures that would eliminate the creation of made up solutions." Anything new must cite an R3 search first: every "new" item in an integration map (§3 note) carries the search it rests on (the `git grep` terms run over decisions/, tools/, .github/ and the live mirror, and what they returned). An item whose kind already exists is refused with the existing one named and "Next: reuse <it>, rework in Planning, owner the builder". The case: #2283's `founder-ping.yml`, when `queue-ping.yml` already pings the site on pushed files.
- **FAILURE-IS-A-TICKET** (`rules_check.py`, run by `send.py`). Jason's question (relayed, move 20473): "any failure is written control log vs incident report?"; Jason, ~19:05 UTC (move 20476): "No Go, is there a way to address this incident eliminating a dead end?"; Jason, ~19:10 UTC (move 20478): "Intake is the only way in vs tasks/escalation per ticket." So a failure is never a log line alone: a new ticket enters only through intake (`SupportIntake::receive('system', …)`, reached by `SupportIntake::failure` when no ticket is affected), and on an existing ticket a failure is a task or an escalation on that ticket, never a new ticket. A release that adds a log-only failure path is refused with the file and line, the replacement call, and "Next: rework in Build, owner the release's builder, within Build's time allowed". Live code is never refused retroactively; today's log-only paths are converted from the ranked inventory (`handoffs/failure-inventory-2276.md`), each its own ticket.

**Note, 2026-12-24 (Tier IV ruling, the CTO, #2380 move 21006; [handoffs/2380-plan.md](../handoffs/2380-plan.md); the text above is kept):** a support ticket opened by `SupportIntake::linkWork` at the moment its Work ticket is made carries the follow marker "Follows Work #N's run", written by code only (`SupportIntake::receive`, when it creates the ticket), never by a session or a page action. Its non-code tasks (Diagnosing and later) stay Queued "waiting for Work #N (its run on the Work queue)", never Running, while that Work ticket is open and active within `WAIT_HOURS` (its `stage_at` or its newest session record), because the Work queue's own run is the task's one runner (the 2026-12-23 ~16:50 UTC note): no second agent run or build job is started for the same work. One follow test (`SupportRun::followed`) is used by `onTask` and the watchdog. Its exits (the 2026-12-23 note, no dead ends): `onWork('closed')` wakes the tasks at once when the Work ticket closes or is withdrawn or undone (`GaugeTasks`' `pmEvent`, undo, `clearFix`; R38), and `SupportRun::watchdog` wakes them when it is cleared, undone, missing or idle past `WAIT_HOURS`, before the generic wait timeout, which excludes them. A woken task runs by its normal `TeamRunner` route exactly once; status still follows the Work ticket's events (`onWork`). Tickets linked later, `runApproved`'s first batch and #2334's rolling migration keep today's behaviour. Tested in `tools/support-step5-tests/no_dead_ends.php`.

**Note, 2026-12-31 (Tier IV ruling, the CTO, #407's tier4 Go on support move 1689's suggestion; the text above is kept):** a Work-queue import still in Diagnosing whose Work ticket is already cleared or withdrawn closes by code: the status table's "already set (Closed, with reason)", given to the imports that the 2026-12-24 note left on today's behaviour (`runApproved`'s first batch, #2334's rolling migration, tickets linked later), which otherwise have no exit and hold the rolling batch open (support move 1541). Conditions: (1) only a ticket whose `legacy_task_id` was written by code (`fromWorkQueue`, `runApproved`, the rolling batch, `linkWork`), never a title match; (2) the Work ticket is cleared (`cleared_at` set, `undone_at` empty) or withdrawn (`undone_at` set); one "Consolidated into #N" whose root is still open doesn't close, but follows the root's support ticket (Pending · Other ticket); (3) the ticket is in Diagnosing with no task Running, no reply sent and nothing a person wrote on it after the import, and its requester is staff or the system; any other ticket takes the normal Diagnosing route; (4) one typed move through the one applier, by code (`SupportSettle` extended in place, R3), on the event (`onWork('closed')`) plus a one-time sweep of the backlog, safe twice, backed up first, with its `data_reason`; its note cites "Work #N: <done_how>" and the time it was cleared or withdrawn; (5) Undo puts back the status, tasks and clock, and reopening the Work ticket (`undoReopen`, a Corrections reopen, an undone withdrawal) reopens it to Diagnosing by itself; (6) measures count these as "closed: Work done", never as resolved fixes; (7) tested for cleared, withdrawn, consolidated with an open root, written by a person, a Running task, a second run, Undo and reopen.

**Note, 2026-12-25 (#2392; the text above is kept):** the source of #2276's two later rules, each an entry in [releases/rules.json](../releases/rules.json). Both are Tier IV rulings by the senior CEO, recorded as moves on #2276 on 2026-12-18. `releases/queue-moves.json` keeps only recent moves, so the words are carried here and the commit named holds the whole move.
- **HANDOFF-NO-PROCEDURE** (`rules_check.handoff_problems`, run by `rules_drift.py` on a PR's changed `handoffs/senior-ceo-*.md` files only). Move 20500, 19:47:12 UTC, commit bd5870e1294c939edd98fb73688c5699810285ed: "hand-offs carry only state and pointers, never procedures".
- **SESSION-ALIGNMENT** (`tools/session-hooks/align.py`). Move 20505, 19:52:40 UTC, commit dead43c67c1cc43bd7d958a807ecfc325e18856a: "alignment is enforced by the harness and the site, not by memory". The move also listed five parts of that day's work; they aren't carried here, because later rulings changed some of them (among them #2383 and this decision's note of 2026-12-23, ~16:50 UTC).

### 6. The direct upload route

For a rare urgent fix, Jason (or a session on his recorded direction) may send files straight to live through the release path
(`send.py`), bypassing staging and Verifying. It is logged as a delivery so the sync keeps it, byte-checked, and recorded on its
ticket (who, why, files). It never skips the code check's refusals on dropped files, secrets or `bootstrap-super-admin.php`
(R10), and the ticket still goes to Verifying afterwards.

**Note, 2026-12-18 (Jason, ~16:00 UTC; the earlier text above is kept):** The direct upload is the Release step's fallback, started from its ticket (the ticket number comes with it, never typed). It is used only when the normal release path can't carry the fix: staging is down or "couldn't check", the fix is to the release path itself, staging can't reproduce the issue, or a known-good file is being restored after a sync revert or failed rollback. It sends either the ticket's package (already through the door) or files uploaded manually ("we should have manual upload as an option to push files when these events are triggered"), both through the same refusals. Every use opens a linked ticket to fix whatever forced the bypass. The emailed step-up code was removed on Jason's ruling of 2026-12-18 ~15:45 UTC ("uneccessary. I am logged in and this gate is not needed.").

### 7. Pulse, ownership and intake

Pulse becomes an inbox for receiving and managing communications, not for processing tasks (its redesign is deferred; R22's
"a step doable from the case is a button" holds until then). Jason works the queue himself first; default ownership by an
area's lane waits until the PM is proven. Intake is mostly buttons, actions and form submits with predefined datasets; forms
are defined once the basic system can receive data. The blueprint's Step 1 routes are kept as the intake map.

**Note, 2026-12-18 (Jason, ~18:30 UTC; the text above is kept):** "Daily summary is ineffective, so really the only issues that I need are Tier 5 which our rules and escalation process should always get my attention. If I need to address an Tier 5 issue I open the ticket and from there I do like all others, address and proceed, per the outlined process." So:
- **Only Tier V reaches Jason, and it reaches him on its ticket.** The escalation to Tier V notifies him (the site's push and email, R19), and he acts on the ticket page like any owner.
- **Tiers I to IV decide and record on the ticket.** The daily summary is not his channel and nothing waits on it.
- **The Decision Brief (§5) is the ticket's escalation content,** not a separate message.
- The daily-summary mentions this replaces are marked "Replaced by 0184 §7 note" in 0179, 0183, the blueprint and CLAUDE.md R5, their text kept.

### 8. Making it run (Jason, 2026-12-18, added to the design doc's "Making it run")

**Success comes in three steps, each built on the one before** (Jason, 2026-12-18): **Works** (a ticket is started and taken
from start to finish fast and accurately, without the system breaking); **Consistent** (every ticket goes through the same
way, every time); **Productive** (more tickets go through, faster, with less of Jason's time). *[Replaces the six-measure
table of this section's first text (Jason's requests at Resolved within time allowed; Verify first-run pass 70% or more;
no ticket without a visible status; no undelivered reply; no work outside a ticket task; open tickets falling), kept in git.
Those remain useful checks of "Works" and "Consistent", not the targets.]*

**Until the queue page is built:** tickets are made and moved with `queue.py` and `ticket.py`, using the new fields and
statuses in their notes; one session per task, started from its ticket with the ticket number, the task, the expected result
and its limits; the stage gates are applied by hand and recorded on the ticket; the old agent pipeline stays off.

**Playbooks** start from the roles' existing rules (`TeamRunner::ruleData`, `handoffs/team-agents-rules.md`,
`TaskCall::RULES`, `DesignGate::ROLES`), regrouped by category; each step becomes a task with an action from the catalogue, an
owner and a Done when. Issue, Request and Question come first.

**A Done-when item is one defined check in a fixed form:** page or endpoint; account; width (1280 and 390); element or data;
expected value; stage (Build test, or live in Verifying). A sentence that can't be put in this form is rewritten in Planning,
before Design starts. This is §3's "defined check", and the action catalogue's Plan and Verify inputs.

**Staging's role:** a release lands on staging first; staging runs the environment pre-check and the smoke check, then
publishes. Nothing else is judged there (§3: the before-and-after look stays retired; access and held-names checks still block).

**One source of truth:** the repo is the authority: `claude-docs/support-queue-design.md`,
`claude-docs/ticket-blueprint.md`, `claude-docs/support-queue-actions.md` and this decision. The Claude Docs are working views;
a change agreed there is written to the repo the same day, and each change is recorded on its ticket.

**Jason's workload:** he does tasks by hand at first. Each manual task is then replaced by an autonomous agent that proves it
is reliable and productive, one task at a time. *[Replaces the two-week review and the 10-ticket auto switch of the earlier
text; the 10-ticket proof for Verify (§5) is also dropped (Jason, 2026-12-18): the evidence standard replaces it.]*

**Note, 2026-12-18 (Jason, ~19:10 UTC):** "I did say manual in regards to how we are processing start to end tasking, but not manually doing a task." So "by hand" means Jason steers the process. Tasks are run by their agents with the existing tools (TeamRunner::route, TaskCall, pm-task.yml for support tasks), and a task never waits on him to do it. A task with no runner escalates to the senior CEO (#2263 r5f).

**Note, 2026-12-25 (#2508 and #2487; the Project Manager, moves 22266, 22277 and 22381; the ADR manager; the text above is kept):** how we know the queue works, and what it costs while it doesn't.
1. *A working ticket is one the site moves itself.* Jason, move 22277: "the efficiency issue is because the support queue/ticket and the background processing is not functional and the sessions are compensating which drive up git redundancy to try and manage the queue". The Project Manager's measure, on main for 2026-12-25 to 12:25 UTC: 713 commits to `queue-moves.json` and `support-moves.json`. One was the system's; 711 were sessions and agents (179 of them the session manager's), out of 1,119 commits in all. The Project Manager's reading (22381), recorded as the measure of "Works" above: the site does every step of a ticket; a session never takes one; a stall opens a machinery ticket, never a session's move; and success is zero session moves on a ticket. *[This replaces, once the queue runs on the site, "Until the queue page is built … tickets are made and moved with `queue.py` and `ticket.py`" above.]*
2. *Records belong in the site's database, and events replace timers.* Jason, move 22266: "our system is not functional yet and we are creating a massive amount of usage somehow, so it tells me we have an issue with efficiency somewhere in the build." The Project Manager's root cause, read from the workflows:
   - The queue uses git as its database. Every `queue.py` and `support_move.py` record is a commit to main, each push starts queue-ping and release-send, and release-send re-scans every open handover PR.
   - Timers break R38. Queue-ping runs every 10 minutes, release-send every 15 and heartbeat every 20, plus gauge-requests and site-checks hourly: about 360 runs a day, about 11,000 billed minutes a month, before any work.
   - Tests run on GitHub for every release (beforeafter, about 7,400 minutes a month).
   The direction, as the Project Manager states it (#2508): sessions and agents post records straight to the site (one authenticated endpoint, the queue in the site's database); git holds code and docs only; the timers go; the site acts on its own events (R38). Measure before and after.
3. *Drafts and held replies* (Tier II, the Project Manager, move 22274):
   - A staff draft is hidden after sign-out until the same person signs in. It's removed when the ticket closes or after 7 days.
   - Replies to members, and Record on a member's ticket, are kept only until the tab closes.
   - A reply held back by the check is never overridden by staff; it's edited, then sent.
4. *Both points left open here were ruled by Jason the same day* (the note below). *[Replaces "Open, not decided": what happens when a ticket is submitted, and whether a returning ticket takes back the queue's turn; text kept in git.]*

**Note, 2026-12-25 ~15:00 UTC (Jason's direction, the ruling, R20; ticketed as move 22459; the text above is kept):** "I also want you to ensure the site is doing more of the work, so monitoring it and stepping in for machinery fixes is expedited and is the only work that can bypass site functions." It goes with item 1 of the note above (zero session moves).
- *What it means:* a session's only work outside the site's own functions is machinery fixes, and that work is expedited. Monitoring is how a fix is found.
- *How it's measured* (move 22459): for every support ticket, the moves made by the site's code and agents are counted against those made by sessions, and the share shows on the ticket and the queue's list. A session move on a ticket that isn't machinery work opens a machinery ticket by code, naming the step the site didn't take. The session manager's check-in reads the share.
- *Added ~15:05 UTC (Jason, recorded on #2372, move 22471):* "let the cart continue, but quite pushing sessions and harness the site, otherwise we are just wasting our time discussing how to fix the process!" The Project Manager's reading, recorded with it: the cart's releases go on in their sessions. From now on, no new session starts except to build a machinery fix, and all other work goes through the site's own path.
- *Added 2026-12-26 ~19:05 UTC (Jason, the ruling, R20, asked by the session manager: "Do you want me to change the measure in 0184 §8 so a builder's own build records stop counting against the site's share?" — "Yes"):* writing and testing code needs a session, so a builder's own build records (its start, results, release and end, recorded with a Builder role on the ticket it builds) no longer count against the site's share, as machinery work never did. Every other session move still counts: stage moves, planning and design records, release order, claims returned, the executives' and Release & QA's gates, and the session manager's own moves, each a step the site should take itself. The count is changed by code in `SiteShare` (ticket opened with this note); the per-step System tickets (`site-share-<source>-<step>`) follow the same rule.

**Note, 2026-12-25 ~14:55 UTC (Jason's rulings, Tier V; the Project Manager, move 22451; the session manager's tickets, moves 22452 and 22453; the ADR manager; the text above is kept):** what happens when a ticket is submitted, and which tickets run at once.
1. *Submission: the session manager's seven steps are the rule.* Asked "Do you want my seven steps as the rule for ticket submission?", Jason answered "Yes". The steps, as the session manager proposed them:
   1. **On Send:** the required fields are checked; the request is saved exactly as written; a second press makes no second ticket; the number and link are shown at once; a failed save keeps the draft and offers Try again.
   2. **Filing, by code:** the rules set category, area, priority and tier. Any undecided field is marked "needs mapping", never guessed. An open ticket on the same record is reused. Who can see it is set. Sensitive details and 0066 held places are held before anything reads the request.
   3. **Routing:** the category's playbook makes the first tasks with their owning roles; the priority's clock starts; the requester is told the number, what's next and by when.
   4. **The work starts by itself:** the first task's agent runs at once, because the submission is the event (R38). Diagnose checks "already set", finds the cause and sets the tasks. Results come back to the ticket, and code moves its status.
   5. **Only real questions go to people:** one owner, on the thread. Only Tier V reaches Jason, as a brief on the ticket.
   6. **A stall makes the system act:** a late step escalates by code. A step code can't take opens a machinery ticket, never a session doing it.
   7. **Finish:** the Done-when checks run, the requester gets a reply, then Resolved; Closed on the requester's confirmation or after 3 days.

   *Built and not built* (the session manager's reading of the live code, 2026-12-25):
   - **In code:** step 2's rules and "needs mapping", the reuse check, step 3's tasks and clock, and the status moves.
   - **Missing:**
     - a form source, who can see it, and a sensitive check on the request: release 6 of #2487, Work #2530 (move 22451; who can see it is release 1, #2525);
     - telling the requester, and the first task reliably starting by itself: the session manager's new ticket, move 22453 (done when support-submit-flow-test passes).
2. *Which tickets run at once.* Asked whether the queue should stop running one ticket at a time once #2523 is live, Jason answered "Only the current work weve discussed should be allowed to go simultaneous." The session manager's reading, ticketed as move 22452 (being built):
   - `app/data/support-paused.json`'s allow list names exactly the support tickets of the work under way. Those run at the same time, and every other ticket stays paused.
   - A ticket is added only by a new ruling.
   - §1's #2426 note (one ticket has the turn) still governs every ticket outside that list.
   - This settles the turn question left open by the CTO's follow-up (move 22223) and move 22226, for the queue as it now runs.

## Replaced (each marked in its own file)

| Older rule | Where | Replaced by |
|---|---|---|
| The development Work queue as the only lane; tickets moved planned, built, implemented, confirmed | CLAUDE.md box and R3a/R6/R20; 0183 §2; blueprint | §1–§3 |
| Stages Plan, Build, Implement, Confirm and the BEFORE/AFTER checks | 0183 §2; 0179 rule 2 | §3 |
| Condition Moving/Delayed/Escalated as its own field | 0183 note of 2026-12-12 item 1 | §2 (status) |

## Consequences

- Nothing on the live site changes with this decision; the build follows the doc's "Order of work" (release-path fixes, mockup,
  direct release of the queue, migration map, removal of the old Work queue page).
- The old `pm-run` and `pm-task` workflows were disabled on 2026-12-18; until the queue is built, tooling that names the Work
  queue (`ticket.py`, `queue.py`) keeps working and CLAUDE.md's "ticket" means a queue ticket.
- Open: Assigned; the intake forms; the migration map; minimising Jason's manual work (design doc §3).

## Note (Jason, 2026-12-23): no dead ends, enforced by code

"Every task requires a response and zero dead-end." Every task and ticket state has an exit that runs by itself, and a test proves it
(`tools/support-step5-tests/no_dead_ends.php`, named in every release that touches the queue's engine): a stopped task (a No-go, a
"cannot" recorded with `support_move.py cannot`, a call lost twice) is handed at once to its next owner as a task that runs: the Project
Manager, then the CEO, then an alarm on the Control board; when the owner's task is done the stopped task runs again with that answer. A
build task goes to the site's own release job (Batch), never a 20-turn session. The clock's watchdog (`SupportRun::watchdog`) finds any
task or ticket left with nothing running for it: a Blocked task with no resolver, a wait past 24 hours, an Escalated ticket whose question
no task is asking (the CEO's task answers it). A byte-checked release finishes its linked support tickets' release tasks at once.

## Note (Jason, 2026-12-23 ~16:50 UTC): tasks and agents are site functions

Approved: "Yes it matches. So go, push to live asap." Tasks and agents are site functions with four defined sub-routines:
**Receive** (an event triggers it, never a timer), **Process** (one runner, start to finish), **Deliver** (typed returned actions) and
**Reflect** (the ticket shows only what is true). The Project Manager owns each ticket from start to Closed. Each task has one runner
(code, then Batch, then a session) chosen by `TeamRunner::route`; a session is only a runner. People (page buttons), code and agents send
the same typed actions (set_field, ruling, task_add, task_withdraw, task_done, move, reply, release) through one applier, each applied or
refused with a thread line. A No-go or a timeout retries once at most, then stops with one question to a named owner; no re-handing.
Task states: Queued (with its reason), Running (only once the run's start is confirmed), Done, No-go, Withdrawn. The clock raises
priority, never tier (#2328). Supersedes the hand-off chain of the 2026-12-23 note above where they differ.

**Note, 2027-01-01 (Tier IV ruling, the CTO, #407, on the suggested change in the CTO's diagnosis, support move 1960; the text above is kept):** a Diagnostic's No-go question gets its runner. Under the ~16:50 UTC note a stopped task ends in "one question to a named owner", and under the note before it every stopped task has an exit that runs by itself. But a Diagnostic's No-go (`SupportRun::block` → `handOff`) asks the Project Manager a question that nothing runs: the watchdog skips it, no decide task is made outside Escalated, and an import's clock is held (`capacity_wait`). 178 tasks were waiting like this at 02:40 UTC. So:
1. *One decide task.* `handOff` makes one Project Manager decide task for the question, as the Escalated watchdog makes "Answer the escalation". It is the question's one runner (`TeamRunner::route`), run in queue order under the run cap, and counted within the AI cap (R36). At most one per stopped Diagnostic, never made again while one is open or done for it.
2. *Typed answers only.* It answers with the actions the Diagnostic's No-go already names: close as a duplicate or as already set (with its cite), cause found (Evaluating), run the Diagnostic again once, or escalate at the ticket's tier. When it is done, the stopped task runs again with that answer, or is withdrawn by that answer.
3. *No re-handing.* If the decide task itself stops (No-go, or lost twice), no further hand-off task is made. The ticket escalates by §2's table, its answerer named at its tier (the 2026-12-25 notes), and the Escalated watchdog reuses the open question instead of making a second task for it.
4. *The clock.* An import's clock starts when its Diagnostic stops (`ran()` on the block path), because from then on it waits on a question, not on capacity. Time still never changes its tier (§2).
5. *The backlog.* A one-time sweep, behind its marker row and safe twice, makes the decide task for each ticket already stopped at its Diagnostic, in queue order and under the run cap, each with its Undo (withdraw the task). It reports how many it made.
6. *Tests.* `no_dead_ends.php` gains the case: a Diagnostic No-go is answered by its decide task, a second No-go makes no second hand-off, and the sweep makes one task per stopped ticket, once.
The diagnosis's part (B) (`support-task.yml` pings the site after each move it commits, and `fromGit` reads the pushed sha uncached) needs no rule change: R38 already says events.

**Note, 2027-01-01, after (Tier IV ruling, the CTO, #566 sm-stopped-question-runner, support moves 3500 and the release's Go; from the CTO's diagnosis, move 3451 (3); the notes above are kept):** 1961's one decide task extends to any stopped task's one question to the Project Manager, not only a Diagnostic's. The same conditions hold:
- *One runner per question.* One decide task per stopped task, never made again after an Undo.
- *The same typed answers,* narrowed to the moves the ticket's status takes.
- *No re-handing.* A decide task's own stop, or a second stop after it, escalates the ticket by §2's table. A stop of the machinery's own (its run couldn't be sent) goes back to the machinery's route, never to an escalation.
- *Not for:* an Escalated ticket (its "Answer the escalation" task is the one runner), Closed or Resolved, a private ticket (its tasks stay on its page), or a question to any other owner.
- *Withdrawn when answered another way.* A decide task whose stopped task was answered another way (run again, changed, withdrawn) is withdrawn at once.
- *The backlog* is a standing catch-up: every exclusion in its read, and a kept cursor that wraps, so no skipped task holds back the rest (the class of the CTO's No-gos 1706, 1870 and 3500).

**Note, 2027-01-01, later (Tier IV ruling, the CTO, #407, on the suggested change in the CTO's diagnosis, support move 2779; the note above is kept):** code answers a pure duplicate No-go itself, with no session. When a Diagnostic's No-go comes only from its duplicate check, and that check names an open ticket of the same intake family, code gives the decide task's typed answer. It is the same answer condition 2 allows, given by code at $0 under R0. Conditions:
1. *Only a pure duplicate.* The ADR half of the Diagnostic found nothing set or open to ask, and the duplicate half is the only No-go. Anything else gets the decide task as above.
2. *The family is code's, not a text match.* Both tickets came through the same intake source, with the same stable key family as the intake map defines it (for example `release-job-<ticket>`, or a System finding's id without its call). The named ticket is open, not merged and older.
3. *No person waits on it.* Channel System, Agent or Audit only, never a Founder's, staff member's or member's ticket. Nothing a person wrote on it after intake, no reply sent, no busy task (`BUSY_SQL`).
4. *The one merge, with its Undo.* It goes through the existing merge into the oldest named ticket (`SupportQueue::merge`, as §2's note of 2026-12-31 rule 1), in one transaction with the ticket's tasks locked and re-read. The decide task and the Diagnostic are closed by that answer in the same transaction, and the Undo line sits on the kept ticket.
5. *An Undo is final for the pair.* Once a person undoes such a merge, code never merges that pair again. The ticket goes back to Diagnosing with its decide task Queued, so it still has a runner (R26).
6. *Counted and tested.* The tick reports how many it merged. `no_dead_ends.php` and `settle_by_code.php` cover the pure-duplicate merge, the mixed No-go that keeps its decide task, a person's or Founder's ticket left alone, and the Undo that stays undone.

**Note, 2027-01-01, later still (Tier IV ruling, the CTO, #565's finding, support move 3508, built as #571 sm-dup-cross-family with its tier4 Go; the note above is kept):** a System ticket's duplicate check doesn't name a ticket of another intake family as a duplicate. The family is code's, never a text match (condition 2 above), and the intake map's "one ticket per finding" (#516, #524) makes two System findings of different families two findings, so a word match across families only fed decide tasks a session had to answer.
1. *System channel only.* Both tickets' families are read by `SupportSettle::family` (the intake map's families, else the stable id itself; a ticket with no key is another family). A member's, staff member's, the Founder's, an Agent's or an Audit's ticket, a Work-queue import, and a System ticket with no key keep today's duplicate check.
2. *Related, not dropped.* A cross-family match is written on the thread as "Related (another finding): TRV-…", so a person still sees it (and the Related tickets panel still lists it), and it doesn't make the duplicate half No-go.
3. *Same family unchanged.* Same-family matches keep today's No-go, naming only them, and feed the pure-duplicate answer above.
4. *Where.* `SupportQueue::diagnose`'s duplicate half, by code (`SupportSettle::crossFamily`). Tested in `no_dead_ends.php` for a cross-family match (Related, the Diagnostic Go, no decide task, the ticket moves on), a same-family match beside a cross-family one (today's merge path), and non-System channels unchanged.
5. *Undo and count.* Undo is reverting the release. The tick reports `dup_related`, how many checks wrote Related instead of a No-go (`SupportSettle::relatedCount`).

**Note, 2027-01-01, the queue stall (Tier IV reading, the CTO, support move 3548, built as #572 with its tier4 Go, move 3562; the notes above are kept):** `SupportRun::RUN_CAP` counts session runs, not Batch waits. Jason's ruling on #399 (move 1398) says "run session work on any ticket in queue order, at most 6 at once, inside the AI cap": the six are runs that hold a Claude session. A Batch build job holds none while it waits at the Batch service (up to 24 hours), and its money is already bounded by the AI cap (R36). So a build job holds one of the six places only for `BUILD_PLACE_MIN` (= `LOST_CALL_MIN`, 90 minutes) after its call. After that it waits without a place, and its answer still applies when the batch ends (R38). On 2027-01-01, six such waits held every place from 11:11 UTC and no session task started until the fix. No share of the places is reserved, and the cap and the queue's order are unchanged (move 1398 as written; the CTO's move 3465). A later ticket may cut the hold to the call's confirmation only.

**Note, 2027-01-01, the call's confirmation only (the CTO's ruling, support move 3548, built as #574 sm-batch-no-place, ticket move 3550; the note above is kept):** a build job holds one of `RUN_CAP`'s places only until the Batch service confirms it has the call: the create response with a batch id, on which `sendBuildJob` moves the task to Running. Before that, claimed on its `rel-st…` call and being sent, it counts, so two starts never both take the last place. Its place ends when its send fails (the call is cleared) or, if the send never came back, when `lostBuilds` (its `lostSends` step) settles it `BUILD_PLACE_MIN` (= `LOST_CALL_MIN`, 90 minutes) after its call: a batch the ledger shows the service took goes on Running at Batch, and any other goes to `buildFailed` (its one re-send, then its question). A confirmed build job of any age holds no place. Its answer still applies when the batch ends (R38), and the AI budget's hold and the cap of six are unchanged (move 1398 as written). Measured by places held by Batch waits: 2, 2 and 1 at 15:25 to 15:28 UTC before (support move 3777), and 0, 0 and 0 at 16:18 to 16:21 UTC after release #968, with 3 to 5 build jobs waiting at Batch (support move 3923).

**Note, 2026-12-25 ~11:35 UTC (Jason's ruling, Tier V; the CEO's Suggest, queue move 21918; the text above is kept):** "A Tier 5 decision should not
close by time out." So a Decision Brief to the Founder, and any Tier V question waiting on him, never closes by time. §2's 7-day close for
*Requester reply* doesn't apply to a wait on Jason (*Requester reply (Jason)*): he is reminded at 2 days, then weekly, while it stays Pending
until he answers it from his own login or it is withdrawn. Every other requester keeps the reminder at 2 days and the close at 7. It
replaces, for a wait on Jason only, the 7-day close in §2's Pending sub-classes and in `claude-docs/support-queue-actions.md`'s Decision Brief
On failure. Work #2460 (release 2b) builds it in place of that close.

**Note, 2026-12-25 (#2445; support ticket TRV-20261225-00036; the CTO, queue moves 21892, 21931, 21968, 21976, 22000, 22045 and 22116; Tier 4, move 22122; the ADR manager, moves
21881, 21898, 21935, 21975, 22011, 22041 and 22059; the releases, moves 21970 and 22013; the text above is kept):** a wait on Jason is a wait on a named person, and the queue's turn passes on. It carries out the
rule already set in `claude-docs/support-queue-actions.md` (the brief is unanswered: "Pending · Requester reply (Jason); never auto-approved").
1. *The status.* Pending's sub-class *Requester reply* is also used for a wait on Jason, shown as *Requester reply (Jason)*. Code keeps its own key for it,
   and only code sets and ends it. It is set when every unfinished task on the ticket is
   a Decision Brief to him, or when a Tier V question's brief was sent and nothing but such briefs is unfinished (move 22045). A brief is the CEO's stopped task whose next step
   asks Jason (the Founder) exactly one question.
2. *What it changes above.* §2's table: Escalated may also go Pending, for this wait only, and returns to Escalated. §1's note of 2026-12-25 on #2426,
   item 2 ("Escalated keeps it, Tier V included"): an Escalated ticket keeps the turn except while it waits only for him.
   Both changes are Tier IV; their Prior Ruling Check is recorded in move 21892.
3. *His answer.* Only a ruling recorded on the ticket from his own login answers it, one brief at a time. Words passed on by anyone else, a session
   included, and a reply to an email are kept as a record and approve nothing. His ruling on a Tier V question closes that question. The brief's
   task then runs with his words when the ticket's turn comes. The wait also ends when the brief is run again or withdrawn, or a task is added; none of these is his approval.
   If he answers the CEO directly, the CEO records it as passed on, withdraws the brief citing it and goes on in the CEO's own name: he is never asked twice (R20).
   His newer answer replaces the older one for work that hasn't started. Undo of his ruling is refused to everyone until #2460.
   What he directs on his own login without being asked stays a ruling, and is acted on (R20).
4. *What is refused while it waits.* "The action is done" by anyone but code, "Time allowed passed" (move 22101), and Done on a brief he hasn't answered. While a Tier V question is
   open, "The higher tier acted" is refused too.
5. *How a Tier IV ticket can wait for him.* When the CEO's brief on it asks him. The ticket's tier doesn't change.
6. *The gap, dated.* This wait has no reminder and no timed close yet. The reminder at 2 days is #2456 (move 21971), due 2026-12-27 06:38 UTC for
   TRV-20261218-00005 and 2026-12-27 09:13 UTC for any other ticket (48 hours after this release went live, #854, 2026-12-25 09:13 UTC). The close at 7 days, Undo of his ruling and Reopen for this reason are #2460 (move
   22013; the split: moves 22004 and 22011), due 2026-12-31 06:38 UTC, before any such wait reaches day 7. If the reminder is late, the CEO sends him
   the one reminder, with the ticket's full link, and records it. If the close will be late, #2460's builder tells the Project Manager and the
   CEO by 2026-12-30 06:38 UTC; until it has a builder, the Project Manager tells the CEO. The CEO then puts the change to §2 to Jason before day 7: a wait running past day 7 with no close would change §2, which only a Founder ruling can do. A ticket closed with no answer from him may be reopened for that reason, beyond
   §2's "only if the same problem is reported again" (Tier IV).

**Note, 2026-12-25 (#2456, release 2a, live as Release #856, 2026-12-25 11:30 UTC; the plan, moves 22046 and 22047; the CMO, move 22054; the CTO, move 22190; Tier 4, move 22193;
the text above is kept):** the reminder of a wait on Jason is live. It replaces "This wait has no reminder" in item 6 of the #2445 note above. Jason's ruling of
2026-12-25 (§2's note of ~11:35 UTC above) replaces what item 6 says of a close: no close at 7 days is due from #2460, so none can be late, and nothing about it goes to him before
day 7. The same ruling governs where `claude-docs/support-queue-actions.md` still gives a wait on him a close at 7 days (Plan, Escalate, Decision Brief) or says "no reminder loops".
1. *What is sent.* Once a question has waited 2 days for his answer, the site sends him one reminder for it, by email and push, while the ticket is Pending for him. A failed
   email is sent once more. A held one is tried again until Escalated's time allowed has passed (30 minutes Critical, 2 hours Urgent, 24 hours Due and Routine, by the priority a person
   or intake set), counted from when it was first held or failed. One that can never go (a stated policy hold, or no email) goes straight to item 3.
2. *Its proof.* The ticket's thread says whether the mail server accepted the email, or that it was held or failed and what happens next. Accepted by the
   mail server is all that "sent" means: whether he read it isn't known.
3. *Not delivered.* The CEO gets a task to tell him another way. Only the CEO finishes it, with how, when (UTC) and a reference; a CEO session may do so before the ticket's turn.
   Only Jason may withdraw it by hand. The site withdraws it when the question ends, and brings it back when what ended the question is undone (a brief's
   withdrawal, a merge) and the reminder is still undelivered.
4. *By hand.* A message the CEO puts in `releases/batch.json` under the reminder's own id counts as that one reminder. One that expired was never sent and doesn't count.
5. *Still to build.* This release sends one reminder each time he is asked a question. Jason's ruling of 2026-12-25 (§2's note of ~11:35 UTC above, on the Suggest in move 21918)
   adds weekly reminders after it and no close by time; #2460 builds it. Until then a wait on him has no further reminder unless he is asked again, and live code never closes it by time.
