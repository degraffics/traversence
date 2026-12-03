# The standard each open ticket is checked against (#151, job 1)
Each item is marked SET: <source> (used) per the ADR manager's corrected check of 2026-12-03 ~20:04 UTC (after #1941). SUGGESTED items are not used to judge a ticket; anything new is output only as "Suggest a change to <source>" (R3, R3a).

## 1. Priority — SET: the code's priority 1/2/3 (GaugeTasks.php:214): 1 'first: the next one taken', 2 'next, once the 1s are taken', 3 'when there's room'. Never over a priority a person set (TeamRunner CHARTERS project-manager 'never').

## 2. Launch first — SET: CLAUDE.md R5 and decisions/0181's note of 2026-12-03
- **R5. Launch first: no checklist item, no build (Jason, 2026-11-27, 2026-12-03; 0181 §2 and its note of 2026-12-03): every session, until the Launch Checklist is complete:** A fully functional, user- and listing-friendly platform is the standing standard, never a gate; until the executives' Launch Checklist is complete, every ticket names the checklist item it ticks, a live harm, the revenue goal or the money it protects (indirect links stated); otherwise it's logged, not built. No new tooling, meters, board features, check refinements or process releases unless one blocks a gate; releases go live once their checks pass (Jason, 2026-11-28), data fixes too, backed up first, with Undo, in the digest; a high-risk area's review is its Tier 4 executive's, not his (Jason, 2026-12-02; 0179's note).
2. **§1's six gates are replaced by the Launch Checklist.** Each executive (V12, adopted 2026-12-02) sets the checklist items
   their role and responsibilities need for launch, each measurable (how it's checked, on live) and citing the decisions it
   rests on. The CEO gathers them; a Tier 5 item (Jason's own, like the real $4.95 purchase and refund) stays his.
   §1's six gates become candidate items for their owners to keep, reword or drop.
3. **The Work queue generates the work that ticks the checklist:** each item has its tickets, each ticket names its item, and
   an item is ticked only by its check passing on live. Until the checklist is complete, R5 builds only what ticks an item,
   fixes a live harm or protects money; the rest is "After launch".
4. The Dec 22 code freeze and the Dec 31 go/no-go stand (go means every item ticked) until Jason says otherwise.

## 3. Order and triage — SET: decisions/0181 §2's note (Jason, 2026-12-02 ~13:25 UTC, lines 56–71)

**Note (Jason, 2026-12-02, ~13:25 UTC, through the CEO): five focused sessions, and the Work queue back under control;
lifts "no new sessions before launch".** Five sessions fix the delays: ADR manager, UI/UX manager (replaces the archived
Design reviewer), Builder (the release line, renamed), CEO, Session manager (oversight of fast, efficient implementation).
Jason: "address our Work Queue and how it has become out of control. Then plan a way to fix it prioritizing our team, the
site, and our progress." On 2026-12-02: 146 open, 98 late, 47 "taken" with nobody working, 0 done this week. The plan, on
the ticket "The Work queue back under control": (1) today, no new tickets except launch-gate work and live harm; (2) triage
all 146, by code where possible: close what's already live (release records), merge duplicates, return every claim idle
over 12 hours to unassigned, give each a real due date; (3) order: (A) release speed (parallel releases, looks only where
pages change), (B) the team working (the code-first rules release with the 12-hour stall and no agent in the release path,
the PM assigns, the escalation flow, the roster decisions), (C) the site: §1's six gates, the worst-failing first, before
the Dec 22 freeze, (D) everything else parked "after launch" with a date; (4) lanes: Builder = gate code and agent code;
UI/UX manager = gate 1 paths and page fixes, design review within 15 minutes; ADR manager = decision drift, release-delay
rules, decision links; the PM agent = sorting and 12-hour stalls by code; the session manager = oversight and the numbers;
(5) one ticket in Building per session at a time, and a claim idle 12 hours returns to the queue; (6) targets: open at or
under 60 by Dec 6, 0 late P1 by Dec 9; the daily digest shows open, late, done today, releases live, median inbox to Live.

## 3a. P1–P4 bands — SUGGESTED (0181 lines 315–323 are a proposed note, not in force): never used to judge; output only as "Suggest a change to 0181 (priority note)".

## 4. Tiers and high-risk territories — SET: decisions/0180 §1 and §4
| **4: Executive suite** | Guides Tier 3; filters word-only false alarms; authorizes operational boundary adjustments (§2); reviews **every** change that touches one of the seven high-risk territories (§4) and runs its **Prior Ruling Check** | The executive suite: CEO, COO, CFO, CTO, CIO, CMO | It stays in Tiers 2–4 when the Prior Ruling Check passes (§3). Otherwise it goes to Tier 5. |
### 4. The seven high-risk territories (Tier 4 review, Tier 5 on the triggers in §3)

Detection stays as 0179's note set it: by **what a change touches** (libraries, tables, pages, jobs, services), using `TeamRunner::TIER3_AREAS` (renamed with the tiers). Words only raise a flag for a person to check.

**This check takes precedence over §1's tier** (Jason, 2026-11-26). A change that touches a territory never publishes as plain Tier 1 or Tier 2 without its Tier 4 review recorded. For example, a billing bug fix that touches Money and billing code:
- the team diagnoses, builds and stages it under Tiers 2–3;
- Tier 4 records its review and Prior Ruling Check before live release;
- it stays out of Tier 5 when it only fixes a bug within settled rules and moves no real money;
- it goes to Tier 5 if it changes a billing rule or would move real money.

The seven territories:
1. **Money and billing:** orders, carts, checkout, subscriptions, ledger entries, refunds, payouts, wallet cards, domain purchases, QuickBooks, Stripe, Square.
2. **Major data mutations:** any migration or operation that UPDATEs, DELETEs, DROPs, MODIFYs, RENAMEs, TRUNCATEs or CHANGEs existing structures or records. Additive tables, columns and indexes stay Tier 2. This is the same list as the code (concern 4); "ALTER" alone is not on it, since adding a col
- Live harm goes the urgent path and still honours 0066 and privacy (0179). Audit findings become tickets in the owning lane, never a block (0180 line 428). No severity scale is set: where a ticket needs one, output a gap with a suggestion, never a value.

## 5. Ticket fields — SET
- Goal with owner, measure, due date and decision; every ticket links to its goal (handoffs/builder-playbook.md:240–245).
- Done when (queue move 25; builder-playbook.md:299).
- Lane: one of TeamRoster::LANES: project-manager, customer-service-manager, accounting-manager, it-manager, editorial-director, marketing-director, sales-director.
- Scope in / scope out as a required field: SUGGESTED (not used).

## 6. Size — SET: CLAUDE.md R6
- **R6. The session manager (Jason, 2026-11-13; handoff points 2026-12-03): every session:** A standing session manager watches the others (context, restarts, cost, release clashes, syncs, Railway), checking every working session's usage on each event: over 200k context, it hands off at its next handoff point; over about $10 in an hour or looping, it's stopped and the CEO told. One session per area, the five focused sessions (0181 §2's note, 2026-12-02). Builds are scoped to handoff points: one session per ticket's release, sized to finish under 200k context; a session hands off only at a handoff point (its release live, synced, claims returned, a handoff file written), never mid-build; a big ticket is split into releases that each fit, a fresh session per release. Finished sessions are archived on the check; one waiting on Jason never is. Goals and records live with the roles in the Work queue (owner, measure, due date, decision), not in a session.

## 7. Already set, duplicates, Founder questions — SET: CLAUDE.md R3, R20
- **R3. Build on what's there (Jason, 2026-11-10): every build:** Read an area's decisions and live code before changing it; extend or replace in place, never drop (the zip check blocks drops; `--drops` only with Jason's OK). **Never invent what's already set:** `git grep` decisions and live code first and cite the source; a gap is flagged with suggestions; every new Work-queue ticket is first checked by the ADR manager ("already set" cites its source and isn't ticketed as new; R20); an improvement is "Suggest a change to <decision>: …", never applied as decided.
- **R3a. Plan, Build, Implement, Confirm (Jason, 2026-12-02; 0180's note):** Planning starts with the ADR manager's check and cites what's set; anything new is a "Suggest a change to <decision>" decided by its tier before Building; Build, Implement and Confirm follow and check against the cited rules; the plan's approval authorizes its whole chain, with no further approval for what the plan names, while a new setting made outside an approved plan is an action needing its confirmation (Jason, 2026-12-03).
- **R20. Asking Jason (Jason, 2026-11-18; routed through the CEO, 2026-11-27): every session:** Tiers 1–2 publish alone after the before-and-after check; Tiers 3–4 resolve in their lanes (a high-risk area needs its Tier 4 recorded); only a Founder ruling (Tier 5) goes to Jason, as a Decision Brief. A question about a ticket goes into its Work-queue thread, where the Project Manager answers or escalates by tier; machinery problems go to the session manager, who sends them to the CEO; every session's work is documented on its ticket (Jason, 2026-12-03); the CEO answers within its authority and briefs Jason otherwise, never approving in his name. **His stated direction is the ruling:** recorded and acted on; a conflict is cited with a solution and acted on unless he redirects. Before any question or Decision Brief reaches Jason, the ADR manager checks the decisions, `faq.md` and the Terms/Privacy pages and answers "already set: <source>" or "open: <what>" (Jason, 2026-12-02: "Use the ADR manager to check ADR and FAQ, before creating new issues"). Every question opens "Decision (nothing changes on the site yet)…" or "Release (live within minutes of its checks passing)…"; "live" only when synced and byte-checked.

## 8. Today's rulings — SET
- Tickets only through the queue: CLAUDE.md's box; decisions/0180 note of 2026-12-02 ~14:40 UTC.
- The PM (8) owns every ticket's priority, intake and pipeline (handoffs/session-manager.md, 2026-12-03 ~19:50 UTC).
- Design before build (decisions/0180 note of 2026-12-03):
  §8's veto roles; the Editor for words, legibility and readability) and the Project Manager's (8) approval. Jason isn't
  in the visual sign-off.
- It moves R7's design review earlier, to the mockup before Building; §8's fidelity check then holds the build to that
- Nothing to Needs Founder without a complete brief (#201; GaugeTasks::briefEdit; queue.py brief send refuses until every required field is filled).
- Stall: 12 hours (decisions/0180 note of 2026-12-02, line 447).
- The queue moves on its own events, not on being asked (Jason, 2026-12-03 ~19:40; R38). Launch-gate and live-harm work only (0181 §2's note; R5).
- Duplicates are merged (0181 §2's note; R3). Marking shelf drafts 'obsolete' is SUGGESTED (the CEO's review of 19:54): a proposal only.

## 9. Moves the queue supports (tools/page-audit/queue.py): goal, due, adr, lane, withdraw, hold, record, new. No move sets an existing ticket's priority: a priority proposal is recorded, a person accepts.
