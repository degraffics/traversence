<?php
// app/admin/support-console.php — Dashboard → Support queue (/admin/dashboard/support, moved from Back-Office on Jason's ruling of 2026-12-18; the support queue's step 5, r2; decisions/0184, 0109;
// design/support-queue-mockup.html v3, approved by Jason 2026-12-18; handoffs/support-step5-plan.md). The queue list: every open ticket, Critical
// first, then the highest tier. Server-rendered from SupportQueue::listPage (a page at a time, the count from the server: table-standard §9);
// the filter is the one dropdown (R17); a row opens in place, one at a time (table-standard §6; Pulse 0172); its Date and Due are dates labelled UTC on their title (R27; #2379 r2: clock times widened the list).
// #2526 (support queue release 2a): the list is now by status (tv_support_status_list, from SupportQueue::listByStatus; design #2487 v5); listPage stays for nextInOrder and #2523.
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

/** Dashboard → Support queue: the queue list. */
function tv_admin_mod_support(PDO $pdo): string
{
    return tv_support_status_list($pdo);   // #2526 moved the list into tv_support_status_list (the list by status; its rows in tv_support_status_row)
}

/**
 * #2526 (support queue release 2a): the list by status (Jason, moves 22354, 22402; design #2487 v5, move 22429; design/mockups/2487/build-notes.md).
 * The top row is the queue's statuses with their counts; All open is grouped by status, the first 5 of each with See all; each section folds, kept
 * for this login on this device (status names only, 22414); priority, then tier, then due inside a status; every sort and filter works inside it.
 */
function tv_support_status_row(array $t, string $base, ?PDO $pdo = null, string $viewer = ''): string
{
    $one = $pdo !== null ? SupportQueue::standing($pdo, $t, $viewer) : null;   // #2536: #2527's line, wheel and Late by on each row (masked for a private row: the wheel only)
    $e = 'tv_w_e'; $id = (int) $t['id']; $no = (string) $t['ticket_no']; $url = $base . '/' . $id; $st = (string) $t['status'];
    $chev = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    $date = fn (string $at, string $title = 'UTC date') => $at === '' ? '' : '<span class="sq-date" title="' . $e($title) . '">' . $e(gmdate('n/j/y', (int) strtotime($at . ' UTC'))) . '</span>';
    $tg = '<button class="sq-tg" type="button" aria-expanded="false" aria-controls="sq-d' . $id . '" aria-label="Open ' . $e($no) . ' in place" title="Open in place">' . $chev . '</button>';
    $noH = '<span class="sq-no">' . $e(substr($no, 0, 13)) . '<b>' . $e(substr($no, 13)) . '</b></span>';
    if (!empty($t['private'])) {   // #2525 fix d (x-private, list-filter), carried from the old list's row: the lock, data-private, its number standing in for the title; status and owner only; the sentence, also when opened (never the request)
        $who = (string) ($t['assigned'] ?? '') !== '' ? (string) $t['assigned'] : 'Unassigned'; $line = SupportQueue::PRIVATE_LINE;
        $lock = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
        return '<tr class="sq-row sq-priv" data-sq="' . $id . '" data-st="' . $e($st) . '" data-private="1"><td class="c-bm" title="Private">' . $lock . '</td>'
            . '<td class="c-n">' . $tg . '<a href="' . $e($url) . '">' . $noH . '</a></td>'
            . '<td class="c-s"><a class="sq-ti" href="' . $e($url) . '">' . $e($no) . '</a><span class="sq-sub">' . $e($line) . '</span></td><td class="c-c"></td><td class="c-a">' . $e($who) . '</td><td class="c-st">' . $e($st) . ($one ? tv_support_wheel($one, $id) : '') . '</td>'
            . '<td class="c-d"></td><td class="c-du"></td><td class="c-bd" title="Private">' . $lock . '</td>'
            . '<td class="c-m">' . $e($st) . ' · ' . $e($who) . '</td><td class="c-tg">' . $tg . '</td></tr>'
            . '<tr class="sq-det" id="sq-d' . $id . '" data-st="' . $e($st) . '" hidden><td colspan="9"><p>' . $e($line) . '</p><p><b>Status</b> ' . $e($st) . ' · <b>Assigned</b> ' . $e($who) . '</p></td></tr>';
    }
    $b = SupportQueue::badge((int) $t['priority'], (int) $t['tier']); $badge = tv_support_badge((int) $t['priority'], (int) $t['tier']);
    $who = (string) $t['assigned'] !== '' ? (string) $t['assigned'] : 'Unassigned';
    $stat = $st . ($st === 'Pending' && (string) ($t['pending_kind'] ?? '') !== '' ? ' · ' . (SupportQueue::PENDING[$t['pending_kind']] ?? '') : '');
    $title = SupportQueue::shortTitle($t);
    $act = (string) ($t['active'] ?? ''); $actW = '';
    if ($act !== '') { $ts = (int) strtotime($act . ' UTC'); $actW = 'Active ' . (gmdate('Y-m-d', $ts) === gmdate('Y-m-d') ? gmdate('g:i A', $ts) . ' UTC' : gmdate('n/j/y', $ts)); }   // B11: the last activity, with its zone (R27)
    $last = $t['last'] ? (string) $t['last']['body'] . ' (' . gmdate('g:i A', (int) strtotime($t['last']['at'] . ' UTC')) . ' UTC, ' . (string) $t['last']['agent'] . ')' : '';
    $req = mb_strlen((string) $t['request']) > 600 ? mb_substr((string) $t['request'], 0, 600) . '…' : (string) $t['request'];
    $due = $date((string) $t['due_at'], 'Due by the end of this day, UTC');
    return '<tr class="sq-row" data-sq="' . $id . '" data-st="' . $e($st) . '"><td class="c-bm">' . $badge . '</td>'
        . '<td class="c-n">' . $tg . '<a href="' . $e($url) . '">' . $noH . '</a></td>'
        . '<td class="c-s"><a class="sq-ti" href="' . $e($url) . '" title="' . $e((string) $t['subject']) . '">' . $e($title) . '</a>' . ($one ? tv_support_line($one, $id) : '') . '</td><td class="c-c">' . $e((string) $t['category']) . '</td><td class="c-a">' . $e($who) . '</td><td class="c-st">' . $e($stat) . ($one ? tv_support_wheel($one, $id) : '') . '</td>'
        . '<td class="c-d">' . $date((string) $t['at']) . ($actW !== '' ? '<span class="sq-sub">' . $e($actW) . '</span>' : '') . '</td><td class="c-du">' . $due . ($one ? tv_support_late($one, $id) : '') . '</td><td class="c-bd">' . $badge . ' <span class="sq-pw">' . $e($b['priority']) . '</span></td>'
        . '<td class="c-m">' . $e($b['priority']) . ' · by ' . $due . ' · ' . $e($stat) . ' · ' . $e(substr($no, -10)) . ($one && (string) $one['late'] !== '' ? ' · ' . tv_support_late($one, $id) : '') . '</td><td class="c-tg">' . $tg . '</td></tr>'
        . '<tr class="sq-det" id="sq-d' . $id . '" data-st="' . $e($st) . '" hidden><td colspan="9"><p class="sq-rq">' . nl2br($e($req)) . '</p>'
        . '<p><b>Channel</b> ' . $e((string) $t['channel']) . ' · <b>Area</b> ' . $e(tv_support_area((string) $t['area'])) . ' · <b>Category</b> ' . $e((string) $t['category']) . ' · <b>Assigned</b> ' . $e($who) . ' · <b>Date</b> ' . $date((string) $t['at']) . '</p>'
        . ($one && tv_support_count_words($one['tasks'] ?? null) !== '' ? '<p><b>Tasks</b> ' . tv_support_count($one, $id) . '</p>' : '')
        . ($last !== '' ? '<p><b>Last activity</b> ' . $e($last) . '</p>' : '')
        . '<p><a class="sq-btn fill" href="' . $e($url) . '">Open ticket</a></p></td></tr>';
}

function tv_support_status_list(PDO $pdo, ?string $as = null): string   // #2536: $as, the reader's kind for a test (tv_support_viewer() otherwise)
{
    $e = 'tv_w_e'; $base = '/admin/dashboard/support';
    $g = fn (string $k, string $d = '') => isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $d;
    $stIn = $g('sq_st', 'open'); if (!in_array($stIn, array_merge(['open', 'all', 'founder'], SupportQueue::STATUSES), true)) $stIn = 'open';
    $sorts = ['ticket' => 'Ticket #', 'subject' => 'Subject', 'category' => 'Category', 'assigned' => 'Assigned', 'date' => 'Date', 'due' => 'Due', 'badge' => 'Priority'];
    $f = ['status' => $stIn, 'q' => $g('sq_q'), 'category' => $g('sq_cat'), 'priority' => (int) $g('sq_pri', '0'), 'sort' => $g('sq_sort', 'badge'), 'dir' => $g('sq_dir', 'asc') === 'desc' ? 'desc' : 'asc',
        'ticket' => $g('sq_ticket'), 'subject' => $g('sq_subject'), 'assigned' => $g('sq_assigned'), 'date' => $g('sq_date'), 'due' => $g('sq_due')];
    if (!isset($sorts[$f['sort']])) $f['sort'] = 'badge';
    $explicit = isset($_GET['sq_sort']) && $f['sort'] === $g('sq_sort');
    $show = in_array((int) $g('sq_show', '25'), [10, 25, 50, 100], true) ? (int) $g('sq_show', '25') : 25;
    $pg = max(1, (int) $g('sq_pg', '1'));
    $one = in_array($stIn, SupportQueue::STATUSES, true) || $stIn === 'founder';
    try { $r = SupportQueue::listByStatus($pdo, $f, $show, ($pg - 1) * $show); }
    catch (Throwable $x) { error_log('support queue: ' . $x->getMessage()); return '<div class="sq"><p class="ak-note" role="alert">The list didn\'t load, so nothing is drawn rather than a wrong list. Reload in a minute, or tell the team: ' . $e(mb_substr($x->getMessage(), 0, 160)) . '</p></div>'; }
    $matching = $r['total']; $pages = $one ? max(1, (int) ceil($matching / $show)) : 1;
    if ($one && $pg > $pages) { $pg = $pages; $r = SupportQueue::listByStatus($pdo, $f, $show, ($pg - 1) * $show); }
    $keep = ['sq_q' => $f['q'], 'sq_cat' => $f['category'], 'sq_pri' => $f['priority'] ?: '', 'sq_ticket' => $f['ticket'], 'sq_subject' => $f['subject'], 'sq_assigned' => $f['assigned'], 'sq_date' => $f['date'], 'sq_due' => $f['due'],
        'sq_sort' => $explicit ? $f['sort'] : '', 'sq_dir' => $explicit ? $f['dir'] : '', 'sq_show' => $show];
    $qs = function (array $o = []) use ($keep, $stIn, $base): string {
        $p = ['sq_st' => $stIn] + $keep; foreach ($o as $k => $v) $p[$k] = $v;
        $p = array_filter($p, fn ($v) => $v !== '' && $v !== null && $v !== 'open' && $v !== 25 && $v !== 0);
        return $base . ($p ? '?' . http_build_query($p) : '');
    };
    $filtered = $f['q'] !== '' || $f['category'] !== '' || $f['priority'] > 0 || array_filter(array_intersect_key($f, array_flip(['ticket', 'subject', 'assigned', 'date', 'due'])), fn ($v) => $v !== '') || in_array($stIn, ['all', 'founder', 'Closed'], true);
    $viewer = $as ?? tv_support_viewer(); $wlRaw = SupportQueue::waitingLines($pdo, $viewer); $wl = tv_support_waiting_lines($wlRaw, $base);   // #2536: never throws; a failed read says so
    $me = 'x';
    try { $uid = (int) (SupportQueue::viewer()['uid'] ?? 0); if ($uid > 0) $me = (string) $uid; } catch (Throwable $x) { $me = 'x'; }   // #2525's viewer(): the staff login's user_id; none: 'x'

    $h = '<style>'
        . '.sq{--sq-card:var(--tv-card,#F6F1E4);--sq-sec:var(--tv-sec,#EDE6D5);--sq-edge:var(--tv-line,#DBD2BA);--sq-ink:var(--tv-ink,#2A1D14);--sq-meta:var(--tv-meta,#5E4F3C);--sq-brown:#92400E;--sq-red:#a62b2b;--sq-copper:#C85A17;--sq-blue:#3B5A6B}.sq *{box-sizing:border-box}'
        . '.sq-sts{display:flex;gap:.5rem;flex-wrap:wrap;margin:0 0 .5rem}.sq-sts .grp{display:flex;flex-wrap:wrap;border:1px solid var(--sq-edge);border-radius:.5rem;overflow:hidden;background:var(--sq-card)}.sq-sts a{padding:.45rem .9rem;color:var(--sq-ink);text-decoration:none;font-weight:600;border-right:1px solid var(--sq-edge);min-height:40px;display:inline-flex;align-items:center;gap:.35rem}.sq-sts a:last-child{border-right:0}.sq-sts a[aria-current]{background:#3B2A1E;color:#F6F1E4}.sq-sts .rsg{margin-left:auto}'
        . '.sq-bar{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:flex-end;margin:0 0 .5rem}.sq-find{display:flex;gap:.3rem;align-items:center}.sq-find input{font:inherit;min-height:40px;border:1px solid #8D7E68;border-radius:.4rem;padding:.2rem .6rem;background:var(--sq-card);color:var(--sq-ink);width:16rem}'
        . '.sq-lnk{background:none;border:0;color:var(--sq-brown);text-decoration:underline;font:600 .9rem Inter,system-ui,sans-serif;cursor:pointer;padding:.3rem}.sq-tag{display:inline-flex;align-items:center;gap:.3rem;border:1px solid var(--sq-brown);border-radius:99px;padding:.15rem .3rem .15rem .7rem;color:var(--sq-brown);font-size:.82rem;text-decoration:none}.sq-tag b{font-weight:600}.sq-tag .x{display:inline-grid;place-items:center;width:22px;height:22px;border-radius:50%;color:inherit;text-decoration:none}'
        . '.sq-t{border-collapse:collapse;width:100%;background:var(--sq-card);border:1px solid var(--sq-edge)}.sq-t thead th{position:sticky;top:0;z-index:3;background:var(--sq-edge);text-transform:uppercase;text-align:left;font-weight:600;padding:.45rem .6rem;white-space:nowrap;font-size:.82rem}'
        . '.sq-t th a{color:inherit;text-decoration:none}.sq-t th .ar{margin-left:.25rem;color:var(--sq-meta)}.sq-t td{padding:.4rem .6rem;border-top:1px solid var(--sq-edge);vertical-align:top}.sq-t tr.sq-row.open td{background:var(--sq-edge)}.sq-t tr[data-private] a{color:inherit}'
        . '.sq-t td.c-s{width:34%}.sq-ti{color:var(--sq-ink);font-weight:600;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}.sq-sub{display:block;font-size:.8rem;color:var(--sq-meta)}.sq-no{display:inline-block;line-height:1.15;color:var(--sq-ink)}.sq-no b{display:block}.c-n a{text-decoration:none}'
        . '.sq-t td.c-n{white-space:nowrap;min-width:11.5rem}.sq-t td.c-n .sq-tg{float:left}.sq-t td.c-d,.sq-t td.c-du,.sq-t td.c-bd{white-space:nowrap}.sq-pw{vertical-align:middle;margin-left:.2rem}'
        . '.sq-tg{width:30px;height:30px;border-radius:50%;border:1px solid var(--sq-brown);background:var(--sq-card);color:var(--sq-brown);display:inline-grid;place-items:center;padding:0;margin-right:.45rem;cursor:pointer}.sq-tg svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;transition:transform 150ms ease-out}.sq-tg[aria-expanded=true] svg{transform:rotate(180deg)}'
        . '.sq-t tr.sq-det td{background:var(--sq-card);padding:.6rem .9rem .8rem 2.6rem;border-top:0}.sq-det p{margin:.25rem 0}.sq-rq{font-weight:500}'
        . '.sq-t tr.sq-sec th{background:var(--sq-sec);text-align:left;padding:.35rem .6rem;font-weight:400;border-top:1px solid var(--sq-edge)}.sq-sec .hd{display:flex;align-items:center;justify-content:space-between;gap:.6rem}.sq-fold{background:none;border:0;padding:.2rem 0;font:inherit;color:var(--sq-ink);cursor:pointer;display:inline-flex;align-items:center;gap:.5rem;text-align:left;min-height:32px}.sq-fold b{font-weight:700}.sq-fold svg{flex:none;width:14px;height:14px;fill:none;stroke:var(--sq-brown);stroke-width:2.2;transition:transform 150ms}.sq-fold[aria-expanded=false] svg{transform:rotate(180deg)}.sq-t tr.sq-sec th a{color:var(--sq-brown);font-weight:600;white-space:nowrap;text-decoration:underline}'
        . '.sq-badge svg{width:26px;height:26px;vertical-align:middle}.sq-badge text{font:700 9px Inter,system-ui,sans-serif;text-anchor:middle;stroke:none}.sq-b1 svg{fill:var(--sq-red);stroke:var(--sq-red)}.sq-b1 text{fill:#F6F1E4}.sq-b2 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--sq-copper);stroke-width:2}.sq-b3 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--sq-blue);stroke-width:2}.sq-b4 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--sq-meta);stroke-width:2}.sq-b2 text,.sq-b3 text,.sq-b4 text{fill:var(--sq-ink)}'
        . '.sq-t td.c-m,.sq-t td.c-bm,.sq-t td.c-tg{display:none}.sq-hd{display:inline-flex;align-items:center;gap:.25rem}.sq-hd svg{width:13px;height:13px;fill:currentColor;vertical-align:middle}.sq-so{display:inline-grid;place-items:center;width:20px;height:20px;color:var(--sq-meta)}'
        . '.sq-hf{position:relative;display:inline-block}.sq-hf>summary{list-style:none;cursor:pointer;display:inline-grid;place-items:center;width:20px;height:20px;color:var(--sq-meta)}.sq-hf>summary::-webkit-details-marker{display:none}.sq-hf.on>summary{color:var(--sq-brown)}.sq-hf>form{position:absolute;z-index:5;top:100%;left:0;display:flex;gap:.4rem;align-items:center;background:var(--sq-card);border:1px solid var(--sq-edge);border-radius:.4rem;padding:.5rem;box-shadow:0 4px 14px rgba(0,0,0,.15);text-transform:none;font-weight:400}.sq-t th:nth-last-child(-n+3) .sq-hf>form{left:auto;right:0}'
        . '.sq-x{background:none;border:0;font-size:1.2rem;line-height:1;cursor:pointer;color:var(--sq-meta);min-width:30px;min-height:30px}.sq select,.sq input[type=date],.sq-hf input[type=text]{font:inherit;min-height:32px;border:1px solid #8D7E68;border-radius:.3rem;padding:.15rem .4rem;background:var(--sq-card);color:var(--sq-ink)}'
        . '.sq-fil{display:none}.sq-fil>summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;border:1px solid var(--sq-brown);border-radius:99px;padding:.3rem 1rem;min-height:40px;color:var(--sq-brown);font-weight:600}.sq-fil>summary::-webkit-details-marker{display:none}.sq-fil form{display:flex;flex-direction:column;gap:.5rem;margin-top:.4rem;padding:.6rem;background:var(--sq-card);border:1px solid var(--sq-edge);border-radius:.5rem}.sq-fil label{display:flex;flex-direction:column;font-size:.8rem;color:var(--sq-meta);gap:.15rem}'
        . '.sq-btn{display:inline-flex;align-items:center;gap:.3rem;border-radius:99px;border:1px solid var(--sq-brown);background:transparent;color:var(--sq-brown);padding:.3rem 1rem;min-height:34px;font:600 .82rem Inter,system-ui,sans-serif;text-decoration:none;cursor:pointer}.sq-btn.fill{background:var(--sq-brown);color:#E4DCC5}'
        . '.sq-cnt{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;margin-top:.6rem;font-size:.82rem;color:var(--sq-meta)}.sq-pgs{display:flex;gap:.3rem;align-items:center}.sq-pgs a,.sq-pgs span{padding:.15rem .55rem;border-radius:.4rem;color:inherit;text-decoration:none}.sq-pgs .cur{background:var(--sq-brown);color:#E4DCC5}.sq-empty{padding:1.4rem;text-align:center;background:var(--sq-card);border:1px solid var(--sq-edge)}'
        . '@media (max-width:767px){.sq-sts{gap:3px}.sq-sts .grp{display:grid;grid-template-columns:repeat(4,1fr);gap:3px;border:0;background:none;width:100%}.sq-sts a{border:1px solid var(--sq-edge);border-radius:.4rem;background:var(--sq-card);justify-content:center;padding:.35rem .3rem;font-size:.82rem}.sq-sts a.all{grid-column:1/-1}.sq-sts .rsg{margin:0;display:contents}.sq-sts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:3px}.sq-sts a{min-width:0;overflow:hidden}.sq-sts .grp{display:contents}'
        . '.sq-bar{justify-content:stretch}.sq-find{flex:1}.sq-find input{width:100%}.sq-fil{display:block}.sq-hf{display:none}'
        . '.sq-t,.sq-t tbody{display:block;background:none;border:0}.sq-t thead{display:none}.sq-t tr.sq-sec{display:block}.sq-t tr.sq-sec th{display:block;background:none;border:0;padding:.5rem .4rem}'
        . '.sq-t tr.sq-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto;column-gap:.55rem;align-items:start;background:var(--sq-card);border:1px solid var(--sq-edge);border-radius:.5rem;padding:.5rem .6rem;margin-bottom:3px}.sq-t td{border:0;padding:0}'
        . '.sq-t td.c-bm{display:block;grid-column:1;grid-row:1 / 3}.sq-t td.c-s{grid-column:2;grid-row:1;width:auto}.sq-t td.c-tg{display:block;grid-column:3;grid-row:1 / 3}.sq-t td.c-tg .sq-tg{margin:0;width:44px;height:44px}.sq-t td.c-n,.sq-t td.c-c,.sq-t td.c-a,.sq-t td.c-st,.sq-t td.c-d,.sq-t td.c-du,.sq-t td.c-bd{display:none}'
        . '.sq-t td.c-m{display:block;grid-column:2;grid-row:2;font-size:.78rem;color:var(--sq-meta)}.sq-t tr.sq-row.open{border-radius:.5rem .5rem 0 0;margin-bottom:0}.sq-t tr.sq-det{display:block;background:var(--sq-card);border:1px solid var(--sq-edge);border-top:0;border-radius:0 0 .5rem .5rem;margin-bottom:3px}.sq-t tr.sq-det td{display:block;padding:.2rem .7rem .7rem}'
        . '.sq-cnt{padding:0 .5rem}}*[hidden]{display:none!important}'
        . '.sq-ask,.sq-stop{display:flex;gap:.5rem;align-items:flex-start;margin:0 0 .6rem;font-size:.95rem;color:var(--sq-ink)}.sq-ask svg,.sq-stop svg,.sq-turn svg{width:18px;height:18px;flex:none;margin-top:2px;fill:none;stroke:var(--sq-brown);stroke-width:1.8;stroke-linecap:round}.sq-ask.ok svg{stroke:#3F6B3A}.sq-ask a,.sq-stop a,.sq-turn a{color:var(--sq-brown);font-weight:600;display:inline-block;padding:4px 0}'
        . '.sq-stop{background:var(--sq-card);border-left:4px solid #B7791F;border-radius:.5rem;padding:.6rem .9rem}.sq-turn{margin-right:auto;font-size:.88rem;color:var(--sq-meta)}.sq-turn summary{list-style:none;display:inline-flex;gap:.4rem;align-items:center;min-height:34px;cursor:pointer}.sq-turn summary::-webkit-details-marker{display:none}.sq-turn p{margin:0 0 .2rem}.sq-turn .po{display:none!important}.sq-rst{color:var(--sq-red);font-weight:600}.sq-stop a{display:inline;padding:0}.sq-turn .ch{width:14px;height:14px;margin:0;transition:transform 150ms ease-out}.sq-turn[open] .ch{transform:rotate(180deg)}'
        . '@media (min-width:768px){.sq-turn{display:flex;gap:.4rem;align-items:center}.sq-turn summary{pointer-events:none;min-height:0}.sq-turn p{margin:0}}@media (max-width:767px){.sq-turn{width:100%}.sq-turn .po{display:inline!important}.sq-turn .do{display:none}.sq-ask,.sq-stop{margin:0 .4rem .6rem}}</style>';

    // the top row: the queue's statuses, in 0184 §2's order, each with its count; Resolved set apart (22354)
    $c = $r['counts']; $allOpen = array_sum(array_intersect_key($c, array_flip(SupportQueue::LIST_OPEN)));
    $tab = fn (string $st, string $label, int $n, string $cls = '') => '<a class="' . $cls . '" href="' . $e($qs(['sq_st' => $st, 'sq_pg' => ''])) . '"' . ($stIn === $st || ($st === 'Pending' && $stIn === 'founder') ? ' aria-current="page"' : '') . ' data-sq-st="' . $e($st) . '">' . $e($label) . ' <b>' . $n . '</b></a>';
    $h .= '<div class="sq tv-bleed" data-sq-me="' . $e($me) . '" data-sq-view="' . ($one ? 'one' : 'all') . '" data-sq-filtered="' . ($filtered ? '1' : '0') . '">' . $wl['ask'] . '<nav class="sq-sts" aria-label="Statuses"><div class="grp">' . $tab('open', 'All open', $allOpen, 'all');
    foreach (SupportQueue::LIST_OPEN as $s) $h .= $tab($s, $s, $c[$s]);
    $h .= '</div><div class="grp rsg">' . $tab('Resolved', 'Resolved', $c['Resolved'], 'rs') . '</div></nav>' . $wl['stop'];

    // the bar: Find a ticket (number or subject), the order tag (phone), Filters (phone), Fold all
    $hidden = fn (array $skip) => implode('', array_map(fn ($k, $v) => in_array($k, $skip, true) || $v === '' || $v === null || $v === 0 ? '' : '<input type="hidden" name="' . $e($k) . '" value="' . $e((string) $v) . '">', array_keys(['sq_st' => $stIn] + $keep), ['sq_st' => $stIn === 'open' ? '' : $stIn] + $keep));
    $h .= '<div class="sq-bar">' . $wl['turn'] . '<form class="sq-find" method="get" action="' . $e($base) . '" role="search">' . $hidden(['sq_q']) . '<input type="search" name="sq_q" value="' . $e($f['q']) . '" placeholder="Find a ticket" aria-label="Find a ticket by its number or subject" autocomplete="off"></form>';
    if ($f['q'] !== '') $h .= '<a class="sq-tag" href="' . $e($qs(['sq_q' => '', 'sq_pg' => ''])) . '">Has <b>“' . $e($f['q']) . '”</b><span class="x" aria-label="Clear the search">×</span></a>';
    // a filter in force shows as its tag, whose × clears it (mockup list-filter: 'Assigned has "Project Manager"'; the old list's Clear, kept)
    $ftag = ['sq_cat' => ['Category is', $f['category']], 'sq_pri' => ['Priority is', $f['priority'] > 0 ? (SupportQueue::PRIORITIES[$f['priority']] ?? '') : ''], 'sq_ticket' => ['Ticket # has', $f['ticket']], 'sq_subject' => ['Subject has', $f['subject']],
        'sq_assigned' => ['Assigned has', $f['assigned']], 'sq_date' => ['Date on', $f['date']], 'sq_due' => ['Due on', $f['due']]];
    foreach ($ftag as $k => [$what, $v]) if ((string) $v !== '') $h .= '<a class="sq-tag" href="' . $e($qs([$k => '', 'sq_pg' => ''])) . '" data-sq-ftag="' . $e($k) . '">' . $e($what) . ' <b>“' . $e((string) $v) . '”</b><span class="x" aria-label="Clear this filter">×</span></a>';
    if (in_array($stIn, ['all', 'founder', 'Closed'], true)) $h .= '<a class="sq-tag" href="' . $e($qs(['sq_st' => '', 'sq_pg' => ''])) . '" data-sq-ftag="sq_st">Status <b>' . $e(['all' => 'Open and closed', 'founder' => 'Pending: waiting for Jason', 'Closed' => 'Closed'][$stIn]) . '</b><span class="x" aria-label="Back to All open">×</span></a>';
    if ($explicit) $h .= '<a class="sq-tag sq-otag" href="' . $e($qs(['sq_sort' => '', 'sq_dir' => '', 'sq_pg' => ''])) . '" data-sq-otag>Order: <b>' . $e($sorts[$f['sort']]) . ($f['dir'] === 'desc' ? ', reversed' : '') . '</b><span class="x" aria-label="Back to most urgent first">×</span></a>';
    $sel = fn (string $name, array $opts, $cur) => '<select name="' . $e($name) . '">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e((string) $k) . '"' . ((string) $k === (string) $cur ? ' selected' : '') . '>' . $e($v) . '</option>', array_keys($opts), $opts)) . '</select>';
    $statusOpts = ['open' => 'All open', 'founder' => 'Pending: waiting for Jason', 'Closed' => 'Closed', 'all' => 'Open and closed'] + array_combine(SupportQueue::LIST_OPEN, SupportQueue::LIST_OPEN) + ['Resolved' => 'Resolved'];
    $h .= '<details class="sq-fil"><summary data-sq-filters>Filters' . ($filtered ? ' (on)' : '') . '</summary><form method="get" action="' . $e($base) . '">'
        . '<label>Status' . $sel('sq_st', $statusOpts, $stIn) . '</label><label>Category' . $sel('sq_cat', ['' => 'Any'] + array_combine(SupportQueue::CATEGORIES, SupportQueue::CATEGORIES), $f['category']) . '</label>'
        . '<label>Priority' . $sel('sq_pri', ['0' => 'Any'] + SupportQueue::PRIORITIES, (string) $f['priority']) . '</label><label>Order' . $sel('sq_sort', ['badge' => 'Most urgent first', 'ticket' => 'Ticket #', 'subject' => 'Subject', 'category' => 'Category', 'assigned' => 'Assigned', 'date' => 'Date', 'due' => 'Due'], $f['sort']) . '</label>'
        . '<input type="hidden" name="sq_q" value="' . $e($f['q']) . '"><input type="hidden" name="sq_show" value="' . $show . '"><span><button class="sq-btn fill" type="submit">Apply</button> <button class="sq-btn" type="button" data-sq-close>Close</button></span></form></details>';
    if (!$one && $r['sections']) $h .= '<button class="sq-lnk" type="button" data-sq-foldall>Fold all</button>';
    $h .= '</div>';

    $narrowed = $f['q'] !== '' || $f['category'] !== '' || $f['priority'] > 0 || array_filter(array_intersect_key($f, array_flip(['ticket', 'subject', 'assigned', 'date', 'due'])), fn ($v) => $v !== '');
    if ($stIn === 'open' && $allOpen === 0 && !$narrowed) return $h . '<div class="sq-empty"><b>No open tickets</b><br>A new one shows here by itself.</div></div>';
    if ($matching === 0) {
        $meaning = ['Incoming' => 'A new ticket lands here. It leaves when an owner picks it up.', 'Diagnosing' => 'A ticket is here while its cause is found.', 'Evaluating' => 'A ticket is here while its tasks are set.', 'Resolving' => 'A ticket is here while its tasks are done.',
            'Escalated' => 'A ticket is here while a higher role decides.', 'Pending' => 'A ticket is here while it waits for one named thing: a reply, another ticket, an outside service or a date.', 'Verifying' => 'A ticket comes here when its tasks are done. Code tests it, then it is resolved, or it goes back with what is missing.',
            'Resolved' => 'A ticket is here for 3 days after it is fixed, in case it isn\'t. Then it closes.', 'Closed' => 'A ticket is here once it is done.'];
        $what = $one && $stIn !== 'founder' ? $stIn : '';
        $narrow = $f['q'] !== '' || $f['category'] !== '' || $f['priority'] > 0 || array_filter(array_intersect_key($f, array_flip(['ticket', 'subject', 'assigned', 'date', 'due'])), fn ($v) => $v !== '');
        if ($narrow) $h .= '<div class="sq-empty" role="status"><b>No ' . $e($what !== '' ? strtolower($what) : 'open') . ' ticket ' . ($f['q'] !== '' ? 'has “' . $e($f['q']) . '”' : 'fits the filter') . '.</b><br><a href="' . $e($qs(['sq_q' => '', 'sq_cat' => '', 'sq_pri' => '', 'sq_ticket' => '', 'sq_subject' => '', 'sq_assigned' => '', 'sq_date' => '', 'sq_due' => '', 'sq_pg' => ''])) . '">Clear the filter</a></div></div>';
        else $h .= '<div class="sq-empty" role="status"><b>Nothing is in ' . $e($stIn === 'founder' ? 'Pending for Jason' : $stIn) . '.</b><br>' . $e($meaning[$stIn] ?? '') . '</div></div>';
        return $h;
    }

    // the table: a heading for each status that holds rows, its first 5 on All open (See all opens it), sorted inside the status
    $arrow = fn (string $k) => $explicit && $f['sort'] === $k ? '<span class="ar" aria-hidden="true">' . ($f['dir'] === 'asc' ? '▲' : '▼') . '</span>' : '';
    $icoS = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4l-4 5h8zM12 20l-4-5h8z"/></svg>'; $icoF = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"/></svg>';
    $colF = function (string $k, string $label) use ($e, $f, $base, $hidden, $stIn, $statusOpts, $sel) {
        $fk = ['status' => 'sq_st', 'category' => 'sq_cat', 'badge' => 'sq_pri', 'ticket' => 'sq_ticket', 'subject' => 'sq_subject', 'assigned' => 'sq_assigned', 'date' => 'sq_date', 'due' => 'sq_due'][$k];
        if ($k === 'status') { $c = $sel('sq_st', $statusOpts, $stIn); $on = $stIn !== 'open'; }
        elseif ($k === 'category') { $c = $sel('sq_cat', ['' => 'Any'] + array_combine(SupportQueue::CATEGORIES, SupportQueue::CATEGORIES), $f['category']); $on = $f['category'] !== ''; }
        elseif ($k === 'badge') { $c = $sel('sq_pri', ['0' => 'Any'] + SupportQueue::PRIORITIES, (string) $f['priority']); $on = $f['priority'] > 0; }
        else { $dt = in_array($k, ['date', 'due'], true); $c = '<input type="' . ($dt ? 'date' : 'text') . '" name="' . $fk . '" value="' . $e((string) $f[$k]) . '" autocomplete="off" aria-label="' . $e($label) . ($dt ? ' on' : ' contains') . '">'; $on = (string) $f[$k] !== ''; }
        return '<details class="sq-hf' . ($on ? ' on' : '') . '"><summary title="Filter ' . $e(strtolower($label)) . '" aria-label="Filter ' . $e(strtolower($label)) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8z"/></svg></summary>'
            . '<form method="get" action="' . $e($base) . '">' . $hidden([$fk]) . $c . '<button class="sq-btn fill" type="submit">Apply</button><button class="sq-x" type="button" data-sq-close aria-label="Close">×</button></form></details>';
    };
    $th = function (string $k) use ($e, $f, $qs, $sorts, $arrow, $explicit, $icoS, $colF): string {
        if ($k === 'status') return '<th><span class="sq-hd">Status' . $colF('status', 'Status') . '</span></th>';   // Status has only its filter: the statuses always run in 0184 §2's order
        $next = $explicit && $f['sort'] === $k && $f['dir'] === 'asc' ? 'desc' : 'asc'; $href = $e($qs(['sq_sort' => $k, 'sq_dir' => $next, 'sq_pg' => '']));
        return '<th' . ($k === 'badge' ? ' class="c-b"' : '') . ' aria-sort="' . ($explicit && $f['sort'] === $k ? ($f['dir'] === 'asc' ? 'ascending' : 'descending') : 'none') . '"><span class="sq-hd"><a href="' . $href . '"' . ($k === 'badge' && !$explicit ? ' title="Inside each status: Critical first, then the highest tier, then the due date"' : '') . '>' . $e($sorts[$k]) . $arrow($k) . '</a>'
            . $colF($k, $sorts[$k]) . '<a class="sq-so" href="' . $href . '" title="Sort by ' . $e(strtolower($sorts[$k])) . ' inside each status" aria-label="Sort by ' . $e(strtolower($sorts[$k])) . '">' . $icoS . '</a></span></th>';
    };
    $chev = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg>';
    $h .= '<table class="sq-t"><thead><tr>' . $th('ticket') . $th('subject') . $th('category') . $th('assigned') . $th('status') . $th('date') . $th('due') . $th('badge') . '</tr></thead>';
    foreach ($r['sections'] as $s) {
        $st = (string) $s['status']; $split = SupportQueue::statusSplit($s['by'], $s['private']);
        $head = '<b>' . $e($st) . ' ' . (int) $s['total'] . '</b>' . ($split !== '' ? ': ' . $e($split) : '')
            . ($st === 'Escalated' && $viewer === 'pm' && (int) ($wlRaw['restart'] ?? 0) > 0 ? ' · <span class="sq-rst" data-sq-restart="' . (int) $wlRaw['restart'] . '">' . (int) $wlRaw['restart'] . ' to restart</span>' : '');   // build-notes: the PM's late steps, shown while folded
        $see = !$one && $s['total'] > count($s['rows']) ? '<a href="' . $e($qs(['sq_st' => $st, 'sq_pg' => ''])) . '">See all ' . (int) $s['total'] . '</a>' : '';
        $h .= '<tbody class="sq-grp" data-st="' . $e($st) . '" data-n="' . (int) $s['total'] . '" data-rows="' . count($s['rows']) . '"><tr class="sq-sec"><th colspan="9"><span class="hd">'
            . ($one ? '<span class="sq-fold">' . $head . '</span>' : '<button class="sq-fold" type="button" aria-expanded="true" title="Fold ' . $e($st) . '" data-sq-fold="' . $e($st) . '">' . $chev . '<span>' . $head . '</span></button>')
            . $see . '</span></th></tr>';
        foreach ($s['rows'] as $t) $h .= tv_support_status_row($t, $base, $pdo, $viewer);
        $h .= '</tbody>';
    }
    $h .= '</table>';

    $foot = $one ? (($pg - 1) * $show + 1) . '–' . min($matching, $pg * $show) . ' of ' . $matching . ($filtered ? ' that match' : '')
        : $r['shown'] . ' of ' . $matching . ' shown: the first 5 in each status';
    $h .= '<div class="sq-cnt"><span data-sq-foot data-shown="' . (int) $r['shown'] . '" data-total="' . (int) $matching . '">' . $e($foot) . '</span>';
    if ($one) {
        $showSel = '<select aria-label="Show per page" data-sq-show>' . implode('', array_map(fn ($n) => '<option value="' . $n . '"' . ($n === $show ? ' selected' : '') . ' data-href="' . $e($qs(['sq_show' => $n, 'sq_pg' => ''])) . '">' . $n . '</option>', [10, 25, 50, 100])) . '</select>';
        $pgl = fn (int $n, string $label, bool $on = true) => $on && $n !== $pg ? '<a href="' . $e($qs(['sq_pg' => $n > 1 ? $n : ''])) . '">' . $label . '</a>' : '<span' . ($n === $pg && ctype_digit($label) ? ' class="cur" aria-current="page"' : '') . '>' . $label . '</span>';
        $bar = $pgl(1, '«', $pg > 1) . $pgl(max(1, $pg - 1), '‹', $pg > 1);
        for ($i = max(1, $pg - 2); $i <= min($pages, $pg + 2); $i++) $bar .= $pgl($i, (string) $i);
        $h .= '<span>Show ' . $showSel . '</span><span class="sq-pgs">' . $bar . $pgl(min($pages, $pg + 1), '›', $pg < $pages) . $pgl($pages, '»', $pg < $pages) . '</span>';
    }
    $h .= '</div></div>' . tv_support_line_css() . tv_support_line_script();   // #2536: the rows' lines and wheels kept true without a reload (#2527's script)

    // folds per login on this device (status names only, 22414); a search or filter opens a section with a match while it is on (22425);
    // open in place, one at a time; Show N kept; Esc closes and focus goes back (C5); the list's address kept for the ticket page's Back (22415)
    $h .= '<script>(function(){var r=document.querySelector(".sq[data-sq-me]");if(!r)return;var K="tv-sq-fold:"+r.getAttribute("data-sq-me"),all=r.getAttribute("data-sq-view")==="all",fil=r.getAttribute("data-sq-filtered")==="1";'
        . 'try{sessionStorage.setItem("tv-sq-list",location.pathname+location.search);}catch(e){}'
        . 'function get(){try{var v=JSON.parse(localStorage.getItem(K)||"[]");return Array.isArray(v)?v.filter(function(s){return typeof s==="string"&&/^[A-Z][a-z]+$/.test(s);}):[];}catch(e){return[];}}'
        . 'function put(a){try{localStorage.setItem(K,JSON.stringify(a));}catch(e){}}'
        . 'function draw(){if(!all)return;var f=get(),groups=r.querySelectorAll(".sq-grp"),shown=0,folded=0;groups.forEach(function(g){var st=g.getAttribute("data-st"),b=g.querySelector("[data-sq-fold]"),on=f.indexOf(st)>-1&&T.indexOf(st)<0;'
        . 'g.querySelectorAll(".sq-row").forEach(function(x){x.hidden=on;});g.querySelectorAll(".sq-det").forEach(function(x){if(on)x.hidden=true;});if(b){b.setAttribute("aria-expanded",on?"false":"true");b.title=(on?"Unfold ":"Fold ")+st;}if(on)folded++;else shown+=+g.getAttribute("data-rows");});'
        . 'var ft=r.querySelector("[data-sq-foot]"),tot=ft.getAttribute("data-total");ft.textContent=fil?shown+" of "+tot+" shown."+(folded?" "+folded+(folded===1?" section is":" sections are")+" folded.":""):shown+" of "+tot+" shown: the first 5 in each "+(folded?"unfolded section":"status");'
        . 'var fa=r.querySelector("[data-sq-foldall]");if(fa)fa.textContent=folded===groups.length?"Unfold all":"Fold all";}'
        . 'r.addEventListener("click",function(ev){var b=ev.target.closest("[data-sq-fold]");if(b){var st=b.getAttribute("data-sq-fold"),f=get(),i=f.indexOf(st),j=T.indexOf(st);if(j>-1)T.splice(j,1);else{if(i>-1)f.splice(i,1);else f.push(st);put(f);}draw();return;}'
        . 'var fa=ev.target.closest("[data-sq-foldall]");if(fa){T=[];var sts=[].map.call(r.querySelectorAll("[data-sq-fold]"),function(x){return x.getAttribute("data-sq-fold");});put(fa.textContent==="Unfold all"?get().filter(function(s){return sts.indexOf(s)<0;}):get().filter(function(s){return sts.indexOf(s)<0;}).concat(sts));draw();return;}'
        . 'var c=ev.target.closest("[data-sq-close]");if(c){var d=c.closest("details");d.open=false;var s=d.querySelector("summary");if(s)s.focus();return;}'
        . 'var t=ev.target.closest(".sq-tg");if(!t)return;var row=t.closest("tr"),det=document.getElementById(t.getAttribute("aria-controls")),on=t.getAttribute("aria-expanded")!=="true";'
        . 'r.querySelectorAll(".sq-tg[aria-expanded=true]").forEach(function(o){o.setAttribute("aria-expanded","false");o.closest("tr").classList.remove("open");document.getElementById(o.getAttribute("aria-controls")).hidden=true;});'
        . 'if(on){r.querySelectorAll(".sq-tg[aria-controls=\\""+t.getAttribute("aria-controls")+"\\"]").forEach(function(o){o.setAttribute("aria-expanded","true");});row.classList.add("open");det.hidden=false;}});'
        . 'var fs=r.querySelector(".sq-find");if(fs)fs.addEventListener("submit",function(ev){var i=fs.querySelector("input[name=sq_q]");if(i.value.trim()===""){i.disabled=true;}});'   // empty + Enter clears the search, as the tag\'s × does
        . 'function closeHf(x){r.querySelectorAll("details[open]").forEach(function(d){if(d!==x)d.open=false;});}'
        . 'document.addEventListener("click",function(ev){closeHf(ev.target.closest?ev.target.closest("details"):null);});'
        . 'document.addEventListener("keydown",function(ev){if(ev.key!=="Escape")return;r.querySelectorAll("details[open]").forEach(function(d){d.open=false;var s=d.querySelector("summary");if(s)s.focus();});});'
        . 'var ot=r.querySelector("[data-sq-otag]");if(ot)ot.addEventListener("click",function(){try{sessionStorage.setItem("tv-sq-focus","filters");}catch(e){}});'
        . 'try{if(sessionStorage.getItem("tv-sq-focus")==="filters"){sessionStorage.removeItem("tv-sq-focus");var fsum=r.querySelector("[data-sq-filters]");if(fsum&&fsum.offsetParent)fsum.focus();}}catch(e){}'
        . 'var sh=r.querySelector("[data-sq-show]");if(sh){sh.addEventListener("change",function(){var o=sh.options[sh.selectedIndex];try{localStorage.setItem("tv-sq-show",o.value);}catch(e){}location.href=o.getAttribute("data-href");});'
        . 'try{var k=localStorage.getItem("tv-sq-show");if(k&&!/[?&]sq_show=/.test(location.search)&&k!==sh.value&&["10","25","50","100"].indexOf(k)>-1){var x=sh.querySelector("option[value=\\""+k+"\\"]");if(x)location.replace(x.getAttribute("data-href"));}}catch(e){}}'
        . 'var T=fil?[].map.call(r.querySelectorAll(".sq-grp"),function(g){return g.getAttribute("data-st");}):[];draw();})();</script>';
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
    } catch (Throwable $x) { error_log('support viewer: ' . $x->getMessage()); try { require_once __DIR__ . '/../lib/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'support-viewer-read', 'what' => 'The support queue could not tell who is reading its line', 'component' => 'support-queue', 'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the IT manager looks at tv_support_viewer (SupportRun::onFounderLogin, Access::staff); the line reads as for any staff meanwhile.']); } catch (Throwable $y) {} }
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
        . 'function sqPut(sel,id,f){document.querySelectorAll("["+sel+"=\\""+id+"\\"]").forEach(f);}'
        . 'function sqDraw(r){Object.keys(r||{}).forEach(function(id){var s=r[id];if(!s)return;'
        . 'sqPut("data-sq-line",id,function(x){x.textContent=s.line;x.setAttribute("data-sq-kind",s.kind);});'
        . 'sqPut("data-sq-over",id,function(x){x.textContent=" · "+s.over;x.hidden=!s.over;});'
        . 'sqPut("data-sq-late",id,function(x){x.textContent=s.late;x.hidden=!s.late;x.classList.toggle("on",/^Late/.test(s.late));});'
        . 'sqPut("data-sq-count",id,function(x){x.textContent=s.count;x.hidden=!s.count;});'
        . 'sqPut("data-sq-wheel",id,function(x){x.hidden=!s.running;});});}'
        . 'function running(){return !!document.querySelector("[data-sq-wheel]:not([hidden])");}'
        . 'function next(){clearTimeout(timer);if(document.hidden)return;timer=setTimeout(ask,fails?Math.min(300000,60000*Math.pow(2,fails)):(running()?15000:60000));}'
        . 'function ask(){var l=ids();if(busy||!l.length||document.hidden)return next();busy=true;'
        . '(tok?Promise.resolve(tok):fetch("/api/auth/session.php",{credentials:"include"}).then(function(x){return x.json()}).then(function(s){tok=s.csrf_token||"";return tok;})).then(function(t){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":t},body:JSON.stringify({act:"standing",ids:l})});})'
        . '.then(function(x){if(!x.ok){tok=null;throw new Error(x.status);}return x.json();}).then(function(j){sqDraw((j.data||j).standing);fails=0;}).catch(function(){fails++;}).then(function(){busy=false;next();});}'
        . 'document.addEventListener("visibilitychange",function(){if(!document.hidden)ask();else clearTimeout(timer);});'
        . 'window.TvLine={refresh:ask};next();})();</script>';
}

/**
 * #2536 (release 2b): the lines above the list (design #2487 v5: list-staff, list-jason, list-jason-two, list-jason-none, list-paused; build-notes.md).
 * From SupportQueue::waitingLines: 'ask' (above the statuses: what waits for this login's answer, with a link to each), 'stop' (under them: the queue is
 * paused, nothing starts), 'turn' (the bar's first item: Now and Next, folded to its count on a phone). A private ticket is its number only.
 */
function tv_support_waiting_lines(array $w, string $base): array
{
    $e = 'tv_w_e'; $out = ['ask' => '', 'stop' => '', 'turn' => ''];
    $info = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/></svg>';
    $ok = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.6 2.6L16 9.5"/></svg>';
    $clock = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
    if (empty($w['ok'])) { $out['ask'] = '<p class="sq-ask" role="status">' . $info . '<span>What waits couldn\'t be read just now, so no line is shown rather than a wrong one. The list below is current. Reload in a minute.</span></p>'; return $out; }
    $lk = fn (array $r) => '<a href="' . $e($base . '/' . (int) $r['id']) . '"' . ($r['title'] === '' ? ' data-private="1"' : '') . '>' . $e($r['title'] !== '' ? $r['title'] : $r['no']) . '</a>';
    $and = function (array $l): string { $last = array_pop($l); return $l ? implode(', ', $l) . ' and ' . $last : (string) $last; };
    if (!empty($w['mine'])) {
        $a = $w['asks'];
        $out['ask'] = !$a ? '<p class="sq-ask ok" data-sq-ask="0">' . $ok . '<span><b>Nothing waits for your answer.</b></span></p>'
            : '<p class="sq-ask" data-sq-ask="' . count($a) . '">' . $info . '<span><b>' . (count($a) > 1 ? count($a) . ' tickets wait' : '1 ticket waits') . ' for your answer:</b> ' . $and(array_map($lk, array_slice($a, 0, 5))) . (count($a) > 5 ? ', and ' . (count($a) - 5) . ' more in the list' : '') . '</span></p>';
    }
    if ((string) $w['paused'] !== '') {
        $first = $w['next'] ? ' First when it starts again: “' . $lk($w['next']) . '”.' : '';
        $out['stop'] = '<p class="sq-stop" role="status" data-sq-paused>' . $info . '<span><b>The queue is paused. No task starts until a release switches it on.</b> ' . $e(ucfirst(rtrim((string) preg_replace('/ No ticket has a turn;.*$/u', '', (string) $w['paused'])))) . ' Next: the Project Manager or Jason directs it, and a release starts it.' . $first . ' You can still create, read, answer and reply.</span></p>';
        return $out;
    }
    $now = $w['now']; $next = $w['next'];
    if (!$now && !$next) return $out;
    $sum = ($now ? (count($now) === 1 ? '1 ticket is running' : count($now) . ' tickets are running') : 'Nothing is running') . ($next ? ', 1 is next' : '');
    $line = ($now ? 'Now: ' . $and(array_map($lk, $now)) . '.' : 'Nothing is running now.') . ($next ? ' Next: ' . $lk($next) . ($next['who'] !== '' ? ', waiting for ' . $e($next['who'] === ($w['me'] ?? '-') ? 'you' : $next['who']) : '') . '.' : '');
    $out['turn'] = '<details class="sq-turn" data-sq-turn open><summary>' . $clock . '<span class="po">' . $e($sum) . '</span><span class="do">One at a time.</span><svg class="ch po" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary><p>' . $line . '</p></details><script>(function(){var d=document.querySelector("[data-sq-turn]");if(d&&window.matchMedia&&matchMedia("(max-width:767px)").matches)d.open=false;})();</script>';   // folded to its count on a phone (list-staff-390)
    return $out;
}
