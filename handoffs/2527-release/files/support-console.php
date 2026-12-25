<?php
// app/admin/support-console.php — Dashboard → Support queue (/admin/dashboard/support, moved from Back-Office on Jason's ruling of 2026-12-18; the support queue's step 5, r2; decisions/0184, 0109;
// design/support-queue-mockup.html v3, approved by Jason 2026-12-18; handoffs/support-step5-plan.md). The queue list: every open ticket, Critical
// first, then the highest tier. Server-rendered from SupportQueue::listPage (a page at a time, the count from the server: table-standard §9);
// the filter is the one dropdown (R17); a row opens in place, one at a time (table-standard §6; Pulse 0172); its Date and Due are dates labelled UTC on their title (R27; #2379 r2: clock times widened the list).
// Read only: the ticket page (r3) and the actions (r4) come after. Below 768px each ticket is a two-line card edge to edge (§12, R17).
declare(strict_types=1);

require_once __DIR__ . '/../lib/SupportQueue.php';

/** One ticket's badge: its shape by priority (hexagon, diamond, rounded square, circle), its tier as a numeral, its words as the label. */
function tv_support_badge(int $priority, int $tier): string
{
    $b = SupportQueue::badge($priority, $tier);
    $shape = ['hexagon' => '<path d="M12 2l9 5v10l-9 5-9-5V7z"/>', 'diamond' => '<path d="M12 2l10 10-10 10L2 12z"/>',
              'circle' => '<rect x="3" y="3" width="18" height="18" rx="4"/>', 'dot' => '<circle cx="12" cy="12" r="9"/>'][$b['shape']] ?? '<circle cx="12" cy="12" r="9"/>';
    return '<span class="sq-badge sq-b' . $priority . '" role="img" aria-label="' . tv_w_e($b['label']) . '" title="' . tv_w_e($b['title']) . '"><svg viewBox="0 0 24 24" aria-hidden="true">' . $shape
        . '<text x="12" y="15.5">' . tv_w_e($b['tier']) . '</text></svg></span>';
}

/** "Market 360° › Orders" for an area key like backoffice/orders; the key itself when the manifests don't name it. */
function tv_support_area(string $area): string
{
    if ($area === 'backoffice/support') $area = 'dashboard/support';   // tickets named before the queue moved to the Dashboard (2026-12-18)
    [$mod, $sec] = array_pad(explode('/', $area, 2), 2, '');
    try {
        $m = class_exists('Modules') ? Modules::module($mod) : null;
        if ($m && isset($m['sections'][$sec])) return (string) $m['name'] . ' › ' . (string) $m['sections'][$sec]['label'];
    } catch (Throwable $e) { error_log('support area: ' . $e->getMessage()); }
    return $area;
}

/** Back-Office → Support: the queue list. */
function tv_admin_mod_support(PDO $pdo): string
{
    $e = 'tv_w_e';
    $g = fn (string $k, string $d = '') => isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $d;
    $f = ['status' => $g('sq_st', 'open'), 'category' => $g('sq_cat'), 'priority' => (int) $g('sq_pri', '0'), 'sort' => $g('sq_sort', 'badge'), 'dir' => $g('sq_dir', 'asc') === 'desc' ? 'desc' : 'asc',
        'ticket' => $g('sq_ticket'), 'subject' => $g('sq_subject'), 'assigned' => $g('sq_assigned'), 'date' => $g('sq_date'), 'due' => $g('sq_due')];
    $explicit = isset($_GET['sq_sort']) && $f['sort'] !== '' && isset(['badge' => 1, 'ticket' => 1, 'subject' => 1, 'category' => 1, 'assigned' => 1, 'status' => 1, 'date' => 1, 'due' => 1][$f['sort']]);   // a sort the person chose: only then is an arrow drawn
    $show = in_array((int) $g('sq_show', '25'), [10, 25, 50, 100], true) ? (int) $g('sq_show', '25') : 25;
    $pg = max(1, (int) $g('sq_pg', '1'));
    $sorts = ['badge' => 'Priority', 'ticket' => 'Ticket #', 'subject' => 'Subject', 'category' => 'Category', 'assigned' => 'Assigned', 'status' => 'Status', 'date' => 'Date', 'due' => 'Due'];
    if (!isset($sorts[$f['sort']])) $f['sort'] = 'badge';
    try { $r = SupportQueue::listPage($pdo, $f, $show, ($pg - 1) * $show); }
    catch (Throwable $x) { error_log('support queue: ' . $x->getMessage()); return '<div class="sq"><p class="ak-note">The support queue couldn\'t be read just now, so nothing is drawn rather than a wrong list. Reload in a minute, or tell the team: ' . $e(mb_substr($x->getMessage(), 0, 160)) . '</p></div>'; }
    $pages = max(1, (int) ceil($r['total'] / $show));
    if ($pg > $pages) { $pg = $pages; $r = SupportQueue::listPage($pdo, $f, $show, ($pg - 1) * $show); }
    $base = '/admin/dashboard/support';
    $qs = function (array $o = []) use ($f, $show, $explicit, $base): string {
        $p = ['sq_st' => $f['status'], 'sq_cat' => $f['category'], 'sq_pri' => $f['priority'] ?: '', 'sq_sort' => $explicit ? $f['sort'] : '', 'sq_dir' => $explicit ? $f['dir'] : '', 'sq_show' => $show,
            'sq_ticket' => $f['ticket'], 'sq_subject' => $f['subject'], 'sq_assigned' => $f['assigned'], 'sq_date' => $f['date'], 'sq_due' => $f['due']];
        foreach ($o as $k => $v) $p[$k] = $v;
        $p = array_filter($p, fn ($v) => $v !== '' && $v !== null && $v !== 'open' && $v !== 25);
        return $base . ($p ? '?' . http_build_query($p) : '');
    };
    // #2379 r2 (the live read after release #843: the list scrolled sideways at 1280): the list shows dates only (Date, Due): a date, never painted into a clock
    // time; R27: it says its zone on its title (Due: the end of that day, UTC), so the cell never widens. Every caller passes 'n/j/y'.
    $time = fn (string $at, string $fmt, string $title = 'UTC date') => '<span class="sq-date" title="' . $e($title) . '">' . $e(gmdate('n/j/y', (int) strtotime($at . ' UTC'))) . '</span>';
    $textKeys = ['ticket' => 'Ticket #', 'subject' => 'Subject', 'assigned' => 'Assigned', 'date' => 'Date', 'due' => 'Due'];
    $filtered = $f['status'] !== 'open' || $f['category'] !== '' || $f['priority'] > 0 || array_filter(array_intersect_key($f, $textKeys), fn ($v) => $v !== '');

    $h = '<style>'
        . '.sq{--sq-card:var(--tv-card,#F6F1E4);--sq-sec:var(--tv-sec,#EDE6D5);--sq-edge:var(--tv-line,#DBD2BA);--sq-ink:var(--tv-ink,#2A1D14);--sq-meta:var(--tv-meta,#5E4F3C);--sq-brown:#92400E;--sq-red:#a62b2b;--sq-copper:#C85A17;--sq-blue:#3B5A6B}'
        . '.sq *{box-sizing:border-box}.sq-t{border-collapse:collapse;width:100%;background:var(--sq-card);border:1px solid var(--sq-edge)}'
        . '.sq-t th{background:var(--sq-edge);text-transform:uppercase;text-align:left;font-weight:600;padding:.45rem .6rem;white-space:nowrap;font-size:.82rem}.sq-t th a{color:inherit;text-decoration:none}'
        . '.sq-t th .ar{margin-left:.25rem;color:var(--sq-meta)}.sq-t td{padding:.35rem .6rem;border:1px solid var(--sq-edge);height:44px;white-space:nowrap}'
        . '.sq-t tr.sq-row:nth-child(4n+1) td{background:var(--sq-sec)}.sq-t tr.sq-row.open td{background:var(--sq-edge)}'
        . '.sq-t tr[data-private] a{color:inherit}.sq-t td.c-s{width:38%;max-width:0}.sq-el{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.sq-t th.c-b,.sq-t td.c-bd{text-align:center;width:70px}'
        . '.sq-tg{width:30px;height:30px;border-radius:50%;border:1px solid var(--sq-brown);background:var(--sq-card);color:var(--sq-brown);display:inline-grid;place-items:center;padding:0;margin-right:.35rem;cursor:pointer;vertical-align:middle}'
        . '.sq-tg svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;transition:transform 150ms ease-out}.sq-tg[aria-expanded=true] svg{transform:rotate(180deg)}'
        . '.sq-t tr.sq-det td{background:var(--sq-card)!important;padding:.6rem .9rem .8rem 2.6rem;white-space:normal;border-top:0}.sq-det p{margin:.25rem 0}.sq-rq{font-weight:500}'
        . '.sq-badge svg{width:26px;height:26px;vertical-align:middle}.sq-badge text{font:700 9px Inter,system-ui,sans-serif;text-anchor:middle;stroke:none}'
        . '.sq-b1 svg{fill:var(--sq-red);stroke:var(--sq-red)}.sq-b1 text{fill:#F6F1E4}.sq-b2 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--sq-copper);stroke-width:2}.sq-b3 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--sq-blue);stroke-width:2}.sq-b4 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--sq-meta);stroke-width:2}'
        . '.sq-b2 text,.sq-b3 text,.sq-b4 text{fill:var(--sq-ink)}.sq-t td.c-m,.sq-t td.c-bm{display:none}'
        . '.sq-fil{margin:0 0 .6rem;display:none}.sq-on{margin:.2rem 0 .6rem;font-size:.82rem;color:var(--sq-meta)}.sq-hd{display:inline-flex;align-items:center;gap:.25rem}.sq-hd>a{color:inherit;text-decoration:none}.sq-hd svg{width:13px;height:13px;fill:currentColor;stroke:none;vertical-align:middle}.sq-so{display:inline-grid;place-items:center;width:20px;height:20px;color:var(--sq-meta)}.sq-hf{position:relative;display:inline-block}.sq-hf>summary{list-style:none;cursor:pointer;display:inline-grid;place-items:center;width:20px;height:20px;color:var(--sq-meta)}.sq-hf>summary::-webkit-details-marker{display:none}.sq-hf.on>summary{color:var(--sq-brown)}.sq-hf>form{position:absolute;z-index:5;top:100%;left:0;display:flex;gap:.4rem;align-items:center;background:var(--sq-card);border:1px solid var(--sq-edge);border-radius:.4rem;padding:.5rem;box-shadow:0 4px 14px rgba(0,0,0,.15);text-transform:none;font-weight:400}.sq-t th:nth-last-child(-n+3) .sq-hf>form{left:auto;right:0}.sq-hf select,.sq-hf input[type=text],.sq-hf input[type=date]{font:inherit;min-height:32px;border:1px solid #8D7E68;border-radius:.3rem;padding:.15rem .4rem;background:var(--sq-card);color:var(--sq-ink);width:11rem}.sq-fil>summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:.4rem;border:1px solid var(--sq-brown);border-radius:99px;padding:.3rem .9rem;min-height:34px;color:var(--sq-brown);font-weight:600}'
        . '.sq-fil>summary::-webkit-details-marker{display:none}.sq-fil form{display:flex;flex-wrap:wrap;gap:.6rem;align-items:end;margin-top:.5rem;padding:.6rem;background:var(--sq-card);border:1px solid var(--sq-edge);border-radius:.5rem}'
        . '.sq-fil label{display:flex;flex-direction:column;font-size:.8rem;color:var(--sq-meta);gap:.15rem}.sq-fil select,.sq-fil input[type=text]{font:inherit;min-height:34px;border:1px solid #8D7E68;border-radius:.3rem;background:var(--sq-card);color:var(--sq-ink);padding:.2rem .4rem}'
        . '.sq-btn{display:inline-flex;align-items:center;gap:.3rem;border-radius:99px;border:1px solid var(--sq-brown);background:transparent;color:var(--sq-brown);padding:.3rem 1rem;min-height:34px;font:600 .82rem Inter,system-ui,sans-serif;text-decoration:none;cursor:pointer}.sq-btn.fill{background:var(--sq-brown);color:#E4DCC5}'
        . '.sq-cnt{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;margin-top:.6rem;font-size:.82rem;color:var(--sq-meta)}.sq-pgs{display:flex;gap:.3rem;align-items:center}.sq-pgs a,.sq-pgs span{padding:.15rem .55rem;border-radius:.4rem;color:inherit;text-decoration:none}.sq-pgs .cur{background:var(--sq-brown);color:#E4DCC5}'
        . '.sq-pgm{display:none}.sq-empty{padding:1.4rem;text-align:center;background:var(--sq-card);border:1px solid var(--sq-edge)}'
        . '@media (max-width:767px){.sq-t,.sq-t tbody{display:block;background:none;border:0}.sq-t thead{display:none}'
        . '.sq-t tr.sq-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto;column-gap:.55rem;align-items:center;background:var(--sq-card);border:1px solid var(--sq-edge);border-radius:.5rem;padding:.5rem .7rem;margin-bottom:3px}'
        . '.sq-t td{border:0;padding:0;height:auto;background:none!important}.sq-t tr.sq-row.open{border-radius:.5rem .5rem 0 0;margin-bottom:0}'
        . '.sq-t td.c-bm{display:block;grid-column:1;grid-row:1}.sq-t td.c-s{grid-column:2;grid-row:1;width:auto;max-width:none;min-width:0;font-weight:600}.sq-t td.c-n{grid-column:3;grid-row:1;display:block}.sq-t td.c-n a{display:none}.sq-tg{margin:0}'
        . '.sq-t td.c-c,.sq-t td.c-a,.sq-t td.c-st,.sq-t td.c-d,.sq-t td.c-du,.sq-t td.c-bd{display:none}'
        . '.sq-t td.c-m{display:block;grid-column:2 / 4;grid-row:2;font-size:.75rem;color:var(--sq-meta);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
        . '.sq-t tr.sq-det{display:block;background:var(--sq-card);border:1px solid var(--sq-edge);border-top:0;border-radius:0 0 .5rem .5rem;margin-bottom:3px}.sq-t tr.sq-det[hidden]{display:none}.sq-t tr.sq-det td{display:block;padding:.2rem .7rem .7rem;border:0}'
        . '.sq-cnt{padding:0 .5rem}.sq-pgs{display:none}.sq-pgm{display:flex;gap:.6rem;align-items:center}.sq-fil{display:block;padding:0 3px}.sq-on{display:none}}'
        . '*[hidden]{display:none!important}</style>';

    // the filter: one dropdown (R17), the same on every width
    $sel = fn (string $name, array $opts, $cur) => '<select name="' . $e($name) . '">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e((string) $k) . '"' . ((string) $k === (string) $cur ? ' selected' : '') . '>' . $e($v) . '</option>', array_keys($opts), $opts)) . '</select>';
    $hid = fn (array $skip) => implode('', array_map(fn ($k, $v) => in_array($k, $skip, true) || $v === '' || $v === null ? '' : '<input type="hidden" name="' . $e($k) . '" value="' . $e((string) $v) . '">',
        ['sq_st', 'sq_cat', 'sq_pri', 'sq_sort', 'sq_dir', 'sq_show', 'sq_ticket', 'sq_subject', 'sq_assigned', 'sq_date', 'sq_due'],
        [$f['status'] === 'open' ? '' : $f['status'], $f['category'], $f['priority'] ?: '', $explicit ? $f['sort'] : '', $explicit ? $f['dir'] : '', $show, $f['ticket'], $f['subject'], $f['assigned'], $f['date'], $f['due']]));
    $h .= '<div class="sq tv-bleed"><details class="sq-fil"' . ($filtered ? ' open' : '') . '><summary>Filter and sort ' . ($filtered ? '(on) ' : '') . '▾</summary><form method="get" action="' . $e($base) . '">'
        . '<label>Status' . $sel('sq_st', ['open' => 'Open (not Resolved or Closed)', 'all' => 'All'] + array_combine(SupportQueue::STATUSES, SupportQueue::STATUSES), $f['status']) . '</label>'
        . '<label>Category' . $sel('sq_cat', ['' => 'Any'] + array_combine(SupportQueue::CATEGORIES, SupportQueue::CATEGORIES), $f['category']) . '</label>'
        . '<label>Priority' . $sel('sq_pri', ['0' => 'Any'] + SupportQueue::PRIORITIES, (string) $f['priority']) . '</label>'
        . '<label>Ticket # has<input type="text" name="sq_ticket" value="' . $e($f['ticket']) . '" autocomplete="off"></label><label>Subject has<input type="text" name="sq_subject" value="' . $e($f['subject']) . '" autocomplete="off"></label>'
        . '<label>Assigned has<input type="text" name="sq_assigned" value="' . $e($f['assigned']) . '" autocomplete="off"></label>'
        . '<label>Sort by' . $sel('sq_sort', $sorts, $f['sort']) . '</label>'
        . '<label>Order' . $sel('sq_dir', ['asc' => 'Most urgent / first', 'desc' => 'Reverse'], $f['dir']) . '</label>'
        . '<input type="hidden" name="sq_show" value="' . $show . '"><button class="sq-btn fill" type="submit">Apply</button>' . ($filtered || $explicit ? '<a class="sq-btn" href="' . $e($base) . '">Clear</a>' : '') . '</form></details>'
        . ($filtered ? '<p class="sq-on">Filtered: <a href="' . $e($base) . '">Clear all filters</a></p>' : '');

    if (!$r['rows']) {
        $h .= '<div class="sq-empty"><b>Nothing here yet.</b><br>' . ($r['all'] > 0 ? 'No ticket matches this filter. <a href="' . $e($base) . '">Show every open ticket</a>.'
            : 'A request from a channel (Founder, Staff, Customer, Business, Audit, System or Agent) lands here as a ticket, most urgent first. Until the intake forms exist, development requests are still taken on the Work queue.') . '</div></div>';
        return $h;
    }

    $arrow = fn (string $k) => $explicit && $f['sort'] === $k ? '<span class="ar" aria-hidden="true">' . ($f['dir'] === 'asc' ? '▲' : '▼') . '</span>' : '';
    $icoF = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"/></svg>'; $icoS = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4l-4 5h8zM12 20l-4-5h8z"/></svg>';
    // a header: its name (a sort link), a filter funnel that opens that column's one control, and a sort control; the default order (Critical first, then the highest tier) is named, with no arrow
    $colF = function (string $k) use ($e, $f, $base, $hid, $sorts) {
        $fk = ['status' => 'sq_st', 'category' => 'sq_cat', 'badge' => 'sq_pri', 'ticket' => 'sq_ticket', 'subject' => 'sq_subject', 'assigned' => 'sq_assigned', 'date' => 'sq_date', 'due' => 'sq_due'][$k] ?? '';
        if ($fk === '') return '';
        if ($k === 'status') $c = '<select name="sq_st">' . implode('', array_map(fn ($v, $l) => '<option value="' . $e((string) $v) . '"' . ((string) $v === (string) $f['status'] ? ' selected' : '') . '>' . $e($l) . '</option>', array_merge(['open', 'all'], SupportQueue::STATUSES), array_merge(['Open (not Resolved or Closed)', 'All'], SupportQueue::STATUSES))) . '</select>';
        elseif ($k === 'category') $c = '<select name="sq_cat"><option value="">Any</option>' . implode('', array_map(fn ($v) => '<option' . ($v === $f['category'] ? ' selected' : '') . '>' . $e($v) . '</option>', SupportQueue::CATEGORIES)) . '</select>';
        elseif ($k === 'badge') $c = '<select name="sq_pri"><option value="0">Any</option>' . implode('', array_map(fn ($v, $l) => '<option value="' . $v . '"' . ($v === $f['priority'] ? ' selected' : '') . '>' . $e($l) . '</option>', array_keys(SupportQueue::PRIORITIES), SupportQueue::PRIORITIES)) . '</select>';
        else { $key = ['ticket' => 'ticket', 'subject' => 'subject', 'assigned' => 'assigned', 'date' => 'date', 'due' => 'due'][$k]; $dt = in_array($k, ['date', 'due'], true);
            $c = '<input type="' . ($dt ? 'date' : 'text') . '" name="' . $fk . '" value="' . $e((string) $f[$key]) . '" autocomplete="off" aria-label="' . $e($sorts[$k]) . ($dt ? ' on' : ' contains') . '">'; }
        $on = $k === 'status' ? $f['status'] !== 'open' : ($k === 'category' ? $f['category'] !== '' : ($k === 'badge' ? $f['priority'] > 0 : (string) $f[['ticket' => 'ticket', 'subject' => 'subject', 'assigned' => 'assigned', 'date' => 'date', 'due' => 'due'][$k]] !== ''));
        return '<details class="sq-hf' . ($on ? ' on' : '') . '"><summary title="Filter ' . $e(strtolower($sorts[$k])) . '" aria-label="Filter ' . $e(strtolower($sorts[$k])) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"/></svg></summary>'
            . '<form method="get" action="' . $e($base) . '">' . $hid([$fk, 'sq_show' . 'x']) . $c . '<button class="sq-btn fill" type="submit">Apply</button></form></details>';
    };
    $th = function (string $k, string $cls = '') use ($e, $f, $qs, $sorts, $arrow, $explicit, $icoS, $colF): string {
        $next = $explicit && $f['sort'] === $k && $f['dir'] === 'asc' ? 'desc' : 'asc';
        $href = $e($qs(['sq_sort' => $k, 'sq_dir' => $next, 'sq_pg' => '']));
        $name = $k === 'badge' ? 'Priority' : $sorts[$k];
        return '<th' . ($cls ? ' class="' . $cls . '"' : '') . ' aria-sort="' . ($explicit && $f['sort'] === $k ? ($f['dir'] === 'asc' ? 'ascending' : 'descending') : 'none') . '"><span class="sq-hd"><a href="' . $href . '"' . ($k === 'badge' && !$explicit ? ' title="Sorted Critical first, then the highest tier"' : '') . '>' . $e($name) . $arrow($k) . '</a>'
            . $colF($k) . '<a class="sq-so" href="' . $href . '" title="Sort by ' . $e(strtolower($name)) . '" aria-label="Sort by ' . $e(strtolower($name)) . '">' . $icoS . '</a></span></th>';
    };
    $chev = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    $h .= '<table class="sq-t"><thead><tr>' . $th('ticket') . $th('subject') . $th('category') . $th('assigned') . $th('status') . $th('date') . $th('due') . $th('badge', 'c-b') . '</tr></thead><tbody>';
    foreach ($r['rows'] as $t) {
        $id = (int) $t['id']; $no = (string) $t['ticket_no']; $url = $base . '/' . $id;
        if (!empty($t['private'])) {   // #2525 fix d (x-private, list-filter): its number stands in for the title; status and owner only, the sentence when opened
            $who = (string) $t['assigned'] !== '' ? (string) $t['assigned'] : 'Unassigned'; $lock = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
            $h .= '<tr class="sq-row" data-sq="' . $id . '" data-private="1"><td class="c-bm" title="Private">' . $lock . '</td>'
                . '<td class="c-n"><button class="sq-tg" type="button" aria-expanded="false" aria-controls="sq-d' . $id . '" aria-label="Open ' . $e($no) . ' in place" title="Open in place">' . $chev . '</button><a href="' . $e($url) . '">' . $e($no) . '</a></td>'
                . '<td class="c-s"><span class="sq-el"><a href="' . $e($url) . '">' . $e($no) . '</a></span></td><td class="c-c"></td><td class="c-a">' . $e($who) . '</td><td class="c-st">' . $e((string) $t['status']) . '</td>'
                . '<td class="c-d"></td><td class="c-du"></td><td class="c-bd" title="Private">' . $lock . '</td>'
                . '<td class="c-m"><span>' . $e((string) $t['status']) . '</span> · ' . $e($who) . '</td></tr>'
                . '<tr class="sq-det" id="sq-d' . $id . '" hidden><td colspan="9"><p>' . $e(SupportQueue::PRIVATE_LINE) . '</p><p><b>Status</b> ' . $e((string) $t['status']) . ' · <b>Assigned</b> ' . $e($who) . '</p></td></tr>';
            continue;
        }
        $badge = tv_support_badge((int) $t['priority'], (int) $t['tier']);
        $who = (string) $t['assigned'] !== '' ? (string) $t['assigned'] : 'Unassigned';
        $stat = (string) $t['status'] . ((string) $t['status'] === 'Pending' && (string) $t['pending_kind'] !== '' ? ' · ' . (SupportQueue::PENDING[$t['pending_kind']] ?? '') : '');
        $due = $time((string) $t['due_at'], 'n/j/y', 'Due by the end of this day, UTC');
        $last = $t['last'] ? (string) $t['last']['body'] . ' (' . gmdate('g:i A', (int) strtotime($t['last']['at'] . ' UTC')) . ' UTC, ' . (string) $t['last']['agent'] . ')' : '';
        $req = mb_strlen((string) $t['request']) > 600 ? mb_substr((string) $t['request'], 0, 600) . '…' : (string) $t['request'];
        $h .= '<tr class="sq-row" data-sq="' . $id . '"><td class="c-bm">' . $badge . '</td>'
            . '<td class="c-n"><button class="sq-tg" type="button" aria-expanded="false" aria-controls="sq-d' . $id . '" aria-label="Open ' . $e($no) . ' in place" title="Open in place">' . $chev . '</button><a href="' . $e($url) . '">' . $e($no) . '</a></td>'
            . '<td class="c-s"><span class="sq-el">' . $e((string) $t['subject']) . '</span></td><td class="c-c">' . $e((string) $t['category']) . '</td><td class="c-a">' . $e($who) . '</td><td class="c-st">' . $e($stat) . '</td>'
            . '<td class="c-d">' . $time((string) $t['at'], 'n/j/y') . '</td><td class="c-du">' . $due . '</td><td class="c-bd">' . $badge . '</td>'
            . '<td class="c-m"><span>' . $e($stat) . '</span> · due ' . $due . ' · <a href="' . $e($url) . '">' . $e(substr($no, 4)) . '</a></td></tr>'
            . '<tr class="sq-det" id="sq-d' . $id . '" hidden><td colspan="9"><p class="sq-rq">' . nl2br($e($req)) . '</p>'
            . '<p><b>Channel</b> ' . $e((string) $t['channel']) . ' · <b>Area</b> ' . $e(tv_support_area((string) $t['area'])) . ' · <b>Category</b> ' . $e((string) $t['category']) . ' · <b>Assigned</b> ' . $e($who) . ' · <b>Date</b> ' . $time((string) $t['at'], 'n/j/y') . '</p>'
            . ($last !== '' ? '<p><b>Last activity</b> ' . $e($last) . '</p>' : '')
            . '<p><a class="sq-btn fill" href="' . $e($url) . '">Open ticket</a></p></td></tr>';
    }
    $h .= '</tbody></table>';

    $from = ($pg - 1) * $show + 1; $to = min($r['total'], $pg * $show);
    $count = $filtered ? ($r['total'] . ' of ' . $r['all'] . ' match') : ($from . '–' . $to . ' of ' . $r['total'] . ' ' . ($f['status'] === 'all' ? '' : 'open'));
    if (!empty($r['private'])) $count .= ' · ' . (int) $r['private'] . ' private';   // #2525: counted as private in the line (README "Who can see a ticket")
    $showSel = '<select aria-label="Show per page" data-sq-show>' . implode('', array_map(fn ($n) => '<option value="' . $n . '"' . ($n === $show ? ' selected' : '') . ' data-href="' . $e($qs(['sq_show' => $n, 'sq_pg' => ''])) . '">' . $n . '</option>', [10, 25, 50, 100])) . '</select>';
    $pgl = function (int $n, string $label, bool $on = true) use ($e, $qs, $pg): string { return $on && $n !== $pg ? '<a href="' . $e($qs(['sq_pg' => $n > 1 ? $n : ''])) . '">' . $label . '</a>' : '<span' . ($n === $pg && ctype_digit($label) ? ' class="cur" aria-current="page"' : '') . '>' . $label . '</span>'; };
    $bar = $pgl(1, '«', $pg > 1) . $pgl(max(1, $pg - 1), '‹', $pg > 1);
    for ($i = max(1, $pg - 2); $i <= min($pages, $pg + 2); $i++) $bar .= $pgl($i, (string) $i);
    $bar .= $pgl(min($pages, $pg + 1), '›', $pg < $pages) . $pgl($pages, '»', $pg < $pages);
    $h .= '<div class="sq-cnt"><span>' . $e(trim($count)) . ' · Show ' . $showSel . '</span><span class="sq-pgs">' . $bar . '</span>'
        . '<span class="sq-pgm">' . ($pg > 1 ? '<a class="sq-btn" href="' . $e($qs(['sq_pg' => $pg - 1 > 1 ? $pg - 1 : ''])) . '">‹</a>' : '') . 'Page ' . $pg . ' of ' . $pages . ($pg < $pages ? '<a class="sq-btn" href="' . $e($qs(['sq_pg' => $pg + 1])) . '">›</a>' : '') . '</span></div></div>';

    // open in place, one at a time; Show N kept in this browser (table-standard §9)
    $h .= '<script>(function(){var r=document.querySelector(".sq");if(!r)return;'
        . 'function closeHf(x){r.querySelectorAll(".sq-hf[open]").forEach(function(d){if(d!==x)d.open=false;});}'
        . 'document.addEventListener("click",function(ev){var d=ev.target.closest&&ev.target.closest(".sq-hf");closeHf(d);});document.addEventListener("keydown",function(ev){if(ev.key==="Escape")closeHf(null);});'
        . 'r.addEventListener("click",function(ev){var b=ev.target.closest(".sq-tg");if(!b)return;var row=b.closest("tr"),d=document.getElementById(b.getAttribute("aria-controls")),on=b.getAttribute("aria-expanded")!=="true";'
        . 'r.querySelectorAll(".sq-tg[aria-expanded=true]").forEach(function(o){o.setAttribute("aria-expanded","false");o.closest("tr").classList.remove("open");document.getElementById(o.getAttribute("aria-controls")).hidden=true;});'
        . 'if(on){b.setAttribute("aria-expanded","true");row.classList.add("open");d.hidden=false;}});'
        . 'var s=r.querySelector("[data-sq-show]");if(s){s.addEventListener("change",function(){var o=s.options[s.selectedIndex];try{localStorage.setItem("tv-sq-show",o.value);}catch(e){}location.href=o.getAttribute("data-href");});'
        . 'try{var k=localStorage.getItem("tv-sq-show");if(k&&!/[?&]sq_show=/.test(location.search)&&k!==s.value&&["10","25","50","100"].indexOf(k)>-1){var x=s.querySelector("option[value=\\""+k+"\\"]");if(x)location.replace(x.getAttribute("data-href"));}}catch(e){}}'
        . '})();</script>';
    return $h;
}

// #2527 (support queue release 3a; design #2487 v5, move 22429): the one true line, the same on the list's row and at the top of the ticket
// (SupportQueue::standing), the progress wheel beside the status while a task's call is live (#2333), and "Late by N days" under Due.

/** Who is reading, for the line's "you": 'founder' (Jason on his own login), 'pm' (the Project Manager), else ''. */
function tv_support_viewer(): string
{
    try {
        if (class_exists('SupportRun') && SupportRun::onFounderLogin()) return 'founder';
        if (class_exists('Access') && method_exists('Access', 'staff') && ($st = Access::staff()) !== null && preg_match('/project[ _-]?manager/i', (string) ($st['role'] ?? '') . ' ' . (string) ($st['title'] ?? ''))) return 'pm';
    } catch (Throwable $x) { error_log('support viewer: ' . $x->getMessage()); }
    return '';
}

/** The progress wheel (#2333): drawn for every row, shown only while standing()['running']; redrawn in place by tv_support_line_script(). */
function tv_support_wheel(array $s, int $id): string
{
    return '<span class="sq-wh" data-sq-wheel="' . $id . '" role="img" aria-label="A task is running now" title="A task is running now"' . (empty($s['running']) ? ' hidden' : '') . '></span>';
}

/** The line itself: its sentence, and "N hours over" after it. data-sq-line is what the script redraws. */
function tv_support_line(array $s, int $id): string
{
    $e = 'tv_w_e';
    return '<span class="sq-ln" data-sq-line="' . $id . '" data-sq-kind="' . $e((string) $s['kind']) . '">' . $e((string) $s['line']) . '</span>'
        . '<span class="sq-ov" data-sq-over="' . $id . '"' . ((string) $s['over'] === '' ? ' hidden' : '') . '> · ' . $e((string) $s['over']) . '</span>';
}

/** "Late by 6 days" / "Due today" / "in 3 days" (moves 22223, 22354: words under Due, never a view). */
function tv_support_late(array $s, int $id): string
{
    $l = (string) $s['late'];
    return '<span class="sq-late' . (strpos($l, 'Late') === 0 ? ' on' : '') . '" data-sq-late="' . $id . '"' . ($l === '' ? ' hidden' : '') . '>' . tv_w_e($l) . '</span>';
}

/** "2 of 3 tasks done" (taskCounts: a withdrawn task leaves both numbers, move 22183 (8)). */
function tv_support_count(array $s, int $id): string
{
    $w = tv_support_count_words($s['tasks'] ?? null);
    return '<span data-sq-count="' . $id . '"' . ($w === '' ? ' hidden' : '') . '>' . tv_w_e($w) . '</span>';
}
/** '' when the count isn't the reader's to see (a masked ticket: tasks null), never a false "No tasks yet". */
function tv_support_count_words(?array $c): string { if ($c === null) return ''; [$n, $d] = $c; return $n < 1 ? 'No tasks yet' : $d . ' of ' . $n . ' task' . ($n === 1 ? '' : 's') . ' done'; }

function tv_support_line_css(): string
{
    return '<style>.sq-ln{display:block;font-size:.8rem;font-weight:400;color:var(--tv-meta,#5E4F3C);white-space:normal}.sq-ov{font-size:.8rem;color:#a62b2b}.sq-late{display:block;font-size:.75rem;color:var(--tv-meta,#5E4F3C)}.sq-late.on{color:#a62b2b;font-weight:600}.c-m .sq-late{display:inline}'
        . '.sq-wh{display:inline-block;width:.85em;height:.85em;margin-left:.35em;vertical-align:-.1em;border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:sqSpin .7s linear infinite}'
        . '@keyframes sqSpin{to{transform:rotate(360deg)}}@media (prefers-reduced-motion:reduce){.sq-wh{animation-duration:2.4s}}.sq-wh[hidden]{display:none!important}</style>';
}

/**
 * Keeps the lines and wheels on the page true without a reload (#2333's Done-when; ADR condition E, move 22470): one request for every ticket on the page to
 * /api/support.php {act: standing, ids}, only while the page is visible: every 15 s while one of them is running, else 60 s, at once when the page shows again,
 * longer after a failure. The web push of 0172 reaches opted-in devices, not open pages; admin-releases.js asks every 15 s the same way. TvLine.refresh() asks now.
 */
function tv_support_line_script(): string
{
    return '<script>(function(){if(window.TvLine)return;var busy=false,timer=0,fails=0,tok=null;'
        . 'function ids(){var o={};document.querySelectorAll("[data-sq-line]").forEach(function(x){o[x.getAttribute("data-sq-line")]=1;});return Object.keys(o).slice(0,100);}'
        . 'function put(sel,id,f){document.querySelectorAll("["+sel+"=\\""+id+"\\"]").forEach(f);}'
        . 'function draw(r){Object.keys(r||{}).forEach(function(id){var s=r[id];if(!s)return;'
        . 'put("data-sq-line",id,function(x){x.textContent=s.line;x.setAttribute("data-sq-kind",s.kind);});'
        . 'put("data-sq-over",id,function(x){x.textContent=" · "+s.over;x.hidden=!s.over;});'
        . 'put("data-sq-late",id,function(x){x.textContent=s.late;x.hidden=!s.late;x.classList.toggle("on",/^Late/.test(s.late));});'
        . 'put("data-sq-count",id,function(x){x.textContent=s.count;x.hidden=!s.count;});'
        . 'put("data-sq-wheel",id,function(x){x.hidden=!s.running;});});}'
        . 'function running(){return !!document.querySelector("[data-sq-wheel]:not([hidden])");}'
        . 'function next(){clearTimeout(timer);if(document.hidden)return;timer=setTimeout(ask,fails?Math.min(300000,60000*Math.pow(2,fails)):(running()?15000:60000));}'
        . 'function ask(){var l=ids();if(busy||!l.length||document.hidden)return next();busy=true;'
        . '(tok?Promise.resolve(tok):fetch("/api/auth/session.php",{credentials:"include"}).then(function(x){return x.json()}).then(function(s){tok=s.csrf_token||"";return tok;})).then(function(t){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":t},body:JSON.stringify({act:"standing",ids:l})});})'
        . '.then(function(x){if(!x.ok){tok=null;throw new Error(x.status);}return x.json();}).then(function(j){draw((j.data||j).standing);fails=0;}).catch(function(){fails++;}).then(function(){busy=false;next();});}'
        . 'document.addEventListener("visibilitychange",function(){if(!document.hidden)ask();else clearTimeout(timer);});'
        . 'window.TvLine={refresh:ask};next();})();</script>';
}
