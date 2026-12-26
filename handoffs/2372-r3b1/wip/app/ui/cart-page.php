<?php
// app/ui/cart-page.php — the cart (#2372 R3a-2a; round 33 of design/2372-cart/cart-mockup.html: member #cart, #issues,
// #empty, #saved; guest #gcart). One list and one subtotal per holder (CartLines::lines, decisions/0154's note: a cart has
// one holder and its items never mix), with Save for later and Move to cart, a pack's −/+, Remove with Undo (adds and
// moves only, 0154; never money), the price at add old → new, and a domain someone registered meanwhile (Find another).
// Every line action is R3a-1's, on /api/go-codes.php. The cart itself never charges or holds; its checkout's money calls are below
// (the cart's own placing is R3b, switched on with CartHold::ON).
// R3a-2b: Check out opens the stepped checkout (round 33: member #billing #declined #shipping #shipaddr #review; guest #guest
// #guest-err #gbilling #greview #gdone) on the same page. A guest's order is today's GO Codes order (QrIssue::checkout, then
// QrIssue::payCard with a one-time card token from Intuit, both through guardReal, R29). A member's Place order is R3b's, greyed until then.
// R3b-1: a member's Place order (CartCheckout on R1's CartHold, while CartHold::on()): Review's lines priced by their adapters, the tax from the
// order's own invoice, then round 33's #placing #neterr #unknown and the result: #done #resolving #regfail #timeout #cancelled #regdone #partial.
// Shown while CartHold::on(), to a test account (TestAccounts), or with ?look=new; otherwise /qr/cart.php is unchanged.
declare(strict_types=1);

/** Whether /qr/cart.php shows this cart: the switch, a test account, or asked for (?look=new); ?look=classic never. */
function tv_cart_new(PDO $pdo, ?array $me): bool
{
    $look = (string) ($_GET['look'] ?? '');
    if ($look === 'classic') return false;
    require_once __DIR__ . '/../lib/CartLines.php';
    if (!CartLines::ready($pdo)) return false;   // R3a-1's columns first
    if ($look === 'new') return true;
    require_once __DIR__ . '/../lib/CartHold.php';
    if (CartHold::on()) return true;
    require_once __DIR__ . '/../lib/TestAccounts.php';
    return $me !== null && TestAccounts::isTestUser($pdo, (int) $me['id']);
}

/** The cart page's body (after tv_page_start). $for: another account's cart this person handles billing for ('listing:<id>'). */
function tv_cart_page(PDO $pdo, ?array $me): void
{
    require_once __DIR__ . '/../lib/CartHold.php';
    $holder = ['type' => 'user', 'id' => 0];
    if ($me && preg_match('/^listing:(\d+)$/', (string) ($_GET['for'] ?? ''), $m)) {
        require_once __DIR__ . '/../lib/Billing.php';
        if (Billing::canManage($pdo, (int) $me['id'], 'listing', (int) $m[1])) $holder = ['type' => 'listing', 'id' => (int) $m[1]];
    }
    $bizName = $holder['type'] === 'listing' ? (string) (Billing::owner($pdo, 'listing', $holder['id'])['name'] ?? '') : '';
    tv_go_head('cart', false);   // Go (js/go-codes.js) and its styles; no GO Codes tabs: this cart holds everything
    $hold = 0;   // the order shown on load: ?order=<id> (the order emails' link, R3b-2) when this person may see it, else the holder's open order
    if ($me && CartHold::on()) {
        $asked = (int) ($_GET['order'] ?? 0);
        if ($asked > 0) { try { CartHold::view($pdo, (int) $me['id'], $asked); $hold = $asked; } catch (Throwable $e) { $hold = 0; } }   // not theirs: their own cart, as if unasked
        if (!$hold && ($lk = CartHold::locked($pdo, $holder))) $hold = (int) $lk['id'];
    }
    $cfg = ['member' => (bool) $me, 'name' => $me ? (string) ($me['display_name'] ?? '') : '', 'holder' => $holder, 'held' => CartHold::on(), 'bizName' => $bizName,
            'hold' => $hold,
            'email' => $me ? (string) ($me['email'] ?? '') : '', 'types' => Qr::TYPES, 'look' => (string) ($_GET['look'] ?? '') === 'new' ? '&look=new' : ''];
    ?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <symbol id="tvc-trash" viewBox="0 0 24 24"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></symbol>
  <symbol id="tvc-minus" viewBox="0 0 24 24"><path d="M5 12h14"/></symbol>
  <symbol id="tvc-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
  <symbol id="tvc-cart" viewBox="0 0 24 24"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.4a1 1 0 0 0 1 .8h9.7a1 1 0 0 0 1-.8L21 7H6"/></symbol>
  <symbol id="tvc-store" viewBox="0 0 24 24"><path d="M3 9l1.5-5h15L21 9M3 9v11h18V9M3 9h18M9 20v-6h6v6"/></symbol>
  <symbol id="tvc-disk" viewBox="0 0 24 24"><ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></symbol>
  <symbol id="tvc-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></symbol>
  <symbol id="tvc-star" viewBox="0 0 24 24"><path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/></symbol>
  <symbol id="tvc-pen" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4"/></symbol>
  <symbol id="tvc-bookmark" viewBox="0 0 24 24"><path d="M6 3h12v18l-6-4-6 4z"/></symbol>
  <symbol id="tvc-alert" viewBox="0 0 24 24"><path d="M12 3l10 18H2zM12 10v5M12 18h.01"/></symbol>
  <symbol id="tvc-qr" viewBox="0 0 24 24"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM6 6h1M17 6h1M6 17h1M14 14h3v3M20 14v1M14 20h1M17 20h4v-3"/></symbol>
  <symbol id="tvc-check" viewBox="0 0 24 24"><path d="M5 12l5 5 9-10"/></symbol>
  <symbol id="tvc-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
  <symbol id="tvc-padlock" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
  <symbol id="tvc-cc" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/></symbol>
  <symbol id="tvc-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></symbol>
  <symbol id="tvc-chev" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></symbol>
</svg>
<style>
  .tvc{--page:#E4DCC5;--sec:#EDE6D5;--card:#F6F1E4;--edge:#E3DBC6;--fedge:#8D7E68;--line:color-mix(in srgb,#3E2B1F 20%,#E4DCC5);--ink:#2A1D14;--mut:color-mix(in srgb,#2A1D14 35%,#7A6A52);--copper:#C85A17;--btn:#92400E;--btnhover:#78350F;--btntext:#E4DCC5;--sagedk:#2F6B4A;--link:#92400E;color:var(--ink);max-width:1120px;margin:0 auto}
  .tvc [hidden]{display:none!important}
  .tvc svg.i{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;flex:0 0 auto}
  .tvc .carthd{display:flex;align-items:center;gap:.5rem;margin:0 0 .7rem}.tvc .carthd h1{margin:0;flex:1;display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
  .tvc .cnt{font:700 .8rem Inter,system-ui,sans-serif;background:var(--sec);border:1px solid var(--fedge);border-radius:999px;padding:.05rem .55rem;color:var(--ink)}
  .tvc .who{font-size:.95rem;color:var(--mut);font-weight:500;white-space:nowrap}
  .tvc .hb{position:relative;width:44px;height:44px;border-radius:50%;display:grid;place-items:center;color:var(--ink);border:1px solid var(--fedge);background:var(--card)}.tvc .hb:hover{color:var(--btn);border-color:var(--btn)}
  .tvc .hb b{position:absolute;top:-3px;right:-3px;background:var(--btn);color:var(--btntext);font-size:.62rem;border-radius:999px;padding:0 .3rem;line-height:1rem}
  .tvc .swline{margin:-.45rem 0 .6rem;font-size:.86rem;display:flex;flex-wrap:wrap;gap:.2rem 1rem}
  .tvc a.tl{color:var(--link);font-weight:600;display:inline-flex;align-items:center;min-height:30px}
  .tvc .grid{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:1rem;align-items:start}
  .tvc .card{background:var(--card);border:1px solid var(--edge);border-radius:.75rem;padding:.4rem 1rem}
  .tvc .card h2{font:700 1.02rem Merriweather,Georgia,serif;margin:.6rem 0 .1rem}
  .tvc .card .hd{display:flex;justify-content:space-between;align-items:baseline;border-bottom:1px solid var(--line);padding:.4rem 0 .5rem}
  .tvc .it{display:grid;grid-template-columns:96px minmax(0,1fr) auto;gap:.9rem;padding:.9rem 0;border-bottom:1px solid var(--line)}.tvc .it:last-child{border-bottom:0}
  .tvc .pic{width:96px;height:96px;border-radius:.4rem;background:#fff;border:1px solid var(--edge);display:grid;place-items:center;overflow:hidden}.tvc .pic img{width:84px;height:84px}
  .tvc .pic.ic{background:var(--sec);color:var(--copper)}.tvc .pic.ic svg.i{width:40px;height:40px;stroke-width:1.6}
  .tvc .nm{font-weight:700;color:var(--ink);text-decoration:none;font-size:1rem;display:inline-flex;align-items:center;min-height:30px}.tvc .nm:hover{text-decoration:underline}
  .tvc .kind{font-size:.82rem;color:var(--mut);margin:.1rem 0 .25rem}
  .tvc .ok{font-size:.82rem;color:var(--sagedk);font-weight:600}.tvc .when{font-size:.82rem}
  .tvc .warn{display:flex;gap:.4rem;align-items:flex-start;font-size:.82rem;color:#7a3d0c;background:#F6E6D3;border:1px solid #E2C29C;border-radius:.45rem;padding:.35rem .5rem;margin:.3rem 0}.tvc .warn svg{width:16px;height:16px;margin-top:.1rem}
  .tvc .price{font-weight:700;font-size:1.05rem;text-align:right;white-space:nowrap}.tvc .price small{display:block;font-weight:400;font-size:.76rem;color:var(--mut)}.tvc .price s{color:var(--mut);font-weight:400}
  .tvc .pm{display:none}
  .tvc .acts{display:flex;align-items:center;flex-wrap:wrap;gap:.25rem .2rem;margin-top:.55rem;font-size:.85rem}
  .tvc .acts button.lk{font:inherit;font-weight:600;color:var(--link);background:none;border:0;padding:.2rem .1rem;cursor:pointer;min-height:30px}.tvc .acts button.lk:hover{text-decoration:underline}
  .tvc .acts .sep{color:var(--line);padding:0 .25rem}
  .tvc .qty{display:inline-flex;align-items:center;border:1.5px solid var(--btn);border-radius:999px;height:32px;margin-right:.5rem}
  .tvc .qty button{width:32px;height:30px;border:0;background:none;color:var(--btn);display:grid;place-items:center;cursor:pointer;padding:0}.tvc .qty button[disabled]{color:var(--mut);cursor:not-allowed}
  .tvc .qty span{min-width:1.6rem;text-align:center;font-weight:700}
  .tvc .ib{width:36px;height:36px;border-radius:50%;border:1.5px solid var(--fedge);display:inline-grid;place-items:center;color:var(--ink);background:none;padding:0;cursor:pointer;text-decoration:none}.tvc .ib:hover{border-color:var(--btn);color:var(--btn)}
  .tvc .gone{display:flex;align-items:center;gap:.6rem;padding:.7rem .8rem;margin:.6rem 0;background:#E4EFE7;border:1px solid #B7D3C1;border-radius:.6rem;font-size:.88rem}
  .tvc .gone b{font-weight:600}.tvc .gone button{margin-left:auto;color:var(--sagedk);font:inherit;font-weight:700;background:none;border:0;cursor:pointer;min-height:30px}
  .tvc .note{display:flex;gap:.5rem;align-items:flex-start;padding:.6rem .8rem;margin:0 0 .7rem;background:#F6E6D3;border:1px solid #E2C29C;border-radius:.6rem;font-size:.88rem;color:#7a3d0c}
  .tvc .saved{margin-top:1rem}.tvc .saved .it{grid-template-columns:64px minmax(0,1fr) auto}.tvc .saved .pic{width:64px;height:64px}.tvc .saved .pic img{width:56px;height:56px}
  .tvc .sumcol{position:sticky;top:1rem}
  .tvc .sum{background:var(--card);border:1px solid var(--edge);border-radius:.75rem;padding:1rem}
  .tvc .rows{font-size:.86rem;margin:0 0 .6rem}.tvc .rows div{display:flex;justify-content:space-between;gap:.6rem;padding:.12rem 0}.tvc .rows .off{color:var(--sagedk)}.tvc .rows span:first-child{white-space:nowrap}.tvc .rows span:last-child{text-align:right}
  .tvc .gobtn{display:flex;width:100%;align-items:center;justify-content:center;gap:.4rem;border:0;border-radius:999px;background:var(--btn);color:var(--btntext);font:700 1rem Inter,system-ui,sans-serif;height:46px;cursor:pointer;text-decoration:none}
  .tvc .gobtn:hover{background:var(--btnhover)}.tvc .gobtn[aria-disabled=true]{background:var(--sec);color:var(--mut);border:1.5px solid var(--fedge);cursor:not-allowed}
  .tvc .small{font-size:.78rem;color:var(--mut);margin:.55rem 0 0}
  .tvc .promod{margin-top:.6rem}.tvc .promod summary{cursor:pointer;color:var(--link);font-weight:600;font-size:.88rem;min-height:30px;display:inline-flex;align-items:center;list-style:none;text-decoration:underline}.tvc .promod summary::-webkit-details-marker{display:none}
  .tvc .promo{display:flex;gap:.35rem;margin-top:.7rem}
  .tvc .promo input{flex:1;min-width:0;font:inherit;font-size:.86rem;padding:.4rem .55rem;min-height:32px;border:1px solid var(--fedge);border-radius:.45rem;background:var(--card)}
  .tvc .promo button{font:600 .84rem Inter,system-ui,sans-serif;border:1.5px solid var(--btn);color:var(--btn);background:none;border-radius:999px;padding:0 .9rem;min-height:32px;cursor:pointer}
  .tvc .emptyc{text-align:center;padding:1.6rem 1rem}.tvc .emptyc .big{width:44px;height:44px;color:var(--copper);stroke-width:1.6}.tvc .emptyc h2{margin:.4rem 0}.tvc .emptyc .gobtn{max-width:320px;margin:.9rem auto 0}
  .tvc .bar{display:none}
  @media (max-width:767px){
    .tvc .carthd{margin:0 .6rem .5rem}.tvc .carthd h1{font-size:1.25rem}.tvc .swline{margin:-.3rem .6rem .5rem}.tvc .note{margin:0 3px .6rem}
    .tvc .grid{display:block}
    .tvc .card,.tvc .sum{margin:0 3px;border-radius:.5rem;padding:.3rem .7rem}
    .tvc .it{grid-template-columns:64px minmax(0,1fr);gap:.65rem;padding:.7rem 0;row-gap:0;align-items:start}.tvc .pic{width:64px;height:64px}.tvc .pic img{width:62px;height:62px}.tvc .pic.ic svg.i{width:28px;height:28px}
    .tvc .it .pic{grid-row:1/span 6}.tvc .it .price{display:none}.tvc .it .pm{display:block;font-weight:700;margin:.05rem 0}
    .tvc .it>div:nth-child(2){display:contents}
    .tvc .it .nm,.tvc .it .kind,.tvc .it .pm,.tvc .it .ok,.tvc .it .when,.tvc .it .warn{grid-column:2}
    .tvc .nm{font-size:.95rem}.tvc .kind{margin:0;font-size:.8rem}.tvc .ok,.tvc .when{font-size:.8rem}
    .tvc .it .acts{grid-column:1/-1;margin-top:.5rem;flex-wrap:wrap;gap:.45rem;align-items:center}.tvc .acts .sep{display:none}
    .tvc .acts button.lk{min-height:40px;padding:0 .7rem;border:1px solid var(--fedge);border-radius:999px;font-size:.82rem;white-space:nowrap;color:var(--ink)}
    .tvc .acts .qty{height:40px;margin:0}.tvc .qty button{width:40px;height:38px}.tvc .ib{width:40px;height:40px}
    .tvc .saved .it{grid-template-columns:56px minmax(0,1fr)}.tvc .saved .pic{width:56px;height:56px}
    .tvc .gone{margin:.3rem 0;padding:.2rem .7rem;font-size:.84rem}.tvc .gone button{min-height:40px}
    .tvc .sumcol{position:static;margin-top:.6rem}.tvc .sum{padding:.6rem .7rem}.tvc .sum .gobtn{display:none}
    .tvc .promo input{height:48px;font-size:16px}.tvc .promo button{min-height:48px}.tvc .promod summary{min-height:44px}
    .tvc .emptyc{margin:0 3px}
    .tvc .bar:not([hidden]){display:flex;position:fixed;left:0;right:0;bottom:0;background:var(--card);border-top:1px solid var(--edge);padding:.5rem .6rem calc(.5rem + env(safe-area-inset-bottom));box-shadow:0 -4px 14px rgba(42,29,20,.12);z-index:5}
    .tvc.has-bar{padding-bottom:calc(5.5rem + env(safe-area-inset-bottom))}
    .tvc .bar .gobtn{height:50px;font-size:1.02rem}
    body.tvc-typing .tvc .bar{display:none}
  }
  /* the stepped checkout (#2372 R3a-2b; round 33 #billing #declined #shipping #shipaddr #review, guest #guest #guest-err #gbilling #greview #gdone) */
  .tvc{--sage:#8FBCA8}
  .tvc.co>.carthd,.tvc.co>.swline,.tvc.co>#tvc-lock,.tvc.co>#tvc-empty,.tvc.co>#tvc-full{display:none!important}.tvc:not(.co)>#tvc-co{display:none}
  .tvc .cohd{display:flex;align-items:center;justify-content:space-between;margin:0 0 .6rem}.tvc .cohd h1{margin:0}.tvc .cohd h1:focus{outline:none}
  .tvc .x{width:36px;height:36px;border-radius:50%;display:grid;place-items:center;color:var(--ink);border:1px solid var(--edge);background:var(--card)}.tvc .x:hover{border-color:var(--btn);color:var(--btn)}
  .tvc .stepper{display:flex;list-style:none;margin:0 0 .8rem;padding:0;background:var(--card);border:1px solid var(--fedge);border-radius:4px;overflow:hidden}
  .tvc .stepper li{flex:1;min-width:0;border-left:1px solid var(--fedge)}.tvc .stepper li:first-child{border-left:0}
  .tvc .stepper a,.tvc .stepper .a{display:flex;align-items:center;justify-content:center;gap:.4rem;height:42px;color:var(--mut);text-decoration:none;font-weight:600;font-size:.86rem;border-bottom:3px solid transparent;white-space:nowrap}
  .tvc .stepper .n{width:20px;height:20px;border-radius:50%;display:inline-grid;place-items:center;font-size:.7rem;border:1.5px solid var(--fedge);flex:0 0 20px}
  .tvc .stepper li.on .a{color:var(--ink);background:var(--sec);border-bottom-color:var(--btn)}.tvc .stepper li.on .n{background:var(--btn);border-color:var(--btn);color:var(--btntext)}
  .tvc .stepper li.ok a,.tvc .stepper li.ok .a{color:var(--ink);border-bottom-color:var(--sagedk)}.tvc .stepper li.ok .n{background:var(--sage);border-color:var(--sagedk);color:var(--ink)}
  .tvc .stepper li.na .a{color:var(--mut);font-weight:500;border-bottom-color:var(--line)}.tvc .stepper li.na .n{border-style:dashed;background:none;color:var(--mut)}
  .tvc .done{display:flex;align-items:center;justify-content:space-between;gap:.6rem;background:var(--card);border:1px solid var(--edge);border-radius:.6rem;padding:.35rem .8rem;margin:0 0 .45rem;font-size:.86rem}
  .tvc .done span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.tvc .done b{margin-right:.4rem}
  .tvc .lockline{display:inline-flex;align-items:center;gap:.25rem;font-size:.86rem;color:var(--mut)}.tvc .lockline svg.i{width:14px;height:14px}
  .tvc .pick{border:0;margin:.5rem 0 0;padding:0;min-width:0}.tvc .pick legend{display:flex;flex-wrap:wrap;gap:.1rem .45rem;align-items:baseline;font-size:.8rem;font-weight:600;margin:.5rem 0 .3rem;padding:0}.tvc .pick legend span{font-weight:400;color:var(--mut);font-size:.78rem}
  .tvc .opt{display:flex;align-items:center;gap:.6rem;min-height:52px;padding:.4rem .7rem;border:1px solid var(--fedge);border-top-width:0;cursor:pointer;background:var(--card)}
  .tvc .opt:first-child{border-top-width:1px;border-radius:4px 4px 0 0}.tvc .opt:last-child{border-radius:0 0 4px 4px}.tvc .opt:only-child{border-radius:4px}
  .tvc .opt.on{background:var(--sec);box-shadow:inset 3px 0 0 var(--btn)}.tvc .opt input{width:20px;height:20px;accent-color:var(--btn);flex:none;margin:0}.tvc .opt svg{color:var(--mut)}
  .tvc .opt>span{display:flex;flex-direction:column;line-height:1.25;min-width:0}.tvc .opt small{color:var(--mut);font-size:.76rem}.tvc .opt.dis{cursor:default;color:var(--mut)}.tvc .opt.dis .tl{margin-left:auto}
  .tvc .addrline{display:flex;justify-content:space-between;align-items:center;gap:.6rem;margin:.7rem 0 0;font-size:.86rem;min-width:0}.tvc .addrline b{margin-right:.35rem}
  .tvc .f label{display:block;font-size:.8rem;font-weight:600;margin:.6rem 0 .2rem}
  .tvc .f input,.tvc .f select{width:100%;box-sizing:border-box;font:inherit;padding:.5rem .6rem;border:1px solid var(--fedge);border-radius:.45rem;background:var(--card);color:var(--ink)}
  .tvc .f input[aria-invalid=true],.tvc .f select[aria-invalid=true]{border-color:#a62b2b}
  .tvc .f .two{display:grid;grid-template-columns:1fr 1fr;gap:.6rem}.tvc .f .addr{display:grid;grid-template-columns:2fr 1fr 1fr;gap:.6rem}
  .tvc .chk{display:flex!important;align-items:center;gap:.5rem;font-weight:400!important;min-height:44px;font-size:.86rem!important;margin:.2rem 0!important}.tvc .chk input{width:20px;height:20px;accent-color:var(--btn)}
  .tvc .apt{display:inline-flex;align-items:center;min-height:30px;font-size:.84rem;color:var(--link);font-weight:600;margin-top:.15rem;background:none;border:0;padding:0;cursor:pointer}
  .tvc .hint{font-size:.8rem;color:var(--mut);margin:.3rem 0 .7rem}.tvc .err{font-size:.82rem;color:#a62b2b;margin:.35rem 0 .6rem;font-weight:600}
  .tvc .or{display:flex;align-items:center;gap:.6rem;color:var(--mut);font-size:.8rem;margin:.4rem 0 .1rem}.tvc .or:before,.tvc .or:after{content:"";flex:1;border-top:1px solid var(--line)}
  .tvc .gobtn.alt{background:var(--card);color:var(--btn);border:1.5px solid var(--btn);margin-top:.6rem}.tvc .gobtn.alt:hover{background:var(--sec)}
  .tvc .notice{display:flex;gap:.5rem;align-items:flex-start;font-size:.86rem;border-radius:.5rem;padding:.55rem .7rem;margin:.5rem 0}.tvc .notice svg{margin-top:.1rem}
  .tvc .notice.bad{background:#F7E3E0;border:1px solid #D9A49C;color:#6b1f17}.tvc .notice.test{background:#F6E6D3;border:1px solid #E2C29C;color:#5a2e08}
  .tvc .mini{display:flex;gap:.6rem;align-items:center;font-size:.84rem;padding:.35rem 0}.tvc .mini .mn{min-width:0;flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.tvc .mini .mn.wrap{white-space:normal}
  .tvc .mini>span:last-child,.tvc .mini>a:last-child{margin-left:auto;font-weight:600;white-space:nowrap}.tvc .mini.out{opacity:.65}.tvc .mini small.sub{display:block;font-size:.74rem;color:var(--mut);font-weight:400}
  .tvc .mini .pic{width:40px;height:40px;flex:none}.tvc .mini .pic img{width:36px;height:36px}.tvc .mini .pic.ic svg.i{width:20px;height:20px}
  .tvc .sumhd{display:flex;justify-content:space-between;align-items:baseline;padding-bottom:.4rem;border-bottom:1px solid var(--line);margin-bottom:.3rem}.tvc .sumhd a{font-size:.85rem}
  .tvc .rows .due{font-weight:700;border-top:1px solid var(--line);margin-top:.3rem;padding-top:.35rem!important}.tvc .rows .sm{font-size:.78rem;color:var(--mut)}
  .tvc #tvc-s-review .rows{border-top:1px solid var(--line);margin-top:.4rem;padding-top:.4rem}
  .tvc .charges{font-size:.84rem;margin:.4rem 0 .6rem;padding-top:.4rem;border-top:1px solid var(--line)}.tvc .charges b{display:block;font-size:.8rem;color:var(--mut);margin-bottom:.15rem}
  .tvc .phoneonly,.tvc .phsum{display:none!important}
  .tvc .fin{padding:1rem 1.2rem}.tvc .fin h1:focus{outline:none}.tvc .finhd{display:flex;gap:.8rem;align-items:flex-start;margin-bottom:.6rem}.tvc .finhd h1{font-size:1.25rem;margin:0}
  .tvc .tick{width:40px;height:40px;border-radius:50%;background:var(--sage);display:grid;place-items:center;flex:0 0 40px}.tvc .tick svg{stroke-width:3}
  .tvc .prog{list-style:none;margin:.5rem 0 .6rem;padding:0}.tvc .prog li{display:flex;align-items:center;gap:.55rem;padding:.3rem 0;font-size:.92rem}.tvc .prog li.cur{font-weight:600;padding:.45rem .55rem;margin:0 -.55rem .25rem;background:var(--sec);border-radius:.5rem}.tvc .prog li:not(.cur){font-size:.86rem;color:var(--mut)}
  .tvc .prog .ps{flex:0 0 22px;width:22px;height:22px;border-radius:50%;display:grid;place-items:center}.tvc .prog .ok{background:var(--sage);color:#173f2a}.tvc .prog .ok svg{width:13px;height:13px;stroke-width:3}
  .tvc .spin{display:inline-block;width:16px;height:16px;border:2px solid rgba(228,220,197,.4);border-top-color:var(--btntext);border-radius:50%;animation:tvcsp .8s linear infinite}.tvc .spin.dk{border-color:color-mix(in srgb,var(--btn) 25%,transparent);border-top-color:var(--btn)}@keyframes tvcsp{to{transform:rotate(360deg)}}
  .tvc .gobtn.busy,.tvc .gobtn.busy[aria-disabled=true]{background:var(--btnhover);color:var(--btntext);border:0;cursor:progress;opacity:.9}.tvc .notice.wait{background:#F6E6D3;border:1px solid #E2C29C;color:#5a2e08}.tvc .notice.ok2{background:color-mix(in srgb,var(--sage) 22%,var(--card));border:1px solid var(--sage);color:var(--ink)}
  .tvc .tick.now{background:var(--sec)}.tvc .tick.bad{background:#F6E6D3;color:#7a3d0c}.tvc .grp{font-size:.8rem;color:var(--mut);margin:.6rem 0 .1rem}.tvc .fin .rows{margin:.5rem 0}
  .tvc .fin .gobtn{margin-top:.9rem}.tvc .cont{display:flex;justify-content:center;width:100%;margin-top:.5rem;font-size:.88rem}
  .tvc.co-done .cohd,.tvc.co-done .stepper,.tvc.co-done #tvc-cosum{display:none}.tvc.co-done #tvc-cogrid{grid-template-columns:minmax(0,640px)}
  .tvc .bstep{display:none}
  @media (max-width:767px){
    .tvc .cohd{margin:0 .6rem .5rem}.tvc .cohd h1{font-size:1.25rem}.tvc .x{width:44px;height:44px}
    .tvc .stepper{margin:0 .5rem .5rem}.tvc .stepper a,.tvc .stepper .a{flex-direction:column;gap:2px;height:50px;font-size:.8rem}.tvc .stepper .n{width:18px;height:18px;flex-basis:auto;font-size:.7rem}
    .tvc .done{margin:0 3px .35rem;padding:.25rem .7rem;font-size:.8rem;min-height:40px}.tvc .done span{white-space:normal}
    .tvc .notice{margin:.4rem 3px}.tvc #tvc-co .card .notice{margin:.4rem 0}
    .tvc .phsum:not([hidden]){display:block!important;margin:0 3px .5rem;background:var(--card);border:1px solid var(--edge);border-radius:.5rem;padding:.6rem .7rem}
    .tvc .phsum summary{display:flex;align-items:center;gap:.5rem;font-weight:600;color:var(--link);cursor:pointer;list-style:none;min-height:44px}.tvc .phsum summary::-webkit-details-marker{display:none}
    .tvc .phsum summary b{margin-left:auto;color:var(--ink)}.tvc .phsum .car{transform:rotate(90deg)}.tvc .phsum[open] .car{transform:rotate(-90deg)}
    .tvc #tvc-cosum{display:none}.tvc .phoneonly{display:flex!important}.tvc .charges.phoneonly{display:block!important}
    .tvc .f .two{grid-template-columns:1fr 1fr}.tvc .f .addr{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.tvc .f .addr .city{grid-column:1/-1}
    .tvc .f input,.tvc .f select{height:48px;font-size:16px;padding:0 .7rem}.tvc .hint{margin:.25rem 0 .55rem;font-size:.76rem}
    .tvc .addrline{font-size:.8rem}.tvc .fin{margin:0 3px;padding:.8rem}.tvc .finhd h1{font-size:1.1rem}
    .tvc .bstep:not([hidden]){display:block;flex:none;text-align:center;font-size:.84rem;color:var(--mut);margin:0 0 .35rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.tvc .bar{flex-direction:column}
  }
</style>
<div class="tvc" id="tvc" aria-busy="true">
  <div class="carthd"><h1>Cart <span class="cnt" id="tvc-cnt" hidden></span><span class="who" id="tvc-who"></span></h1>
    <a class="hb" href="#tvc-saved" id="tvc-savedb" hidden><svg class="i"><use href="#tvc-bookmark"/></svg><b id="tvc-savedn"></b></a>
    <a class="hb" href="/shop/" title="Continue shopping in the Shop" aria-label="Continue shopping in the Shop"><svg class="i"><use href="#tvc-store"/></svg></a></div>
  <p class="swline" id="tvc-sw" hidden></p>
  <div class="note" role="status" id="tvc-lock" hidden><svg class="i"><use href="#tvc-alert"/></svg><span></span></div>
  <div class="grid" id="tvc-empty" hidden><div><section class="card emptyc tv-bleed">
    <svg class="i big"><use href="#tvc-cart"/></svg>
    <h2>Your cart is empty</h2>
    <p class="small" id="tvc-emptyp"></p>
    <a class="gobtn" href="/shop/">Go to the Shop</a>
    <a class="tl" href="/qr/">Create a GO Code</a>
  </section></div></div>
  <div class="grid" id="tvc-full" hidden>
    <div>
      <section class="card tv-bleed" aria-label="Your cart" id="tvc-lines"><p class="small">Loading your cart…</p></section>
      <section class="card saved tv-bleed" id="tvc-saved" aria-labelledby="tvc-saved-h" hidden><div class="hd"><h2 id="tvc-saved-h"></h2><span></span></div><div id="tvc-savedl"></div></section>
    </div>
    <aside class="sumcol"><div class="sum tv-bleed">
      <div class="rows" id="tvc-rows"></div>
      <a class="gobtn" id="tvc-go" href="#">Check out</a>
      <p class="small" id="tvc-gonote" hidden></p>
      <details class="promod" id="tvc-promod" hidden><summary>Have a promo code?</summary>
        <div class="promo"><input id="tvc-code" aria-label="Promo code" autocomplete="off" autocapitalize="characters" spellcheck="false" value="<?= htmlspecialchars(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($_GET['promo'] ?? '')), ENT_QUOTES) ?>"><button type="button" id="tvc-codeb">Apply</button></div>
        <p class="small" id="tvc-codem" role="status"></p></details>
    </div></aside>
  </div>
  <div id="tvc-co">
    <div class="cohd"><h1 id="tvc-coh" tabindex="-1">Checkout</h1><a class="x" href="#" data-close title="Close checkout (Esc): back to your cart" aria-label="Close checkout, back to your cart"><svg class="i"><use href="#tvc-x"/></svg></a></div>
    <ol class="stepper" id="tvc-steps" aria-label="Checkout steps"></ol>
    <div class="grid" id="tvc-cogrid">
      <div>
        <details class="phsum" id="tvc-phsum"><summary><span>Show order summary</span><b id="tvc-phtot"></b><svg class="i car"><use href="#tvc-chev"/></svg></summary><div id="tvc-phl"></div><a class="tl" href="#" data-close>Edit cart</a></details>
        <div id="tvc-dones"></div>
        <section class="card tv-bleed" id="tvc-s-customer" hidden>
          <div class="hd"><h2>Customer</h2><span></span></div>
          <a class="gobtn alt" id="tvc-signin" href="/login.php"><svg class="i"><use href="#tvc-user"/></svg>Sign in</a>
          <p class="hint">Your saved cards and addresses fill in for you.</p>
          <div class="or"><span>or check out as a guest</span></div>
          <div class="f">
            <label for="tvc-g-email">Email</label><input id="tvc-g-email" type="email" inputmode="email" autocomplete="email" autocapitalize="off" spellcheck="false" maxlength="190" aria-describedby="tvc-g-err">
            <p class="err" id="tvc-g-err" role="alert" hidden></p>
            <p class="hint">For your receipt and the link to your GO Codes. No account needed.</p>
          </div>
        </section>
        <section class="card tv-bleed" id="tvc-s-billing" hidden>
          <div class="hd"><h2>Billing</h2><span class="lockline"><svg class="i"><use href="#tvc-padlock"/></svg>Secure</span></div>
          <div class="notice bad" role="alert" id="tvc-decl" hidden><svg class="i"><use href="#tvc-alert"/></svg><span></span></div>
          <fieldset class="pick" id="tvc-wallet" hidden><legend><b>Your wallet</b><span>pays for this order</span></legend><div id="tvc-cards"></div></fieldset>
          <div class="f" id="tvc-card" hidden>
            <div class="notice test" id="tvc-test" hidden><svg class="i"><use href="#tvc-alert"/></svg><span><b>Test mode</b> (QuickBooks sandbox): no real money moves. Use card 4111 1111 1111 1111, any future date, any 3-digit code.</span></div>
            <label for="tvc-c-name">Name on card</label><input id="tvc-c-name" autocomplete="cc-name" maxlength="80" spellcheck="false">
            <label for="tvc-c-num">Card number</label><input id="tvc-c-num" autocomplete="cc-number" inputmode="numeric" maxlength="23" placeholder="1234 1234 1234 1234">
            <div class="two"><div><label for="tvc-c-exp">Expiration</label><input id="tvc-c-exp" autocomplete="cc-exp" inputmode="numeric" maxlength="7" placeholder="MM / YY"></div><div><label for="tvc-c-cvc">Security code</label><input id="tvc-c-cvc" autocomplete="cc-csc" inputmode="numeric" maxlength="4" placeholder="3 or 4 digits"></div></div>
            <p class="hint">Your card goes straight to Intuit (QuickBooks Payments) when you place your order: we never see or keep your card number.</p>
          </div>
          <div class="addrline" id="tvc-billto" hidden><span><b>Billed to</b><span id="tvc-billto-t"></span></span><a class="tl" href="#" id="tvc-billed">Edit</a></div>
          <div class="f" id="tvc-addr" hidden>
            <label for="tvc-b-street">Billing street address</label><input id="tvc-b-street" autocomplete="billing address-line1" maxlength="120">
            <button type="button" class="apt" data-apt="b">+ Add apartment, suite, etc.</button><div hidden><label for="tvc-b-apt">Apartment, suite, etc.</label><input id="tvc-b-apt" autocomplete="billing address-line2" maxlength="38"></div>
            <div class="addr"><div class="city"><label for="tvc-b-city">City</label><input id="tvc-b-city" autocomplete="billing address-level2" maxlength="80"></div><div><label for="tvc-b-state">State</label><select id="tvc-b-state" autocomplete="billing address-level1"></select></div><div><label for="tvc-b-zip">ZIP code</label><input id="tvc-b-zip" autocomplete="billing postal-code" inputmode="numeric" maxlength="10"></div></div>
          </div>
          <p class="err" id="tvc-b-err" role="alert" hidden></p>
          <p class="hint" id="tvc-bhint"></p>
        </section>
        <section class="card tv-bleed" id="tvc-s-shipping" hidden>
          <div class="hd"><h2>Shipping</h2><span></span></div>
          <div class="f">
            <label class="chk"><input type="checkbox" id="tvc-s-same" checked> Same as billing address</label>
            <p class="hint" id="tvc-s-line"></p>
            <div id="tvc-s-addr" hidden>
              <label for="tvc-s-name">Full name</label><input id="tvc-s-name" autocomplete="shipping name" maxlength="120" spellcheck="false">
              <label for="tvc-s-street">Street address</label><input id="tvc-s-street" autocomplete="shipping address-line1" maxlength="120">
              <button type="button" class="apt" data-apt="s">+ Add apartment, suite, etc.</button><div hidden><label for="tvc-s-apt">Apartment, suite, etc.</label><input id="tvc-s-apt" autocomplete="shipping address-line2" maxlength="38"></div>
              <div class="addr"><div class="city"><label for="tvc-s-city">City</label><input id="tvc-s-city" autocomplete="shipping address-level2" maxlength="80"></div><div><label for="tvc-s-state">State</label><select id="tvc-s-state" autocomplete="shipping address-level1"></select></div><div><label for="tvc-s-zip">ZIP code</label><input id="tvc-s-zip" autocomplete="shipping postal-code" inputmode="numeric" maxlength="10"></div></div>
            </div>
            <label for="tvc-s-phone">Phone for the delivery (optional)</label><input id="tvc-s-phone" type="tel" inputmode="tel" autocomplete="shipping tel" maxlength="30">
            <p class="err" id="tvc-s-err" role="alert" hidden></p>
          </div>
        </section>
        <section class="card tv-bleed" id="tvc-s-review" hidden></section>
        <section class="card fin tv-bleed" id="tvc-s-done" hidden></section>
      </div>
      <aside class="sumcol" id="tvc-cosum"><div class="sum tv-bleed" id="tvc-cosumb"></div></aside>
    </div>
  </div>
  <div class="bar" id="tvc-dock" hidden><p class="bstep" id="tvc-bstep" hidden></p><a class="gobtn" id="tvc-gob" href="#">Check out</a><a class="gobtn" id="tvc-cob" href="#" hidden></a></div>
</div>
<script src="/js/tv-time.js?v=<?= (int) @filemtime(__DIR__ . '/../../website/js/tv-time.js') ?>"></script>
<script<?= tv_nonce() ?>>
(function () {
  'use strict';
  var C = <?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP) ?>, H = C.holder, biz = H.type === 'listing', root = document.getElementById('tvc');
  var $ = function (id) { return document.getElementById('tvc-' + id); }, esc = Go.esc, money = Go.money, undoKey = '';
  try { undoKey = sessionStorage.getItem('tvc-undo') || ''; } catch (e) {}
  var PER = { 'a month': 'month', 'a year': 'year' };
  var ICON = { plan: 'star', pack: 'disk', domain: 'globe', oneoff: 'star' };
  function svg(n) { return '<svg class="i"><use href="#tvc-' + n + '"/></svg>'; }
  function per(l) { return PER[l.per] ? '/' + PER[l.per] : l.per === 'once' ? 'once' : ''; }
  function link(l) {   // where the line's item is set up or used
    if (l.kind === 'code') return '/qr/?fix=' + l.key.split(':')[1];
    if (l.kind === 'plan' || l.kind === 'pack') return '/plans.php?' + (biz ? 'listing=' + H.id : 'me=1');
    if (l.kind === 'domain') return biz ? '/business/' + H.id + '/domains' : '/user/domains/';
    return '/shop/';
  }
  function kindOf(l) {
    if (l.kind === 'code') return 'GO Code' + (C.types[l.item] ? ' · ' + C.types[l.item].toLowerCase() : '');   // people's words (Qr::TYPES), never the code's
    if (l.kind === 'plan') return 'Plan · billed ' + (l.per === 'a year' ? 'yearly' : 'monthly');
    if (l.kind === 'pack') return 'Add-on · ' + l.qty + ' × ' + money(l.unit_cents) + per(l);
    if (l.kind === 'domain') return 'Domain · 1 year';
    return 'Paid once';
  }
  function when(l) {
    if (l.kind === 'code') return '<div class="ok">Ready right after you pay</div>';
    if (l.kind === 'plan') return '<div class="when">Renews each ' + (l.per === 'a year' ? 'year' : 'month') + ' at ' + money(l.cents) + per(l) + '. Cancel anytime; it stops at the end of the paid period.</div>';
    if (l.kind === 'pack') return '<div class="when">Renews with your plan.</div>';
    if (l.kind === 'domain') return '<div class="when">Renews each year until you stop it.' + (C.held ? ' With a domain, your order is held while it registers, then charged.' : '') + ' Non-refundable once registered.</div>';
    return '';
  }
  function share(l) { return l.kind === 'code' ? '/qr/' : (l.kind === 'plan' || l.kind === 'pack') ? '/shop/' : ''; }
  function line(l, saved) {
    var pic = l.kind === 'code' ? '<div class="pic"><img src="/api/qr.php?issued=' + l.key.split(':')[1] + '&amp;format=png&amp;px=200" alt="" loading="lazy"></div>' : '<div class="pic ic">' + svg(ICON[l.kind] || 'star') + '</div>';
    var p = l.out ? '<s>' + money(l.cents) + '</s><small>not in your total</small>' : money(l.cents) + '<small>' + per(l) + '</small>', can = l.can || {};
    var warn = '';
    if (l.issue) warn = '<div class="warn">' + svg('alert') + '<span>' + esc(l.issue) + (l.find ? ' <a class="tl" href="/shop/domains.php' + (biz ? '?for=listing:' + H.id : '') + '">Find another</a>' : '') + '</span></div>';
    var acts = '';
    if (saved) {
      if (can.remove) acts += '<button type="button" class="ib" data-act="line_remove" title="Delete" aria-label="Delete ' + esc(l.name) + '">' + svg('trash') + '</button>';
      if (can.save) acts += '<button type="button" class="lk" data-act="line_unsave">Move to cart</button>';
    } else {
      if (can.qty) acts += '<span class="qty"><button type="button" data-qty="' + (l.qty - 1) + '" title="Fewer" aria-label="Fewer ' + esc(l.name) + '"' + (l.qty <= 1 ? ' disabled title="One is the least. To take it out, press Delete."' : '') + '>' + svg('minus') + '</button><span aria-label="Quantity">' + l.qty + '</span><button type="button" data-qty="' + (l.qty + 1) + '" title="More" aria-label="More ' + esc(l.name) + '"' + (l.qty >= 20 ? ' disabled title="20 is the most in one line."' : '') + '>' + svg('plus') + '</button></span>';
      if (l.kind === 'code' && can.remove) acts += '<a class="ib" href="' + link(l) + '" title="Edit" aria-label="Edit ' + esc(l.name) + '">' + svg('pen') + '</a>';
      if (can.remove) acts += '<button type="button" class="ib" data-act="line_remove" title="Delete" aria-label="Delete ' + esc(l.name) + '">' + svg('trash') + '</button>';
      if (can.save) acts += '<button type="button" class="lk" data-act="line_save">Save for later</button>';
      if (share(l)) acts += '<span class="sep">|</span><button type="button" class="lk" data-share="' + share(l) + '" title="Share this product: its page and options only">Share</button>';
    }
    return '<article class="it" data-key="' + esc(l.key) + '" data-name="' + esc(l.name) + '">' + pic + '<div><a class="nm" href="' + link(l) + '">' + esc(l.name) + '</a>'
      + '<div class="kind">' + esc(saved ? kindOf(l).split(' · ')[0] + ' · ' + money(l.cents) : kindOf(l)) + '</div>'
      + (saved ? '' : '<div class="pm">' + (l.out ? '<s>' + money(l.cents) + '</s>' : money(l.cents) + (per(l) && per(l) !== 'once' ? per(l) : '')) + '</div>' + warn + (l.out ? '' : when(l)))
      + (acts ? '<div class="acts">' + acts + '</div>' : '') + '</div><div class="price">' + p + '</div></article>';
  }
  var last = null;
  function paint(L, d) {
    last = L; root.setAttribute('aria-busy', 'false');
    var n = L.count, any = L.lines.length > 0, locked = L.locked || '';
    $('cnt').hidden = !any; $('cnt').textContent = n; $('cnt').setAttribute('aria-label', n + (n === 1 ? ' item' : ' items'));
    $('who').textContent = biz ? (C.bizName ? '· ' + C.bizName : '') : (C.name ? '· ' + C.name : '');
    $('savedb').hidden = !L.saved.length; $('savedn').textContent = L.saved.length;
    $('savedb').title = 'Saved for later (' + L.saved.length + ')'; $('savedb').setAttribute('aria-label', 'Saved for later, ' + L.saved.length + (L.saved.length === 1 ? ' item' : ' items'));
    $('lock').hidden = !locked; if (locked) $('lock').querySelector('span').textContent = locked;
    $('empty').hidden = any || L.saved.length > 0; $('full').hidden = !$('empty').hidden;
    $('emptyp').textContent = C.member ? 'GO Codes, plans, storage and domains for your account all go here.' : 'GO Codes go here. Plans, storage and domains need a free account.';
    var u = L.undo && L.undo.key === undoKey ? L.undo : null;
    $('lines').innerHTML = (u ? '<div class="gone" role="status">' + svg('trash') + '<span><b>' + esc(u.name) + '</b> removed.</span><button type="button" data-undo="' + esc(u.key) + '">Undo</button></div>' : '')
      + (any ? L.lines.map(function (l) { return line(l, false); }).join('') : '<p class="small">Nothing in your cart now. What you saved for later is below.</p>');
    $('saved').hidden = !L.saved.length; $('saved-h').textContent = 'Saved for later (' + L.saved.length + ')';
    $('savedl').innerHTML = L.saved.map(function (l) { return line(l, true); }).join('');
    var rows = '<div><span>Subtotal (' + n + (n === 1 ? ' item' : ' items') + ')</span><span>' + money(L.subtotal_cents) + '</span></div>';
    if (L.codes_off_cents && d && d.promo) rows += '<div class="off"><span>Code ' + esc(d.promo.code) + ': ' + esc(d.promo.offer) + '</span><span>−' + money(L.codes_off_cents) + '</span></div>';
    if (L.tax_note) rows += '<div><span>Sales tax</span><span>' + esc(L.tax_note) + '</span></div>';
    $('rows').innerHTML = rows;
    var codes = L.lines.some(function (l) { return l.kind === 'code'; }), href = '#' + (C.member ? 'billing' : 'customer');   // the stepped checkout (R3a-2b)
    var why = locked ? 'Wait: your order is being placed.' : !n ? 'Nothing in your cart to check out.' : biz ? 'Checking out a business\u2019s cart comes with the change of customer. Nothing here is lost.' : '';
    [$('go'), $('gob')].forEach(function (b) {
      b.href = why ? '#' : href; b.title = why;
      if (why) b.setAttribute('aria-disabled', 'true'); else b.removeAttribute('aria-disabled');
    });
    $('dock').hidden = !any; root.classList.toggle('has-bar', any);   // room under the list: the bar never covers the last rows
    $('gonote').hidden = C.member; if (!C.member) $('gonote').innerHTML = 'Plans, storage and domains need a free account. <a class="tl" href="/login.php?next=' + encodeURIComponent('/qr/cart.php') + '">Sign in</a>';
    $('promod').hidden = biz || !codes;
    $('codem').innerHTML = d && d.promo ? 'Applied. <a class="tl" href="#" id="tvc-unpromo">Remove the code</a>' : $('codem').innerHTML;
    if (d && !biz) sw(d);
    if (d && d.pay) CO.pay = d.pay;
    refresh();   // a checkout step showing follows the cart
  }
  function sw(d) {   // another account's cart this person can see: the businesses whose plans or domains wait in carts
    var seen = {}, out = [];
    (d.plans || []).forEach(function (g) {
      var t = g.owner_type || g.type, id = g.owner_id || g.id;
      if (t !== 'listing' || seen[id]) return; seen[id] = 1;
      out.push('<a class="tl" href="/qr/cart.php?for=listing:' + id + C.look + '">Switch to ' + esc(g.name) + '\u2019s cart</a>');
    });
    $('sw').innerHTML = out.join(''); $('sw').hidden = !out.length;
  }
  if (biz) { $('sw').innerHTML = '<a class="tl" href="/qr/cart.php' + (C.look ? '?look=new' : '') + '">Switch to your own cart</a>'; $('sw').hidden = false; }
  function load() {
    if (!biz) return Go.status().then(function (d) { paint(d.lines, d); route(); });
    return Go.go({ action: 'lines', type: 'listing', id: H.id }).then(function (d) { paint(d.lines, null); });
  }
  function act(b, body) {
    body.type = H.type; if (biz) body.id = H.id;
    TvAsk.busy(b, true);
    return Go.go(body).then(function (d) {
      TvAsk.busy(b, false);
      if (d.removed) { undoKey = d.removed.key; try { sessionStorage.setItem('tvc-undo', undoKey); } catch (e) {} }
      paint(d.lines, biz ? null : d); return d;
    }).catch(function (x) { TvAsk.busy(b, false); TvAsk.say(x.message, { anchor: b, bad: true }); });
  }
  // ---- the stepped checkout (#2372 R3a-2b): Customer (a guest; a member is themself), Billing, Shipping (only when something is printed
  // or made; otherwise "Not needed" and skipped), Review. One step at a time, on the address bar (#customer #billing #shipping #review
  // #done), so Back and Close (×, Esc) bring the buyer back. The card fields are never a form and never sent to our site: the card goes
  // from this browser to Intuit (Go.tokenize) only when the order is placed. A guest's order is today's GO Codes order (QrIssue's
  // checkout and pay); a member's Place order is R3b's (CartHold::place, its lines from CartLines::lines), greyed until then.
  var CO = { step: '', email: '', pick: '', wallet: null, bill: null, editAddr: false, ship: { same: true }, passed: {}, order: null, okey: '', items: [], done: null, declined: '', pay: null,
    q: null, tax: null, hold: null, hkey: '', placing: false, net: '', taxNote: '', bye: false };   // R3b-1: a member's quote, tax (null until the invoice gives it), order and its press key
  var STEPS = ['customer', 'billing', 'shipping', 'review'], LBL = { customer: 'Customer', billing: 'Billing', shipping: 'Shipping', review: 'Review' };
  var LATER = 'Placing your order here opens with the next update. Nothing is held or charged.';
  var US = 'AL AK AZ AR CA CO CT DE DC FL GA HI ID IL IN IA KS KY LA ME MD MA MI MN MS MO MT NE NV NH NJ NM NY NC ND OH OK OR PA RI SC SD TN TX UT VT VA WA WV WI WY'.split(' ');
  ['b-state', 's-state'].forEach(function (k) { $(k).innerHTML = '<option value="">State</option>' + US.map(function (s) { return '<option>' + s + '</option>'; }).join(''); });
  function v(k) { var e = $(k); return e ? e.value.trim() : ''; }
  function lns() { return CO.order ? CO.items : (last ? last.lines : []); }
  function buy() { return lns().filter(function (l) { return !l.out; }); }
  function codesIn() { return buy().some(function (l) { return l.kind === 'code'; }); }
  function ships() { return buy().some(function (l) { return !!l.ships; }); }   // nothing printed or made is sold yet: no line says so today
  function needAddr() { return !C.member || codesIn(); }   // the address is for the sales tax on GO Codes (CartHold::place asks for it only then)
  function flow() { var f = C.member ? ['billing'] : ['customer', 'billing']; if (ships()) f.push('shipping'); f.push('review'); return f; }
  function brand(n) { return /^4/.test(n) ? 'Visa' : /^(5[1-5]|2[2-7])/.test(n) ? 'Mastercard' : /^3[47]/.test(n) ? 'Amex' : /^6/.test(n) ? 'Discover' : 'Card'; }
  function cardOf() { var n = v('c-num').replace(/\D/g, ''), e = v('c-exp').replace(/\D/g, ''); return { name: v('c-name'), number: n, month: e.slice(0, 2), year: e.length === 4 ? '20' + e.slice(2) : '', cvc: v('c-cvc').replace(/\D/g, ''), zip: v('b-zip') || (CO.bill ? CO.bill.zip : '') }; }
  function cardWhy(c) {
    var mm = +c.month, yy = +c.year, now = new Date();
    if (!c.name) return ['c-name', 'Add the name on the card.'];
    if (c.number.length < 13 || !Go.luhn(c.number)) return ['c-num', 'That card number doesn\u2019t look right.'];
    if (!c.year || mm < 1 || mm > 12 || yy < now.getFullYear() || (yy === now.getFullYear() && mm < now.getMonth() + 1)) return ['c-exp', 'Check the expiration date (MM / YY).'];
    if (c.cvc.length < 3) return ['c-cvc', 'Add the 3 or 4 digit security code.'];
    return null;
  }
  function cardLbl() {
    if (C.member && CO.pick !== 'new' && CO.wallet) { var c = (CO.wallet.cards || []).filter(function (x) { return x.pick === CO.pick; })[0]; if (c) return c.label; }
    var n = v('c-num').replace(/\D/g, ''); return n ? brand(n) + ' \u00b7\u00b7' + n.slice(-4) : 'your card';
  }
  function addrOf(p) { return { street: v(p + '-street') + (v(p + '-apt') ? ', ' + v(p + '-apt') : ''), city: v(p + '-city'), state: v(p + '-state'), zip: v(p + '-zip') }; }
  function addrWhy(p, a) {
    if (!v(p + '-street')) return [p + '-street', 'Add the street address.'];
    if (!a.city) return [p + '-city', 'Add the city.'];
    if (!a.state) return [p + '-state', 'Choose the state.'];
    if (!/^\d{5}(-\d{4})?$/.test(a.zip)) return [p + '-zip', 'Add the 5-digit ZIP code.'];
    return null;
  }
  function addrTxt(a) { return a.street + ', ' + a.city + ' ' + a.state + ' ' + a.zip; }
  function fill(p, a) { $(p + '-street').value = a.street || ''; $(p + '-city').value = a.city || ''; $(p + '-state').value = a.state || ''; $(p + '-zip').value = a.zip || ''; }
  function clear() { root.querySelectorAll('#tvc-co [aria-invalid]').forEach(function (x) { x.removeAttribute('aria-invalid'); }); ['g-err', 'b-err', 's-err'].forEach(function (k) { $(k).hidden = true; }); }
  function bad(where, why) { clear(); var f = why[0] && $(why[0]); if (f) { f.setAttribute('aria-invalid', 'true'); f.focus(); } $(where).textContent = why[1]; $(where).hidden = false; return false; }
  function ok(s) {   // can the buyer leave this step? When not, it says why beside the field and puts the cursor there
    clear();
    if (s === 'customer') {
      var em = v('g-email');
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(em)) return bad('g-err', ['g-email', em ? 'Check your email: it doesn\u2019t look complete.' : 'Enter your email to continue.']);
      CO.email = em; return true;
    }
    if (s === 'billing') {
      if (C.member && !CO.pick) return bad('b-err', ['', 'Choose a card, or A new card.']);
      if (!C.member || CO.pick === 'new') { var w = cardWhy(cardOf()); if (w) return bad('b-err', w); }
      if (needAddr() && !(C.member && CO.bill && !CO.editAddr)) {
        var a = addrOf('b'), aw = addrWhy('b', a); if (aw) return bad('b-err', aw);
        CO.bill = { name: C.member ? (CO.bill && CO.bill.name) || C.name : v('c-name'), street: a.street, city: a.city, state: a.state, zip: a.zip }; CO.editAddr = false;
      }
      return true;
    }
    if (s === 'shipping') {
      if ($('s-same').checked) { CO.ship = { same: true, phone: v('s-phone') }; return true; }
      if (!v('s-name')) return bad('s-err', ['s-name', 'Add the name for the delivery.']);
      var sa = addrOf('s'), sw = addrWhy('s', sa); if (sw) return bad('s-err', sw);
      CO.ship = { same: false, name: v('s-name'), street: sa.street, city: sa.city, state: sa.state, zip: sa.zip, phone: v('s-phone') }; return true;
    }
    return true;
  }
  function step(s) { if (location.hash !== '#' + s) location.hash = s; else route(); }
  function close() {
    if (CO.order && !CO.done) { var id = CO.order.id; Go.go({ action: 'cancel', order_id: id }).catch(function () {}).then(load); }   // the guest's unpaid order back into the cart
    CO.order = null; CO.done = null; CO.passed = {}; if (CO.hold && !CO.hold.open) CO.hold = null; CO.net = '';
    if (location.hash) history.pushState(null, '', location.pathname + location.search);
    show('');
  }
  function route() {
    var h = location.hash.slice(1), f = flow();
    if (h === 'done' && (CO.done || CO.hold)) return show('done');
    if (f.indexOf(h) < 0 || biz) { if (CO.step) close(); return; }
    if (!last) return;   // the cart's first read paints, then comes back here
    if (!last.count && !CO.order) { history.replaceState(null, '', location.pathname + location.search); return show(''); }
    for (var i = 0; i < f.indexOf(h); i++) if (!CO.passed[f[i]]) { h = f[i]; history.replaceState(null, '', '#' + h); break; }   // a later step needs the earlier ones
    show(h);
  }
  function show(s) {
    CO.step = s; root.classList.toggle('co', !!s); root.classList.toggle('co-done', s === 'done');
    ['customer', 'billing', 'shipping', 'review', 'done'].forEach(function (k) { $('s-' + k).hidden = k !== s; });
    if (!s) { bar(); if (last) paint(last, Go.last && Go.last()); return; }
    var f = flow(); for (var i = f.indexOf(s); i >= 0 && i < f.length; i++) delete CO.passed[f[i]];   // this step and the ones after it are pressed again
    if (s === 'customer') { $('g-email').value = $('g-email').value || CO.email; $('signin').href = '/login.php?next=' + encodeURIComponent('/qr/cart.php' + (C.look ? '?look=new' : '') + '#billing'); }
    if (s === 'billing') billing();
    if (s === 'shipping') shipping();
    if (s === 'review' && C.member && C.held && !CO.q) quote();
    refresh();
    (s === 'done' ? $('fin') : $('coh')).focus({ preventScroll: true }); window.scrollTo(0, 0);
  }
  function refresh() { if (!CO.step) return; stepper(); dones(); summary(); if (CO.step === 'review') review(); if (CO.step === 'done') doneView(); }
  function stepper() {
    var f = flow(), cur = CO.step === 'done' ? 99 : f.indexOf(CO.step);
    $('steps').innerHTML = STEPS.map(function (k, i) {
      var at = f.indexOf(k), cls = '', lbl = LBL[k], href = '';
      if (k === 'customer' && C.member) cls = 'ok';   // a member is themself (round 10): nothing to fill in
      else if (at < 0) { cls = 'na'; lbl = 'Not needed'; }
      else if (at === cur) cls = 'on';
      else if (at < cur) { cls = 'ok'; if (CO.step !== 'done') href = '#' + k; }
      var in_ = '<span class="n">' + (i + 1) + '</span><span class="l">' + lbl + '</span>';
      return '<li class="' + cls + '"' + (at === cur ? ' aria-current="step"' : '') + '>' + (href ? '<a href="' + href + '" title="Back to ' + LBL[k] + '">' + in_ + '</a>' : '<span class="a">' + in_ + '</span>') + '</li>';
    }).join('');
  }
  function done(k, txt, edit) { return '<div class="done"><span class="wrapln"><b>' + k + '</b>' + txt + '</span>' + (edit ? '<a class="tl" href="#' + edit + '">Edit</a>' : '') + '</div>'; }
  function dones() {
    var s = CO.step, f = flow(), at = f.indexOf(s), h = '';
    if (s === 'done') { $('dones').innerHTML = ''; return; }
    if (C.member) h += done('Customer', esc((C.name || 'You') + (C.email ? ' \u00b7 ' + C.email : '')), '');
    else if (at > f.indexOf('customer')) h += done('Customer', 'Guest \u00b7 ' + esc(CO.email), 'customer');
    if (at > f.indexOf('billing')) h += done('Billing', esc(cardLbl() + (CO.bill && needAddr() ? ' \u00b7 ' + CO.bill.city + ' ' + CO.bill.state + ' ' + CO.bill.zip : '')), 'billing');
    if (s === 'review') h += ships() ? done('Shipping', esc(CO.ship.same ? 'To the billing address' : CO.ship.name + ' \u00b7 ' + addrTxt(CO.ship)), 'shipping') : done('Shipping', 'Not needed', '');
    $('dones').innerHTML = h;
  }
  function billing() {
    $('wallet').hidden = !C.member;
    if (C.member && !CO.wallet) {
      $('cards').innerHTML = '<p class="small">Loading your wallet\u2026</p>';
      Go.go({ action: 'wallet', type: H.type }).then(function (d) {
        CO.wallet = d.wallet || { cards: [], pick: 'new' }; if (!CO.bill && d.bill && d.bill.street) CO.bill = d.bill;
        if (!CO.pick) CO.pick = CO.wallet.pick || 'new'; if (CO.step === 'billing') billing();
      }).catch(function (x) { CO.wallet = { cards: [], pick: 'new' }; CO.pick = CO.pick || 'new'; billing(); TvAsk.say(x.message, { anchor: $('wallet'), bad: true }); });
    } else if (C.member) cards();
    $('decl').hidden = !CO.declined; if (CO.declined) $('decl').querySelector('span').innerHTML = CO.declined;
    var nc = !C.member || CO.pick === 'new', na = needAddr(), line = C.member && CO.bill && !CO.editAddr;
    $('card').hidden = !nc; $('test').hidden = !(nc && CO.pay && CO.pay.test);
    $('billto').hidden = !(na && line); $('addr').hidden = !(na && !line);
    if (na && line) $('billto-t').textContent = addrTxt(CO.bill);
    if (na && !line && CO.bill && !v('b-street')) fill('b', CO.bill);
    $('bhint').textContent = (na ? 'Sales tax on GO Codes comes from ' + (C.member ? 'the billing' : 'this') + ' address. ' : '') + 'Nothing is held or charged until you place your order.';
  }
  function mmyy(e) { var m = /^(\d{4})-(\d{2})$/.exec(e || ''); return m ? m[2] + '/' + m[1].slice(2) : e; }
  function opt(k, ic, b, s) { var on = CO.pick === k; return '<label class="opt' + (on ? ' on' : '') + '"><input type="radio" name="tvc-w" value="' + esc(k) + '"' + (on ? ' checked' : '') + '>' + svg(ic) + '<span><b>' + esc(b) + '</b><small>' + esc(s) + '</small></span></label>'; }
  function cards() {
    var w = CO.wallet, h = '';
    (w.cards || []).forEach(function (c) {
      if (c.expired) h += '<div class="opt dis"><input type="radio" name="tvc-w" disabled aria-label="' + esc(c.label) + ', expired">' + svg('cc') + '<span><b>' + esc(c.label) + '</b><small>Expired ' + esc(mmyy(c.exp)) + '</small></span>' + (w.update ? '<a class="tl" href="' + esc(w.update) + '">Update</a>' : '') + '</div>';
      else h += opt(c.pick, 'cc', c.label, (c.default ? 'Default \u00b7 ' : '') + 'expires ' + mmyy(c.exp) + (c.test ? ' \u00b7 a test card' : ''));
    });
    $('cards').innerHTML = h + opt('new', 'plus', 'A new card', 'Kept in your wallet for the renewals');
  }
  function shipping() {
    var same = $('s-same').checked;
    $('s-addr').hidden = same; $('s-line').hidden = !same;
    $('s-line').textContent = CO.bill ? (CO.bill.name || C.name || '') + ' \u00b7 ' + addrTxt(CO.bill) : '';
  }
  function per2(l) { return l.per === 'a month' ? '/month' : l.per === 'a year' ? '/year' : ''; }
  function mini(l, sub) {
    var pic = l.kind === 'code' ? '<span class="pic"><img src="/api/qr.php?issued=' + l.key.split(':')[1] + '&amp;format=png&amp;px=120" alt="" loading="lazy"></span>' : '<span class="pic ic">' + svg(ICON[l.kind] || 'star') + '</span>';
    var note = l.out ? esc(l.issue || 'Not in this order') : l.kind === 'domain' ? 'Needs registering, so the order is held first.<br>Non-refundable once registered.' : '';
    return '<div class="mini' + (l.out ? ' out' : '') + '">' + (sub ? pic : '') + '<span class="mn' + (sub && note ? ' wrap' : '') + '">' + esc(l.name) + (sub && note ? '<small class="sub">' + note + '</small>' : '') + '</span><span>' + (l.out ? '' : money(l.cents) + per2(l)) + '</span></div>';
  }
  function sums() {   // the order's money as the page knows it: a guest's from its order (the tax worked out by QuickBooks), a member's from the lines
    if (CO.order) { var o = CO.order; return { sub: o.subtotal_cents, off: Math.max(0, o.subtotal_cents + o.tax_cents - o.total_cents), tax: o.tax_cents, total: o.total_cents, known: true }; }
    if (C.member && CO.q) { var known = !CO.q.taxed || CO.tax !== null; return { sub: CO.q.subtotal_cents, off: 0, tax: CO.tax || 0, total: CO.q.subtotal_cents + (CO.tax || 0), known: known, place: true }; }
    var s = 0; buy().forEach(function (l) { s += l.cents; }); var off = last ? last.codes_off_cents || 0 : 0;
    return { sub: s, off: off, tax: 0, total: s - off, known: !codesIn() };
  }
  function totTxt(m) { return money(m.total) + (m.known ? '' : ' + tax'); }
  function renews() {   // "Then $10.90/month and $15.99/year": what renews, from the lines (the dates come with placing, R3b)
    var mo = 0, yr = 0; buy().forEach(function (l) { if (l.per === 'a month') mo += l.cents; if (l.per === 'a year') yr += l.cents; });
    var t = []; if (mo) t.push(money(mo) + '/month'); if (yr) t.push(money(yr) + '/year'); return t.join(' and ');
  }
  function summary() {
    var s = CO.step, m = sums(), h = '', list = buy().map(function (l) { return mini(l, false); }).join('');
    if (s === 'done') { $('cosumb').innerHTML = ''; bar(); return; }
    if (s === 'review') {
      h = '<div class="rows" style="margin:0"><div class="due" style="border:0;margin:0;padding:0!important"><span>' + (C.member ? 'Order total' : 'Total today') + '</span><span>' + totTxt(m) + '</span></div>'
        + (m.known && m.tax ? '<div class="sm"><span>with ' + money(m.tax) + ' tax</span><span></span></div>' : '') + '</div>';
      if (C.member) h += charges(m, '');
      h += placeBtn();
      if (C.member && !C.held) h += '<p class="small">Until then, <a class="tl" href="/qr/cart.php?look=classic' + (codesIn() ? '#go-checkout' : '#go-plans-card') + '">pay on today\u2019s checkout</a>.</p>';
      if (renews()) h += '<p class="small">Then ' + renews() + '. Cancel anytime; it stops at the end of the paid period.</p>';
    } else {
      h = '<div class="sumhd"><b>Order summary</b><a class="tl" href="#" data-close>Edit cart</a></div>' + list
        + '<div class="rows" style="border-top:1px solid var(--line);margin-top:.3rem;padding-top:.3rem"><div><span>Subtotal</span><span>' + money(m.sub) + '</span></div>'
        + (m.off ? '<div class="off"><span>Your code</span><span>\u2212' + money(m.off) + '</span></div>' : '')
        + (codesIn() ? '<div><span>Sales tax</span><span>on GO Codes, from the billing address</span></div>' : '')
        + '<div class="due"><span>Total today</span><span>' + totTxt(m) + '</span></div></div>'
        + '<a class="gobtn" href="#" data-next>' + nextLbl() + '</a>';
    }
    $('cosumb').innerHTML = h; $('phl').innerHTML = list; $('phtot').textContent = totTxt(m);
    $('phsum').hidden = s === 'review';
    bar();
  }
  function charges(m, cls) {
    return '<div class="charges ' + cls + '"><b>Held on ' + esc(cardLbl()) + ' \u00b7 ' + totTxt(m) + '</b><div>The whole order is held while we set everything up and confirm it, then charged at once. If something can\u2019t be set up, the hold is released and nothing is charged.</div></div>';
  }
  function off() { return C.member && !C.held; }   // a member's Place order waits for the switch on (CartHold::ON)
  function placeBtn() {   // round 33 #review #placing #neterr #unknown
    if (CO.placing) return '<span class="gobtn busy" role="button" aria-disabled="true"><span class="spin"></span>Placing your order\u2026</span>';
    if (C.member && CO.hold && CO.hold.unanswered) return '<a class="gobtn" href="#" data-check>Check now</a><a class="tl cont" href="mailto:support@traversence.com?subject=' + encodeURIComponent('Order ' + CO.hold.no) + '">Still waiting? Ask our team</a>';
    if (C.member && CO.net) return '<a class="gobtn" href="#" data-next>Try again</a>';
    return '<a class="gobtn" href="#" data-next' + (off() ? ' aria-disabled="true" title="' + esc(LATER) + '"' : '') + '>Place order</a>';
  }
  function nextLbl() { var f = flow(), n = f[f.indexOf(CO.step) + 1]; return n ? 'Continue to ' + n : 'Place order'; }
  function bar() {
    var s = CO.step, co = !!s && s !== 'done', m = sums();
    $('gob').hidden = !!s; $('cob').hidden = !co; $('bstep').hidden = !co;
    if (!s) return;
    $('dock').hidden = !co; root.classList.toggle('has-bar', co);
    if (!co) return;
    $('bstep').textContent = 'Step ' + (STEPS.indexOf(s) + 1) + ' of 4 \u00b7 ' + totTxt(m);   // nothing is held before Place order, so the bar never says "held"
    $('cob').textContent = nextLbl();
    if (s === 'review' && (off() || CO.placing || (CO.hold && CO.hold.unanswered))) { $('cob').setAttribute('aria-disabled', 'true'); $('cob').title = off() ? LATER : CO.placing ? 'Your order is being placed. This takes a few seconds.' : 'We\u2019re waiting to hear back from your bank about the hold. Nothing was charged.'; } else { $('cob').removeAttribute('aria-disabled'); $('cob').title = ''; }
    if (s === 'review' && C.member) $('cob').textContent = CO.placing ? 'Placing your order\u2026' : CO.hold && CO.hold.unanswered ? 'Waiting to hear back' : CO.net ? 'Try again' : 'Place order';
  }
  function review() {
    var m = sums(), h = '';
    if (C.member && CO.net) h += '<div class="notice bad" role="alert">' + svg('alert') + '<span><b>The payment service didn\u2019t answer.</b> ' + esc(CO.net) + '</span></div>';
    if (C.member && CO.hold && CO.hold.unanswered) h += '<div class="notice wait" role="status">' + svg('alert') + '<span><b>Your order is with the payment service, and we\u2019re waiting to hear back.</b> Please don\u2019t place it again: we\u2019ll keep checking and email you as soon as we know, and editing is paused until then.</span></div>';
    if (C.member && CO.taxNote) h += '<div class="notice wait" role="status">' + svg('alert') + '<span>' + esc(CO.taxNote) + '</span></div>';
    h += '<div class="hd"><h2>Your order</h2><span><a class="tl" href="#" data-close>Edit cart</a></span></div>';
    if (C.member && CO.q) CO.q.lines.forEach(function (l) { h += qmini(l); }); else lns().forEach(function (l) { h += mini(l, true); });
    h += '<div class="rows"><div><span>Subtotal</span><span>' + money(m.sub) + '</span></div>'
      + (m.off ? '<div class="off"><span>Your code</span><span>\u2212' + money(m.off) + '</span></div>' : '')
      + (codesIn() ? '<div><span>Sales tax on GO Codes' + (m.known && CO.order && CO.order.place ? ' (' + esc(CO.order.place) + ')' : '') + '</span><span>' + (m.known ? money(m.tax) : 'from your billing address') + '</span></div>' : '')
      + '<div class="due phoneonly"><span>' + (C.member ? 'Order total' : 'Total today') + '</span><span>' + totTxt(m) + '</span></div></div>';
    if (C.member) {
      h += charges(m, 'phoneonly');
      var r = [], on = ' on your ' + esc(cardLbl());
      (C.member && CO.q ? [] : buy()).forEach(function (l) { if (l.per === 'a month' || l.per === 'a year') r.push(esc(l.name) + ' renews each ' + (l.per === 'a year' ? 'year' : 'month') + ' at ' + money(l.cents) + per2(l)); });
      h += '<p class="small">' + (r.length ? r.join('; ') + on + '. Cancel anytime in Plans; a plan stops at the end of its paid period. ' : '') + '<a class="tl" href="/terms.php#plans">Terms of purchase</a></p>';
    } else h += '<p class="small">Your GO Codes open right after you pay, and the link to them is emailed to ' + esc(CO.email) + '. <a class="tl" href="/terms.php#go-codes">Terms of purchase</a></p>';
    $('s-review').innerHTML = h;
  }
  function qmini(l) {   // a member's Review line, priced by its own adapter (CartCheckout::quote): its note, or why it waits or can't be bought
    var pic = l.kind === 'go_code' ? '<span class="pic"><img src="/api/qr.php?issued=' + l.key.split(':')[1] + '&amp;format=png&amp;px=120" alt="" loading="lazy"></span>' : '<span class="pic ic">' + svg(/^domain/.test(l.kind) ? 'globe' : 'star') + '</span>';
    var out = !!(l.why || l.waits), note = out ? (l.waits || l.why) : l.note;
    return '<div class="mini' + (out ? ' out' : '') + '">' + pic + '<span class="mn wrap">' + esc(l.title) + (note ? '<small class="sub">' + esc(note) + '</small>' : '') + '</span><span>' + (out ? '' : money(l.cents)) + '</span></div>';
  }
  function quote() {   // Review's lines and prices from the server (each item's own adapter), never the page's own sums
    return Go.go({ action: 'hold_quote', type: H.type, id: H.id }).then(function (d) {
      CO.q = d.quote; if (d.hold && !CO.hold) watch(d.hold); refresh();
    }).catch(function (x) { TvAsk.say(x.message, { anchor: $('coh'), bad: true }); });
  }
  function sent() { var o = {}; (CO.q ? CO.q.lines : []).forEach(function (l) { if (!l.why && !l.waits) o[l.key] = l.cents; }); return o; }
  function placeMember(b) {   // CartHold::place through /api/go-codes.php: one order, held on the card, then each item confirmed
    if (!CO.q) return quote();
    var c = CO.pick === 'new' ? cardOf() : null, w = c && cardWhy(c);
    if (w) { CO.declined = esc(w[1]); return step('billing'); }
    if (!CO.hkey) CO.hkey = 'm' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);   // one key per press: a resend is the same order
    CO.placing = true; CO.net = ''; CO.taxNote = ''; refresh();
    (c ? Go.tokenize(CO.pay || {}, c) : Promise.resolve('')).then(function (t) {
      var bl = CO.bill || {};
      return Go.go({ action: 'hold_place', type: H.type, id: H.id, sent: sent(), tax_cents: CO.tax, pick: CO.pick, token: t, key: CO.hkey,
        bill: { name: bl.name || C.name, street: bl.street || '', city: bl.city || '', state: bl.state || '', zip: bl.zip || '' } });
    }).then(function (d) {
      CO.placing = false;
      if (d.hold) { if (c) { $('c-num').value = ''; $('c-cvc').value = ''; } return watch(d.hold); }
      CO.hkey = '';   // nothing was held: a new press is a new order
      if (d.result === 'tax') { CO.tax = d.tax_cents; CO.taxNote = d.why || 'Sales tax on your GO Codes is ' + money(d.tax_cents) + ', worked out from your billing address. Nothing was held or charged yet: look over the new total, then press Place order again.'; return refresh(); }   // said on Review itself, beside the total it changed
      if (d.result === 'changed') { CO.q = d.quote || null; CO.tax = null; refresh(); if (!CO.q) quote(); return TvAsk.say(d.why, { anchor: $('coh'), bad: true }); }
      if (d.result === 'declined') return TvCart.declined(cardLbl());
      CO.net = d.why || 'Your card wasn\u2019t sent, so nothing was held or charged; check your connection and try again.'; refresh();
    }).catch(function (x) {
      CO.placing = false;
      if (x.unreachable || x instanceof TypeError) { CO.net = 'Your card wasn\u2019t sent, so nothing was held or charged; check your connection and try again.'; return refresh(); }   // the same key on Try again: never a second order
      CO.hkey = ''; refresh(); TvAsk.say(x.message, { anchor: $('coh'), bad: true });
    });
  }
  var tick = 0;
  function watch(v) {   // the order now; while it's open, the page asks again (R1: the page steps it while the buyer waits; the sweep does it for orders left)
    if (typeof v === 'number') return Go.go({ action: 'hold_view', hold: v }).then(function (d) { watch(d.hold); }).catch(function () {});
    CO.hold = v; clearTimeout(tick);
    if (v.unanswered && v.open) { if (CO.step !== 'review') step('review'); else refresh(); }
    else if (CO.step !== 'done') step('done'); else refresh();
    if (v.open) tick = setTimeout(function () { watch(v.id); }, v.unanswered ? 5000 : 2500);
    else { CO.q = null; CO.tax = null; CO.hkey = ''; load(); }   // settled: the cart is read again (what was bought has left it)
  }
  function hact(b, action, then) {
    TvAsk.busy(b, true);
    Go.go({ action: action, hold: CO.hold.id }).then(function (d) { TvAsk.busy(b, false); if (then) then(); watch(d.hold); })
      .catch(function (x) { TvAsk.busy(b, false); TvAsk.say(x.message, { anchor: b, bad: true }); });
  }
  function hstate(V) {
    if (V.state === 'captured') return 'regdone';
    if (V.state === 'partial') return 'partial';
    if (V.state === 'timed_out') return 'timeout';
    if (V.state === 'voided') return 'cancelled';
    if (V.failed.length) return 'regfail';
    return V.slow ? 'resolving' : 'done';
  }
  function nm(t) { return String(t).split(': ')[0]; }   // an item's short name for headings and sentences ("patsgarage.com", not its whole line)
  function names(a) { a = a.map(nm); return a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1]; }
  function when(iso) { return '<time datetime="' + esc(iso) + '" data-tv-time>' + esc(window.TvTime ? TvTime.fmt(iso) : new Date(iso).toLocaleString()) + '</time>'; }
  function hmini(i, txt, link) { return '<div class="mini"><span class="pic ic">' + svg(i.kind === 'code' ? 'qr' : i.kind === 'domain' ? 'globe' : i.kind === 'pack' ? 'disk' : 'star') + '</span><span class="mn wrap">' + txt + '</span>' + (link ? '<a class="tl" href="' + esc(i.link) + '">' + esc(i.label) + '</a>' : '') + '</div>'; }
  function finhd(tk, title, no, at) { return '<div class="finhd">' + tk + '<div><h1 id="tvc-fin" tabindex="-1">' + esc(title) + '</h1><p class="small">Order ' + esc(no) + ' \u00b7 ' + at + '</p></div></div>'; }
  function memberDone() {   // round 33's result states for a member's order, from the order itself (CartCheckout::view)
    var V = CO.hold, st = hstate(V), card = esc(cardLbl()), held = money(V.held_cents), h = '', first = (C.name || '').split(' ')[0];
    var live = V.items.filter(function (i) { return ['failed', 'removed', 'cancelled'].indexOf(i.state) < 0; });
    var slow = V.items.filter(function (i) { return i.held && (i.state === 'waiting' || i.state === 'confirming'); }).map(function (i) { return i.title; });
    var gone = V.items.filter(function (i) { return i.state === 'failed' || i.state === 'removed'; }).map(function (i) { return i.title; });
    var dom = V.items.some(function (i) { return i.kind === 'domain'; });
    var H1 = { done: 'Setting up your order\u2026', resolving: 'Almost there. ' + (slow[0] ? nm(slow[0]) : 'One item') + ' is taking a little longer.', timeout: 'Nothing was charged. Your cart is waiting.',
      cancelled: V.bye || CO.bye || /^You cancelled/.test(V.why) ? 'Your order is cancelled. Nothing was charged.' : 'Nothing was charged. Your cart is waiting.',
      regdone: 'Thank you' + (first ? ', ' + first : '') + '. You\u2019re all set.', regfail: names(V.failed) + ' didn\u2019t go through', partial: 'You\u2019re all set, minus ' + names(gone) + '.' }[st];
    var tk = st === 'regdone' || st === 'partial' ? '<span class="tick">' + svg('check') + '</span>' : st === 'done' || st === 'resolving' ? '<span class="tick now"><span class="spin dk"></span></span>' : '<span class="tick bad">' + svg('alert') + '</span>';
    h += finhd(tk, H1, V.no, when(V.closed || V.at));
    if (st === 'done' || st === 'resolving') {
      h += '<ol class="prog" aria-live="polite">';
      V.items.forEach(function (i) {
        var wait = i.held && (i.state === 'waiting' || i.state === 'confirming');
        if (wait) h += '<li class="cur"><span class="ps now"><span class="spin dk"></span></span><span>' + (i.kind === 'domain' ? 'Registering ' : 'Confirming ') + esc(i.title) + (st === 'resolving' ? ': taking a little longer than usual' : ' for you\u2026') + '</span></li>';
      });
      V.items.forEach(function (i) { if (!(i.held && (i.state === 'waiting' || i.state === 'confirming'))) h += '<li><span class="ps ok">' + svg('check') + '</span><span>' + esc(i.title) + ' is ready to start</span></li>'; });
      h += '<li><span class="ps ok">' + svg('check') + '</span><span>' + held + ' on hold on your ' + card + '</span></li></ol>';
      if (st === 'done') h += '<p class="small">Nothing is charged until everything is set up. If any part doesn\u2019t go through, we release the hold. This usually takes a few seconds.</p>';
      else {
        h += '<p class="small">' + (dom ? 'The domain sometimes takes a few minutes. ' : '') + 'Nothing is charged until everything is set up, and if it doesn\u2019t go through, we release the hold.</p>';
        h += V.keep ? '<div class="notice ok2" role="status">' + svg('check') + '<span>We\u2019ll keep trying and email ' + esc(V.email) + ' either way: your order confirmed, or nothing charged.</span></div>'
          : '<a class="gobtn" href="#" data-hkeep>Keep trying and email me</a><p class="small" style="text-align:center;margin-top:.5rem">You\u2019re free to close this page. We\u2019ll keep trying and email ' + esc(V.email) + ' either way: your order confirmed, or nothing charged.</p>';
        h += '<a class="tl cont" href="#" data-hcancel>Cancel order</a><a class="tl cont" href="mailto:support@traversence.com?subject=' + encodeURIComponent('Order ' + V.no) + '">Ask our team</a>';
      }
    }
    if (st === 'regfail') {
      h += '<div class="notice bad" role="alert">' + svg('alert') + '<span>We tried several times, but ' + esc(names(V.failed)) + (V.failed.length > 1 ? ' wouldn\u2019t go through' : dom ? ' wouldn\u2019t register' : ' wouldn\u2019t go through') + '. The rest of your order is ready: remove ' + (V.failed.length > 1 ? 'them' : 'it') + ' and we\u2019ll charge just ' + money(V.kept_cents) + '.</span></div><div class="rows">';
      var tx = 0; live.forEach(function (i) { tx += i.tax_cents; h += '<div><span>' + esc(i.title) + '</span><span>' + money(i.cents) + '</span></div>'; });
      if (tx) h += '<div><span>Sales tax on GO Codes</span><span>' + money(tx) + '</span></div>';
      h += '<div class="due"><span>New total</span><span>' + money(V.kept_cents) + '</span></div></div>';
      h += '<a class="gobtn" href="#" data-hremove>Remove ' + (V.failed.length > 1 ? 'them' : 'it') + ' and pay ' + money(V.kept_cents) + '</a><a class="tl cont" href="#" data-hcancel>Cancel order</a>';
      h += '<p class="small">Take your time until ' + when(V.until) + '. If you haven\u2019t chosen by then, we\u2019ll release the hold, charge nothing and email you.</p>';
    }
    if (st === 'timeout' || st === 'cancelled') {
      var lead = st === 'timeout' ? esc(names(slow.length ? slow : V.failed.length ? V.failed : ['Your order'])) + ' didn\u2019t go through after several tries, so we released the ' + held + ' hold. ' : V.release ? 'We released the ' + held + ' hold on your ' + card + '. ' : '';
      h += '<div class="notice bad" role="alert">' + svg('alert') + '<span>' + lead + esc(V.release || V.why) + ' Everything\u2019s still in your cart' + (dom ? ', but the name isn\u2019t reserved, so someone else could register it.' : '.') + '</span></div>';
      var rest = V.items.filter(function (i) { return i.kind !== 'domain'; }).map(function (i) { return i.title; });
      if (rest.length) h += hmini({ kind: 'plan' }, esc(names(rest)) + (rest.length > 1 ? ' are' : ' is') + ' ready whenever you are.', false);
      h += '<a class="gobtn" href="#" data-close>Back to my cart</a>' + (dom ? '<a class="tl cont" href="/shop/domains.php">Find another name</a>' : '');
    }
    if (st === 'partial') h += '<div class="notice ok2" role="status">' + svg('check') + '<span>We charged ' + money(V.captured_cents) + ' of the ' + held + ' hold, and ' + esc(names(gone)) + (gone.length > 1 ? ' were' : ' was') + ' never charged. ' + esc(V.release) + '</span></div>';
    if (st === 'regdone' || st === 'partial') {
      h += '<div class="grp">Order ' + esc(V.no) + ' \u00b7 ' + money(V.captured_cents) + ' charged to your ' + card + '</div>';
      live.forEach(function (i) { h += hmini(i, esc(i.title) + (i.kind === 'domain' ? ' is yours' : i.kind === 'code' ? ' is live' : ' is on'), true); });
      h += '<p class="small">Your receipt is on its way to ' + esc(V.email) + '.</p><a class="gobtn" href="/qr/">Go to my GO Codes</a>';
    }
    $('s-done').innerHTML = h;
  }
  function doneView() {
    if (CO.hold && C.member) return memberDone();
    var D = CO.done, h = '';
    h += finhd('<span class="tick">' + svg('check') + '</span>', 'Thank you. Your GO Codes are ready.', D.no, when(D.at));
    D.items.forEach(function (l) { h += '<div class="mini"><span class="pic"><img src="/api/qr.php?issued=' + l.key.split(':')[1] + '&amp;format=png&amp;px=120" alt="" loading="lazy"></span><span class="mn">' + esc(l.name) + '</span><a class="tl" href="' + esc(D.manage) + '">Open</a></div>'; });
    h += '<p class="small">We emailed your receipt and the link to your GO Codes to ' + esc(D.email) + '. Keep that email: its link brings you back to your GO Codes.</p>'
      + '<a class="gobtn" href="' + esc(D.manage) + '">Open my GO Codes</a>'
      + '<a class="tl cont" href="/register.php?email=' + encodeURIComponent(D.email) + '&amp;next=' + encodeURIComponent(D.manage) + '">Make a free account to keep them together</a>';
    $('s-done').innerHTML = h;
  }
  function guestOrder() {   // today's GO Codes order (QrIssue::checkout): its QuickBooks invoice works the tax out from the address; nothing is charged yet
    var b = CO.bill, key = [CO.email, b.name, b.street, b.city, b.state, b.zip].join('|');
    if (CO.order && CO.okey === key) return Promise.resolve(CO.order);
    var pre = CO.order ? Go.go({ action: 'cancel', order_id: CO.order.id }).catch(function () {}) : Promise.resolve();
    var items = CO.order ? CO.items : last.lines.filter(function (l) { return !l.out; });
    return pre.then(function () { return Go.go({ action: 'checkout', bill: { name: b.name, email: CO.email, street: b.street, city: b.city, state: b.state, zip: b.zip } }); })
      .then(function (d) { CO.order = d.order; CO.okey = key; CO.items = items; return d.order; });
  }
  function place(b) {   // a guest's Place order: the card to Intuit, its one-time token to today's pay (QrIssue::payCard, through guardReal)
    var c = cardOf(), w = cardWhy(c);
    if (w) { CO.declined = esc(w[1]); return step('billing'); }
    TvAsk.busy(b, true);
    Go.tokenize(CO.pay || {}, c).then(function (t) { return Go.go({ action: 'pay', order_id: CO.order.id, token: t }); }).then(function (d) {
      TvAsk.busy(b, false);
      if (!d.paid) throw new Error('The payment didn\u2019t finish, so nothing was charged. Try again.');
      $('c-num').value = ''; $('c-cvc').value = '';   // the card isn't kept on the page either
      CO.done = { no: CO.order.no || String(CO.order.id), email: CO.order.email || CO.email, manage: d.manage, items: CO.items.filter(function (l) { return l.kind === 'code'; }), at: new Date().toISOString() };
      CO.order = null; CO.declined = ''; step('done');
      if (d.lines) paint(d.lines, d);
    }).catch(function (x) {
      TvAsk.busy(b, false);
      CO.declined = esc(x.unreachable ? 'We couldn\u2019t reach QuickBooks Payments from this page. Nothing was charged: try again in a moment.' : x.message);
      step('billing');
    });
  }
  function next(b) {
    var s = CO.step, f = flow();
    if (s === 'review') { if (off()) return TvAsk.say(LATER, { anchor: b }); return C.member ? placeMember(b) : place(b); }
    if (!ok(s)) return;
    CO.passed[s] = true; CO.declined = s === 'billing' ? '' : CO.declined;
    if (!C.member && s === 'billing') {
      TvAsk.busy(b, true);
      return guestOrder().then(function () { TvAsk.busy(b, false); step(f[f.indexOf(s) + 1]); })
        .catch(function (x) { TvAsk.busy(b, false); delete CO.passed[s]; bad('b-err', ['', x.message]); });
    }
    step(f[f.indexOf(s) + 1]);
  }
  window.TvCart = {   // for R3b's Place order: back to Billing with the bank's answer (round 33 #declined), and what the buyer chose
    declined: function (label) { CO.declined = '<b>Your bank didn\u2019t approve ' + esc(label) + '</b>, so nothing was charged. Choose another card or add a new one.'; step('billing'); },
    choice: function () { return { pick: CO.pick, bill: CO.bill, ship: ships() ? CO.ship : null, card: CO.pick === 'new' ? cardOf : null }; }
  };
  $('co').addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-close]'))) { e.preventDefault(); close(); return; }
    if ((b = e.target.closest('[data-next]'))) { e.preventDefault(); if (b.getAttribute('aria-disabled') !== 'true') { e.stopPropagation(); next(b); } return; }   // a greyed one says why (the cart's own handler)
    if ((b = e.target.closest('[data-check]'))) { e.preventDefault(); TvAsk.busy(b, true); return watch(CO.hold.id); }
    if ((b = e.target.closest('[data-hkeep]'))) { e.preventDefault(); return hact(b, 'hold_keep'); }
    if ((b = e.target.closest('[data-hremove]'))) { e.preventDefault(); return hact(b, 'hold_remove_failed'); }
    if ((b = e.target.closest('[data-hcancel]'))) { e.preventDefault(); if (!TvAsk.gate(b, 'Cancel this order? We release the hold on your card and charge nothing. Everything stays in your cart.', { yes: 'Cancel order', no: 'Keep it', danger: true })) return; return hact(b, 'hold_cancel', function () { CO.bye = true; }); }
    if ((b = e.target.closest('[data-apt]'))) { b.hidden = true; b.nextElementSibling.hidden = false; $(b.getAttribute('data-apt') + '-apt').focus(); return; }
    if (e.target.id === 'tvc-billed') { e.preventDefault(); CO.editAddr = true; fill('b', CO.bill || {}); billing(); $('b-street').focus(); }
  });
  $('cob').addEventListener('click', function (e) { e.preventDefault(); if (this.getAttribute('aria-disabled') !== 'true') { e.stopPropagation(); next(this); } });   // pressed: never also read as a greyed press once it greys itself
  $('co').addEventListener('change', function (e) {
    if (e.target.name === 'tvc-w') { CO.pick = e.target.value; CO.declined = ''; billing(); dones(); summary(); }
    if (e.target.id === 'tvc-s-same') shipping();
  });
  $('co').addEventListener('input', function (e) {
    var t = e.target;
    if (t.id === 'tvc-c-num') { var d = t.value.replace(/\D/g, '').slice(0, 19); t.value = d.replace(/(.{4})/g, '$1 ').trim(); }
    if (t.id === 'tvc-c-exp') { var x = t.value.replace(/\D/g, '').slice(0, 4); t.value = x.length > 2 ? x.slice(0, 2) + ' / ' + x.slice(2) : x; }
    if (t.getAttribute('aria-invalid')) t.removeAttribute('aria-invalid');
  });
  $('co').addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('#tvc-co input') && e.target.type !== 'checkbox') { e.preventDefault(); next($('cob').hidden ? root.querySelector('#tvc-cosumb [data-next]') : $('cob')); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && CO.step && !e.defaultPrevented && !e.target.matches('input,select,textarea')) close(); });
  window.addEventListener('hashchange', route);
  root.addEventListener('click', function (e) {
    var it = e.target.closest('[data-key]'), b;
    if ((b = e.target.closest('[data-undo]'))) { e.preventDefault(); act(b, { action: 'line_undo', key: b.getAttribute('data-undo') }).then(function (d) { if (d) { undoKey = ''; try { sessionStorage.removeItem('tvc-undo'); } catch (x) {} } }); return; }
    if ((b = e.target.closest('[data-qty]')) && it) { act(b, { action: 'line_qty', key: it.getAttribute('data-key'), qty: +b.getAttribute('data-qty') }); return; }
    if ((b = e.target.closest('[data-act]')) && it) { act(b, { action: b.getAttribute('data-act'), key: it.getAttribute('data-key') }); return; }
    if ((b = e.target.closest('[data-share]')) && it) {
      var url = location.origin + b.getAttribute('data-share'), t = it.getAttribute('data-name');
      if (navigator.share) navigator.share({ title: t, url: url }).catch(function () {});
      else if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { TvAsk.say('Link copied: ' + url, { anchor: b }); });
      return;
    }
    if (e.target.id === 'tvc-unpromo') { e.preventDefault(); $('code').value = ''; Go.go({ action: 'unpromo' }).then(function (d) { $('codem').textContent = ''; paint(d.lines, d); }); return; }
    if ((b = e.target.closest('.gobtn')) && b.getAttribute('aria-disabled') === 'true') { e.preventDefault(); if (b.title) TvAsk.say(b.title, { anchor: b }); }   // never an empty notice
  });
  root.addEventListener('error', function (e) {   // a GO Code whose picture can't load shows its icon, never a broken image
    var im = e.target; if (!im || im.tagName !== 'IMG' || !im.closest('.pic')) return;
    var p = im.closest('.pic'); p.classList.add('ic'); p.innerHTML = svg('qr'); p.setAttribute('title', 'GO Code');
  }, true);
  function applyCode() {
    var c = $('code').value.trim(); if (!c) return;
    TvAsk.busy($('codeb'), true);
    Go.go({ action: 'promo', code: c }).then(function (d) { TvAsk.busy($('codeb'), false); paint(d.lines, d); })
      .catch(function (x) { TvAsk.busy($('codeb'), false); $('codem').textContent = x.message; });
  }
  $('codeb').addEventListener('click', applyCode);
  $('code').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyCode(); } });
  document.addEventListener('focusin', function (e) { if (e.target.matches('.tvc input')) document.body.classList.add('tvc-typing'); });
  document.addEventListener('focusout', function () { document.body.classList.remove('tvc-typing'); });
  if ($('code').value) { $('promod').open = true; setTimeout(applyCode, 300); }
  if (C.member && C.hold) watch(C.hold);   // an order going through: shown, never a second one
  load().catch(function (x) { root.setAttribute('aria-busy', 'false'); $('full').hidden = false; $('lines').innerHTML = '<p class="small">' + esc(x.message) + ' <a class="tl" href="/qr/cart.php">Try again</a></p>'; });
})();
</script>
<?php
}
