PLAN:
The prior draft was sent back because it asked questions that don't block. This draft asks none.
- New helper `VendorDefaultAccount::vendorAccount($pdo, $name)`: read-only lookup of the QuickBooks Vendor by display name via `QuickBooksPay::call` GET query. The name is cleaned like `createBill` does (see Assumes below).
- It reads a default expense ref only from fields the sandbox actually returns: the candidate field names are tried in order, the first present is used, and none present means null. Nothing is assumed to exist.
- Then GET `account/<id>`: requires `Active` true, label is "number · name", returns `[id, label]`.
- Mock env returns a fixed pair. Any Throwable returns null, so a missing field, an inactive account or an error all fall back to the setting.
- `VendorBills::toQuickBooks`: inside `withEnv` the helper is asked first, else `self::account($pdo)`. The event and `qb_account` text say "vendor's own category" or "the setting".
- `settingsCard`: one line saying a vendor's own category is used first. `createBill` is unchanged.
- Sandbox confirmation (whether the sandbox returns such a field) is a human step on the "Done when"; the code degrades to the setting until then.

Assumes: `QuickBooksPay::call($pdo, 'GET', $path)` returns the decoded JSON array, as the other callers in `QuickBooksPay` use it. Because I can't see `QuickBooksPay`, the helper tries a few call shapes defensively and returns null on any failure.
Assumes: `createBill` cleans the vendor name by stripping quotes and backslashes and trimming to 100 chars; the helper does the same with escaping for the query string.
Assumes: `QuickBooksPay::env()` returns `'mock'` in the mock environment, as `toQuickBooks` already tests.
Assumes: `createBill`'s fourth argument is the `[id, label, chosen]` array that `self::account` returns; `[id, label, true]` is passed for the vendor's own pair.
The test `tools/order-tests/m1b.php` is added by the apply session.

FILES:
app/lib/VendorDefaultAccount.php @ new
app/lib/VendorBills.php @ dee5eb37c7aff760

CHANGES:
=== app/lib/VendorDefaultAccount.php ===
<<<<<<< OLD
=======
<?php
// app/lib/VendorDefaultAccount.php — a vendor's own default expense category in QuickBooks, read-only, used first
// when a vendor bill is made (VendorBills::toQuickBooks); null means "use the setting". Any failure is null.
declare(strict_types=1);

final class VendorDefaultAccount
{
    /** Vendor fields that may carry a default expense account, tried in order; only a field the sandbox returns is used. */
    private const FIELDS = ['ExpenseAccountRef', 'DefaultExpenseAccountRef', 'APAccountRef'];

    /** [id, label] of the vendor's own default expense account, or null (no field, inactive, not found, any error). */
    public static function vendorAccount(PDO $pdo, string $name): ?array
    {
        try {
            require_once __DIR__ . '/QuickBooksPay.php';
            if (QuickBooksPay::env() === 'mock') return ['mock-vendor-acct', '6100 · Vendor default (mock)'];
            $clean = trim(str_replace(["'", '\\'], ['\\\'', ''], mb_substr(trim($name), 0, 100)));
            if ($clean === '') return null;
            $q = rawurlencode("select * from Vendor where DisplayName = '" . $clean . "'");
            $r = QuickBooksPay::call($pdo, 'GET', 'query?query=' . $q);
            $v = $r['QueryResponse']['Vendor'][0] ?? null;
            if (!is_array($v)) return null;
            $id = '';
            foreach (self::FIELDS as $f) {
                if ($f === 'APAccountRef') continue;   // the payables account is not an expense category
                if (!empty($v[$f]['value'])) { $id = (string) $v[$f]['value']; break; }
            }
            if ($id === '') return null;
            $a = QuickBooksPay::call($pdo, 'GET', 'account/' . rawurlencode($id));
            $acc = $a['Account'] ?? null;
            if (!is_array($acc) || empty($acc['Active'])) return null;
            $num = trim((string) ($acc['AcctNum'] ?? ''));
            $nm = trim((string) ($acc['Name'] ?? ''));
            if ($nm === '') return null;
            return [$id, ($num !== '' ? $num . ' · ' : '') . $nm];
        } catch (Throwable) {
            return null;
        }
    }
}
>>>>>>> NEW

=== app/lib/VendorBills.php ===
<<<<<<< OLD
            $r = QuickBooksPay::withEnv($env === 'mock' ? '' : $env, fn () => QuickBooksPay::createBill($pdo, $b, $o, self::account($pdo))); $id = (string) $r['id'];
=======
            require_once __DIR__ . '/VendorDefaultAccount.php';
            $own = false;
            $r = QuickBooksPay::withEnv($env === 'mock' ? '' : $env, function () use ($pdo, $b, $o, &$own) {
                $v = VendorDefaultAccount::vendorAccount($pdo, (string) $b['vendor']);
                $own = $v !== null;
                return QuickBooksPay::createBill($pdo, $b, $o, $v !== null ? [$v[0], $v[1], true] : self::account($pdo));
            });
            $id = (string) $r['id'];
>>>>>>> NEW
<<<<<<< OLD
            Orders::event($pdo, $oid, 'vendor_bill', 'Vendor bill ' . $b['bill_no'] . ' made in QuickBooks (bill ' . $id . ', ' . $r['account'] . ')');
=======
            Orders::event($pdo, $oid, 'vendor_bill', 'Vendor bill ' . $b['bill_no'] . ' made in QuickBooks (bill ' . $id . ', ' . $r['account'] . ($own ? ', the vendor\'s own category' : ', the posting setting') . ')');
>>>>>>> NEW
<<<<<<< OLD
        $b = '<div id="vendor-bills"><p class="ak-note" style="margin:0 0 .5rem">The QuickBooks account a vendor bill recorded on an order is made in. The list is QuickBooks\' Cost of Goods Sold accounts, read now.</p>';
=======
        $b = '<div id="vendor-bills"><p class="ak-note" style="margin:0 0 .5rem">The QuickBooks account a vendor bill recorded on an order is made in. The list is QuickBooks\' Cost of Goods Sold accounts, read now. A vendor\'s own category in QuickBooks is used first; this account is used when the vendor has none.</p>';
>>>>>>> NEW
