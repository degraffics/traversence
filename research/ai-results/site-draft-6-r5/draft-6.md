PLAN:
- manifests.php: add 'paidledger' after 'costs' in the config module, one html widget `tv_admin_mod_paid_ledger`.
- operations-console.php::tv_ops_ctx: require_once paid-ledger-console.php after the declare line (before the function).
- app/lib/PaidLedger.php (new): `PaidLedger::rows(PDO): array`. It walks `Operations::register()` and `Operations::costs()['services']`, each in its own try so one failure keeps the others. A service is paid if its register cost is above 0, or it has caps, or it has a flat plan (a key in costs()['services'] with a positive amount). The row carries:
  - name (`COMPANIES[k][0]`)
  - cap: the caps rendered as "label: value unit", else the `use` entries that have a cap, else "No cap set"
  - spend: the register cost, or the flat plan amount when larger
  - bills: the url of the `[label, url]` pair in `COMPANIES[k][3]` labelled 'Billing', else '' (the console shows 'None on record')
  - source: 'Their bill' when there is a Billing link, else 'Our count only'
  Read-only (R29), PHP 8.0 syntax (R37). It uses no PDO writes and no thresholds.
- paid-ledger-console.php (new): `tv_admin_mod_paid_ledger(PDO): string` draws the table, cards at 390 px with tv-bleed, `data-out` on bill links, and an empty line with a way forward (R26). Copy conventions follow tv_admin_mod_costs.
- Assumes: the register row shape `['name','cost','caps'=>[['label','value','unit',...]],'use'=>[['what','used','cap','money','unit']]]` as used in tv_ops_reg_block. `OutsideServices::COMPANIES[k][3]` is a list of `[label, url]` pairs (seen in the file). `Operations::num` is only used if given, and the output avoids it (it takes a float/int and returns a string, which is fine to use, but I use number_format directly). `tv_w_e` exists (used throughout the console).
- Assumes: sections.php already loads operations-console.php (stated in the brief), so the new file is loaded wherever the module renders.
- Tests (tools/control-board-tests/paid-ledger-test.php) and the faq entry are written by the applying session.

FILES:
app/admin/manifests.php @ c6e456045494ee6d
app/admin/operations-console.php @ d078773e6e9d40f3
app/lib/PaidLedger.php @ new
app/admin/paid-ledger-console.php @ new

CHANGES:
=== app/admin/manifests.php ===
<<<<<<< OLD
        'costs' => $W('Costs', 'chart', [['html', 'tv_admin_mod_costs']]),
=======
        'costs' => $W('Costs', 'chart', [['html', 'tv_admin_mod_costs']]),
        'paidledger' => $W('Ledger', 'chart', [['html', 'tv_admin_mod_paid_ledger']]),   // one row per paid account: cap, spend, bills, source (Work-queue #6)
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
// app/lib/PaidLedger.php — one row per paid account: its cap, spend, bills link and source (Work-queue #6). Read only (R29).
declare(strict_types=1);

require_once __DIR__ . '/Operations.php';
require_once __DIR__ . '/OutsideServices.php';

final class PaidLedger
{
    /** @return array<int,array{key:string,name:string,cap:string,spend:float,bills:string,source:string}> */
    public static function rows(PDO $pdo): array
    {
        $reg = []; $plans = [];
        try { $reg = Operations::register($pdo); } catch (Throwable $x) { error_log('PaidLedger register: ' . $x->getMessage()); }
        try { $plans = Operations::costs($pdo)['services']; } catch (Throwable $x) { error_log('PaidLedger costs: ' . $x->getMessage()); }
        $keys = array_unique(array_merge(array_keys($reg), array_keys($plans)));
        $out = [];
        foreach ($keys as $k) {
            try {
                $k = (string) $k;
                $r = $reg[$k] ?? null;
                $cost = $r ? (float) ($r['cost'] ?? 0) : 0.0;
                $flat = (float) ($plans[$k] ?? 0);
                $caps = $r ? (array) ($r['caps'] ?? []) : [];
                if ($cost <= 0 && $flat <= 0 && !$caps) continue;   // free: omitted
                $parts = [];
                foreach ($caps as $c) $parts[] = (string) ($c['label'] ?? '') . ': ' . number_format((float) ($c['value'] ?? 0), 2) . ' ' . (string) ($c['unit'] ?? '');
                if (!$parts && $r) {
                    foreach ((array) ($r['use'] ?? []) as $u) {
                        if (!empty($u['cap']) && (float) $u['cap'] > 0) {
                            $parts[] = (string) ($u['what'] ?? '') . ': ' . (!empty($u['money']) ? '$' . number_format((float) $u['cap'], 2) : number_format((float) $u['cap']) . ' ' . (string) ($u['unit'] ?? ''));
                        }
                    }
                }
                $bills = '';
                foreach ((array) (OutsideServices::COMPANIES[$k][3] ?? []) as $pair) {
                    if (is_array($pair) && ($pair[0] ?? '') === 'Billing' && isset($pair[1])) { $bills = (string) $pair[1]; break; }
                }
                $out[] = [
                    'key' => $k,
                    'name' => (string) ($r['name'] ?? OutsideServices::COMPANIES[$k][0] ?? $k),
                    'cap' => $parts ? implode('; ', $parts) : 'No cap set',
                    'spend' => max($cost, $flat),
                    'bills' => $bills,
                    'source' => $bills !== '' ? 'Their bill' : 'Our count only',
                ];
            } catch (Throwable $x) { error_log('PaidLedger row ' . (string) $k . ': ' . $x->getMessage()); }
        }
        return $out;
    }
}
>>>>>>> NEW

=== app/admin/paid-ledger-console.php ===
<<<<<<< OLD
=======
<?php
// app/admin/paid-ledger-console.php — Modules → Ledger: one row per paid account (Work-queue #6). Read only.
declare(strict_types=1);

function tv_admin_mod_paid_ledger(PDO $pdo): string
{
    require_once __DIR__ . '/../lib/PaidLedger.php';
    $e = 'tv_w_e';
    $rows = PaidLedger::rows($pdo);
    $h = '<p class="ak-note">Every paid account in one place: its cap, this month\'s spend by our count, where its bill is, and whether the number is theirs or ours.</p>';
    if (!$rows) return $h . '<p class="ak-note">No paid account yet. A service shows here once it has a cost, a cap or a monthly plan: set caps on the <a class="underline" href="/admin/config/register">Modules</a> cards.</p>';
    $h .= '<div class="ak-card tv-bleed" style="overflow-x:auto"><table class="ak-aa"><thead><tr><th>Account</th><th>Cap</th><th>Spend</th><th>Bills</th><th>Source</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td data-label="Account"><b>' . $e($r['name']) . '</b></td><td data-label="Cap">' . $e($r['cap']) . '</td><td data-label="Spend">$' . number_format($r['spend'], 2) . '</td><td data-label="Bills">'
            . ($r['bills'] !== '' ? '<a class="underline" href="' . $e($r['bills']) . '" target="_blank" rel="noopener" data-out>Billing</a>' : 'None on record')
            . '</td><td data-label="Source">' . $e($r['source']) . '</td></tr>';
    }
    return $h . '</tbody></table></div><style>@media (max-width:767px){.tv-bleed table,.tv-bleed tbody,.tv-bleed tr,.tv-bleed td{display:block;width:auto}.tv-bleed thead{display:none}.tv-bleed tr{border:1px solid var(--tv-line-strong,#E3DBC6);border-radius:.5rem;padding:.4rem .6rem;margin:.4rem 0}.tv-bleed td:before{content:attr(data-label)": ";font-weight:600}}</style>';
}
>>>>>>> NEW
