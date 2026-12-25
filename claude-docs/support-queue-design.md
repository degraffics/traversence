<!-- Exported from the Claude Doc https://claude.ai/artifact/EQesCsNVcCgZcFBcWpK9PG (rev 19), 2026-12-18. The repo is the authority from now on (Jason, 2026-12-18; decisions/0184 §8): the Claude Doc is a working view, and a change agreed there is written here the same day. -->

# Support queue design: a ticket from start to finish

Dec 18, 2026 · @Jason · rewritten 2026-12-25 by the ADR manager as a ticket from start to finish (#2487, move 22381), from `handoffs/2487-design.md` and decisions/0184's notes of 2026-12-25. Quotes are Jason's own words; a reading is marked with whose it is. Every section of the earlier text is kept below the walk-through.

## Purpose

Every request lands in one support queue. A ticket is the request itself, and its status shows where it stands right now. Development is not the ticket: building a change is one kind of resolution task, alongside replying, correcting data, changing a setting or getting a decision.

This replaces the development Work queue as the place where requests are taken in and managed. It was agreed with Jason on 2026-12-18, after the agent pipeline mixed ticket state with build gates and stalled.

## A ticket from start to finish

This is the path one ticket takes, in order. Each step says what the site does, what people see, and the ruling behind it. The tables after this section (fields, badge, statuses, the ticket page) are the reference the steps use.

**The rule over every step: the site moves the ticket, never a session.** Jason, 2026-12-25 (move 22277): "the efficiency issue is because the support queue/ticket and the background processing is not functional and the sessions are compensating which drive up git redundancy to try and manage the queue". The Project Manager's reading (move 22381), which 0184 §8's note records as the measure:
- A working ticket is one the site moves itself.
- A session never takes a step; a stall opens a machinery ticket.
- Success is zero session moves on a ticket.

It was measured on 2026-12-25 to 12:25 UTC: 711 of 713 commits to the queue files were sessions and agents, not the system. The fix, as the Project Manager states it (#2508, move 22266):
- The records live in the site's database, not git.
- The site acts on its own events, not on timers (R38).

### 1. It's sent

- **Where it comes from:** every request enters through `SupportIntake::receive`, from a button, an action or a form with a predefined dataset (0184 §7). Each source has its block in `support-intake-map.json`.
- **Create ticket, for staff** (the CTO, move 22301):
  - A signed-in staff login fills in a subject and request, with optional files, category, area and priority.
  - Code sets the number, dates, channel, sent by, the status Incoming, the first tasks, who can see it and the tier, Tier I to IV only. Tier V comes only by escalation.
  - A field left alone is flagged "needs mapping", never defaulted.
  - The form's one-time key means a second send finds the same ticket.
  - The page after sending shows the number, what intake set, anything flagged and the first tasks.
- **About a member:** the account is picked, never typed. The ticket is restricted from its first save, the form says so before sending, and nothing goes to the member. A member's own form is later, separate work.
- **Nothing is approved by being sent.** Intake approves nothing. Each task's work is approved by its tier's role (0184 §3); Tier V goes to Jason only on the ticket.
- **What happens on submission is a rule** (Jason, 2026-12-25 ~14:55 UTC). Asked "Do you want my seven steps as the rule for ticket submission?", he answered "Yes". The steps are written in full in 0184 §8's note of ~14:55 UTC:
  1. On Send.
  2. Filing, by code.
  3. Routing.
  4. The work starts by itself.
  5. Only real questions go to people.
  6. A stall makes the system act.
  7. Finish.
- **Not built yet:**
  - the form source and the sensitive check (release 6, #2530);
  - who can see it (release 1, #2525);
  - telling the requester, and the first task starting by itself (move 22453).
  *[Replaces "Open, not decided: what happens when a ticket is submitted"; text kept in git.]*

### 2. Who can see it

Code sets each ticket's visibility (the CTO, moves 22279, 22285 and 22313):
- **Restricted:** when it involves a member (its source is a member, or it names a member's account).
  - The ticket shows in full only to the roles holding its tasks, its owner, the Project Manager, the Founder and the role named for its category in `Access::can()`'s rules.
  - Every other staff login sees its number, status and owner.
- **Staff:** every other ticket.
- **Widening** is only the Project Manager's or the Founder's, with a reason and Undo. Narrowing happens by code, or by any role working the ticket.
- **The maker** sees what they sent and nothing added later: "You can see what you sent. The rest of this ticket is private to the people working on it."
- **Everywhere:** the same rule holds in the list, search, related tickets, dashboards, exports and logs. Restricted content never goes into a public record or repository.

### 3. It waits its turn on the list

- **The list is the statuses** (Jason, move 22354): "should the top row show the queue's real statuses: Yes. Mine vs late should be tier and priority by status not separate filters which would commingle the queue wouldnt it?"
  - The Design review lead's reading: the top row is All open and the open statuses in order, each with its count.
  - Inside each status, tickets go by priority, then tier.
  - No view mixes statuses.
  - Resolved is set apart as done.
  - Every list opens on All open, grouped by status (move 22358).
- **Sections fold** (Jason, move 22402): "confirm each status section is collapsible?" Each status section folds from its heading, with Fold all and Unfold all.
  - A folded heading keeps its name, count and split.
  - Folds last through a reload and are kept per login. They save only status names.
  - A search opens a folded section that has a match.
- **The queue's turn:** while the queue is paused, one ticket has the turn and code passes it on (0184 §1's #2426 note).
  - The order is the list's.
  - A turn ends at Resolved, Closed, merged or Pending. Escalated keeps it.
  - No session picks the next ticket.
- **Which tickets run at once** (Jason, 2026-12-25 ~14:55 UTC): "Only the current work weve discussed should be allowed to go simultaneous."
  - The session manager's reading (move 22452, being built): the pause file's allow list names the current work's tickets, and they run at once.
  - Every other ticket stays paused, one turn at a time.
  - A ticket joins the list only by a new ruling.
  *[Replaces "Open, not decided: whether a returning ticket takes back the turn"; text kept in git.]*

### 4. Diagnosing, Evaluating, Resolving

- **Diagnosing:** an owner picks it up. The category and area are confirmed, and the cause is found. A duplicate, or something already set, is closed with its reason.
- **Evaluating:** the tasks that will fix it are decided, each with its role, action and Done when. Each Done when is a defined check: page, account, width, element, expected value and stage.
- **Resolving:** the tasks run. Building a change is one kind of task, and its stages (Planning, Design, Build, Package, Release, Verifying; 0184 §3) show inside the task, never as the ticket's status.
- **On the page:** one line says where the ticket stands and who acts next, with the same words, counts and lateness on the list and the ticket page.
- **Every button ends in a result:** sending, done, failed or not known. With its answer cut off, a button offers Look now and never acts twice.

### 5. When it stops: Escalated, Pending, late

- **Escalated:** the ticket shows its open question, who answers it at its tier and by when, with an Answer button for that role only (the CTO, move 22223).
- **Escalated with no open question:** it shows "Late step: …" with who restarts it. Restart it sends it back to the status it was in.
- **Late tickets:** a late ticket reads "Late by N days" as words on the ticket and its row, never as a view of its own (moves 22274 and 22354).
- **Time alone never changes a tier** (0184 §2).
- **Pending:** always names its action (requester reply, other ticket, outside service, scheduled date) and resumes by itself.
- **A question for Jason** (Tier V only) reaches him on the ticket, with a reminder after 2 days (0184 §2's notes). His card reads: "This ticket is N days late. You were asked <when>." He answers with Review, Decide and Done, and only his own login approves.

### 6. Replies and drafts

- **Replies:** a reply to the requester is sent from the thread. It's Go only once delivered; a bounce is No-go and escalates.
- **Held replies:** a reply held back by the check is never overridden by staff; it's edited, then sent (the Project Manager, move 22274).
- **Drafts:**
  - A staff draft is hidden after sign-out until the same person signs in, and removed when the ticket closes or after 7 days.
  - Replies to members, and Record on a member's ticket, are kept only until the tab closes.

### 7. Verifying, Resolved, Closed

- **Verifying:** every task done starts Verifying. Each Done-when item gets Go, with its evidence, or No-go, naming the item. No-go goes back to Resolving.
- **Resolved:** the requester is told. Their confirmation or 3 days closes it; "not fixed" sends it back to Diagnosing.
- **Closed:** it reopens only if the same problem is reported again (0184 §2).

### 8. What's built and what isn't

- **Approved, not built:** the design is mockup version 5 (`design/mockups/2487/`, 87 states at 1280 and 390), approved by the Project Manager (move 22429). The build follows `build-notes.md` where it differs from the drawing.
- **Seven releases, in order** (`handoffs/2487-design.md`):
  1. Who can see a ticket.
  2. The list by status.
  3. The ticket page's one line.
  4. Every action ends in a result.
  5. Jason's answer on the ticket.
  6. Create ticket.
  7. Replies and drafts.
- **Three open tickets already name this work:** 1218-00003, 1219-00002 and 1219-00004.

## Ticket fields

| Field | Holds | Set by |
|---|---|---|
| Ticket # | TRV-YYYYMMDD-NNNNN | Code, at intake |
| Channel | Founder, Staff, Customer, Business, Audit, System, Agent | Code, at intake |
| Category | Issue, Request, Question, Correction, Account, Billing, Report, Decision, Alert | The channel or requester at intake; confirmed in Diagnosing |
| Area | Admin module and section, such as Market › Orders | The page or source at intake; confirmed in Diagnosing |
| Badge | Priority and tier, such as Critical III | At intake; the tier rises on escalation |
| Status | One of the nine statuses below | Code, on events |
| Assigned | The owning agent | Still to settle |
| Date / Due | Received, and due by priority | Code |

**Channel** decides who is answered and how the ticket starts. Founder tickets start expedited. Customer and Business tickets are answered in the thread, with a confirmation step.

**Category** is the type of ticket, which sets the playbook. **Area** is where it sits in the system, which sets the owning lane.

A ticket can’t enter the queue without a category and an area. If Diagnosing has to correct a channel’s category again and again, that channel’s intake form or mapping is fixed.

## The badge

One icon shows how urgent a ticket is and who has authority over it, for example **Critical III**.

| Part | Values | Shown as |
|---|---|---|
| Priority | Critical, Urgent, Due, Routine | Colour and shape (Critical is a red hexagon) |
| Tier | I–V: specialists; specialists under their manager; lane manager; executive; Founder | Roman numeral |

Escalating raises the numeral, for example Critical III to Critical IV, and the thread records why. Tier V means Jason decides. The queue sorts by the badge: Critical first, and the highest tier first within each priority.

## Statuses

Status is where the ticket sits right now, based on its condition. Only code changes it, on the event that moves it, and every change writes a line to the thread with the time, the agent and the reason. A ticket that passes its time allowed escalates one tier.

| Status | Where the ticket is | Leaves when (goes to) | Time allowed (Critical / Urgent / Due / Routine) |
|---|---|---|---|
| Incoming | Received, not yet looked at | An owner picks it up (Diagnosing) | 1 min / 15 min / 4 h / 1 day |
| Diagnosing | Finding the cause; category and area confirmed | Cause found (Evaluating), or a duplicate or already settled (Closed, with reason) | 15 min / 1 h / 4 h / 1 day |
| Evaluating | Reviewing the diagnosis and deciding the tasks that will fix it | Tasks set (Resolving), or a higher tier is needed (Escalated) | 15 min / 1 h / 4 h / 1 day |
| Resolving | The tasks are being carried out | All tasks done (Verifying), waiting on a named action (Pending), or a higher tier is needed (Escalated) | 45 min / 2 h / by due date / 1 day |
| Escalated | Moved up a tier for a decision or help; the badge shows the new tier | The higher tier acts (back to where it was) | 30 min / 2 h / 1 day / 1 day, then up another tier |
| Pending · action | Waiting on a named action (sub-classes below) | The action is done (back to where it was) | By sub-class |
| Verifying | Checked independently against its Done when | Pass (Resolved), or fail (Resolving, with the gap named) | 5 min / 15 min / 1 h / 4 h |
| Resolved | Fixed and verified; the requester is told | The requester confirms, or 3 days pass (Closed); “not fixed” sends it back (Diagnosing) | 3-day window |
| Closed | Finished | Reopens only if the same problem is reported again | — |

**Pending sub-classes.** A ticket can’t enter Pending without one of these and its detail.

| Pending · action | Must show | Ends when | Time rule |
|---|---|---|---|
| Requester reply | What was asked, and when | They reply | Reminder at 2 days, closed with a note at 7 |
| Other ticket | Its ticket number, linked | That ticket closes | That ticket’s own times |
| Outside service | The provider and what was asked | The service responds | Checked when expected; flagged if no reply |
| Scheduled date | The date | The date arrives | Resumes by itself |

## The ticket page

The layout follows Jason’s mockup of 2026-12-18.

- **Summary panel:** ticket #, sent by, channel, category, area, assigned, status, date, due and badge.
- **Request:** the original request as received: who sent it, what happened, the URL, and any attachments.
- **Resolution tasks:** the steps decided during Evaluating, each with its agent and status and a count of how many are complete. Building a change is one kind of task; its release progress shows inside that task, not as the ticket’s status.
- **Activity and response thread:** every status change, action and reply, timestamped, with the agent. Replies to the requester are sent from here.
- **Buttons:** Diagnostic (starts or reruns the diagnosis), Escalate (raises the tier, with a reason), Respond (replies to the requester), Save, and Mark Done (only when every task is complete; it starts Verifying).

## Decided (Jason, 2026-12-18)

| Topic | Decision |
|---|---|
| Pulse | Pulse becomes an inbox for receiving and managing communications, not for processing tasks. Its redesign is deferred. |
| Existing Work queue | Converted into this new setup: its tickets and data migrate into the support queue. |
| Ownership | Jason works the queue himself to begin with, firing site actions, agent work and session work from the ticket by hand. Default ownership by an area’s lane waits until the PM is proven to function. |
| Intake | Most intake comes from buttons, actions and form submits with predefined datasets. The intake forms are defined once the basic system can receive data. |
| Playbooks | One per category. The actions a ticket’s playbook calls on are redefined for this queue rather than carried over from the old pipeline. |
| First build | 1. A visual mockup of the queue and ticket page. 2. A migration plan for the existing system and its data. 3. Implemented as a direct release by a session through the release path, bypassing the broken agent pipeline, so it goes online and works. 4. The old development Work queue page is then removed. |

## What the queue doesn’t fix on its own, and how we fix it

### 1. Faults in the release path

Jason’s direction (2026-12-18): every process has a specific way of being done, a go/no-go result, and an evidence trail that makes a failure easy to diagnose.

| Fault | Rule |
|---|---|
| Staging sign-ins dropping (a temporary condition) | A pre-check confirms the connection before any check runs. If it’s down, it waits and retries. If no connection can be made, it raises an alert. **An alert escalates the ticket it affects; it never creates a new ticket.** |
| Staging checks blocking correct releases | A process failure. See “How the staging checks fail” below |
| Verification | Verifying is a task with a fixed method and a go/no-go result. Each Done-when item is either Go, with its evidence (the page, the account, what was seen), or No-go, naming which item failed and why |
| Hand uploads | Jason has a direct upload route for the rare urgent fix. It bypasses staging and verification, is logged as a delivery so the sync keeps it, and is recorded on its ticket |

### How the staging checks fail

When a release reaches staging, the site runs these checks before it can publish:

| Check | What it does |
|---|---|
| Code checks (zip check) | Only in-scope files changed, nothing removed, the named tests exist and pass |
| Before-and-after look | Opens the pages the release touches, as each test account, at 1280 and 390, before and after, and compares them |
| Harm checks | Access (no one sees what they shouldn’t), nations’ held names, server errors, sideways scroll on the phone |
| Staging Done-when items | The ticket’s success criteria that can be shown on staging |

This week’s false blocks came from five causes:

| Cause | Example | The process fix |
|---|---|---|
| Done when written as free text, matched word for word | The Report, #735 panel: the expected words weren’t found | Each Done-when item is a defined check (page, account, element, expected value), not a sentence |
| Checked with the wrong account or address | Admin pages read as a non-staff account; ?sreport against ?tab=report | Each check names its account and address, and the address must exist before the check runs |
| Pages the release didn’t touch, or problems that were already there | Map colours on /directory/ | Only pages the release changes can block. Problems that were already there go to the audit as tickets |
| The environment, not the release | Database drops, a 45-second page | Pre-check the environment first; if it fails, the result is “couldn’t check”, not “failed” |
| Tests missing from the release | #677 and #678 | The code check refuses the release before it reaches staging |

### Checks move to the stage where they belong

Jason’s direction (2026-12-18): each check runs as early as it can. A release receives valid, ready-to-go files and only has to apply them. Problems are designed and built out up front, not left for release or verification to find. Verification on live then catches the unexpected.

| Stage | Checks done here | Go/no-go before moving on |
|---|---|---|
| **Planning** | The ADR check (is it already set? cite the decision); the governance check (lane, tier, high-risk territory, the Prior Ruling Check); any ruling needed, including Tier V, obtained here; scope and the files touched; each Done-when item written as a defined check (page, account, element, expected value) | Every decision settled and cited, and no open governance question. Nothing enters Design with a ruling still pending |
| **Design** | The mockup at 1280 and 390, every state (empty, error, recovery), wording, brand, simplicity, what each account type sees, privacy and held names on every surface | Design approved, plus the Tier IV sign-off if a high-risk territory is touched |
| **Build** | The builder renders the changed pages at 1280 and 390 against the approved mockup, runs the named tests and access tests, and checks migrations run twice safely, all from the newest live copy | Every test passes, and the evidence is attached to the package |
| **Package (at send)** | Code check only: files in scope, nothing removed, tests and evidence present, design approval and sign-offs present, built on the newest live copy | A refusal at the door with the reason. Nothing invalid reaches staging |
| **Release** | Its one task: confirm the environment is up, apply the files, run migrations, smoke-check that the changed pages load without a server error, publish, sync, byte check | Live and byte-checked. A failed smoke check rolls back automatically |
| **Verifying (live)** | Each Done-when item as a defined check, Go or No-go with evidence, plus the audit team’s watch for anything unexpected | Go: Resolved. No-go: back to Resolving with the item named |

The before-and-after look on staging is retired. Its work happens at Design (how it should look) and at Build (that it does look that way). Release keeps only a smoke check, so a broken file can’t reach live.

### File claims: taken at plan approval, kept from blocking others

Jason’s direction (2026-12-18): when a plan is approved, its files are checked out, so what is designed is exactly what goes live. Those files are then held from Design until live, so claims must not bog the queue down.

| Rule | How it keeps work flowing |
|---|---|
| **Claim parts, not whole files** | Code is claimed by function, `faq.md` by section, a page by its section (0183 §6). Two tickets can change the same file in different places |
| **Two strengths of claim** | At plan approval the parts are *reserved*: others can still plan against them, but not build. At Build start they are *locked*: only the holder writes |
| **One release for shared work** | When a new plan needs parts already reserved and the changes fit together, it joins the holder’s release instead of waiting |
| **Otherwise it waits visibly** | The new ticket goes to Pending · Other ticket, naming the holder. It resumes by itself when the holder’s claim is returned |
| **Priority can take a reservation, never a lock** | A Critical ticket can take a part that is only reserved, and the holder re-plans. Nothing can take a part that is locked during Build |
| **Claims return automatically** | Returned at live plus the byte check, and immediately when a ticket is cancelled, escalated past its plan, or closed |
| **Claims expire with the stage** | A claim held past its stage’s time allowed escalates the ticket. It is never held silently |
| **Plans stay small** | Planning splits large changes into small releases, so each hold is short |
| **Visible on the queue** | A claims view shows every held part, its ticket, its strength and its expected release time |
| **Hot files get split** | Files that are often contended (such as TaskCall.php, GaugeTasks.php and faq.md) are measured and split into smaller files over time |

**The claim is a task on the ticket.** Approving the plan creates a “Claim files” task, listing each claimed part with its strength. The claim is controlled from that task, like any other action:

| Control | What it does | Guard |
|---|---|---|
| Release part | Returns one part. Tickets waiting on it resume by themselves | Not allowed while that part is mid-build, unless the build task is paused first |
| Release all | Returns every part, for example when the ticket is put on hold or re-planned | The same guard; pending build tasks are paused |
| Lock to reserve | Downgrades a lock to a reservation when building pauses | Only when no build task is running |
| Transfer | Hands parts to another ticket, for example when two tickets merge | Both tickets record the transfer |
| Extend | Keeps the claim past its stage’s time allowed | A reason is required, and it escalates one tier |
| Add part | Adds a part found during Design or Build | Only if it’s free, or it joins the holder’s release |

- **Who may use them:** the ticket’s owner and the PM, the Tier IV executive for high-risk territories, and Jason always.
- **Every use writes to the thread:** who, what, and why.
- **Undo:** a release can be undone within a short window, if no other ticket has taken the part in the meantime.

### 2. Every session, agent, process and task has set parameters

When we plan, design, build, implement or verify, each run follows established rules, routes and steps, so we always get what is expected.

| Each process defines | For example (Verifying) |
|---|---|
| Trigger: what starts it | All tasks done, or the Verify button |
| Inputs: what it must be given | The ticket’s Done-when items, each as a defined check |
| Steps: the exact method | Pre-check the environment, run each check, record the evidence |
| Who runs it, and its limits | The audit team; 15 minutes, a cost cap |
| Output: the go/no-go result and its evidence | Go or No-go per item, written to the thread |
| On failure | No-go goes back to Resolving with the item named; “couldn’t check” escalates the ticket |

### 3. Minimising Jason’s manual work

Still to define in detail. The direction is that playbooks pre-fill tasks, trusted playbooks run by themselves, and Jason sees only what needs him.

## Making it run

### How we know it works

Success comes in three steps, each built on the one before (Jason, 2026-12-18):

1. **Works:** we can start a ticket and take it from start to finish fast and accurately, without the system breaking.
2. **Consistent:** every ticket goes through the same way, every time.
3. **Productive:** from there, more tickets go through, faster, with less of Jason’s time.

### Until the queue page is built

- Tickets are made and moved with the existing tools (`queue.py`, `ticket.py`), using the new fields and statuses in their notes.
- One session per task, started from its ticket with the ticket number, the task, the expected result and its limits.
- The stage gates are applied by hand and recorded on the ticket.
- The old agent pipeline stays off.

### Playbooks start from the agents’ existing rules

Each role already has defined steps: the Team page’s role steps (`TeamRunner::ruleData`, handoffs/team-agents-rules.md), the agents’ tool rules (`TaskCall::RULES`) and the design reviewers (`DesignGate::ROLES`). These are regrouped by category into playbooks. Each step becomes a task with an action from the catalogue, an owner and a Done when. Issue, Request and Question come first.

### How a Done-when item is written

Each item is one defined check, in a fixed form:

| Part | Example |
|---|---|
| Page or endpoint | /admin/market/orders |
| Account | Test Executive (staff) |
| Width | 1280 and 390 |
| Element or data | The order row’s status chip |
| Expected | Shows “Paid” within 5 seconds of payment |
| Stage | Build (test), or live (Verifying) |

A sentence that can’t be put in this form is rewritten in Planning, before Design starts.

### Staging’s role

A release lands on staging first. Staging runs the environment pre-check and the smoke check, then publishes. Nothing else is judged there.

### One source of truth

The repo is the authority: claude-docs/support-queue-design.md, claude-docs/ticket-blueprint.md, claude-docs/support-queue-actions.md and decisions/0184. These Claude Docs are working views. A change agreed here is written to the repo the same day, and each change is recorded on its ticket.

### Jason’s workload

Jason does tasks by hand at first. Each manual task is then replaced by an autonomous agent that proves it is reliable and productive, one task at a time.

Note, 2026-12-18 (Jason, ~19:10 UTC): "I did say manual in regards to how we are processing start to end tasking, but not manually doing a task." So "by hand" means Jason steers the process. Tasks are run by their agents with the existing tools (TeamRunner::route, TaskCall, pm-task.yml for support tasks), and a task never waits on him to do it. A task with no runner escalates to the senior CEO (#2263 r5f).

## Concept approved (Jason, 2026-12-18)

- **Agents:** code runs each process to its specific method, and agents are given access to those tools. Agent logic is added one agent at a time later, deferred until the basic support-ticket framework is running.
- **Audit and Verify:** Verify is a fixed code procedure with a go/no-go result per item. Every action reports a confirmed result as standard: Go or No-go with its evidence (what was checked, how, and the raw proof, such as the page read, a screenshot or the record). A result without evidence is never a Go. *[Replaces 2026-12-18: "Until it has been proven on 10 tickets, Jason or a session following the same procedure confirms each result."]*
- **Reply:** Go only once delivered (by the site’s email and the requester’s account inbox). A bounce or failure is No-go and escalates the ticket. A ticket can’t reach Resolved without a delivered reply.
- **Escalate:** runs the decision tree to pick the next tier and role, and records the path in the thread.
- **Decision Brief:** a fixed four-part format enforced by code (the area or rule; the options and their trade-offs; the recommendation; Jason’s choices as buttons). Written in plain words by the Executive Translator, delivered by the Tier V filter and one email with a link, and answered with a button.
- **Migration map:** defined after the new page is built. Until then, nothing is lost: the old data is backed up, kept readable, and never deleted.
- **Governance:** modify, not replace. 0183 gets a dated conversion note, the blueprint is updated, and CLAUDE.md is changed in place. A new decision only for what is genuinely new.
- **Old pipeline:** switched off. The pm-run and pm-task workflows were disabled on 2026-12-18. The sync, site audit, live read, release inbox and site stay on.

## Order of work

- [x] Switch off the old agent pipeline.
- [x] Governance conversion and the action catalogue (documents only, one session; PR #2668).
- [ ] Release-path fixes as one release: environment pre-check, alerts that escalate, the direct upload route, the package check at the door. Proven with one small test release.
- [x] Mockup of the queue and ticket page at 1280 and 390, reviewed by Jason (#2487: version 5, move 22411; approved, move 22429).
- [ ] Build the queue and ticket page as a direct release; then define the migration map and migrate.
- [ ] Move the queue's records into the site's database and its timers onto events (#2508, moves 22266 and 22277).
- [ ] Remove the old Work queue page.
