The brief is empty, and I can't see the repository, CLAUDE.md, or the transition plan document that defines phase 2. I can't write the plan or code changes for ticket #22 as written without inventing those details, and a session applying invented changes to your codebase would be worse than no plan.

Here is what I'd need and what I can say now.

**What the ticket gives me:**
- Goal: a task opens into a scope editor, with priority, a steps list, and a thread where Gemini and Claude work it.
- Done when: tasks run through four stages in-thread, each role has its own queue on the Work queue, cutover by Tue Dec 15, 2026.
- Scope: scope editor, priority, steps, thread. Claude usage stays within the $40 cap. "Start the build" goes through the session manager.

**What I cannot know from this ticket:**
1. **The four stages.** They're named in the transition plan, not here. I won't guess their names or transitions.
2. **The roles** whose queues are required, and how a task is assigned to one.
3. **The existing data model**: current task schema, tables, how threads are stored, whether a thread model exists.
4. **How the session manager is invoked** by "Start the build", including its interface and what it expects.
5. **How the $40 cap is measured**: per month, per task, or per account, where spend is tracked, and what happens at the limit (block, warn, or fall back to Gemini).
6. **The Gemini and Claude integration**: existing client code, auth, and how replies attach to a thread.
7. **Stack details beyond PHP 8.0**: framework, templating, DB layer, test setup. R3, R7, R11 and R37 are in CLAUDE.md, which I don't have, so I can't confirm my changes comply with them.

**What I need from you to proceed (any of):**
- The ticket Brief text (it arrived blank, possibly a paste or template failure).
- The transition plan's phase 2 section.
- Access to the relevant files: the current Work queue code, task and thread schema, session manager interface, and CLAUDE.md.

**What I can do once I have that:**
- Break the work into ordered, independently shippable steps (schema migration, scope editor, priority and steps, thread, role queues, cap enforcement, session-manager hook), each with its own verification.
- Write the PHP 8.0 changes against your real structures, checked against R3, R7, R11 and R37.
- Flag the cutover risk early. If the four-stage thread and role queues are the large parts, the Dec 15 date may need an interim cut, and I'd want to size that against real code instead of asserting it now.

Send the brief or the files and I'll turn this into a concrete, applicable plan.
