I can't produce a usable plan from this ticket yet, and I'd rather say so than invent one. Here is what I can and can't tell from it.

**What the ticket gives me**
- Title: "M4: Place an order, guided, the archived E-Commerce orders page retired"
- Goal: a guided flow with these steps: client, items, where and tax, terms, review and send.
- Scope: retire the old E-Commerce orders page.
- Done when: empty.
- Brief: empty.

**What I cannot know from here**
1. **The codebase.** I haven't seen any files, so I don't know the framework, routing, models, templates, or where the "archived E-Commerce orders page" lives. Any file path or function name I wrote would be a guess, and a session applying it as written would be applying fiction.
2. **CLAUDE.md.** The ticket cites rules R3, R7, R11 and R37 and PHP 8.0, but the rule text isn't in front of me. I can't say what they require, so I can't claim the plan complies with them.
3. **Acceptance criteria.** "Done when" is blank, so there is no testable definition of finished.
4. **Behavior of each step.** Unspecified:
   - Client: pick an existing one or create new, and from what data source?
   - Items: from a catalog or free-form, and how are quantities and prices handled?
   - Where and tax: whether tax is computed locally or by an external service, and which jurisdictions and rules apply.
   - Terms: which terms exist, and whether they are fixed or per-client.
   - Review and send: what "send" means (email, API call, status change), to whom, and whether it is reversible.
5. **"Retired."** It's unclear whether that means deleting the page, redirecting it, hiding the navigation entry, or keeping it read-only for history. These have very different risk, especially if old orders must stay viewable.
6. **Data.** Whether existing orders need migrating, and whether a schema change is required.

**What I need to proceed**
- The brief, or answers to the questions above.
- The relevant code: the current orders page, the order model and schema, and the routing/menu registration.
- The text of R3, R7, R11 and R37.
- A concrete "Done when" list.

**What I can offer now, as a skeleton only (not apply-ready)**
1. Add a multi-step order flow: client, items, where and tax, terms, review and send, with server-side validation at each step and a single transactional write at the final step.
2. Replace the old orders page entry point with the new flow.
3. Retire the old page (decision needed: redirect vs. remove) and verify no remaining links point to it.
4. Tests for each step's validation and the final submit.

I'd treat that as a list of topics to decide, not as code to run. Send the missing material and I'll turn it into a concrete plan with the actual code changes.
