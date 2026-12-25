# Rules enforcement: what is checked by code and what is not

*Generated from `releases/rules.json` by `python3 tools/page-audit/rules_registry.py --inventory` (queue ticket #2276, Jason 2026-12-18: "if we have rules and ADR's but we dont follow them why have them?"). A test keeps this file equal to the registry. Do not edit it by hand.*

Each rule is enforced in one of three ways: **code** (a named check refuses the build), **cite** (the plan must fill a map field with the rule's quote), or **memory** (nothing checks it: a gap).

58 rules: 21 enforced by code, 3 with a required citation (some both), 37 gaps.

## Gaps, worst harm first

What failed on 2026-12-18 is first.

| # | Rule | Source | Why it is a gap |
|---|---|---|---|
| 1 | AOS-9A | master-aos.md §9A department table (Service) | Department-to-workspace homes are read by the planner; the placement check ties module to the cited §8 workspace only. |
| 2 | D0066 | decisions/0066-public-data-funnel-and-organic-expansion.md Decision 3 | Same as R33. |
| 3 | R33 | CLAUDE.md R33 | Landmarks::visibleSql() use is not checked (decisions/0066). |
| 4 | R29 | CLAUDE.md R29 | QuickBooksPay::guardReal() use is not checked. |
| 5 | R11 | CLAUDE.md R11 | package_gate lints runtime reads of app/migrations/ only; migration safety and data_reason are not read here. |
| 6 | R34 | CLAUDE.md R34 | Bluehost migration syntax is not linted. |
| 7 | R35 | CLAUDE.md R35 | cPanel boundary is enforced in AccountBoundary on the server, not at the door. |
| 8 | R2 | CLAUDE.md R2 | Whether work reached main is checked by hand (git merge-base). |
| 9 | R5 | CLAUDE.md R5 | No code reads a ticket for the checklist item it ticks. |
| 10 | R20 | CLAUDE.md R20 | Asking Jason goes through the CEO session; the ADR check before a question is a session step. |
| 11 | R12 | CLAUDE.md R12 | No check reads a crawler change against decisions/0164. |
| 12 | D0164 | decisions/0164-the-knowledge-engine-rule-book-phases-workflows-and-sources.md R2 | The crawler rule book; no check. |
| 13 | R16 | CLAUDE.md R16 | No check reads that FAQ entries were added or updated. |
| 14 | R15 | CLAUDE.md R15 | design-rules.mjs measures folds on rendered pages after release; tv_command_strip() use is not checked. |
| 15 | R23 | CLAUDE.md R23 | Task-line actions and Undo rules are not checked. |
| 16 | R13 | CLAUDE.md R13 | Folder placement is not checked at the door. |
| 17 | R37 | CLAUDE.md R37 | PHP 8.0 syntax is not linted at the door. |
| 18 | R38 | CLAUDE.md R38 | Event-driven versus polling is not checked. |
| 19 | R26 | CLAUDE.md R26 | Dead-end flows are not checked. |
| 20 | R27 | CLAUDE.md R27 | Time-zone display is not checked. |
| 21 | R28 | CLAUDE.md R28 | Search places are not checked. |
| 22 | R30 | CLAUDE.md R30 | Password-box script use is not checked. |
| 23 | R31 | CLAUDE.md R31 | Upload path is not checked. |
| 24 | R32 | CLAUDE.md R32 | ModSecurity wrapping is not checked. |
| 25 | R22 | CLAUDE.md R22 | Pulse buttons are not checked. |
| 26 | R25 | CLAUDE.md R25 | data-spell is not checked. |
| 27 | R18 | CLAUDE.md R18 | Content-page anatomy is not checked. |
| 28 | R36 | CLAUDE.md R36 | Spend is capped by the AI cap in code on the site; no build check. |
| 29 | R8 | CLAUDE.md R8 | The playbook is read by sessions; no check reads that it was. |
| 30 | R21 | CLAUDE.md R21 | Links for Jason are not checked. |
| 31 | R19 | CLAUDE.md R19 | Standing OKs are a permission list, not a build check. |
| 32 | R0 | CLAUDE.md R0 | Agents support the platform; no check reads whether a session did what the code should. |
| 33 | R1 | CLAUDE.md R1 | The proxy refuses an unauthorised push; nothing checks the session recorded its options. |
| 34 | R4 | CLAUDE.md R4 | Chat silence is not measured. |
| 35 | R6 | CLAUDE.md R6 | The session manager is a session, not a check. |
| 36 | R9 | CLAUDE.md R9 | File leanness is not measured. |
| 37 | D0184-7 | decisions/0184-the-support-queue.md §7 note 2026-12-18 | Tier V notifies Jason on its ticket (push and email, R19); the daily summary is not his channel. A gap until the escalation to Tier V is checked to notify on the ticket. |

## Enforced

| Rule | Applies to | Enforced by | Notes |
|---|---|---|---|
| R3 | admin_section, public_page, endpoint, migration, email, worker | code: zip_drops, package_gate | The zip check refuses dropped functions, constants and FAQ questions; package_gate refuses a removal with no prior_ruling. |
| R3a | admin_section, public_page, endpoint, migration, data_fix, email, worker, content | code: ticket_gate | Stage go/no-go is code on the queue (ticket.py, queue.py); planning cites are not read. |
| R7 | admin_section, public_page, endpoint | code: integration_map, signed_in_live, phone_390 | Boundaries and state are not judged; the map, a signed-in live read and a 390 check are required. |
| R10 | admin_section, public_page, endpoint, migration, email, worker | code: package_gate, claims | Stale base and claim before writing are code; byte-for-byte differ is send.py. |
| R14 | admin_section | code: manifest_only, placement | The map must name a manifest step that exists in app/admin/manifests.php; its module must match the AOS workspace. |
| R17 | admin_section, public_page | code: phone_390, brand_design | The map must name a 390 check; page-check.mjs and design-rules.mjs read scroll, edges and emoji on rendered pages. |
| R24 | admin_section, public_page, endpoint | code: no_dialogs | alert(), confirm() and prompt() in the files a zip changes are refused; page-check.mjs also reads rendered pages. |
| Q-LANE | admin_section, public_page, endpoint, migration, data_fix, email, worker, content | code: ticket_gate | send.py refuses a send with no ticket (test_send_ticket.py). |
| AOS-8 | admin_section | code: placement; cite: `placement` | The Support queue sat in Back-Office although workspace 1 (Dashboard) is the home of task queues; the plan now cites a §8 line and its module must be that workspace's. |
| D0109 | admin_section | code: placement | The module-to-workspace table in rules.json comes from here and from manifests.php. |
| D0109-manifests | admin_section | code: manifest_only | - |
| D0114 | public_page | code: placement; cite: `public_page.menu` | A public page names its 0114 menu. |
| PAGES | public_page | code: placement; cite: `public_page.pages_entry` | - |
| D0184-3-map | admin_section, public_page, endpoint | code: integration_map | map_check.py; send.py refuses a send with no map. |
| D0184-3-signed-in | admin_section, public_page | code: signed_in_live | The blank Support page, releases #789 to #791. |
| D0184-5 | admin_section, public_page, endpoint, migration, data_fix, email, worker, content | code: playbook | playbook_check.py reads the playbooks; a session's own result is not read. |
| NO-DEAD-END | admin_section, public_page, endpoint, migration, data_fix, email, worker, content | code: dead_ends, next_lines | R26 extended from pages to process: every playbook No-go, time-exceeded and couldn't-check result, every action-catalogue failure and every gate-tool refusal names its next step, owner and time. |
| NEW-NEEDS-SEARCH | admin_section, public_page, endpoint, migration, data_fix, email, worker, content | code: new_needs_search | Every new[] item in a map carries the grep terms it ran over decisions/, tools/, .github/ and the live mirror and what they returned; map_check refuses a new item whose kind (a ping workflow, a dispatcher or sender, an intake path, an overlapping scheduler job) already exists, naming it. #2283's founder-ping.yml against queue-ping.yml is the test case. |
| FAILURE-IS-A-TICKET | admin_section, public_page, endpoint, migration, data_fix, email, worker, content | code: failure_is_ticket | A failure path a release adds that writes only ControlLog::add, ControlAlarms::raise or error_log, with no SupportIntake::receive('system', ...) or failure(), or escalation or task on the ticket, is refused (file:line, the replacement filled in, Next: rework in Build). Code live already has is never refused retroactively; handoffs/failure-inventory-2276.md ranks what is there. SupportIntake::failure arrives with r5e (#2263). |
| HANDOFF-NO-PROCEDURE | content | code: handoff_no_procedure | A procedure in a hand-off is how a session re-runs by hand what the catalogue's fixed procedure does (the 19:48 session verifier). A changed handoffs/senior-ceo-*.md that carries steps to run is refused unless the line points to the catalogue or a playbook; rules_drift.py runs it on the PR. |
| SESSION-ALIGNMENT | worker | code: session_hooks | Repo hooks in .claude/settings.json run for every cloud session: SessionStart loads the ticket and the rules from code, PreToolUse refuses a push or live-site action outside the gated tools, Stop refuses to end a turn that changed something with no record on the ticket. GitHub Actions runs are exempt (the PM's runs have their own gates). |

## Every rule and its quote

| Rule | Source | Quote |
|---|---|---|
| R0 | CLAUDE.md, R0 | Agents support the platform (Jason, 2026-12-02; 0180's top): |
| R1 | CLAUDE.md, R1 | Pushing from a cloud session: |
| R2 | CLAUDE.md, R2 | One copy: all work ends up in main (Jason, 2026-11-01): every session: |
| R3 | CLAUDE.md, R3 | Build on what's there (Jason, 2026-11-10): every build: |
| R3a | CLAUDE.md, R3a | Stages (Jason, 2026-12-02; converted 2026-12-18, 0184 §3): |
| R4 | CLAUDE.md, R4 | Work silently (Jason, 2026-11-27): every session: |
| R5 | CLAUDE.md, R5 | Launch first: no checklist item, no build (Jason, 2026-11-27, 2026-12-03; 0181 §2 and its note of 2026-12-03): every session, until the Launch Checklist is complete: |
| R6 | CLAUDE.md, R6 | The session manager (Jason, 2026-11-13; handoff points and what the system learned 2026-12-03): every session: |
| R7 | CLAUDE.md, R7 | End to end, verified, before anything ships (Jason, 2026-11-21): every build: |
| R8 | CLAUDE.md, R8 | Build sessions follow the playbook (Jason, 2026-11-18): every build: |
| R9 | CLAUDE.md, R9 | Keep this file lean: |
| R10 | CLAUDE.md, R10 | The 3-way sync: server ⇄ OneDrive, recorded in GitHub (Jason, 2026-10-28): every build: |
| R11 | CLAUDE.md, R11 | Files used once, and the archive (Jason, 2026-10-28): every build: |
| R12 | CLAUDE.md, R12 | The crawler, research and guides: decisions/0164 rules: every build: |
| R13 | CLAUDE.md, R13 | Folders: website/, app/, trvgo/ (decisions/0069, 0094): |
| R14 | CLAUDE.md, R14 | The admin (decisions/0109): every build: |
| R15 | CLAUDE.md, R15 | Record pages: the command strip (decisions/0129): every admin record page: |
| R16 | CLAUDE.md, R16 | Keep the FAQ current (decisions/0057): every build: |
| R17 | CLAUDE.md, R17 | Phone layout and visual standard (decisions/0058 §11): every page: |
| R18 | CLAUDE.md, R18 | Content pages (decisions/0058 §20, §21): every build: |
| R19 | CLAUDE.md, R19 | Standing OKs: never asked again (Jason, 2026-11-25): every session: |
| R20 | CLAUDE.md, R20 | Asking Jason (Jason, 2026-11-18; routed through the CEO, 2026-11-27): every session: |
| R21 | CLAUDE.md, R21 | A link for every place Jason acts (Jason, 2026-11-16): every reply: |
| R22 | CLAUDE.md, R22 | Pulse (Jason, 2026-11-01): every build: |
| R23 | CLAUDE.md, R23 | Every action is a task: see it, do it, confirmed, next (Jason, 2026-11-23): every page: |
| R24 | CLAUDE.md, R24 | No browser dialogs; one look for notices (js/tv-ask.js): every page: |
| R25 | CLAUDE.md, R25 | Words and lists (decisions/0144, Jason, 2026-11-04): every form: |
| R26 | CLAUDE.md, R26 | Never a dead end (Jason, 2026-11-09): every page: |
| R27 | CLAUDE.md, R27 | Times where they happened (Jason, 2026-11-10): every page that shows a time: |
| R28 | CLAUDE.md, R28 | Places in search (Jason, 2026-11-10): every build: |
| R29 | CLAUDE.md, R29 | No test moves real money (Jason, 2026-11-10): every build: |
| R30 | CLAUDE.md, R30 | Password boxes (js/tv-password.js, Jason, 2026-10-16): every page: |
| R31 | CLAUDE.md, R31 | One uploader (decisions/0127): every build: |
| R32 | CLAUDE.md, R32 | Links past Bluehost's ModSecurity: every request: |
| R33 | CLAUDE.md, R33 | Tribal nations' land (decisions/0066): every build: |
| R34 | CLAUDE.md, R34 | Migrations for Bluehost's MySQL: every build: |
| R35 | CLAUDE.md, R35 | cPanel through its API (app/lib/CPanel.php, Jason, 2026-10-28): every build: |
| R36 | CLAUDE.md, R36 | No income, no expense (Jason, 2026-11-03): every build: |
| R37 | CLAUDE.md, R37 | The live server's PHP version: every build: |
| R38 | CLAUDE.md, R38 | Instant inside, fast and polite outside (Jason, 2026-12-03): every build: |
| Q-LANE | CLAUDE.md, The support queue is the only lane | Nothing is built, batched or sent without its ticket |
| AOS-8 | master-aos.md, §8 Comprehensive Workspaces | Real-time operational task queues, urgent platform alerts, adaptive navigation shortcuts, and manual order processing terminals. |
| AOS-9A | master-aos.md, §9A department table (Service) | the support queue, SLAs and Tier-1/2/3 support |
| D0109 | decisions/0109-admin-engine.md, Modules | the 11 workspaces of the Master AOS §8 |
| D0109-manifests | decisions/0109-admin-engine.md, Note 2026-11-12 | No admin page outside the manifests |
| D0114 | decisions/0114-navigation-where-and-what.md, The rule | Nothing is listed in both. |
| PAGES | site-audit/pages.md, Intro | A release that adds, moves or removes a page updates this file in the same release. |
| D0066 | decisions/0066-public-data-funnel-and-organic-expansion.md, Decision 3 | A clear line between public and private data. This is the standard. |
| D0164 | decisions/0164-the-knowledge-engine-rule-book-phases-workflows-and-sources.md, R2 | Traversence curates the record; it doesn't control what people may know. |
| D0184-3-map | decisions/0184-the-support-queue.md, §3 note 2026-12-18 | Planning's Go requires an integration map |
| D0184-3-signed-in | decisions/0184-the-support-queue.md, §3 note 2026-12-18 | no gate ever loaded the page signed in on live is not acceptable |
| D0184-5 | decisions/0184-the-support-queue.md, §5 | A result without evidence is never a Go. |
| NO-DEAD-END | decisions/0184-the-support-queue.md, §5 note 2026-12-18 | no gos have steps included to resolve failed instances. no deadends! |
| D0184-7 | decisions/0184-the-support-queue.md, §7 note 2026-12-18 | Only Tier V reaches Jason, and it reaches him on its ticket. |
| NEW-NEEDS-SEARCH | decisions/0184-the-support-queue.md, §5 note 2026-12-18 (NEW-NEEDS-SEARCH) | Anything new must cite an R3 search first |
| FAILURE-IS-A-TICKET | decisions/0184-the-support-queue.md, §5 note 2026-12-18 (FAILURE-IS-A-TICKET) | So a failure is never a log line alone |
| HANDOFF-NO-PROCEDURE | decisions/0184-the-support-queue.md, §5 note 2026-12-25 (HANDOFF-NO-PROCEDURE) | hand-offs carry only state and pointers, never procedures |
| SESSION-ALIGNMENT | decisions/0184-the-support-queue.md, §5 note 2026-12-25 (SESSION-ALIGNMENT) | alignment is enforced by the harness and the site, not by memory |

## Dead ends found 2026-12-18 and fixed (NO-DEAD-END)

| Where | It was | Fixed |
|---|---|---|
| releases/support-queue-playbooks.json: on_no_go and on_time_exceeded | an action and a sentence, no owner and no time; no case for "couldn't check" | every step has owner, time, back_to / sub_class + ends_when / tier + route, and on_couldnt_check (playbook_check.dead_end) |
| releases/support-queue-actions.json: On failure | a single string with no owner or time | the docs session's "failures" arrays (PR #2719); action_dead_ends refuses an action without them |
| send.py: about 25 refusals | a reason, often no step that resolves it | refuse() adds "Next:" (next_step.py) |
| package_gate, map_check, rules_check, playbook_check, layover, checkout refusals | a reason only, or a generic fix | each refusal ends "Next: <step>" (next_step.add) |
