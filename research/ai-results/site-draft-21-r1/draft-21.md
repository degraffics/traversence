PLAN:
- I cannot see QuickBooksPay.php (88 KB, out of scope), so the exact signature of the public `QuickBooksPay::call` and its return shape are unknown. I wrote the helper against an assumed `call($pdo, 'GET', $path, $query)` that returns the decoded JSON array. This must be checked before applying.
- Whether QuickBooks's Vendor entity returns a default expense account is unconfirmed. QuickBooks's Vendor has no such field in the documented API, so the helper reads a few possible field names, an assumption to verify in the sandbox first. When none is present it returns null and bills use the setting as today.
- New app/lib/VendorDefaultAccount.php: `vendorAccount(pdo, vendorName)` returns `[id, label]` or null. It is read-only and any error gives null. In mock env it returns a fixed pair. It reads the Vendor by DisplayName, takes the default account id if present, checks the Account is active via GET account/<id>, and returns `[id, "acctNum · name"]`.
- VendorBills::toQuickBooks(): inside the withEnv closure, ask the helper first, else use `self::account($pdo)`. The account is passed to createBill unchanged (same `[id, label, chosen]` shape: the helper's pair gets `true` appended). The event and the qb_account text say "vendor's own" or "setting".
- No file-level edit is needed for the Vendor line's 'Posts to' note: it is not in the files given (VendorBills.php has only the settings card, not the order's Vendor line), so it goes under QUESTIONS. faq.md was not provided, so its R16 entry also goes under QUESTIONS.
- Quoting: the vendor name is escaped for the QuickBooks query string (single quotes doubled).
- Test file tools/order-tests/m1b.php is added by the apply session, not by me.

FILES:
app/lib/VendorDefaultAccount.php @ new
app/lib/VendorBills.php @ dee5eb37c7aff760

CHANGES:
=== app/lib/VendorDefaultAccount.php ===
<<<<<<< OLD
=======
<?php
// app/lib/VendorDefaultAccount.php — a vendor's own default category from QuickBooks, used before the setting
// (ticket #21). Read-only: any problem returns null, and the caller then uses the "Vendor bills post to" setting.
// QuickBooks's Vendor may carry no default expense account at all: until the sandbox shows one, this returns null.
declare(strict_types=1);

require_once __DIR__ . '/QuickBooksPay.php';

final class VendorDefaultAccount
{
    /** Possible names of the vendor's default expense account on a QuickBooks Vendor (unconfirmed: sandbox check first). */
    private const FIELDS = ['ExpenseAccountRef', 'DefaultExpenseAccountRef', 'APAccountRef'];

    /** [id, label] of the vendor's own category, or null (none, inactive, mock-less failure, any error). */
    public static function vendorAccount(PDO $pdo, string $vendorName): ?array
    {
        $vendorName = trim($vendorName);
        if ($vendorName === '') return null;
        try {
            if (QuickBooksPay::env() === 'mock') return ['mock-vendor-acct', '5100 · Vendor default (mock)'];
            $q = "select * from Vendor where DisplayName = '" . str_replace("'", "\\'", $vendorName) . "'";
            $r = QuickBooksPay::call($pdo, 'GET', 'query', ['query' => $q]);
            $v = $r['QueryResponse']['Vendor'][0] ?? null;
            if (!is_array($v)) return null;
            $id = '';
            foreach (self::FIELDS as $f) {
                if (!empty($v[$f]['value'])) { $id = (string) $v[$f]['value']; break; }
            }
            if ($id === '') return null;
            $a = QuickBooksPay::call($pdo, 'GET', 'account/' . rawurlencode($id), []);
            $acc = $a['Account'] ?? null;
            if (!is_array($acc) || empty($acc['Active'])) return null;
            $label = trim(((string) ($acc['AcctNum'] ?? '') !== '' ? $acc['AcctNum'] . ' · ' : '') . (string) ($acc['Name'] ?? ''));
            return [$id, $label !== '' ? $label : $id];
        } catch (Throwable $x) {
            error_log('vendor default account: ' . $x->getMessage());
            return null;
        }
    }
}
>>>>>>> NEW

=== app/lib/VendorBills.php ===
<<<<<<< OLD
require_once __DIR__ . '/WorkOrders.php';

final class VendorBills
=======
require_once __DIR__ . '/WorkOrders.php';
require_once __DIR__ . '/VendorDefaultAccount.php';

final class VendorBills
>>>>>>> NEW
<<<<<<< OLD
            $r = QuickBooksPay::withEnv($env === 'mock' ? '' : $env, fn () => QuickBooksPay::createBill($pdo, $b, $o, self::account($pdo))); $id = (string) $r['id'];
            $pdo->prepare("UPDATE order_vendor_bills SET qb_bill_id = ?, qb_env = ?, qb_account = ?, qb_error = '', updated_at = NOW() WHERE id = ?")->execute([$id, QuickBooksPay::env(), mb_substr((string) $r['account'], 0, 120), $bid]);
            Orders::event($pdo, $oid, 'vendor_bill', 'Vendor bill ' . $b['bill_no'] . ' made in QuickBooks (bill ' . $id . ', ' . $r['account'] . ')');
            return 'It\'s in QuickBooks as a bill against ' . $b['vendor'] . ', in ' . $r['account'] . '.';
=======
            $own = false;
            $r = QuickBooksPay::withEnv($env === 'mock' ? '' : $env, function () use ($pdo, $b, $o, &$own) {
                $v = VendorDefaultAccount::vendorAccount($pdo, (string) $b['vendor']);
                $own = $v !== null;
                return QuickBooksPay::createBill($pdo, $b, $o, $v !== null ? [$v[0], $v[1], true] : self::account($pdo));
            }); $id = (string) $r['id'];
            $src = $own ? 'vendor\'s own' : 'setting';
            $pdo->prepare("UPDATE order_vendor_bills SET qb_bill_id = ?, qb_env = ?, qb_account = ?, qb_error = '', updated_at = NOW() WHERE id = ?")->execute([$id, QuickBooksPay::env(), mb_substr((string) $r['account'] . ' (' . $src . ')', 0, 120), $bid]);
            Orders::event($pdo, $oid, 'vendor_bill', 'Vendor bill ' . $b['bill_no'] . ' made in QuickBooks (bill ' . $id . ', ' . $r['account'] . ', ' . $src . ')');
            return 'It\'s in QuickBooks as a bill against ' . $b['vendor'] . ', in ' . $r['account'] . ' (' . $src . ').';
>>>>>>> NEW

QUESTIONS:
- Signature and return shape of the public `QuickBooksPay::call` (not visible, 88 KB): I assumed `call($pdo, 'GET', $path, $query)` returning decoded JSON. What is the real signature?
- The Vendor line's 'Posts to' note is not in VendorBills.php or any file given; which file renders it? Add it to scope.
- faq.md was not provided; send it for the R16 entry ("bills use the vendor's own category first, else Vendor bills post to").
- Does the sandbox Vendor return any default expense account field? I guessed ExpenseAccountRef/DefaultExpenseAccountRef/APAccountRef; confirm the real name, or accept that the helper always returns null.
- Does createBill read only `[0]` and `[1]` of the account array, so the added third element is harmless?
- The 'Done when' (confirmed in the sandbox) can only be met by running it against the QuickBooks sandbox; I cannot verify that.
