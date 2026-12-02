# The 42 agents' rule changes, in the four waves' order (for the Founder's one approval)

Ticket: "Agent online 01 (wave 1): Project Manager (8), upgraded in place" (task-seed-6). Jason's ruling B (decisions/0180 §2, #1681):
one approval covers all 42 agents' rule changes, provided he has seen them listed. This is that list. Written by the release line
(2026-11-28) from the live `TeamRunner.php` (mirror 5b39084), the ready drafts in `research/ai-results/ready/team-*`, and each
role's mandate on the live roster (decisions/0180's appendix, `2026-11-26_0180_tiers_roster.sql`).

## What a "rule" is here

The decision tree's approval is tied to `TeamRunner::ruleData()`: each step's name, its role, the Permissions action it asks for and
that action's default, what the step does at each ceiling (acts, proposes, off), what it may cost, the ceilings, the high-risk
territories and the word lists. A step's description and its code are not in it: "a fingerprint of its rules, not its wording".

**Live today (already approved once):** gate (Project Manager), handoff (System Architect), brief (Translator), audit (Operations &
Reconciliation Manager). Every step costs $0 and calls no paid AI or outside service.

**Three rules that come once, with agent 01, and apply to every agent:**
- `STEP_AI`: each step's order of reasoning: code first, then the agents' paid API, then a session.
- `AGENTS_API_LIVE = false`: the agents' paid API is off. Turning it on is its own rule change and its own approval.
- `STALL_DAYS = 3`: how long a ticket sits before the Project Manager's stall step notices it.

**In the list:** "drafted" means the batch wrote the step and its file is in `research/ai-results/ready/`; "verified" means the release
line ran its tests on the live copy; "planned" means no draft exists: the step is written here from the role's mandate, for the
Founder to see, and is designed with the agent's own release. Every planned step only proposes (a person accepts), costs $0, and
asks Permissions for `team.<step>` with the role's own level. The batch's team drafts for the other roles (jobs 18, 18b, 18c) came
back empty (0 bytes), so nothing more than the mandate exists for them.

| # | Wave | Agent (role in 0180) | Step it adds | What the step does | When it acts | State |
|---|---|---|---|---|---|---|
| 01 | 1 | Project Manager (8) | `sequence` | Proposes a Work ticket's priority from what it depends on: its goal, or the tickets waiting on it. Never over a priority a person set | proposes at every ceiling | drafted, verified (50 + 9 + 85 checks) |
| 01 | 1 | Project Manager (8) | `stall` | Finds a Priority 1 or 2 Work ticket idle 3 days at its stage and opens one "Unstick" ticket in its lane; if that sits 3 days too, asks a session once | proposes at Planning; acts from Building on, with Undo | drafted, verified |
| 02 | 1 | Staging & Release Workers (22) | `release-watch` | Proposes the next step for a release that stopped on staging (a failed check, a look that didn't finish): send again, withdraw, or Roll back by the rules | proposes at every ceiling | planned |
| 03 | 1 | Operations & Policy Director (16) | `policy` | Proposes the operating procedure and time limit that apply to a ticket, from the routing policy | proposes at every ceiling | planned |
| 04 | 1 | IT Manager (11) | `triage` | Proposes a triage for a Work ticket in the IT Manager's lane: its tier, the checks its specialists record, and where any reasoning goes | proposes at every ceiling | drafted, not verified |
| 05 | 1 | Chief Operating Officer (3) | `tier4-ops` | Proposes the Tier 4 review of a change in the Project Manager's and Customer Service Manager's lanes, with the Prior Ruling Check | proposes at every ceiling | planned |
| 06 | 2 | Build & QA Sessions (21) | None | None: it is the Claude Code session a build brief goes to, never a step on the platform | as today | no rule change |
| 07 | 2 | Schema & Migration Guards (24) | `schema` | Proposes a migration's tier from what it does: only adds (Tier 2), or updates, deletes, drops, renames, truncates or alters a column (a high-risk territory) | proposes at every ceiling | planned |
| 08 | 2 | Privacy & Decision 0066 Guards (25) | `privacy` | Proposes the privacy and 0066 check for a ticket: held names, and every surface that could expose them | proposes at every ceiling | planned |
| 09 | 2 | System Architect (20) | None | None new: it keeps its live step, handoff (writes a Building ticket's build brief) | as today | no rule change |
| 10 | 2 | Operations & Reconciliation Manager (23) | None | None new: it keeps its live step, audit (the daily health and drift audit) | as today | no rule change |
| 11 | 2 | Executive Translator & Briefing Lead (28) | None | None new: it keeps its live step, brief (proposes a Resolution brief's words) | as today | no rule change |
| 12 | 3 | Editorial Director (12) | `editorial` | Proposes an Editorial lane ticket's checks as steps: the FAQ, the words, 390px, one clear next action, a territory's Tier 4, held names, a person's words | proposes at every ceiling | drafted, not verified |
| 13 | 3 | Front-End Content Writers (26) | `content` | Proposes an editorial Work ticket's goal, scope and Done when from its kind (FAQ, words, guide, listing); a person accepts | proposes at every ceiling | drafted, not verified; the draft names the role "content-writers", the live slug is "content-editor" |
| 14 | 3 | Test-account advocate A1 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 15 | 3 | Test-account advocate A2 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 16 | 3 | Test-account advocate A3 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 17 | 3 | Test-account advocate A4 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 18 | 3 | Test-account advocate A5 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 19 | 3 | Test-account advocate A6 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 20 | 3 | Test-account advocate A7 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 21 | 3 | Test-account advocate A8 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 22 | 3 | Test-account advocate A9 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 23 | 3 | Test-account advocate A10 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 24 | 3 | Test-account advocate A11 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 25 | 3 | Test-account advocate A12 | None | An advocate only looks: it never works a ticket and has no step in the runner (`TeamRoster::can` refuses it). Its audit of the live site opens tickets from outside the decision tree | never acts | no rule change (the draft, `team-advocates`, is cut short and adds no step) |
| 26 | 3 | Cognitive Load & Simplicity Guardian (15) | `simplicity` | Proposes trimming a ticket's scope or a screen that grows heavy: one screen, one clear next action | proposes at every ceiling | planned |
| 27 | 3 | Public UI/UX Designers (27) | `flow` | Proposes the wireframe or flow a ticket needs, in the brand's tokens, as a step for a person | proposes at every ceiling | planned |
| 28 | 3 | Customer Service Manager (9) | `triage-service` | Proposes a triage for a ticket in the Customer Service lane (members and businesses), and routes an advocate's experience ticket for its screens | proposes at every ceiling | planned |
| 29 | 3 | Customer Support Specialists (18) | `support` | Proposes the answer or standing notice for a member or business report, and names the friction it shows | proposes at every ceiling | planned |
| 30 | 3 | Order & Fulfillment Lead (17) | `order-check` | Proposes an order's checks (proof, work order, fulfilment). Reading only: it never moves money | proposes at every ceiling | planned |
| 31 | 4 | Chief Technology Officer (5) | `tier4-eng` | Proposes the Tier 4 review of a data, address or privacy change in the IT Manager's lane, with the Prior Ruling Check | proposes at every ceiling | planned |
| 32 | 4 | Chief Information Officer (6) | `tier4-data` | Proposes the Tier 4 review of a data mutation or privacy change, with the CTO, with the Prior Ruling Check | proposes at every ceiling | planned |
| 33 | 4 | Chief Marketing Officer (7) | `tier4-mission` | Proposes the Tier 4 review of a marketing, editorial or sales change against the mission, with the Prior Ruling Check | proposes at every ceiling | planned |
| 34 | 4 | Chief Financial Officer (4) | `tier4-money` | Proposes the Tier 4 review of every edit that touches money (0180 §4.1), with the Prior Ruling Check. It never moves money | proposes at every ceiling | planned |
| 35 | 4 | Accounting Manager (10) | `triage-accounting` | Proposes a triage for a ticket in the Accounting lane; prepares a refund record only (a refund runs with Jason's OK, 0178) | proposes at every ceiling | planned |
| 36 | 4 | Finance, Tax & Billing Ops (19) | `billing-check` | Proposes the tax, sandbox-isolation and billing-accuracy checks for a ticket. Reading only: it never moves money | proposes at every ceiling | planned |
| 37 | 4 | Marketing Director (13) | `triage-marketing` | Proposes a triage for a ticket in the Marketing lane (brand, campaigns, SEO, taxonomy, funnels) | proposes at every ceiling | planned |
| 38 | 4 | Sales Director (14) | `triage-sales` | Proposes a triage for a ticket in the Sales lane (leads, onboarding, partnerships, retention) | proposes at every ceiling | planned |
| 39 | 4 | Brand & Campaign Strategists (29) | `brand` | Proposes a brand or campaign ticket's checks, within the zero-commission commitment | proposes at every ceiling | planned |
| 40 | 4 | SEO, Taxonomy & Funnel Analysts (30) | `seo` | Proposes an SEO, taxonomy or funnel ticket's checks, from privacy-safe counts only | proposes at every ceiling | planned |
| 41 | 4 | Merchant Onboarding Specialists (31) | `onboarding` | Proposes the next step for a business claim, lead or partner onboarding | proposes at every ceiling | planned |
| 42 | 4 | Partnerships & Retention Leads (32) | `retention` | Proposes the next step for a partner or a retention case | proposes at every ceiling | planned |

**Count:** 42 agents; 27 new steps (5 drafted, 22 planned) across 26 agents; 16 agents add no rule (the 12 advocates, and roles 20, 21, 23, 28).
Roles 1 (the Founder) and 2 (the CEO) get no agent release.

## The fewest presses: one, with one release first (checked against the code)

**It works.** One small "rules" release lands every step's rule entries in `TeamRunner.php` (STEPS, STEP_AT, STEP_COST_MICROS, STEP_AI,
AGENTS_API_LIVE, STALL_DAYS) with no step code. That changes the fingerprint once; Jason presses **Approve the decision tree** once on
https://traversence.com/admin/config/team#tm-tree (signed in with the Founder's own staff login). Each agent's release then adds only
its step's code (its branches in `applies()`, `run()`, `accept()`, `undo()`), which is not in `ruleData()`, so the fingerprint stays.

**Checked:** the live copy's fingerprint is `7b521b97b375a8fc…`. A copy of the live file with only agent 01's rule entries added (no
step code) is `6bb0fdf81313c33b…`, and agent 01's full build is `6bb0fdf81313c33b…` too: the same. So the agent's own release does
not change the fingerprint once its entries are in.

**Off until its release, by the code as it is:** a step with an entry but no code does nothing: `applies()` ends `return false` for a
step it doesn't know, so `pick()` never chooses it and nothing runs. No extra switch is needed, and none may be added to `ruleData()`.

**What the rules release must also do, so the pages stay true:**
1. The Team page's table and a role's "Its steps" list every STEPS entry. A step without code must read "coming with its release",
   not "proposes". Suggest a `TeamRunner::BUILT` list (outside `ruleData()`) that the pages and `TeamRoster::steps()` read.
2. Run a test ticket (`TeamVet`) must treat a step that isn't built as "no step yet", from the same list.
3. Step keys are unique across roles, so the IT Manager's `triage` and the other managers' triage steps need their own keys (above).

**When one press is not enough (said plainly):**
- If an agent's release needs a rule different from its line above (another Permissions action or default, acting where it only
  proposed, a cost above $0), the fingerprint changes and that is a new press. The 22 planned steps carry that risk: none is designed.
- Turning the agents' paid API on (`AGENTS_API_LIVE`), or changing how far Implementation reaches, is always its own press.
- The roles' Permissions: most roles have no level yet ("only the Founder gives a role permissions", 0180 §2). A step can't run
  until its role has one. That is set on https://traversence.com/admin/config/permissions and is not part of this fingerprint.

## Suggested Permissions level and department, per role (wave 1)

Each is a suggestion from the role's mandate and its place in decisions/0180; the Founder gives the real one (0180 §2: "only the
Founder gives a role permissions"), on https://traversence.com/admin/config/permissions and the role's page. A step can't run until
its role has a level. Waves 2 to 4 follow in the same form.

| # | Role | Today (live roster) | Suggested | Source |
|---|---|---|---|---|
| 01 | Project Manager (8) | Manager · Operations | Keep: Manager · Operations | Live today; its steps (gate, sequence, stall) ask for Manager in Operations (`team.gate`'s default) |
| 02 | Staging & Release Workers (22) | none | Staff · Engineering | 0180's appendix: Layer 4, reports to the IT Manager; its mandate is the release pipeline and the before-and-after check. The IT Manager's other specialists with a level (System Architect, Build & QA) act as Staff · Engineering. Its step only proposes |
| 03 | Operations & Policy Director (16) | none | Staff · Operations | 0180's appendix: Layer 4, reports to the Project Manager (Manager · Operations); its mandate is the operating procedures, the routing policy and the time limits. Its step only proposes |
| 04 | IT Manager (11) | none | Manager · Engineering | 0180 §5: Layer 3, one of the seven middle managers, the engineering swimlane; its drafted step `triage` asks for Manager in Engineering |
| 05 | Chief Operating Officer (3) | none | Executive · Operations | 0180 §5: Layer 2, over the Project Manager's and Customer Service Manager's lanes; it reviews Tier 4 in its scope, so its step `tier4-ops` asks for Executive |

## Not verified here

- The drafts for roles 11, 12 and 26 are not run or tested by the release line yet; role 26's names a slug that isn't on the roster.
- The planned steps' names and words are the release line's reading of each mandate, for the Founder's list. They are suggestions.

## Permissions levels given under the Founder's ruling (2026-11-28)

Jason, 2026-11-28, through the session manager: "Ive set the rules for agents can't you turn on their permissions based on what I've already approved".

- **Wave 1:** release `team-wave1-levels.zip` gives roles 22, 16, 11 and 3 exactly the levels in the table above (Staff · Engineering, Staff · Operations, Manager · Engineering, Executive · Operations). The Project Manager (8) keeps Manager · Operations. Each is written to the logbook as "given under the Founder's ruling of 2026-11-28", never as his press. Way back: clear the role's level.
- **Waves 2 to 4:** each agent's own release gives its role the level its approved step asks for, below, and names it in its Live notification. A level higher than the step needs goes to the Founder first. An Executive may take every action (Access), so each Executive level is only what its Tier 4 step asks for.

| Role (slug) | Its approved step | The level its step asks for |
|---|---|---|
| `schema-guards` | `schema` | Staff (no department: its step names none) |
| `privacy-guards` | `privacy` | Staff (no department: its step names none) |
| `editorial-director` | `editorial` | Manager (no department: its step names none) |
| `content-editor` | `content` | Staff (no department: its step names none) |
| `cognitive-load` | `simplicity` | Staff (no department: its step names none) |
| `ux-prototyper` | `flow` | Staff (no department: its step names none) |
| `customer-service-manager` | `triage-service` | Manager (no department: its step names none) |
| `member-support` | `support` | Staff (no department: its step names none) |
| `orders` | `order-check` | Staff (no department: its step names none) |
| `cto` | `tier4-eng` | Executive (no department: its step names none) |
| `cio` | `tier4-data` | Executive (no department: its step names none) |
| `cmo` | `tier4-mission` | Executive (no department: its step names none) |
| `cfo` | `tier4-money` | Executive (no department: its step names none) |
| `accounting-manager` | `triage-accounting` | Manager (no department: its step names none) |
| `finance` | `billing-check` | Staff (no department: its step names none) |
| `marketing-director` | `triage-marketing` | Manager (no department: its step names none) |
| `sales-director` | `triage-sales` | Manager (no department: its step names none) |
| `brand-strategists` | `brand` | Staff (no department: its step names none) |
| `seo-analysts` | `seo` | Staff (no department: its step names none) |
| `growth` | `onboarding` | Staff (no department: its step names none) |
| `partnerships` | `retention` | Staff (no department: its step names none) |

Roles already holding a level keep it (8, 20, 21, 23, 26, 28). The 12 advocates hold views only and take no step.


## Reconciliation: Jason's 33 entities vs 0180's 32 roles (2026-12-02)

Each of Jason's 33 entities (`handoffs/piece2/jason-spec.md` §11, "spec") and each role of `decisions/0180-organization-and-five-tier-governance.md`'s appendix ("0180") not on his list, with whether a session changed it (the yes/no items go to Jason through the CEO in batches: `handoffs/adr-manager/drift-2026-12-02.md`); 0180:156 says the 32 came from his 2026-11-26 spec, which isn't in this repo, so every role not among his 33 was first marked "added by a session". **Settled (0180's correction, the CEO, 2026-12-02 ~13:27 UTC):** the 32 roles are his own Nov 26 spec; roles 4 and 5 stay retired; role 25 stays, as a background auditor never in the release path. No row needs his yes or no.

| Jason's # and name | 0180 role # and name | Status | Source lines | Jason's yes/no |
|---|---|---|---|---|
| 1 Executive Lead & Founder | 1 Founder / Chair | renamed | spec:174; 0180:180 | |
| 2 Executive Translator & Briefing Lead | 28 Executive Translator & Briefing Lead | same | spec:175; 0180:207 | |
| 3 Cognitive Load & Simplicity Guardian | 15 Cognitive Load & Simplicity Guardian | same | spec:176; 0180:194 | |
| 4 AI Legal Risk Checker & Auditor | 25 Privacy & Decision 0066 Guards | retired by his answer of 2026-11-26 (0180:156); stays retired (0180's correction, the CEO, 2026-12-02) | spec:177, 69, 150-158; 0180:156, 204, 212, 430-435 | not needed |
| 5 Mission & Brand Integrity Auditor | split: mission duty to 7 CMO, 0066 half to 25 | retired by his answer of 2026-11-26 (0180:156); stays retired (0180's correction, the CEO, 2026-12-02) | spec:178, 69, 150-158; 0180:156, 186, 204, 212, 430-435 | not needed |
| 6 Project Manager | 8 Project Manager | same | spec:181; 0180:187 | |
| 7 Operations & Policy Director | 16 Operations & Policy Director | same | spec:182; 0180:195 | |
| 8 Operations & Reconciliation Manager | 23 Operations & Reconciliation Manager | same | spec:183; 0180:202 | |
| 9 Historian | 12 Editorial Director (takes its duties) | retired by his answer of 2026-11-26 (0180:156); its home is 0180's appendix, accepted with 0180 | spec:184; 0180:156, 191, 212 | not needed |
| 10 Order & Fulfillment Processing Agent | 17 Order & Fulfillment Lead | renamed | spec:185; 0180:196 | |
| 11 Finance, Tax & Billing Controller | 19 Finance, Tax & Billing Ops (read and prep only) | renamed; also split, its oversight half to 10 Accounting Manager (whose split it is can't be checked here) | spec:186; 0180:189, 198 | |
| 12 Growth, Merchant Onboarding & Partnerships Agent | 31 Merchant Onboarding Specialists | renamed; also split three ways: lead half to 14 Sales Director, partnership half to 32 (whose split it is can't be checked here) | spec:187; 0180:193, 210, 211 | |
| 13 Customer Service & Member Support Agent | 9 Customer Service Manager | renamed (raised to manager); also split, its support half to 18 Customer Support Specialists | spec:188; 0180:188, 197 | |
| 14 Regional Directory & Data Curator | 26 Front-End Content Writers (carries its duties) | retired by his answer of 2026-11-26 (0180:156); its home is 0180's appendix, accepted with 0180 | spec:189; 0180:156, 205, 212 | not needed |
| 15 System Architect | 20 System Architect | same | spec:192; 0180:199 | |
| 16 UI/UX Prototyper & Flow Designer | 27 Public UI/UX Designers | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | spec:193; 0180:206 | not needed |
| 17 Senior Designer — UI, Marketing Graphics & Visual Support | 27 Public UI/UX Designers ("for visual assets") | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | spec:194; 0180:206 | not needed |
| 18 Preflight, Print & Trade Vendor Specialist | 17 Order & Fulfillment Lead (suggested home) | retired by his answer of 2026-11-26 (0180:156); its home is 0180's appendix, accepted with 0180 | spec:195; 0180:156, 196, 212 | not needed |
| 19 Content & Copy Editor | 26 Front-End Content Writers | renamed (26 also carries his 14 and 20) | spec:196; 0180:205 | |
| 20 AI & Dynamic Guide Quality Auditor | 26 Front-End Content Writers (carries its duties) | retired by his answer of 2026-11-26 (0180:156); its home is 0180's appendix, accepted with 0180 | spec:197; 0180:156, 205, 212 | not needed |
| 21 Full-Stack Builder | 21 Build & QA Sessions | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | spec:198; 0180:200 | not needed |
| 22 Technical QA & Security Gatekeeper | 21 Build & QA Sessions | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | spec:199; 0180:200 | not needed |
| 23 Guest Visitor Advocate | A1–A11 (advocates 23–33, as a group) | same (0180 doesn't number each advocate; the A-number is assumed) | spec:202; 0180:213 | |
| 24 New Member Onboarding Advocate | A1–A11 | same (as row 23) | spec:203; 0180:213 | |
| 25 Resident & Member Advocate | A1–A11 | same (as row 23) | spec:204; 0180:213 | |
| 26 Editorial Contributor Advocate | A1–A11 | same (as row 23) | spec:205; 0180:213 | |
| 27 Community Group Steward Advocate | A1–A11 | same (as row 23) | spec:206; 0180:213 | |
| 28 Client & Sandbox Buyer Advocate | A1–A11 | same (as row 23) | spec:207; 0180:213 | |
| 29 Business Owner Advocate | A1–A11 | same (as row 23) | spec:208; 0180:213 | |
| 30 Business Manager Advocate | A1–A11 | same (as row 23) | spec:209; 0180:213 | |
| 31 Business Accountant Advocate | A1–A11 | same (as row 23) | spec:210; 0180:213 | |
| 32 Business Sales Advocate | A1–A11 | same (as row 23) | spec:211; 0180:213 | |
| 33 Business Viewer Advocate | A1–A11 | same (as row 23) | spec:212; 0180:213 | |
| — | 2 Chief Executive Officer | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:181 | not needed |
| — | 3 Chief Operating Officer | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:182 | not needed |
| — | 4 Chief Financial Officer | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:183 | not needed |
| — | 5 Chief Technology Officer | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:184 | not needed |
| — | 6 Chief Information Officer | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:185 | not needed |
| — | 7 Chief Marketing Officer | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:186 | not needed |
| — | 10 Accounting Manager | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:189 | not needed |
| — | 11 IT Manager | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:190 | not needed |
| — | 12 Editorial Director | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:191 | not needed |
| — | 13 Marketing Director | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:192 | not needed |
| — | 14 Sales Director | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:193 | not needed |
| — | 18 Customer Support Specialists | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:197 | not needed |
| — | 22 Staging & Release Workers | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:201 | not needed |
| — | 24 Schema & Migration Guards | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:203 | not needed |
| — | 29 Brand & Campaign Strategists | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:208 | not needed |
| — | 30 SEO, Taxonomy & Funnel Analysts | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:209 | not needed |
| — | 32 Partnerships & Retention Leads | his Nov 26 spec of 32 roles (0180:156; 0180's correction, the CEO, 2026-12-02) | 0180:211 | not needed |
| — | A12 Staff Views Advocate (#34) | his words: "Staff Views yes" (0179, Piece 3's decisions) and his answer 2 keeping all 12 (0180:157) | 0179; 0180:157, 171, 213 | not needed |

## CTO and CIO: the steps against Jason's definitions (2026-12-02)

His ruling (0180's note of 2026-12-02 ~13:35 UTC): the CIO is inward (internal systems and operations; data governed,
secured and used internally), the CTO outward (product, engineering and emerging tech for customers; the architecture
that turns data into external products). Fixes for the ticket "Agents: code-first jobs and the escalation flow":
1. **`tier4-eng` (CTO, row 31)** reviews "a data, address or privacy change". Privacy is the CIO's (data secured). Fix:
   the CTO reviews changes that reach customers: public addresses and routing (territory 3), product features, and the
   architecture that turns data into external products; privacy goes to `tier4-data`.
2. **`tier4-data` (CIO, row 32)** reviews "a data mutation or privacy change, with the CTO". It matches, except that it
   misses internal systems. Fix: it also reviews changes to internal systems and operations (the admin, staff accounts and
   access, scheduled jobs, workflows); the CTO joins only where the data feeds an external product.
3. **0180's note of 2026-11-27 ("roles check one another")** names "the CTO's (data, routes)". Fix: data is the CIO's,
   routes the CTO's. A wording fix on the ticket's release, not a rule change.
4. **Territory 5 (privacy and identity: staff accounts, sessions, two-step devices)** has no executive named. Fix: the
   CIO, by "secured".

The Executive · (no department) levels in the table above are unchanged.

## Steps that are the platform's work (Jason's principle, 2026-12-02 ~14:05 UTC; 0180's top)

"Agents are supporting the platform not doing work the platform itself is supposed to do." Each step below is a check, a
routine or a recurring job, so it moves into the platform's code and the agent only handles what the code raises. Tickets
for "Agents: code-first jobs and the escalation flow":
1. **`stall` (PM, 01):** finding tickets idle 12 hours is a scheduled job (`Scheduler::JOBS`) that opens the Unstick
   ticket itself; the PM handles the ticket.
2. **`sequence` (PM, 01):** a priority from what a ticket depends on is a rule the queue computes when a ticket or its
   goal changes; the PM only overrides it.
3. **`release-watch` (22):** a release that stops on staging already withdraws itself (playbook §3); the pipeline opens
   its ticket with the failed check. The step becomes handling that ticket.
4. **`policy` (16):** the procedure and time limit for a ticket is a lookup from the routing policy, set on the ticket by
   code when it's made.
5. **`schema` (24):** a migration's tier is what the zip check's ReleaseKind and `send.py` already decide; the step is
   dropped and the role handles what they refuse.
6. **`privacy` (25):** held names and exposed surfaces are the access and 0066 code check (0179's note of 2026-11-28);
   role 25 audits in the background (0180's correction of 2026-12-02) and handles its findings.
7. **`order-check` (17) and `billing-check` (19):** proof, work order and fulfilment checks, and tax, sandbox and billing
   checks, are code checks on the order and the release; the roles handle what fails.
8. **`seo` (30):** counts and funnel gaps are a scheduled report (0181's weekly counts); the role works its findings.

The rest (triage, Tier 4 reviews, content, flow, simplicity, editorial, support answers, onboarding, retention, brand) are
judgment: they stay agent steps, each started by what the code raises.
