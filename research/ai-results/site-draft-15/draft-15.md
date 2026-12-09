Ticket #15 is underspecified, so I can't responsibly draft the code changes yet. Here is what I can say, what I cannot know, and the questions that unblock it.

**What the ticket gives me**
- Title: M3, the Money section, with three parts: Outstanding with aging, Take a payment across orders, Credits on account.
- Goal: who owes what (aging), take a payment across orders, credits on account.

**What is missing**
- Done when, Scope and Brief are all empty. There are no acceptance criteria and no boundary between this ticket and neighbouring work.

**What I cannot know from this ticket alone**
1. The data model: the names and columns of the orders, payments, customers and credits tables, and whether a payment-to-order allocation table exists.
2. Aging buckets: standard 0-30/31-60/61-90/90+, or something else, and whether age counts from invoice date or due date.
3. Allocation rules for "take a payment across orders": oldest-first, manual selection by the user, or both. What happens to any unallocated remainder: does it become a credit on account?
4. Credits on account: how they are created (overpayment, refund, manual entry), how they are applied to later orders, and whether they expire.
5. Money representation: integer minor units vs decimals, currency handling, and rounding rules.
6. Where "the Money section" lives: its routes, controllers, views and navigation, and whether M1 and M2 already established patterns I should follow.
7. Permissions: who may take payments or issue credits, and what audit trail is required.
8. Test setup: how existing tests are structured, so I can write coverage in the same style.

**What I need from you (any one of these unblocks me)**
- Fill in Done when, Scope and Brief, or
- Point me to the relevant schema and the existing M1/M2 code, or
- Confirm defaults for the points above (for example: 0-30/31-60/61-90/90+ from due date, oldest-first allocation with manual override, overpayment creates a credit, integer cents).

**Why I'm not drafting code now**
Under R3/R7/R11/R37, a plan applied by another session must be exact. Guessing at table names or money semantics risks a plan that applies cleanly but computes wrong balances, and in a payments feature that error is costly and hard to spot. Once I have the answers above, I will deliver: a step-by-step plan, the migrations, PHP 8.0-compatible code (no enums, readonly properties, or other 8.1+ features), allocation logic with a transaction around payment posting, and tests for aging buckets, split payments and credit application.
