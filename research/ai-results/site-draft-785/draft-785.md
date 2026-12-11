PLAN:
I cannot write a correct change from what I was given. The three files are only partly shown, and the ticket's brief asks for things that rest on facts I do not have.

- LaunchChecklist.php is new, so I can write it. It needs the six gates from 0181 §1 as candidate items, each with an executive, a check on live and the decisions it cites. I do not have 0181 §1 or each executive's role text.
- The new table must be classed in app/lib/staging-tables.php in the same release (R14). I was not given that file, so I cannot edit it.
- The "why" check in GaugeTasks::add needs to know what counts as "live harm, revenue or money (R5)". CLAUDE.md R5 was not given, so a refusal rule written now would be a guess.
- The tv_cb_wq_launch replacement would call LaunchChecklist::items() and match a ticket by goal or field. The matching key is not specified (the ticket's gauge, its goal text or its parent goal), so I cannot write a correct matcher.
- The Launch Checklist panel in tv_cb_wq_sections needs a ticket count and a "ticked on live" reading. How a live check is run and read is unspecified.
- Showing the item on the ticket in tv_cb_wq_page depends on the same matching rule.
- Applying any one of these in isolation would leave the system inconsistent. For example, refusing new tickets without a known item before any items are seeded would block all ticket creation.

Assumes: GaugeTasks::add's $why is the only free-text field R5 can be checked against.
Assumes: Thresholds::get and GATES hold any limit the checklist needs (for example a due window); none is introduced here.

QUESTIONS:
- What are the six launch gates in decisions/0181 §1 and the 2026-12-03 note §2–§3: each one's executive owner, its measurable check on live, and the decisions it cites?
- What exactly does CLAUDE.md R5 require a ticket's why to name (the wording for live harm, revenue and money), so the new-ticket refusal matches it?
- How should a ticket be matched to a checklist item: by its parent goal (the "area:goals" ticket), by text in its why/goal, or by an explicit field on the ticket?
- How is "ticked on live" decided for an item: a check the site runs itself (what query or URL), or a person's recorded tick?
- May I be given app/lib/staging-tables.php so the new launch_checklist table is classed in this release?
