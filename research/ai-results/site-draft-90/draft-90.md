PLAN:
Cannot be written safely yet; asking what blocks it.

Assumes: Billing::PLANS for a 'user' plan with key 'qr' is read by plans.php (plans_includes expects 5 fields plus a tier), ShortCodes::memberPlan (reads the member_plans table, not subscriptions), and the Maps add-on needs a one-time setup charge plus a per-location monthly line that Billing::addAddon/charge do not support today (they only price monthly add-ons, prorated to the rest of the period).

The Maps add-on and the QR plan raise design choices that decisions I was not given should settle. Putting a guess into Billing's pricing and charging code would move money wrongly.

FILES:

CHANGES:

QUESTIONS:
- Maps add-on setup fee ($125 once): should it be charged as a separate one-time line on top of the first prorated period (so addAddon and start gain a "setup" line that is never repeated at renewal), and is the per-location $50/mo prorated to the rest of the current period like other add-ons, or charged full on the first day?
- QR plan active status: ShortCodes::memberPlan reads the member_plans table, while Billing subscriptions live in the subscriptions table. Should a paid QR subscription (subscriptions.plan = 'qr', status active) be mirrored into member_plans on start and renew, or should memberPlan read subscriptions directly? Also, may a user hold the QR plan alongside personal_plus/personal_pro, given Billing::current returns only one live subscription per owner?
