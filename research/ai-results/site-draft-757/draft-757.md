PLAN:
The ticket is a launch gate: a checklist passed in the sandbox, then Jason's ruling flips MARKET_PAY_ENV=live and he makes one real $4.95 purchase and refund. Of the three scope items, I can only usefully change app/lib/QuickBooksPay.php, and what I was given shows nothing in it that needs changing for this gate.
- site-audit/payments-checklist.md was not given, so I cannot edit it.
- .env (MARKET_PAY_ENV) is Jason's by the ticket, and it is not code.
- QuickBooksPay.php does not read MARKET_PAY_ENV. It is QuickBooks' own switch (QB_ENV and the E-Commerce → Payments mode), and the ticket names the Stripe platform and Square app, which are MarketPay's, not this class's.
- Adding a MARKET_PAY_ENV read here would invent behavior that decisions 0135 and 0181 may already set elsewhere (R3), so I make no change.
Assumes: MarketPay (the class named in the QuickBooksPay::testHere comment) owns the MARKET_PAY_ENV switch and the Stripe and Square calls. I was not given it.
FILES:
CHANGES:
QUESTIONS:
- The draft needs site-audit/payments-checklist.md added to the files given, because the checklist is the main deliverable and it was not carried. It also needs the class that reads MARKET_PAY_ENV (MarketPay) if any code change is wanted there.
