PLAN:
- manifests.php: add `'paidledger'` after `'costs'`.
- operations-console.php::tv_ops_ctx: add `require_once __DIR__ . '/paid-ledger-console.php';` after the declare line.
- New `PaidLedger::rows(PDO)`: reads `Operations::register()` and `Operations::costs()['services']`, each service in its own try, so one failure keeps the rest. Read-only, PHP 8.0.
- Paid = register cost > 0, or caps present, or a flat-plan spend in `costs()['services']`. Free services are omitted.
- Cap = the caps' words ("label value unit"), else the `use` cap, else "No cap set".
- Spend = the larger of register cost and the `costs()` figure for that key.
- Bills = the url of the COMPANIES[k][3] pair labelled 'Billing', else 'None on record'. The pair list is never cast to string.
- Source = 'Their bill' if a Billing link exists, else 'Our count only'. The register's 'provider' is not used as the source.
- Console `tv_admin_mod_paid_ledger(PDO)` draws a table, with cards at 390px via `tv-bleed`. Bill links carry `data-out`. The empty line gives a way forward.
- Assumes: `OutsideServices::COMPANIES[k][3]` is a list of `[label, url]` pairs; `Operations::register` caps are `[label,value,unit,how]` entries keyed as in the register block (`label`, `value`, `unit`, `how`); `Operations::num` exists (used in operations-console).
- Assumes: `tv_w_e` is available.
- Assumes: the console is loaded where `tv_admin_mod_costs` lives (sections.php:13 loads operations-console.php, per the brief).
- A bill URL with `{console}` or `{region}` placeholders is shown as is, with the placeholders filled by nothing; I do not resolve them here.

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
        'paidledger' => $W('Ledger', 'chart', [['html', 'tv_admin_mod_paid_ledger']]),   // one row per paid account: cap, spend, bills, source (app/admin/paid-ledger-console.php)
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
// app/lib/PaidLedger.php: one row per paid account (cap, spend, bills, source). Read only; it writes nothing.
declare(strict_types=1);

require_once __DIR__ . '/Operations.php';
require_once __DIR__ . '/OutsideServices.php';

final class PaidLedger
{
    /** The Billing link of a service: the url of the pair labelled 'Billing', else ''. */
    private static function billing(string $k): string
    {
        foreach ((array) (OutsideServices::COMPANIES[$k][3] ?? []) as $pair) {
            if (is_array($pair) && ($pair[0] ?? '') === 'Billing' && is_string($pair[1] ?? null)) return (string) $pair[1];
        }
        return '';
    }

    /** @return array<int,array{key:string,name:string,cap:string,spend:float,bills:string,source:string}> */
    public static function rows(PDO $pdo): array
    {
        $reg = []; $svc = [];
        try { $reg = Operations::register($pdo); } catch (Throwable $x) { error_log('paid ledger register: ' . $x->getMessage()); }
        try { $svc = (array) (Operations::costs($pdo)['services'] ?? []); } catch (Throwable $x) { error_log('paid ledger costs: ' . $x->getMessage()); }
        $keys = array_values(array_unique(array_merge(array_keys($reg), array_keys($svc))));
        $out = [];
        foreach ($keys as $k) {
            $k = (string) $k;
            try {
                $r = $reg[$k] ?? [];
                $caps = (array) ($r['caps'] ?? []);
                $cost = max((float) ($r['cost'] ?? 0), (float) ($svc[$k] ?? 0));
                $flat = (float) ($svc[$k] ?? 0) > 0;
                if (!($cost > 0 || $caps || $flat)) continue;
                $cap = [];
                foreach ($caps as $c) $cap[] = (string) ($c['label'] ?? '') . ' ' . Operations::num($c['value'] ?? 0) . ' ' . (string) ($c['unit'] ?? '');
                if (!$cap) {
                    foreach ((array) ($r['use'] ?? []) as $u) if ((float) ($u['cap'] ?? 0) > 0) $cap[] = (string) ($u['what'] ?? '') . ': ' . (!empty($u['money']) ? '$' . number_format((float) $u['cap'], 2) : number_format((float) $u['cap']) . ' ' . (string) ($u['unit'] ?? ''));
                }
                $bill = self::billing($k);
                $out[] = ['key' => $k, 'name' => (string) ($r['name'] ?? OutsideServices::COMPANIES[$k][0] ?? $k),
                    'cap' => $cap ? trim(implode('; ', $cap)) : 'No cap set', 'spend' => $cost,
                    'bills' => $bill, 'source' => $bill !== '' ? 'Their bill' : 'Our count only'];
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
// app/admin/paid-ledger-console.php: Modules → Ledger: one row per paid account. Read only.
declare(strict_types=1);

function tv_admin_mod_paid_ledger(PDO $pdo): string
{
    require_once __DIR__ . '/../lib/PaidLedger.php';
    $e = 'tv_w_e';
    $h = '<p class="ak-note">Every paid account: its cap, this month\'s spend, where its bill is, and whether the figure is theirs or our own count. The spend is our count unless a bill is linked.</p>';
    try { $rows = PaidLedger::rows($pdo); }
    catch (Throwable $x) { error_log('paid ledger: ' . $x->getMessage()); return $h . '<p data-tv-status="bad" data-tv-label="Couldn\'t read the ledger:">Try again; the Costs section still shows each service\'s spend.</p>'; }
    if (!$rows) return $h . '<p class="ak-note">No paid account yet. Set a cap or a plan on a service in the <a class="underline" href="/admin/config/register">Service register</a>, and it appears here.</p>';
    $h .= '<style>#pl .pl-t{width:100%}@media (max-width:767px){#pl .pl-t,#pl .pl-t tbody,#pl .pl-t tr,#pl .pl-t td{display:block;width:auto}#pl .pl-t thead{display:none}#pl .pl-t tr{border:1px solid var(--tv-line-strong,#E3DBC6);border-radius:.4rem;padding:.4rem;margin:.3rem 0}#pl .pl-t td::before{content:attr(data-l) ": ";font-weight:600}}</style>'
        . '<div id="pl" class="tv-bleed"><table class="ak-aa pl-t"><thead><tr><th>Account</th><th>Cap</th><th>Spend</th><th>Bills</th><th>Source</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $bill = $r['bills'] !== '' ? '<a class="underline" href="' . $e($r['bills']) . '" target="_blank" rel="noopener" data-out>Billing</a>' : 'None on record';
        $h .= '<tr><td data-l="Account"><b>' . $e($r['name']) . '</b></td><td data-l="Cap">' . $e($r['cap']) . '</td><td data-l="Spend">$' . number_format((float) $r['spend'], 2)
            . '</td><td data-l="Bills">' . $bill . '</td><td data-l="Source">' . $e($r['source']) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
>>>>>>> NEW
