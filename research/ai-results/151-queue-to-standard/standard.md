# The standard each open ticket is checked against (#151, job 1). Excerpts are verbatim, each with its source.

## 1. decisions/0181 — the Launch Checklist note and the priority rule (Jason, 2026-12-03)
## Note (Jason, 2026-12-03, Tier 5, recorded by the CEO): a standard, a Launch Checklist, and the queue that ticks it

Jason: "gates sound more like priorities. a fully functional, user- and listing-friendly platform is a standard to always
be present, so it isn't a gate. If we are to Launch, then a Launch Checklist makes sense and it should be something the
executive team establishes from each of their roles and responsibilities. the build queue should be used to generate work
that check off all ticks on the checklist."

1. **The standard, always:** a fully functional, user- and listing-friendly platform. It holds for every release, before and
   after launch, under the decisions and rules already set; it is not a gate.
2. **§1's six gates are replaced by the Launch Checklist.** Each executive (V12, adopted 2026-12-02) sets the checklist items
   their role and responsibilities need for launch, each measurable (how it's checked, on live) and citing the decisions it
   rests on. The CEO gathers them; a Tier 5 item (Jason's own, like the real $4.95 purchase and refund) stays his.
   §1's six gates become candidate items for their owners to keep, reword or drop.
3. **The Work queue generates the work that ticks the checklist:** each item has its tickets, each ticket names its item, and
   an item is ticked only by its check passing on live. Until the checklist is complete, R5 builds only what ticks an item,

**Note (Jason, 2026-12-03 ~19:55 UTC, through the CEO: "Prioritize the queue with the pm. Set how new work gets Prioritized. Use batch for what we can under the credit threshold and get this work moving"):** the Work queue's priority rule, under R5. The CEO set it within Jason's direction.
- **P1, now:** a live harm on the site, or a Launch Checklist item due within 7 days or blocking another item.
- **P2, next:** the other Launch Checklist items, by due date.
- **P3:** money protected or the revenue goal, with the link stated (R5).
- **P4:** logged, not built until the Checklist is complete (ideas, tooling, refinements, process).
- **Within a band:** earliest due first, then whatever unblocks the most, then the smallest. Jason's own rulings take the place he gives them.
- **Intake:** every new ticket gets its band, due date and Checklist item at creation, from the PM after the ADR check. Nothing waits unranked.
- **R0 follow-up (P2, after #200 r2):** the site computes the rank from band, due date and blocks, so ranking stops being agent work.
- **Batch:** non-urgent analysis (ADR checks and plan drafts for upcoming tickets, brief drafts, FAQ entries, test-case lists, design-review prep, ranking) goes through `tools/batch/batch.py`, with every job naming its ticket. Haiku by default, Sonnet only where Haiku's answer fails review. At most $5 per submit and $15 a day; the real cost is recorded on the ticket. Sessions only apply and verify the answers.

## 2. CLAUDE.md — R3, R3a, R5, R6, R20 and the queue box
> **Silent by default (R4, Jason 2026-11-27, enforced 2026-11-28).** Nobody reads this session's chat: every word
> written there costs usage. Write no progress notes, plans, recaps or summaries in your own chat. Use tool calls,
> commits and one short message to the session manager per result (what's done, its link, what's needed). End every
> turn with no text: not one line, not "Logged", not an apology (Jason, 2026-11-28 20:13 UTC). The CEO session is the only session that writes to Jason.
> **The Work queue is the only development lane (Jason, 2026-11-28).** "Sessions dont get to do something out of
> sync or our work process! They should be the shiny example of how an agent utilizes Ai and our system." Nothing is
> built, batched or sent without its Work-queue ticket; take work only from the queue, in its order, and move the
> ticket through planned, built, implemented, confirmed as you go. A release.json names its `ticket`. No session starts
> work that isn't a ticket; one found working off-queue stops and tickets it first, the session manager enforcing (Jason,
> 2026-12-02: "fix this! The queue is our only way to manage the work we are doing"; 0179's note).
- **R3. Build on what's there (Jason, 2026-11-10): every build:** Read an area's decisions and live code before changing it; extend or replace in place, never drop (the zip check blocks drops; `--drops` only with Jason's OK). **Never invent what's already set:** `git grep` decisions and live code first and cite the source; a gap is flagged with suggestions; every new Work-queue ticket is first checked by the ADR manager ("already set" cites its source and isn't ticketed as new; R20); an improvement is "Suggest a change to <decision>: …", never applied as decided.
- **R3a. Plan, Build, Implement, Confirm (Jason, 2026-12-02; 0180's note):** Planning starts with the ADR manager's check and cites what's set; anything new is a "Suggest a change to <decision>" decided by its tier before Building; Build, Implement and Confirm follow and check against the cited rules; the plan's approval authorizes its whole chain, with no further approval for what the plan names, while a new setting made outside an approved plan is an action needing its confirmation (Jason, 2026-12-03).
- **R5. Launch first: no checklist item, no build (Jason, 2026-11-27, 2026-12-03; 0181 §2 and its note of 2026-12-03): every session, until the Launch Checklist is complete:** A fully functional, user- and listing-friendly platform is the standing standard, never a gate; until the executives' Launch Checklist is complete, every ticket names the checklist item it ticks, a live harm, the revenue goal or the money it protects (indirect links stated); otherwise it's logged, not built. No new tooling, meters, board features, check refinements or process releases unless one blocks a gate; releases go live once their checks pass (Jason, 2026-11-28), data fixes too, backed up first, with Undo, in the digest; a high-risk area's review is its Tier 4 executive's, not his (Jason, 2026-12-02; 0179's note).
- **R6. The session manager (Jason, 2026-11-13; handoff points 2026-12-03): every session:** A standing session manager watches the others (context, restarts, cost, release clashes, syncs, Railway), checking every working session's usage on each event: over 200k context, it hands off at its next handoff point; over about $10 in an hour or looping, it's stopped and the CEO told. One session per area, the five focused sessions (0181 §2's note, 2026-12-02). Builds are scoped to handoff points: one session per ticket's release, sized to finish under 200k context; a session hands off only at a handoff point (its release live, synced, claims returned, a handoff file written), never mid-build; a big ticket is split into releases that each fit, a fresh session per release. Finished sessions are archived on the check; one waiting on Jason never is. Goals and records live with the roles in the Work queue (owner, measure, due date, decision), not in a session.
- **R20. Asking Jason (Jason, 2026-11-18; routed through the CEO, 2026-11-27): every session:** Tiers 1–2 publish alone after the before-and-after check; Tiers 3–4 resolve in their lanes (a high-risk area needs its Tier 4 recorded); only a Founder ruling (Tier 5) goes to Jason, as a Decision Brief. A question about a ticket goes into its Work-queue thread, where the Project Manager answers or escalates by tier; machinery problems go to the session manager, who sends them to the CEO; every session's work is documented on its ticket (Jason, 2026-12-03); the CEO answers within its authority and briefs Jason otherwise, never approving in his name. **His stated direction is the ruling:** recorded and acted on; a conflict is cited with a solution and acted on unless he redirects. Before any question or Decision Brief reaches Jason, the ADR manager checks the decisions, `faq.md` and the Terms/Privacy pages and answers "already set: <source>" or "open: <what>" (Jason, 2026-12-02: "Use the ADR manager to check ADR and FAQ, before creating new issues"). Every question opens "Decision (nothing changes on the site yet)…" or "Release (live within minutes of its checks passing)…"; "live" only when synced and byte-checked.

## 3. Today's rulings (decisions/0180 notes of 2026-12-02 and 2026-12-03)
**Note (Jason, 2026-12-02, ~14:40 UTC, through the CEO): every session's work is a ticket.** "fix this! The queue is our
only way to manage the work we are doing." Sessions, like agents, take only ticketed work; off-queue work stops and is
ticketed first (the session manager enforces); the queue shows what each session is doing within a minute (0179's note
of the same time).

**Note (Jason, 2026-12-03, through the Work queue and the CEO): design before build, signed off by the specialists.**
His words: "Design before build. this should include the agent specialists that ensure the site design is being built
right, not just UI/UX." (queue move 25, #189); "push the design before build to the next so everything from here on is
done right." (relayed by the CEO, ~12:15 UTC); and, recorded by the CEO for moves 27, 29 and 30: the Editor joins for
content, legibility and readability; "I wont see it. I am not included in the visual sign off process" (the specialists
and the Project Manager approve); "shouldnt we be using the graphic/UI/UX designer to craft mockups?".
- A ticket that changes a page doesn't enter Building until its mockup (crafted by the UI/UX designers, 27) has a
  recorded review by the named specialists (the Cognitive Load & Simplicity Guardian 15 and the Editorial Director 12,
  §8's veto roles; the Editor for words, legibility and readability) and the Project Manager's (8) approval. Jason isn't
  in the visual sign-off.
- It moves R7's design review earlier, to the mockup before Building; §8's fidelity check then holds the build to that
  mockup. Whether a ticket changes a page is decided from its words and paths at Planning, with the PM able to override;
  `reach.py` still narrows the release's own look (0179's notes of 2026-11-28).
- Suggested numbers for the design rules in code (with the UI/UX manager, on #189): text at least 11px, public pages at
  reading grade 8 or below.

**Note (Jason, 2026-12-03, on the approval matrix's gaps G1–G14 (queue move 78, through the CEO): 'refunds and credits should always be authorized by a real person. Suggestions from agents will be accepted or denied. Approved plans/agent reach: if agents can create plans, the tiers should keep them from making changes to their own roles, so if this is the case, then plans approved can change agents reach. I am fine with everything else outlined.') The approval matrix's rulings for this decision (gaps G1, G2, G7, G9–G14).**
3. **Agents and plans (G12):** agents may create plans, but no agent proposes or approves a plan that changes its own
7. **Intake (G11):** the ~22:20 note's "nothing is queued until Jason approves" covers only his own drafts and true Tier 5;
9. **Who approves a plan (G14):** Tiers 1–2 the Project Manager (8); Tier 3 the area's middle manager; Tier 4 its

- Every ticket's priority, intake and pipeline is the Project Manager (8)'s (handoffs/session-manager.md, 2026-12-03 ~19:50 UTC: 'Per 0180, the Project Manager (8) ... owns every ticket's priority, intake and pipeline'; handoffs/ceo-2026-12-03.md: 'PM owns every ticket').
- Nothing goes to Needs Founder without a complete brief: a Founder ruling's brief is sent only when every required field is filled (decision, why_you, boundary, a_text, a_pros, a_cons, b_text, b_pros, b_cons, recommend, delay_impact, cost; #201, GaugeTasks::briefEdit, tools/page-audit/queue.py).

## 4. Moves the queue supports (tools/page-audit/queue.py): goal (its Checklist item), due, adr, lane, withdraw (a duplicate names the ticket it duplicates), hold (parked), record, new (a split's parts). A priority set by a person is never overridden (TeamRunner CHARTERS project-manager 'never').
