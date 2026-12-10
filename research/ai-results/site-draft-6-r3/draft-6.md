PLAN:
- manifests.php: add the 'paidledger' section (label Ledger) after 'costs' in the config module.
- operations-console.php::tv_ops_ctx: one require_once of the new console file after the declare line, so the function exists wherever the console loads.
- New app/lib/PaidLedger.php: PaidLedger::rows(PDO) reads Operations::register() and Operations::costs()['services']. Each service is handled in its own try, so one that throws is skipped and the rest stay. Row = name, cap, spend, bills, source. A service is paid when its cost is above 0, it has caps, or it has a flat plan. Free services are omitted. Read-only (R29), PHP 8.0 (R37).
- New app/admin/paid-ledger-console.php: tv_admin_mod_paid_ledger(PDO) draws a table that turns into cards at 390px, using tv-bleed. Bill links carry data-out. When there are no paid services it shows an empty line with a way forward (R26).
- Assumes: Operations::register($pdo) returns an array keyed by service key. Each entry has 'name', 'price', 'caps' (items with label, value, unit, how), 'cost', 'use' (items with cap, money, unit) and 'provider'. Operations::costs($pdo)['services'] maps key to USD and includes flat plans. OutsideServices::COMPANIES[$k][3] is the billing URL.
- Assumes: tv_w_e is available in the console, as it is elsewhere in this admin. OutsideServices is loaded before the console runs.
- Assumes: 'Our count only' is the source for any service without a bill link; with a link, the source is the provider word.
- Assumes: Operations::seed is not needed, because rows are only read.
- Tests (tools/control-board-tests/paid-ledger-test.php) and faq.md are written by the apply session.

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
        'paidledger' => $W('Ledger', 'chart', [['html', 'tv_admin_mod_paid_ledger']]),   // one row per paid account: its cap, spend, bills and source (app/lib/PaidLedger.php)
>>>>>>> NEW

=== app/admin/operations-console.php ===
<<<<<<< OLD
declare(strict_types=1);

/** Who's acting and the posted form, shared by the three sections. [can, why, uid, who, csrf, tz, flash]. */
=======
declare(strict_types=1);
require_once __DIR__ . '/paid-ledger-console.php';

/** Who's acting and the posted form, shared by the three sections. [can, why, uid, who, csrf, tz, flash]. */
>>>>>>> NEW

=== app/lib/PaidLedger.php ===
<<<<<<< OLD
=======
<?php
// app/lib/PaidLedger.php: the Ledger tab's rows, one per paid account (Work-queue #6). Read only (R29).
declare(strict_types=1);

final class PaidLedger
{
    /** One row per paid service: [key, name, cap, spend, bills (url or ''), source]. */
    public static function rows(PDO $pdo): array
    {
        require_once __DIR__ . '/Operations.php';
        require_once __DIR__ . '/OutsideServices.php';
        $reg = []; $plans = [];
        try { $reg = Operations::register($pdo); } catch (Throwable $x) { error_log('paid ledger register: ' . $x->getMessage()); }
        try { $plans = (array) (Operations::costs($pdo)['services'] ?? []); } catch (Throwable $x) { error_log('paid ledger costs: ' . $x->getMessage()); }
        $keys = array_values(array_unique(array_merge(array_keys($reg), array_keys($plans))));
        $out = [];
        foreach ($keys as $k) {
            try {
                $k = (string) $k;
                $r = (array) ($reg[$k] ?? []);
                $cost = (float) ($r['cost'] ?? 0);
                $flat = (float) ($plans[$k] ?? 0);
                $caps = (array) ($r['caps'] ?? []);
                if (!($cost > 0 || $caps || $flat > 0)) continue;   // free: omitted
                $name = (string) ($r['name'] ?? (OutsideServices::COMPANIES[$k][0] ?? $k));
                $cap = '';
                if ($caps) {
                    $parts = [];
                    foreach ($caps as $c) $parts[] = (string) ($c['label'] ?? '') . ': ' . Operations::num($c['value'] ?? 0) . ' ' . (string) ($c['unit'] ?? '');
                    $cap = implode('; ', $parts);
                } else {
                    foreach ((array) ($r['use'] ?? []) as $u) {
                        if ((float) ($u['cap'] ?? 0) > 0) { $cap = !empty($u['money']) ? '$' . number_format((float) $u['cap'], 2) : number_format((float) $u['cap']) . ' ' . (string) ($u['unit'] ?? ''); break; }
                    }
                }
                if ($cap === '') $cap = 'No cap set';
                $spend = max($cost, $flat);
                $bills = (string) (OutsideServices::COMPANIES[$k][3] ?? '');
                $prov = trim((string) ($r['provider'] ?? ''));
                $source = ($bills !== '' && $prov !== '') ? $prov : 'Our count only';
                $out[] = ['key' => $k, 'name' => $name, 'cap' => $cap, 'spend' => $spend, 'bills' => $bills, 'source' => $source];
            } catch (Throwable $x) { error_log('paid ledger ' . $k . ': ' . $x->getMessage()); }
        }
        return $out;
    }
}
>>>>>>> NEW

=== app/admin/paid-ledger-console.php ===
<<<<<<< OLD
=======
<?php
// app/admin/paid-ledger-console.php: Modules → Ledger: one row per paid account, its cap, spend, bills and source (Work-queue #6).
declare(strict_types=1);

function tv_admin_mod_paid_ledger(PDO $pdo): string
{
    require_once __DIR__ . '/../lib/PaidLedger.php';
    $e = 'tv_w_e';
    $rows = PaidLedger::rows($pdo);
    if (!$rows) return '<p class="ak-note">No paid account yet: nothing here costs money or has a cap. When a service is paid for, it appears on its own; add or check one in the <a class="underline" href="/admin/config/register">Service register</a>.</p>';
    $h = '<p class="ak-note">One row per paid account: its cap, what it has cost this month by our count, where its bills are, and where the number comes from. Read only.</p>'
        . '<style>.pl-t{width:100%;border-collapse:collapse}.pl-t th,.pl-t td{text-align:left;padding:.35rem .5rem;border-bottom:1px solid var(--tv-line-strong,#E3DBC6);vertical-align:top;overflow-wrap:anywhere}'
        . '@media (max-width:767px){.pl-t thead{display:none}.pl-t,.pl-t tbody,.pl-t tr,.pl-t td{display:block;width:auto}.pl-t tr{border:1px solid var(--tv-line-strong,#E3DBC6);border-radius:.5rem;padding:.4rem .5rem;margin:.4rem 0}.pl-t td{border:0;padding:.15rem 0}.pl-t td[data-l]::before{content:attr(data-l) ": ";font-weight:600}}</style>'
        . '<div class="ak-card tv-bleed"><table class="pl-t"><thead><tr><th>Account</th><th>Cap</th><th>Spend</th><th>Bills</th><th>Source</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr id="pl-' . $e($r['key']) . '"><td data-l="Account"><b>' . $e($r['name']) . '</b></td><td data-l="Cap">' . $e($r['cap']) . '</td><td data-l="Spend">$' . number_format((float) $r['spend'], 2) . '</td><td data-l="Bills">'
            . ($r['bills'] !== '' ? '<a class="underline" href="' . $e($r['bills']) . '" target="_blank" rel="noopener" data-out>Billing</a>' : 'None on record')
            . '</td><td data-l="Source">' . $e($r['source']) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
>>>>>>> NEW
