<!-- Machine-readable twin: releases/support-queue-actions.json. Generated from it; edit the JSON, then regenerate. Independent of any app code (documents only, 2026-12-18; decisions/0184 §5). -->

# Support queue: the action catalogue

Dec 18, 2026. Every process has a trigger, inputs, steps, a runner, limits, a go/no-go output with evidence, and a failure rule (Jason, 2026-12-18; `claude-docs/support-queue-design.md` §2). Code runs each process to its method; agents are given access to these tools, and agent logic is deferred. Times are Critical / Urgent / Due / Routine. Only code changes a ticket's status (decisions/0184 §2). **Standard for every action (Jason, 2026-12-18):** Every action reports a confirmed result as standard: Go or No-go with its evidence (what was checked, how, and the raw proof, such as the page read, a screenshot or the record). A result without evidence is never a Go. Each output below therefore includes its evidence. **No dead ends (Jason, 2026-12-18 ~18:20 UTC):** every No-go, "couldn't check" and time-exceeded result names its next step, with an owner and a time: rework with the gap named, Pending with its sub-class, or escalate with the route. A result with no next step is refused by code (playbook_check, the gate tools). This is R26 (never a dead end) extended to process.

## Diagnose

**Trigger:** Ticket enters Incoming and an owner picks it up; or the Diagnostic button (start or rerun)

**Inputs:**
- Ticket request as received (sender, what happened, URL, attachments)
- Channel
- Category and area as set at intake

**Steps:**
1. Run the decision tree's Q1: ADR check over decisions, faq.md, Terms/Privacy, outside-services registry; cite file and section
2. Look for a duplicate: one open ticket per cause (TicketGuard); merge repeats into it
3. Reproduce or locate the cause (logs, page, data), recording evidence
4. Confirm or correct category and area; if a channel's category is corrected repeatedly, flag its intake mapping
5. Status to Evaluating (cause found) or Closed (duplicate or already set, with the citation)

**Who runs it:** Code first (checks, guard); the owner (Jason, then the PM) for judgement; a session mirrors the role (R0)

**Limits:** Time allowed 15 min / 1 h / 4 h / 1 day (C/U/D/R); cost cap per call kind (0183 §5)

**Go/no-go output:** Go: cause found and cited, category and area confirmed. No-go: cause not found, which escalates one tier with what was tried. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Not found in time: Escalated, badge tier +1, thread line with the reason; environment failure is 'couldn't check', not failed

*Sources:* decisions/0183 §5, §7; ticket-blueprint Steps 2-3, 13; 0184 §1-§2

## Plan

**Trigger:** Status Evaluating with a development or change task; or the Plan button

**Inputs:**
- Diagnosis and cited decisions
- Lane, tier, high-risk territory
- Goal and in-scope files
- Existing tools and functions available to reuse, found in the repo and on live (cited)

**Steps:**
1. Prior Ruling Check (Tier IV): implements/enforces/repairs an ADR, or goes to Tier V
2. Obtain every ruling now, Tier V via Decision Brief; nothing enters Design with a ruling pending
3. Write scope and the in-scope files
4. Write each Done-when item as a defined check: page, account, element, expected value, marked pre-release, release or live
5. Create the Claim files task: parts reserved
6. Write the integration map: the path end to end (for an admin page: manifests, router, section render, endpoint, library, tables); the data and structures it reads and writes, and where they live on live versus in the repo (for example, migrations run at release and aren't kept on live); the existing tools and functions it reuses, cited; the new tools and functions it needs, each built before Design; and, for each Done-when, the tool and account that will run it on live
7. Split large changes into small releases

**Who runs it:** The deciding PM (an agent or a session mirroring it); the lane's roles propose; Tier IV executive for high-risk territory

**Limits:** Time 5 min / 15 min / 60 min / 4 h; terms lock at approval; a later change is a recorded change by the owner (0183 §1.4)

**Go/no-go output:** Go: every decision settled and cited, no open governance question, Done-when all defined checks, parts reserved, and the integration map complete. No-go: names the missing ruling, the undefined item, or a Done-when with no tool to run it on live. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** A question not set is recorded once in the thread and the ticket waits Pending · Requester reply or Other ticket; a clash on parts goes Pending · Other ticket (not a failure)

*Sources:* decisions/0183 §2, §6; 0180 tiers; ticket-blueprint Steps 2, 4, 5; design doc 'Checks move to the stage where they belong'; decisions/0184 §3 note of 2026-12-18 (~17:25 UTC)

## Design

**Trigger:** Plan Go on a ticket whose change is visible to people (skipped, recorded, for code-only work)

**Inputs:**
- Approved plan and Done-when checks
- Brand tokens and the standards (decisions/0058, R17, R18)
- The integration map from Planning

**Steps:**
1. Mockup at 1280 and 390 showing every state (empty, error, recovery)
2. Review: wording, brand, simplicity, what each account type sees, privacy and held names (0066) on every surface
3. Up to 3 review rounds, each reviewer returning pass or listed changes
4. Tier IV sign-off if a high-risk territory is touched
5. Confirm the integration map: the design fits the path, data and structures, and tools it names

**Who runs it:** Public UI/UX designers; the Design reviewer; Simplicity Guardian; Editorial Director; Privacy & 0066 Guards; account advocates

**Limits:** Review 15 min per round, 25 min to produce; 3 rounds, then the PM splits or escalates

**Go/no-go output:** Go: design approved (plus Tier IV sign-off where needed), the mockup attached to the ticket. No-go: changes listed per reviewer, or the design does not match the integration map (back to Planning). Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Round 3 unresolved: Escalated one tier; a Tier V question becomes a Decision Brief

*Sources:* ticket-blueprint Step 5; decisions/0058; R7, R17, R33

## Build

**Trigger:** Design Go (or Plan Go for non-visual work); Locks the reserved parts at start

**Inputs:**
- Approved plan and mockup
- Newest live copy of each in-scope file (fetched again before work)
- Locked claims
- The integration map from Planning

**Steps:**
1. Lock parts (reserved to locked)
2. Confirm the integration map; build the new tools and functions it names and reuse the cited existing ones
3. Build only in-scope files, PHP 8.0, migrations safe twice (R11, R34, R37)
4. Render changed pages at 1280 and 390 against the mockup; no sideways scroll
5. Write and run the named tests, access tests and the chain test; add the FAQ entries (R16)
6. Attach evidence (test output, screenshots) to the package

**Who runs it:** A builder session or agent, on the cheapest model that does it well; never the one who verifies (0183 §1.4, §10)

**Limits:** Time 15 min / 30 min / 2 h / 8 h; 200k context handoff at a handoff point (R6); cost over 2x the kind's norm trips a guard rail

**Go/no-go output:** Go: every test passes, render matches the mockup, evidence attached. No-go: failing test, mismatch with the mockup, or mismatch with the integration map named. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Rework in the same call; two failures in the stage escalate; short capacity is Delayed and resumes by itself (0183 §4.5)

*Sources:* decisions/0183 §2, §4.5, §6, §10; R6-R8, R10, R16

## Send (Package)

**Trigger:** Build Go; the builder runs send.py

**Inputs:**
- The release zip with real paths
- Named tests and evidence
- Design approval and sign-offs
- Ticket number in release.json

**Steps:**
1. Zip check at the door: only in-scope files, nothing removed (no --drops without the recorded Prior Ruling Check), no bootstrap-super-admin.php, no dotfiles or app/storage
2. Built on the newest live copy (refuse a stale base)
3. Tests and evidence present; approvals present
4. Place in releases/inbox/ with a delivery log entry

**Who runs it:** Code (tools/page-audit/send.py)

**Limits:** Instant; refusal is final until fixed at the cause (R8)

**Go/no-go output:** Go: accepted into releases/inbox/. No-go: a refusal naming the file or missing item; nothing reaches staging. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Fix at the cause and send again; never a workaround; two refusals in a stage escalate

*Sources:* R10, R8; tools/page-audit/send.py; 0184 §3

## Release

**Trigger:** A package accepted into releases/inbox/ (the release ping)

**Inputs:**
- The accepted package
- Ticket's Done-when checks marked release

**Steps:**
1. Environment pre-check: confirm connection, database and staging sign-in before any check; if down, wait and retry; if no connection, raise an alert that escalates the ticket and never opens a new one
2. Apply files; run migrations (oldest first, safe twice)
3. Smoke check: changed pages load without a server error
4. Publish; the 3-way sync starts on the Live event; the site byte-checks every file (ReleaseWatch)
5. Return claims at live plus the byte check

**Who runs it:** Code (Releases, ReleaseWatch); Staging & Release Workers propose next steps on a stop

**Limits:** Time 15 min / 30 min / 2 h / 8 h; one release at a time until parallel releases are live (R10)

**Go/no-go output:** Go: live and byte-checked. No-go: smoke check or byte check failed. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** A failed smoke check rolls back automatically and returns the ticket to Resolving with the reason; an environment failure is 'couldn't check'; after two withdrawals the PM splits, rescopes or closes

*Sources:* decisions/0159, 0165, 0179, 0183 §12-13; R10; design doc 'How the staging checks fail'

## Verify

**Trigger:** All tasks done (Mark Done), or the Verify button; status Verifying

**Inputs:**
- Each Done-when item as a defined check (page, account, element, expected value)
- Live release record

**Steps:**
1. Pre-check the environment
2. Run each check as its named account at its named address (the address must exist); read only, change nothing
3. A page that can't be read is re-read twice, then 'couldn't check' (never passed unread)
4. Record evidence per item (the page, the account, what was seen)
5. Audit team's watch for anything unexpected; a finding not caused by the release opens an Audit ticket and does not block

**Who runs it:** Fixed code procedure. The builder never verifies its own work. *[Replaced 2026-12-18: "until proven on 10 tickets, Jason or a session following the same procedure confirms each result".]*

**Limits:** Time 5 min / 15 min / 1 h / 4 h; a cost cap

**Go/no-go output:** Go (per item, with evidence): the ticket moves to Resolved once a Reply is delivered. No-go: names which item failed and why. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** No-go: back to Resolving with the gap; 'couldn't check': Escalated; roll back first if leaving it causes harm (money, data, privacy, nations' land, a broken page)

*Sources:* ticket-blueprint Step 11; design doc 'Concept approved'; 0183 §2

## Reply

**Trigger:** Respond button; Resolved pending; or a Pending · Requester reply question

**Inputs:**
- Ticket thread
- Requester's channel and account (email, account inbox)
- The wording, checked in plain words (R25, R26)

**Steps:**
1. Compose from the thread; check nothing private or held is included
2. Send through the site's own email and the requester's account inbox
3. Record delivery in the thread

**Who runs it:** The owner or the lane's Customer Service role; code sends

**Limits:** Immediate; reminder at 2 days and closed with a note at 7 for a question

**Go/no-go output:** Go only once delivered (email and account inbox). No-go: a bounce or failure. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** A bounce escalates the ticket; a ticket can't reach Resolved without a delivered Reply; never a dead end (R26)

*Sources:* design doc 'Concept approved'; decisions/0167; R19, R26

## Correct data

**Trigger:** A Correction or Account ticket whose tasks name a data fix

**Inputs:**
- The record and field, current and corrected value
- The ticket's data_reason
- The rule set for it (0066 held names, ledger rules)

**Steps:**
1. Back up the rows first
2. Apply through the module's own endpoint (Access::can()), not by hand SQL; UPDATE/DELETE carry a data_reason (R11)
3. Never overwrite a person's words (0164); nations' land through Landmarks::visibleSql() (R33)
4. Write the Undo
5. Record before and after on the ticket

**Who runs it:** Code, called by the owner; money records only by the CFO under 0178 (never Undo for money)

**Limits:** Within the area's access; high-risk territory needs the Tier IV review first

**Go/no-go output:** Go: after-value read back equals the corrected value. No-go: mismatch. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Restore from the backup; a major data change goes to the CIO; escalate on two failures

*Sources:* R5, R11, R29, R33; decisions/0066, 0178, 0164

## Change setting

**Trigger:** A Request or Decision ticket whose task names a setting

**Inputs:**
- The setting, its module and section (manifests.php)
- Old and new value
- The decision it carries out (cited)

**Steps:**
1. Check the decision already sets it; a new setting outside an approved plan needs its confirmation (R3a)
2. Change through the admin module with Access::can()
3. Read back the value; record old and new on the ticket
4. Provide Undo (an Edit for entered values)

**Who runs it:** Code; the owner or the lane's role within authority

**Limits:** A high-risk setting needs the Tier IV executive; money rules the CFO

**Go/no-go output:** Go: new value read back live. No-go: unchanged or different. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Revert to the old value; escalate

*Sources:* R3, R3a, R14, R23; decisions/0109

## Escalate

**Trigger:** Two failures in a status, a guard-rail trip, a lost call, a held gate, time allowed passed; or the Escalate button with a reason

**Inputs:**
- The ticket
- The reason
- The current badge

**Steps:**
1. Run the decision tree to pick the next tier and role (Q2 lane, Q3 tier, Q4 high-risk, Q5 Prior Ruling Check)
2. Raise the badge numeral (e.g. Critical III to Critical IV)
3. Set status Escalated; record the path and reason in the thread
4. The higher tier clears it within the ticket's terms and records 'Escalation done: ...'

**Who runs it:** Code picks the route; the escalation role judges

**Limits:** Critical 30 min, Urgent 2 h, Due and Routine 1 day, then up another tier

**Go/no-go output:** Go: 'Escalation done: ...' recorded and the ticket returned to where it was. No-go: time passes and the tier rises again. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Tier V goes to the CEO, then a Decision Brief; never to Jason below Tier V

*Sources:* decisions/0183 §7; ticket-blueprint Steps 2, 12; R20

## Decision Brief

**Trigger:** A Tier V question after the ADR manager answers 'open'

**Inputs:**
- The question, its area or rule
- Options with trade-offs
- The recommendation
- The ADR manager's check ('already set' or 'open')

**Steps:**
1. ADR manager check first; 'already set' answers it without a brief (R20)
2. Fixed four parts enforced by code: 1 the area or rule; 2 the options and trade-offs; 3 the recommendation; 4 Jason's choices as buttons
3. Plain words by the Executive Translator; opens 'Decision (nothing changes on the site yet)...' or 'Release (live within minutes...)...'
4. Delivered by the Tier V filter and one email with a full link (R21)
5. Answer by button is recorded as a decision and the ticket resumes

**Who runs it:** Executive Translator & Briefing Lead; the CEO sends; code enforces the format

**Limits:** One brief per decision; no reminder loops

**Go/no-go output:** Go: the brief passes the four-part check and is delivered. No-go: a missing part, refused by code. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Reworded and resent; an unanswered brief leaves the ticket Pending · Requester reply (Jason), never auto-approved

*Sources:* R20, R21; decisions/0180, 0183 §1.1; design doc 'Concept approved'

## Claim controls

**Trigger:** The Claim files task's buttons on a ticket

**Inputs:**
- The task's parts and strengths (reserved or locked)
- A reason where required

**Steps:**
1. Release part: return one part; waiting tickets resume (guard: not mid-build unless the build task is paused)
2. Release all: return every part (same guard; pending build tasks paused)
3. Lock to reserve: downgrade when building pauses (only when no build task runs)
4. Transfer: hand parts to another ticket (both record it)
5. Extend: keep past the stage's time (reason required; escalates one tier)
6. Add part: add one found in Design or Build (only if free, or it joins the holder's release)
7. Every use writes who, what, why to the thread; a release can be undone in a short window if no one took the part

**Who runs it:** The ticket's owner and the PM; the Tier IV executive for high-risk territory; Jason always (code enforces)

**Limits:** A Critical ticket may take a reservation, never a lock; claims lapse after 12 h silent (R6)

**Go/no-go output:** Go: the part's state changed and the claims view shows it. No-go: a guard refused, naming it. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Refused control leaves the claim as it was and says why; claims return at live plus the byte check, and on cancel, escalation past the plan or close

*Sources:* decisions/0183 §6; design doc 'File claims'; tools/page-audit/checkout.py

## Direct upload

**Trigger:** Jason's direction for a rare urgent fix (the ticket must exist; a session acts on his recorded direction only)

**Inputs:**
- The files and the ticket number
- Why it is urgent

**Steps:**
1. Run the same zip refusals (dropped files, secrets, bootstrap-super-admin.php, dotfiles)
2. Send straight through the release path, bypassing staging and Verifying
3. Log it as a delivery so the sync keeps it; byte-check
4. Record who, why and the files on the ticket
5. The ticket then goes to Verifying as usual

**Who runs it:** Jason (or a session on his recorded direction)

**Limits:** Rare; one release at a time; never for data changes needing a backup first

**Go/no-go output:** Go: live, logged, byte-checked and recorded. No-go: a refusal or a byte mismatch. Evidence is part of the output: what was checked, how, and the raw proof (the page read, a screenshot or the record); a result without evidence is never a Go.

**On failure:** Roll back by the delivery log; escalate to the CTO

*Sources:* R10, R2; 0184 §6; design doc 'Hand uploads'
