I can't draft a safe plan from this ticket as written, and I'd rather say so than guess. Here is what's missing, what I'd need, and what I can offer in the meantime.

**What the ticket gives me**
- Title: a vendor's default category from QuickBooks, once confirmed in the sandbox.
- Goal: Bills use the vendor's own category first.
- Done when: "Confirmed in the sandbox."
- Scope and Brief: empty.

**What I cannot know from this text**
1. **Which code path assigns categories to Bills today.** I have no file names, class names, or current precedence rules, so I can't say where "vendor's own category first" would be inserted or what it would sit ahead of.
2. **What "vendor's default category" maps to in QuickBooks.** QuickBooks vendors don't have a single obvious "default category" field the way some systems do. It could mean a default expense account, a field on the Vendor entity, or the account most recently used on that vendor's past Bills. These lead to different API calls and different code. I'd be inventing the answer if I picked one.
3. **Whether the vendor data is already synced into Traversence or must be fetched live.** This changes whether the work is a mapper change, a new sync field, a migration, or an API call.
4. **What "confirmed in the sandbox" means concretely.** I don't know which sandbox company, which test vendors exist, or what observable result counts as confirmation (a created Bill showing the right account, a log line, a UI field).
5. **The fallback behaviour.** "First" implies a precedence order, but I don't know what comes second, or what should happen when the vendor has no default or the category no longer exists in the chart of accounts.
6. **Scope boundaries.** Whether this affects only newly created Bills or also re-processed ones, and whether it applies to all Bill sources or only some.

**Why I'm not drafting code anyway**
Any diff I wrote would be guesswork about files and fields I haven't seen. Under R3 and R7 I shouldn't present an unverified change as ready to apply, and a session applying it "as written" would either fail or, worse, silently implement the wrong interpretation of "default category."

**What I need to proceed (any of these would unblock me)**
- The file(s) or class(es) where Bill category is currently resolved, plus the current precedence logic.
- Which QuickBooks field or endpoint "default category" refers to, ideally a sample Vendor JSON from the sandbox.
- How vendors are stored or synced on the Traversence side.
- The specific sandbox acceptance check: which vendor, which expected category, and where to observe the result.
- The intended fallback order and the behaviour when no vendor default exists.

**What I can say now about approach, labelled as assumption**
If the answer to point 2 is "a default expense account on the Vendor," the likely shape is: read that field during vendor sync, store it on the local vendor record, and have the Bill category resolver consult it before existing rules, falling back to current behaviour when it is empty or invalid. Any new code would target PHP 8.0 (R37). I would not write it until the points above are confirmed, because every concrete step depends on them.

**Suggested ticket edit**
Fill in Scope and Brief with: the target resolver location, the QuickBooks field in question, the fallback order, and one named sandbox vendor with its expected category. With that, I can produce an actual plan and diff.
