PLAN:
The reviewer's corrections need QuickBooksPay::query() and QuickBooksPay::createBill's vendor-name cleaning (~723) to be exact. I was given only QuickBooksPay::call; query, q and createBill are not carried, so I cannot copy their exact signatures or the cleaning line. I will not guess on a money path.
Assumes: QuickBooksPay::query($pdo, $sql) is public and returns the decoded QueryResponse array (shape unknown to me).
Assumes: QuickBooksPay::q() is the quoting helper, its visibility and signature unknown.
Assumes: createBill cleans the name with mb_substr(str_replace([':', '"'], ['-', ''], $name), 0, 100) (~723); I cannot see how it is then trimmed or quoted.
Assumes: call($pdo, 'GET', 'account/' . $id) is correct as stated by the reviewer, and the Vendor field carrying the default expense account is unknown (sandbox only).
No CHANGES are given: to reuse query() and the cleaning exactly, the next draft needs those definitions carried.

FILES:

CHANGES:

QUESTIONS:
- Please carry QuickBooksPay::query, QuickBooksPay::q and the vendor-name cleaning inside QuickBooksPay::createBill (~700–730) as references, and add app/lib/QuickBooksPay.php to the scope. Without them the draft would guess signatures and return shapes on a money path. This blocks a correct change.
