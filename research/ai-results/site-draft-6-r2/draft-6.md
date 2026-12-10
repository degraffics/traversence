PLAN:
- Add a "Ledger" section to the config module in manifests.php, right after 'costs', drawing tv_admin_mod_paid_ledger.
- Load the new console file from tv_ops_ctx (one require_once after the declare line, as the brief says).
- New lib/PaidLedger.php: PaidLedger::rows(PDO) builds one row per paid service from Operations::register() and Operations::costs()['services'].
- New admin/paid-ledger-console.php: tv_admin_mod_paid_ledger(PDO) draws the rows as a table, cards at 390 px, with a way forward when empty.
- Assumes: Operations::register($pdo) returns name => each row with keys 'name', 'price', 'caps' [['label','value','unit','how',...]], 'cost', 'use' [['what','used','cap','unit','money']], as the register code in operations-console.php reads them. 'cost' may be a number or an array; the code handles both defensively.
- Assumes: Operations::costs($pdo)['services'] is key => usd (used in tv_admin_mod_costs).
- Assumes: OutsideServices::COMPANIES[$k] is [name, ..., ..., billingUrl, ...], so index 3 is the billing link; the code checks it is a string beginning with http.
- Assumes: provider word comes from $r['provider'] (shown in the register as the provider line); 'Our count only' when there is no bill link.
- Assumes: Operations and OutsideServices are loaded by tv_ops_ctx (it requires Operations.php; OutsideServices is already in use there); the new lib requires both itself to be safe.
- Read-only, no writes (R29), PHP 8.0 syntax only (R37). Tests are added by the applying session.

FILES:
app/admin/manifests.php @ c6e456045494ee6d
app/admin/operations-console.php @ d078773e6e9d40f3
app/lib/PaidLedger.php @ new
app/admin/paid-ledger-console.php @ new

CHANGES:
=== app/admin/manifests.php ===
<<<<<<< OLD
        'costs' => $W('Costs', 'chart', [['html', 'tv_admin_mod_costs']]),   // this month by service and workflow, against revenue and the community budget (decisions/0163 §2)
=======
        'costs' => $W('Costs', 'chart', [['html', 'tv_admin_mod_costs']]),   // this month by service and workflow, against revenue and the community budget (decisions/0163 §2)
        'paidledger' => $W('Ledger', 'chart', [['html', 'tv_admin_mod_paid_ledger']]),   // one row per paid account: its cap, spend, bills and source (Work-queue #6; app/admin/paid-ledger-console.php)
>>>>>>> NEW

=== app/admin/operations-console.php ===
<<<<<<< OLD
declare(strict_types=1);

/** Who's acting and the posted form, shared by the three sections. [can, why, uid, who, csrf, tz, flash]. */
=======
declare(strict_types=1);

require_once __DIR__ . '/paid-ledger-console.php';   // the Modules → Ledger tab's draw function (Work-queue #6)

/** Who's acting and the posted form, shared by the three sections. [can, why, uid, who, csrf, tz, flash]. */
>>>>>>> NEW

=== app/lib/PaidLedger.php ===
<<<<<<< OLD
=======
<?php
// app/lib/PaidLedger.php — the Ledger tab's rows (Work-queue #6): one row per paid account, its cap, spend, bills and source.
// Read only (R29): it reads the Service register and the month's costs, and writes nothing. PHP 8.0 (R37).
declare(strict_types=1);

final class PaidLedger
{
    /** @return array<int,array{key:string,name:string,cap:string,spend:float,bills:string,billsLabel:string,source:string}> */
    public static function rows(PDO $pdo): array
    {
        require_once __DIR__ . '/Operations.php';
        require_once __DIR__ . '/OutsideServices.php';
        $reg = []; $flat = [];
        try { $reg = (array) Operations::register($pdo); } catch (Throwable $x) { error_log('paid ledger register: ' . $x->getMessage()); }
        try { $c = Operations::costs($pdo); $flat = (array) ($c['services'] ?? []); } catch (Throwable $x) { error_log('paid ledger costs: ' . $x->getMessage()); }
        $keys = array_values(array_unique(array_merge(array_keys($reg), array_keys($flat))));
        $rows = [];
        foreach ($keys as $k) {
            $k = (string) $k;
            try {   // one service failing never hides the others
                $r = isset($reg[$k]) && is_array($reg[$k]) ? $reg[$k] : [];
                $plan = (float) ($flat[$k] ?? 0);
                $cost = (float) ($r['cost'] ?? 0);
                $caps = (array) ($r['caps'] ?? []);
                if (!($cost > 0 || $caps || $plan > 0)) continue;   // free services are left out
                $capWords = [];
                foreach ($caps as $c) {
                    $capWords[] = (string) ($c['label'] ?? '') . ': ' . Operations::num($c['value'] ?? 0) . ' ' . (string) ($c['unit'] ?? '');
                }
                if (!$capWords) {
                    foreach ((array) ($r['use'] ?? []) as $u) {
                        if ((float) ($u['cap'] ?? 0) > 0) $capWords[] = (string) ($u['what'] ?? '') . ': ' . (!empty($u['money']) ? '$' . number_format((float) $u['cap'], 2) : number_format((float) $u['cap']) . ' ' . (string) ($u['unit'] ?? ''));
                    }
                }
                $co = OutsideServices::COMPANIES[$k] ?? [];
                $bill = (isset($co[3]) && is_string($co[3]) && preg_match('#^https?://#', $co[3])) ? $co[3] : '';
                $provider = trim((string) ($r['provider'] ?? ''));
                $rows[] = [
                    'key' => $k,
                    'name' => (string) ($r['name'] ?? ($co[0] ?? $k)),
                    'cap' => $capWords ? implode('; ', $capWords) : 'No cap set',
                    'spend' => max($cost, $plan),
                    'bills' => $bill,
                    'billsLabel' => 'Billing',
                    'source' => $bill !== '' ? ($provider !== '' ? $provider : 'Their bill') : 'Our count only',
                ];
            } catch (Throwable $x) {
                error_log('paid ledger ' . $k . ': ' . $x->getMessage());
            }
        }
        return $rows;
    }
}
>>>>>>> NEW

=== app/admin/paid-ledger-console.php ===
<<<<<<< OLD
=======
<?php
// app/admin/paid-ledger-console.php — Modules → Ledger (Work-queue #6): one row per paid account, its cap, spend, bills and source.
// Read only (R29): it draws PaidLedger::rows and nothing else.
declare(strict_types=1);

function tv_admin_mod_paid_ledger(PDO $pdo): string
{
    require_once __DIR__ . '/../lib/PaidLedger.php';
    $e = 'tv_w_e';
    try { $rows = PaidLedger::rows($pdo); }
    catch (Throwable $x) {
        error_log('paid ledger: ' . $x->getMessage());
        return '<p data-tv-status="bad" data-tv-label="Couldn\'t read the ledger:">' . $e($x->getMessage()) . ' The <a class="underline" href="/admin/config/register">Service register</a> still shows each service.</p>';
    }
    $h = '<style>.pl-t{width:100%;border-collapse:collapse}.pl-t th,.pl-t td{text-align:left;padding:.35rem .5rem;border-bottom:1px solid var(--tv-line-strong,#E3DBC6);vertical-align:top;overflow-wrap:anywhere}'
        . '@media (max-width:480px){.pl-t,.pl-t tbody,.pl-t tr,.pl-t td{display:block;width:auto}.pl-t thead{display:none}.pl-t tr{border:1px solid var(--tv-line-strong,#E3DBC6);border-radius:.5rem;padding:.4rem .5rem;margin:.4rem 0;background:var(--tv-card-a,#fff)}.pl-t td{border:0;padding:.1rem 0}.pl-t td::before{content:attr(data-l) ": ";font-weight:600}}</style>';
    $h .= '<p class="ak-note">One row per paid account: its cap, what it has cost this month, where its bill is, and where the figure comes from. Our count is from our own calls; the bill is the provider\'s.</p>';
    if (!$rows) {
        return $h . '<p class="ak-note">No paid account yet: nothing costs money, has a cap or sits on a flat plan. When one does it shows here; add or review services on the <a class="underline" href="/admin/config/register">Service register</a>.</p>';
    }
    $h .= '<div class="ak-card tv-bleed"><table class="ak-aa pl-t"><thead><tr><th>Account</th><th>Cap</th><th>Spend</th><th>Bills</th><th>Source</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td data-l="Account"><b>' . $e($r['name']) . '</b></td>'
            . '<td data-l="Cap">' . $e($r['cap']) . '</td>'
            . '<td data-l="Spend">$' . number_format((float) $r['spend'], 2) . '</td>'
            . '<td data-l="Bills">' . ($r['bills'] !== '' ? '<a class="underline" href="' . $e($r['bills']) . '" target="_blank" rel="noopener" data-out>' . $e($r['billsLabel']) . ' ↗</a>' : 'No bill link') . '</td>'
            . '<td data-l="Source">' . $e($r['source']) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
>>>>>>> NEW
