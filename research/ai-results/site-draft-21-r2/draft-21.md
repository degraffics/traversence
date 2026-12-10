PLAN:
- Add app/lib/VendorDefaultAccount.php with `vendorAccount(PDO, string): ?array`, returning [id, label] or null.
- The helper looks the vendor up with `QuickBooksPay::call(pdo,'GET','query',...)`. The name is cleaned as createBill does: strip `:` and `"`, cap at 100, escape quotes.
- The default expense account is read only from the Vendor fields the sandbox returns. The candidates are unconfirmed and QuickBooks's Vendor API may expose none, so no field means null. If an id is found, the helper calls `GET account/<id>` and requires Active. The label is 'number · name'.
- In the mock env it returns a fixed pair. Any Throwable returns null, so it is read-only and safe.
- `toQuickBooks`: inside the withEnv closure, ask the helper first, else fall back to `self::account($pdo)`. The event text says whether the vendor's own category or the setting was used.
- `settingsCard`: one added line saying a vendor's own category is used first.
- Not done, because the files were not provided:
  - faq.md R16 entry.
  - tools/order-tests/m1b.php test (mock: vendor pair first, null falls back to the setting, error falls back).
  - The 'Posts to' note in admin/client-order.php.
  - The sandbox confirmation, which needs a person.

FILES:
app/lib/VendorDefaultAccount.php @ new
app/lib/VendorBills.php @ dee5eb37c7aff760

CHANGES:
=== app/lib/VendorDefaultAccount.php ===
<<<<<<< OLD
=======
<?php
// app/lib/VendorDefaultAccount.php — a vendor's own default expense category from QuickBooks, read-only (ticket #21).
// Used first by VendorBills::toQuickBooks; none found (or any error) = null, and the caller uses the setting instead.
declare(strict_types=1);

require_once __DIR__ . '/QuickBooksPay.php';

final class VendorDefaultAccount
{
    /** Vendor fields that might hold a default expense account: unconfirmed, so only what the sandbox returns is used. */
    private const FIELDS = ['ExpenseAccountRef', 'DefaultExpenseAccountRef', 'APAccountRef'];

    /** [id, label] of the vendor's own category, or null when QuickBooks gives none (or can't be read). */
    public static function vendorAccount(PDO $pdo, string $name): ?array
    {
        try {
            if (QuickBooksPay::env() === 'mock') return ['mock-vendor-account', '6100 · Vendor Default Expense'];
            $n = str_replace(["'", '\\'], ["\\'", '\\\\'], mb_substr(str_replace([':', '"'], '', $name), 0, 100));
            if (trim($n) === '') return null;
            $r = QuickBooksPay::call($pdo, 'GET', 'query', null, ['query' => "select * from Vendor where DisplayName = '" . $n . "'"]);
            $v = $r['QueryResponse']['Vendor'][0] ?? null;
            if (!is_array($v)) return null;
            $id = '';
            foreach (self::FIELDS as $f) {
                if ($f === 'APAccountRef') continue;   // the payables account is not an expense category
                $x = $v[$f]['value'] ?? '';
                if ($x !== '' && $x !== null) { $id = (string) $x; break; }
            }
            if ($id === '') return null;
            $a = QuickBooksPay::call($pdo, 'GET', 'account/' . rawurlencode($id));
            $a = $a['Account'] ?? null;
            if (!is_array($a) || empty($a['Active'])) return null;
            $nm = trim((string) ($a['Name'] ?? ''));
            if ($nm === '') return null;
            $no = trim((string) ($a['AcctNum'] ?? ''));
            return [$id, ($no !== '' ? $no . ' · ' : '') . $nm];
        } catch (Throwable) {
            return null;
        }
    }
}
>>>>>>> NEW

=== app/lib/VendorBills.php ===
<<<<<<< OLD
        require_once __DIR__ . '/QuickBooksPay.php';
        $b = self::get($pdo, $oid, $bid); $o = Orders::get($pdo, $oid);
=======
        require_once __DIR__ . '/QuickBooksPay.php';
        require_once __DIR__ . '/VendorDefaultAccount.php';
        $b = self::get($pdo, $oid, $bid); $o = Orders::get($pdo, $oid);
        $own = false;
>>>>>>> NEW
<<<<<<< OLD
            $r = QuickBooksPay::withEnv($env === 'mock' ? '' : $env, fn () => QuickBooksPay::createBill($pdo, $b, $o, self::account($pdo))); $id = (string) $r['id'];
=======
            $r = QuickBooksPay::withEnv($env === 'mock' ? '' : $env, function () use ($pdo, $b, $o, &$own) {
                $acct = VendorDefaultAccount::vendorAccount($pdo, (string) $b['vendor']);
                $own = $acct !== null;
                return QuickBooksPay::createBill($pdo, $b, $o, $acct ?? self::account($pdo));
            }); $id = (string) $r['id'];
>>>>>>> NEW
<<<<<<< OLD
(bill ' . $id . ', ' . $r['account'] . ')');
=======
(bill ' . $id . ', ' . $r['account'] . ($own ? ', the vendor\'s own category' : ', the setting') . ')');
>>>>>>> NEW
<<<<<<< OLD
The list is QuickBooks\' Cost of Goods Sold accounts, read now.</p>';
=======
The list is QuickBooks\' Cost of Goods Sold accounts, read now. A vendor\'s own category in QuickBooks is used first; this is the one used when a vendor has none.</p>';
>>>>>>> NEW

QUESTIONS:
- QuickBooks's Vendor API may expose no default expense account at all. The field names in FIELDS (ExpenseAccountRef, DefaultExpenseAccountRef) are guesses, and a person must confirm in the sandbox which field is returned, if any. Until then the helper returns null and the setting is used.
- The event-text OLD block ends mid-line; it assumes the text `(bill ' . $id . ', ' . $r['account'] . ')'` occurs exactly once, which holds in the file shown.
- I could not see faq.md or tools/order-tests/, so the R16 entry and the m1b.php test are left for a session that has those files.
