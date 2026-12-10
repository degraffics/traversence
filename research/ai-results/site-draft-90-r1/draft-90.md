PLAN:
This draft is a question-only reply. The last draft was sent back because FILES named no file with its fingerprint. A correct change is not possible from the files given. The Maps add-on and the QR plan both touch the schema and mirroring code, which are outside the supplied files. Blocking gaps are under QUESTIONS.
Assumes: Billing::PLANS rows are read positionally by consumers (index 1 owner type, 5 tier); a new 'qr_plan' key with owner 'user' is safe for them.
Assumes: subscriptions has no unique index on (owner_type, owner_id) for live rows. Billing::current() returns one row only, so a user holding both the QR plan and a personal plan needs the second row read apart; the schema is not shown.
Assumes: cart_plans has a unique key (user_id, owner_type, owner_id, item). Add-on stacking by "ON DUPLICATE KEY UPDATE qty" in CartPlans::add relies on it, and the unique key is not shown.
Assumes: member_plans(user_id, product) is unique. ShortCodes::startTrial relies on ON DUPLICATE KEY.
Assumes: Billing::syncTier and Billing::owner are the only places where tier or owner type is derived from PLANS[...][5].

FILES:
(none: no change given)

CHANGES:
(none)

QUESTIONS:
- Maps add-on is per location, so which table holds a location and how does a location link to a listing's subscription? Billing::addAddon takes sub_id, addon and qty only, and the subscription_addons schema and the location source are not among the files given, so I cannot price qty=locations or know where the one-time setup line is recorded to avoid charging it at renewal.
- Where is a QR plan row stored when a user already holds personal_plus or personal_pro? Billing::current() returns one live row per owner, and the Brief says the QR plan must be read apart from it. Whether the subscriptions table allows a second live row for the same owner_type and owner_id (no unique key, no code that assumes one) cannot be confirmed without the migration or schema file.
