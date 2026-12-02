```json
{
  "ticket": {
    "id": 150,
    "title": "Look only where it matters: no browser looks for releases that touch no page",
    "merged": [58],
    "gauge": "area:records",
    "priority": 1,
    "stage": "planning",
    "status": "DRAFT ONLY: nothing here is applied until a person verifies it"
  },
  "scope": "Today the before-and-after check appears to open a browser for every release, including releases that change no page. Ticket 58, merged in, reports false blocks when the check runs against staging's live data. Proposed scope: (a) decide from the release's file list whether it touches a page, and skip the browser look when it does not; (b) stop staging's live data from producing false blocks. The exact current behaviour of the check is not in the supplied files and must be read from decisions and live code before any build (R3, R3a). R5 applies first: this is a check refinement, so it is built only if it blocks a launch gate or a live harm. The ticket names neither, so it is currently logged, not built.",
  "in_scope": [
    "Rule for 'this release touches no page' versus 'touches a page', decided from the zip's file list. A release.json already names its ticket (CLAUDE.md box).",
    "Skip the browser look for no-page releases and record in the delivery record why it was skipped.",
    "Keep the browser look at 1280 and 390 for any release that touches a page (R7, R17).",
    "Find why the check on staging's live data gives false blocks (ticket 58) and fix it at the cause (R8: fix at the cause).",
    "Evidence replay: run the old and new check over the same set of past releases and compare the results."
  ],
  "out_of_scope": [
    "Any change to what the check blocks for page-touching releases.",
    "New tooling, meters, board features or other process releases (R5), unless the ADR manager confirms this one blocks a gate.",
    "Any spend, billing, payment or AI call (R29, R36).",
    "Any data change on live or staging records. If one is later needed it requires 'data_reason' and a backup first (R11, R5).",
    "Changes to public routes, domains or search (0181 search lock), and to the landmark or nation's-land rules (R33, 0066).",
    "Parallel-release changes (0179's order 1). One release at a time still applies (R10)."
  ],
  "acceptance_criteria": [
    "PASS if the ADR manager's check is recorded in the ticket before building, saying 'already set: <source>' or 'open: <what>', and the ticket names its gate or live harm (R3, R3a, R5, R20). FAIL if either is missing.",
    "PASS if a release with no page file in its zip makes zero browser looks and the delivery record states 'no page touched' with the file list. FAIL otherwise.",
    "PASS if a release that touches a page still gets the 1280 and 390 look, with no sideways scroll at 390 (R7, R17). FAIL if any page-touching release is skipped.",
    "PASS if a replay of a named set of past releases (set chosen by the ticket owner) shows no release that touched a page was skipped. FAIL on any miss.",
    "PASS if the false blocks cited in ticket 58 no longer occur on that same replay, and any release the old check correctly blocked is still blocked. FAIL otherwise.",
    "PASS if shipping the change follows R10 (claim via checkout.py, zip check, byte-for-byte, delivery log, one release at a time) and the release is called 'live' only once synced and byte-checked (R20). FAIL otherwise.",
    "PASS if the release is verified on staging in safe mode first (0165) and the previous check version is kept restorable. FAIL if no way back exists (R8)."
  ],
  "target_artifacts": [
    "The before-and-after check's code and its decision. This is probably decision 0145 (The Site Audit and Phased Releases), but the exact files are not named in the supplied material. Find them with git grep before the build and cite the source (R3); do not guess paths.",
    "The release record (release.json and delivery log) so the 'no page touched' reason is stored (R10).",
    "Decision 0145 as a suggested change only (see open_questions).",
    "A faq.md entry only if a visitor-visible behaviour changes. The expectation is none, so state 'no visitor change' (R16)."
  ],
  "tier": "T2 (provisional). The tier definitions are not in the supplied files, so this must be confirmed. Reason: an internal release-check change with no money, no public page, no data mutation and no personal data, so it would publish alone after the before-and-after check (R20). It should be raised if the owner finds that skipping a look could let a broken page ship, which makes it a check-integrity risk. The Tier 4 owner of the release area would then decide (R20, R5).",
  "invariants_touched": [
    "Money & Billing: not touched. The ticket moves no money (R29) and spends nothing (R36). The check should reduce browser use, so it adds no AI spend. The '$0 commission' and 'sandbox-only' wording of the gate is not in the supplied files, so the invariant cannot be cited.",
    "Destructive Data Mutations: none planned. Any UPDATE or DELETE would need 'data_reason' (R11) and a backup first with Undo (R5). Looking at staging's live data must go through the test accounts and live-read.yml (R7).",
    "Public Routing/Domains/Index holds: not touched. The search lock in 0181 is unaffected. The 'holds' wording is not defined in the supplied files.",
    "Decision 0066 / R33: not touched directly. The check must not copy nation-specific or sensitive landmark data from staging into logs or reports, and landmark reads stay through Landmarks::visibleSql() / visible().",
    "Privacy & Identity: no personal data is drafted here. Staging data used in the replay must not be written into ticket text. The supplied files do not define a Privacy & Identity rule beyond decisions 0110 and R7, so none is cited.",
    "Staging safe mode (0165, R10): the check reads staging, so the fix must stay read-only there."
  ],
  "stage_ceiling_reach_fence": "Cannot be checked as written: 'stage_ceiling' and 'reach_fence' are not defined in CLAUDE.md or decisions/index.md. Provisional reading: the ticket is at stage 'planning', so under R3a it stays in planning until the ADR manager's check is done and any new rule is decided by its tier. Reach is limited to the release-check path and its records. Nothing touches live pages, money, the data schema or the search lock (0181). Confirm the real ceiling and fence values with the session manager.",
  "citations": [
    "R3, R3a: build on what's there; ADR manager check first; improvements are 'Suggest a change'",
    "R4 and the Work-queue box: silent sessions; no work without a ticket; release.json names its ticket",
    "R5: no gate, no build; no check refinements unless one blocks a gate; backed up first, with Undo",
    "R7: end-to-end verification, live data only through test accounts and live-read.yml, Design reviewer at 1280 and 390",
    "R8: playbook, a way back for every action, fix refusals at the cause",
    "R10: release through git, claim with checkout.py, one release at a time (0179 order 1), staging safe mode (0165)",
    "R11: UPDATE/DELETE needs 'data_reason'",
    "R16: faq.md update per build",
    "R17: phone layout at 390",
    "R20: tiers, before-and-after check, 'live' only when synced and byte-checked",
    "R29, R36: no real money moves in tests; no spend without revenue; AI cap",
    "R33 / decision 0066: nations' land; Landmarks::visibleSql()",
    "Decision 0145 (The Site Audit and Phased Releases): likely home of the check, per the register title only",
    "Decision 0165 (staging is live in safe mode)",
    "Decision 0162 (migrations at publish, copied first, leftovers tracked by release)",
    "Decision 0179 (publish authority and escalation)",
    "Decision 0181 (launch gates and the search lock)"
  ],
  "open_questions": [
    "Which of 0181 §1's six gates, or which live harm, does this ticket serve? If none, R5 says log it and do not build. Do the false blocks (ticket 58) stop releases that a gate depends on?",
    "ADR manager check: is the skip-the-look rule already set in decision 0145 or elsewhere (R3, R20)? The supplied files contain only the register line for 0145, not its text.",
    "Which exact files implement the before-and-after check, and which of them decide what a release 'touches'? These must be found by git grep and cited.",
    "How is 'touches a page' defined? Shared code under app/ (lib, ui, app-shell helpers, per R37) can change every page. Suggest a change to decision 0145: treat any release whose zip includes a shared include or helper as page-touching unless the check proves otherwise, so skipped looks cannot hide a broken page.",
    "What caused the false blocks in ticket 58 (staging's live data differing from live, or data changing between the 'before' and 'after' look)? The cause is not stated in the ticket.",
    "Which past releases form the replay set, and who confirms the result?",
    "'Single-owner lock' and the '1-hour per-ticket cadence cap' are not in the supplied files. The only matching rule is claim-before-writing via checkout.py (R10). Confirm the cap's source and value before this ticket starts building.",
    "The Job Manual V12 §1 invariants named in the gate (the $0 commission wording, the 'sandbox-only' term, 'Public Routing/Domains/Index holds') are not in CLAUDE.md or decisions/index.md. Please attach them so they can be cited rather than assumed.",
    "Tier confirmation: the tier definitions are not in the supplied files, so T2 is a proposal for the Tier 4 owner to confirm."
  ]
}
```