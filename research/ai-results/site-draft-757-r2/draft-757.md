PLAN:
I can't draft a correct change from what I was given, so I give no CHANGES and ask under QUESTIONS.
- The ticket's real work is not in the files I may change. Its steps are: run the 10-step checklist in the sandbox, then Jason switches `MARKET_PAY_ENV` to live for the Stripe platform and the Square app. Neither of these needs an edit to `app/lib/QuickBooksPay.php`.
- `QuickBooksPay.php` handles only QuickBooks. It has no `MARKET_PAY_ENV`, no Stripe and no Square. That switch is read by the marketplace payment code (presumably `MarketPay`, which `QuickBooksPay::testHere` mentions), and I was not given it.
- `site-audit/payments-checklist.md` was not given either. The step results can only come from someone running the sandbox as test accounts, and the live switch and Jason's real $4.95 purchase and refund are his ruling (decisions/0181 gate 5, 0180 4.1). Neither is a code change. No test account has been run, so any pass/fail I wrote would be invented.
- Nothing in `QuickBooksPay.php` needs fixing for this ticket. The sandbox-only guards (`testHere`, `guardReal`, `guardStaging`) already hold a test account off live money.
- FILES lists nothing because no file is changed; "FILES names no file with its fingerprint" is expected here.
Assumes: MarketPay::env reads MARKET_PAY_ENV and chooses Stripe or Square live or sandbox; I have not seen it.

FILES:

CHANGES:

QUESTIONS:
- Which files do I change? Please send `site-audit/payments-checklist.md` (its fingerprint and text) and the class that reads `MARKET_PAY_ENV` (MarketPay or similar). `QuickBooksPay.php` alone can't carry this ticket.
- Has the sandbox run of the 10 steps been done? If so, what was each step's pass/fail result? Only a person running it as test accounts can supply these.
