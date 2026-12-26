<?php
// app/admin/support-ticket-console.php — the support ticket page (/admin/dashboard/support/<id>; support queue step 5, r3; decisions/0184;
// design/support-queue-mockup.html v3; handoffs/support-step5-plan.md). Jason's wireframe layout: a Details panel on the left, and on the right the
// Status and Priority controls, the Request, the Resolution tasks, the buttons and the Activity & response thread. Each panel folds. Every status
// change goes through SupportQueue::apply() (the one writer; the Status control only chooses an event and says why); Save changes subject, category,
// area and priority. r4a: Diagnostic, Escalate, add task / task done and Mark Done are live where the engine would take them and greyed with the reason where not (R23, never hidden); Respond is r4b. No command strip: the
// wireframe's own layout governs ("Suggest a change to 0129", plan). No browser dialogs (R24); times in the viewer's zone (R27).
// #2263 B1: the page's own actions through the one applier (SupportRun::applyActions): ✎ Done-when (with its citation), Tier (the Project Manager
// and the Founder only, greyed with the reason for others), Withdraw a task, Record a ruling (the quoted words, who and when). Each needs a reason,
// leaves a thread line holding the old value, and that line offers Undo (R23, R24). DETAILS keeps one line per row; the Done-when is in its fold.
declare(strict_types=1);

require_once __DIR__ . '/../lib/SupportQueue.php';
require_once __DIR__ . '/../lib/SupportRun.php';
require_once __DIR__ . '/../lib/SupportAct.php';   // #2528: one press, one action
require_once __DIR__ . '/../lib/FounderMail.php';
require_once __DIR__ . '/support-console.php';

/**
 * #2531 (support queue release 7; design #2487 v5, x-reply*; moves 22268 and 22274): the Reply box. It opens by saying who will see it (P2), keeps its
 * words as a draft until the tab closes (replies go to members), and a reply the check holds back is edited, then sent: Send stays off until the words
 * change, and the server checks every send (no way past it). $login is the signed-in login's id (drafts are this login's only). Closed by ×, Cancel, Esc.
 */
function tv_support_reply_box(PDO $pdo, array $t, int $login): string
{
    $e = 'tv_w_e'; $to = SupportQueue::replyTo($t); $no = (string) $t['ticket_no'];
    $title = 'A reply to your request: ' . mb_strimwidth((string) $t['subject'], 0, 120, '…');
    return '<div class="st-bx" id="st-reply" hidden role="region" aria-labelledby="rpx-h" data-draft-box="reply" data-id="' . (int) $t['id'] . '" data-login="' . $login . '" data-ticket="' . $e($no) . '" data-tab="1">'
        . '<div class="st-bxh"><h2 id="rpx-h">' . $e('Reply to ' . $to) . '</h2><span class="sp"></span><button class="st-x" type="button" data-bx="close" aria-label="Close" title="Close">&times;</button></div>'
        . '<p class="st-see"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><span><b>' . $e(ucfirst($to) . ' will see this') . '</b>, by email and in their account inbox. The people who can see this ticket see it here.</span></p>'
        . '<div class="st-bxmsg" data-bx="fail" role="alert" hidden><b>' . $e('Not sent. ' . ucfirst($to) . ' hasn\'t seen this.') . '</b> <span>Your words are kept below.</span></div>'
        . '<p class="st-bxt">Email title: ' . $e($title) . '</p>'
        . '<label for="rpx-body"><b>Your message</b></label><textarea id="rpx-body" rows="5" maxlength="2000" data-spell></textarea>'
        . '<p class="st-kept" data-bx="kept" hidden><span data-bx="keptw">Kept until you close this tab.</span> <button class="ln" type="button" data-bx="throw">Throw it away</button></p>'
        . '<div class="st-bxmsg" data-bx="held" role="alert" hidden><b></b></div><p class="ak-note" data-bx="note" hidden></p>'
        . '<div class="row"><button class="st-b fill" type="button" data-bx="send" data-act="reply">' . $e('Send to ' . $to) . '</button><button class="st-b" type="button" data-bx="close">Cancel</button></div></div>';
}

/**
 * #2531 (P2, audit item 6): Record what someone said, its own action apart from Reply, and "They replied another way" (kept from live, inbound(); ADR
 * manager move 22482, condition 1) on a ticket waiting for the member. Record opens by saying only the people who can see the ticket will see it, and
 * sends nothing. Its draft is kept until the tab closes on a member's ticket ($member), else on this device for 7 days.
 */
function tv_support_record_box(PDO $pdo, array $t, int $login, bool $member): string
{
    $e = 'tv_w_e'; $no = (string) $t['ticket_no'];
    $opts = '<option value="">Choose</option>' . implode('', array_map(fn ($k, $v) => '<option value="' . $e($k) . '">' . $e($v) . '</option>', array_keys(SupportQueue::NOTE_WHERE), SupportQueue::NOTE_WHERE));
    $kept = $member ? 'Kept until you close this tab.' : 'Draft kept on this device.';
    $h = '<div class="st-bx" id="st-record" hidden role="region" aria-labelledby="rcx-h" data-draft-box="record" data-id="' . (int) $t['id'] . '" data-login="' . $login . '" data-ticket="' . $e($no) . '" data-tab="' . ($member ? 1 : 0) . '">'
        . '<div class="st-bxh"><h2 id="rcx-h">Record what someone said</h2><span class="sp"></span><button class="st-x" type="button" data-bx="close" aria-label="Close" title="Close">&times;</button></div>'
        . '<p class="st-see"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg><span><b>Only the people who can see this ticket will see this.</b> Nothing is sent to anyone.</span></p>'
        . '<div class="st-two"><div><label for="rcx-who"><b>Who said it</b></label><input id="rcx-who" autocomplete="off" maxlength="80" data-spell></div><div><label for="rcx-where"><b>Where</b></label><select id="rcx-where">' . $opts . '</select></div></div>'
        . '<label for="rcx-body"><b>Their words</b></label><textarea id="rcx-body" rows="4" maxlength="4000" data-spell></textarea>'
        . '<p class="st-kept" data-bx="kept" hidden><span data-bx="keptw">' . $e($kept) . '</span> <button class="ln" type="button" data-bx="throw">Throw it away</button></p><p class="ak-note" data-bx="note" hidden></p>'
        . '<div class="row"><button class="st-b fill" type="button" data-bx="send" data-act="note">Keep this note</button><button class="st-b" type="button" data-bx="close">Cancel</button></div></div>';
    if ((string) $t['status'] === 'Pending' && (string) $t['pending_kind'] === 'requester') $h .= '<div class="st-bx" id="st-replied" hidden role="region" aria-labelledby="rdx-h" data-draft-box="replied" data-id="' . (int) $t['id'] . '" data-login="' . $login . '" data-ticket="' . $e($no) . '" data-tab="1">'
        . '<div class="st-bxh"><h2 id="rdx-h">They replied another way</h2><span class="sp"></span><button class="st-x" type="button" data-bx="close" aria-label="Close" title="Close">&times;</button></div>'
        . '<p class="st-see"><span><b>Only the people who can see this ticket will see this.</b> Their answer goes on the ticket, and the ticket goes on.</span></p>'
        . '<label for="rdx-body"><b>What did they say, and where?</b></label><textarea id="rdx-body" rows="4" maxlength="4000" data-spell></textarea>'
        . '<p class="st-kept" data-bx="kept" hidden><span data-bx="keptw">Kept until you close this tab.</span> <button class="ln" type="button" data-bx="throw">Throw it away</button></p><p class="ak-note" data-bx="note" hidden></p>'
        . '<div class="row"><button class="st-b fill" type="button" data-bx="send" data-act="inbound">Go on with the ticket</button><button class="st-b" type="button" data-bx="close">Cancel</button></div></div>';
    return $h . tv_support_box_script((string) $t['status'] === 'Closed', $login, $no);
}

/**
 * #2531: the boxes' one script and look: open from [data-bx-open], close by ×, Cancel, Esc and (phone) the backdrop, focus back to the opener (R24, C5);
 * drafts through js/tv-draft.js; a held reply keeps Send off until its words change, and a pressed off button says why (R23); a cut-off answer keeps
 * the words and says nothing was sent (R26). On a Closed ticket every draft of it goes. Results through TvAsk.say; no browser dialog.
 */
function tv_support_box_script(bool $closed, int $login, string $ticketNo): string
{
    $j = fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    return '<style>.st-bx{margin:0 0 .8rem;padding:.9rem 1rem;background:var(--st-card);border:1px solid var(--st-edge);border-left:4px solid #C65A1E;border-radius:.5rem}.st-bx[hidden],.st-bxbg[hidden]{display:none}'
        . '.st-bx .st-bxh,.st-bx .row{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}.st-bx .sp{flex:1}.st-bx h2{font-size:1.15rem;margin:0}.st-bx .st-x{background:none;border:1px solid currentColor;border-radius:50%;font-size:1.2rem;line-height:1;width:36px;height:36px;min-width:36px;cursor:pointer;color:inherit}'
        . '.st-bx .st-see{display:flex;gap:.5rem;align-items:flex-start;background:var(--st-sec);border-radius:.4rem;padding:.5rem .7rem;margin:.6rem 0;font-size:.9rem}.st-bx .st-see .i{flex:none;width:18px;height:18px;margin-top:.1rem}'
        . '.st-bx label{display:block;margin:.6rem 0 .25rem}.st-bx textarea,.st-bx input,.st-bx select{width:100%;box-sizing:border-box;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.4rem .55rem;background:var(--st-card);color:var(--st-ink);min-height:40px}'
        . '.st-bx .st-two{display:grid;grid-template-columns:1fr 1fr;gap:.8rem}.st-bx .st-bxt,.st-bx .st-kept{font-size:.85rem;color:var(--st-meta);margin:.4rem 0}.st-bx .ln{background:none;border:0;padding:0;font:inherit;color:#8A3A0E;text-decoration:underline;cursor:pointer;font-weight:600}'
        . '.st-bx .st-bxmsg{border:1px solid #B07A1E;border-left-width:4px;padding:.5rem .7rem;margin:.6rem 0;background:#F4ECDC;overflow-wrap:anywhere}.st-bx .row{margin-top:.6rem}.st-bx [aria-disabled=true]{background:none;color:var(--st-meta);border-style:dashed;cursor:not-allowed}.st-bx .st-see .i{fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}'
        . '@media (max-width:767px){.st-bx{position:fixed;left:3px;right:3px;bottom:0;z-index:60;margin:0;border-radius:.75rem .75rem 0 0;max-height:85vh;overflow:auto;box-shadow:0 -6px 24px rgba(0,0,0,.28)}.st-bx .st-two{grid-template-columns:1fr}.st-bxbg:not([hidden]){display:block;position:fixed;inset:0;z-index:59;background:rgba(0,0,0,.4)}}</style>'
        . '<div class="st-bxbg" id="st-bxbg" hidden></div><script src="/js/tv-draft.js?v=' . (int) @filemtime(__DIR__ . '/../../website/js/tv-draft.js') . '"></script><script>(function(){"use strict";var L=' . $j($login) . ',T=' . $j($ticketNo) . ',CL=' . ($closed ? 'true' : 'false') . ';'
        . 'if(CL&&window.TvDraft)TvDraft.closed(L,T);var bg=document.getElementById("st-bxbg"),tz="";try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||"";}catch(x){}'
        . 'var say=function(m,a,bad){if(window.TvAsk&&TvAsk.say)TvAsk.say(m,{anchor:a,bad:!!bad});};var busy=function(b,on){if(window.TvAsk&&TvAsk.busy)TvAsk.busy(b,on);else b.disabled=on;};'
        . 'var post=function(b){return fetch("/api/auth/session.php",{credentials:"include"}).then(function(r){return r.json();}).then(function(s){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":(s&&s.csrf_token)||""},body:JSON.stringify(b)});}).then(function(r){return r.json();});};'
        . 'var open=null,from=null,all=[].slice.call(document.querySelectorAll("[data-draft-box]"));'
        . 'function shut(){if(!open)return;var nm=open.getAttribute("data-draft-box");open.hidden=true;bg.hidden=true;var f=from,vis=function(x){var d=x&&x.closest("details");return !!x&&x.getClientRects().length>0&&!(d&&!d.open&&!x.closest("summary"));};open=null;from=null;if(f&&!vis(f)){var dm=f.closest("details"),sm=dm&&dm.querySelector("summary");f=vis(sm)?sm:[].filter.call(document.querySelectorAll("[data-bx-open=\""+nm+"\"]"),vis)[0]||f;}if(f&&f.focus)f.focus();}'
        . 'all.forEach(function(bx){var name=bx.getAttribute("data-draft-box"),q=function(s){return bx.querySelector(s);},body=q("textarea"),send=q("[data-bx=send]"),kept=q("[data-bx=kept]"),held=q("[data-bx=held]"),note=q("[data-bx=note]"),fail=q("[data-bx=fail]"),heldAt=null;'
        . 'var d=(window.TvDraft&&!CL)?TvDraft.bind(bx,{login:L,ticket:T,box:name,tab:bx.getAttribute("data-tab")==="1"}):null;'
        . 'var shown=function(){kept.hidden=!(d&&d.words());};shown();'
        . 'var off=function(why){send.setAttribute("aria-disabled","true");send.setAttribute("data-why",why);};var on=function(){send.removeAttribute("aria-disabled");send.removeAttribute("data-why");};'
        . 'bx.addEventListener("input",function(){shown();if(note)note.hidden=true;if(heldAt!==null&&body.value.trim()!==heldAt){heldAt=null;held.hidden=true;on();}});'
        . 'q("[data-bx=throw]").addEventListener("click",function(){if(d)d.drop();[].forEach.call(bx.querySelectorAll("textarea,input,select"),function(f){f.value="";});heldAt=null;if(held)held.hidden=true;if(fail)fail.hidden=true;on();shown();say("Draft thrown away.",body);body.focus();});'
        . '[].forEach.call(bx.querySelectorAll("[data-bx=close]"),function(b){b.addEventListener("click",shut);});'
        . 'document.addEventListener("click",function(ev){var b=ev.target&&ev.target.closest?ev.target.closest("[data-bx-open=\""+name+"\"]"):null;if(!b||b.getAttribute("aria-disabled")==="true"||b.disabled)return;var m=b.closest("details");if(m)m.open=false;if(open&&open!==bx)shut();open=bx;from=b;bx.hidden=false;bg.hidden=window.innerWidth>=768;shown();(name==="record"?q("input"):body).focus();});'
        . 'send.addEventListener("click",function(){var why=send.getAttribute("data-why");if(why){say(why,send,true);body.focus();return;}var v=body.value.trim(),a=send.getAttribute("data-act"),pk={act:a,id:+bx.getAttribute("data-id"),tz:tz,body:v};'
        . 'var need=function(m,f){note.textContent=m;note.hidden=false;f.focus();};'
        . 'if(a==="note"){var w=q("#rcx-who"),p=q("#rcx-where");if(!w.value.trim())return need("Write who said it first.",w);if(!p.value)return need("Choose where it was said.",p);pk.said_by=w.value.trim();pk.where=p.value;}'
        . 'if(!v)return need(a==="reply"?"Write your message first.":a==="note"?"Write their words first.":"Write what they said first.",body);if(a==="inbound")pk.from="The requester";'
        . 'note.hidden=true;if(fail)fail.hidden=true;busy(send,true);'
        . 'post(pk).then(function(j){busy(send,false);if(j&&j.ok){var dt=j.data||j;if(d)d.drop();[].forEach.call(bx.querySelectorAll("textarea,input,select"),function(f){f.value="";});var m=dt.message||"Done.";var bad=a==="reply"&&dt.delivered===false;shut();say(m,null,bad);setTimeout(function(){location.reload();},bad?2500:1200);return;}'
        . 'var er=(j&&j.error)||{};if(er.code==="reply_held"){heldAt=v;held.querySelector("b").textContent=er.message;held.hidden=false;off("Change your words first. "+er.message);return;}'
        . 'note.textContent=(er.message||"It couldn\u2019t be done.")+" Your words are kept.";note.hidden=false;})'
        . '.catch(function(){busy(send,false);if(fail){fail.hidden=false;}else{note.textContent="Not sent: the connection dropped. Your words are kept; try again.";note.hidden=false;}});});});'
        . 'bg.addEventListener("click",shut);document.addEventListener("keydown",function(ev){if(ev.key==="Escape"&&open)shut();});})();</script>';
}

/** The ticket page's body for one ticket (the frame is drawn by website/admin/support-ticket.php). */
/** #2445: what Jason is asked on this ticket, for the page: ['asks' => SupportRun::founderAsks, 'jason' => his own login, 'wait' => founderWait while Pending for him, 'turn', 'link', 'answered' => he has recorded a ruling, 'open']; null when he was never asked.
 *  #2537 (5b): also 'id', 'tier', 'late' (lateness()), 'lines' => [question line => ['at', 'tz', 'agent']] (for "You were asked" and "Why it's yours", 22191, 22274),
 *  'marks' => his own Review and Decide marks (SupportQueue::briefMarks, his login only), 'actor' => SupportRun::founderActorWhy() (Ask again and Withdraw, move 21931 (1)). */
function tv_support_founder(PDO $pdo, array $t): ?array
{
    $id = (int) $t['id']; $asks = SupportRun::founderAsks($pdo, $t); $own = array_filter(SupportRun::ownRulings($pdo, $id), fn ($x) => $x['brief'] > 0 || $x['asked'] > 0);
    if (!$asks && !$own) return null;
    $jason = SupportRun::onFounderLogin(); $lines = []; $ids = array_values(array_filter(array_map(fn ($x) => (int) $x['line'], $asks)));
    if ($ids) { $q = $pdo->query('SELECT id, at, tz, agent FROM support_thread WHERE ticket_id = ' . $id . ' AND id IN (' . implode(',', $ids) . ')'); foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $lines[(int) $r['id']] = ['at' => (string) $r['at'], 'tz' => (string) ($r['tz'] ?? ''), 'agent' => (string) $r['agent']]; }
    $marks = []; if ($jason && method_exists('SupportQueue', 'briefMarks')) { try { $marks = SupportQueue::briefMarks($pdo, $id, (int) ((class_exists('Access') ? Access::staff() : null)['user_id'] ?? 0)); } catch (Throwable $x) { $marks = []; } }   // his view only; a failed read opens Review, never a wrong mark
    return ['asks' => $asks, 'jason' => $jason, 'wait' => (string) $t['status'] === 'Pending' && (string) $t['pending_kind'] === SupportQueue::FOUNDER_KIND ? SupportQueue::founderWait($pdo, $t) : null,
        'when' => SupportQueue::founderWhen($pdo, $id), 'link' => SupportRun::ticketLink($id), 'open' => count(array_filter($asks, fn ($x) => !$x['had'])),
        'id' => $id, 'tier' => (int) $t['tier'], 'late' => SupportQueue::lateness($t), 'lines' => $lines, 'marks' => $marks, 'actor' => method_exists('SupportRun', 'founderActorWhy') ? SupportRun::founderActorWhy() : 'Only Jason withdraws a question asked of him, or asks it again, on this page; the CEO and the Project Manager do it through their own tasks'];
}
/** One thing he is asked, in its own words. */
function tv_support_ask(array $x): string { return ($x['id'] > 0 ? 'Task #' . $x['id'] . ', the CEO asks: ' : 'The question: ') . SupportQueue::quoted(SupportQueue::founderQuote($x['q'])); }
/** Our own addresses in a line are links, whole and pressable. */
function tv_support_links(string $html): string { return (string) preg_replace('~https://traversence\.com/[^\s<"]*[^\s<".,;:)]~', '<a href="$0">$0</a>', $html); }

/** The line at the top of an open wait, or the box while the ticket waits for Jason. #2537 (5b): on his own login, the box is his steps (tv_support_founder_steps); for anyone else, the live box and the question's own fold (Ask again, Withdraw). */
function tv_support_wait_box(string $wait, ?array $f): string
{
    $e = 'tv_w_e'; if ($f === null || $f['wait'] === null) return $wait !== '' ? '<p class="st-waitl" id="st-wait">' . $e($wait) . '</p>' : '';
    if ($f['jason'] && $f['open'] > 0 && isset($f['id'])) return tv_support_founder_steps($f);
    $j = $f['jason']; $w = $f['wait']; $b = $w['briefs']; $many = count($b) > 1; $when = $f['when'] === 'now' ? '' : ' ' . $f['when'];
    $q = array_values(array_filter($f['asks'], fn ($x) => !$x['had'])); $five = !array_filter($q, fn ($x) => $x['asked'] < 1);   // Tier V: his ruling closes the question
    $mix = count($q) > 1 && !$five && array_filter($q, fn ($x) => $x['asked'] > 0);   // a Tier V question and a brief together
    $runs = $mix ? ($j ? 'You answer' : 'He answers') . ' one at a time. A brief\'s task then runs with ' . ($j ? 'your' : 'his') . ' words' . $when . '; ' . ($j ? 'your' : 'his') . ' ruling on the question closes it.' : ($five && $q ? ($j ? 'Your' : 'His') . ' ruling closes the question.' : ($many ? ($j ? 'You answer' : 'He answers') . ' one brief at a time, and only that brief\'s task' : 'The brief\'s task') . ' then runs with ' . ($j ? 'your' : 'his') . ' words' . $when . '.');
    $p = fn (string $x, string $a = '') => '<p' . $a . '>' . tv_support_links($e($x)) . '</p>';
    return '<div class="st-waitl" id="st-wait">' . $p($j ? 'This ticket waits for your answer. What it asks isn\'t approved until you record your answer here.' : 'This ticket waits for Jason\'s answer. What it asks isn\'t approved until he records his answer here.', ' class="hd"')
        . implode('', array_map(fn ($x) => $p(tv_support_ask($x), ' class="q"'), $q))
        . ($j ? $p('Answer on this page, with Record ruling. ' . $runs) . $p('A reply to an email moves nothing. This page: ' . $f['link']) . $p(tv_support_wait_status(true), ' class="sm" id="st-swhy"') . '<div class="row"><button class="st-b fill" type="button" data-st="ruling">Record ruling</button></div>'
            : $p('Only Jason can answer, with Record ruling on his own login. ' . $runs) . $p('A reply to an email moves nothing.') . $p(tv_support_wait_status(false), ' class="sm" id="st-swhy"') . $p('The page to send him: ' . $f['link'])) . tv_support_founder_steps($f, true) . '</div>';   // #2537: the question's own fold (Ask again, Withdraw)
}
/**
 * #2537 (support queue release 5b; design #2487 v5, t5-review … t5-two-answered, t5-staff; moves 22166, 22184, 22186 (1)(2), 22191, 22274, 21931 (1)):
 * Jason's own steps on the ticket, Review, Decide, Done, one block per thing he is asked. Review: what he is asked, in its own words, and "Why it's yours"
 * from the record (which line asks, who wrote it, when). Decide: nothing chosen; Approve needs no typing (the server writes it, quoting what it approves);
 * Change something needs his words (1,500 at most). One press sends, through TvAct.send (#2528: Sending, Done, Not done, not known with Look now, signed
 * out with his words kept). Done: the server's own words, and Change my answer until the work starts (there is no Undo for an answer yet: 0184).
 * Review and Decide are marks only (brief_mark: no thread line, approve nothing). The box opens at the first step he hasn't marked, with no fragment
 * (#st-wait is lost through the login POST, 2529 r2 condition 6). $acts: only the question's own fold (Ask again, Withdraw), for the staff view.
 */
function tv_support_founder_steps(array $f, bool $acts = false): string
{
    $e = 'tv_w_e'; $id = (int) $f['id']; $five = $f['tier'] >= 5;
    $tm = function (string $at, string $tz = '') use ($e) { $u = (int) strtotime($at . ' UTC'); return '<time datetime="' . $e(gmdate('Y-m-d\TH:i:s\Z', $u)) . '" data-tv-time data-tv-short' . (preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('n/j/y g:i A', $u)) . ' UTC</time>'; };
    $open = array_values(array_filter($f['asks'], fn ($x) => !$x['had']));
    // Ask again and Withdraw: for Jason on the page (#2583, PM 23135; the CEO and the PM act through their tasks), inside the question, away from the answer; greyed with the reason for anyone else (R23)
    $qa = function (array $x) use ($e, $f, $id): string {
        if ((int) $x['id'] < 1) return '';   // the ticket's own Tier V question is closed by his ruling, or escalated again: it has no task to withdraw
        $why = (string) $f['actor']; $off = $why !== '' ? ' aria-disabled="true" data-why="' . $e($why . '.') . '" title="' . $e($why . '.') . '"' : '';
        $again = $x['had'] ? '' : ' aria-disabled="true" data-why="' . $e('Jason hasn\'t answered this yet: it is already waiting for him.') . '" title="' . $e('Jason hasn\'t answered this yet: it is already waiting for him.') . '"';
        return '<details class="fs-q" data-fs-q="' . (int) $x['id'] . '"><summary>This question: Ask again or Withdraw it</summary>'
            . '<p class="sm">' . $e('Only Jason asks a question again or withdraws it here; the CEO and the Project Manager do it through their own tasks. Ask again asks Jason anew, so an earlier answer no longer counts. Withdraw sets it aside, with the reason on the thread, and Undo there.') . '</p>'
            . '<label for="fs-why-' . (int) $x['id'] . '">Why (kept on the thread)</label><input id="fs-why-' . (int) $x['id'] . '" class="fs-why" autocomplete="off" maxlength="400" data-spell' . ($why !== '' ? ' disabled' : '') . '>'
            . '<div class="row" data-act-row><button class="st-b" type="button" data-fs="again" data-task="' . (int) $x['id'] . '" data-q="' . $e(SupportQueue::founderQuote((string) $x['q'])) . '"' . ($off !== '' ? $off : $again) . '>Ask again</button>'
            . '<button class="st-b" type="button" data-fs="withdraw" data-task="' . (int) $x['id'] . '"' . $off . '>Withdraw the question</button></div></details>';
    };
    $css = '<style>.st-fstep{--fs-ink:var(--tv-ink,#2A1D14);--fs-meta:var(--tv-meta,#5E4F3C);--fs-edge:var(--tv-line,#DBD2BA);--fs-brown:#92400E;--fs-dark:#3A2A1E;border-left:4px solid #C2410C}'
        . '.st-fstep *{box-sizing:border-box}.fs-one+.fs-one{border-top:1px solid var(--fs-edge);margin-top:1rem;padding-top:1rem}.fs-one h2{font:700 1.2rem/1.35 Inter,system-ui,sans-serif;margin:0 0 .3rem;overflow-wrap:anywhere}'
        . '.st-fstep .sm{font-size:.85rem;color:var(--fs-meta);margin:.15rem 0}.fs-bar{display:flex;margin:.8rem 0;border:1px solid var(--fs-edge);border-radius:.3rem;overflow:hidden;padding:0;list-style:none}'
        . '.fs-bar li{flex:1}.fs-bar button{width:100%;min-height:42px;border:0;background:#F1EAD8;color:var(--fs-ink);font:600 .95rem Inter,system-ui,sans-serif;display:flex;align-items:center;justify-content:center;gap:.4rem;cursor:pointer}'
        . '.fs-bar li+li button{border-left:1px solid var(--fs-edge)}.fs-bar button[aria-current=step]{background:var(--fs-dark);color:#FFF8EC}.fs-bar .n{display:inline-grid;place-items:center;width:22px;height:22px;border:1.5px solid currentColor;border-radius:50%;font-size:.75rem}'
        . '.fs-bar button[disabled]{cursor:not-allowed;opacity:.55}.fs-rec{background:#EFE7D3;border-radius:.3rem;padding:.7rem .9rem;margin:.6rem 0;overflow-wrap:anywhere;white-space:pre-wrap}.fs-rec b{display:block;margin-bottom:.2rem}'
        . '.fs-ch{display:grid;grid-template-columns:1fr 1fr;gap:.7rem;border:0;padding:0;margin:.5rem 0}.fs-ch legend{font-weight:700;margin-bottom:.4rem;padding:0}@media(max-width:767px){.fs-ch{grid-template-columns:1fr}.fs-bar button{font-size:.85rem}}'
        . '.fs-ch label{display:flex;gap:.7rem;align-items:flex-start;border:1px solid #B9AE93;border-radius:.4rem;padding:.8rem .9rem;background:#FBF7EC;cursor:pointer}.fs-ch label:has(input:checked){border-color:var(--fs-brown);box-shadow:inset 0 0 0 1px var(--fs-brown)}'
        . '.fs-ch input{accent-color:var(--fs-brown);width:20px;height:20px;margin:.1rem 0 0;flex:none}.fs-ch b{display:block}.fs-ch span span{color:var(--fs-meta);font-size:.9rem}'
        . '.st-fstep textarea{width:100%;min-height:6rem;font:inherit;padding:.5rem;border:1px solid #B9AE93;border-radius:.3rem;background:#FFFDF7}.fs-cnt{font-size:.8rem;color:var(--fs-meta);text-align:right}'
        . '.st-fstep .row{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.6rem}.fs-q{margin-top:.9rem;border:1px solid var(--fs-edge);border-radius:.3rem;padding:.5rem .8rem;background:#FBF7EC}.fs-q summary{cursor:pointer;font-weight:600;min-height:30px}'
        . '.fs-q input{width:100%;font:inherit;padding:.4rem;border:1px solid #B9AE93;border-radius:.3rem;margin-top:.2rem}.st-fstep .lk{display:inline;min-height:0;padding:0;margin:0;border:0;background:none;font:inherit;line-height:inherit;color:#92400E;text-decoration:underline;cursor:pointer;vertical-align:baseline}.fs-done{border-left:4px solid #2F6B4F;background:#EEF4EC;padding:.7rem .9rem;border-radius:.2rem;margin:.6rem 0;font-weight:600}</style>';
    if ($acts) { $h = implode('', array_map($qa, $f['asks'])); return $h === '' ? '' : $css . $h . tv_support_founder_steps_js($id); }
    $late = preg_match('/^Late by (\d+) day/', (string) $f['late'], $m) ? 'This ticket is ' . $m[1] . ' day' . ($m[1] === '1' ? '' : 's') . ' late. ' : '';
    $when = $f['when'] === 'now' ? 'now' : $f['when'];
    $h = '<div class="st-waitl st-fstep" id="st-wait" data-fs-root data-act-top>' . $css;
    if (count($open) > 1) $h .= '<p class="hd">' . $e('This ticket asks you ' . count($open) . ' things. Each has its own answer; nothing is approved until you answer it here.') . '</p>';
    foreach ($open as $i => $x) {
        $line = (int) $x['line']; $l = $f['lines'][$line] ?? null; $mk = $f['marks'][$line] ?? [];
        $start = isset($mk['decide']) || isset($mk['review']) ? 'decide' : 'review';
        $isQ = (int) $x['asked'] > 0 && (int) $x['id'] < 1; $raw = (string) $x['q'];
        $title = SupportQueue::founderQuote($raw); $short = mb_strimwidth((string) (preg_match('/^.*?[?](?=\s|$)/us', $title, $mm) ? $mm[0] : $title), 0, 220, '…');
        $kind = $isQ ? 'Founder ruling (Tier V), asked by ' . $x['by'] . ':' : ((int) $x['asked'] > 0 ? 'Founder ruling (Tier V), asked by the CEO in task #' . (int) $x['id'] . ':' : 'Approval, asked by the CEO in task #' . (int) $x['id'] . ':');
        $dec = stripos($raw, 'Decision (nothing changes on the site yet)') !== false || $five ? 'Decision: nothing changes on the site yet' : '';
        $asked = $l !== null ? 'You were asked ' . $tm($l['at'], $l['tz']) . '.' : '';
        $whyYours = $l === null ? '' : ($isQ ? 'This ticket is at Tier V, a Founder ruling: ' . $e($l['agent'] !== '' ? $l['agent'] : $x['by']) . ' escalated its question to you on ' . $tm($l['at'], $l['tz']) . ' (thread line #' . $line . ').'
            : 'The CEO\'s brief, task #' . (int) $x['id'] . ', asks for your answer: ' . $e($l['agent'] !== '' ? $l['agent'] : 'the CEO') . ' wrote that on ' . $tm($l['at'], $l['tz']) . ' (thread line #' . $line . ').');
        $next = $isQ ? 'Your ruling closes the question.' : 'The brief\'s task then runs with your answer ' . $when . '.';
        $chg = $isQ ? 'Say what. The CEO revises the brief with your words and asks you again. Nothing is approved until then.' : 'Say what. The brief\'s task runs with your words ' . $when . ', and the CEO asks you again if it needs your approval.';
        $p = 'fs' . $id . '-' . $i; $brief = (string) (int) $x['id'];
        $h .= '<section class="fs-one" data-fs-one data-line="' . $line . '" data-brief="' . $e($brief) . '" data-start="' . $start . '" aria-labelledby="' . $p . '-h">'
            . '<p class="sm">' . $e($kind) . '</p><h2 id="' . $p . '-h">' . $e($short) . '</h2>' . ($dec !== '' ? '<p class="sm">' . $e($dec) . '</p>' : '') . ($late !== '' || $asked !== '' ? '<p class="sm" data-fs-late>' . $e($late) . $asked . '</p>' : '')
            . '<ol class="fs-bar" aria-label="Your steps">'
            . '<li><button type="button" data-fs-go="review"><span class="n" aria-hidden="true">1</span>Review</button></li>'
            . '<li><button type="button" data-fs-go="decide"><span class="n" aria-hidden="true">2</span>Decide</button></li>'
            . '<li><button type="button" data-fs-go="done" disabled title="' . $e('Done comes when your answer is sent.') . '"><span class="n" aria-hidden="true">3</span>Done</button></li></ol>'
            . '<div data-fs-step="review"><div class="fs-rec"><b>' . $e($isQ ? 'The question' : 'What the CEO asks') . '</b>' . tv_support_links($e($title)) . '</div>'
            . '<p class="sm">' . $e('The ticket\'s request, tasks and thread are below, unchanged. ') . '</p>'
            . ($whyYours !== '' ? '<p><b>Why it\'s yours:</b> ' . $whyYours . '</p>' : '')
            . '<div class="row"><button class="st-b fill" type="button" data-fs="next">Next: decide</button></div></div>'
            . '<div data-fs-step="decide" hidden>'   // the decision line is once, under the question (PM, #2537 design condition 3)
            . '<p class="sm"><b>What you\'re asked:</b> ' . $e($short) . ' <button class="lk" type="button" data-fs-go="review">See it in Review</button></p>'
            . '<fieldset class="fs-ch"><legend>Your answer</legend>'
            . '<label><input type="radio" name="' . $p . '-c" value="approve"><span><b>Approve</b><span>' . $e('It stands as asked. ' . $next) . '</span></span></label>'
            . '<label><input type="radio" name="' . $p . '-c" value="change"><span><b>Change something</b><span>' . $e($chg) . '</span></span></label></fieldset>'
            . '<div data-fs-words hidden><label for="' . $p . '-t">What to change, in your own words</label><textarea id="' . $p . '-t" maxlength="1500" data-spell spellcheck="true"></textarea><p class="fs-cnt" data-fs-cnt>0 of 1,500</p></div>'
            . '<p class="sm">' . $e('This can\'t be undone here yet. You can answer again until the work starts; your latest answer counts.') . '</p>'
            . '<div class="row" data-act-row><button class="st-b fill" type="button" data-fs="send" aria-disabled="true" data-why="Choose Approve or Change something first.">Send my answer</button><button class="st-b" type="button" data-fs-go="review">Back to the review</button></div></div>'
            . '<div data-fs-step="done" hidden><p class="fs-done" data-fs-said role="status"></p><p class="sm">' . $e('Your answer is on the thread below, with your name and the time. A newer answer replaces it until the work starts.') . '</p>'
            . '<div class="row"><button class="st-b" type="button" data-fs="again-mine">Change my answer</button></div></div>'
            . $qa($x) . '</section>';
    }
    $h .= '<p class="sm">' . $e('A reply to an email moves nothing. This page: ') . tv_support_links($e((string) $f['link'])) . '</p><p class="sm" id="st-swhy">' . $e(tv_support_wait_status(true)) . '</p>';
    return $h . tv_support_founder_steps_js($id) . '</div>';
}
/** The steps' script (#2537): marks, the choice, Send through TvAct.send, Ask again and Withdraw through the one applier. No browser dialogs (R24). */
function tv_support_founder_steps_js(int $id): string
{
    return '<script>(function(){var ID=' . $id . ',tz="";try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||"";}catch(e){}'
        . 'function go(){if(!window.TvAct){return setTimeout(go,50);}'
        . 'document.querySelectorAll("[data-fs-one]").forEach(function(S){if(S.dataset.fsOn)return;S.dataset.fsOn=1;var line=+S.dataset.line,brief=S.dataset.brief,sent=false;'
        . 'var q=function(s){return S.querySelector(s)},qq=function(s){return S.querySelectorAll(s)};'
        . 'function show(n){qq("[data-fs-step]").forEach(function(d){d.hidden=d.getAttribute("data-fs-step")!==n;});qq(".fs-bar [data-fs-go]").forEach(function(b){if(b.getAttribute("data-fs-go")===n)b.setAttribute("aria-current","step");else b.removeAttribute("aria-current");});'
        . 'var d=q(".fs-bar [data-fs-go=done]");d.disabled=!sent;if(n==="decide")mark("review");}'
        . 'var marked={};function mark(st){if(marked[st])return;marked[st]=1;'   // a mark only (no thread line, approves nothing): a failed one is tried again on the next press
        . 'fetch("/api/auth/session.php",{credentials:"include"}).then(function(x){return x.json();}).then(function(k){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":(k&&k.csrf_token)||""},body:JSON.stringify({act:"brief_mark",id:ID,tz:tz,line:line,step:st})});}).then(function(r){if(!r.ok)marked[st]=0;}).catch(function(){marked[st]=0;});}'
        . 'qq("[data-fs-go]").forEach(function(b){b.addEventListener("click",function(){if(!b.disabled)show(b.getAttribute("data-fs-go"));});});'
        . 'q("[data-fs=next]").addEventListener("click",function(){show("decide");var r=q(".fs-ch input");if(r)r.focus();});'
        . 'var send=q("[data-fs=send]"),words=q("[data-fs-words]"),ta=q("textarea"),cnt=q("[data-fs-cnt]");'
        . 'function pick(){var c=q(".fs-ch input:checked");return c?c.value:"";}'
        . 'function ready(){var c=pick(),w=(ta.value||"").trim();words.hidden=c!=="change";cnt.textContent=ta.value.length.toLocaleString("en-US")+" of 1,500";'
        . 'var why=c===""?"Choose Approve or Change something first.":(c==="change"&&w===""?"Write what to change first.":(ta.value.length>1500?"Shorten your words to 1,500 characters.":""));'
        . 'if(why){send.setAttribute("aria-disabled","true");send.setAttribute("data-why",why);}else{send.removeAttribute("aria-disabled");send.removeAttribute("data-why");}}'
        . 'qq(".fs-ch input").forEach(function(r){r.addEventListener("change",function(){mark("decide");ready();if(pick()==="change")ta.focus();});});ta.addEventListener("input",ready);'
        . 'send.addEventListener("click",function(){if(send.getAttribute("aria-disabled")==="true")return;var c=pick();'
        . 'TvAct.send(send,{act:"actions",id:ID,tz:tz,one:1,actions:[{type:"ruling",mine:1,choice:c,text:c==="change"?ta.value:"",brief:brief}]},{reload:false,quiet:true}).then(function(r){if(!r||r.state!=="done")return;'
        . 'sent=true;var j=r.json||{};q("[data-fs-said]").textContent=(j.message||(j.data&&j.data.message)||"Your answer is recorded.");show("done");q(".fs-bar [data-fs-go=done]").focus();});});'
        . 'q("[data-fs=again-mine]").addEventListener("click",function(){show("decide");});ready();show(S.dataset.start||"review");});'
        . 'document.querySelectorAll("[data-fs-q]").forEach(function(Q){if(Q.dataset.fsOn)return;Q.dataset.fsOn=1;var tid=+Q.getAttribute("data-fs-q"),why=Q.querySelector(".fs-why");'
        . 'function act(b,a){if(b.getAttribute("aria-disabled")==="true")return;var w=(why.value||"").trim();if(!w){why.focus();if(window.TvAsk&&TvAsk.say)TvAsk.say("Say why first: it is kept on the thread.",{anchor:why,bad:true});return;}a.reason=w;'
        . 'TvAct.send(b,{act:"actions",id:ID,tz:tz,one:1,actions:[a]},{});}'
        . 'var ag=Q.querySelector("[data-fs=again]"),wd=Q.querySelector("[data-fs=withdraw]");'
        . 'ag.addEventListener("click",function(){act(ag,{type:"question",task_id:tid,to:"Jason",question:ag.getAttribute("data-q")});});'
        . 'wd.addEventListener("click",function(){act(wd,{type:"task_withdraw",task_id:tid});});});}'
        . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",go);else go();})();</script>';
}

function tv_support_wait_status(bool $jason): string { return 'Status is greyed while this ticket waits for ' . ($jason ? 'you' : 'Jason') . ': nobody can mark it done.'; }

/** Record ruling's form ($live) for this reader: his own answer on his login, a note about whose approval it is on anyone else's. */
function tv_support_ruling_form(string $live, ?array $f): string
{
    if ($f === null) return $live;
    $e = 'tv_w_e'; $asks = $f['asks']; $many = count($asks) > 1; $n = fn (string $x) => tv_support_links($e($x)); $still = $f['open'] > 0;
    if (!$f['jason']) return strtr($live, ['<label for="rl-text">' => '<p class="st-ynote" id="rl-note">' . $n($still ? 'Only Jason\'s own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: ' . $f['link'] . '. What you record here is kept with your name on it: it isn\'t his approval, and the ticket still needs his own ruling.'
        : 'Jason has already recorded his ruling on his own login. What you record here is kept with your name on it: it isn\'t his approval.') . '</p><label for="rl-text">']);
    if (!$asks) return $live;
    $mix = $many && array_filter($asks, fn ($x) => $x['asked'] > 0);
    $had = fn (array $x) => $x['had'] ? ($x['id'] > 0 ? 'You have answered this. A new answer replaces it, until the task starts.' : 'You have answered this. A new answer replaces it.') : '';
    $ask = $many ? '<fieldset class="own" id="rl-pick"><legend>' . ($mix ? 'Which one are you answering?' : 'Which brief are you answering?') . '</legend><p class="ak-note" id="rl-pickno" role="alert" data-say="' . $e(SupportRun::chooseSay($asks)) . '" hidden></p>' . implode('', array_map(fn ($x) => '<label class="pk"><input type="radio" name="rl-brief" value="' . (int) $x['id'] . '"><span>' . $e(tv_support_ask($x)) . ($had($x) !== '' ? '<br><small>' . $e($had($x)) . '</small>' : '') . '</span></label>', $asks)) . '</fieldset>'
        : '<p class="own rq" data-one="' . (int) $asks[0]['id'] . '">' . $e($asks[0]['id'] > 0 ? tv_support_ask($asks[0]) : 'The question, as ' . $asks[0]['by'] . ' escalated it: ' . SupportQueue::quoted(SupportQueue::founderQuote($asks[0]['q']))) . '</p>' . ($had($asks[0]) !== '' ? '<p class="st-ynote own">' . $e($had($asks[0])) . '</p>' : '');
    $a = $asks[0]; $when = $f['when'] === 'now' ? '' : ' ' . $f['when']; $own = 'Recorded on your own login, this is your answer.';
    if ($mix) $own = 'Recorded on your own login, this is your answer to the one you chose. A brief\'s task then runs with your words' . $when . '; a question is closed.';
    elseif ($f['wait'] !== null) $own .= '';   // the box above has already said when the task runs
    elseif ($many) $own .= ' Only that brief\'s task runs with your words' . $when . '.';
    elseif ($a['had'] && $a['id'] < 1) $own .= ' It replaces the one before it for work that hasn\'t started.';
    else $own .= $a['asked'] > 0 ? ' It closes the question.' : ' The brief\'s task then runs with your words' . $when . '.';
    if ($many && $f['open'] === count($asks)) $own .= ' The ticket then waits for your answer to the other' . (count($asks) > 2 ? 's' : '') . '.';
    return strtr($live, ['<label for="rl-text">Their words, quoted exactly</label>' => $ask . '<p class="st-ynote other" id="rl-onote" hidden>' . $n('Kept on the ticket as their words. It isn\'t your answer' . ($still ? ', and the ticket still needs your own ruling.' : '.')) . '</p><label for="rl-text" id="rl-textl">Your answer, in your own words</label>',
        '<label for="rl-by">' => '<div class="other" hidden><label for="rl-by">', 'placeholder="Jason (the Founder)"' => 'placeholder="Their name or role"', '<p class="ak-note" data-st-rl hidden>' => '</div><p class="st-ynote own" id="rl-note">' . $n($own) . '</p><p class="ak-note" data-st-rl hidden>',
        'data-st="rlapply">Record ruling</button>' => 'data-st="rlapply">Record my answer</button>', 'data-st="rlcancel">Cancel</button></div>' => 'data-st="rlcancel">Cancel</button></div><button class="lk" type="button" data-st="rlwhose">Record someone else\'s words</button>']);
}

/**
 * #2525 (22279, 22313; design #2487 x-private, new-made-member): what a login that doesn't read a restricted ticket in full sees. 'outside': its number,
 * Status, Assigned and the sentence, with Ask the Project Manager. 'maker': what they sent (subject, request), its number, status and owner, and the
 * maker's sentence; nothing added after (no thread, tasks or results). '' when the login reads it in full.
 */
function tv_support_private_page(PDO $pdo, array $t): string
{
    // fail closed (CTO 22847/22848, #2549): without SupportQueue::access() the page is the private line, never a PHP fatal
    $see = (class_exists('SupportQueue') && method_exists('SupportQueue', 'access')) ? SupportQueue::access($pdo, $t) : 'private'; if ($see === 'full') return '';
    $e = 'tv_w_e'; $back = '/admin/dashboard/support';
    $h = '<style>.sqp{--sqp-card:var(--tv-card,#F6F1E4);--sqp-edge:var(--tv-line,#DBD2BA);--sqp-ink:var(--tv-ink,#2A1D14);--sqp-meta:var(--tv-meta,#5E4F3C);--sqp-brown:#92400E;--sqp-blue:#3B5A6B;color:var(--sqp-ink)}'
        . '.sqp *{box-sizing:border-box}.sqp-ttl{display:flex;align-items:center;gap:.7rem;margin:.2rem 0 1rem}.sqp-ttl a{color:inherit;display:inline-grid;place-items:center;width:30px;height:30px}.sqp-ttl svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}'
        . '.sqp-ttl h1{margin:0;font:700 1.9rem/1.15 Merriweather,Georgia,serif;overflow-wrap:anywhere}.sqp-card{background:var(--sqp-card);border:1px solid var(--sqp-edge);border-left:4px solid var(--sqp-blue);padding:1rem 1.2rem}'
        . '.sqp-say{margin:0 0 .8rem;font:700 1.2rem/1.4 Merriweather,Georgia,serif}.sqp dl{display:grid;grid-template-columns:max-content 1fr;gap:.35rem 1.2rem;margin:0 0 1rem}.sqp dt{color:var(--sqp-meta)}.sqp dd{margin:0;overflow-wrap:anywhere}'
        . '.sqp-no{display:block;color:var(--sqp-meta);margin-top:.2rem}.sqp-card.mk{border-left-color:#8FBFA4}.sqp-card.mk .sqp-say{font:400 1rem/1.5 Inter,system-ui,sans-serif}.sqp-card.mk dl{margin:0}'
        . '.sqp-sent{margin:3px 0 0;background:var(--sqp-card);border:1px solid var(--sqp-edge)}.sqp-sent h2{font:600 1rem Inter,system-ui,sans-serif;margin:0;padding:.6rem 1.2rem;background:var(--sqp-edge)}.sqp-sent p{margin:0;padding:.8rem 1.2rem;white-space:pre-wrap;overflow-wrap:anywhere}'
        . '.sqp-btn{display:inline-flex;align-items:center;border-radius:99px;border:1px solid var(--sqp-brown);background:var(--sqp-brown);color:#E4DCC5;padding:.45rem 1.1rem;min-height:40px;font:600 .9rem Inter,system-ui,sans-serif;cursor:pointer}'
        . '.sqp-nx{margin:0 0 .8rem}.sqp-back{display:inline-flex;align-items:center;border-radius:99px;border:1px solid var(--sqp-brown);background:var(--sqp-brown);color:#E4DCC5;padding:.45rem 1.1rem;min-height:40px;font:600 .9rem Inter,system-ui,sans-serif;text-decoration:none;margin-top:.8rem}'
        . '@media(max-width:767px){.sqp dl{grid-template-columns:1fr;gap:.1rem}.sqp dd{margin-bottom:.45rem}.sqp-ttl h1{font-size:1.3rem}.sqp-card{padding:.8rem .7rem;border-radius:.5rem}.sqp-say{font-size:1.05rem}}</style>';
    $h .= '<div class="sqp tv-bleed" data-private="' . $e($see) . '"><div class="sqp-ttl"><a href="' . $e($back) . '" title="Back to the queue" aria-label="Back to the support queue"><svg viewBox="0 0 24 24"><path d="M20 12H5M11 5l-7 7 7 7"/></svg></a>'
        . ($see === 'maker' ? '<div><h1>' . $e((string) (($t['made_subject'] ?? null) !== null ? $t['made_subject'] : $t['subject'])) . '</h1><span class="sqp-no">' . $e((string) $t['ticket_no']) . '</span></div>' : '<h1>' . $e((string) $t['ticket_no']) . '</h1>') . '</div>'
        . '<div class="sqp-card' . ($see === 'maker' ? ' mk' : '') . '"><p class="sqp-say">' . $e($see === 'maker' ? SupportQueue::MAKER_LINE : (defined('SupportQueue::PRIVATE_LINE') ? SupportQueue::PRIVATE_LINE : 'This ticket is private to the people working on it. Ask the Project Manager if you need it.')) . '</p>'
        . ($see === 'maker' ? '<p class="sqp-nx"><b>Next:</b> ' . $e((string) $t['status'] === 'Incoming' ? 'the Project Manager picks it up when its turn comes. Nothing is needed from you.' : 'the people working on it carry it on. Nothing is needed from you.') . '</p>' : '')
        . '<dl><dt>Status</dt><dd>' . $e((string) $t['status']) . '</dd><dt>' . ($see === 'maker' ? 'Owner' : 'Assigned') . '</dt><dd>' . $e((string) $t['assigned'] !== '' ? (string) $t['assigned'] : 'Unassigned') . '</dd></dl>';
    if ($see === 'maker') {   // 22313 (new-made-member): what they sent, and nothing added after it
        $h .= '<a class="sqp-back" href="' . $e($back) . '">Back to the list</a></div><div class="sqp-sent"><h2>What you sent</h2><p>' . $e((string) $t['request']) . '</p>';
    } else {
        $h .= '<button type="button" class="sqp-btn" data-sqp-ask="' . (int) $t['id'] . '">Ask the Project Manager</button><p class="sqp-done" role="status" hidden></p>'
            . '<script>(function(){var b=document.querySelector("[data-sqp-ask]");if(!b)return;var A=window.TvAsk||{};b.addEventListener("click",function(){var s=b.nextElementSibling;A.busy&&A.busy(b,true);'
            . 'fetch("/api/auth/session.php",{credentials:"include"}).then(function(x){return x.json()}).then(function(k){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":k.csrf_token||""},body:JSON.stringify({act:"ask_pm",id:+b.dataset.sqpAsk,tz:Intl.DateTimeFormat().resolvedOptions().timeZone})})})'
            . '.then(function(r){return r.json().then(function(j){return[r.ok,j]})}).then(function(x){A.busy&&A.busy(b,false);if(!x[0])throw new Error((x[1]&&(x[1].error||x[1].message))||"It wasn\'t sent.");b.hidden=true;s.hidden=false;var w=new Date().toISOString();s.textContent="Sent to the Project Manager, "+(window.TvTime?TvTime.fmt(w,TvTime.zone(),false,true):new Date(w).toLocaleString([],{month:"numeric",day:"numeric",year:"2-digit",hour:"numeric",minute:"2-digit",timeZoneName:"short"}))+"."})'
            . '.catch(function(err){A.busy&&A.busy(b,false);A.say&&A.say(err.message+" Try again, or tell the Project Manager.")})})})();</script>'
            . '<script src="/js/tv-time.js?v=' . (int) @filemtime(__DIR__ . '/../../website/js/tv-time.js') . '" defer></script>';   // R27: the Sent time in the viewer's zone, labelled
    }
    return $h . '</div></div>';
}

function tv_support_ticket_page(PDO $pdo, array $t, string $csrfNote = ''): string
{
    // #2549 (the CTO's ruling 22848): without the check of who can see a ticket, the page shows nothing of it: it fails closed, never open
    if (!method_exists('SupportQueue', 'access')) return '<div class="sqp tv-bleed" data-private="outside"><p class="sqp-say">' . tv_w_e(defined('SupportQueue::PRIVATE_LINE') ? SupportQueue::PRIVATE_LINE : 'This ticket is private to the people working on it. Ask the Project Manager if you need it.') . '</p><p><a href="/admin/dashboard/support">Back to the support queue</a></p></div>';
    if (($p = tv_support_private_page($pdo, $t)) !== '') return $p;   // #2525 fix c, d: nothing past this line for a login outside a restricted ticket
    $e = 'tv_w_e'; $id = (int) $t['id']; $no = (string) $t['ticket_no']; $back = '/admin/dashboard/support';
    // #2379 (Jason's screenshot 2026-12-24: 13:15 UTC read "1:15 PM"): the page never loaded js/tv-time.js, so the server's UTC text showed, unlabelled.
    // The script is loaded below (the server's text stays v3's short form, painted in the viewer's zone on load).
    // R27: the moment goes out as ISO and js/tv-time.js writes it in the viewer's zone, labelled; data-tv-short gives v3's "12/17/26 4:05 PM MST" (the server's text is only the no-script fallback, never a fixed zone)
    // #2379 (UI/UX review, 45f3d0d): one form everywhere on the page, v3's short one ("12/24/26 6:15 AM MST"), the date-only fields too
    // #2379 (PM move 20967, R27 as written): a time shows in the zone stored with it (data-tz: the device's zone where it happened), else the viewer's
    $time = fn (string $at, string $fmt = 'n/j/y g:i A', string $tz = '') => '<time datetime="' . $e(gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($at . ' UTC'))) . '" data-tv-time data-tv-short' . (preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate($fmt, (int) strtotime($at . ' UTC'))) . '</time>';
    $badge = tv_support_badge((int) $t['priority'], (int) $t['tier']);
    $ttl = SupportQueue::shortTitle($t); if ($ttl === '') $ttl = (string) $t['ticket_no'];
    // #2563 (design #2487 B15): the title's pencil, beside the heading at both widths; its form asks the new title and why (kept on the thread, with Undo)
    $ttWhy = $t['merged_into'] !== null ? 'It is merged into another ticket: rename that one' : '';
    $tpen = '<button class="st-ic st-tpen" type="button" data-st="ttledit" aria-controls="st-ttlform"' . ($ttWhy !== '' ? ' disabled title="' . tv_w_e($ttWhy) . '" aria-label="Change the title: ' . tv_w_e($ttWhy) . '"' : ' title="Change the title" aria-label="Change the title"') . '><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg></button>';
    $tform = $ttWhy !== '' ? '' : '<div class="st-rf st-ttf" id="st-ttlform" role="group" aria-label="Change the title" hidden><label for="ttl-v">Title <span class="st-hint">(a few words; at most ' . SupportRun::titleMax() . ' characters. The subject stays as it was sent)</span></label>'
        . '<input id="ttl-v" maxlength="' . SupportRun::titleMax() . '" value="' . tv_w_e($ttl) . '" autocomplete="off" data-spell><label for="ttl-why">Why (kept on the thread)</label><input id="ttl-why" autocomplete="off" data-spell>'
        . '<p class="ak-note" data-st-ttl hidden></p><div class="row"><button class="st-b fill" type="button" data-st="ttlapply">Save title</button><button class="st-b" type="button" data-st="ttlcancel">Cancel</button></div></div>';   // #2527 r3b (C4): the ticket's short title is its heading (and its tab: admin/support-ticket.php); the Subject stays the record
    $b = SupportQueue::badge((int) $t['priority'], (int) $t['tier']);
    $stat = (string) $t['status'] . ((string) $t['status'] === 'Pending' && (string) $t['pending_kind'] !== '' ? ' · ' . (SupportQueue::PENDING[$t['pending_kind']] ?? '') : '');
    $who = (string) $t['assigned'] !== '' ? (string) $t['assigned'] : 'Unassigned';
    $fd = tv_support_founder($pdo, $t); $fw = $fd !== null && $fd['wait'] !== null; $wait = SupportQueue::waitingOn($pdo, $t, $fd !== null && $fd['jason']);   // Jason, 2026-12-24 (#2263 move 20666): an Escalated ticket names the role it waits on at its tier; Jason only at Tier V
    $tasks = $pdo->prepare('SELECT * FROM support_tasks WHERE ticket_id = ? ORDER BY id'); $tasks->execute([$id]); $tasks = $tasks->fetchAll(PDO::FETCH_ASSOC);
    $one = SupportQueue::standing($pdo, $t, tv_support_viewer()); [$cnt, $done] = $one['tasks'];   // #2527: the count the list shows (taskCounts: a withdrawn task leaves both numbers, move 22183 (8))
    $thread = array_reverse(SupportQueue::thread($pdo, $id));
    $moves = SupportQueue::moves($t); $noMove = $fw ? tv_support_wait_status($fd['jason']) : 'No status change is open from ' . $stat;   // #2445
    $areas = array_combine(SupportQueue::areas(), array_map('tv_support_area', SupportQueue::areas()));
    $sel = function (string $f, array $opts, $cur, string $cls = '') use ($e) { return '<select data-f="' . $e($f) . '" class="' . $cls . '">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e((string) $k) . '"' . ((string) $k === (string) $cur ? ' selected' : '') . '>' . $e((string) $v) . '</option>', array_keys($opts), $opts)) . '</select>'; };
    $tgl = '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    $chev = '<span class="ch"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></span>';
    $off = fn (string $why) => ' disabled title="' . $e($why) . '"';
    $pen = '<svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>';
    // #2263 B1: the tier is the Project Manager's and the Founder's (greyed with the reason for anyone else); the Done-when is one line here, its text in the fold
    $tierWhy = SupportRun::tierWhy();
    [$dw, $dwFrom] = SupportRun::doneWhenOf($pdo, $t);
    $dwN = $dw === '' ? 0 : count(array_filter(preg_split('/\R/', $dw), fn ($x) => trim($x) !== ''));
    $dwLine = $dw === '' ? 'None set yet' : ($dwN === 1 ? '1 item' : $dwN . ' items') . ' · from ' . $dwFrom;
    $vfWhy = SupportRun::verifyWhy($pdo, $t);   // #2263 B2: Verify now, greyed with its reason when the ticket has no Done-when (or one is under way)
    $dgWhy = SupportQueue::diagnoseWhy($t); $esWhy = SupportQueue::escalateWhy($t); $tkWhy = SupportQueue::taskWhy($t); $mdWhy = SupportQueue::markDoneWhy($pdo, $t); $rpWhy = SupportQueue::replyWhy($t); $bxLogin = class_exists('Auth') ? (int) (Auth::currentUserId() ?? 0) : 0; $bxMember = (string) ($t['visibility'] ?? '') === 'restricted';   // #2531: drafts are this login's; a member's ticket keeps them only until the tab closes (#2525's stored setting)
    $rcWhy = $t['merged_into'] !== null ? 'It is merged into another ticket: record it there' : ((string) $t['status'] === 'Closed' ? 'It is closed: reopen it first' : ''); $bxWait = (string) $t['status'] === 'Pending' && (string) $t['pending_kind'] === 'requester';
    $bxo = fn (string $box, string $label, string $why, bool $menu = false) => '<button' . ($menu ? '' : ' class="st-b"') . ' type="button" data-bx-open="' . $box . '"' . ($why !== '' ? $off($why) : '') . '>' . $label . '</button>';   // #2531: Reply and Record are two actions (P2)
    // r4a's buttons: each is live when the engine would take it, and greyed with the reason when not (R23: never hidden)
    $act = fn (string $st, string $label, string $why, string $cls = '') => '<button class="st-b' . $cls . '" type="button" data-st="' . $st . '"' . ($why !== '' ? $off($why) : '') . '>' . $label . '</button>';
    $mi = fn (string $st, string $label, string $why) => '<button type="button" data-st="' . $st . '"' . ($why !== '' ? $off($why) : '') . '>' . $label . '</button>';

    $css = '<style>'
        . '.st{--st-card:var(--tv-card,#F6F1E4);--st-sec:var(--tv-sec,#EDE6D5);--st-edge:var(--tv-line,#DBD2BA);--st-ink:var(--tv-ink,#2A1D14);--st-meta:var(--tv-meta,#5E4F3C);--st-brown:#92400E;--st-red:#a62b2b;--st-copper:#C85A17;--st-blue:#3B5A6B}.st *{box-sizing:border-box}'
        . '.st svg.i{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex:none;vertical-align:middle}'
        . '.st-ttl{display:flex;align-items:center;gap:.7rem;margin:0 0 .8rem}.st-mtw{display:none}.st-ttf{grid-column:1/-1;border:1px solid var(--st-edge);border-radius:.3rem;box-sizing:border-box;min-width:0}.st-ttf label{display:block;font-weight:600;margin:.3rem 0 .2rem}.st-ttf label .st-hint{font-weight:400;color:var(--st-meta);white-space:normal}.st-ttf input{width:100%;max-width:40rem;box-sizing:border-box}.st-ttf .row{margin-top:.5rem}.st-ttl h1{font-size:1.6rem;line-height:1.25;margin:0;min-width:0;overflow-wrap:anywhere}.st-ttl .sq-badge,.st-ttl>span{flex:none}.st-ttl a{color:var(--st-ink);display:grid;place-items:center}.st-ttl svg.i{width:28px;height:28px;stroke-width:2.4}'
        . '.st-t{display:grid;grid-template-columns:minmax(0,420px) minmax(0,1fr);gap:1.6rem;align-items:start}'
        . '.st details.blk{border:1px solid var(--st-edge);background:var(--st-card);margin-bottom:.7rem}.st details.blk>summary{list-style:none;cursor:pointer;background:var(--st-edge);padding:.45rem .7rem;font-weight:700;font-size:.95rem;display:flex;align-items:center;gap:.5rem}'
        . '.st details.blk>summary::-webkit-details-marker{display:none}.st summary .ch{order:99;display:inline-grid;transition:transform 150ms ease-out}.st details[open]>summary .ch{transform:rotate(180deg)}.st summary .sp{flex:1}'
        . '.st table.sum{width:100%;border-collapse:collapse}.st table.sum th{background:var(--st-edge);text-align:left;font-size:.85rem;font-weight:600;padding:.4rem .7rem;width:1%;white-space:nowrap}.st table.sum td{padding:.4rem .7rem;border:1px solid var(--st-edge)}.st table.sum select{width:100%;font:inherit}'
        . '.st-top{display:flex;gap:.5rem;align-items:center;margin-bottom:.6rem;flex-wrap:wrap}.st-top .sp{flex:1}'
        . '.st-dd{display:inline-flex;align-items:stretch;border:1px solid #8D7E68;border-radius:.3rem;overflow:hidden;background:var(--st-card)}.st-dd label{background:var(--st-brown);color:#E4DCC5;padding:.3rem .5rem;text-transform:uppercase;font-size:.8rem;display:flex;align-items:center}.st-dd select{font:inherit;border:0;background:var(--st-card);color:var(--st-ink);padding:.3rem .5rem;max-width:16rem;min-height:34px}.st-dd select[disabled]{max-width:21rem;opacity:.6;cursor:not-allowed}.st-dd.stat{max-width:100%}.st-dd.stat select,.st-dd.stat select[disabled]{max-width:none;min-width:0;flex:0 1 auto}.st-waitl>p{margin:.3rem 0;overflow-wrap:anywhere}.st-waitl .hd{font-weight:600}.st-waitl .sm{font-size:.82rem}.st-waitl .row{display:flex;gap:.5rem;margin:.5rem 0;flex-wrap:wrap}'
        . '.st-ynote{margin:.4rem 0 0;font-size:.8rem;color:var(--st-meta);overflow-wrap:anywhere}.st-rl .st-ynote{margin:.4rem 0;font-size:.86rem;color:var(--st-ink)}.st-rl .rq{margin:0 0 .4rem;font-weight:600}.st-rl fieldset{border:0;padding:0;margin:0 0 .4rem}.st-rl legend{font-weight:600;padding:0;margin-bottom:.3rem}.st-rl .pk{display:flex;gap:.6rem;align-items:flex-start;border:1px solid #8D7E68;border-radius:.4rem;padding:.6rem;margin:0 0 .4rem;font-size:.9rem;color:var(--st-ink);cursor:pointer}.st-rl .pk input{width:auto;min-height:0;margin:.2rem 0 0;flex:none}'
        . '.st :is(.st-waitl,.st-rl,#st-thread) a{color:inherit;overflow-wrap:anywhere;word-break:break-word}.st .lk{background:none;border:0;padding:.7rem 0 .3rem;font:inherit;font-size:.82rem;color:var(--st-ink);text-decoration:underline;cursor:pointer}.st [hidden]{display:none!important}.st-rl #rl-pickno{margin:0 0 .4rem;color:var(--st-red);font-weight:600}'
        . '.st-b{display:inline-flex;align-items:center;gap:.3rem;border-radius:99px;border:1px solid var(--st-brown);background:transparent;color:var(--st-brown);padding:.35rem 1.1rem;min-height:34px;font:600 .82rem Inter,system-ui,sans-serif;text-transform:uppercase;cursor:pointer;text-decoration:none}.st-b.fill{background:var(--st-brown);color:#E4DCC5}.st-b[disabled]{opacity:.5;cursor:not-allowed}'
        . '.st-req{padding:.7rem}.st-req p{margin:.2rem 0}.st-req input{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:34px}'
        . '.st table.g{width:100%;border-collapse:collapse}.st table.g th{background:var(--st-sec);text-align:left;font-weight:600;font-size:.8rem;padding:.35rem .6rem;white-space:nowrap}.st table.g td{padding:.35rem .6rem;border-top:1px solid var(--st-edge);vertical-align:middle}'
        . '.st .ts{color:var(--st-meta);white-space:nowrap}.st .chip{display:inline-block;border:1px solid var(--st-edge);background:var(--st-card);border-radius:99px;padding:.05rem .55rem;font-size:.75rem;white-space:nowrap}'
        . '.st-acts{display:flex;gap:.6rem;justify-content:flex-end;margin:0 0 .7rem;flex-wrap:wrap}.st-mvp{margin:0 0 .7rem;padding:.7rem;background:var(--st-card);border:1px solid var(--st-edge);display:none}.st-mvp.on{display:block}.st .vh{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}'
        . '.st-mvp label{display:block;font-size:.8rem;color:var(--st-meta);margin:.4rem 0 .15rem}.st-mvp input,.st-mvp select{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:34px}.st-mvp .row{display:flex;gap:.5rem;margin-top:.6rem}'
        . '.st-shall{background:none;border:0;color:var(--st-brown);text-decoration:underline;cursor:pointer;padding:.4rem .6rem;font:inherit}.st .hid{display:none}'
        . '.st-badge svg{width:26px;height:26px;vertical-align:middle}'
        . '.sq-badge svg{width:26px;height:26px;vertical-align:middle}.sq-badge text{font:700 9px Inter,system-ui,sans-serif;text-anchor:middle;stroke:none}.sq-b1 svg{fill:var(--st-red);stroke:var(--st-red)}.sq-b1 text{fill:#F6F1E4}.sq-b2 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--st-copper);stroke-width:2}.sq-b3 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--st-blue);stroke-width:2}.sq-b4 svg{fill:var(--tv-card-a,#F6F1E4);stroke:var(--st-meta);stroke-width:2}.sq-b2 text,.sq-b3 text,.sq-b4 text{fill:var(--st-ink)}'
 . '.st-ic{background:none;border:0;color:var(--st-brown);display:inline-grid;place-items:center;width:30px;height:30px;border-radius:50%;cursor:pointer;padding:0;flex:none}.st-ic svg.i{width:16px;height:16px}'
        . '.st-sj{display:flex;align-items:center;gap:.4rem;min-width:0;flex:1 1 auto}.st-sj .t{min-width:0;white-space:normal;overflow-wrap:anywhere}.st-sj input{flex:1;min-width:0;font:400 .9rem Inter,system-ui,sans-serif;border:1px solid #8D7E68;border-radius:.3rem;padding:.2rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:30px}.st-sj [hidden]{display:none}'
        . '.st table.g td.ck,.st table.g th.ck{width:34px;padding-right:0}.st table.g td.ag{min-width:8.5rem;max-width:28rem;white-space:normal;overflow-wrap:anywhere}.st table.g td.stt{white-space:nowrap}.st table.g .tn{display:block}'
        . '.st .tg{width:26px;height:26px;border-radius:50%;border:1px solid var(--st-brown);background:var(--st-card);color:var(--st-brown);display:inline-grid;place-items:center;padding:0;cursor:pointer}.st .tg svg.i{width:16px;height:16px;transition:transform 150ms ease-out}.st .tg[aria-expanded=true] svg{transform:rotate(180deg)}'
        . '.st .tk-note{overflow-wrap:anywhere;margin:.35rem 0}.st .tk-b a{color:inherit;overflow-wrap:anywhere;word-break:break-word}@media (min-width:768px){.st .tk-only-m{display:none}}'   // #2456
        . '.st table.g tr.tdet td{background:var(--st-sec);padding:.5rem .9rem .6rem 3.4rem;font-size:.86rem}.st .tdet p{margin:.15rem 0}.st table.g tr[hidden]{display:none}'
        . '.st details.grp{border-top:1px solid var(--st-edge)}.st details.grp>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:.5rem;padding:.4rem .7rem;font-weight:600;font-size:.82rem;background:var(--st-sec)}.st details.grp>summary::-webkit-details-marker{display:none}.st .cnt2{font-weight:400;color:var(--st-meta)}'
        . '.st .rel ul{list-style:none;margin:0;padding:0}.st .rel li{display:grid;grid-template-columns:auto auto minmax(0,1fr) auto;gap:.1rem .5rem;align-items:center;padding:.4rem .7rem;border-top:1px solid var(--st-edge)}.st .rel li input{margin:0;width:18px;height:18px}.st .rel li .sq-badge svg{width:22px;height:22px}'
        . '.st .rel li .rn{min-width:0;overflow:hidden}.st .rel li .rn a{font-weight:600;font-size:.8rem;display:block;white-space:nowrap;color:var(--st-ink)}.st .rel li .rs{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.82rem}.st .rel li.merged .rs{text-decoration:line-through;color:var(--st-meta)}.st .rel .why{grid-column:3 / 5;font-size:.75rem;color:var(--st-meta)}.st .rel .why button{background:none;border:0;color:var(--st-brown);text-decoration:underline;cursor:pointer;font:inherit;padding:0 .3rem}.st .rel .none{padding:.6rem .7rem;margin:0;font-size:.82rem;color:var(--st-meta)}'
        . '.st-rb{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;padding:.5rem .7rem;border-top:1px solid var(--st-edge);background:var(--st-sec)}.st-rb[hidden]{display:none}.st-rb .sel{font-size:.8rem;color:var(--st-meta);flex-basis:100%}.st-rb .st-b{padding:.25rem .8rem;min-height:30px;font-size:.75rem}.st-rb .mo2{display:none}'
        . '.st .st-tm{padding:.35rem .6rem}.st .st-tm[hidden]{display:none}.st .more{position:relative}.st .more>summary{list-style:none;cursor:pointer}.st .more>summary::-webkit-details-marker{display:none}.st .more .menu{position:absolute;right:0;top:110%;background:var(--st-card);border:1px solid var(--st-edge);z-index:12;min-width:14rem;display:flex;flex-direction:column}.st .more .menu button{background:none;border:0;text-align:left;padding:.55rem .8rem;font:inherit;cursor:pointer;min-height:44px;color:var(--st-ink)}'
        . '.st-rf{padding:.6rem .7rem;border-top:1px solid var(--st-edge);background:var(--st-card)}.st-rf[hidden]{display:none}.st-rf label{display:block;font-size:.8rem;color:var(--st-meta);margin:.3rem 0 .15rem}.st-rf input,.st-rf select{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);min-height:34px}.st-rf .row{display:flex;gap:.5rem;margin-top:.5rem}'
        . '.st .undo{padding:.4rem .7rem;font-size:.8rem;border-top:1px solid var(--st-edge);background:var(--st-card)}.st .undo[hidden]{display:none}'
        . '.st table.sum td.dw,.st table.sum td.tr{display:flex;align-items:center;gap:.3rem;min-width:0}.st table.sum td.dw .dwl,.st table.sum td.tr .tv{flex:1 1 auto;min-width:0;overflow-wrap:anywhere}.st table.sum tr.dwf td{background:var(--st-sec);font-size:.86rem;overflow-wrap:anywhere}.st table.sum tr.dwf p{margin:.15rem 0}.st table.sum tr[hidden]{display:none}.st .st-ic[disabled]{opacity:.45;cursor:not-allowed}'
        . '.st-rf textarea{width:100%;font:inherit;border:1px solid #8D7E68;border-radius:.3rem;padding:.3rem .5rem;background:var(--st-card);color:var(--st-ink);box-sizing:border-box}.st-rl{margin:0 0 .7rem;border:1px solid var(--st-edge)}'
        . '.st .st-b.sm{padding:.1rem .6rem;min-height:26px;font-size:.72rem;margin-left:.4rem}.st .tdet .row{display:flex;gap:.5rem;margin-top:.4rem}'
        . '.st-dwsz{margin:.25rem 0 0;font-size:.8rem;color:var(--st-meta);white-space:normal;overflow-wrap:anywhere}.st-dwsz.over,.st-dwov{color:#8f5600}.st-dwov b{font-weight:600}.st-dwov .st-ic{vertical-align:middle;margin-left:.25rem}.st-waitl{margin:0 0 .7rem;padding:.45rem .7rem;border:1px solid var(--st-edge);border-left:3px solid var(--st-copper);background:var(--st-card);font-size:.86rem;overflow-wrap:anywhere}.st-dwnow{margin:.5rem 0 0;padding:.5rem .6rem;background:var(--st-sec);font-size:.88rem}.st-dwnow ol{margin:.3rem 0 0;padding-left:1.3rem}.st-dwnow li{margin:.15rem 0;overflow-wrap:anywhere}.st-dwnow .ts{font-size:.78rem}'
        . '.st-mh,.st-mtop,.st-sbar,.st-mtt{display:none}.st td.ag .st-b{margin-left:.5rem}'
        . '.st .tw{display:block;font-weight:600;overflow-wrap:anywhere;white-space:normal}.st .tu{display:block;font-size:.78rem;color:var(--st-meta)}.st .cnt2.r{margin-left:auto}.st .chip .sq-wh{margin-right:.25rem}'   // #2527 r3b: a task\'s words, then its number and start (t6-running)
        . '.st .thb{display:flex;flex-wrap:wrap;align-items:center;gap:.3rem .8rem;padding:.4rem .7rem;font-size:.82rem;color:var(--st-meta);border-bottom:1px solid var(--st-edge)}.st .thb label{margin-left:auto;display:inline-flex;align-items:center;gap:.35rem;min-height:30px;color:var(--st-ink);cursor:pointer}.st .thb input{width:18px;height:18px}'
        . '.st #st-thread:not(.sys) tr.hrow.sys,.st #st-thread:not(.sys) tr.hrow.sys+tr.tdet{display:none}.st tr.tdet .raw{font-family:ui-monospace,monospace;font-size:.78rem;overflow-wrap:anywhere;white-space:pre-wrap}'   // #2527 r3b (B2): system steps behind the switch; the raw line in its fold

        . '@media (max-width:767px){.st-waitl{order:1;margin:0 3px}.st-waitl .st-b{min-height:44px}.r:has(#st-rl:not([hidden])) #st-wait :is(.q,.row){display:none}}'
        . '@media (max-width:767px){.st{padding-bottom:5.5rem}.st-ttl{display:none}.st-mtw{display:flex;align-items:center;gap:.3rem;order:-1}.st-mtw .st-tpen{margin:.2rem .5rem 0 0}.st-ttf{order:-1;margin:0 3px;align-self:stretch;width:auto}.st-mtt{display:block;flex:1;min-width:0;margin:.2rem .5rem 0;font-size:1.25rem;font-weight:700;line-height:1.25;overflow-wrap:anywhere}.st-t{display:flex;flex-direction:column;gap:3px;clear:both;width:100%}.st-t>.r{display:contents}.st-t>.l{order:6;width:100%}'
        . '.st-mh{display:flex;align-items:center;gap:.5rem;padding:.3rem .5rem;order:0;min-width:0;width:100%;max-width:100%}.st-mh>*{flex:none}.st-mh a{color:var(--st-ink);display:grid;place-items:center}.st-mh svg.i{width:22px;height:22px;stroke-width:2.3}.st-mh b{flex:1 1 auto;min-width:0;font-size:.9rem;white-space:normal;overflow-wrap:anywhere}.st-mh .chip{max-width:9.5rem;white-space:normal;text-align:center;border-radius:.7rem;line-height:1.25;padding:.15rem .55rem}'
        . '.st-mtop{display:flex;gap:.4rem;order:1;padding:.2rem 3px}.st-mtop .st-b{flex:1;justify-content:center}.st-acts{display:none}.st-top .st-b,.st-top .sp,.st-top .st-dd.stat{display:none}.st-top{order:1;padding:0 3px;margin:0}.st-mvp{order:1;margin:0 3px}.r>.rq-b{order:2}.r>.tk-b{order:3}.r>.th-b{order:4}'
        . '.st details.blk{border-radius:.5rem;overflow:hidden;margin-bottom:0;width:100%;align-self:stretch}'
        . '.st table.sum select{font-size:.82rem;padding-right:0}.st table.sum tr.dwf{grid-template-columns:1fr}.st table.sum tr.dwf[hidden]{display:none}.st-rl{order:1;margin:0 3px}'
        . '.st table.sum tr{display:grid;grid-template-columns:6.5rem 1fr;border-bottom:1px solid var(--st-edge)}.st table.sum,.st table.sum tbody{display:block}.st table.sum th{width:auto;text-align:left}.st table.sum td{border:0}'
        . '.st table.g tr.trow{display:grid;grid-template-columns:auto minmax(0,1fr) auto auto;gap:0 .5rem;align-items:center;padding:.5rem .6rem;border-top:1px solid var(--st-edge)}.st table.g tr.trow .ts,.st table.g tr.trow .dash,.st table.g tr.trow td.ag{display:none}.st table.g .tn{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.st table.g tr.tdet{display:block}.st table.g tr.tdet[hidden]{display:none}.st table.g tr.tdet td{display:block;padding:.3rem .8rem .6rem 2.4rem}.st table.g tr.trow td.ck{width:auto}.st table.g td.ag{min-width:0}'
        . '.st table.g tr.hrow td.ts,.st table.g tr.hrow td.ag{display:block;font-size:.75rem}.st-rb .x3{display:none}.st-rb .mo2{display:inline-flex}'
        . '.st table.g,.st table.g tbody{display:block}.st table.g thead{display:none}.st table.g tr{display:grid;grid-template-columns:1fr;padding:.5rem .6rem;border-top:1px solid var(--st-edge)}.st table.g td{border:0;padding:0}'
        . '.st-sbar{display:flex;position:fixed;left:0;right:0;bottom:0;gap:.5rem;padding:.5rem .7rem;background:var(--st-sec);border-top:1px solid var(--st-edge);z-index:9}.st-sbar .st-b{flex:1;justify-content:center}}'
        . '.st .st-shall{display:none}.st .st-shall[hidden]{display:none!important}.st #st-thread:not(.all) tr.hrow.x3{display:none}.st .latest{display:none}.st-sbar .more{position:relative;flex:none}.st-sbar .more>summary{min-width:48px;justify-content:center}.st-sbar .more .menu{top:auto;bottom:110%}'
        . '@media (min-width:768px){.st-mvp .only-m{display:none}.st .st-shall.d{display:inline-block}}'
        . '@media (max-width:767px){.st .st-shall.m{display:inline-block}.st #st-thread:not(.all) tr.hrow.x1{display:none}.st .latest{display:block;font-weight:400;text-transform:none;font-size:.8rem;color:var(--st-meta);flex-basis:100%;order:100;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.st details[open] .latest{display:none}.st details.th-b>summary{flex-wrap:wrap}.st-sbar .st-b,.st-sbar .more>summary{min-height:44px}}</style>';

    $h = $css . '<div class="st tv-bleed" id="st" data-id="' . $id . '" data-no="' . $e($no) . '">'
        . '<div class="st-ttl"><a href="' . $e($back) . '" title="Back to the queue" aria-label="Back to the queue"><svg class="i" viewBox="0 0 24 24"><path d="M20 12H5M11 5l-7 7 7 7"/></svg></a><h1 id="st-h1">' . $e($ttl) . '</h1>' . $tpen . $badge . '</div>'
        . '<div class="st-t"><div class="st-mtw"><div class="st-mtt" role="heading" aria-level="1">' . $e($ttl) . '</div>' . $tpen . '</div>' . $tform . '<div class="st-mh"><a href="' . $e($back) . '" aria-label="Back to the queue"><svg class="i" viewBox="0 0 24 24"><path d="M20 12H5M11 5l-7 7 7 7"/></svg></a><b>' . $e($no) . '</b>' . $badge . '<span class="chip">' . $e($stat) . '</span></div>'
        . '<div class="st-mtop"><button class="st-b' . ($fw ? '' : ' fill') . '" type="button" data-st="mvopen"' . ($moves ? '' : $off($noMove)) . '>Change status</button>' . $act('diag', 'Diagnostic', $dgWhy) . '</div>';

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
        . '<tr><th>Assigned</th><td>' . $e($who) . '</td></tr>' . (((string) $t['pending_detail'] !== '' && !$fw) || $wait !== '' ? '<tr><th>Waiting on</th><td>' . ((string) $t['pending_detail'] !== '' && !$fw ? '<small>' . $e((string) $t['pending_detail']) . '</small>' : '') . ($wait !== '' ? ((string) $t['pending_detail'] !== '' && !$fw ? '<br>' : '') . '<small class="st-wait">' . $e($wait) . '</small>' : '') . '</td></tr>' : '')   // #2527 r3b (C3): the status shows once, by the actions; what it waits on stays here
        . '<tr><th>Date</th><td>' . $time((string) $t['at'], 'n/j/y g:i A', (string) ($t['tz'] ?? '')) . '</td></tr><tr><th>Due</th><td>' . $e(gmdate('n/j/y', (int) strtotime((string) $t['due_at'] . ' UTC'))) . ', end of day UTC<span class="due-mine" data-due="' . $e(gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $t['due_at'] . ' UTC'))) . '"></span></td></tr>'
        . '<tr><th>Tier</th><td class="tr"><span class="tv" id="st-tierv">' . $e(SupportQueue::TIERS[(int) $t['tier']] ?? (string) $t['tier']) . '</span><button class="st-ic" type="button" data-st="tieredit"' . ($tierWhy !== '' ? $off($tierWhy) . ' aria-label="Change the tier: ' . $e($tierWhy) . '"' : ' title="Change the tier" aria-label="Change the tier"') . '>' . $pen . '</button></td></tr>'
        . '<tr><th>Done-when</th><td class="dw"><span class="dwl">' . $e($dwLine) . '</span>' . ($dw !== '' ? '<button class="tg" type="button" data-st="dwtg" aria-expanded="false" aria-controls="st-dwf" aria-label="Show the Done-when">' . $tgl . '</button>' : '') . '<button class="st-ic" type="button" data-st="dwedit" title="Edit the Done-when" aria-label="Edit the Done-when">' . $pen . '</button></td></tr>'
        . ($dw !== '' ? '<tr class="dwf" id="st-dwf" hidden><td colspan="2"><p>' . nl2br($e($dw)) . '</p><p class="ts">From ' . $e($dwFrom) . '</p></td></tr>' : '')
        . '</tbody></table>'
        // B1: the two Details forms, in place under the table: each says why, and the Done-when names what it carries out
        . '<div class="st-rf" id="st-dwform" hidden><label for="dw-text">Done-when (one item a line)</label><textarea id="dw-text" rows="5" data-spell aria-describedby="dw-size">' . $e($dw) . '</textarea>'
            . '<p class="st-dwsz" id="dw-size" aria-live="polite" data-st-dwsize data-max="' . SupportRun::DONE_WHEN_MAX . '" data-items="' . SupportRun::VERIFY_ITEMS_MAX . '" data-item="' . SupportRun::VERIFY_ITEM_MAX . '">Up to ' . number_format(SupportRun::DONE_WHEN_MAX) . ' characters; Verify reads up to ' . SupportRun::VERIFY_ITEMS_MAX . ' items of up to ' . number_format(SupportRun::VERIFY_ITEM_MAX) . ' characters each.</p>'
        . '<label for="dw-cite">Citation: the ruling or approval it carries out (a move, a decision, a message)</label><input id="dw-cite" autocomplete="off" placeholder="#2263 move 20636">'
        . '<label for="dw-why">Why (kept on the thread)</label><input id="dw-why" autocomplete="off" data-spell><p class="ak-note" data-st-dw hidden></p><div class="row"><button class="st-b fill" type="button" data-st="dwapply">Save Done-when</button><button class="st-b" type="button" data-st="dwcancel">Cancel</button></div></div>'
        . ($tierWhy === '' ? '<div class="st-rf" id="st-tierform" hidden><label for="tier-v">Tier</label><select id="tier-v">' . implode('', array_map(fn ($k, $v) => '<option value="' . $k . '"' . ((int) $k === (int) $t['tier'] ? ' selected' : '') . '>Tier ' . $v . '</option>', array_keys(SupportQueue::TIERS), SupportQueue::TIERS)) . '</select>'
            . '<label for="tier-why">Why (kept on the thread)</label><input id="tier-why" autocomplete="off" data-spell><label for="tier-cite">What it rests on (optional: a ruling, decision or record)</label><input id="tier-cite" autocomplete="off">'
            . '<p class="ak-note" data-st-tier hidden></p><div class="row"><button class="st-b fill" type="button" data-st="tierapply">Set tier</button><button class="st-b" type="button" data-st="tiercancel">Cancel</button></div></div>' : '')
        . '</details>' . $relBlock . '</div>';

    // the right column
    $mopts = '<option value="">' . $e($stat) . ($fw ? '' : ' (now)') . '</option>';
    foreach ($moves as $ev => [$lbl]) $mopts .= '<option value="' . $e($ev) . '">' . $e($lbl) . '</option>';
    $h .= '<div class="r"><div class="st-top">' . $act('diag', 'Diagnostic', $dgWhy) . $act('esc', 'Escalate', $esWhy) . '<span class="sp"></span>'
        . '<span class="st-dd stat"><label for="st-status">Status</label><select id="st-status" data-st="status"' . ($moves ? '' : $off($noMove)) . '>' . $mopts . '</select></span>'
        . '<span class="st-dd"><label for="st-pri">Priority</label>' . str_replace('data-f="priority" class=""', 'id="st-pri" data-f="priority"', $sel('priority', SupportQueue::PRIORITIES, (string) $t['priority'])) . '</span></div>'
        . tv_support_top_line($pdo, $t, $one, $fw ? tv_support_wait_box($wait, $fd) : '')   // #2527: the list's own line; the box only while he is waited for
        // the move panel: what the engine wants besides the reason (only for the event chosen)
        . '<div class="st-mvp" id="st-mvp" role="group" aria-label="Change status"><span class="only-m"><label for="st-status-m">Move to</label><select id="st-status-m" data-st="status-m">' . $mopts . '</select></span>'
        . '<div data-need="owner" hidden><label for="mv-owner">Who has it</label><input id="mv-owner" data-mv="owner" autocomplete="off"></div>'
        . '<div data-need="cite" hidden><label for="mv-cite">What it duplicates, or where it is already set (a ticket # or a decision)</label><input id="mv-cite" data-mv="cite" autocomplete="off"></div>'
        . '<div data-need="kind" hidden><label for="mv-kind">Waiting on</label><select id="mv-kind" data-mv="kind">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e($k) . '">' . $e($v) . '</option>', array_keys(array_diff_key(SupportQueue::PENDING, [SupportQueue::FOUNDER_KIND => 1])), array_diff_key(SupportQueue::PENDING, [SupportQueue::FOUNDER_KIND => 1]))) . '</select></div>'
        . '<div data-need="detail" hidden><label for="mv-detail">What, and from whom (or the ticket #, or the date)</label><input id="mv-detail" data-mv="detail" autocomplete="off"></div>'
        . '<div data-need="until" hidden><label for="mv-until">The date it resumes (YYYY-MM-DD)</label><input id="mv-until" data-mv="until" inputmode="numeric" placeholder="2026-12-30"></div>'
        . '<label for="mv-reason">Why (kept on the thread)</label><input id="mv-reason" data-mv="reason" autocomplete="off" data-spell>'
        . '<p class="ak-note" data-st-status hidden></p><div class="row"><button class="st-b fill" type="button" data-st="apply">Apply</button><button class="st-b" type="button" data-st="cancel">Cancel</button></div></div>';

    // Jason, 2026-12-24 (#2263 move 20666): the ticket shows its current Done-when, not the words it came in with; the request's own "Done when:" words
    // are shown only while nothing has replaced them (the ticket's cited set_field or its Work ticket's own), and the current items are listed under it
    $reqText = (string) $t['request']; $dwItems = SupportRun::doneWhenLines($dw);   // #21221: every line, never Verify's 20-item cap (a held one says so below)
    if ($dw !== '' && $dwFrom !== 'the request') $reqText = rtrim((string) preg_replace('/\s*Done when:\s*.+$/si', '', $reqText));
    $dwNow = $dwItems ? '<div class="st-dwnow" id="st-dwnow"><b>Done-when now</b> <span class="ts">(' . count($dwItems) . ' item' . (count($dwItems) === 1 ? '' : 's') . ', from ' . $e($dwFrom) . ')</span><ol>' . implode('', array_map(fn ($x, $k) => $k >= SupportRun::VERIFY_ITEMS_MAX ? '<li class="st-dwov">' . $e($x) . ' <b>· not read by Verify</b></li>' : '<li>' . $e($x) . '</li>', $dwItems, array_keys($dwItems))) . '</ol>'
        . (($dwP = SupportRun::doneWhenHeld($dw)) !== '' ? '<p class="st-dwov" data-st-dwover>' . $e($dwP) . ' <button class="st-ic" type="button" data-st="dwfix" title="Edit the Done-when" aria-label="Edit the Done-when">' . $pen . '</button></p>' : '') . '</div>' : '';   // #21221: never a silent cap
    $h .= '<details class="blk rq-b" id="st-req" open><summary><span class="st-sj"><span class="t" id="st-sjt">Subject: ' . $e((string) $t['subject']) . '</span><input id="st-subj" data-f="subject" value="' . $e((string) $t['subject']) . '" aria-label="Subject" data-spell hidden></span>'
        . '<button class="st-ic" type="button" data-st="sjedit" title="Edit the subject" aria-label="Edit the subject"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg></button>' . $chev . '</summary><div class="st-req"><p>' . $e((string) $t['sent_by'] !== '' ? (string) $t['sent_by'] : 'Unknown') . ' · ' . $e((string) $t['channel']) . ' · ' . $time((string) $t['at'], 'n/j/y', (string) ($t['tz'] ?? '')) . '</p>'
        . '<p>' . nl2br($e($reqText)) . '</p>' . $dwNow . '</div></details>';

    // Jason, 2026-12-24 (#2263 move 20666): finished tasks fold away under the ones that still matter; #2527 r3b (B9): Done and Withdrawn folds
    $trs = ''; $drs = ''; $wrs = ''; $nDone = 0; $nRes = 0; $nWd = 0; $nRun = 0;   // #2527 r3b (B9): open tasks as rows, then the Done and Withdrawn folds
    foreach ($tasks as $k) {
        $kst = (string) $k['status']; if ($kst === 'Running') $nRun++;
        $row = '';
        $isDone = $k['status'] === 'Done';
        $line = SupportRun::agentLine($k, $pdo);   // B1 (incident 20563): the row shows who and the state ("Support agent · Queued"); the whole line, with its reason, is in the ▾ fold
        $run = (string) $k['status'] === 'No-go' ? '<button class="st-b" type="button" data-st="trun" data-tid="' . (int) $k['id'] . '" title="Run this task again" style="padding:.1rem .6rem;min-height:26px">Run</button>' : '';
        $rk = FounderMail::taskKey($pdo, $k); $open = !in_array((string) $k['status'], ['Done', 'Withdrawn'], true); $tw = $rk !== '' ? tv_support_links($e((string) $k['task'])) : $e((string) $k['task']);   // #2456: the CEO's task of a reminder that wasn't delivered
        $iso = fn (string $x): string => $rk === '' ? $e($x) : (string) preg_replace_callback('/\b\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\b/', fn ($m) => $time(gmdate('Y-m-d H:i:s', (int) strtotime($m[0]))), $e($x));   // its moments, drawn as the thread draws them (R27)
        $short = $rk !== '' ? (string) preg_replace('/,? \d{4}-\d\d-\d\dT\d\d:.*$/s', '', $line) : $line;   // the row keeps how he was told, without the time (cut at a colon, it showed half of one)
        $wOff = $rk !== '' && $open && !($fd !== null && $fd['jason']) ? FounderMail::TASK_OFF : '';
        $row .= '<tr class="trow" data-task="' . (int) $k['id'] . '"><td class="ck">' . ($isDone ? '<span role="img" aria-label="Done">✓</span>' : '') . '</td><td><span class="tn"><span class="tw">' . $tw . '</span><span class="tu">#' . (int) $k['id'] . ' · started ' . $time((string) $k['at']) . '</span></span></td>'
            . '<td class="ag">' . $e($rk === '' && trim((string) ($k['agent'] ?? '')) !== '' ? trim((string) $k['agent']) : trim((string) preg_replace('/:.*$/s', '', $short))) . $run . '</td><td class="stt"><span class="chip">' . ($kst === 'Running' && !empty($one['running']) ? '<span class="sq-wh" role="img" aria-label="Running now"></span>' : '') . $e($kst === 'No-go' ? 'Stopped' : $kst) . '</span></td><td><button class="tg" type="button" data-st="tg" aria-expanded="false" aria-label="Task detail">' . $tgl . '</button></td></tr>'
            . '<tr class="tdet" hidden><td colspan="5"><p><b>Agent</b> ' . $iso($line) . ' · <b>Time</b> ' . $time((string) $k['at']) . ($isDone && (string) $k['done_at'] !== '' ? ' · <b>Done</b> ' . $time((string) $k['done_at']) : '') . '</p>'
            . ($rk !== '' ? '<p class="tk-only-m"><b>Task</b> ' . $tw . '</p>' . ($open ? '<p class="tk-note">' . $e(FounderMail::taskNote($pdo, $k, $rk)) . '</p>' : '') : '')
            . '<p><b>Evidence</b> ' . ((string) $k['evidence'] !== '' ? $iso((string) $k['evidence']) : 'None yet.') . '</p>'
            . (!in_array((string) $k['status'], ['Done', 'Withdrawn'], true) ? '<div class="row"><button class="st-b" type="button" data-st="twd" data-tid="' . (int) $k['id'] . '"' . ($wOff !== '' ? $off($wOff) : ' title="Withdraw this task: it is no longer needed (Undo is on its thread line)"') . '>Withdraw task</button></div>' . ($wOff !== '' ? '<p class="st-ynote">' . $e($wOff) . '</p>' : '') : '') . '</td></tr>';
        if ($kst === 'Withdrawn') { $wrs .= $row; $nWd++; } elseif ($isDone) { $drs .= $row; if (strpos((string) $k['task'], 'Resolve task #') === 0) $nRes++; else $nDone++; } else $trs .= $row;
    }
    $fold = fn (string $fid, string $lab, string $say, string $rows) => '<details class="grp" id="' . $fid . '"><summary>' . $lab . '<span class="sp"></span><span class="cnt2">' . $e($say) . '</span>' . $chev . '</summary><table class="g"><tbody>' . $rows . '</tbody></table></details>';   // F4: a closed fold says what it holds
    $leftFold = ($nDone + $nRes ? $fold('st-tdone', 'Done', $nDone . ' task' . ($nDone === 1 ? '' : 's') . ($nRes ? ', and ' . $nRes . ' resolving step' . ($nRes === 1 ? '' : 's') . ' not counted' : ''), $drs) : '') . ($nWd ? $fold('st-twd', 'Withdrawn', $nWd . ' set aside, not counted', $wrs) : '');   // B9: a withdrawn task leaves both numbers
    $h .= '<details class="blk tk-b" id="st-tasks" open><summary>Tasks <span class="cnt2" id="st-tcount">' . $e($done . ' of ' . $cnt . ' done' . ($nRun ? ', ' . $nRun . ' running' : '')) . '</span><span class="sp"></span><button class="st-b" type="button" data-st="tmore" aria-expanded="false" aria-controls="st-tm" title="More: Add a task" aria-label="More: Add a task" style="padding:.1rem .6rem;min-height:26px"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg></button>' . $chev . '</summary>'
        . '<div class="st-tm" id="st-tm" hidden><button class="st-b" type="button" data-st="tadd"' . ($tkWhy !== '' ? $off($tkWhy) : ' title="Add a task the playbook does not add by itself"') . '>Add a task</button></div>'
        . '<div class="st-rf" id="st-tf" hidden><label for="tf-task">The task (what is to be done)</label><input id="tf-task" autocomplete="off" data-spell>' . ($fw ? '<p class="st-ynote" id="tf-note">' . $e('The ticket works this task ' . $fd['when'] . ', then waits for Jason again.') . '</p>' : '') . '<p class="ak-note" data-st-tf hidden></p><div class="row"><button class="st-b fill" type="button" data-st="tfapply">Add task</button><button class="st-b" type="button" data-st="tfcancel">Cancel</button></div></div>'
        . ($tasks ? ($trs !== '' ? '<table class="g"><thead><tr><th class="ck"></th><th>Task</th><th class="ag">Who</th><th>Status</th><th></th></tr></thead><tbody>' . $trs . '</tbody></table>' : '<div class="st-req"><p>No task is open now: the done and withdrawn ones are in the folds below.</p></div>') . $leftFold
            : '<div class="st-req"><p>No tasks yet: the playbook adds them as the ticket moves on; ⋯ Add a task adds one it does not.</p></div>') . '</details>';

    $h .= '<div class="st-acts">' . $act('ruling', 'Record ruling', '') . $bxo('reply', 'Reply', $rpWhy) . $bxo('record', 'Record what someone said', $rcWhy) . ($bxWait ? $bxo('replied', 'They replied another way', '') : '') . '<button class="st-b fill" type="button" data-st="save" disabled title="Change a field first">Save</button>'
        . '' . $act('mdone', 'Mark Done', $mdWhy) . str_replace('<button ', '<button' . ($vfWhy === '' ? ' title="Read each Done-when item on the live site as the Test Executive at 1280 and 390 and run the tests it names: Go or No-go per item, and the status follows"' : '') . ' ', $act('verify', 'Verify now', $vfWhy)) . '</div>'   // B2: after Mark Done (Resolving → Verifying), the next step
        . '<p class="ak-note" data-st-save hidden></p>'
        // B1: Record ruling: the quoted words, who said them and when, where (optional) and why it is recorded
        . tv_support_ruling_form('<div class="st-rf st-rl" id="st-rl" hidden role="group" aria-label="Record a ruling"><label for="rl-text">Their words, quoted exactly</label><textarea id="rl-text" rows="4" maxlength="1500" data-spell></textarea>'
        . '<label for="rl-by">Who said it</label><input id="rl-by" autocomplete="off" placeholder="Jason (the Founder)"><label for="rl-at">When it was said (your time)</label><input id="rl-at" type="datetime-local">'
        . '<label for="rl-cite">Where it was said (optional: a move, a message, a decision)</label><input id="rl-cite" autocomplete="off"><label for="rl-why">Why it is recorded here (kept on the thread)</label><input id="rl-why" autocomplete="off" data-spell>'
        . '<p class="ak-note" data-st-rl hidden></p><div class="row"><button class="st-b fill" type="button" data-st="rlapply">Record ruling</button><button class="st-b" type="button" data-st="rlcancel">Cancel</button></div></div>', $fd)
        // #2531: Reply and Record what someone said, two boxes (design #2487 v5, x-reply*, x-record*); they replace r4b's one composer and its "They replied to us" mode
        . tv_support_reply_box($pdo, $t, $bxLogin) . tv_support_record_box($pdo, $t, $bxLogin, $bxMember);

    $rows = ''; $n = 0; $nSys = 0;
    foreach ($thread as $l) {
        // #2527 r3b (B2): a system step waits behind "System steps too"; the first lines counted are the others
        $sys = tv_support_thread_sys($l); if ($sys) $nSys++; else $n++; $text = (string) $l['body'] . ((string) $l['kind'] === 'reply' ? ((string) $l['delivery'] !== '' ? ' ' . (string) $l['delivery'] : ((int) $l['delivered'] === 1 ? ' Delivered.' : ' Not delivered.')) : '');
        if (preg_match('/^Applied \(page, (.+?)\): set_field: Title: "(.*)" to "(.*)"(?: \(why: (.*)\))?$/su', $text, $tm)) $text = $tm[1] . ' changed the title from "' . $tm[2] . '" to "' . $tm[3] . '"' . (($tm[4] ?? '') !== '' ? ' (why: ' . $tm[4] . ')' : '');   // #2563: in people's words (PM's design condition)
        elseif (preg_match('/^Applied \(page, (.+?)\): undo: line #\d+: title back to "(.*)" \(was: "(.*)"\)(?: \(why: (.*)\))?$/su', $text, $tm)) $text = $tm[1] . ' changed the title back from "' . $tm[3] . '" to "' . $tm[2] . '" (Undo' . (($tm[4] ?? '') !== '' ? '; why: ' . $tm[4] : '') . ')';
        // B1: a moment written in a line (a ruling's "when", ISO in UTC) is shown in the viewer's zone, labelled (R27); a page action's line holds its old value and offers Undo until it is undone (a tier change's Undo is greyed for anyone who can't set the tier)
        $un = SupportRun::undoOf($l); $ub = ''; $hw = '';
        if ($un !== null) $ub = !empty($un['undone']) ? ' <span class="chip">Undone</span>' : ' <button class="st-b sm" type="button" data-st="undo" data-lid="' . (int) $l['id'] . '"' . (($no2 = ($un['field'] ?? '') === 'tier' ? $tierWhy : $hw = SupportRun::founderUndoWhy($pdo, $id, (int) $l['id'], $un, $fd !== null && $fd['jason'])) !== '' ? $off($no2) : ' title="Undo this: the old value comes back, and the Undo is its own line"') . '>Undo</button>' . ($hw !== '' ? '<span class="st-ynote"> ' . $e($hw) . '</span>' : '');
        $rows .= '<tr class="hrow' . ($sys ? ' sys x3 x1' : ($n > 3 ? ' x3' : '') . ($n > 1 ? ' x1' : '')) . '" data-line="' . (int) $l['id'] . '"><td class="ts">' . $time((string) $l['at'], 'n/j/y g:i A', (string) ($l['tz'] ?? '')) . '</td><td>' . ((string) $l['from_status'] !== '' && (string) $l['to_status'] !== '' && (string) $l['kind'] === 'status' ? 'Status ' . $e((string) $l['from_status']) . ' → ' . $e((string) $l['to_status']) . ': ' : '') . preg_replace_callback('/\b\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\b/', fn ($m) => $time(gmdate('Y-m-d H:i:s', (int) strtotime($m[0])), 'n/j/y g:i A', (string) ($l['tz'] ?? '')), tv_support_links(nl2br($e($text)))) . $ub . '</td><td class="ag">' . $e((string) $l['agent']) . '</td><td><button class="tg" type="button" data-st="tg" aria-expanded="false" aria-label="The full record of this line">' . $tgl . '</button></td></tr>'
            . '<tr class="tdet" hidden><td colspan="4"><p class="raw">' . $e('Line ' . (int) $l['id'] . ' · ' . (string) $l['kind'] . ' · ' . (string) $l['agent'] . ' · ') . $time((string) $l['at'], 'n/j/y g:i A', (string) ($l['tz'] ?? '')) . $e(((string) $l['from_status'] !== '' || (string) $l['to_status'] !== '' ? ' · ' . (string) $l['from_status'] . ' → ' . (string) $l['to_status'] : '')) . "\n" . preg_replace_callback('/\b\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\b/', fn ($m) => $time(gmdate('Y-m-d H:i:s', (int) strtotime($m[0])), 'n/j/y g:i A', (string) ($l['tz'] ?? '')), $e((string) $l['body'])) . '</p></td></tr>';   // B2: the raw line, as the record keeps it; its moments in their zone (R27)
    }
    $lat = $thread ? mb_strimwidth((string) $thread[0]['body'], 0, 140, '…') : '';
    $h .= '<details class="blk th-b" id="st-thread" open><summary>What has happened<span class="sp"></span>' . $chev . ($lat !== '' ? '<span class="latest">Latest: ' . $e($lat) . '</span>' : '') . '</summary>'
        . '<div class="thb"><span>Decisions, replies, results and status changes, newest first</span>' . ($nSys ? '<label><input type="checkbox" data-st="sys">System steps too <span class="cnt2">(' . $nSys . ')</span></label>' : '') . '</div>'
        . '<table class="g"><thead><tr><th>When</th><th>What</th><th class="ag">Who</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>'
        . ($n > 1 ? '<button class="st-shall' . ($n > 3 ? ' d' : '') . ' m" type="button" data-st="all">Show older lines</button>' : '') . '</details></div></div>'
        . '<div class="st-sbar" id="st-sbar"><button class="st-b fill" type="button" data-st="save" disabled title="Change a field first">Save</button>' . $act('mdone', 'Mark Done', $mdWhy)
        . '<details class="more up"><summary class="st-b" aria-label="More: Escalate, Reply, Record what someone said, Record ruling, Verify now"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg></summary><div class="menu">' . $mi('esc', 'Escalate', $esWhy) . '' . $bxo('reply', 'Reply', $rpWhy, true) . $bxo('record', 'Record what someone said', $rcWhy, true) . ($bxWait ? $bxo('replied', 'They replied another way', '', true) : '') . $mi('ruling', 'Record ruling', '') . $mi('verify', 'Verify now', $vfWhy) . '</div></details></div></div>';   // B2: on the phone, Verify now is under ⋯ with the others

    $h .= tv_support_ticket_script($pdo, $t, $moves);   // #2528: the page's script, its own function (every action ends in a result)
    $h .= tv_support_line_script();   // #2527: the line and the wheel kept true without a reload
    $h .= '<script src="/js/tv-time.js?v=' . (int) @filemtime(__DIR__ . '/../../website/js/tv-time.js') . '" defer></script>';
    // #2379 (content-editor, editorial-director): Due is a deadline's date, the end of that day in UTC (SupportQueue::open's 23:59:59), shown as a date and said so. (cognitive-load, advocate-staff-views): a time
    // shown in the zone it happened in, not the viewer's, is marked and the viewer's own time is written under it, in the page's one form ("12/24/26 2:20 PM GMT+1 your time"): a phone has no hover
    $h .= '<style>.st time.tz-else{border-bottom:1px dotted currentColor}.st .tz-mine{display:block;font-size:.78rem;color:var(--st-meta);white-space:nowrap}.st time[data-tv-time],.due-at{white-space:nowrap}.due-mine{display:block;font-size:.78rem;color:var(--st-meta)}</style>'
        . '<script>document.addEventListener("DOMContentLoaded",function(){if(!window.TvTime)return;document.querySelectorAll("time[data-tz]").forEach(function(t){if(!t.title||t.title.indexOf("Your time:")!==0)return;'
        . 't.classList.add("tz-else");var m=document.createElement("span");m.className="tz-mine";m.textContent=TvTime.fmt(t.getAttribute("datetime"),TvTime.zone(),false,true)+" your time";t.insertAdjacentElement("afterend",m);});document.querySelectorAll(".due-mine[data-due]").forEach(function(d){var c=TvTime.fmt(d.getAttribute("data-due"),TvTime.zone(),false,true);if(c&&!/ UTC$/.test(c)){var n=document.createElement("span");n.className="due-at";n.textContent=c+" your time";d.textContent=" (";d.appendChild(n);d.appendChild(document.createTextNode(")"));}});});</script>';   // UI/UX note: the deadline's moment in the viewer's zone   // #2379, R27: every <time data-tv-time> in the viewer's zone, labelled
    return $h;
}

/**
 * #2527 (support queue release 3a; design #2487 audit A1, A5, A8): the one line at the top of the ticket, from SupportQueue::standing(), the same as its row on
 * the list: the sentence, since when (R27), how far over, the lateness, the task count and the progress wheel (#2333). While the ticket waits for Jason the
 * box of tv_support_wait_box stays under it as it was (release 5 replaces that box).
 */
/**
 * #2527 r3b (#2487 B2): a thread line that is a system step, hidden until "System steps too": the system's or Code's own bookkeeping (a task added,
 * queued or picked up). Decisions, replies, results, starts, stops, escalations and status changes always show, whoever wrote them.
 */
function tv_support_thread_sys(array $l): bool
{
    if ((string) ($l['kind'] ?? '') !== 'action') return false;
    $b = ltrim((string) ($l['body'] ?? '')); $a = mb_strtolower(trim((string) ($l['agent'] ?? '')));
    if (preg_match('/^Task added\b|^Queued\b|^Picked up\b/i', $b)) return in_array($a, ['the system', 'system', 'code', 'engine', 'queuedispatch'], true) || preg_match('/^Task added\b/i', $b) === 1;
    return false;
}

function tv_support_top_line(PDO $pdo, array $t, array $s, string $box = ''): string
{
    $e = 'tv_w_e'; $id = (int) $t['id'];
    $since = (string) $s['since'] !== '' && in_array((string) $s['kind'], ['running', 'stopped', 'waiting', 'late_step', 'new', 'queued'], true)
        ? '<span class="sq-since">' . ((string) $s['kind'] === 'late_step' ? 'Its time ran out ' : 'Since ') . '<time datetime="' . $e(gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $s['since'] . ' UTC'))) . '" data-tv-time data-tv-short>'
            . $e(gmdate('n/j/y g:i A', (int) strtotime((string) $s['since'] . ' UTC'))) . '</time></span>' : '';
    // #2538: the site's share of this ticket's moves (SiteShare, #2534), for a reader who sees the ticket in full only (fails closed: no access(), no count)
    $share = '';
    if (is_file(__DIR__ . '/../lib/SiteShare.php')) {
        try {
            require_once __DIR__ . '/../lib/SiteShare.php';
            if (method_exists('SupportQueue', 'access') && SupportQueue::access($pdo, $t) === 'full') { $c = SiteShare::forTickets($pdo, [$id])[$id] ?? null; if ($c !== null) $share = SiteShare::html($c); }
        } catch (Throwable $x) { $share = ''; if (class_exists('SiteShare')) SiteShare::ticketEvent($pdo, 'ticket page', $x); else error_log('site share (ticket page): ' . $x->getMessage()); }
    }
    $facts = array_filter([$since, (string) $s['late'] !== '' ? tv_support_late($s, $id) : '', tv_support_count($s, $id), $share]);
    return tv_support_line_css() . '<style>.st-one{margin:.5rem 0;padding:.7rem .9rem;border:1px solid var(--tv-line,#DBD2BA);border-left:4px solid #C85A17;border-radius:.5rem;background:var(--st-card,#F6F1E4)}.st-one .sq-ln{display:inline;font-size:1.1rem;font-weight:600;line-height:1.3;color:inherit}.st-one .sq-ov{font-weight:600;color:#92400E}'
        . '.st-one .sq-f{display:flex;flex-wrap:wrap;gap:.2rem .9rem;margin-top:.2rem;font-size:.8rem;color:var(--tv-meta,#5E4F3C)}.st-one .sq-late{display:inline}.st-one .sq-nx{margin:.2rem 0 0;font-size:.82rem}</style>'
        . '<div class="st-one"' . ($box === '' && in_array((string) $s['kind'], ['waiting', 'late_step'], true) ? ' id="st-wait"' : ' id="st-one"') . ' data-sq-id="' . $id . '"><p style="margin:0">' . tv_support_line($s, $id) . tv_support_wheel($s, $id) . '</p>'
        . '<div class="sq-f">' . implode('', array_map(fn ($x) => '<span>' . $x . '</span>', $facts)) . '</div>'
        . ((string) $s['next'] !== '' ? '<p class="sq-nx"><b>Next:</b> ' . $e((string) $s['next']) . '.</p>' : '') . '</div>' . $box;
}

/**
 * #2528 (support queue release 4 of 7): the ticket page's script. Every button sends through js/tv-act.js (TvAct.send): Sending, then Done,
 * "Not done. Nothing changed." or, after 20 seconds, "We can't tell" with Look now; each press carries a one-time key, so it is never done
 * twice (app/lib/SupportAct.php). Greyed buttons stay in reach of the keyboard and say why (0109, R23); an unsaved change says what isn't
 * saved, and leaving asks (0129's words, R24); a Save that meets someone else's change asks theirs or yours; coming back to the page says
 * when the ticket changed (R38: an event, not a timer). Restart it is the engine's higher_tier_acted, offered on a late step (move 22223).
 */
function tv_support_ticket_script(PDO $pdo, array $t, array $moves): string
{
    $id = (int) $t['id']; $e = 'tv_w_e'; $mv = SupportQueue::moves($t);
    $late = isset($mv['higher_tier_acted']) && SupportAct::lateStep($pdo, $t) ? (string) $mv['higher_tier_acted'][1] : '';   // the status Restart it goes back to
    $seen = SupportAct::stamp($pdo, $id)['line'];
    $h = '<style>.tv-act-line{margin:.5rem 0;padding:.6rem .8rem;font-size:.88rem;line-height:1.4;font-weight:600;display:flex;flex-direction:column;align-items:flex-start;gap:.45rem;background:#FBF6E9;border:1px solid #C9A64A;border-left:4px solid #8A5A1E;border-radius:.2rem;color:#2A1D14}.tv-act-line.failed{border-left-color:#8A2F1D}.tv-act-line.done{border-color:#9DB89F;border-left-color:#2E5E3A}.tv-act-line.sending{font-weight:400}.tv-act-line .tv-act-b{background:var(--st-brown,#8A5A1E);color:#E4DCC5}.tv-act-line.changed{background:#FFF4D6;border:1px solid #C9A64A;border-radius:.3rem;padding:.4rem .6rem}'
        . '.st-b[aria-disabled=true],.st-ic[aria-disabled=true],.menu [aria-disabled=true]{opacity:.5;cursor:not-allowed}.st-b[aria-busy=true]{opacity:.75;cursor:progress}.st-uns{font-size:.78rem;color:#8A2F1D;margin:0 .3rem;align-self:center}.st-sbar{flex-wrap:wrap}.st-sbar .st-uns{order:9;flex-basis:100%;margin:.2rem 0 0}.tv-act-b{min-height:30px;padding:.2rem .8rem}</style>'
        . '<script src="/js/tv-act.js?v=' . (int) @filemtime(__DIR__ . '/../../website/js/tv-act.js') . '"></script>';
    // the script: dirty fields → Save; the Status control chooses an event and the panel asks what the engine needs; both post to /api/support.php (CSRF), answers by TvAsk.say (R24)
    $needs = []; foreach ($moves as $ev => [$lbl, $to, $nd]) $needs[$ev] = $nd;
    $h .= '<script>(function(){var R=document.getElementById("st");if(!R)return;var N=' . json_encode($needs) . ',ID=' . $id . ',SEEN=' . $seen . ',LATE=' . json_encode($late) . ',tz="";try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||"";}catch(e){}'
        . 'var $=function(s){return R.querySelector(s)},$$=function(s){return R.querySelectorAll(s)};'
        . 'function say(m,a,bad){if(!m)return;if(window.TvAsk&&TvAsk.say)TvAsk.say(m,{anchor:a,bad:!!bad});else{var s=$("[data-st-save]");s.textContent=m;s.hidden=false;}}'
        . 'function csrf(){return fetch("/api/auth/session.php",{credentials:"include"}).then(function(x){return x.json()}).then(function(s){return s.csrf_token||""})}'
        . 'function post(b){b.id=ID;b.tz=tz;return csrf().then(function(t){return fetch("/api/support.php",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":t},body:JSON.stringify(b)})}).then(function(x){return x.json()})}'
        . 'function send(b,body,o){body.id=ID;body.tz=tz;return TvAct.send(b,body,o||{});}'
        . 'function words(j,d){return (j&&(j.message||(j.data&&j.data.message)))||d;}'
        . '$$(".st-sbar,.st-acts,.st-mtop,.row").forEach(function(x){x.setAttribute("data-act-row","");});'
        . '$$("button[disabled]").forEach(function(b){var w=b.getAttribute("title")||"";b.removeAttribute("disabled");b.setAttribute("aria-disabled","true");b.setAttribute("data-why",w);});'
        . 'var orig={};$$("[data-f]").forEach(function(f){orig[f.getAttribute("data-f")]=f.value;});'
        . 'function dirty(){var d={};$$("[data-f]").forEach(function(f){var k=f.getAttribute("data-f");if(f.value!==orig[k])d[k]=f.value;});return d;}'
        . 'var FN={subject:"Subject",category:"Category",area:"Area",priority:"Priority"};function names(d){return d.map(function(k){return FN[k]||k;});}'
        . 'function upd(){var d=Object.keys(dirty()),any=d.length>0;$$("[data-st=save]").forEach(function(b){b.removeAttribute("disabled");if(any){b.removeAttribute("aria-disabled");b.removeAttribute("data-why");}else{b.setAttribute("aria-disabled","true");b.setAttribute("data-why","Change a field first.");}b.title=any?"Saves: "+names(d).join(", "):"Change a field first";'
        . 'var u=b.nextElementSibling;if(!u||!u.classList.contains("st-uns")){u=document.createElement("span");u.className="st-uns";u.setAttribute("role","status");b.insertAdjacentElement("afterend",u);}u.textContent=any?"Not saved yet: "+names(d).join(", "):"";u.hidden=!any;});}'
        . '$$("[data-f]").forEach(function(f){f.addEventListener("input",upd);f.addEventListener("change",upd);});'
        . 'function saveNow(b,keep,o){var d=dirty();if(!Object.keys(d).length)return Promise.resolve({state:"none"});var w={};Object.keys(d).forEach(function(k){w[k]=keep&&k in keep?keep[k]:orig[k];});d.act="save";d.was=w;'
        . 'return send(b,d,Object.assign({failed:function(j){if(j&&j.error&&j.error.code==="conflict"){clash(b,j.error.fields||{},j.error.by||"");return true;}return false;}},o||{}));}'
        . 'function shown(k,v){var f=$("[data-f="+k+"]");if(f&&f.options){for(var i=0;i<f.options.length;i++)if(f.options[i].value===v)return f.options[i].text;}return v===""?"(empty)":v;}'
        . 'function clash(b,fs,by){var top=$("#st-clash");if(!top){top=document.createElement("span");top.id="st-clash";top.hidden=true;var c=$("#st-changed");if(c)c.insertAdjacentElement("afterend",top);else R.insertBefore(top,R.firstChild);}var n=TvAct.show(top,"failed","");n.textContent="";'
        . 'Object.keys(fs).forEach(function(k){var x=fs[k],r=document.createElement("span");r.textContent=(FN[k]||k)+" was changed to "+shown(k,x.theirs)+(by?" by "+by:"")+" while you had it open. You chose "+shown(k,x.yours)+". Yours isn\'t saved.";'
        . 'var t=document.createElement("button"),m=document.createElement("button");t.type=m.type="button";t.className=m.className="st-b tv-act-b";t.textContent="Keep theirs";m.textContent="Use mine";var row=document.createElement("span");row.style.cssText="display:flex;gap:.5rem;flex-wrap:wrap";row.appendChild(t);row.appendChild(m);'
        . 't.addEventListener("click",function(){var f=$("[data-f="+k+"]");if(f)f.value=x.theirs;orig[k]=x.theirs;upd();r.textContent="Kept theirs: "+(FN[k]||k)+" is "+shown(k,x.theirs)+". Nothing else changed.";row.remove();});'
        . 'm.addEventListener("click",function(){var kp={};kp[k]=x.theirs;orig[k]=x.theirs;saveNow(m,kp);});n.appendChild(r);n.appendChild(row);});n.scrollIntoView&&n.scrollIntoView({block:"nearest"});}'
        . '$$("[data-st=save]").forEach(function(b){b.addEventListener("click",function(){saveNow(b);});});'
        . 'var mvp=$("#st-mvp"),ev="";function show(e){ev=e;mvp.classList.toggle("on",!!e);$$("[data-need]").forEach(function(n){var k=n.getAttribute("data-need"),on=e&&(N[e]||[]).indexOf(k)>-1;if(k==="until"){on=e==="pend"&&$("#mv-kind").value==="date";}n.hidden=!on;});'
        . 'if(e&&N[e]&&N[e].indexOf("owner")>-1&&!$("#mv-owner").value)$("#mv-owner").value="";}'
        . '["status","status-m"].forEach(function(k){var s=$("[data-st="+k+"]");if(s)s.addEventListener("change",function(){var o=$("[data-st=status]"),m=$("[data-st=status-m]");if(o)o.value=s.value;if(m)m.value=s.value;show(s.value);if(s.value)$("#mv-reason").focus();});});'
        . '$("#mv-kind").addEventListener("change",function(){show(ev)});'
        . 'var mo=$("[data-st=mvopen]");if(mo)mo.addEventListener("click",function(){mvp.classList.add("on");var m=$("[data-st=status-m]");if(m)m.focus();});'
        . '$("[data-st=cancel]").addEventListener("click",function(){["status","status-m"].forEach(function(k){var s=$("[data-st="+k+"]");if(s)s.value="";});show("");mvp.classList.remove("on");});'
        . '$("[data-st=apply]").addEventListener("click",function(){var b=$("[data-st=apply]");if(!ev){say("Choose the status to move to.",b,true);return;}'
        . 'var body={act:"move",event:ev};$$("[data-mv]").forEach(function(f){if(!f.closest("[hidden]")||f.getAttribute("data-mv")==="reason")body[f.getAttribute("data-mv")]=f.value;});'
        . 'send(b,body,{done:function(j){return words(j,"Moved.");}});});'
        . 'var all=$("[data-st=all]");if(all)all.addEventListener("click",function(){$("#st-thread").classList.add("all");all.hidden=true;});'
        . 'var sys=$("[data-st=sys]");if(sys)sys.addEventListener("change",function(){var th=$("#st-thread");th.classList.toggle("sys",sys.checked);if(sys.checked){th.classList.add("all");if(all)all.hidden=true;}});'   // #2527 r3b (B2): System steps too shows every line, theirs included
        . '$$("[data-st=tg]").forEach(function(b){b.addEventListener("click",function(){var tr=b.closest("tr"),d=tr.nextElementSibling,o=b.getAttribute("aria-expanded")!=="true";b.setAttribute("aria-expanded",o);d.hidden=!o;});});'
        . 'var sj=$("#st-subj"),sjt=$("#st-sjt"),sje=$("[data-st=sjedit]");function sjclose(keep){if(!keep)sj.value=orig.subject;sjt.textContent="Subject: "+sj.value;sj.hidden=true;sjt.hidden=false;upd();}'
        . 'if(sje){sje.addEventListener("click",function(ev){ev.preventDefault();ev.stopPropagation();if(sj.hidden){sj.hidden=false;sjt.hidden=true;sj.focus();sj.select();}else sjclose(true);});'
        . 'sj.addEventListener("click",function(ev){ev.stopPropagation();});sj.addEventListener("keydown",function(ev){ev.stopPropagation();if(ev.key==="Escape"){ev.preventDefault();sjclose(false);}if(ev.key==="Enter"){ev.preventDefault();sjclose(true);}});sj.addEventListener("keyup",function(ev){ev.stopPropagation();});}'
        // Related tickets: ticking shows the bar; Merge goes at once with an Undo line; Link and Add the same task ask their one question in place
        . 'var rb=$("#st-rbar"),rf=$("#st-rf"),rm="",rundo=[];function tk(){var a=[];$$("[data-r]:checked").forEach(function(c){if(a.indexOf(c.value)<0)a.push(c.value);});return a;}'
        . 'function rupd(){var n=tk().length;if(rb){rb.hidden=!n;$("#st-rsel").textContent=n+" selected";}if(!n&&rf)rf.hidden=true;}'
        . '$$("[data-r]").forEach(function(c){c.addEventListener("change",function(){$$("[data-r]").forEach(function(o){if(o.value===c.value)o.checked=c.checked;});rupd();});});'
        . 'function rsay(m,bad){if(!m)return;var s=$("[data-st-rel]");if(s){s.textContent=m;s.hidden=false;}say(m,rb,bad);}'
        . 'function rpost(b,btn){if(!btn)return post(b);return send(btn,b,{reload:false,quiet:true}).then(function(r){return r.state==="done"?r.json:{ok:false,shown:true};});}'
        . 'function rmsg(j,d){if(j&&j.shown)return "";return (j&&j.ok&&((j.data&&j.data.message)||j.message))||(j&&j.error&&j.error.message)||d;}'
        . '$$("[data-ract]").forEach(function(b){b.addEventListener("click",function(){var m=b.getAttribute("data-ract"),ids=tk();var mo=b.closest("details.more");if(mo)mo.open=false;if(!ids.length)return;'
        . 'if(m==="merge"){rpost({act:"merge",others:ids,reason:"duplicate of this ticket (merged from the Related panel)"},b).then(function(j){if(j&&j.ok){ids.forEach(function(i){$$("#st-rel li[data-rid=\""+i+"\"]").forEach(function(li){li.classList.add("merged");var c=li.querySelector("input");c.checked=false;c.disabled=true;li.querySelector(".chip").textContent="Merged";});});rundo=ids;$("#st-rmsg").textContent=rmsg(j,"Merged.");$("#st-rundo").hidden=false;rupd();}else say(rmsg(j,"It couldn\'t be merged. Try again."),b,true);});return;}'
        . 'rm=m;rf.hidden=false;$$("[data-rneed]").forEach(function(n){n.hidden=n.getAttribute("data-rneed")!==m;});var f=m==="task"?$("#rf-task"):$("#rf-how");if(f)f.focus();});});'
        . '$("[data-st=rcancel]").addEventListener("click",function(){rf.hidden=true;rm="";});'
        . '$("[data-st=rapply]").addEventListener("click",function(){var b=$("[data-st=rapply]"),ids=tk();if(!rm||!ids.length)return;if(rm==="link"&&!$("#rf-reason").value.trim()){rsay("Say why: it is kept on both tickets.",true);return;}var body=rm==="link"?{act:"link",others:ids,how:$("#rf-how").value,reason:$("#rf-reason").value}:{act:"task_all",others:ids,task:$("#rf-task").value};'
        . 'rpost(body,b).then(function(j){if(j&&j.ok){rsay(rmsg(j,"Done."),false);setTimeout(function(){location.reload()},900);}else rsay(rmsg(j,"It couldn\'t be done. Try again."),true);});});'
        . 'function undoIds(ids,b){if(!window.TvAsk||!TvAsk.ask){say("Reload the page: the reason panel didn\'t load.",b,true);return;}TvAsk.ask("Why undo the merge? (kept on both tickets)","",{required:"Say why: it is kept on the thread.",yes:"Undo the merge"}).then(function(v){if(v===null||v===undefined)return;rpost({act:"unmerge",others:ids,reason:v},b).then(function(j){if(j&&j.ok){say(rmsg(j,"Restored."),b);setTimeout(function(){location.reload()},900);}else say(rmsg(j,"It couldn\'t be undone. Try again."),b,true);});});}'
        . 'var ub=$("#st-rundob");if(ub)ub.addEventListener("click",function(){undoIds(rundo,ub);});$$("[data-undo]").forEach(function(b){b.addEventListener("click",function(){undoIds([b.getAttribute("data-undo")],b);});});'
        . 'document.addEventListener("click",function(ev){$$("details.more[open]").forEach(function(d){if(!d.contains(ev.target))d.open=false;});});'
        . 'function act(b,body,def){var a=(b.offsetParent===null||b.closest("details.more:not([open])"))?(b.closest("details.more")||b):b;return send(b.offsetParent===null?a:b,body,{done:function(j){return words(j,def);}});}'
        . 'function more(b){var mo=b.closest("details.more");if(mo)mo.open=false;}'
        . '$$("[data-st=diag]").forEach(function(b){b.addEventListener("click",function(){act(b,{act:"diagnose"},"The Diagnostic ran.");});});'
        . '$$("[data-st=verify]").forEach(function(b){b.addEventListener("click",function(){more(b);act(b,{act:"verify"},"Verify sent.");});});'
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
        // #2531: Respond's one composer and its "They replied to us" mode are gone: Reply, Record and "They replied another way" are their own boxes (tv_support_box_script)
        // #2263 B1: the page's own actions, each one typed action through the one applier ({act: actions, one: 1}); each asks its reason, and its thread line offers Undo
        . 'function one(b,a,def,note){var n=note?$(note):null;if(n)n.hidden=true;return send(b,{act:"actions",one:1,actions:[a]},{done:function(j){return words(j,def);},failed:function(j){if(!n||!j||!j.error||j.error.code==="ours")return false;var m=j.error.message||"It couldn\'t be done.";m=m.charAt(0).toUpperCase()+m.slice(1);if(!/[.?!]$/.test(m))m+=".";n.textContent="Not done. Nothing changed. "+m;n.hidden=false;return true;}});}'
        . 'function need(sel,msg,note){var f=$(sel);if(f&&f.value.trim())return f.value.trim();var n=$(note);if(n){n.textContent=msg;n.hidden=false;}if(f)f.focus();return null;}'
        . 'function pane(id,o){var p=$(id);if(!p)return;p.hidden=!o;if(o){var d=p.closest("details");if(d)d.open=true;var f=p.querySelector("textarea,select,input");if(f)f.focus();if(p.scrollIntoView)p.scrollIntoView({block:"nearest"});}}'
        . 'var dwt=$("[data-st=dwtg]");if(dwt)dwt.addEventListener("click",function(){var o=dwt.getAttribute("aria-expanded")!=="true";dwt.setAttribute("aria-expanded",o);$("#st-dwf").hidden=!o;});'
        . '$("[data-st=dwedit]").addEventListener("click",function(){pane("#st-dwform",true);});var dz=$("[data-st-dwsize]"),dx=$("#dw-text");if(dz&&dx){var dz0=dz.textContent,nf=function(x){return x.toLocaleString("en-US");},dzf=function(){var cp=function(x){return Array.from(x).length;},v=dx.value.trim(),n=cp(v),it=v===""?[]:v.split(/\\r\\n|\\r|\\n|\\u2028|\\u2029|\\u0085|\\u000b|\\f/).map(function(l){return l.replace(/^\\s*(?:[-*\\u2022]|\\d{1,2}[.)])\\s+/,"").trim();}).filter(function(l){return l!=="";}),mx=+dz.dataset.max,mi=+dz.dataset.items,ml=+dz.dataset.item,lg=it.findIndex(function(l){return cp(l)>ml;}),t,o=true;if(!n){t=dz0;o=false;}else if(n>mx)t=nf(n)+" of "+nf(mx)+" characters: "+nf(n-mx)+" over; shorten it or split the ticket before Save.";else{t=nf(n)+" of "+nf(mx)+" characters, "+it.length+" item"+(it.length===1?"":"s");if(it.length>mi)t+=": Verify reads up to "+mi+"; join some items or split the ticket before Save.";else if(lg>=0)t+=": item "+(lg+1)+" is "+nf(cp(it[lg]))+" characters, over the "+nf(ml)+" Verify reads; split it before Save.";else{t+=".";o=false;}}dz.textContent=t;dz.classList.toggle("over",o);};dx.addEventListener("input",function(){var dn=$("[data-st-dw]");if(dn)dn.hidden=true;dzf();});dzf();}var dfx=$("[data-st=dwfix]");if(dfx)dfx.addEventListener("click",function(){var d=$("#st-dwform");if(d){var x=d.closest("details");if(x)x.open=true;}pane("#st-dwform",true);});$("[data-st=dwcancel]").addEventListener("click",function(){pane("#st-dwform",false);});'
        . '$("[data-st=dwapply]").addEventListener("click",function(){var b=this,v=need("#dw-text","Write the Done-when first.","[data-st-dw]");if(v===null)return;var c=need("#dw-cite","Name the ruling or approval it carries out.","[data-st-dw]");if(c===null)return;var w=need("#dw-why","Say why: it is kept on the thread.","[data-st-dw]");if(w===null)return;one(b,{type:"set_field",field:"done_when",value:v,cite:c,reason:w},"Done-when saved.","[data-st-dw]");});'
        . '$$("[data-st=ttledit]").forEach(function(tb){if(tb.getAttribute("aria-disabled")==="true"||!$("#st-ttlform"))return;tb.addEventListener("click",function(){pane("#st-ttlform",true);var v=$("#ttl-v");if(v&&v.select)v.select();});});'   // #2563 (B15)
        . 'var ttc=$("[data-st=ttlcancel]");if(ttc)ttc.addEventListener("click",function(){pane("#st-ttlform",false);var p=$$("[data-st=ttledit]");for(var i=0;i<p.length;i++)if(p[i].offsetParent){p[i].focus();break;}});'
        . 'var tta=$("[data-st=ttlapply]");if(tta)tta.addEventListener("click",function(){var b=this,v=need("#ttl-v","Write the new title first.","[data-st-ttl]");if(v===null)return;var w=need("#ttl-why","Say why: it is kept on the thread.","[data-st-ttl]");if(w===null)return;one(b,{type:"set_field",field:"title",value:v,reason:w},"Title changed.","[data-st-ttl]");});'
        . '["#ttl-v","#ttl-why"].forEach(function(s){var f=$(s);if(f)f.addEventListener("input",function(){var x=$("[data-st-ttl]");if(x)x.hidden=true;});});'
        . 'var te=$("[data-st=tieredit]");if(te&&te.getAttribute("aria-disabled")!=="true"&&$("#st-tierform")){te.addEventListener("click",function(){pane("#st-tierform",true);});$("[data-st=tiercancel]").addEventListener("click",function(){pane("#st-tierform",false);});'
        . '$("[data-st=tierapply]").addEventListener("click",function(){var b=this,w=need("#tier-why","Say why: it is kept on the thread.","[data-st-tier]");if(w===null)return;one(b,{type:"set_field",field:"tier",value:parseInt($("#tier-v").value,10),cite:$("#tier-cite").value.trim(),reason:w},"Tier set.","[data-st-tier]");});}'
        . 'function ask(q,yes,b){if(!window.TvAsk||!TvAsk.ask){say("Reload the page: the reason panel didn\'t load.",b,true);return Promise.resolve(null);}return TvAsk.ask(q,"",{required:"Say why: it is kept on the thread.",yes:yes,multiline:true});}'
        . '$$("[data-st=twd]").forEach(function(b){b.addEventListener("click",function(){ask("Why withdraw this task? (kept on the thread)","Withdraw task",b).then(function(v){if(v===null||v===undefined)return;one(b,{type:"task_withdraw",task_id:parseInt(b.getAttribute("data-tid"),10),reason:v},"Withdrawn.");});});});'
        . '$$("[data-st=undo]").forEach(function(b){b.addEventListener("click",function(){ask("Why undo it? (kept on the thread)","Undo",b).then(function(v){if(v===null||v===undefined)return;one(b,{type:"undo",line_id:parseInt(b.getAttribute("data-lid"),10),reason:v},"Undone.");});});});'
        . 'function pad(x){return (x<10?"0":"")+x}var rat=$("#rl-at");'
        . '$$("[data-st=ruling]").forEach(function(b){b.addEventListener("click",function(){more(b);if(rat&&!rat.value){var d=new Date();rat.value=d.getFullYear()+"-"+pad(d.getMonth()+1)+"-"+pad(d.getDate())+"T"+pad(d.getHours())+":"+pad(d.getMinutes());}pane("#st-rl",true);});});'
        . '$("[data-st=rlcancel]").addEventListener("click",function(){pane("#st-rl",false);});'
        . 'var rlo=$("[data-st=rlwhose]"),own=!!rlo;if(rlo)rlo.addEventListener("click",function(){own=!own;$$("#st-rl .own").forEach(function(x){x.hidden=!own});$$("#st-rl .other").forEach(function(x){x.hidden=own});$("#rl-textl").textContent=own?"Your answer, in your own words":"Their words, quoted exactly";$("[data-st=rlapply]").textContent=own?"Record my answer":"Record their words";rlo.textContent=own?"Record someone else\'s words":"This is my own answer";$("[data-st-rl]").hidden=true;$("#rl-text").focus();});'
        . '$("[data-st=rlapply]").addEventListener("click",function(){var b=this;if(own){var pk=$("#rl-pick"),k=$("[name=rl-brief]:checked"),pn=$("#rl-pickno");if(pk&&!k){pn.textContent=pn.getAttribute("data-say");pn.hidden=false;$("[name=rl-brief]").focus();return;}if(pn)pn.hidden=true;var o=need("#rl-text","Write your answer first.","[data-st-rl]");if(o===null)return;one(b,{type:"ruling",mine:1,brief:pk?k.value:$("#st-rl [data-one]").getAttribute("data-one"),text:o},"Your answer is recorded.","[data-st-rl]");return;}'
        . 'var t=need("#rl-text","Write their words first, quoted exactly.","[data-st-rl]");if(t===null)return;var by=need("#rl-by","Say who said it.","[data-st-rl]");if(by===null)return;var at=need("#rl-at","Say when it was said.","[data-st-rl]");if(at===null)return;var w=need("#rl-why","Say why: it is kept on the thread.","[data-st-rl]");if(w===null)return;'
        . 'var d=new Date(at);if(isNaN(d.getTime())){var n=$("[data-st-rl]");n.textContent="When it was said is a date and time.";n.hidden=false;return;}one(b,{type:"ruling",text:t,by:by,said_at:d.toISOString(),cite:$("#rl-cite").value.trim(),reason:w},"Ruling recorded.","[data-st-rl]");});'
        . 'document.addEventListener("keydown",function(ev){if(ev.key!=="Escape"||document.querySelector(".tv-ask,[role=dialog]:not(.st-mvp)"))return;["#st-dwform","#st-tierform","#st-rl","#st-ttlform"].forEach(function(id){var p=$(id);if(p&&!p.hidden)p.hidden=true;});});'
        . 'if(window.innerWidth<768){var s=$("#st-sum");if(s)s.open=false;var rl=$("#st-rel");if(rl)rl.open=false;var th=$("#st-thread");if(th)th.open=false;}'
        . 'function away(go,at){var d=Object.keys(dirty());if(!d.length||!window.TvAsk||!TvAsk.choose){go();return;}var sb=$("[data-st=save]");TvAsk.choose("Not saved yet: "+names(d).join(", ")+". Leave this ticket?",[["save","Save and leave"],["leave","Leave without saving"],["stay","Stay"]],"stay",{yes:"Go on"}).then(function(v){'
        . 'if(v==="leave"){orig=Object.assign(orig,dirty());go();}else if(v==="save"&&sb)saveNow(sb,null,{reload:false}).then(function(r){if(r.state==="done")go();});});}'
        . 'document.addEventListener("click",function(ev){var a=ev.target.closest&&ev.target.closest("a[href]");if(!a||a.target==="_blank"||ev.ctrlKey||ev.metaKey||ev.shiftKey||a.getAttribute("href").charAt(0)==="#"||!Object.keys(dirty()).length)return;ev.preventDefault();away(function(){location.href=a.href;},a);},true);'
        . 'var chk=0;function stamp(){if(document.hidden||Date.now()-chk<3000||document.querySelector("[aria-busy=true]"))return;chk=Date.now();post({act:"stamp"}).then(function(j){var d=(j&&(j.data||j))||{};if(!(d.line>SEEN)||$("#st-changed"))return;'
        . 'var n=document.createElement("p");n.id="st-changed";n.className="tv-act-line changed";n.setAttribute("role","status");var w=new Date(d.at),tx;try{tx=w.toLocaleString("en-US",{month:"numeric",day:"numeric",year:"2-digit",hour:"numeric",minute:"2-digit",timeZoneName:"short"}).replace(",","");}catch(x){tx=w.toLocaleString();}'
        . 'var s=document.createElement("span");s.appendChild(document.createTextNode("This ticket changed at "));var tm=document.createElement("time");tm.setAttribute("datetime",d.at);tm.textContent=tx;s.appendChild(tm);s.appendChild(document.createTextNode(", by "+(d.by||"someone")+"."+(Object.keys(dirty()).length?" Your change isn\'t saved yet; Save asks if it meets theirs.":"")));'
        . 'var bt=document.createElement("button");bt.type="button";bt.className="st-b tv-act-b";bt.textContent="Show it";bt.addEventListener("click",function(){away(function(){location.reload();},bt);});n.appendChild(s);n.appendChild(bt);R.insertBefore(n,R.firstChild);}).catch(function(){});}'
        . 'window.addEventListener("focus",stamp);document.addEventListener("visibilitychange",stamp);'
        . 'if(LATE){var rs=document.createElement("button");rs.type="button";rs.className="st-b fill";rs.setAttribute("data-st","restart");rs.textContent="Restart it";var at=$("#st-wait")||$(".st-acts");if(at){var bx=document.createElement("p");bx.className="st-rsl";bx.appendChild(document.createTextNode("A step ran out of time and no question is open. Restart it sends the ticket back to "+LATE+" now; its tasks wait for their turn. "));bx.appendChild(rs);at.insertAdjacentElement(at.id==="st-wait"?"afterend":"beforebegin",bx);'
        . 'rs.addEventListener("click",function(){send(rs,{act:"move",event:"higher_tier_acted",reason:"Restart it: the late step goes back to "+LATE},{done:function(){return "Restarted: the ticket is back in "+LATE+". Its tasks wait for their turn.";}});});}}'
        . '})();</script>';
    return $h;
}
