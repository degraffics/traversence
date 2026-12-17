PLAN:
Cannot draft correctly: the review asks for the real QuickBooksPay::query() and createBill() text, but the QuickBooksPay.php reference I was given carries only testHere() and call(). The other parts are not carried: query(), env(), withEnv(), createBill(), and the quoting helper q(). The review says query() is at about line 507 and createBill's name cleaning is at about line 723. Both are inside the "not carried" ranges, so I cannot copy them. Guessing them would repeat the rejected draft on a money path.
Assumes: QuickBooksPay::query($pdo, $sql) returns the decoded QueryResponse array and is public. The review states this, but I have not seen the code.
Assumes: QuickBooksPay::q() quotes a value for a query. It could be private, which would make it unusable from VendorDefaultAccount.
Assumes: createBill cleans the vendor name with str_replace([':', '"'], ['-', ''], …), then mb_substr(…, 0, 100). This is the review's account of ~723; I have not seen it.
Correct approach once those are carried: add a public QuickBooksPay::vendorDefaultAccount($pdo, $name) beside createBill, so it reuses private quoting and cleaning exactly. VendorDefaultAccount::vendorAccount would call it. The account read uses call($pdo, 'GET', 'account/' . $id) with no query string.
Money territory: the CFO's Tier 4 review comes before the apply (decisions/0180 §4).
Scope to add: app/lib/QuickBooksPay.php, carried as excerpts of query(), q(), env(), withEnv(), and createBill() around line 723.

FILES:

CHANGES:

QUESTIONS:
- Please carry app/lib/QuickBooksPay.php as excerpts of QuickBooksPay::query, QuickBooksPay::q, QuickBooksPay::env, QuickBooksPay::withEnv and QuickBooksPay::createBill, and add it to the ticket's scope, so the new lookup uses the real signatures and the exact vendor-name cleaning.
