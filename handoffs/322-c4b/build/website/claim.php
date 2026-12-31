<?php
// claim.php: claim a listing, or add a business that isn't listed (decisions/0070).
//
//   /claim.php?listing=123            claim a listing (or see your claim on it)
//   /claim.php?listing=123&dispute=1  question the owner of a claimed listing
//   /claim.php?listing=123&mode=contribute  help complete a listing (anyone)
//   /claim.php?new=1                  add a business that isn't listed yet
//   /claim.php                        "Who & Where" first (#322 C3): one search routes to Claim, Request access or Add
//
// Signed out, there's no sign-in wall (#322 C3, its rulings): the last step's 6-digit email code signs in or makes the
// person's own account (ClaimGuest, /listing/api/claim-start.php), with the 18+ check and their phone, and nothing is
// saved to a listing before it. Signed in, the steps below run as they did.
//
// The business card photo (#322 C4; Jason's ruling, move 837: on both paths, Add and claiming a listing): one camera
// button (capture=environment) through the one uploader (target claim_card, ClaimCard); private, never shown publicly,
// kept for this visit until the code makes the claim, then on the claim's record for our team. It fills the form while AI
// use's claim_card is switched on (on by Jason's ruling, support #322 move 1012; C4b); off, the page says reading is coming
// and the details are typed in.
//
// Fill this in from your website (#322 C5; the spec's "Paste Your Website URL"; move 837: both paths): the owner types their
// website and the site reads that one public page (ClaimSite: the crawler's own reader and parser, robots.txt obeyed, $0).
// On Add what it found fills the empty fields, marked "Read from your website — please double-check."; on a claim it's a
// check against the listing (a match helps verify, a difference is a quick check, never a block). js/claim-site.js.
//
// Step 1, an email code to your account: the listing is "Managed by owner". Step 2, text the claim's code to the
// Verify number from the phone on the listing: ✓ Verified (or an admin contacts you within 48 hours). Other ways: an
// email at the business's own domain, a document, or an appointment. A second request is held, never just refused.
require_once __DIR__ . '/../app/ui/page-shell.php';
require_once __DIR__ . '/../app/lib/Database.php';
require_once __DIR__ . '/../app/lib/Consent.php';

$pdo = Database::connection();
$me = class_exists('Auth') ? Auth::currentUser() : null;
if (!class_exists('Auth')) { require_once __DIR__ . '/../app/bootstrap.php'; header('Content-Type: text/html; charset=utf-8'); $me = Auth::currentUser(); }
require_once __DIR__ . '/../app/lib/Claims.php';
require_once __DIR__ . '/../app/lib/VerifyRequests.php';
require_once __DIR__ . '/../app/lib/AddBusiness.php';
require_once __DIR__ . '/../app/lib/ListingCategories.php';
require_once __DIR__ . '/../app/ui/category-fields.php';
require_once __DIR__ . '/../app/lib/crawler/IntakeStager.php';
require_once __DIR__ . '/../app/lib/ClaimCard.php';
require_once __DIR__ . '/../app/lib/ClaimSite.php';
$ready = Claims::ready($pdo);
$cardRead = $ready && ClaimCard::reading($pdo);   // #322 C4: reading the card is one switch (AI use → claim_card), on since C4b (move 1012)

$id = (int) ($_GET['listing'] ?? 0);
$adding = !empty($_GET['new']) || $id === 0;
$gate = $id === 0 && empty($_GET['new']) && empty($_GET['order']);   // "Who & Where" first (#322 C3)
$contribute = !$adding && ($_GET['mode'] ?? '') === 'contribute';
$disputing = !$adding && !empty($_GET['dispute']);
$biz = $id > 0 ? Claims::listing($pdo, $id) : null;
require_once __DIR__ . '/../app/lib/PlaceScope.php';
$notBiz = $biz ? PlaceScope::notABusiness($pdo, (int) $biz['id']) : '';   // a drop box: nothing to claim, but always a way to help (never a dead end)
if ($notBiz !== '' && !$adding) $contribute = true;
// who might claim it (Jason, 2026-11-19; decisions/0070 note): a business, a public place, a community group, a place on a nation's land
$kind = $biz ? Claims::kind($pdo, (int) $biz['id']) : 'business';
$kw = Claims::KIND_WORDS[$kind];
$agency = $biz && in_array($kind, ['public', 'nation'], true) ? Claims::agency($pdo, (int) $biz['id']) : null;
$uid = $me ? (int) $me['id'] : 0;
$holding = $biz && $ready ? Claims::holding($pdo, $id) : null;
$mine = $biz && $uid && $ready ? Claims::mine($pdo, $uid, $id) : null;
$myActive = $mine && in_array($mine['status'], ['managed', 'verified', 'on_hold'], true) ? $mine : null;
$missing = $uid && $ready ? Claims::missing($pdo, $uid) : [];
$near = trim(mb_substr(preg_replace('/[^\p{L}\p{N} ,.\'()-]/u', '', (string) ($_GET['near'] ?? '')), 0, 80));
$dir = tv_route(['directory/index.php' => '/directory/']) ?: '/';
$csrf = (string) ($_SESSION['csrf_token'] ?? '');
$here = $_SERVER['REQUEST_URI'] ?? '/claim.php';
require_once __DIR__ . '/../app/lib/ClaimGuest.php';
$gk = $_SESSION['tv_claim_gate'] ?? null;   // what was typed at "Who & Where" (kept an hour), so Add starts from it
$gk = is_array($gk) && time() - (int) ($gk['at'] ?? 0) < 3600 ? $gk : [];
$pf = [];   // from an order we prepared for this business (its thank-you page: "Put HK Parts on Traversence")
if ($adding && !empty($_GET['order'])) {
    require_once __DIR__ . '/../app/lib/ClientOrders.php';
    $po = ClientOrders::byToken($pdo, (string) $_GET['order']);
    if ($po && $po['status'] !== 'draft') $pf = ['name' => (string) $po['client_company'], 'phone' => (string) $po['client_phone'], 'email' => (string) $po['bill_email'],
        'address' => (string) $po['bill_street'], 'town' => (string) $po['bill_city'], 'state' => (string) $po['bill_state']];
}

// what this visit shows
$view = 'claim';
if ($gate) $view = 'gate';
elseif ($adding) $view = 'add';
elseif ($contribute) $view = 'contribute';
elseif (!$biz) $view = 'missing';
elseif ($myActive) $view = $myActive['status'] === 'on_hold' ? 'held' : 'mine';
elseif ($disputing) $view = 'dispute';
elseif ($holding || $biz['status'] !== 'unclaimed') $view = 'taken';
if ($view === 'claim' && $kind === 'nation') $view = 'nation';   // the nation's own tools decide (0054, 0066): a request our team checks with the nation

if ($view === 'add' && !$pf && $gk) $pf = ['name' => (string) $gk['name'], 'town' => (string) $gk['town'], 'state' => (string) $gk['state']];
$pageTitle = ['gate' => 'Claim or Add Your Free Listing', 'add' => 'Add your business', 'contribute' => 'Help complete this listing', 'held' => 'Claim Request On Hold',
              'mine' => 'Your claim', 'dispute' => 'Question this listing\'s owner', 'taken' => $kw['title'], 'nation' => $kw['title']][$view] ?? $kw['title'];
tv_page_start($pageTitle, ['no_crumbs' => true, 'back' => $biz ? '/listing/view.php?id=' . (int) $biz['id'] : $dir,
    'description' => 'Add or claim your business on Traversence: confirm by email, then one tap to get verified.']);
$e = 'tv_e';
$claim = $myActive;
// #322 C3: the business card's 3 steps, the step on now (1-3); all three named at 390 too (the PM's design review)
$strip = function (int $on): string {
    $out = '<ol class="cl-strip" aria-label="Three steps">';
    foreach ([['Confirm details', 'Confirm'], ['Enter email code', 'Code'], ['Publish stories & offers', 'Publish']] as $i => [$l, $sh]) {
        $n = $i + 1;
        $out .= '<li class="' . ($n < $on ? 'done' : ($n === $on ? 'on' : '')) . '"' . ($n === $on ? ' aria-current="step"' : '') . '><i>' . ($n < $on ? '✓' : $n) . '</i><span class="l">' . tv_e($l) . '</span><span class="s">' . tv_e($sh) . '</span></li>';
    }
    return $out . '</ol>';
};
// signed out, the last step: your email (unless the form has it), your mobile and 18+, one button; the code then signs you
// in or makes your account (ClaimGuest). Nothing is saved before the code.
$guestStep = function (string $mode, bool $askEmail) use ($e): string {
    ob_start(); ?>
    <div data-guest="<?= $e($mode) ?>">
      <?php if ($askEmail): ?>
      <label class="cl-lb" for="g-email-<?= $e($mode) ?>">Your email</label>
      <input class="cl-in" id="g-email-<?= $e($mode) ?>" name="email" type="email" required maxlength="160" autocomplete="email">
      <p class="cl-m mt-1">Private: we send your activation code here, and it's never shown on the listing. Gmail, Yahoo or any address is fine.</p>
      <?php endif; ?>
      <label class="cl-lb" for="g-mobile-<?= $e($mode) ?>">Your mobile number</label>
      <input class="cl-in" id="g-mobile-<?= $e($mode) ?>" name="account_phone" required inputmode="tel" maxlength="20" autocomplete="tel">
      <p class="cl-m mt-1">Private: saved to your account, and only our staff see it, so we can reach you about your listing.</p>
      <label class="cl-chk"><input type="checkbox" name="age" value="1" required> <span>I'm 18 or older<?= $mode === 'add' ? '' : ' and I run or work for this ' . ($mode === 'hold' ? 'place' : 'business') ?>.</span></label>
      <button class="cl-b go w mt-3" type="submit" data-guest-send>Email Me My Activation Code</button>
      <p class="cl-m mt-2" style="text-align:center">Nothing is saved to a listing until you enter the code<?= $mode === 'hold' ? '' : ' (a card photo waits privately, and is deleted 75 minutes after you take it if you don\'t finish)' ?>. It signs you in, or makes your free account; by sending you agree to our <a class="underline" href="/terms.php">Terms</a> and <a class="underline" href="/privacy.php">Privacy</a>.</p>
      <div data-guest-code hidden class="mt-3">
        <label class="cl-lb" for="g-code-<?= $e($mode) ?>">The 6-digit code from your email</label>
        <input class="cl-in" id="g-code-<?= $e($mode) ?>" name="guest_code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" style="font-size:1.3rem;letter-spacing:.3em;max-width:12rem">
        <div class="mt-2"><button class="cl-b go" type="button" data-guest-confirm><?= $mode === 'add' ? 'Confirm and go live' : ($mode === 'hold' ? 'Confirm and send my request' : 'Confirm and claim') ?></button></div>
        <p class="cl-m mt-2">No code? Check spam, or <button class="underline" type="button" data-guest-again>send it again</button> · <a class="underline" href="mailto:support@traversence.com">ask our team</a></p>
      </div>
    </div>
    <?php return (string) ob_get_clean();
};
// #322 C4: the business card photo, on Add ('add') and on claiming a listing ('claim'): js/claim-card.js sends it
$cardBox = function (string $mode, int $entity, string $id) use ($e, $cardRead): string {
    ob_start(); ?>
    <div class="cl-cardbox" data-claim-card data-mode="<?= $e($mode) ?>" data-entity="<?= $entity ?>" data-read="<?= $cardRead ? '1' : '0' ?>">
      <label class="cl-b w" for="<?= $e($id) ?>"><?= tv_icon('camera', 'tv-ei') ?> Snap a Photo of Your Business Card</label>
      <input class="cl-file" id="<?= $e($id) ?>" type="file" accept="image/*" capture="environment" data-card-input>
      <p class="cl-m mt-1" style="text-align:center">For verification &amp; quick setup only — never shown publicly.</p>
      <?php if (!$cardRead): ?><p class="cl-m mt-1" data-card-coming><?= $mode === 'add' ? 'Filling this in from your card is <i>coming</i>: for now our team uses the photo for a quick check, and you type your details below.' : 'Our team compares it with this listing, alongside your email code. Reading it for you is <i>coming</i>.' ?></p><?php endif; ?>
      <div class="cl-cardout" data-card-out hidden>
        <img class="cl-thumb" data-card-thumb alt="The photo of your card">
        <div class="f"><p class="cl-cardmsg" data-card-msg role="status"></p>
          <div class="mt-1 flex gap-2 flex-wrap"><label class="cl-b" for="<?= $e($id) ?>">Take it again</label><button class="cl-b" type="button" data-card-remove>Remove photo</button></div></div>
      </div>
    </div>
    <?php return (string) ob_get_clean();
};
// #322 C5: fill this in from your website, on Add ('add') and on claiming a listing ('claim'): js/claim-site.js reads it
$siteBox = function (string $mode, int $entity, string $id) use ($e): string {
    if (!ClaimSite::reading()) return '<p class="cl-coming" aria-disabled="true">' . tv_icon('link', 'tv-ei') . ' Fill this in from your website · <i>coming</i></p>';
    $add = $mode === 'add';
    ob_start(); ?>
    <div class="cl-sitebox" data-claim-site data-mode="<?= $e($mode) ?>" data-entity="<?= $entity ?>">
      <label class="cl-lb" for="<?= $e($id) ?>"><?= tv_icon('link', 'tv-ei') ?> <?= $add ? 'Fill this in from your website' : 'Check it against your website' ?> <span class="cl-m">(optional)</span></label>
      <div class="cl-siteline"><input class="cl-in" id="<?= $e($id) ?>" type="text" inputmode="url" maxlength="300" placeholder="yourbusiness.com" autocomplete="url" spellcheck="false" data-site-url>
        <button class="cl-b" type="button" data-site-go><?= $add ? 'Fill it in' : 'Check it' ?></button></div>
      <p class="cl-m mt-1" data-site-hint><?= $add ? 'We read your website\'s public page once and fill in what we find, for you to check. No website? Just type your details below.'
        : 'We compare your website with this listing, alongside your email code. Nothing is held up either way.' ?></p>
      <div class="cl-siteout" data-site-out hidden><p class="cl-cardmsg" data-site-msg role="status"></p>
        <div class="mt-1" data-site-again hidden><button class="cl-b" type="button" data-site-undo><?= $add ? 'Undo what was filled in' : 'Remove the check' ?></button></div></div>
    </div>
    <?php return (string) ob_get_clean();
};
$cOut = function (?array $c) use ($biz, $pdo, $kind): array {
    if (!$c) return [];
    return ['id' => (int) $c['id'], 'status' => $c['status'], 'text_code' => $c['text_code'], 'verify_number' => Claims::verifyNumber(),
            'listed_phone' => Claims::fmtPhone((string) $c['listed_phone']), 'claimant_phone' => Claims::fmtPhone((string) $c['claimant_phone']),
            'role' => $c['role_note'], 'due_at' => $c['due_at'], 'route' => $c['route'], 'has_document' => $c['doc_path'] !== '', 'plan' => $c['plan'],
            'domain' => implode(' or @', Claims::domains($pdo, (int) $biz['id'], $biz['website'] ?? '')), 'kind' => $kind, 'name' => $biz['name'] ?? '', 'request' => VerifyRequests::latest($pdo, (int) $c['id'])];
};
?>
<style>
  .cl{max-width:42rem}
  .cl-card{background:var(--tv-sec,#F7EFDC);border:1px solid rgba(203,185,141,.7);border-radius:1rem;padding:1rem 1.1rem;margin-top:.8rem}
  .cl-card h2{font-family:var(--tv-font-head,Georgia,serif);font-weight:700;font-size:1.15rem;color:var(--tv-ink,#3E2B1F)}
  .cl-s{font-size:.8rem;color:var(--tv-meta,#5C4632)}.cl-m{font-size:.75rem;color:var(--tv-meta,#8A7355)}
  .cl-in{width:100%;background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.5rem .7rem;font-size:.9rem}
  .cl-lb{display:block;font-size:.75rem;font-weight:600;margin:.6rem 0 .2rem}
  .cl-b{display:inline-flex;align-items:center;gap:.35rem;font-size:.85rem;font-weight:600;border:1px solid var(--tv-line-strong,#CBB98D);background:var(--tv-card-a,#FFFBF2);border-radius:.7rem;padding:.45rem .9rem;cursor:pointer;color:var(--tv-ink,#3E2B1F)}
  .cl-b.go{background:#B8863B;border-color:#B8863B;color:var(--tv-ink,#2A1B12)}.cl-b:disabled{opacity:.55;cursor:default}
  .cl-chk{display:flex;gap:.5rem;align-items:flex-start;font-size:.85rem;margin-top:.6rem}
  .cl-code{font-family:ui-monospace,monospace;font-size:1.4rem;font-weight:700;letter-spacing:.06em;background:var(--tv-umber,#3E2B1F);color:#F7EFDC;border-radius:.6rem;padding:.25rem .7rem;display:inline-block}
  .cl-steps{counter-reset:s;list-style:none;padding:0;margin:.6rem 0 0}
  .cl-steps li{counter-increment:s;position:relative;padding-left:1.9rem;margin:.55rem 0;font-size:.9rem}
  .cl-steps li::before{content:counter(s);position:absolute;left:0;top:0;width:1.4rem;height:1.4rem;border-radius:50%;background:var(--tv-umber,#3E2B1F);color:#F7EFDC;font-size:.75rem;display:flex;align-items:center;justify-content:center}
  .cl-steps li.done::before{content:'✓';background:var(--tv-sage,#8FBCA8);color:var(--tv-ink,#2A1B12)}
  .cl-msg{font-size:.85rem;margin-top:.6rem}.cl-msg.bad{color:var(--tv-crimson,#991B1B)}.cl-msg.ok{color:#166534}
  .cl-pill{display:inline-block;font-size:.72rem;font-weight:700;border-radius:999px;padding:.15rem .6rem;background:var(--tv-sec,#E3D3AC);color:var(--tv-ink,#3E2B1F)}
  .cl-pill.v{background:var(--tv-sage,#8FBCA8)}.cl-pill.h{background:#F2C98A}
  details.cl-more{margin-top:.6rem}details.cl-more summary{cursor:pointer;font-weight:600;font-size:.85rem;color:var(--tv-link,#92400E)}
  .cl-plan{display:flex;flex-direction:column;gap:.45rem;margin-top:.6rem}
  .cl-tier{border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.7rem;background:var(--tv-card-a,#FFFBF2)}.cl-tier.on{border-color:var(--tv-sage,#8FBCA8);box-shadow:0 0 0 2px rgba(143,188,168,.45)}
  .cl-tier-h{display:flex;align-items:center;gap:.5rem;padding:.55rem .6rem .55rem .75rem}
  .cl-tier-h label{flex:1;display:flex;gap:.55rem;align-items:flex-start;font-size:.92rem;cursor:pointer;min-width:0}.cl-tier-h input{margin-top:.25rem;accent-color:#5E8F79}
  .cl-price{color:var(--tv-link,#92400E);font-weight:700}
  .cl-tog{flex:none;width:30px;height:30px;border-radius:50%;border:1px solid var(--tv-line-strong,#CBB98D);background:var(--tv-sec,#F7EFDC);color:var(--tv-icon,#B45309);font-size:.85rem;cursor:pointer}
  .cl-tog[aria-expanded=true]{background:var(--tv-sage,#8FBCA8);border-color:var(--tv-sage,#8FBCA8);color:#1F3B30;box-shadow:0 0 6px rgba(143,188,168,.7)}
  .cl-tier-f{margin:0;padding:.1rem 1rem .7rem 2.4rem;list-style:disc;font-size:.85rem;color:var(--tv-ink,#3E2B1F)}.cl-tier-f li{margin-top:.2rem}
  /* #322 C3: the 3-step strip (the business card's promise), Who & Where, results, the NAP tip, the help strip */
  .cl-strip{display:flex;gap:.4rem;list-style:none;padding:0;margin:.8rem 0 0}
  .cl-strip li{flex:1;min-width:0;display:flex;align-items:center;gap:.4rem;font-size:.8rem;font-weight:600;background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.45rem .5rem;color:var(--tv-meta,#5C4632)}
  .cl-strip li i{font-style:normal;flex:none;width:1.4rem;height:1.4rem;border-radius:50%;background:var(--tv-umber,#3E2B1F);color:#F7EFDC;display:flex;align-items:center;justify-content:center;font-size:.72rem}
  .cl-strip li.on{border-color:var(--tv-link,#92400E);color:var(--tv-ink,#2A1B12);box-shadow:0 0 0 2px rgba(146,64,14,.18)}.cl-strip li.done i{background:var(--tv-sage,#8FBCA8);color:var(--tv-ink,#2A1B12)}
  .cl-strip .s{display:none}
  @media (max-width:767px){.cl-strip .l{display:none}.cl-strip .s{display:inline}}
  .cl-biz{display:flex;gap:.7rem;align-items:center;background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.7rem;padding:.6rem .75rem;margin-top:.5rem}
  .cl-biz .f{flex:1;min-width:0}.cl-biz .n{font-weight:700;color:var(--tv-link,#92400E);text-decoration:underline}
  .cl-ac{border:1px solid var(--tv-line-strong,#CBB98D);border-top:0;border-radius:0 0 .6rem .6rem;background:var(--tv-card-a,#FFFBF2);margin-top:-.2rem}
  .cl-ac button{display:block;width:100%;text-align:left;padding:.45rem .7rem;font-size:.85rem;border-top:1px solid rgba(203,185,141,.6);background:none;cursor:pointer}
  .cl-coming{display:flex;gap:.5rem;align-items:center;font-size:.82rem;opacity:.6;border:1px dashed var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.45rem .65rem;margin-top:.45rem}
  .cl-tip{background:#EFE3C8;border-radius:.6rem;padding:.5rem .7rem;font-size:.8rem;margin-top:.6rem}
  .cl-tip details summary{display:inline;cursor:pointer;color:var(--tv-link,#92400E);text-decoration:underline}.cl-tip ul{margin:.3rem 0 0 1.1rem;list-style:disc}
  .cl-help{text-align:center;font-size:.8rem;color:var(--tv-meta,#5C4632);border-top:1px solid rgba(203,185,141,.7);margin-top:1.4rem;padding:1rem .5rem}
  .cl-help a{color:var(--tv-link,#92400E);text-decoration:underline}
  .cl-b.w{width:100%;justify-content:center;padding:.65rem 1rem;font-size:.95rem}
  /* #322 C5: fill this in from your website */
  .cl-sitebox{margin-top:.7rem}.cl-siteline{display:flex;gap:.5rem;align-items:stretch}.cl-siteline .cl-in{flex:1;min-width:0}.cl-siteline .cl-b{flex:none}
  .cl-siteout{background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.5rem .6rem;margin-top:.5rem}.cl-siteout[hidden],[data-site-again][hidden]{display:none}
  /* #322 C4: the business card photo */
  .cl-cardbox{margin-top:.6rem}.cl-file{position:absolute;width:1px;height:1px;opacity:0;overflow:hidden}
  .cl-file:focus-visible+p,.cl-cardbox label.cl-b:focus-within{outline:2px solid var(--tv-sage,#8FBCA8)}
  .cl-cardout{display:flex;gap:.6rem;align-items:flex-start;background:var(--tv-card-a,#FFFBF2);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.5rem .6rem;margin-top:.5rem}
  .cl-cardout[hidden],[data-card-coming][hidden]{display:none}.cl-cardout .f{flex:1;min-width:0}.cl-thumb{width:5.5rem;height:3.4rem;object-fit:cover;border-radius:.35rem;border:1px solid rgba(203,185,141,.8);flex:none}
  .cl-cardmsg{font-size:.82rem;line-height:1.35}.cl-cardmsg b{font-weight:700}
  .cl-read{display:block;font-size:.75rem;color:var(--tv-sage-ink,#3E6B55);margin-top:.15rem}
  @media (max-width:767px){.cl-card{border-radius:.5rem}}
</style>
<div class="cl" id="claim" data-csrf="<?= $e($csrf) ?>" data-entity="<?= $biz ? (int) $biz['id'] : 0 ?>"
     data-claim='<?= $e(json_encode($cOut($claim), JSON_UNESCAPED_UNICODE)) ?>' data-missing="<?= $e(implode(',', $missing)) ?>">
  <h1 class="font-serif font-bold text-3xl"><?= $e($pageTitle) ?></h1>
  <?php if ((!empty($_GET['added']) || !empty($_GET['claimed'])) && $myActive && $myActive['status'] !== 'on_hold'): // #322 C3: confirmed, and the next win ?>
  <?= $strip(3) ?>
  <div class="tv-bleed cl-card" style="border-color:var(--tv-sage,#8FBCA8)">
    <?php if (!empty($_GET['added'])): ?>
    <h2><?= $e($biz['name']) ?> is on Traversence.</h2>
    <p class="cl-s mt-1">Your business is live, and you manage it from your business dashboard. Send a verification request below for the ✓.</p>
    <?php else: ?>
    <h2>You manage <?= $e($biz['name']) ?> now.</h2>
    <p class="cl-s mt-1">Your listing shows <span class="cl-pill v">Managed by owner</span>. Changes to its name, address, phone or website go to our team for a quick check first; everything else (description, hours, photos, services) is yours to change now.</p>
    <?php endif; ?>
    <p class="mt-2"><b>Your next win:</b> add your first story, photo or offer.</p>
    <div class="mt-2 flex gap-2 flex-wrap"><a class="cl-b go" href="/listing/businessportal.php?id=<?= (int) $biz['id'] ?>">Add a story, photo or offer</a><a class="cl-b" href="/listing/view.php?id=<?= (int) $biz['id'] ?>">See your listing</a></div>
  </div>
  <?php endif; ?>
  <?php if ($biz): ?>
    <p class="cl-s mt-1"><span class="font-semibold"><?= $e($biz['name']) ?></span><?= $biz['city'] ? ', ' . $e($biz['city']) . ($biz['state'] ? ', ' . $e($biz['state']) : '') : '' ?>
      · <a class="underline text-[color:var(--tv-link)]" href="/listing/view.php?id=<?= (int) $biz['id'] ?>">See the listing</a></p>
  <?php endif; ?>

<?php if (!$ready): ?>
  <div class="tv-bleed cl-card"><p class="cl-s">Claiming isn't switched on yet. Please check back soon.</p></div>

<?php elseif ($view === 'gate'): // #322 C3, Phase 0: Who & Where; Phase 1's results are drawn by js/claim-gate.js ?>
  <p class="cl-s mt-1">Let's check if your business is already on Traversence.</p>
  <form class="tv-bleed cl-card" id="cl-gate" autocomplete="off">
    <label class="cl-lb" for="g-name">Who · Business name</label>
    <input class="cl-in" id="g-name" name="name" required maxlength="120" data-spell value="<?= $e((string) ($gk['name'] ?? '')) ?>" aria-controls="g-ac">
    <div class="cl-ac" id="g-ac" hidden></div>
    <label class="cl-lb" for="g-town">Where · Town, state or ZIP</label>
    <div style="display:grid;grid-template-columns:1fr 5rem;gap:.5rem">
      <input class="cl-in" id="g-town" name="town" required maxlength="80" aria-label="Town or city, or a 5-digit ZIP code" aria-describedby="g-place" value="<?= $e((string) ($gk['town'] ?? $near)) ?>">
      <input class="cl-in" id="g-state" name="state" maxlength="2" aria-label="State" style="text-transform:uppercase" value="<?= $e((string) ($gk['state'] ?? 'AZ')) ?>">
    </div>
    <p class="cl-m mt-1" id="g-place" data-zip-place hidden></p><?php /* #322 C3b: a ZIP's town, "85936 · Saint Johns, AZ" (js/claim-gate.js) */ ?>
    <button class="cl-b go w mt-3" type="submit">Find My Business</button>
    <p class="cl-msg" role="status"></p>
    <p class="mt-2" style="text-align:center"><a class="cl-s underline text-[color:var(--tv-link)]" href="/claim.php?new=1#suggest">Not the owner? Suggest a business instead</a></p>
  </form>
  <div id="cl-found" aria-live="polite"></div>
  <p class="cl-m mt-3" style="text-align:center;font-style:italic">Building connections &amp; commerce to grow local economies.</p>

<?php elseif ($view === 'missing'): ?>
  <div class="tv-bleed cl-card"><p class="cl-s">That listing wasn't found. You can <a class="underline" href="/claim.php?new=1">add your business</a> instead.</p></div>

<?php elseif ($view === 'add'): ?>
  <?php $kinds = AddBusiness::KINDS; $miss = $me ? Claims::missing($pdo, $uid) : []; ?>
  <p class="cl-s mt-1">Your business on Traversence in a few minutes, website or not. It goes live as soon as you confirm a code we email you, and you manage it from your phone<?= $near !== '' ? '. Adding near <b>' . $e($near) . '</b>' : '' ?>.</p>
  <?php if ($me && in_array('email', $miss, true)): ?>
  <div class="tv-bleed cl-card" id="cl-email"><h2>First, confirm your email</h2>
    <p class="cl-s mt-1">We sent a link to <b><?= $e($me['email']) ?></b> when you joined. Open it, then come back here; what you type below is kept.</p>
    <div class="mt-2"><button class="cl-b" type="button" data-resend>Send the link again</button></div><p class="cl-msg" role="status"></p></div>
  <?php endif; ?>
  <?php if ($gk && !empty($_GET['from'])): ?><p class="cl-chk" data-tv-status="info" data-tv-label="New:"><?= $e($gk['name']) ?> in <?= $e($gk['town']) ?>, <?= $e($gk['state']) ?> isn't listed yet. Let's get you live in 2 minutes. <a class="underline" href="/claim.php">Search again</a></p><?php endif; ?>
  <?= $strip(1) ?>
  <form class="tv-bleed cl-card" id="cl-new" data-signed="<?= $me ? '1' : '0' ?>" data-next="<?= $e($here) ?>" autocomplete="on">
    <h2>Your business</h2>
    <?= $cardBox('add', 0, 'cc-add') ?>
    <?= $siteBox('add', 0, 'cs-add') ?>
    <label class="cl-lb" for="n-name">Business name</label><input class="cl-in" id="n-name" name="name" required maxlength="120" data-spell value="<?= $e($pf['name'] ?? '') ?>">
    <p class="cl-m mt-1" data-name-tip hidden>Tip: businesses do best with the name on their sign. Put what you do in the categories (+) and What you offer below: that's where people's searches find you.</p>
    <?php $catsOn = ListingCategories::ready($pdo); ?>
    <div<?= $catsOn ? ' data-cat-more data-max="' . ListingCategories::MAX . '"' : '' ?>>
    <label class="cl-lb" for="n-kind">What it is</label>
    <div class="tv-cat-line"><select class="cl-in" id="n-kind" name="kind"><option value="">Choose…</option>
      <?php foreach ($kinds as $k => [$label]): ?><option value="<?= $e($k) ?>"><?= $e($label) ?></option><?php endforeach; ?></select><?= $catsOn ? tv_cat_add_button() : '' ?></div>
    <?php if ($catsOn): ?><?= tv_cat_more_rows(IntakeStager::leafCategories($pdo), [], 'cl-in') ?>
    <p class="cl-m mt-1">Tap + to pick the exact kind of business (Movie theater, Bakery…) and up to <?= ListingCategories::MAX ?> in all: people find you under each one. The first exact one becomes your main category.</p><?php endif; ?>
    </div>
    <div style="display:grid;grid-template-columns:1fr 5rem;gap:.5rem">
      <div><label class="cl-lb" for="n-town">Town (or nearest)</label><input class="cl-in" id="n-town" name="town" required maxlength="80" value="<?= $e($near !== '' ? $near : ($pf['town'] ?? '')) ?>"></div>
      <div><label class="cl-lb" for="n-state">State</label><input class="cl-in" id="n-state" name="state" maxlength="2" value="<?= $e(($pf['state'] ?? '') !== '' ? strtoupper($pf['state']) : 'AZ') ?>" style="text-transform:uppercase"></div>
    </div>
    <label class="cl-lb" for="n-phone">Business phone · a cell is fine</label><input class="cl-in" id="n-phone" name="phone" required inputmode="tel" maxlength="20" placeholder="A cell is fine" value="<?= $e($pf['phone'] ?? '') ?>">
    <label class="cl-lb" for="n-email">Business email</label><input class="cl-in" id="n-email" name="email" type="email" required maxlength="160" autocomplete="email" value="<?= $e((string) ($me['email'] ?? ($pf['email'] ?? ''))) ?>">
    <?php if ($me): ?><p class="cl-m mt-1">Where we can reach the business. Yours is filled in: change it if the business has its own. It isn't shown on your listing.</p>
    <?php else: ?><p class="cl-m mt-1">Private: never shown on your listing. Your activation code goes here, and any address works (Gmail and Yahoo too).</p><?php endif; ?>
    <label class="cl-lb" for="n-addr">Street address</label><input class="cl-in" id="n-addr" name="address" maxlength="160" placeholder="Or use the pin below if there isn't one" value="<?= $e($pf['address'] ?? '') ?>">
    <div class="mt-2 flex gap-2 flex-wrap items-center"><button class="cl-b" type="button" data-here><?= tv_icon('pin', 'tv-ei') ?> Use where I am now</button><span class="cl-m" data-pin></span></div>
    <p class="cl-m mt-1">Only used to set your first map pin if you don't have a street address.</p>
    <input type="hidden" name="point">
    <div class="cl-tip"><b>Pro tip: match your Name, Address &amp; Phone (NAP).</b> Use exactly the business name, street address and phone you show on Google, Facebook or your business card. Search engines use matching details to check you're real and rank you higher locally.
      <details><summary>Why does this matter?</summary><ul>
        <li><b>Builds trust with Google and AI search:</b> the same details everywhere show your business is real and active.</li>
        <li><b>Helps customers actually reach you:</b> no dead numbers or conflicting addresses when someone's ready to call or drive over.</li>
        <li><b>Protects against duplicates:</b> one name, town and phone keeps your reviews and standing in one place.</li></ul></details></div>
    <details class="cl-more"><summary>Add hours, website, Facebook &amp; what you offer (optional)</summary>
      <label class="cl-lb" for="n-fb">Facebook page</label><input class="cl-in" id="n-fb" name="facebook" maxlength="300" inputmode="url" placeholder="facebook.com/yourbusiness">
      <label class="cl-lb" for="n-web">Website</label><input class="cl-in" id="n-web" name="website" maxlength="300" inputmode="url">
      <label class="cl-lb" for="n-hours">Hours</label><input class="cl-in" id="n-hours" name="hours" maxlength="300" placeholder="Mon–Fri 8–5, Sat 9–1">
      <label class="cl-lb" for="n-offers">What you offer</label><textarea class="cl-in" id="n-offers" name="offers" rows="3" maxlength="1000" data-spell></textarea>
      <p class="cl-m mt-2">Photos: add them from your listing as soon as it's live.</p>
    </details>
    <?php if ($me && in_array('phone', $miss, true)): ?>
    <label class="cl-lb" for="n-me">Your phone</label><input class="cl-in" id="n-me" name="account_phone" required inputmode="tel" maxlength="20">
    <p class="cl-m mt-1">Private: saved to your account, and only our staff see it, so we can reach you about your listing.</p>
    <?php endif; if ($me && in_array('verification', $miss, true)): ?>
    <p class="cl-chk" data-tv-status="info" data-tv-label="First:">Confirm your email: open the link we sent you, or send it again from <a class="underline" href="/login.php">Sign in</a>.</p>
    <?php endif; if ($me && in_array('age', $miss, true)): ?>
    <label class="cl-chk"><input type="checkbox" name="age" required> <span>I'm 18 or older.</span></label>
    <?php endif; ?>
    <?php if ($me): ?>
    <div class="mt-3"><button class="cl-b go" type="submit">Email me a code</button></div>
    <?php else: ?>
    <hr style="border:0;border-top:1px solid rgba(203,185,141,.7);margin:1rem 0 .4rem">
    <h2>Confirm it's you</h2>
    <?= $guestStep('add', false) ?>
    <p class="cl-m mt-2">Have an account already? <a class="underline" href="/login.php?next=<?= $e(urlencode($here)) ?>">Sign in</a> instead: what you've typed is kept.</p>
    <?php endif; ?>
    <div data-dups hidden class="mt-3"></div>
    <div data-code hidden class="mt-3">
      <label class="cl-lb" for="n-code">The 6-digit code from your email</label>
      <input class="cl-in" id="n-code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code">
      <div class="mt-2"><button class="cl-b go" type="button" data-golive>Confirm and go live</button></div>
    </div>
    <p class="cl-msg" role="status"></p>
  </form>
  <details class="tv-bleed cl-card cl-more" id="suggest" style="margin-top:.8rem"><summary>Not your business? Tell us about it instead</summary>
  <form id="cl-add" data-kind="missing" class="mt-2">
    <p class="cl-s">We check it and add it, and email you when it's on the site.</p>
    <label class="cl-lb" for="a-name">Business name</label><input class="cl-in" id="a-name" name="name" required maxlength="160" data-spell>
    <label class="cl-lb" for="a-what">What it is</label><input class="cl-in" id="a-what" name="what" maxlength="160" data-spell placeholder="Hardware store, diner, outfitter…">
    <label class="cl-lb" for="a-addr">Street address and town</label><input class="cl-in" id="a-addr" name="address" maxlength="160" value="<?= $e($near) ?>">
    <label class="cl-lb" for="a-phone">Phone</label><input class="cl-in" id="a-phone" name="phone" inputmode="tel" maxlength="20">
    <label class="cl-lb" for="a-web">Website or Facebook page</label><input class="cl-in" id="a-web" name="website" maxlength="160" placeholder="optional">
    <label class="cl-lb" for="a-note">Anything else</label><textarea class="cl-in" id="a-note" name="note" rows="2" maxlength="600" data-spell></textarea>
    <input type="text" name="hp" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
    <div class="mt-3"><button class="cl-b" type="submit">Send</button></div>
    <p class="cl-msg" role="status"></p>
  </form></details>

<?php elseif ($view === 'contribute'): ?>
  <?php if ($notBiz !== ''): ?><p data-tv-status="info" data-tv-label="Nothing to claim:"><?= $e($notBiz) ?> You can still tell us what's wrong or missing (its pickup times, a moved box).</p><?php endif; ?>
  <p class="cl-s mt-1">Share what you know, such as a phone number, hours or what they do. Anyone can suggest details<?= $notBiz !== '' ? '; our team checks them' : '; the owner confirms them when they claim the listing' ?>.</p>
  <form class="tv-bleed cl-card" id="cl-add" data-kind="fix">
    <label class="cl-lb" for="a-phone">Phone</label><input class="cl-in" id="a-phone" name="phone" inputmode="tel" maxlength="20">
    <label class="cl-lb" for="a-web">Website</label><input class="cl-in" id="a-web" name="website" maxlength="160" placeholder="optional">
    <label class="cl-lb" for="a-hours">Hours</label><input class="cl-in" id="a-hours" name="hours" maxlength="160" placeholder="optional">
    <label class="cl-lb" for="a-note">Anything else</label><textarea class="cl-in" id="a-note" name="note" rows="2" maxlength="600" data-spell></textarea>
    <input type="text" name="hp" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
    <div class="mt-3"><button class="cl-b go" type="submit">Send</button></div>
    <p class="cl-msg" role="status"></p>
  </form>

<?php elseif (!$me && $view === 'claim'): // #322 C3: no sign-in wall; the code at the end signs in or makes the account ?>
  <?= $strip(1) ?>
  <?php if ($kind === 'public'): ?><p class="cl-chk" data-tv-status="info" data-tv-label="Who runs it:"><?= $agency ? 'Run by ' . $e($agency['chain']) . '. Not the right agency? Say which one below; our team checks it.' : 'Say which agency runs it below (optional): our team checks it and links it.' ?></p><?php endif; ?>
  <form class="tv-bleed cl-card" id="cl-guest" data-entity="<?= (int) $biz['id'] ?>" autocomplete="on">
    <h2>Confirm details</h2>
    <div class="cl-biz"><div class="f"><span class="n"><?= $e($biz['name']) ?></span> <span class="cl-pill">No owner yet</span>
      <div class="cl-m"><?= $e(trim(($biz['city'] ?? '') . (($biz['state'] ?? '') !== '' ? ', ' . $biz['state'] : '') . (($biz['address'] ?? '') !== '' ? ' · ' . $biz['address'] : ''))) ?></div></div></div>
    <p class="cl-m mt-2">Something wrong on it? Once you've claimed it, change it from your business dashboard: its name, address, phone and website go to our team for a quick check first.</p>
    <?= $cardBox('claim', (int) $biz['id'], 'cc-claim') ?>
    <?= $siteBox('claim', (int) $biz['id'], 'cs-claim') ?>
    <label class="cl-lb" for="gc-role">Your role with <?= $e($kw['yours']) ?></label>
    <select class="cl-in" id="gc-role" name="role"><?php foreach (Claims::KIND_ROLES[$kind] as $r): ?><option><?= $e($r) ?></option><?php endforeach; ?></select>
    <?php if ($kind === 'public'): ?><label class="cl-lb" for="gc-agency"><?= $agency ? 'A different agency? (optional)' : 'Which agency runs it? (optional)' ?></label>
    <input class="cl-in" id="gc-agency" name="agency" maxlength="120" data-spell placeholder="For example, Arizona State Parks &amp; Trails"><?php endif; ?>
    <label class="cl-lb" for="gc-phone">The phone you'll text from to get verified</label>
    <input class="cl-in" id="gc-phone" name="phone" inputmode="tel" maxlength="20" placeholder="Your cell is fine" value="<?= $e(Claims::fmtPhone(Claims::phone10($biz['phone'] ?? ''))) ?>">
    <hr style="border:0;border-top:1px solid rgba(203,185,141,.7);margin:1rem 0 .4rem">
    <h2>Confirm it's you</h2>
    <?= $guestStep('claim', true) ?>
    <p class="cl-msg" role="status"></p>
    <p class="cl-m mt-2">Have an account already? <a class="underline" href="/login.php?next=<?= $e(urlencode($here)) ?>">Sign in</a> instead.</p>
  </form>

<?php elseif (!$me && ($view === 'taken' || $view === 'nation')): // #322 C3: Request access, the same last step ?>
  <form class="tv-bleed cl-card" id="cl-guest" data-entity="<?= (int) $biz['id'] ?>" autocomplete="on">
    <span class="cl-pill h"><?= $view === 'nation' ? 'A request for our team' : 'Managed by an owner' ?></span>
    <p class="cl-s mt-2"><?= $view === 'nation' ? 'This place is on a nation\'s land, and the nation decides who speaks for it. Your request comes to our team, who check with the nation before anything changes.'
      : 'This listing is already managed by an owner. If you run it too, ask for access: your request is saved and our team checks with the current owner. Nothing changes on the listing until then.' ?></p>
    <label class="cl-lb" for="gh-role">Your role with <?= $e($kw['yours']) ?></label>
    <input class="cl-in" id="gh-role" name="role" maxlength="80" placeholder="Owner, manager…" data-spell>
    <label class="cl-lb" for="gh-phone">Phone</label><input class="cl-in" id="gh-phone" name="phone" inputmode="tel" maxlength="20">
    <label class="cl-lb" for="gh-note">Note for our team (optional)</label><textarea class="cl-in" id="gh-note" name="note" rows="3" maxlength="1000" data-spell></textarea>
    <?= $guestStep('hold', true) ?>
    <p class="cl-msg" role="status"></p>
    <p class="cl-m mt-2">Rather talk to someone? <a class="underline" href="mailto:support@traversence.com?subject=<?= $e(rawurlencode('Access to ' . $biz['name'])) ?>">Email our team</a><?php if ($holding && $holding['status'] === 'verified'): ?> · think the owner is wrong? <a class="underline" href="/claim.php?listing=<?= (int) $biz['id'] ?>&dispute=1">Question it</a><?php endif; ?> · <a class="underline" href="/claim.php">Search again</a></p>
  </form>

<?php elseif (!$me): ?>
  <div class="tv-bleed cl-card">
    <h2>Sign in to claim</h2>
    <p class="cl-s mt-1">Claiming takes a few minutes: an email code, then a quick text. You'll need a Traversence account (18 or older).</p>
    <div class="flex gap-2 flex-wrap mt-3">
      <a class="cl-b go" href="/login.php?next=<?= $e(urlencode($here)) ?>">Sign in</a>
      <a class="cl-b" href="/register.php?next=<?= $e(urlencode($here)) ?>">Create an account</a>
    </div>
  </div>

<?php elseif ($view === 'claim'): ?>
  <?= $strip(1) ?>
  <ol class="tv-bleed cl-steps cl-card" aria-label="How claiming works">
    <li><b>Confirm by email.</b> We send a code to <?= $e($me['email']) ?>. You can then edit your description, hours, services and photos.</li>
    <li><b>Get verified.</b> One tap sends us a verification request (or text your claim's code). Once we confirm, your name, phone, address and website open up, and the listing shows ✓ Verified.</li>
    <li><b><?= $kind === 'business' ? 'Choose a plan.' : 'Your plan.' ?></b> <?= $kind === 'business' ? 'Free, or a paid plan (free trial for now).' : 'Free. Plans for agencies and nonprofits are coming; until then, everything a claimed listing gets on Free is yours.' ?></li>
  </ol>
  <?php if ($kind === 'public'): // who runs it: its Nexus (decisions/0054), never typed in as its name ?>
  <div class="tv-bleed cl-card"><h2>Who runs it</h2>
    <?php if ($agency): ?><p class="cl-s mt-1">Run by <b><?= $e($agency['chain']) ?></b>. Your claim covers this place. Not the right agency? Say which one below; our team checks it.</p>
    <?php else: ?><p class="cl-s mt-1">We don't know yet which agency runs it. Say which one below (optional): our team checks it and links it.</p><?php endif; ?>
    <p class="cl-chk mt-2" data-tv-status="info" data-tv-label="Coming:">Claiming for the whole agency, every place it runs, in one go. For now, claim each place you look after.</p></div>
  <?php endif; ?>
  <form class="tv-bleed cl-card" id="cl-start">
    <h2>Step 1: email code</h2>
    <?= $cardBox('claim', (int) $biz['id'], 'cc-start') ?>
    <?= $siteBox('claim', (int) $biz['id'], 'cs-start') ?>
    <label class="cl-lb" for="c-role">Your role with <?= $e($kw['yours']) ?></label>
    <select class="cl-in" id="c-role" name="role"><?php foreach (Claims::KIND_ROLES[$kind] as $r): ?><option><?= $e($r) ?></option><?php endforeach; ?></select>
    <?php if ($kind === 'public'): ?><label class="cl-lb" for="c-agency"><?= $agency ? 'A different agency? (optional)' : 'Which agency runs it? (optional)' ?></label>
    <input class="cl-in" id="c-agency" name="agency" maxlength="120" data-spell placeholder="For example, Arizona State Parks &amp; Trails"><?php endif; ?>
    <label class="cl-lb" for="c-phone">The phone you'll text from</label>
    <input class="cl-in" id="c-phone" name="phone" inputmode="tel" maxlength="20" placeholder="Your cell is fine" value="<?= $e(Claims::fmtPhone(Claims::phone10($biz['phone'] ?? ''))) ?>">
    <?php if (in_array('email', $missing, true)): ?>
    <p class="cl-s mt-2" id="cl-email"><b>First, confirm your email.</b> Open the link we sent to <?= $e($me['email']) ?> when you joined, then come back.
      <button class="cl-b mt-1" type="button" data-resend>Send the link again</button></p>
    <?php endif; if (in_array('phone', $missing, true)): ?>
    <label class="cl-lb" for="c-me">Your phone (private: saved to your account, only our staff see it)</label>
    <input class="cl-in" id="c-me" name="account_phone" required inputmode="tel" maxlength="20">
    <?php endif; if (in_array('verification', $missing, true)): ?>
    <p class="cl-chk" data-tv-status="info" data-tv-label="First:">Confirm your email: open the link we sent you, or send it again from <a class="underline" href="/login.php">Sign in</a>.</p>
    <?php endif; if (in_array('age', $missing, true)): ?>
    <label class="cl-chk"><input type="checkbox" name="age" required> <span>I'm 18 or older.</span></label>
    <?php endif; ?>
    <div class="mt-3"><button class="cl-b go" type="submit">Email me a code</button></div>
    <div id="cl-code" hidden>
      <label class="cl-lb" for="c-code">The 6-digit code from your email</label>
      <input class="cl-in" id="c-code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code">
      <div class="mt-3"><button class="cl-b go" type="button" id="cl-confirm">Confirm</button></div>
    </div>
    <p class="cl-msg" role="status"></p>
  </form>

<?php elseif ($view === 'taken' || $view === 'held' || $view === 'nation'): ?>
  <div class="tv-bleed cl-card">
    <span class="cl-pill h"><?= $view === 'nation' ? 'A request for our team' : 'Claim Request On Hold' ?></span>
    <?php if ($view === 'nation'): ?>
    <p class="cl-s mt-2">This place is on a nation's land, and the nation decides who speaks for it. Until the nation's own tools are ready, your request comes to our team, who check with the nation before anything changes. Leave a way to reach you and your role.</p>
    <?php else: ?>
    <p class="cl-s mt-2"><?= $view === 'held' ? 'Your request is saved.' : 'Another claim for this listing is in progress.' ?>
      Only one claim goes ahead at a time, so your request is on hold, not turned down. An admin has been told and will be in touch. Leave a way to reach you, and anything that shows <?= $e($kw['yours']) ?> runs it.</p>
    <?php endif; ?>
    <?php $hd = $myActive ? Claims::detailsOf($myActive) : []; ?>
    <form id="cl-hold">
      <label class="cl-lb" for="h-role">Your role with <?= $e($kw['yours']) ?></label>
      <input class="cl-in" id="h-role" name="role" maxlength="80" value="<?= $e($hd['role'] ?? ($myActive['role_note'] ?? '')) ?>" placeholder="Owner, manager…">
      <label class="cl-lb" for="h-phone">Phone</label>
      <input class="cl-in" id="h-phone" name="phone" inputmode="tel" maxlength="20" value="<?= $e(Claims::fmtPhone((string) ($hd['phone'] ?? ''))) ?>">
      <label class="cl-lb" for="h-note">Note for the admin</label>
      <textarea class="cl-in" id="h-note" name="note" rows="3" maxlength="1000"><?= $e($hd['note'] ?? '') ?></textarea>
      <?php if (in_array('verification', $missing, true)): ?>
      <p class="cl-chk" data-tv-status="info" data-tv-label="First:">Confirm your email: open the link we sent you, or send it again from <a class="underline" href="/login.php">Sign in</a>.</p>
      <?php endif; if (in_array('age', $missing, true)): ?>
      <label class="cl-chk"><input type="checkbox" name="age" required> <span>I'm 18 or older.</span></label>
      <?php endif; ?>
      <div class="mt-3 flex gap-2 flex-wrap"><button class="cl-b go" type="submit"><?= $view === 'held' ? 'Update my request' : 'Save my request' ?></button>
        <?php if ($view === 'held'): ?><button class="cl-b" type="button" data-withdraw>Withdraw it</button><?php endif; ?></div>
      <p class="cl-msg" role="status"></p>
    </form>
    <?php if ($view === 'held' && $myActive): ?>
    <details class="cl-more"><summary>Add a document</summary>
      <form class="cl-doc mt-2"><p class="cl-m">A business license, utility bill, lease, photos of the location or back office, or a brochure. PDF, JPG or PNG, up to 25 MB. Only admins see it, and it's deleted as soon as your claim is decided.</p>
        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required class="mt-2 text-sm"> <button class="cl-b mt-2" type="submit">Send</button><p class="cl-msg" role="status"></p></form>
    </details>
    <?php endif; ?>
    <?php if ($holding && $holding['status'] === 'verified'): ?>
      <p class="cl-m mt-3">This listing has a verified owner. If you believe that's wrong, you can <a class="underline" href="/claim.php?listing=<?= (int) $biz['id'] ?>&dispute=1">question it</a>.</p>
    <?php endif; ?>
  </div>

<?php elseif ($view === 'dispute'): ?>
  <?php if (!$holding): ?>
  <div class="tv-bleed cl-card"><p class="cl-s">This listing has no owner yet, so there's nothing to question. You can <a class="underline" href="/claim.php?listing=<?= (int) $biz['id'] ?>">claim it</a>.</p></div>
  <?php else: ?>
  <form class="tv-bleed cl-card" id="cl-dispute">
    <p class="cl-s">If you own or run this business and someone else holds the listing, tell us. The owner is told and has a chance to answer; an admin decides. Nothing changes on the listing until then.</p>
    <label class="cl-lb" for="d-reason">Why you believe the listing is yours</label>
    <textarea class="cl-in" id="d-reason" name="reason" rows="4" maxlength="4000" required></textarea>
    <label class="cl-lb" for="d-file">Proof (optional): a license, bill, lease or photos</label>
    <input type="file" id="d-file" name="file" accept=".pdf,.jpg,.jpeg,.png" class="text-sm">
    <?php if (in_array('verification', $missing, true)): ?>
    <p class="cl-chk" data-tv-status="info" data-tv-label="First:">Confirm your email: open the link we sent you, or send it again from <a class="underline" href="/login.php">Sign in</a>.</p>
    <?php endif; if (in_array('age', $missing, true)): ?>
    <label class="cl-chk"><input type="checkbox" name="age" value="1" required> <span>I'm 18 or older.</span></label>
    <?php endif; ?>
    <div class="mt-3"><button class="cl-b go" type="submit">Send to an admin</button></div>
    <p class="cl-msg" role="status"></p>
  </form>
  <?php endif; ?>

<?php endif; ?>

  <!-- Step 2 and after: drawn by js/claim.js once a claim is Managed (or shown straight away for your own claim) -->
  <div id="cl-mine" <?= $view === 'mine' ? '' : 'hidden' ?>></div>
  <?php // #322 C3: the one help strip (Jason's own number as a public help contact, never the Verify number: 0070 §3 note) ?>
  <p class="cl-help">Free to claim • No website needed • Prefer personal setup? Text/call Jason at <a href="tel:+16027083795">602-708-3795</a> or email <a href="mailto:support@traversence.com">support@traversence.com</a></p>
</div>
<script src="/js/cat-more.js?v=<?= (int) @filemtime(__DIR__ . '/js/cat-more.js') ?>"></script>
<script src="/js/claim.js?v=<?= (int) @filemtime(__DIR__ . '/js/claim.js') ?>" defer></script>
<script src="/js/claim-gate.js?v=<?= (int) @filemtime(__DIR__ . '/js/claim-gate.js') ?>" defer></script>
<script src="/js/claim-card.js?v=<?= (int) @filemtime(__DIR__ . '/js/claim-card.js') ?>" defer></script>
<script src="/js/claim-site.js?v=<?= (int) @filemtime(__DIR__ . '/js/claim-site.js') ?>" defer></script>
<?php tv_page_end();
