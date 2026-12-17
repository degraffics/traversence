PLAN:
Assumes: nothing in the given files is enough to make a correct change for this ticket, so no CHANGES are given.
The ticket's real work is not code in the carried files:
- site-audit/payments-checklist.md (10 sandbox results, Status line) was not given. It is the ticket's main target and I cannot edit text I cannot see.
- The sandbox results come from running the checklist as test accounts, which only a session that runs the code can do.
- MARKET_PAY_ENV=live and Jason's real $4.95 purchase and refund are his ruling and his action, in .env, outside any draft.
- app/lib/QuickBooksPay.php is the QuickBooks path. The ticket names the Stripe platform and Square app (MARKET_PAY_ENV), which is MarketPay, not given here. Nothing in QuickBooksPay.php needs changing for this gate.
FILES:
CHANGES:
QUESTIONS:
- Please carry site-audit/payments-checklist.md (the whole file) and the class that reads MARKET_PAY_ENV (MarketPay), so the Status line and the 10 sandbox results can be drafted. Results of actually running the steps can only come from a person or a session running the code.
