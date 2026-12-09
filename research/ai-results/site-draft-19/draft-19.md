I can't responsibly draft code for this ticket yet, because the ticket text gives me almost nothing to work from, and I can't see the repository, CLAUDE.md, or Decision 0178.

**What the ticket actually says**
- Goal: "Net 15 / Net 30, granted by you only". That reads as: customers can be given Net 15 or Net 30 payment terms, and only one specific person (presumably Jason, per the title) can grant them.
- "Done when:" is empty.
- "Brief:" is empty.
- Scope points to Decision 0178, which I don't have.

**What I cannot know**
1. **What Decision 0178 says.** It's named as the scope and likely defines the data model, the permission rule, and what "granted" means. Without it I'd be inventing requirements.
2. **What "you" refers to.** The title says Jason, the goal says "you". I'd guess a single-user permission check, but I don't know how identity or roles are modeled here (user ID, role flag, config value).
3. **What a credit term is in this codebase.** Is it a field on a customer, on an order, or on an invoice? Is there an existing terms or payment-method concept? Is "Net 15 / Net 30" an enum, a lookup table row, or a number of days?
4. **What it affects.** Due-date calculation, invoice display, overdue logic, checkout gating, reports? None of that is stated.
5. **Where and how it's granted.** Admin screen, API endpoint, CLI, a field edit? Unknown.
6. **Schema and migration conventions, test setup, and the exact content of R3, R7, R11, R37.** I can only say PHP 8.0 is the language target. I won't guess at what the numbered rules require.

**What I'd need to proceed**
- The text of Decision 0178.
- The ticket's "Done when" and "Brief", or confirmation that they're meant to be empty.
- The relevant existing code: where customers, invoices or orders and their payment terms live, and how permissions or user identity are checked.
- The text of R3, R7, R11 and R37.

**Questions the ticket owner should answer**
- Is "granted by Jason only" an enforced permission (others get an error) or just a recorded attribution (anyone can set it, it logs Jason)?
- Are Net 15 and Net 30 the only allowed terms, or should the design allow more later?
- Is there a default term for customers with no grant, and does revoking a grant need to be supported?
- Should grant and revoke events be audit-logged?

If you send the missing material, I'll produce a concrete plan (data changes, permission check, the code to apply as written, tests) against the real structure. Writing PHP now would mean fabricating table names, class names, and rules, and a session applying that "as written" would do damage.
