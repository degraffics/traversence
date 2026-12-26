#!/usr/bin/env python3
"""#2372 R3c-1's changes to app/ui/cart-page.php, as one patch over R3b-1's version (handoffs/2372-r3b1/wip, then the live copy once
R3b-1 is live): the business cart on acting-as, the acting band, #bizcart..#bizdone words, and the change of customer (#switchacct,
#switched, #undone) through /api/cart-move.php. Each anchor must appear once, or the patch stops (re-read the live copy, R10).
Usage: patch_cart_page.py <cart-page.php>"""
import sys

p = sys.argv[1]
s = open(p, encoding='utf-8').read()


def rep(a, b):
    global s
    n = s.count(a)
    if n != 1:
        sys.exit('anchor found %d times: %r' % (n, a[:90]))
    s = s.replace(a, b)


# ---- the header -------------------------------------------------------------------------------------------------------------------
rep("""declare(strict_types=1);

/** Whether /qr/cart.php""", """// R3c-1: the cart follows acting-as (ADR 22350 (3); CTO 22352 (a); 0154's note): acting as a business you handle billing for shows its
// cart, under the acting band (Switch back through the one switcher, /user/api/context.php); never a Steward, Admin or preview context.
// The Customer step's Change (round 33 #switchacct #switchfree) moves what can move into another of your accounts' carts through
// /api/cart-move.php (R1's CartMove, with "Keep it in my cart"), switches acting-as with it, and reloads into #switched; Undo is #undone.
// A business's checkout (#bizcart #bizbilling #bizreview #bizdone) pays from its own wallet; its receipt goes to its billing email.
declare(strict_types=1);

/** Whether /qr/cart.php""")

# ---- the holder: ?for, else acting-as ---------------------------------------------------------------------------------------------
rep("""    $bizName = $holder['type'] === 'listing' ? (string) (Billing::owner($pdo, 'listing', $holder['id'])['name'] ?? '') : '';""",
    """    $role = '';
    if ($me) {   // acting-as (R3c-1): an Owner or a billing role on a business; a Steward, Admin or the sample business never
        require_once __DIR__ . '/../lib/Roles.php'; require_once __DIR__ . '/../lib/Billing.php';
        $ctx = Roles::current($pdo, (int) $me['id']);
        $ent = $ctx['kind'] === 'org' && empty($ctx['scope']['preview']) ? (int) ($ctx['scope']['entity'] ?? 0) : 0;
        if ($holder['type'] === 'user' && $ent > 0 && Billing::canManage($pdo, (int) $me['id'], 'listing', $ent)) $holder = ['type' => 'listing', 'id' => $ent];
        if ($holder['type'] === 'listing') foreach (Roles::contexts($pdo, (int) $me['id']) as $c) if ($c['key'] === 'entity:' . $holder['id']) $role = (string) $c['sub'];
    }
    $biz = $holder['type'] === 'listing' ? Billing::owner($pdo, 'listing', $holder['id']) : [];
    $bizName = (string) ($biz['name'] ?? '');""")
rep("""            'hold' => ($me && CartHold::on()""", """            'role' => $role !== '' ? $role : 'Billing', 'bizEmail' => (string) ($biz['email'] ?? ''), 'bizBilling' => $biz ? '/plans.php?listing=' . (int) $holder['id'] : '',
            'hold' => ($me && CartHold::on()""")

# ---- styles -------------------------------------------------------------------------------------------------------------------------
rep("""</style>
<div class="tvc" id="tvc" aria-busy="true">""", """  /* R3c-1: the acting band (brand.md's Grounded Amber, round 19), the business line, and the change of customer's fit list */
  .tvc .actband{display:flex;align-items:center;gap:.5rem;background:color-mix(in srgb,#8f5600 10%,var(--card));border:1px solid color-mix(in srgb,#8f5600 45%,var(--card));border-left:4px solid #8f5600;color:var(--ink);border-radius:.5rem;padding:.45rem .7rem;margin:0 0 .6rem;font-size:.88rem}
  .tvc .actband button{margin-left:auto;font:inherit;font-weight:600;color:var(--link);background:none;border:0;cursor:pointer;min-height:30px;padding:0 .2rem}.tvc .actband button:hover{text-decoration:underline}
  .tvc .bizline{margin:-.45rem 0 .6rem;font-size:.86rem;color:var(--mut)}.tvc.co>.bizline{display:none}
  .tvc .fit{list-style:none;margin:.6rem 0;padding:0}.tvc .fit li{display:flex;gap:.5rem;align-items:flex-start;padding:.35rem 0;font-size:.88rem;border-bottom:1px solid var(--line)}.tvc .fit li:last-child{border-bottom:0}
  .tvc .fit li svg.i{width:16px;height:16px;margin-top:.15rem}.tvc .fit li.y svg{color:var(--sagedk)}.tvc .fit li.w svg{color:#8f5600}.tvc .fit li.n{color:var(--mut)}
  .tvc .fit button{font:inherit;font-weight:600;color:var(--link);background:none;border:0;padding:0 .15rem;cursor:pointer;min-height:30px;text-decoration:underline}
  .tvc .opt.dis small{white-space:normal}
  .tvc .cohd h1{font:700 1.9rem var(--tv-font-head,Merriweather,Georgia,serif)}   /* round 33's serif Checkout (the shell's h1 rule won on the live page; PM 2026-12-26) */
  @media (max-width:767px){.tvc .cohd h1{font-size:1.35rem}.tvc .actband{margin:0 3px .6rem}.tvc .bizline{margin:-.3rem .6rem .5rem}.tvc .fit button{min-height:40px}}
</style>
<div class="tvc" id="tvc" aria-busy="true">
  <div class="actband" id="tvc-act" hidden><svg class="i"><use href="#tvc-store"/></svg><span id="tvc-actt"></span><button type="button" data-switch="member">Switch</button></div>""")
rep("""  <p class="swline" id="tvc-sw" hidden></p>""", """  <p class="bizline" id="tvc-bizline" hidden></p>
  <p class="swline" id="tvc-sw" hidden></p>""")
rep("""        <div id="tvc-dones"></div>""", """        <div class="notice ok2" role="status" tabindex="-1" id="tvc-mvnote" hidden></div>
        <div id="tvc-dones"></div>
        <section class="card tv-bleed" id="tvc-s-switch" hidden>
          <div class="hd"><h2>Customer</h2><span></span></div>
          <fieldset class="pick"><legend><b>Check out as</b><span>your accounts</span></legend><div id="tvc-accts"><p class="small">Loading your accounts…</p></div></fieldset>
          <ul class="fit" id="tvc-fit"></ul>
          <p class="hint" id="tvc-mvhint"></p>
          <p class="small">Paying from another login? <a class="tl" href="/logout.php">Sign out and sign in with it</a>. This cart stays on your account.</p>
        </section>""")

# ---- the cart: the band, the business line, Check out for a business, Switch through the one switcher ----------------------------------
rep("""    $('who').textContent = biz ? (C.bizName ? '· ' + C.bizName : '') : (C.name ? '· ' + C.name : '');""",
    """    $('who').textContent = biz ? (C.bizName ? '· ' + C.bizName : '') : (C.name ? '· ' + C.name : '');
    if (biz) { $('bizline').hidden = false; $('bizline').textContent = 'Paid from ' + C.bizName + '\\u2019s wallet. Only people who handle its billing see this cart.'; }""")
rep("""!n ? 'Nothing in your cart to check out.' : biz ? 'Checking out a business\\u2019s cart comes with the change of customer. Nothing here is lost.' : '';""",
    """!n ? 'Nothing in your cart to check out.' : '';   // a business's cart checks out too (R3c-1)""")
rep("""      out.push('<a class="tl" href="/qr/cart.php?for=listing:' + id + C.look + '">Switch to ' + esc(g.name) + '\\u2019s cart</a>');""",
    """      out.push('<a class="tl" href="/qr/cart.php?for=listing:' + id + C.look + '" data-switch="entity:' + id + '">Switch to ' + esc(g.name) + '\\u2019s cart</a>');""")
rep("""  if (biz) { $('sw').innerHTML = '<a class="tl" href="/qr/cart.php' + (C.look ? '?look=new' : '') + '">Switch to your own cart</a>'; $('sw').hidden = false; }""",
    """  if (biz) { $('act').hidden = false; $('actt').innerHTML = 'Acting as <b>' + esc(C.bizName) + '</b> \\u00b7 ' + esc(C.role); }   // the acting band (round 33)
  function switchTo(key, hash) {   // acting-as through the one switcher (/user/api/context.php, as the context menu), then this cart again
    return fetch('/api/auth/session.php', { credentials: 'include' }).then(function (r) { return r.json(); }).then(function (s) {
      return fetch('/user/api/context.php', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': s.csrf_token }, body: JSON.stringify({ context: key }) });
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.ok) throw new Error((d.error && d.error.message) || 'That didn\\u2019t switch. Try again.');
      goTo('/qr/cart.php' + (C.look ? '?look=new' : '') + (hash || ''));
    });
  }
  function goTo(url) {   // a new address loads; the same one with a new #step is read again (its acting-as changed on the server)
    var u = new URL(url, location.href);
    if (u.pathname + u.search === location.pathname + location.search) { history.replaceState(null, '', u.hash || location.pathname + location.search); location.reload(); }
    else location.href = u.href;
  }""")
rep("""    return Go.go({ action: 'lines', type: 'listing', id: H.id }).then(function (d) { paint(d.lines, null); });""",
    """    return Go.go({ action: 'lines', type: 'listing', id: H.id }).then(function (d) { paint(d.lines, null); route(); });""")

# ---- the checkout: Customer → Change (#switchacct), the business's words ----------------------------------------------------------------
rep("""    if (f.indexOf(h) < 0 || biz) { if (CO.step) close(); return; }""",
    """    if (h === 'switchacct' && C.member && !CO.hold) { if (!last) return; return show('switch'); }
    if (f.indexOf(h) < 0) { if (CO.step) close(); return; }""")
rep("""    ['customer', 'billing', 'shipping', 'review', 'done'].forEach(function (k) { $('s-' + k).hidden = k !== s; });""",
    """    ['customer', 'billing', 'shipping', 'review', 'done', 'switch'].forEach(function (k) { $('s-' + k).hidden = k !== s; });
    $('mvnote').hidden = !MV.note || s !== 'billing';""")
rep("""    if (s === 'billing') billing();""", """    if (s === 'billing') billing();
    if (s === 'switch') accounts();""")
rep("""    (s === 'done' ? $('fin') : $('coh')).focus({ preventScroll: true }); window.scrollTo(0, 0);""",
    """    var fo = s === 'done' ? $('fin') : s === 'billing' && MV.note ? $('mvnote') : $('coh');
    fo.focus({ preventScroll: true }); window.scrollTo(0, 0);""")
rep("""    var f = flow(), cur = CO.step === 'done' ? 99 : f.indexOf(CO.step);""", """    var f = flow(), cur = CO.step === 'done' ? 99 : CO.step === 'switch' ? -1 : f.indexOf(CO.step);""")
rep("""      if (k === 'customer' && C.member) cls = 'ok';   // a member is themself (round 10): nothing to fill in""",
    """      if (k === 'customer' && C.member) cls = CO.step === 'switch' ? 'on' : 'ok';   // a member is themself (round 10), or changes it (R3c-1)""")
rep("""  function done(k, txt, edit) { return '<div class="done"><span class="wrapln"><b>' + k + '</b>' + txt + '</span>' + (edit ? '<a class="tl" href="#' + edit + '">Edit</a>' : '') + '</div>'; }""",
    """  function done(k, txt, edit, lbl, why) { return '<div class="done"><span class="wrapln"><b>' + k + '</b>' + txt + '</span>' + (edit ? '<a class="tl" href="#' + edit + '"' + (why ? ' aria-disabled="true" title="' + esc(why) + '" data-why' : '') + '>' + (lbl || 'Edit') + '</a>' : '') + '</div>'; }
  function lockWhy() {   // Change is greyed from Place order on (CartHold::locked; CTO 22352 (d)), and while the new checkout is off
    if ((CO.hold && CO.hold.open) || (last && last.locked) || CO.placing) return 'Your order is going through, so who it\\u2019s for can\\u2019t change now.';
    return C.held ? '' : 'Changing the customer opens with the new checkout. Until then, pay on today\\u2019s checkout.';
  }""")
rep("""    if (C.member) h += done('Customer', esc((C.name || 'You') + (C.email ? ' \\u00b7 ' + C.email : '')), '');""",
    """    if (s === 'switch') { $('dones').innerHTML = ''; return; }   // the Customer card itself is showing (R3c-1)
    if (C.member) h += done('Customer', esc(biz ? C.bizName + (C.bizEmail ? ' \\u00b7 ' + C.bizEmail : '') : (C.name || 'You') + (C.email ? ' \\u00b7 ' + C.email : '')), 'switchacct', 'Change', lockWhy());""")
rep("""      Go.go({ action: 'wallet', type: H.type }).then(function (d) {""", """      Go.go({ action: 'wallet', type: H.type, id: H.id }).then(function (d) {   // the business's own wallet only (0154's note, 0166 \\u00a76a)""")
rep("""    $('bhint').textContent = (na ? 'Sales tax on GO Codes comes from ' + (C.member ? 'the billing' : 'this') + ' address. ' : '') + 'Nothing is held or charged until you place your order.';""",
    """    $('bhint').textContent = (na ? 'Sales tax on GO Codes comes from ' + (biz ? C.bizName + '\\u2019s billing' : C.member ? 'the billing' : 'this') + ' address. ' : '') + 'Nothing is held or charged until you place your order.';
    var lg = $('wallet').querySelector('legend b'); if (lg) lg.textContent = biz ? C.bizName + '\\u2019s wallet' : 'Your wallet';""")
rep("""    $('cards').innerHTML = h + opt('new', 'plus', 'A new card', 'Kept in your wallet for the renewals');""",
    """    $('cards').innerHTML = h + opt('new', 'plus', 'A new card', 'Kept in ' + (biz ? C.bizName + '\\u2019s' : 'your') + ' wallet for the renewals');""")
rep("""    h += '<div class="hd"><h2>Your order</h2><span><a class="tl" href="#" data-close>Edit cart</a></span></div>';""",
    """    h += '<div class="hd"><h2>' + (biz ? esc(C.bizName) + '\\u2019s order' : 'Your order') + '</h2><span><a class="tl" href="#" data-close>Edit cart</a></span></div>';""")
rep("""      var r = [], on = ' on your ' + esc(cardLbl());""", """      var r = [], on = ' on ' + (biz ? esc(C.bizName) + '\\u2019s ' : 'your ') + esc(cardLbl());""")

# the summary and Continue while changing the customer: what moves, and "Check out as X"
rep("""    if (s === 'done') { $('cosumb').innerHTML = ''; bar(); return; }""",
    """    if (s === 'done') { $('cosumb').innerHTML = ''; bar(); return; }
    if (s === 'switch') {   // the summary follows the chosen account (22360, 22366)
      var a = MV.pick, its = a ? a.items.filter(function (i) { return ['move', 'merge', 'waits'].indexOf(i.fit) >= 0 && !MV.keep[i.key]; }) : [];
      list = a ? '<p class="small" style="margin:.2rem 0 .3rem"><b>' + (a.cur ? 'Staying with ' : 'Moving to ') + esc(a.name) + '</b></p>' + (a.cur ? buy().map(function (l) { return mini(l, false); }).join('')
        : its.map(function (i) { return '<div class="mini"><span class="mn wrap">' + esc(i.title) + (i.fit !== 'move' ? '<small class="sub">' + (i.fit === 'merge' ? 'Already in its cart' : 'Waits for a plan') + '</small>' : i.note ? '<small class="sub">' + esc(i.note) + '</small>' : '') + '</span><span>' + (i.fit === 'waits' ? '' : money(i.to_cents)) + '</span></div>'; }).join('')) : '';
      h = '<div class="sumhd"><b>Order summary</b><a class="tl" href="#" data-close>Edit cart</a></div>' + list + '<a class="gobtn" href="#" data-next' + (a && !a.cur && !its.length ? ' aria-disabled="true" title="' + esc(CartMoveNothing) + '"' : '') + '>' + esc(nextLbl()) + '</a>';
      $('cosumb').innerHTML = h; $('phl').innerHTML = list; $('phtot').textContent = ''; $('phsum').hidden = false; bar(); return;
    }""")
rep("""  function nextLbl() { var f = flow(), n = f[f.indexOf(CO.step) + 1]; return n ? 'Continue to ' + n : 'Place order'; }""",
    """  function nextLbl() {
    if (CO.step === 'switch') return MV.pick && !MV.pick.cur ? 'Check out as ' + MV.pick.name : 'Continue to billing';
    var f = flow(), n = f[f.indexOf(CO.step) + 1]; return n ? 'Continue to ' + n : 'Place order';
  }""")
rep("""    $('bstep').textContent = 'Step ' + (STEPS.indexOf(s) + 1) + ' of 4 \\u00b7 ' + (s === 'review' && C.member ? 'held: ' : '') + totTxt(m);""",
    """    $('bstep').textContent = 'Step ' + (s === 'switch' ? 1 : STEPS.indexOf(s) + 1) + ' of 4' + (s === 'switch' ? '' : ' \\u00b7 ' + (s === 'review' && C.member ? 'held: ' : '') + totTxt(m));""")

# the done states for a business's order (#bizdone)
rep("""    var V = CO.hold, st = hstate(V), card = esc(cardLbl()), held = money(V.held_cents), h = '', first = (C.name || '').split(' ')[0];""",
    """    var V = CO.hold, st = hstate(V), card = esc(cardLbl()), held = money(V.held_cents), h = '', first = (C.name || '').split(' ')[0];
    var your = biz ? esc(C.bizName) + '\\u2019s ' : 'your ';   // a business's order is paid from its card (R3c-1, #bizdone)""")
rep("""    var H1 = { done: 'Setting up your order\\u2026',""", """    var H1 = { done: biz ? 'Thank you. ' + C.bizName + '\\u2019s order is being set up.' : 'Setting up your order\\u2026',""")
rep("""      regdone: 'Thank you' + (first ? ', ' + first : '') + '. You\\u2019re all set.',""",
    """      regdone: biz ? 'Thank you. ' + C.bizName + '\\u2019s order is all set.' : 'Thank you' + (first ? ', ' + first : '') + '. You\\u2019re all set.',""")
rep("""      h += '<li><span class="ps ok">' + svg('check') + '</span><span>' + held + ' on hold on your ' + card + '</span></li></ol>';""",
    """      h += '<li><span class="ps ok">' + svg('check') + '</span><span>' + held + ' on hold on ' + your + card + '</span></li></ol>';""")
rep("""      if (st === 'done') h += '<p class="small">Nothing is charged until everything is set up. If any part doesn\\u2019t go through, we release the hold. This usually takes a few seconds.</p>';""",
    """      if (st === 'done') h += '<p class="small">Nothing is charged until everything is set up. If any part doesn\\u2019t go through, we release the hold. This usually takes a few seconds.</p>' + bizReceipt();""")
rep("""      h += '<div class="grp">Order ' + esc(V.no) + ' \\u00b7 ' + money(V.captured_cents) + ' charged to your ' + card + '</div>';""",
    """      h += '<div class="grp">Order ' + esc(V.no) + ' \\u00b7 ' + money(V.captured_cents) + ' charged to ' + your + card + '</div>';""")
rep("""      h += '<p class="small">Your receipt is on its way to ' + esc(V.email) + '.</p><a class="gobtn" href="/qr/">Go to my GO Codes</a>';""",
    """      h += biz ? bizReceipt() : '<p class="small">Your receipt is on its way to ' + esc(V.email) + '.</p><a class="gobtn" href="/qr/">Go to my GO Codes</a>';""")
rep("""    $('s-done').innerHTML = h;
  }
  function doneView() {""", """    $('s-done').innerHTML = h;
    if (biz && (st === 'done' || st === 'regdone' || st === 'partial')) ownNext();
  }
  function bizReceipt() {   // round 18; CFO 22353 (e): its billing email, else its owner's, with a way to add one (there's no billing-email field yet)
    if (!biz) return '';
    return '<p class="small">Once it\\u2019s charged, ' + esc(C.bizName) + '\\u2019s receipt goes to ' + esc(C.bizEmail || 'its owner') + ' and its Orders. <a class="tl" href="' + esc(C.bizBilling) + '">Add a billing email</a></p><div id="tvc-ownnext"></div>';
  }
  function ownNext() {   // "Check out Personal Plus next" when your own cart still has items (member advocate 22363 (3), 22374)
    Go.status().then(function (d) {
      var L = d.lines || { lines: [] }, el = $('ownnext'); if (!el || !L.lines.length) return;
      var nm = L.lines.length === 1 ? L.lines[0].name : L.lines.length + ' items';
      el.innerHTML = '<a class="gobtn alt" href="#" data-switch="member" data-hash="#billing">Check out ' + esc(nm) + ' next</a><p class="small">' + esc(names(L.lines.map(function (l) { return l.name; }))) + ' ' + (L.lines.length === 1 ? 'is' : 'are') + ' waiting in your own cart.</p>';
    }).catch(function () {});
  }
  // ---- the change of customer (R3c-1; round 33 #switchacct #switchfree #switched #undone): /api/cart-move.php ----------------------
  var CartMoveNothing = 'Nothing in this cart can move here.';
  var MV = { list: null, pick: null, keep: {}, note: '' };
  function mvgo(body) {
    return fetch('/api/auth/session.php', { credentials: 'include' }).then(function (r) { return r.json(); }).then(function (s) {
      return fetch('/api/cart-move.php', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': s.csrf_token }, body: JSON.stringify(body) });
    }).then(function (r) { return r.json(); }).then(function (d) { if (!d.ok) throw new Error((d.error && d.error.message) || 'That didn\\u2019t work. Nothing moved.'); return d; });
  }
  function accounts() {
    var why = lockWhy();
    if (why) { $('accts').innerHTML = '<p class="small">' + esc(why) + '</p>'; $('fit').innerHTML = ''; $('mvhint').textContent = ''; return; }
    if (MV.list) return drawAccounts();
    mvgo({ action: 'accounts', from: H }).then(function (d) {
      var n = last ? last.lines.length : 0;
      MV.list = [{ cur: true, name: biz ? C.bizName : (C.name || 'You'), role: biz ? C.role : 'You', key: biz ? 'entity:' + H.id : 'member', items: [], moves: n, total: n }].concat(d.accounts);
      MV.pick = MV.list.filter(function (a) { return !a.cur && !a.greyed; })[0] || MV.list[0];
      if (!d.on) { $('accts').innerHTML = '<p class="small">' + esc(d.off) + '</p>'; return; }
      drawAccounts(); refresh();
    }).catch(function (x) { $('accts').innerHTML = '<p class="small">' + esc(x.message) + ' <a class="tl" href="#switchacct" data-retry>Try again</a></p>'; });
  }
  function itemWord(i) { return { go_code: ' GO Code', plan: ' plan', pack: '', domain: '', oneoff: '' }[i.kind] || ''; }
  function drawAccounts() {
    var p = MV.pick, h = '';
    MV.list.forEach(function (a, k) {
      var sub = a.cur ? (a.role === 'You' ? 'You' : a.role) + ' \\u00b7 all ' + a.total + (a.total === 1 ? ' item' : ' items')
        : a.greyed ? a.why : a.role + ' \\u00b7 ' + a.moves + ' of your ' + a.total + ' items can move here';
      var on = a === p;
      h += a.greyed ? '<div class="opt dis"><input type="radio" name="tvc-ac" disabled aria-label="' + esc(a.name + ': ' + a.why) + '">' + svg(a.type === 'user' ? 'user' : 'store') + '<span><b>' + esc(a.name) + '</b><small>' + esc(sub) + '</small></span></div>'
        : '<label class="opt' + (on ? ' on' : '') + '"><input type="radio" name="tvc-ac" value="' + k + '"' + (on ? ' checked' : '') + '>' + svg(a.cur ? (biz ? 'store' : 'user') : a.type === 'user' ? 'user' : 'store') + '<span><b>' + esc(a.name) + '</b><small>' + esc(sub) + '</small></span></label>';
    });
    $('accts').innerHTML = h;
    var f = '', nm = p ? esc(p.name) : '', its = 0;
    if (p && !p.cur) p.items.forEach(function (i) {
      var t = '<b>' + esc(i.title) + '</b>';
      if (MV.keep[i.key]) { f += '<li class="n">' + svg('x') + '<span>' + t + ' stays in your cart. <button type="button" data-keep="' + esc(i.key) + '">Move it</button></span></li>'; return; }
      if (i.fit === 'move' && i.kind === 'domain') { its++; f += '<li class="y">' + svg('check') + '<span>' + t + ', registered to ' + nm + ': the name belongs to ' + (p.type === 'user' ? 'you' : 'the business, not to you') + '. Non-refundable once registered. <button type="button" data-keep="' + esc(i.key) + '">Keep it in my cart</button></span></li>'; return; }
      if (i.fit === 'move') { its++; f += '<li class="y">' + svg('check') + '<span>' + t + itemWord(i) + (i.note ? ' ' + esc(i.note) : '') + '</span></li>'; return; }
      if (i.fit === 'merge') { its++; f += '<li class="y">' + svg('check') + '<span>' + t + ' is already in ' + nm + '\\u2019s cart, so we won\\u2019t add it twice</span></li>'; return; }
      if (i.fit === 'waits') { its++; f += '<li class="w">' + svg('alert') + '<span>' + t + ' waits until ' + nm + ' has a plan; it\\u2019s on Free, so nothing is charged for it now. <a class="tl" href="/plans.php?listing=' + p.id + '">Add a plan</a></span></li>'; return; }
      f += '<li class="n">' + svg('x') + '<span>' + t + ': ' + esc(i.why.replace(/\\.$/, '')) + '</span></li>';
    });
    $('fit').innerHTML = f;
    $('mvhint').textContent = !p || p.cur ? '' : !its ? CartMoveNothing : (its === 1 ? 'This moves' : 'These ' + (its < 10 ? ['', '', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine'][its] : its) + ' move') + ' into ' + (p.type === 'user' ? 'your own cart' : p.name + '\\u2019s cart, next to its own. ' + p.name + '\\u2019s billing team will see them and their order') + '. Nothing is lost, and you can move them back.';
  }
  function doMove(b) {   // CartMove::move with what you keep, acting-as switched by the endpoint, then back here into #switched
    var p = MV.pick;
    if (!p || p.cur) return step('billing');
    var except = Object.keys(MV.keep).filter(function (k) { return MV.keep[k]; });
    TvAsk.busy(b, true);
    mvgo({ action: 'move', from: H, to: { type: p.type, id: p.id }, except: except }).then(function (d) {
      var m = d.move, moved = m.moved.map(function (x) { return x.title; }).concat(m.merged.map(function (x) { return x.title; }));
      var stay = m.stayed.map(function (x) { return x.title; });
      var t = '<b>' + esc(names(moved)) + (moved.length === 1 ? ' is' : ' are') + ' now in ' + (p.type === 'user' ? 'your own cart' : esc(m.to_name) + '\\u2019s cart') + ',</b> priced for its account.'
        + (stay.length ? ' ' + esc(names(stay)) + (stay.length === 1 ? ' is' : ' are') + ' waiting in ' + (biz ? esc(C.bizName) + '\\u2019s' : 'your own') + ' cart.' : '')
        + m.prices.map(function (x) { return ' ' + esc(x.title) + ': <s>' + money(x.old) + '</s> \\u2192 ' + money(x.new) + '.'; }).join('')
        + (m.promo && m.promo.code ? ' ' + esc(m.promo.kept ? 'Your code ' + m.promo.code + ' still applies.' : m.promo.why + ' It stays with your own cart.') : '');
      try { sessionStorage.setItem('tvc-moved', JSON.stringify({ html: t, id: m.move_id, back: names(moved), n: moved.length })); } catch (x) {}
      goTo(d.go + (d.go.indexOf('?') < 0 && C.look ? '?look=new' : '') + '#billing');
    }).catch(function (x) { TvAsk.busy(b, false); TvAsk.say(x.message, { anchor: b, bad: true }); });
  }
  function mvNote() {   // #switched and #undone, after the reload: the notice at the top, focused, Undo while it can be undone
    var r = null; try { r = JSON.parse(sessionStorage.getItem('tvc-moved') || 'null'); sessionStorage.removeItem('tvc-moved'); } catch (x) {}
    if (!r) return;
    MV.note = r.html; MV.id = r.id || 0; MV.back = r.back || ''; MV.n = r.n || 0;
    $('mvnote').innerHTML = svg('check') + '<span>' + r.html + '</span>' + (MV.id ? '<a class="tl" href="#" data-mvundo>Undo</a>' : '');
    if (!location.hash) location.hash = 'billing';
  }
  function doUndo(b) {
    TvAsk.busy(b, true);
    mvgo({ action: 'undo', move_id: MV.id }).then(function (d) {
      var u = d.undo.back_to.type === 'user';
      try { sessionStorage.setItem('tvc-moved', JSON.stringify({ html: '<b>' + esc(MV.back) + (MV.n === 1 ? ' is' : ' are') + ' back in ' + (u ? 'your' : 'its') + ' cart,</b> at ' + (u ? 'your' : 'its') + ' prices.', id: 0 })); } catch (x) {}
      goTo(d.go + (d.go.indexOf('?') < 0 && C.look ? '?look=new' : '') + '#billing');
    }).catch(function (x) { TvAsk.busy(b, false); TvAsk.say(x.message, { anchor: b, bad: true }); });
  }
  function doneView() {""")
rep("""'We released the ' + held + ' hold on your ' + card + '. '""", """'We released the ' + held + ' hold on ' + your + card + '. '""")
rep("""    if (s === 'review') { if (off()) return TvAsk.say(LATER, { anchor: b }); return C.member ? placeMember(b) : place(b); }""",
    """    if (s === 'review') { if (off()) return TvAsk.say(LATER, { anchor: b }); return C.member ? placeMember(b) : place(b); }
    if (s === 'switch') return doMove(b);""")
rep("""    if ((b = e.target.closest('[data-apt]'))) {""", """    if ((b = e.target.closest('[data-keep]'))) { var kk = b.getAttribute('data-keep'); MV.keep[kk] = !MV.keep[kk]; drawAccounts(); summary(); var nb = root.querySelector('[data-keep="' + kk + '"]'); if (nb) nb.focus(); return; }
    if ((b = e.target.closest('[data-mvundo]'))) { e.preventDefault(); return doUndo(b); }
    if ((b = e.target.closest('[data-why]'))) { e.preventDefault(); return TvAsk.say(b.title, { anchor: b }); }
    if ((b = e.target.closest('[data-retry]'))) { e.preventDefault(); MV.list = null; return accounts(); }
    if ((b = e.target.closest('[data-apt]'))) {""")
rep("""    if (e.target.name === 'tvc-w') {""", """    if (e.target.name === 'tvc-ac') { MV.pick = MV.list[+e.target.value]; drawAccounts(); summary(); var r = root.querySelector('input[name="tvc-ac"]:checked'); if (r) r.focus(); return; }   // focus stays on the chosen account (22377)
    if (e.target.name === 'tvc-w') {""")
rep("""    var it = e.target.closest('[data-key]'), b;""", """    var it = e.target.closest('[data-key]'), b;
    if ((b = e.target.closest('[data-switch]'))) { e.preventDefault(); TvAsk.busy(b, true); switchTo(b.getAttribute('data-switch'), b.getAttribute('data-hash') || '').catch(function (x) { TvAsk.busy(b, false); TvAsk.say(x.message, { anchor: b, bad: true }); }); return; }""")
rep("""  if (C.member && C.hold) watch(C.hold);""", """  mvNote();
  if (C.member && C.hold) watch(C.hold);""")

open(p, 'w', encoding='utf-8').write(s)
print('patched', p)
