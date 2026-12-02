```json
{
  "ticket": {"id": 152, "item": "One daily digest instead of per-release Live emails", "gauge": "area:records", "priority": 2, "stage": "planning", "done_when": null},
  "scope": "DRAFT, not applied until a person verifies it. The ticket asks to replace the individual email sent each time a release goes Live with one daily digest. The ticket text is only its title, so the sender, the recipients and which 'Live' emails are meant are unconfirmed (see open_questions). R5 already says releases and data fixes appear 'in the digest', so a digest may already be set. Under R3/R3a/R20 the ADR manager must check decisions 0145, 0167, 0172 and 0179 and answer 'already set: <source>' or 'open: <what>' before this is built. If it is already set, the ticket should not proceed as new work. The Pre-Build Scope Gate requires a gate, harm or revenue link under R5, and the ticket names none. Provisional position: log, don't build, until one is named.",
  "in_scope": [
    "ADR-manager check (R3, R3a, R20) of decisions 0145, 0167, 0172, 0179 and 0163 for any existing digest or release-notice cadence, citing the source",
    "Only if that check finds the cadence open: stop sending one email per release going Live, and send one digest per day listing everything that went Live in the window",
    "Each digest entry names its release and ticket (a release.json names its ticket, per the Work-queue box) and, where a person must act, its full URL with anchor (R21)",
    "Data-fix entries carry their Undo, as R5 requires ('with Undo, in the digest')",
    "Send through the site's own email at no cost (R19, R36)",
    "Schedule the daily job through Scheduler::JOBS and AUTO (R35)",
    "Time zone labelling of times shown in the digest (R27)",
    "Updating faq.md only if a visitor-facing statement changes (R16)"
  ],
  "out_of_scope": [
    "Any change to order, payment, refund, invoice or other money emails (decisions 0098, 0166, 0177, 0178; R29)",
    "Customer- or member-facing transactional emails, unless the ticket owner confirms they are meant",
    "New tooling, meters, board features or process releases not needed for a gate (R5)",
    "Changing who may publish or escalate (decision 0179) or the communications routing model (decision 0172) without a 'Suggest a change to <decision>'",
    "Any use of M365 or an agent reading an inbox (R19)",
    "Any paid outside service for sending (R36)"
  ],
  "acceptance_criteria": [
    "Pass if the ADR manager's written result ('already set: <source>' or 'open: <what>') is attached before any build; fail if the ticket proceeds without it (R3, R20).",
    "Pass if, on staging in safe mode (decision 0165), publishing two test releases in one day sends zero individual 'Live' emails; fail if any is sent.",
    "Pass if exactly one digest is sent per day and it lists both test releases with ticket, release name and, where needed, a full URL (R21); fail otherwise.",
    "Pass if a data-fix entry in the digest shows a working Undo (R5, R23); fail if it is missing or Undo appears on anything money-related (R23).",
    "Pass if the digest is sent via the site's own email at $0 added cost and no new paid service appears in config (R19, R36); fail otherwise.",
    "Pass if every time in the digest shows the zone it happened in, labelled (R27).",
    "Pass if a failed digest run loses nothing: the next run includes the missed entries, and a failure is visible and is not a dead end (R26, R7).",
    "Pass if no order, payment or refund email changes behaviour, checked before and after (R29, R7).",
    "Pass if the digest contains no personal data and no sensitive or sacred nation-specific names; any landmark data is read only through Landmarks::visibleSql()/visible() (R33, decision 0066).",
    "Pass if the release is a zip with the zip check, byte-checked in the delivery log (R10), and restoring the prior per-release trigger in one release restores the old behaviour (R8)."
  ],
  "target_artifacts": [
    "Existing code that sends the per-release 'Live' email: not named in the attached rules; locate with git grep of live code and decisions before changing (R3) and cite the source",
    "app/lib/Scheduler.php: a new entry in Scheduler::JOBS and AUTO for the daily digest (R35)",
    "app/migrations/: only if a pending-digest record is needed; safe to run twice, MySQL-safe, no DELIMITER, guarded with information_schema (R11, R34)",
    "The release record (release.json) and the delivery log (R10): the source of the digest entries",
    "faq.md: only if a visitor-facing statement changes (R16)",
    "Pulse: only if a person must act on a digest item (R22)"
  ],
  "tier": "Provisional T2: an internal notification cadence that touches no money, public route or personal data. The attached files give only R20's routing (Tiers 1–2 publish alone after the before-and-after check; Tiers 3–4 resolve in their lanes; Tier 5 goes to Jason as a Decision Brief) and do not define the tiers. If the ADR check finds the change alters a rule in decision 0172 or 0167, treat it as a 'Suggest a change to <decision>' decided by its tier before building (R3a). Person to verify the tier.",
  "invariants_touched": [
    "Money & Billing: expected not touched. The digest must use the site's own email at $0 (R36, R19), nothing may move money (R29), and the money line is held per R19/R0. The attached files do not spell out the '$0 commission, sandbox-only, $0 baseline AI spend' wording, so check it against its source",
    "Destructive Data Mutations: expected none. Any migration must be safe twice, and an UPDATE/DELETE needs \"data_reason\" (R11). Never delete data (R33)",
    "Public Routing/Domains/Index holds: expected not touched. No public route or domain is added, and the search lock in decision 0181 is not touched. Confirm against 0181's text, which is not attached",
    "Decision 0066 / R33 (tribal nations' land): touched only if a digest entry mentions landmark data. If so, read through Landmarks::visibleSql()/visible() and expose no held names",
    "Privacy & Identity: no personal data in digest content. Decisions 0010, 0011 and 0077 are in the register, but their text is not attached, so check them",
    "R4/R20: the digest is a system email, not session chat. Nothing goes to Jason except through the CEO, and the Standing OK in R19 covers email to Jason through the site's own email",
    "R5: the ticket must name a gate, harm, revenue goal or money protected, or it is logged, not built"
  ],
  "stage_ceiling_reach_fence": "Cannot be verified from the attached materials: stage_ceiling and reach_fence are not defined in CLAUDE.md or decisions/index.md, and Job Manual V12 §1 is not attached. Known facts: the ticket's stage is 'planning' and done_when is null. Under R3a nothing new is built before the ADR manager's check and a decision by its tier. Reach is limited to the release/email pipeline: staging in safe mode first (decision 0165; R10), then one release at a time (R10), with no live-site action except on Jason's call (R7).",
  "citations": [
    "R3, R3a, R20: ADR-manager check before anything is ticketed as new; improvements are 'Suggest a change to <decision>'",
    "R5: no gate, no build; data fixes are backed up first, with Undo, in the digest",
    "R4 and the Work-queue box: silent sessions; the ticket moves through planned, built, implemented, confirmed; release.json names its ticket",
    "R6, R10: one session per area; claim before writing (checkout.py); one release at a time until 0179's order 1 is live",
    "R7, R8: end-to-end verification; a way back for every action; playbook read first",
    "R11, R34: safe-twice migrations, data_reason, Bluehost MySQL rules",
    "R19, R36: the site's own email, $0 spend",
    "R21, R23, R26, R27: full URLs, Undo only where it can be undone, no dead ends, labelled times",
    "R29: no test moves real money",
    "R33 and decision 0066: nations' land",
    "R35: Scheduler::JOBS and AUTO",
    "R37: PHP 8.0 syntax",
    "Decision 0145 (site audit and phased releases), 0165 (staging in safe mode), 0167/0172 (communications), 0179 (publish authority), 0163 (operations and spend), 0181 (launch gates): relevant per the register's titles only; their content is not attached and is not relied on"
  ],
  "open_questions": [
    "Is this already set? The ADR manager should check 0145, 0167, 0172, 0179 and 0163 for an existing digest or Live-notice cadence (R3, R20), because R5 already mentions 'the digest'.",
    "Which gate, live harm, revenue goal or protected money does this ticket serve (R5)? If none, log it and don't build.",
    "What does 'Live' mean here: release-went-live emails to the team, to Jason, or to businesses and members? Who receives the digest?",
    "What exact send time and time zone should the digest use, and should a day with no releases send nothing (not specified in the attached rules)?",
    "Should urgent items such as a failed publish or a rollback still send immediately? The attached rules do not say. If decided, write it as 'Suggest a change to decision 0172: ...'.",
    "Not defined in the attached files, so checks against them cannot be done: the single-owner lock, the 1-hour per-ticket cadence cap, the stage_ceiling and reach_fence values, the T1–T5 definitions, and the exact Money & Billing and Destructive Data Mutations invariant text. Only R6/R10 (one session per area; claim before writing) are available.",
    "Rollback snapshot: R5 and R8 require a backup first and a way back. Confirm what is snapshotted (the current per-release trigger code and its config) and where it is recorded.",
    "The done_when field is empty: who sets it, and do the proposed acceptance criteria stand in for it?"
  ]
}
```