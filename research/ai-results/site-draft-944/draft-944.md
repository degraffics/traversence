PLAN:
I cannot draft a correct change from the files given, so I give no CHANGES. Two things are missing and neither can be guessed.

1. Where the pilot ruling sits. The ticket sets the policy (decisions/0034 "Core only during the pilot", "The chamber exception"; decisions/0181) but not the facts the code needs. Billing::trial would have to refuse plans above Core, and chamberGrant would have to count chambers in the pilot zone. That requires:
   - a pilot-on flag, and the pilot zone's definition;
   - how a chamber listing is recognised (a category, a Nexus kind, or a tag);
   - the cap of 3 and the AI-credit cap for E1, both of which must be Thresholds settings (decisions/0163) with Tier 4 defaults, not numbers in code.
   Assumes: Thresholds::get(key) with the key/default registered in the Thresholds::GATES array (app/lib/Thresholds.php, not provided).
   Assumes: how a chamber and the pilot zone are stored (the ticket names no field).

2. The grant record. The ticket says no subscription-grant table exists and proposes a guarded migration adding grant_source and review_date columns to subscriptions. The migration conventions (file naming, information_schema guard form, staging-tables classification for R14) are not in the files given. I won't invent a migration blind.

What is clear and ready once those facts exist:
- Billing::pilotTrialWhyNot(plan, type, id): return '' or the reason. It refuses a non-Core listing plan while the pilot is on, unless the call is a chamber grant. trial() calls it first.
- Billing::chamberGrantCount(pdo): the count of live comped Cornerstone grants.
- Billing::chamberGrant(pdo, by, listing, reviewDate, aiCap): refuses a 4th, a missing review date, or an AI cap above the E1 limit. It records grant_source and review_date on the subscription row.
- Promotions::create: a trial promo may name Core only (trial_plan check).
- tools.php: the trial form offers Core only, plus a chamber-grant action.
- Claims::activate: clamp the claim trial to Core.

QUESTIONS:
- What marks a listing as a chamber of commerce, and how is the pilot zone defined (a category or Nexus kind, and a zone or place key)? Please also say whether the pilot-on switch already exists. No file given records either.
- What are the Thresholds keys, or should I add new ones (chamber cap 3, chamber AI-credit cap), and which AI credit figure is "capped to E1"?
- Should the migration add columns to subscriptions (grant_source, review_date), as the ticket proposes? If so, please confirm so the migration and its R14 staging classification can be drafted.
