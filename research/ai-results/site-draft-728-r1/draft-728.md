PLAN:
- Stop here, no code changes: the ticket's own Done-when requires a decision on M25 (the co-owner cover) that only a person can give, and the last draft was sent back for asking it.
- AiCredits::pots() already counts each pot once, and "listing" pots are keyed per listing, but a listing with several owners appears in each owner's pots. The backstop (AiCredits::state, `$cents = array_sum(array_column($pots, 'cents'))`) therefore multiplies a shared business's plan cover across its owners, because each owner's spend is capped against the full plan cover.
- The brief says "shared pots stay (no change); backstop is half of the distinct pots' plans counted once, not summed per owner". I read this as the decision (CFO #8894): the pot stays shared, so the backstop is not changed in meaning for a single member. What it asks me to count "once, not summed per owner" is across owners, which needs the spend of ALL owners of a shared pot to be summed against the cover. That is a different design: the cap would be per pot, on pot-wide spend, not per member spend.

Assumes: AiCredits::state's `$spent` is per member (`created_by = ?`) and `$cents` is the sum of that member's own pots. Assumes: ai_jobs.charged_to ('user:<id>' or 'listing:<id>') identifies which pot paid, so per-pot spend can be read without created_by. Assumes: Team::listingsOf's shape (role 'owner') as used today.

FILES:
(none)

CHANGES:
(none)

QUESTIONS:
- M25 co-owner cover: the cap is half of a business's plan, but it is checked against each owner's own month spend, so two owners could together spend 2× the cover. Which is intended? (a) Per member as now (each owner may spend up to half the shared plan's price: confirm on the ticket and add the test only), or (b) per pot, with the cap checked against everything charged to that pot by all its owners (changes AiCredits::state to read spend by charged_to, not created_by). Only a person can pick; the ticket's Done-when accepts either, but the code differs.
