<?php
// app/admin/bookkeeper-console.php — Back-Office → Money (/admin/backoffice/money): the standalone Bookkeeper (Work-queue
// #184; app/lib/Bookkeeper.php). It replaces the Money reports bridge in the same section (no new sidebar item, R14) and
// keeps what the bridge showed (this month's and last month's sales, tax, refunds, credits, disputes and what was kept).
// In order: whether it's standalone or what's connected; this month's spend by service against its cap; money in and out
// by month; the unmatched and flagged items for the Accounting Manager, each with its status, note, who and when, and its
// history. Reading only, except a person's own notes, reconciliation entries and statuses (Bookkeeper::addEntry,
// setStatus), each logged with who and when. No money moves, nothing is posted to QuickBooks, nothing is fixed by itself.
declare(strict_types=1);

/** Back-Office → Money. */
function tv_admin_mod_money(PDO $pdo): string
{
    require_once __DIR__ . '/../lib/Bookkeeper.php';
    $e = 'tv_w_e';
    [$see, $seeWhy] = Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1]);
    if (!$see) return '<div class="ak-card tv-bleed"><p data-tv-keep data-tv-status="info" data-tv-label="Money:">' . $e($seeWhy) . '. The Bookkeeper shows our money in and out, so it\'s open to the CFO\'s lane (Finance) and the Founder.</p>'
        . '<p class="ak-note">To see it, ask the Founder or an Executive to give your login Finance, or to widen <b>' . $e(Bookkeeper::VIEW[0]) . '</b> in <a class="underline" href="/admin/config/permissions">System Configuration → Permissions</a>.</p></div>';
    [$can, $why] = Access::can(Bookkeeper::REVIEW[0], Bookkeeper::REVIEW[1]);
    $csrf = (string) ($_SESSION['csrf_token'] ?? '');
    $uid = (int) (Auth::currentUserId() ?? 0);
    $who = trim((string) (Access::staff()['name'] ?? ''));
    if ($who === '' && $uid) { try { $st = $pdo->prepare('SELECT display_name FROM users WHERE id = ?'); $st->execute([$uid]); $who = (string) ($st->fetchColumn() ?: ''); } catch (Throwable $x) {} }
    $months = Bookkeeper::months();
    $spend = Bookkeeper::spendByMonth($pdo, $months);
    $now = Bookkeeper::thisMonth($pdo);

    // a person's note, reconciliation entry or status (posted here, answered here)
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['bk_do'])) {
        try {
            if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('This page had expired. Try again.');
            if (!$can) throw new RuntimeException($why);
            $tz = (string) ($_POST['tz'] ?? '');
            if ($_POST['bk_do'] === 'status') $msg = Bookkeeper::setStatus($pdo, (string) ($_POST['key'] ?? ''), (string) ($_POST['status'] ?? ''), (string) ($_POST['note'] ?? ''), $uid, $who, $tz, Bookkeeper::flags($pdo, $months, $spend, $now));
            elseif ($_POST['bk_do'] === 'add') $msg = Bookkeeper::addEntry($pdo, (string) ($_POST['kind'] ?? ''), (string) ($_POST['service'] ?? ''), (string) ($_POST['month'] ?? ''), (string) ($_POST['amount'] ?? ''), (string) ($_POST['note'] ?? ''), $uid, $who, $tz);
            else throw new RuntimeException('That isn\'t something this page does.');
            $flash = '<p data-tv-flash="ok">' . $e($msg) . '</p>';
        } catch (Throwable $x) {
            $flash = '<p data-tv-flash="error">' . $e($x instanceof RuntimeException ? $x->getMessage() : 'That didn\'t save: try again.') . '</p>';
            if (!($x instanceof RuntimeException)) error_log('bookkeeper: ' . $x->getMessage());
        }
    }

    $usd = fn ($v) => ((float) $v < 0 ? '−$' : '$') . number_format(abs((float) $v), 2);
    $cents = fn ($c) => $usd((int) $c / 100);
    $time = fn (string $at, string $tz) => $at !== '' ? '<time datetime="' . $e(gmdate('c', (int) strtotime($at . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, Y g:i A', (int) strtotime($at . ' UTC'))) . ' UTC</time>' : '';
    $off = $can ? '' : ' disabled title="' . $e($why) . '"';
    $form = function (string $do, string $inner, string $label, string $cls = 'ak-b go') use ($csrf, $e, $off) {
        return '<form method="post" class="bk-f"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="bk_do" value="' . $e($do) . '"><input type="hidden" name="tz" value="" data-tz>' . $inner . '<button class="' . $cls . '" type="submit"' . $off . '>' . $e($label) . '</button></form>';
    };
    // a table that becomes labelled lines on a phone (no sideways scroll at 390, R17)
    $table = function (array $head, array $rows) use ($e): string {
        $h = '<table class="bk-t"><thead><tr>' . implode('', array_map(fn ($x) => '<th>' . $e($x) . '</th>', $head)) . '</tr></thead><tbody>';
        foreach ($rows as $r) { $h .= '<tr>'; foreach (array_values($r) as $i => $c) $h .= '<td data-l="' . $e($head[$i] ?? '') . '">' . $c . '</td>'; $h .= '</tr>'; }
        return $h . '</tbody></table>';
    };

    $h = '<style>.bk-h{font:700 1.05rem var(--tv-font-head);margin:1.1rem 0 .3rem;color:var(--tv-ink)}.bk-f{display:flex;flex-wrap:wrap;gap:.35rem;align-items:center;margin:.4rem 0 0}.bk-f .ak-in{max-width:100%;flex:1 1 9rem}.bk-f textarea.ak-in{flex:1 1 100%;min-height:3.2rem}'
        . '.bk-t{width:100%;border-collapse:collapse;font-size:.88rem}.bk-t th,.bk-t td{padding:.35rem .5rem;border-bottom:1px solid var(--tv-line);text-align:right;vertical-align:top}.bk-t th:first-child,.bk-t td:first-child{text-align:left}.bk-t th{color:var(--tv-meta);font-weight:700}'
        . '.bk-hist{list-style:none;margin:.4rem 0 0;padding:0;font-size:.84rem;color:var(--tv-meta)}.bk-hist li{padding:.15rem 0;border-top:1px solid var(--tv-line)}.bk-src{font-size:.8rem;color:var(--tv-meta)}'
        . '@media (max-width:600px){.bk-t thead{display:none}.bk-t,.bk-t tbody,.bk-t tr,.bk-t td{display:block;width:100%}.bk-t tr{border-bottom:1px solid var(--tv-line-strong);padding:.3rem 0}.bk-t td{border:0;text-align:left;display:flex;justify-content:space-between;gap:.6rem;padding:.12rem .2rem}.bk-t td::before{content:attr(data-l);color:var(--tv-meta);font-weight:700}.bk-t td:first-child{font-weight:700}.bk-t td:first-child::before{content:none}}</style>';
    $h .= $flash;

    // 0. standalone, or what's connected
    $con = Bookkeeper::connectors($pdo);
    $h .= '<div class="ak-card tv-bleed">' . ($con['standalone']
        ? '<p data-tv-keep data-tv-status="ok" data-tv-label="Standalone:">No connectors active. Every figure here is from our own records (the order ledger, AI jobs, the crawler\'s cost ledger and calls, the Service register, the control ledger). Nothing waits on an outside service.</p>'
        : '<p data-tv-keep data-tv-status="ok" data-tv-label="Connected:">QuickBooks is connected: payments recorded here are checked against it. Nothing is posted to it from this page; QuickBooks stays the books of record.</p>');
    foreach ($con['lines'] as [$name, $on, $words]) $h .= '<p data-tv-keep data-tv-status="' . ($on ? 'ok' : 'info') . '" data-tv-label="' . $e($name . ':') . '">' . $e($words) . '</p>';
    $h .= '<p class="ak-note">Read only: no money moves and nothing is posted or fixed from here. What doesn\'t add up is listed under Unmatched and flagged items for the Accounting Manager to explain.</p></div>';

    // 1. this month's spend by service against its cap
    $h .= '<h2 class="bk-h">This month\'s spend by service, against its cap</h2>';
    $cm = $now['community'];
    $h .= '<div class="ak-metrics"><div class="ak-metric"><b>' . $usd($now['total']) . '</b><span>Spent this month (' . $e(date('F')) . ')</span></div><div class="ak-metric"><b>' . $usd($now['revenue']) . '</b><span>Revenue last month</span></div>'
        . ($cm ? '<div class="ak-metric"><b>' . $usd($cm['spent'] ?? 0) . ' of ' . $usd($cm['budget'] ?? 0) . '</b><span>Community budget</span></div>' : '') . '</div>';
    $h .= $now['covered'] ? '<p data-tv-keep data-tv-status="ok" data-tv-label="Covered:">This month\'s spend so far is within last month\'s revenue (no income, no expense).</p>'
        : '<p data-tv-keep data-tv-status="bad" data-tv-label="Not covered:">This month\'s spend is past last month\'s revenue: it\'s flagged below. The caps are in the <a class="underline" href="/admin/config/register">Service register</a>.</p>';
    if (!$now['register']) $h .= '<p data-tv-keep data-tv-status="info" data-tv-label="Caps:">The Service register couldn\'t be read just now, so the caps aren\'t shown; the spend is from our own ledgers. Reload to try again.</p>';
    $rows = [];
    foreach ($now['rows'] as $k => $r) {
        $capW = []; $useW = [];
        foreach ($r['caps'] as $c) {
            $capW[] = $e($c['money'] ? $usd($c['cap']) : number_format($c['cap']) . ' ' . $c['unit']);
            $tone = $c['pct'] >= 95 ? 'bad' : ($c['pct'] >= 50 ? 'info' : 'ok');
            $useW[] = '<span class="ak-pill' . ($tone === 'ok' ? ' ok' : ($tone === 'bad' ? ' red' : '')) . '" title="' . $e($c['what']) . '">' . (int) $c['pct'] . '%' . ($c['money'] ? '' : ' (' . $e(number_format($c['used']) . ' ' . $c['unit']) . ')') . '</span>';
        }
        $rows[] = [$e(Bookkeeper::name($k)), $e($usd($r['usd'])), $capW ? implode('<br>', $capW) : '<span class="bk-src">No cap set</span>', $useW ? implode('<br>', $useW) : '<span class="bk-src">—</span>', '<span class="bk-src">' . $e($r['source']) . '</span>'];
    }
    $h .= '<div class="ak-card tv-bleed">' . ($rows ? $table(['Service', 'Spent', 'Cap or budget', 'Used', 'Source'], $rows) : '<p class="ak-note">Nothing spent this month, and no caps to show.</p>')
        . '<p class="ak-note">The caps are the Service register\'s (decisions/0163 §1), read here and never changed. Flat plans and email are in this month\'s total; the AI cap is the platform\'s.</p></div>';

    // 2. money in and out by month
    $h .= '<h2 class="bk-h">Money in and out by month</h2>';
    $rows = []; $ins = [];
    foreach ($months as $i => $m) {
        $b = [$m . '-01 00:00:00', date('Y-m-01', strtotime($m . '-01 +1 month')) . ' 00:00:00'];
        $k = Bookkeeper::period($pdo, $b[0], $b[1]); $ins[$m] = $k;
        $out = array_sum($spend['spend'][$m] ?? []); if ($i === 0) $out = max($out, (float) $now['total']);
        $net = $k['net'] / 100;
        $rows[] = [$e(Bookkeeper::monthWord($m)), $e($cents($k['charge']['c'] + $k['deposit']['c'])), $e($cents($k['refund']['c'] + $k['chargeback']['c'] - $k['chargeback_reversed']['c'])), $e($cents($k['net'])), $e($usd($out)),
                   '<span class="ak-pill' . ($out <= $net || $out == 0.0 ? ' ok' : '') . '">' . $e($usd($net - $out)) . '</span>'];
    }
    $h .= '<div class="ak-card tv-bleed">' . $table(['Month', 'Paid in', 'Refunds and disputes', 'Kept', 'Out (our count)', 'Kept less out'], $rows)
        . '<p class="ak-note">In: the order ledger, test orders left out; sales include tax collected for the state. Out: our counts of what outside services cost (failed calls included); this month also counts flat plans and email. QuickBooks has the books: payment fees, cost of goods and what\'s paid out.</p></div>';
    // this month and last, as the Money reports bridge showed them (kept)
    foreach (array_slice($months, 0, 2) as $m) {
        $k = $ins[$m];
        $body = '<div class="ak-metrics">'
            . '<div class="ak-metric"><b>' . $e($cents($k['charge']['c'] + $k['deposit']['c'])) . '</b><span>' . $k['charge']['n'] . ' paid order' . ($k['charge']['n'] === 1 ? '' : 's') . ' (' . $e($cents($k['tax'])) . ' of it tax)</span></div>'
            . '<div class="ak-metric"><b>' . $e($cents($k['refund']['c'])) . '</b><span>' . $k['refund']['n'] . ' refund' . ($k['refund']['n'] === 1 ? '' : 's') . '</span></div>'
            . '<div class="ak-metric"><b>' . $e($cents($k['credit_issued']['c'])) . '</b><span>' . $k['credit_issued']['n'] . ' credit' . ($k['credit_issued']['n'] === 1 ? '' : 's') . ' given</span></div>'
            . '<div class="ak-metric"><b>' . $e($cents($k['chargeback']['c'] - $k['chargeback_reversed']['c'])) . '</b><span>' . $k['chargeback']['n'] . ' card dispute' . ($k['chargeback']['n'] === 1 ? '' : 's') . ' (' . $k['chargeback_reversed']['n'] . ' won)</span></div>'
            . '<div class="ak-metric"><b>' . $e($cents($k['net'])) . '</b><span>kept, after refunds and disputes</span></div></div>';
        $h .= tv_admin_fold(Bookkeeper::monthWord($m) . ': sales, tax, refunds, credits, disputes', 'Kept ' . $cents($k['net']), 'info', '', $body, false);
    }
    // out by service and month; the control ledger's and the worker's counts beside them
    $svcs = []; foreach ($spend['spend'] as $bySvc) foreach ($bySvc as $s => $v) $svcs[$s] = ($svcs[$s] ?? 0.0) + $v;
    arsort($svcs); $rows = [];
    foreach (array_keys($svcs) as $s) { $r = [$e(Bookkeeper::name($s))]; foreach ($months as $m) $r[] = $e($usd($spend['spend'][$m][$s] ?? 0)); $rows[] = $r; }
    $h .= tv_admin_fold('Out by service and month', count($svcs) . ' service' . (count($svcs) === 1 ? '' : 's') . ' with spend', 'info', '',
        ($rows ? $table(array_merge(['Service'], array_map(fn ($m) => date('M Y', strtotime($m . '-01')), $months)), $rows) : '<p class="ak-note">No metered spend in these months.</p>')
        . '<p class="bk-src">From crawl_costs and ai_jobs (cost_micros), our count only.</p>', false);
    $cc = Bookkeeper::controlCounts($pdo, $months); $rows = [];
    foreach ($months as $m) if (isset($cc[$m])) { $c = $cc[$m]; $rows[] = [$e(Bookkeeper::monthWord($m)), number_format($c['calls']), number_format($c['stored']), number_format($c['updated']), number_format($c['review']), number_format($c['refused']), number_format($c['failed'])]; }
    $h .= tv_admin_fold('The control ledger\'s counts', $rows ? count($rows) . ' month' . (count($rows) === 1 ? '' : 's') : 'Nothing recorded', 'info', '',
        ($rows ? $table(['Month', 'Calls', 'Stored', 'Updated', 'To Review', 'Refused', 'Failed'], $rows) : '<p class="ak-note">No calls recorded in these months.</p>')
        . '<p class="bk-src">Every call the workers made to the site (decisions/0171 §4), kept 90 days by default: what the spend above bought.</p>', false);

    // 3. unmatched and flagged items
    $flags = Bookkeeper::flags($pdo, $months, $spend, $now);
    $items = Bookkeeper::items($pdo, $flags);
    $open = count(array_filter($items, fn ($x) => $x['status'] === 'open'));
    $h .= '<h2 class="bk-h" id="bk-flags">Unmatched and flagged items</h2>';
    $h .= $items ? '<p data-tv-keep data-tv-status="' . ($open ? 'bad' : 'ok') . '" data-tv-label="' . ($open ? 'For the Accounting Manager:' : 'All looked at:') . '">' . ($open ? $open . ' item' . ($open === 1 ? '' : 's') . ' need' . ($open === 1 ? 's' : '') . ' a look: explain each, or accept it as it is. Nothing is adjusted by itself.' : 'Every flagged item has been explained or accepted.') . '</p>'
        : '<p data-tv-keep data-tv-status="ok" data-tv-label="Nothing flagged:">Our records add up in these months. A provider\'s own figure, recorded below, is checked against our count.</p>';
    $opts = function (string $cur) use ($e): string { $o = ''; foreach (Bookkeeper::STATES as $k => [$w]) if ($k !== 'withdrawn') $o .= '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . $e($w) . '</option>'; return $o; };
    $hist = function (string $key) use ($pdo, $e, $time): string {
        $l = Bookkeeper::history($pdo, $key); if (!$l) return '';
        $o = '<ul class="bk-hist">'; foreach ($l as $x) $o .= '<li>' . $time((string) $x['at'], (string) $x['tz']) . ' · ' . $e((string) $x['who']) . ': ' . $e($x['what'] === 'status' ? 'status ' . $x['before_v'] . ' → ' . $x['after_v'] : ($x['what'] === 'figure' ? 'figure ' . ($x['before_v'] !== '' ? $x['before_v'] . ' → ' : '') . $x['after_v'] : 'note')) . ($x['note'] !== '' ? ' · “' . $e((string) $x['note']) . '”' : '') . '</li>';
        return $o . '</ul>';
    };
    foreach ($items as $k => $it) {
        [$word, $tone] = Bookkeeper::STATES[$it['status']] ?? ['Needs a look', 'bad'];
        $body = '<p>' . $e($it['why']) . '</p><p class="bk-src">Source: ' . $e($it['source']) . ' · ' . $e(Bookkeeper::monthWord($it['month'])) . '</p>'
            . ($it['who'] !== '' ? '<p data-tv-keep data-tv-status="' . $tone . '" data-tv-label="' . $e($word . ':') . '">' . ($it['note'] !== '' ? '“' . $e($it['note']) . '” ' : '') . '· ' . $e($it['who']) . ', ' . $time($it['at'], $it['tz']) . '</p>' : '')
            . $form('status', '<input type="hidden" name="key" value="' . $e($k) . '"><select class="ak-in" name="status" aria-label="Its status">' . $opts($it['status']) . '</select><textarea class="ak-in" name="note" data-spell placeholder="What explains it, or why it\'s accepted as it is" aria-label="Note" maxlength="1000"></textarea>', 'Save its status')
            . $hist($k);
        $h .= tv_admin_fold($it['what'], $word . ($it['usd'] != 0.0 ? ' · ' . $usd($it['usd']) : ''), $tone, '', $body, $it['status'] === 'open');
    }

    // a person's entries: a provider's own figure (a reconciliation entry) or a note
    $svcOpts = '<option value="">Service…</option>';
    $cos = []; if (class_exists('OutsideServices', false) || is_file(__DIR__ . '/../lib/OutsideServices.php')) { require_once __DIR__ . '/../lib/OutsideServices.php'; foreach (OutsideServices::COMPANIES as $ck => $c) $cos[$ck] = (string) $c[0]; }
    foreach ($cos as $ck => $cn) $svcOpts .= '<option value="' . $e($ck) . '">' . $e($cn) . '</option>';
    $monOpts = '<option value="">Month…</option>'; foreach ($months as $m) $monOpts .= '<option value="' . $m . '">' . $e(Bookkeeper::monthWord($m)) . '</option>';
    $kindOpts = ''; foreach (Bookkeeper::KINDS as $kk => $kw) $kindOpts .= '<option value="' . $kk . '">' . $e($kw) . '</option>';
    $h .= '<div class="ak-card tv-bleed"><h3 style="margin:0 0 .2rem">Add a note or a provider\'s figure</h3><p class="ak-note" style="margin:0">A provider\'s figure is what its own bill or console shows for a month (an API drawdown, an invoice). Any difference from our count becomes a flagged, unattributed item above; nothing is adjusted. A note is kept with your name.</p>'
        . $form('add', '<select class="ak-in" name="kind" aria-label="What it is">' . $kindOpts . '</select><select class="ak-in" name="service" aria-label="Service">' . $svcOpts . '</select><select class="ak-in" name="month" aria-label="Month">' . $monOpts . '</select>'
            . '<input class="ak-in" name="amount" inputmode="decimal" placeholder="Amount, like 9.60" aria-label="Amount in dollars"><textarea class="ak-in" name="note" data-spell placeholder="Where the figure comes from, or the note" aria-label="Note" maxlength="1000"></textarea>', 'Add it')
        . ($can ? '' : '<p class="ak-note">' . $e($why) . ': only the CFO\'s lane (Finance, a Manager or above) and the Founder add or change these.</p>') . '</div>';
    $ents = Bookkeeper::entries($pdo);
    if ($ents) {
        $body = '';
        foreach ($ents as $x) {
            $key = (string) $x['item_key']; [$word, $tone] = Bookkeeper::STATES[$x['status']] ?? ['', 'info'];
            $title = $x['kind'] === 'provider' ? Bookkeeper::name((string) $x['service']) . '\'s figure for ' . Bookkeeper::monthWord((string) $x['month']) . ': ' . $usd((int) $x['amount_micros'] / 1e6) : 'Note' . ($x['month'] !== '' ? ' on ' . Bookkeeper::monthWord((string) $x['month']) : '') . ($x['service'] !== '' ? ' · ' . Bookkeeper::name((string) $x['service']) : '');
            $body .= '<div class="ak-card"><p><b>' . $e($title) . '</b> <span class="ak-pill' . ($tone === 'ok' ? ' ok' : '') . '">' . $e($word) . '</span></p>' . ($x['note'] !== '' ? '<p>' . $e((string) $x['note']) . '</p>' : '')
                . '<p class="bk-src">' . $e((string) $x['who']) . ', ' . $time((string) $x['at'], (string) $x['tz']) . '</p>'
                . ($x['status'] !== 'withdrawn' ? $form('status', '<input type="hidden" name="key" value="' . $e($key) . '"><input type="hidden" name="status" value="withdrawn"><input type="hidden" name="note" value="">', 'Withdraw', 'ak-b')
                    : $form('status', '<input type="hidden" name="key" value="' . $e($key) . '"><input type="hidden" name="status" value="open"><input type="hidden" name="note" value="">', 'Bring it back', 'ak-b'))
                . $hist($key) . '</div>';
        }
        $h .= tv_admin_fold('Notes and provider figures', count($ents) . ' added', 'info', '', $body, false);
    }
    return $h . '<script>(function(){var z="";try{z=Intl.DateTimeFormat().resolvedOptions().timeZone||""}catch(e){}document.querySelectorAll("input[data-tz]").forEach(function(i){i.value=z})})();</script>';
}
