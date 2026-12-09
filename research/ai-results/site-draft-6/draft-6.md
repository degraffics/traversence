I can't draft code for this yet, and I'd rather say why than guess. The ticket text is all I have, and I can't see the repository, CLAUDE.md, or the Modules code. That means I don't know the contents of rules R3, R7, R11 and R37, so I can't confirm that a draft follows them. I'm not going to invent what they say.

Here is what I cannot know from the ticket alone:

1. **What counts as a paid account.** "Every paid service on it" is the done-when, but there is no list of services and no indication of where they are defined. Is there a table, a config array, or a registry? If I guess a data source, the code will be wrong.
2. **Where each column comes from.** Cap, spend, bills and source each need a data origin: a database column, an API call to the vendor, or a manual entry. "Source" is also ambiguous. It could mean where the spend figure came from, or where the account originated.
3. **What "bills" means.** It could be a count of invoices, a list of them, or the latest invoice amount. The row shape depends on this.
4. **How the Modules tabs are built.** I don't know the existing tab pattern, the template or view layer, how tabs register, or how permissions are checked. A new tab has to match all of this to be applied as written.
5. **Time period for spend.** Current month, billing cycle, or lifetime is not stated.
6. **PHP 8.0 compatibility.** I know the constraint (no enums, no readonly properties, no `never` return type, no first-class callable syntax), but without the code I can't tell you what the codebase already uses.

What I can offer is a plan skeleton that stays valid whatever the answers turn out to be:

- Add a Ledger tab to Modules using the same registration and rendering path as the existing tabs.
- Build a single query or service method that returns one normalized row per paid account with the fields: account name, cap, spend, bills, source.
- Render those rows in a table, with an explicit empty state.
- Add a check that every paid service in the source list appears in the output, since that is the done-when.

To turn this into real changes, please send me:

- The text of R3, R7, R11 and R37.
- The files that define an existing Modules tab (controller, view, registration).
- The place where paid accounts or services are stored, and the schema for caps, spend and bills.
- A one-line definition of "source" and "bills."

With those, I can write the exact plan and diffs for a session to apply.
