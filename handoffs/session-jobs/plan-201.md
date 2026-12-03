# #201 plan: Needs Founder only with a complete brief, one at a time; Site health to the Release & QA lead

Builder session_01CXLi5jnfhRqmB5a63jJJmU, 2026-12-03. One release, built on the live mirror at Sync `9edb045`.
Ticket: #201 (queue move 131; its Done when is the acceptance list below). Brief and scope:
`handoffs/founder-briefs/needs-founder-2026-12-03.md` ("The fix"), moves 134 and 139 (a hold and records at Brief).

## Already set (cited, not re-decided)

| What | Source |
|---|---|
| Only a Founder ruling reaches Jason, as a complete Decision Brief (decision, why him, options with pros and cons, impact if delayed) | 0180 §1 Tier 5; 0179 rule 3; R20 |
| The brief's required fields, and Brief → Waiting refused until they're filled | live `GaugeTasks::BRIEF`, `gate()`, `sendBrief()` |
| One button where it's shown; the button's verb says what happens now | R23 |
| Needs Founder holds only Tier 5 rows, its one next action Decide | #186's design review, Simplicity Guardian (moves 96, 101) |
| Notices only when he must act | the approval matrix's notice row (queue move 110) |
| Each audit finding becomes a Work-queue ticket in the owning lane, never a block | 0179's notes of 2026-11-28 (line 217; the advocates' note) |
| The Release & QA Engineering Lead takes the IT Manager's release and QA lane (lane `it-manager`) | V12 (0180's note of 2026-12-03); `TV_WQ_ALIAS`; `TeamRoster::lane` (audit → `it-manager`) |
| A Tier 3 ticket is triaged by its lane manager before it moves | 0180 §1; `QueueDispatch::scope` |
| The brief writer | V12 role 28, Executive Translator & Briefing Lead (0180's appendix, active) |
| Parked, not withdrawn: #124 and #127 | Jason, 2026-12-03 ~16:05 and ~16:14 UTC (moves 134, 139) |

## The release (one zip)

1. **Needs Founder = Waiting for you only.** A Resolution reaches Needs Founder only at "Waiting for you", which the live
   gate allows only with every required brief field filled. A Resolution still at Brief sits in Backlog (Active if a session
   works it): "Brief", sub-line "Brief: still missing <fields>", role pill the Executive Translator & Briefing Lead, next
   action Open. A Work ticket held for a Tier 5 ruling stays Held in Backlog with its reason (its Resolution carries the
   ruling). (`control-console.php` `tv_cb_wq_trow`.)
2. **One at a time, one Decide.** The Needs Founder fold returns only its first row (oldest waiting first); its sub-line says
   "1 of N waiting: the next shows once you decide"; the fold's count stays N. Its one button is Decide (opens the brief:
   A, B or his own words). In its ⋯ menu, Assign, Take, Move, Request session, Name its release, Hand off and Withdraw are
   greyed with "A Founder ruling: Decide opens its brief" (Open its page and History stay). (`tv_cb_wq_list`, `tv_cb_wq_trow`.)
3. **A hold that parks a ticket.** `GaugeTasks::park()` / `unpark()`: stage `hold` ("On hold"), any ticket type, with its
   reason; the stage it came from is in its moves (History), and unhold returns it there. On hold: never in Needs Founder,
   never dispatched (the drain takes Planning only), shown in Backlog as "On hold: <reason>", next action Open. Moves `hold`
   and `unhold` in `fromGit`.
4. **A brief move.** `queue.py brief <id> <field> --note "<words>"` → `GaugeTasks::briefEdit` (fields: decision, why_you,
   boundary, a_text, a_pros, a_cons, b_text, b_pros, b_cons, recommend, delay_impact, cost); `queue.py brief <id> send` →
   `sendBrief` (the gate refuses an incomplete brief, so nothing half-filled reaches him).
5. **Records at Brief.** `queue.py record`, `ask`, `brief`, `hold` and `unhold` take a ticket at any open stage (Brief,
   Waiting for you, On hold); `take`, `release`, `stage` and `design` keep the open-stage rule (ticket.py).
6. **Site health to the Release & QA lead.** `SiteHealth::dispatch` no longer sends each finding to the founders as a Pulse
   item. Each open finding becomes one Work ticket ("Site health: <title>", source `Site health (sh:<id>)`) in its
   owning lane by its area (TeamRoster's routes over its page and words; `it-manager`, the Release & QA Engineering Lead's,
   when no area owns it: the ADR manager's correction, 17:18 UTC), its harm named as its goal when it blocks a path (R5), Tier 3 (its lane manager triages it first, so no build session starts on its own), made once per finding;
   a finding the audit no longer shows closes its ticket by its own check when no release or session is on it. On the
   board, Site health's list folds under its count: "N open findings · each a ticket in its owning lane".

**ADR manager's check (17:18 UTC):** (a) set, with the owning-lane correction above; (b) the hold implements Jason's
"parked, not withdrawn" ruling under this plan (R3a), no new decision; (c) set (role 28 active).
7. FAQ entries (R16); tests on the bench (Needs Founder sections, one at a time, park/unpark, fromGit brief/hold moves,
   Site health tickets made once, closed when gone, no founders' Pulse send); queue.py tests (`--local`).

## Admin's test (principle 5)

- Needs Founder with 3 complete briefs: he sees one row, "1 of 3 waiting: the next shows once you decide", presses Decide.
- Needs Founder empty because briefs are still drafts: "Nothing needs your ruling…"; the drafts are in Backlog, "Brief: still missing …".
- A parked ticket: Backlog, "On hold: <reason>", Open; nothing for him to press.
- Site health: one folded line with the count; the findings are tickets with the Release & QA lead.

## Out of scope

The briefs' contents (#128, #131, #134 are the CEO's and PM's to fill through the brief move once it's live); #200's
release 2; the in-admin money correction flow (#127's path).
