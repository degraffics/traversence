# ADR manager hand-off, 2026-12-04 (from session_01CXLi5jAz6nhy4VKLFGvtmt)
Role, rules and key files: as in `handoff-2026-12-03-r4.md` (its standing rule: cite design/identity-verification-reference.md, guided-filing-reference.md and ein-application-reference.md in planning; their "what tripped us up" tables at Confirm).

## Done 2026-12-03 (after 16:39 UTC)
- ADR checks: owner-paid expenses → ledger (commercial.md §5 register set; member offset account open, Jason/CPA); #201 plan; EIN on record (LEGAL_* set; sealed EIN open → moves 198–201, its plan checked); vector index (fallback set 0164 §5.2; "Down" wording a live harm, ControlEngine.php:500); #200 r2 (SILENT 12 h); #151 (set vs suggested list; 0181 lines 315–323 now proposed, not in force); #203 Twilio (switch on first signed text, set); delivery records (#1964/#1965 built); admin landing page (B fits 0109; 0171 §12 and landing need dated notes); #1971/#1972 (0179 before-and-after line, access and 0066 still block).
- Filed "Suggest a change" tickets: moves 277–295 (priority bands, intake, scope field, batch specifics, park/2–3, usage guard, queue.py priority), 468 (learning loop), 472 (batch.py max_tokens), 682 (0180 appendix marker, #1963).
- 0180: appendix marked superseded by G1 (#1963); note under line 120 (#1987, #271): "All roles on at R1" (line 324) replaced the standby set; standby/active is the Founder's switch.

## Corrections owed (not yet delivered: the session manager r6 was archived)
- I told #151's operator that roles 15 and 16 were on standby (citing 0180 lines 307–310). Wrong: line 324's later note seeds every role active at R1. 16 may run its check as ticketed.
- I advised lane `it-manager` for #103/106/107/113/175 and moves 286, 468, 472. The IT Manager is retired (G1); these reroute under the lanes ticket (V12 Lead slugs; GaugeTasks.php:138).

## Lesson
Read a decision's notes to the end before citing one: a later note on the same date can replace an earlier one (0180 lines 307–310 vs 324; the #133 lesson again).

## Open checks (waiting on others)
- Admin landing page (Jason 21:45): B (/admin/config/work-queue) recommended; dated notes needed on 0171 §12 and on where the admin opens, under the approved plan.
- Lanes ticket: V12 Lead slugs in TeamRoster::LANES / GaugeTasks.php:138; filed in project-manager until built.
- 0181 lines 315–323 (P1–P4, intake, batch) are proposed, not in force, until their tier decides (moves 277–295).
- Owner-paid expenses: member offset account (equity or loan) is Jason's and his CPA's call (0166 §4.2 change).
- #41's splits: not checked (its text never arrived).

## Standing reference list (cite in planning; "what tripped us up" at Confirm)
- design/identity-verification-reference.md: claims and verification (0070, #142/#203), address or name entry.
- design/guided-filing-reference.md: onboarding and E-commerce setup (0141/0142), Shop checkout (0169), multi-step admin flows (R23).
- design/ein-application-reference.md: business identity, the sealed tax ID (moves 198–201, #218), strict-field forms.
- Tier 4 owners: approval matrix rule 5 (territory 1 money → CFO; 5 privacy and identity → CIO).

## What the system learned
- Read a decision's notes to the end, and newest last, before citing: a later note can replace an earlier one on the same day (0180 lines 307–310 vs 324; G1 over the appendix table, now marked by #1963).
- The lane slugs in code lag the roster of record (G1): cite G1, not TeamRoster::LANES, for who owns work.
- "Set" means a decision or Jason's own words; a CEO order recorded only in a hand-off is a suggestion (Jason ~20:20).
- Check the approval matrix's territory owners before naming a Tier 4 reviewer (CIO for identity, not CFO).
