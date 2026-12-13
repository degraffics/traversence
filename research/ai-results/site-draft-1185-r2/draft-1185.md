PLAN:
- Keep vendorAccount's read. The sandbox answer is not knowable from the code, so FIELDS cannot be cut to one confirmed field in this draft; this draft adds the read that produces the answer, and cutting FIELDS follows it as a one-line change once the key list is recorded.
- Add VendorDefaultAccount::fieldsSeen(PDO $pdo, string $name): string[]. It lists the top-level key names of the first Vendor row returned for $name, with no values and no vendor data.
- fieldsSeen runs only under QuickBooksPay::withEnv('sandbox', ...). It makes one GET query and creates nothing, so no money moves (R29).
- It returns [] on mock, on an empty name, on no vendor found, and on any error; the live environment is never read.
- The name is escaped the same way as in vendorAccount, via a private helper that both functions now share.
- Assumes: QuickBooksPay::env() returns 'mock' | 'sandbox' | 'production'. Under mock, fieldsSeen returns [] without calling QuickBooks.
- Assumes: QuickBooksPay::call(PDO, 'GET', 'query?query=…') returns the decoded JSON array, with the rows at QueryResponse.Vendor, as vendorAccount already relies on.
- Assumes: QuickBooksPay::withEnv(string $env, callable $f) forces the environment for the call and restores it afterwards, and returns $f()'s result.
- The docblock on FIELDS now says it is a guess until the sandbox read (fieldsSeen) confirms the field, and what to do afterwards.
- Follow-up outside this draft (repo docs, written by the apply session): recording the key list in handoffs/order-management-m1b.md and the delivery record.

FILES:
app/lib/VendorDefaultAccount.php @ ea4b4fffdc082294

CHANGES:
=== app/lib/VendorDefaultAccount.php ===
<<<<<<< OLD
    /** Vendor fields that may carry a default expense account, tried in order; only a field the sandbox returns is used. */
=======
    /**
     * Vendor fields that may carry a default expense account, tried in order; only a field the sandbox returns is used.
     * These are guesses (the QBO Vendor has no documented default-expense field): run fieldsSeen() on the sandbox,
     * then cut this list to the confirmed field, or, if none exists, make vendorAccount() return null always and say so here.
     */
>>>>>>> NEW
<<<<<<< OLD
    /** [id, label] of the vendor's own default expense account, or null (no field, inactive, not found, any error). */
=======
    /**
     * The top-level key names (no values, no vendor data) of the sandbox's Vendor read for $name, so the confirmation
     * of which default-category field exists is a real read. Runs only under QuickBooksPay::withEnv('sandbox');
     * one GET query, nothing is created, no money moves (R29). [] when mock, no name, no vendor found, or any error.
     */
    public static function fieldsSeen(PDO $pdo, string $name): array
    {
        try {
            require_once __DIR__ . '/QuickBooksPay.php';
            $clean = trim(str_replace(["'", '\\'], ['\\\'', ''], mb_substr(trim($name), 0, 100)));
            if ($clean === '') return [];
            return QuickBooksPay::withEnv('sandbox', function () use ($pdo, $clean): array {
                if (QuickBooksPay::env() !== 'sandbox') return [];   // mock (or any other mode): never read
                $q = rawurlencode("select * from Vendor where DisplayName = '" . $clean . "'");
                $r = QuickBooksPay::call($pdo, 'GET', 'query?query=' . $q);
                $v = $r['QueryResponse']['Vendor'][0] ?? null;
                if (!is_array($v)) return [];
                $keys = array_map('strval', array_keys($v));
                sort($keys);
                return $keys;
            });
        } catch (Throwable) {
            return [];
        }
    }

    /** [id, label] of the vendor's own default expense account, or null (no field, inactive, not found, any error). */
>>>>>>> NEW
