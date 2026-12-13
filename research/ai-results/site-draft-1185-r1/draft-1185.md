PLAN:
- Add `VendorDefaultAccount::fieldsSeen(PDO, string)`: a read-only Vendor query that returns only the top-level key names of the first Vendor record, so the sandbox confirmation is a real read with no vendor data and no money moved.
- The function runs only under the sandbox environment. In mock it returns a fixed list of key names, and in any other environment it returns []. Failures return [] so a failed read is never taken as "no fields".
- Left alone: the FIELDS constant and `vendorAccount`. Narrowing FIELDS needs the confirmed field name from the sandbox read, which only running fieldsSeen can give, so I cannot cut it now. Once the read shows the answer, a follow-up cuts FIELDS to the confirmed field, or makes `vendorAccount` return null always and says so in the docblock.
- Assumes: QuickBooksPay::env() returns the string 'sandbox' under the sandbox environment, 'mock' under the mock one, and another value for live.
- Assumes: QuickBooksPay::call($pdo, 'GET', 'query?query=…') returns the decoded response array, as `vendorAccount` already uses it.
- Assumes: the caller wraps fieldsSeen in QuickBooksPay::withEnv('sandbox', …), as the ticket says. fieldsSeen also checks env() itself, so it never reads live.
- Recording the answer in handoffs/order-management-m1b.md and the delivery record is the apply/PM session's job.

FILES:
app/lib/VendorDefaultAccount.php @ ea4b4fffdc082294

CHANGES:
=== app/lib/VendorDefaultAccount.php ===
<<<<<<< OLD
    /** [id, label] of the vendor's own default expense account, or null (no field, inactive, not found, any error). */
=======
    /**
     * The top-level key names of the sandbox's Vendor record for $name (names only, no vendor data), so a real read
     * confirms which default-expense field, if any, a Vendor carries. Run under QuickBooksPay::withEnv('sandbox', …).
     * Sandbox only (mock returns a fixed sample; live or any error returns []). Read-only: no money moves (R29).
     */
    public static function fieldsSeen(PDO $pdo, string $name): array
    {
        try {
            require_once __DIR__ . '/QuickBooksPay.php';
            $env = QuickBooksPay::env();
            if ($env === 'mock') return ['Id', 'DisplayName', 'Active'];
            if ($env !== 'sandbox') return [];
            $clean = trim(str_replace(["'", '\\'], ['\\\'', ''], mb_substr(trim($name), 0, 100)));
            $sql = $clean === '' ? 'select * from Vendor maxresults 1' : "select * from Vendor where DisplayName = '" . $clean . "'";
            $r = QuickBooksPay::call($pdo, 'GET', 'query?query=' . rawurlencode($sql));
            $v = $r['QueryResponse']['Vendor'][0] ?? null;
            if (!is_array($v)) return [];
            $keys = array_map('strval', array_keys($v));
            sort($keys);
            return $keys;
        } catch (Throwable) {
            return [];
        }
    }

    /** [id, label] of the vendor's own default expense account, or null (no field, inactive, not found, any error). */
>>>>>>> NEW
