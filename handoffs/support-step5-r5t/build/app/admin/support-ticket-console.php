<?php
// app/admin/support-ticket-console.php — the support ticket page (/admin/dashboard/support/<id>; support queue step 5, r3; decisions/0184;
// design/support-queue-mockup.html v3; handoffs/support-step5-plan.md). Jason's wireframe layout: a Details panel on the left, and on the right the
// Status and Priority controls, the Request, the Resolution tasks, the buttons and the Activity & response thread. Each panel folds. Every status
// change goes through SupportQueue::apply() (the one writer; the Status control only chooses an event and says why); Save changes subject, category,
// area and priority. r4a: Diagnostic, Escalate, add task / task done and Mark Done are live where the engine would take them and greyed with the reason where not (R23, never hidden); Respond is r4b. No command strip: the
// wireframe's own layout governs ("Suggest a change to 0129", plan). No browser dialogs (R24); times in the viewer's zone (R27).
declare(strict_types=1);

require_once __DIR__ . '/../lib/SupportQueue.php';
require_once __DIR__ . '/../lib/SupportRun.php';
require_once __DIR__ . '/support-console.php';

/** The ticket page's body for one ticket (the frame is drawn by website/admin/support-ticket.php). */
function tv_support_ticket_page(PDO $pdo, array $t, string $csrfNote = ''): string
{
    $e = 'tv_w_e'; $id = (int) $t['id']; $no = (string) $t['ticket_no']; $back = '/admin/dashboard/support';
    // R27: the moment goes out as ISO and js/tv-time.js writes it in the viewer's zone, labelled; data-tv-short gives v3's "12/17/26 4:05 PM MST" (the server's text is only the no-script fallback, never a fixed zone)
    $time = fn (string $at, string $fmt = 'n/j/y g:i A') => '<time datetime="' . $e(gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($at . ' UTC'))) . '" data-tv-time' . ($fmt === 'n/j/y' ? '' : ' data-tv-short') . '>' . $e(gmdate($fmt, (int) strtotime($at . ' UTC'))) . '</time>';
    $badge = tv_support_badge((int) $t['priority'], (int) $t['tier']);
    $b = SupportQueue::badge((int) $t['priority'], (int) $t['tier']);
    $stat = (string) $t['status'] . ((string) $t['status'] === 'Pending' && (string) $t['pending_kind'] !== '' ? ' · ' . (SupportQueue::PENDING[$t['pending_kind']] ?? '') : '');
    $who = (string) $t['assigned'] !== '' ? (string) $t['assigned'] : 'Unassigned';
    $tasks = $pdo->prepare('SELECT * FROM support_tasks WHERE ticket_id = ? ORDER BY id'); $tasks->execute([$id]); $tasks = $tasks->fetchAll(PDO::FETCH_ASSOC);
    $done = count(array_filter($tasks, fn ($x) => $x['status'] === 'Done'));
    $thread = array_reverse(SupportQueue::thread($pdo, $id));
    $moves = SupportQueue::moves($t);
    $areas = array_combine(SupportQueue::areas(), array_map('tv_support_area', SupportQueue::areas()));
    $sel = function (string $f, array $opts, $cur, string $cls = '') use ($e) { return '<select data-f="' . $e($f) . '" class="' . $cls . '">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e((string) $k) . '"' . ((string) $k === (string) $cur ? ' selected' : '') . '>' . $e((string) $v) . '</option>', array_keys($opts), $opts)) . '</select>'; };
    $tgl = '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    $chev = '<span class="ch"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></span>';
    $off = fn (string $why) => ' disabled title="' . $e($why) . '"';
    $dgWhy = SupportQueue::diagnoseWhy($t); $esWhy = SupportQueue::escalateWhy($t); $tkWhy = SupportQueue::taskWhy($t); $mdWhy = SupportQueue::markDoneWhy($pdo, $t); $rpWhy = SupportQueue::replyWhy($t);
    // r4a's buttons: each is live when the engine would take it, and greyed with the reason when not (R23: never hidden)
    $act = fn (string $st, string $label, string $why, string $cls = '') => '<button class="st-b' . $cls . '" type="button" data-st="' . $st . '"' . ($why !== '' ? $off($why) : '') . '>' . $label . '</button>';
    $mi = fn (string $st, string $label, string $why) => '<button type="button" data-st="' . $st . '"' . ($why !== '' ? $off($why) : '') . '>' . $label . '</button>';

    $css = '<style>'
        . '.st{--st-card:var(--tv-card,#F6F1E4);--st-sec:var(--tv-sec,#EDE6D5);--st-edge:var(--tv-line,#DBD2BA);--st-ink:var(--tv-ink,#2A1D14);--st-meta:var(--tv-meta,#5E4F3C);--st-brown:#92400E;--st-red:#a62b2b;--st-copper:#C85A17;--st-blue:#3B5A6B}.st *{box-sizing:border-box}'
        . '.st svg.i{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex:none;vertical-align:middle}'
        . '.st-ttl{display:flex;align-items:center;gap:.7rem;margin:0 0 .8rem}.st-ttl h1{font-size:1.6rem;text-transform:uppercase;margin:0}.st-ttl a{color:var(--st-ink);display:grid;place-items:center}.st-ttl svg.i{width:28px;height:28px;stroke-width:2.4}'
        . '.st-t{display:grid;grid-template-columns:minmax(0,420px) minmax(0,1fr);gap:1.6rem;align-items:start}'
        . '.st details.blk{border:1px solid var(--st-edge);background:var(--st-card);margin-bottom:.7rem}.st details.blk>summary{list-style:none;cursor:pointer;background:var(--st-edge);padding:.45rem .7rem;font-weight:700;text-transform:uppercase;font-size:.82rem;display:flex;align-items:center;gap:.5rem}'
        . '.st details.blk>summary::-webkit-details-marker{display:none}.st summary .ch{order:99;display:inline-grid;transition:transform 150ms ease-out}.st details[open]>summary .ch{transform:rotate(180deg)}.st summary .sp{flex:1}'
        . '.st table.sum{width:100%;border-collapse:collapse}.st table.sum th{background:var(--st-edge);text-align:right;text-transform:uppercase;font-size:.78rem;font-weight:600;padding:.4rem .7rem;width:36%;white-space:nowrap}.st table.sum td{padding:.4rem .7rem;border:1px solid var(--st-edge)}.st table.sum select{width:100%;font:inherit}'
        . '.st-top{display:flex;gap:.5rem;align-items:center;margin-bottom:.6rem;flex-wrap:wrap}.st-top .sp{flex:1}'
        . '.st-dd{display:inline-flex;align-items:stretch;border:1px solid #8D7E68;border-radius:.3rem;overflow:hidden;background:var(--st-card)}.st-dd label{background:var(--st-brown);color:#E4DCC5;padding:.3rem .5rem;text-transform:uppercase;font-size:.8rem;display:flex;align-items:center}.st-dd select{font:inherit;border:0;background:var(--st-card);color:var(--st-ink);padding:.3rem .5rem;max-width:16rem;min-height:34px}'
        . '.st-b{display:inline-flex;align-items:center;gap:.3rem;border-radius:99px;border:1px solid var(--st-brown);background:transparent;color:var(--st-brown);padding:.35rem 1.1rem;min-height:34px;font:600 .82rem Inter,system-ui,sans-serif;text-transform:uppercase;cursor:pointer;text-decoration:none}.st-b.fill{background:var(--st-brown);color:#E4DCC5}.st-b[disabled]{opacity:.5;cursor:not-allowed}'
        . '.st-req{padding:.7rem}.st-req p{margin:.2rem 0}.st-req input{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:34px}'
        . '.st table.g{width:100%;border-collapse:collapse}.st table.g th{background:var(--st-sec);text-align:left;font-weight:600;font-size:.8rem;padding:.35rem .6rem;white-space:nowrap}.st table.g td{padding:.35rem .6rem;border-top:1px solid var(--st-edge);vertical-align:middle}'
        . '.st .ts{color:var(--st-meta);white-space:nowrap}.st .chip{display:inline-block;border:1px solid var(--st-edge);background:var(--st-card);border-radius:99px;padding:.05rem .55rem;font-size:.75rem;white-space:nowrap}'
        . '.st-acts{display:flex;gap:.6rem;justify-content:flex-end;margin:0 0 .7rem;flex-wrap:wrap}.st-mvp{margin:0 0 .7rem;padding:.7rem;background:var(--st-card);border:1px solid var(--st-edge);display:none}.st-mvp.on{display:block}.st-rp{margin:0 0 .7rem;padding:.7rem;background:var(--st-card);border:1px solid var(--st-edge);border-radius:.5rem}.st-rp[hidden],.st-rpbg{display:none}.st-rp .st-rph,.st-rp .row{display:flex;gap:.5rem;align-items:center}.st-rp .sp{flex:1}.st-rp textarea{width:100%;box-sizing:border-box;margin:.5rem 0;font:inherit}.st-rp .st-rpto{margin:.3rem 0;font-size:.82rem}.st-rp .st-x{background:none;border:0;font-size:1.4rem;line-height:1;min-width:44px;min-height:44px;cursor:pointer;color:inherit}.st .vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}'
        . '.st-mvp label{display:block;font-size:.8rem;color:var(--st-meta);margin:.4rem 0 .15rem}.st-mvp input,.st-mvp select{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:34px}.st-mvp .row{display:flex;gap:.5rem;margin-top:.6rem}'
        . '.st-shall{background:none;border:0;color:var(--st-brown);text-decoration:underline;cursor:pointer;padding:.4rem .6rem;font:inherit}.st .hid{display:none}'
        . '.st-badge svg{width:26px;height:26px;vertical-align:middle}'
        . '.sq-badge svg{width:26px;height:26px;vertical-align:middle}.sq-badge text{font:700 9px Inter,system-ui,sans-serif;text-anchor:middle;stroke:none}.sq-b1 svg{fill:var(--st-red);stroke:var(--st-red)}.sq-b1 text{fill:#F6F1E4}.sq-b2 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--st-copper);stroke-width:2}.sq-b3 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--st-blue);stroke-width:2}.sq-b4 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--st-meta);stroke-width:2}.sq-b2 text,.sq-b3 text,.sq-b4 text{fill:var(--st-ink)}'
 . '.st-ic{background:none;border:0;color:var(--st-brown);display:inline-grid;place-items:center;width:30px;height:30px;border-radius:50%;cursor:pointer;padding:0;flex:none}.st-ic svg.i{width:16px;height:16px}'
        . '.st-sj{display:flex;align-items:center;gap:.4rem;min-width:0;flex:1 1 auto}.st-sj .t{min-width:0;white-space:normal;overflow-wrap:anywhere}.st-sj input{flex:1;min-width:0;font:400 .9rem Inter,system-ui,sans-serif;border:1px solid #8D7E68;border-radius:.3rem;padding:.2rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:30px}.st-sj [hidden]{display:none}'
        . '.st table.g td.ck,.st table.g th.ck{width:34px;padding-right:0}.st table.g td.ag{min-width:8.5rem;max-width:28rem;white-space:normal;overflow-wrap:anywhere}.st table.g td.stt{white-space:nowrap}.st table.g .tn{display:block}'
        . '.st .tg{width:26px;height:26px;border-radius:50%;border:1px solid var(--st-brown);background:var(--st-card);color:var(--st-brown);display:inline-grid;place-items:center;padding:0;cursor:pointer}.st .tg svg.i{width:16px;height:16px;transition:transform 150ms ease-out}.st .tg[aria-expanded=true] svg{transform:rotate(180deg)}'
        . '.st table.g tr.tdet td{background:var(--st-sec);padding:.5rem .9rem .6rem 3.4rem;font-size:.86rem}.st .tdet p{margin:.15rem 0}.st table.g tr[hidden]{display:none}'
        . '.st details.grp{border-top:1px solid var(--st-edge)}.st details.grp>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:.5rem;padding:.4rem .7rem;font-weight:600;font-size:.82rem;background:var(--st-sec)}.st details.grp>summary::-webkit-details-marker{display:none}.st .cnt2{font-weight:400;color:var(--st-meta)}'
        . '.st .rel ul{list-style:none;margin:0;padding:0}.st .rel li{display:grid;grid-template-columns:auto auto minmax(0,1fr) auto;gap:.1rem .5rem;align-items:center;padding:.4rem .7rem;border-top:1px solid var(--st-edge)}.st .rel li input{margin:0;width:18px;height:18px}.st .rel li .sq-badge svg{width:22px;height:22px}'
        . '.st .rel li .rn{min-width:0;overflow:hidden}.st .rel li .rn a{font-weight:600;font-size:.8rem;display:block;white-space:nowrap;color:var(--st-ink)}.st .rel li .rs{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.82rem}.st .rel li.merged .rs{text-decoration:line-through;color:var(--st-meta)}.st .rel .why{grid-column:3 / 5;font-size:.75rem;color:var(--st-meta)}.st .rel .why button{background:none;border:0;color:var(--st-brown);text-decoration:underline;cursor:pointer;font:inherit;padding:0 .3rem}.st .rel .none{padding:.6rem .7rem;margin:0;font-size:.82rem;color:var(--st-meta)}'
        . '.st-rb{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;padding:.5rem .7rem;border-top:1px solid var(--st-edge);background:var(--st-sec)}.st-rb[hidden]{display:none}.st-rb .sel{font-size:.8rem;color:var(--st-meta);flex-basis:100%}.st-rb .st-b{padding:.25rem .8rem;min-height:30px;font-size:.75rem}.st-rb .mo2{display:none}'
        . '.st .st-tm{padding:.35rem .6rem}.st .st-tm[hidden]{display:none}.st .more{position:relative}.st .more>summary{list-style:none;cursor:pointer}.st .more>summary::-webkit-details-marker{display:none}.st .more .menu{position:absolute;right:0;top:110%;background:var(--st-card);border:1px solid var(--st-edge);z-index:12;min-width:14rem;display:flex;flex-direction:column}.st .more .menu button{background:none;border:0;text-align:left;padding:.55rem .8rem;font:inherit;cursor:pointer;min-height:44px;color:var(--st-ink)}'
        . '.st-rf{padding:.6rem .7rem;border-top:1px solid var(--st-edge);background:var(--st-card)}.st-rf[hidden]{display:none}.st-rf label{display:block;font-size:.8rem;color:var(--st-meta);margin:.3rem 0 .15rem}.st-rf input,.st-rf select{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:34px}.st-rf .row{display:flex;gap:.5rem;margin-top:.5rem}'
        . '.st .undo{padding:.4rem .7rem;font-size:.8rem;border-top:1px solid var(--st-edge);background:var(--st-card)}.st .undo[hidden]{display:none}'
        . '.st-mh,.st-mtop,.st-sbar{display:none}'
        . '@media (max-width:767px){.st-ttl{display:none}.st-t{display:flex;flex-direction:column;gap:3px;clear:both;width:100%}.st-t>.r{display:contents}.st-t>.l{order:6;width:100%}'
        . '.st-mh{display:flex;align-items:center;gap:.5rem;padding:.3rem .5rem;order:0;min-width:0;width:100%;max-width:100%}.st-mh>*{flex:none}.st-mh a{color:var(--st-ink);display:grid;place-items:center}.st-mh svg.i{width:22px;height:22px;stroke-width:2.3}.st-mh b{flex:1 1 auto;min-width:0;font-size:.9rem;white-space:normal;overflow-wrap:anywhere}.st-mh .chip{max-width:9rem;overflow:hidden;text-overflow:ellipsis}'
        . '.st-mtop{display:flex;gap:.4rem;order:1;padding:.2rem 3px}.st-mtop .st-b{flex:1;justify-content:center}.st-acts{display:none}.st-top .st-b,.st-top .sp,.st-top .st-dd.stat{display:none}.st-top{order:1;padding:0 3px;margin:0}.st-mvp{order:1;margin:0 3px}.r>.rq-b{order:2}.r>.tk-b{order:3}.r>.th-b{order:4}'
        . '.st details.blk{border-radius:.5rem;overflow:hidden;margin-bottom:0;width:100%;align-self:stretch}'
        . '.st table.sum tr{display:grid;grid-template-columns:6.5rem 1fr;border-bottom:1px solid var(--st-edge)}.st table.sum,.st table.sum tbody{display:block}.st table.sum th{width:auto;text-align:left}.st table.sum td{border:0}'
        . '.st table.g tr.trow{display:grid;grid-template-columns:auto minmax(0,1fr) auto auto;gap:0 .5rem;align-items:center;padding:.5rem .6rem;border-top:1px solid var(--st-edge)}.st table.g tr.trow .ts,.st table.g tr.trow .dash,.st table.g tr.trow td.ag{display:none}.st table.g .tn{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.st table.g tr.tdet{display:block}.st table.g tr.tdet[hidden]{display:none}.st table.g tr.tdet td{display:block;padding:.3rem .8rem .6rem 2.4rem}.st table.g tr.trow td.ck{width:auto}.st table.g td.ag{min-width:0}'
        . '.st table.g tr.hrow td.ts,.st table.g tr.hrow td.ag{display:block;font-size:.75rem}.st-rb .x3{display:none}.st-rb .mo2{display:inline-flex}'
        . '.st table.g,.st table.g tbody{display:block}.st table.g thead{display:none}.st table.g tr{display:grid;grid-template-columns:1fr;padding:.5rem .6rem;border-top:1px solid var(--st-edge)}.st table.g td{border:0;padding:0}'
        . '.st-sbar{display:flex;position:fixed;left:0;right:0;bottom:0;gap:.5rem;padding:.5rem .7rem;background:var(--st-sec);border-top:1px solid var(--st-edge);z-index:9}.st-sbar .st-b{flex:1;justify-content:center}.st-rp{position:fixed;left:0;right:0;bottom:0;z-index:60;margin:0;border-radius:.75rem .75rem 0 0;max-height:85vh;overflow:auto;box-shadow:0 -6px 24px rgba(0,0,0,.28);padding:.8rem .8rem 1rem}.st-rpbg:not([hidden]){display:block;position:fixed;inset:0;z-index:59;background:rgba(0,0,0,.4)}}'
        . '.st .st-shall{display:none}.st .st-shall[hidden]{display:none!important}.st #st-thread:not(.all) tr.hrow.x3{display:none}.st .latest{display:none}.st-sbar .more{position:relative;flex:none}.st-sbar .more>summary{min-width:48px;justify-content:center}.st-sbar .more .menu{top:auto;bottom:110%}'
        . '@media (min-width:768px){.st-mvp .only-m{display:none}.st .st-shall.d{display:inline-block}}'
        . '@media (max-width:767px){.st .st-shall.m{display:inline-block}.st #st-thread:not(.all) tr.hrow.x1{display:none}.st .latest{display:block;font-weight:400;text-transform:none;font-size:.8rem;color:var(--st-meta);flex-basis:100%;order:100;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.st details[open] .latest{display:none}.st details.th-b>summary{flex-wrap:wrap}.st-sbar .st-b,.st-sbar .more>summary{min-height:44px}}</style>';

    $h = $css . '<div class="st tv-bleed" id="st" data-id="' . $id . '" data-no="' . $e($no) . '">'
        . '<div class="st-ttl"><a href="' . $e($back) . '" title="Back to the queue" aria-label="Back to the queue"><svg class="i" viewBox="0 0 24 24"><path d="M20 12H5M11 5l-7 7 7 7"/></svg></a><h1>Support ticket</h1></div>'
        . '<div class="st-t"><div class="st-mh"><a href="' . $e($back) . '" aria-label="Back to the queue"><svg class="i" viewBox="0 0 24 24"><path d="M20 12H5M11 5l-7 7 7 7"/></svg></a><b>' . $e($no) . '</b>' . $badge . '<span class="chip">' . $e($stat) . '</span></div>'
        . '<div class="st-mtop"><button class="st-b fill" type="button" data-st="mvopen"' . ($moves ? '' : $off('No status change is open from ' . $stat)) . '>Change status</button>' . $act('diag', 'Diagnostic', $dgWhy) . '</div>';

    // Related tickets (r3b): Linked, Same Area, Same Category; each row one line (checkbox, badge, ticket # as the link, subject, status chip); ticking offers Merge, Link, Add the same task
    $rel = SupportQueue::related($pdo, $id); $relIds = [];
    $relHtml = '';
    foreach ($rel as $gname => $grows) {
        $li = '';
        foreach ($grows as $r) {
            $rid = (int) $r['id']; $relIds[$rid] = true; $mg = !empty($r['merged']);
            $li .= '<li' . ($mg ? ' class="merged"' : '') . ' data-rid="' . $rid . '"><input type="checkbox"' . ($mg ? ' disabled title="Already merged into this ticket (Undo is on its line)" aria-label="' . $e((string) $r['ticket_no']) . ' is already merged"' : ' data-r value="' . $rid . '" aria-label="Select ' . $e((string) $r['ticket_no']) . '"') . '>'
                . tv_support_badge((int) $r['priority'], (int) $r['tier'])
                . '<span class="rn"><a href="' . $e($back . '/' . $rid) . '">' . $e((string) $r['ticket_no']) . '</a><span class="rs">' . $e((string) $r['subject']) . '</span></span><span class="chip">' . ($mg ? 'Merged' : $e((string) $r['status'])) . '</span>'
                . ((string) $r['why'] !== '' ? '<span class="why">' . $e((string) $r['why']) . ($mg ? ' <button type="button" data-undo="' . $rid . '">Undo</button>' : '') . '</span>' : '') . '</li>';
        }
        $relHtml .= '<details class="grp"' . ($gname === 'Linked' ? ' open' : '') . '><summary>' . $e($gname) . ' <span class="cnt2">(' . count($grows) . ')</span><span class="sp"></span>' . $chev . '</summary><ul>' . $li . '</ul></details>';
    }
    $relBlock = '<div class="rel" id="st-relw"><details class="blk" id="st-rel" open><summary>Related tickets <span class="cnt2">(' . count($relIds) . ')</span><span class="sp"></span>' . $chev . '</summary>'
        . ($relHtml !== '' ? $relHtml : '<p class="none">No related tickets: none are linked, and no other open ticket shares its area or category.</p>')
        . '<div class="st-rb" id="st-rbar" hidden><span class="sel" id="st-rsel">0 selected</span><button class="st-b fill" type="button" data-ract="merge">Merge into this ticket</button><button class="st-b x3" type="button" data-ract="link">Link</button><button class="st-b x3" type="button" data-ract="task">Add the same task to all</button>'
        . '<details class="more mo2"><summary class="st-b" aria-label="More: Link, Add the same task to all"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg></summary><div class="menu"><button type="button" data-ract="link">Link</button><button type="button" data-ract="task">Add the same task to all</button></div></details></div>'
        . '<div class="st-rf" id="st-rf" hidden><div data-rneed="link"><label for="rf-reason">Why (kept on both tickets)</label><input id="rf-reason" autocomplete="off" data-spell><label for="rf-how">How</label><select id="rf-how" data-rf="how"><option value="wait">This ticket waits on it (tick one)</option><option value="group">Link them with this ticket as a group</option></select></div>'
        . '<div data-rneed="task" hidden><label for="rf-task">The task, as it will read on each ticket</label><input id="rf-task" data-rf="task" autocomplete="off" data-spell></div>'
        . '<p class="ak-note" data-st-rel hidden></p><div class="row"><button class="st-b fill" type="button" data-st="rapply">Apply</button><button class="st-b" type="button" data-st="rcancel">Cancel</button></div></div>'
        . '<div class="undo" id="st-rundo" hidden><span id="st-rmsg"></span> <button class="st-b" type="button" id="st-rundob">Undo</button></div></details></div>';

    // the left column: Details (open on desktop, folded on the phone by the script), then Related tickets
    $h .= '<div class="l"><details class="blk" id="st-sum" open><summary>Details<span class="sp"></span>' . $chev . '</summary><table class="sum"><tbody>'
        . '<tr><th>Ticket #</th><td>' . $e($no) . '</td></tr><tr><th>Sent by</th><td>' . $e((string) $t['sent_by'] !== '' ? (string) $t['sent_by'] : 'Unknown') . '</td></tr><tr><th>Channel</th><td>' . $e((string) $t['channel']) . '</td></tr>'
        . '<tr><th>Category</th><td>' . $sel('category', array_combine(SupportQueue::CATEGORIES, SupportQueue::CATEGORIES), $t['category']) . '</td></tr><tr><th>Area</th><td>' . $sel('area', $areas, $t['area']) . '</td></tr>'
        . '<tr><th>Assigned</th><td>' . $e($who) . '</td></tr><tr><th>Status</th><td>' . $e($stat) . ((string) $t['pending_detail'] !== '' ? '<br><small>' . $e((string) $t['pending_detail']) . '</small>' : '') . '</td></tr>'
        . '<tr><th>Date</th><td>' . $time((string) $t['at'], 'n/j/y') . '</td></tr><tr><th>Due</th><td>' . $time((string) $t['due_at'], 'n/j/y') . '</td></tr><tr><th>Priority</th><td>' . $e($b['label']) . '</td></tr>'
        . '</tbody></table></details>' . $relBlock . '</div>';

    // the right column
    $mopts = '<option value="">' . $e($stat) . ' (now)</option>';
    foreach ($moves as $ev => [$lbl]) $mopts .= '<option value="' . $e($ev) . '">' . $e($lbl) . '</option>';
    $h .= '<div class="r"><div class="st-top">' . $act('diag', 'Diagnostic', $dgWhy) . $act('esc', 'Escalate', $esWhy) . '<span class="sp"></span>'
        . '<span class="st-dd stat"><label for="st-status">Status</label><select id="st-status" data-st="status"' . ($moves ? '' : $off('No status change is open from ' . $stat)) . '>' . $mopts . '</select></span>'
        . '<span class="st-dd"><label for="st-pri">Priority</label>' . str_replace('data-f="priority" class=""', 'id="st-pri" data-f="priority"', $sel('priority', SupportQueue::PRIORITIES, (string) $t['priority'])) . '</span></div>'
        // the move panel: what the engine wants besides the reason (only for the event chosen)
        . '<div class="st-mvp" id="st-mvp" role="group" aria-label="Change status"><span class="only-m"><label for="st-status-m">Move to</label><select id="st-status-m" data-st="status-m">' . $mopts . '</select></span>'
        . '<div data-need="owner" hidden><label for="mv-owner">Who has it</label><input id="mv-owner" data-mv="owner" autocomplete="off"></div>'
        . '<div data-need="cite" hidden><label for="mv-cite">What it duplicates, or where it is already set (a ticket # or a decision)</label><input id="mv-cite" data-mv="cite" autocomplete="off"></div>'
        . '<div data-need="kind" hidden><label for="mv-kind">Waiting on</label><select id="mv-kind" data-mv="kind">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e($k) . '">' . $e($v) . '</option>', array_keys(SupportQueue::PENDING), SupportQueue::PENDING)) . '</select></div>'
        . '<div data-need="detail" hidden><label for="mv-detail">What, and from whom (or the ticket #, or the date)</label><input id="mv-detail" data-mv="detail" autocomplete="off"></div>'
        . '<div data-need="until" hidden><label for="mv-until">The date it resumes (YYYY-MM-DD)</label><input id="mv-until" data-mv="until" inputmode="numeric" placeholder="2026-12-30"></div>'
        . '<label for="mv-reason">Why (kept on the thread)</label><input id="mv-reason" data-mv="reason" autocomplete="off" data-spell>'
        . '<p class="ak-note" data-st-status hidden></p><div class="row"><button class="st-b fill" type="button" data-st="apply">Apply</button><button class="st-b" type="button" data-st="cancel">Cancel</button></div></div>';

    $h .= '<details class="blk rq-b" id="st-req" open><summary><span class="st-sj"><span class="t" id="st-sjt">Subject: ' . $e((string) $t['subject']) . '</span><input id="st-subj" data-f="subject" value="' . $e((string) $t['subject']) . '" aria-label="Subject" data-spell hidden></span>'
        . '<button class="st-ic" type="button" data-st="sjedit" title="Edit the subject" aria-label="Edit the subject"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg></button>' . $chev . '</summary><div class="st-req"><p>' . $e((string) $t['sent_by'] !== '' ? (string) $t['sent_by'] : 'Unknown') . ' · ' . $e((string) $t['channel']) . ' · ' . $time((string) $t['at'], 'n/j/y') . '</p>'
        . '<p>' . nl2br($e((string) $t['request'])) . '</p></div></details>';

    $trs = '';
    foreach ($tasks as $k) {
        $isDone = $k['status'] === 'Done';
        $line = SupportRun::agentLine($k);
        $run = (string) $k['status'] === 'Blocked' ? '<button class="st-b" type="button" data-st="trun" data-tid="' . (int) $k['id'] . '" title="Run this task again" style="padding:.1rem .6rem;min-height:26px">Run</button>' : '';
        $trs .= '<tr class="trow"><td class="ck">' . ($isDone ? '<span aria-hidden="true">✓</span>' : '') . '</td><td><span class="tn"><span class="ts">' . $time((string) $k['at']) . '</span><span class="dash"> - </span>' . $e((string) $k['task']) . '</span></td>'
            . '<td class="ag">' . $e($line) . $run . '</td><td class="stt"><span class="chip">' . $e((string) $k['status']) . '</span></td><td><button class="tg" type="button" data-st="tg" aria-expanded="false" aria-label="Task detail">' . $tgl . '</button></td></tr>'
            . '<tr class="tdet" hidden><td colspan="5"><p><b>Agent</b> ' . $e($line) . ' · <b>Time</b> ' . $time((string) $k['at']) . ($isDone && (string) $k['done_at'] !== '' ? ' · <b>Done</b> ' . $time((string) $k['done_at']) : '') . '</p>'
            . '<p><b>Evidence</b> ' . ((string) $k['evidence'] !== '' ? $e((string) $k['evidence']) : 'None yet.') . '</p></td></tr>';
    }
    $h .= '<details class="blk tk-b" id="st-tasks" open><summary>Resolution tasks (' . $done . '/' . count($tasks) . ' complete)<span class="sp"></span><button class="st-b" type="button" data-st="tmore" aria-expanded="false" aria-controls="st-tm" title="More: Add a task" aria-label="More: Add a task" style="padding:.1rem .6rem;min-height:26px"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg></button>' . $chev . '</summary>'
        . '<div class="st-tm" id="st-tm" hidden><button class="st-b" type="button" data-st="tadd"' . ($tkWhy !== '' ? $off($tkWhy) : ' title="Add a task the playbook does not add by itself"') . '>Add a task</button></div>'
        . '<div class="st-rf" id="st-tf" hidden><label for="tf-task">The task (what is to be done)</label><input id="tf-task" autocomplete="off" data-spell><p class="ak-note" data-st-tf hidden></p><div class="row"><button class="st-b fill" type="button" data-st="tfapply">Add task</button><button class="st-b" type="button" data-st="tfcancel">Cancel</button></div></div>'
        . ($tasks ? '<table class="g"><thead><tr><th class="ck"></th><th>Timestamp - task</th><th class="ag">Agent</th><th>Status</th><th></th></tr></thead><tbody>' . $trs . '</tbody></table>'
            : '<div class="st-req"><p>No tasks yet: the playbook adds them as the ticket moves on; ⋯ Add a task adds one it does not.</p></div>') . '</details>';

    $h .= '<div class="st-acts">' . $act('respond', 'Respond', $rpWhy) . '<button class="st-b fill" type="button" data-st="save" disabled title="Change a field first">Save</button>'
        . '' . $act('mdone', 'Mark Done', $mdWhy) . '</div>'
        . '<p class="ak-note" data-st-save hidden></p>'
        // Respond (r4b): the composer is in place under the buttons at 1280 and a bottom sheet at 390; it closes with ×, Esc and (on the phone) a click outside (R24)
        . '<div class="st-rpbg" id="st-rpbg" hidden></div><div class="st-rp" id="st-rp" hidden role="region" aria-label="Reply to the requester"><div class="st-rph"><b id="rp-title">Reply to the requester</b><span class="sp"></span><button class="st-x" type="button" data-st="rpx" aria-label="Close" title="Close">&times;</button></div>'
        . '<p class="st-rpto" id="rp-to">It goes to ' . $e((string) $t['sent_by'] !== '' ? (string) $t['sent_by'] : 'the requester') . ' in their Pulse and by email. It is checked first: nothing private or held goes out.</p>'
        . '<label for="rp-body" class="vh">Your reply</label><textarea id="rp-body" rows="6" maxlength="2000" data-spell placeholder="Write in plain words"></textarea><p class="ak-note" data-st-rp hidden></p>'
        . '<div class="row"><button class="st-b fill" type="button" data-st="rpsend">Send reply</button><button class="st-b" type="button" data-st="rpx">Cancel</button><span class="sp"></span><button class="st-b" type="button" data-st="rpmode" title="They wrote to us by mail: keep what they said on this thread">They replied to us</button></div></div>';

    $rows = ''; $n = 0;
    foreach ($thread as $l) {
        $n++; $text = (string) $l['body'] . ((string) $l['kind'] === 'reply' ? ((string) $l['delivery'] !== '' ? ' ' . (string) $l['delivery'] : ((int) $l['delivered'] === 1 ? ' Delivered.' : ' Not delivered.')) : '');
        $rows .= '<tr class="hrow' . ($n > 3 ? ' x3' : '') . ($n > 1 ? ' x1' : '') . '"><td class="ts">' . $time((string) $l['at']) . '</td><td>' . ((string) $l['from_status'] !== '' && (string) $l['to_status'] !== '' && (string) $l['kind'] === 'status' ? 'Status ' . $e((string) $l['from_status']) . ' → ' . $e((string) $l['to_status']) . ': ' : '') . nl2br($e($text)) . '</td><td class="ag">' . $e((string) $l['agent']) . '</td></tr>';
    }
    $lat = $thread ? mb_strimwidth((string) $thread[0]['body'], 0, 140, '…') : '';
    $h .= '<details class="blk th-b" id="st-thread" open><summary>Activity &amp; response thread<span class="sp"></span>' . $chev . ($lat !== '' ? '<span class="latest">Latest: ' . $e($lat) . '</span>' : '') . '</summary><table class="g"><thead><tr><th>Timestamp</th><th>Action / response</th><th class="ag">Agent</th></tr></thead><tbody>' . $rows . '</tbody></table>'
        . ($n > 1 ? '<button class="st-shall' . ($n > 3 ? ' d' : '') . ' m" type="button" data-st="all">Show all (' . $n . ')</button>' : '') . '</details></div></div>'
        . '<div class="st-sbar" id="st-sbar"><button class="st-b fill" type="button" data-st="save" disabled title="Change a field first">Save</button>' . $act('mdone', 'Mark Done', $mdWhy)
        . '<details class="more up"><summary class="st-b" aria-label="More: Escalate, Respond"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg></summary><div class="menu">' . $mi('esc', 'Escalate', $esWhy) . '' . $mi('respond', 'Respond', $rpWhy) . '</div></details></div></div>';

    // the script: dirty fields → Save; the Status control chooses an event and the panel asks what the engine needs; both post to /api/support.php (CSRF), answers by TvAsk.say (R24)
    $needs = []; foreach ($moves as $ev => [$lbl, $to, $nd]) $needs[$ev] = $nd;
    $h .= '<script>(function(){var R=document.getElementById("st");if(!R)return;var N=' . json_encode($needs) . ',ID=' . $id . ',tz="";try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||"";}catch(e){}'
        . 'var $=function(s){return R.querySelector(s)},$$=function(s){return R.querySelectorAll(s)};'
        . 'function say(m,a,bad){if(window.TvAsk&&TvAsk.say)TvAsk.say(m,{anchor:a,bad:!!bad});else{var s=$("[data-st-save]");s.textContent=m;s.hidden=false;}}'
        . 'function csrf(){return fetch("/api/auth/session.php",{credentials:"include"}).then(function(x){return x.json()}).then(function(s){return s.csrf_token||""})}'
        . 'function post(b){b.id=ID;b.tz=tz;return csrf().then(function(t){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":t},body:JSON.stringify(b)})}).then(function(x){return x.json()})}'
        . 'var orig={};$$("[data-f]").forEach(function(f){orig[f.getAttribute("data-f")]=f.value;});'
        . 'function dirty(){var d={};$$("[data-f]").forEach(function(f){var k=f.getAttribute("data-f");if(f.value!==orig[k])d[k]=f.value;});return d;}'
        . 'function upd(){var any=Object.keys(dirty()).length>0;$$("[data-st=save]").forEach(function(b){b.disabled=!any;b.title=any?"Save your changes":"Change a field first";});}'
        . '$$("[data-f]").forEach(function(f){f.addEventListener("input",upd);f.addEventListener("change",upd);});'
        . '$$("[data-st=save]").forEach(function(b){b.addEventListener("click",function(){var d=dirty();if(!Object.keys(d).length)return;if(window.TvAsk)TvAsk.busy(b,true);d.act="save";'
        . 'post(d).then(function(j){if(window.TvAsk)TvAsk.busy(b,false);var m=(j&&j.ok&&((j.data&&j.data.message)||j.message))||(j&&j.error&&j.error.message)||"It couldn\'t be saved. Try again.";say(m,b,!(j&&j.ok));if(j&&j.ok)setTimeout(function(){location.reload()},900);})'
        . '.catch(function(){if(window.TvAsk)TvAsk.busy(b,false);say("The connection dropped. Try again.",b,true)});});});'
        . 'var mvp=$("#st-mvp"),ev="";function show(e){ev=e;mvp.classList.toggle("on",!!e);$$("[data-need]").forEach(function(n){var k=n.getAttribute("data-need"),on=e&&(N[e]||[]).indexOf(k)>-1;if(k==="until"){on=e==="pend"&&$("#mv-kind").value==="date";}n.hidden=!on;});'
        . 'if(e&&N[e]&&N[e].indexOf("owner")>-1&&!$("#mv-owner").value)$("#mv-owner").value="";}'
        . '["status","status-m"].forEach(function(k){var s=$("[data-st="+k+"]");if(s)s.addEventListener("change",function(){var o=$("[data-st=status]"),m=$("[data-st=status-m]");if(o)o.value=s.value;if(m)m.value=s.value;show(s.value);if(s.value)$("#mv-reason").focus();});});'
        . '$("#mv-kind").addEventListener("change",function(){show(ev)});'
        . 'var mo=$("[data-st=mvopen]");if(mo)mo.addEventListener("click",function(){mvp.classList.add("on");var m=$("[data-st=status-m]");if(m)m.focus();});'
        . '$("[data-st=cancel]").addEventListener("click",function(){["status","status-m"].forEach(function(k){var s=$("[data-st="+k+"]");if(s)s.value="";});show("");mvp.classList.remove("on");});'
        . '$("[data-st=apply]").addEventListener("click",function(){var b=$("[data-st=apply]");if(!ev){say("Choose the status to move to.",b,true);return;}'
        . 'var body={act:"move",event:ev};$$("[data-mv]").forEach(function(f){if(!f.closest("[hidden]")||f.getAttribute("data-mv")==="reason")body[f.getAttribute("data-mv")]=f.value;});'
        . 'if(window.TvAsk)TvAsk.busy(b,true);post(body).then(function(j){if(window.TvAsk)TvAsk.busy(b,false);if(j&&j.ok){say((j.data&&j.data.message)||"Moved.",b);setTimeout(function(){location.reload()},900);}else say((j&&j.error&&j.error.message)||"It couldn\'t be moved. Try again.",b,true);})'
        . '.catch(function(){if(window.TvAsk)TvAsk.busy(b,false);say("The connection dropped. Try again.",b,true);});});'
        . 'var all=$("[data-st=all]");if(all)all.addEventListener("click",function(){$("#st-thread").classList.add("all");all.hidden=true;});'
        . '$$("[data-st=tg]").forEach(function(b){b.addEventListener("click",function(){var tr=b.closest("tr"),d=tr.nextElementSibling,o=b.getAttribute("aria-expanded")!=="true";b.setAttribute("aria-expanded",o);d.hidden=!o;});});'
        . 'var sj=$("#st-subj"),sjt=$("#st-sjt"),sje=$("[data-st=sjedit]");function sjclose(keep){if(!keep)sj.value=orig.subject;sjt.textContent="Subject: "+sj.value;sj.hidden=true;sjt.hidden=false;upd();}'
        . 'if(sje){sje.addEventListener("click",function(ev){ev.preventDefault();ev.stopPropagation();if(sj.hidden){sj.hidden=false;sjt.hidden=true;sj.focus();sj.select();}else sjclose(true);});'
        . 'sj.addEventListener("click",function(ev){ev.stopPropagation();});sj.addEventListener("keydown",function(ev){ev.stopPropagation();if(ev.key==="Escape"){ev.preventDefault();sjclose(false);}if(ev.key==="Enter"){ev.preventDefault();sjclose(true);}});sj.addEventListener("keyup",function(ev){ev.stopPropagation();});}'
        // Related tickets: ticking shows the bar; Merge goes at once with an Undo line; Link and Add the same task ask their one question in place
        . 'var rb=$("#st-rbar"),rf=$("#st-rf"),rm="",rundo=[];function tk(){var a=[];$$("[data-r]:checked").forEach(function(c){if(a.indexOf(c.value)<0)a.push(c.value);});return a;}'
        . 'function rupd(){var n=tk().length;if(rb){rb.hidden=!n;$("#st-rsel").textContent=n+" selected";}if(!n&&rf)rf.hidden=true;}'
        . '$$("[data-r]").forEach(function(c){c.addEventListener("change",function(){$$("[data-r]").forEach(function(o){if(o.value===c.value)o.checked=c.checked;});rupd();});});'
        . 'function rsay(m,bad){var s=$("[data-st-rel]");if(s){s.textContent=m;s.hidden=false;}say(m,rb,bad);}'
        . 'function rpost(b,btn){if(window.TvAsk&&btn)TvAsk.busy(btn,true);return post(b).then(function(j){if(window.TvAsk&&btn)TvAsk.busy(btn,false);return j;}).catch(function(){if(window.TvAsk&&btn)TvAsk.busy(btn,false);return {ok:false,error:{message:"The connection dropped. Try again."}};});}'
        . 'function rmsg(j,d){return (j&&j.ok&&((j.data&&j.data.message)||j.message))||(j&&j.error&&j.error.message)||d;}'
        . '$$("[data-ract]").forEach(function(b){b.addEventListener("click",function(){var m=b.getAttribute("data-ract"),ids=tk();var mo=b.closest("details.more");if(mo)mo.open=false;if(!ids.length)return;'
        . 'if(m==="merge"){rpost({act:"merge",others:ids,reason:"duplicate of this ticket (merged from the Related panel)"},b).then(function(j){if(j&&j.ok){ids.forEach(function(i){$$("#st-rel li[data-rid=\""+i+"\"]").forEach(function(li){li.classList.add("merged");var c=li.querySelector("input");c.checked=false;c.disabled=true;li.querySelector(".chip").textContent="Merged";});});rundo=ids;$("#st-rmsg").textContent=rmsg(j,"Merged.");$("#st-rundo").hidden=false;rupd();}else say(rmsg(j,"It couldn\'t be merged. Try again."),b,true);});return;}'
        . 'rm=m;rf.hidden=false;$$("[data-rneed]").forEach(function(n){n.hidden=n.getAttribute("data-rneed")!==m;});var f=m==="task"?$("#rf-task"):$("#rf-how");if(f)f.focus();});});'
        . '$("[data-st=rcancel]").addEventListener("click",function(){rf.hidden=true;rm="";});'
        . '$("[data-st=rapply]").addEventListener("click",function(){var b=$("[data-st=rapply]"),ids=tk();if(!rm||!ids.length)return;if(rm==="link"&&!$("#rf-reason").value.trim()){rsay("Say why: it is kept on both tickets.",true);return;}var body=rm==="link"?{act:"link",others:ids,how:$("#rf-how").value,reason:$("#rf-reason").value}:{act:"task_all",others:ids,task:$("#rf-task").value};'
        . 'rpost(body,b).then(function(j){if(j&&j.ok){rsay(rmsg(j,"Done."),false);setTimeout(function(){location.reload()},900);}else rsay(rmsg(j,"It couldn\'t be done. Try again."),true);});});'
        . 'function undoIds(ids,b){if(!window.TvAsk||!TvAsk.ask){say("Reload the page: the reason panel didn\'t load.",b,true);return;}TvAsk.ask("Why undo the merge? (kept on both tickets)","",{required:"Say why: it is kept on the thread.",yes:"Undo the merge"}).then(function(v){if(v===null||v===undefined)return;rpost({act:"unmerge",others:ids,reason:v},b).then(function(j){if(j&&j.ok){say(rmsg(j,"Restored."),b);setTimeout(function(){location.reload()},900);}else say(rmsg(j,"It couldn\'t be undone. Try again."),b,true);});});}'
        . 'var ub=$("#st-rundob");if(ub)ub.addEventListener("click",function(){undoIds(rundo,ub);});$$("[data-undo]").forEach(function(b){b.addEventListener("click",function(){undoIds([b.getAttribute("data-undo")],b);});});'
        . 'document.addEventListener("click",function(ev){$$("details.more[open]").forEach(function(d){if(!d.contains(ev.target))d.open=false;});});'
        . 'function act(b,body,def){var a=(b.offsetParent===null||b.closest("details.more:not([open])"))?null:b;if(window.TvAsk&&a)TvAsk.busy(b,true);return post(body).then(function(j){if(window.TvAsk&&a)TvAsk.busy(b,false);var m=(j&&j.ok&&((j.data&&j.data.message)||j.message))||(j&&j.error&&j.error.message)||def;say(m,a,!(j&&j.ok));if(j&&j.ok)setTimeout(function(){location.reload()},900);return j;}).catch(function(){if(window.TvAsk&&a)TvAsk.busy(b,false);say("The connection dropped. Try again.",a,true);});}'
        . 'function more(b){var mo=b.closest("details.more");if(mo)mo.open=false;}'
        . '$$("[data-st=diag]").forEach(function(b){b.addEventListener("click",function(){act(b,{act:"diagnose"},"The Diagnostic ran.");});});'
        . '$$("[data-st=esc]").forEach(function(b){b.addEventListener("click",function(){more(b);if(!window.TvAsk||!TvAsk.ask){say("Reload the page: the reason panel didn\'t load.",b,true);return;}TvAsk.ask("Why escalate it? (kept on the thread)","",{required:"Say why: it is kept on the thread.",yes:"Escalate",multiline:true}).then(function(v){if(v===null||v===undefined)return;act(b,{act:"escalate",reason:v},"Escalated.");});});});'
        . '$$("[data-st=mdone]").forEach(function(b){b.addEventListener("click",function(){if(window.TvAsk&&TvAsk.gate&&!TvAsk.gate(b,"Every task is done. Move this ticket to Verifying?",{yes:"Mark Done"}))return;act(b,{act:"mark_done"},"Moved to Verifying.");});});'
        . 'var tf=$("#st-tf"),tadd=$("[data-st=tadd]"),tmore=$("[data-st=tmore]"),tm=$("#st-tm");if(tmore&&tm){var tmx=function(o){tm.hidden=!o;tmore.setAttribute("aria-expanded",o?"true":"false");};tmore.addEventListener("click",function(ev){ev.preventDefault();ev.stopPropagation();$("#st-tasks").open=true;tmx(tm.hidden);});document.addEventListener("click",function(ev){if(!tm.hidden&&!tm.contains(ev.target)&&ev.target!==tmore&&!tmore.contains(ev.target))tmx(false);});document.addEventListener("keydown",function(ev){if(ev.key==="Escape"&&!tm.hidden)tmx(false);});}
        if(tadd&&tf){tadd.addEventListener("click",function(ev){ev.preventDefault();ev.stopPropagation();var d=$("#st-tasks");d.open=true;if(tm)tmx(false);tf.hidden=false;$("#tf-task").focus();});'
        . '$("[data-st=tfcancel]").addEventListener("click",function(){tf.hidden=true;$("#tf-task").value="";});'
        . '$("#tf-task").addEventListener("keydown",function(ev){if(ev.key==="Escape"){ev.stopPropagation();$("[data-st=tfcancel]").click();}if(ev.key==="Enter"){ev.preventDefault();$("[data-st=tfapply]").click();}});'
        . '$("[data-st=tfapply]").addEventListener("click",function(){var b=$("[data-st=tfapply]"),v=$("#tf-task").value.trim();if(!v){say("Say what the task is.",b,true);return;}act(b,{act:"task_add",task:v},"Task added.");});}'
        . '$$("[data-st=trun]").forEach(function(b){b.addEventListener("click",function(){act(b,{act:"task_run",task_id:b.getAttribute("data-tid")},"Running.");});});'
        // the status panel closes with Esc and with a click outside it (R24), as the filter popovers do
        . 'document.addEventListener("keydown",function(ev){if(ev.key==="Escape"&&mvp.classList.contains("on")&&!document.querySelector(".tv-ask,[role=dialog]:not(.st-mvp)"))$("[data-st=cancel]").click();});'
        . 'document.addEventListener("click",function(ev){if(!mvp.classList.contains("on"))return;var t=ev.target;if(!t.isConnected||mvp.contains(t)||(t.closest&&t.closest(".st-dd.stat,[data-st=mvopen],.tv-ask,.tv-note,[role=dialog]")))return;$("[data-st=cancel]").click();});'
        // Respond: open, send (act reply) or record what they wrote to us (act inbound); close with ×, Cancel, Esc, and on the phone a click on the backdrop
        . 'var rp=$("#st-rp"),rbg=$("#st-rpbg"),rpm="reply";function rpclose(){if(!rp)return;rp.hidden=true;rbg.hidden=true;}'
        . 'function rpopen(m){rpm=m;$("#rp-title").textContent=m==="reply"?"Reply to the requester":"What the requester wrote to us";$("[data-st=rpsend]").textContent=m==="reply"?"Send reply":"Record it";$("[data-st=rpmode]").textContent=m==="reply"?"They replied to us":"Reply to them";rp.hidden=false;rbg.hidden=window.innerWidth>=768;$("#rp-body").focus();}'
        . 'if(rp){$$("[data-st=respond]").forEach(function(b){b.addEventListener("click",function(){more(b);rpopen("reply");});});'
        . '$$("[data-st=rpx]").forEach(function(b){b.addEventListener("click",rpclose);});$("[data-st=rpmode]").addEventListener("click",function(){rpopen(rpm==="reply"?"inbound":"reply");});'
        . 'rbg.addEventListener("click",rpclose);document.addEventListener("keydown",function(ev){if(ev.key==="Escape"&&!rp.hidden&&!document.querySelector(".tv-ask,[role=dialog]:not(.st-mvp)"))rpclose();});'
        . '$("[data-st=rpsend]").addEventListener("click",function(){var b=$("[data-st=rpsend]"),v=$("#rp-body").value.trim(),n=$("[data-st-rp]");if(!v){n.textContent=rpm==="reply"?"Write the reply first.":"Write what they said first.";n.hidden=false;return;}n.hidden=true;if(window.TvAsk)TvAsk.busy(b,true);'
        . 'post(rpm==="reply"?{act:"reply",body:v}:{act:"inbound",body:v}).then(function(j){if(window.TvAsk)TvAsk.busy(b,false);var d=(j&&j.ok&&j.data)||{},m=(d.message)||(j&&j.error&&j.error.message)||"It could not be sent. Try again.";var bad=!(j&&j.ok)||(rpm==="reply"&&!d.delivered);say(m,b,bad);if(j&&j.ok){setTimeout(function(){location.reload()},bad?2500:1000);}}).catch(function(){if(window.TvAsk)TvAsk.busy(b,false);say("The connection dropped. Try again.",b,true);});});}'
        . 'if(window.innerWidth<768){var s=$("#st-sum");if(s)s.open=false;var rl=$("#st-rel");if(rl)rl.open=false;var th=$("#st-thread");if(th)th.open=false;}'
        . '})();</script>';
    return $h;
}
