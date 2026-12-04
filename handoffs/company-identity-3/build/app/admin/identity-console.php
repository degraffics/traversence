<?php
// app/admin/identity-console.php — System Configuration → Company identity (/admin/config/identity; Work-queue #218,
// "Traversence's identity: TRVGO LLC entity facts and the sealed EIN"; app/lib/CompanyIdentity.php). In order:
//   * the legal identity as Settings holds it (decisions/0142 §1, EnvSettings LEGAL_*), read here, edited in Settings
//     (it opens in a panel, R14);
//   * the EIN: on record or not, its last 4, who entered it and when; what works now and what waits for the IRS (TIN
//     matching from about Dec 17); the Founder's box to enter or replace it (a password box with Show/Hide, R30) and Put
//     back after a replace (R23); Show full number for the Founder and the CFO's role, hidden again after a minute;
//   * the CP 575, added or replaced through the one uploader (target company_doc, R31) and opened by the same people;
//   * the log: every entry, replace, put-back, full view and document opened, with who and when (R27).
// The number itself is never written into this page: Show asks /admin/api/config/identity (action reveal), which logs
// the view first. Everyone else sees why a button is greyed (R14).
declare(strict_types=1);

/** System Configuration → Company identity. */
function tv_admin_mod_identity(PDO $pdo): string
{
    require_once __DIR__ . '/../lib/CompanyIdentity.php';
    $e = 'tv_w_e';
    [$see, $seeWhy] = Access::can(CompanyIdentity::VIEW[0], CompanyIdentity::VIEW[1]);
    if (!$see) return '<div class="ak-card tv-bleed"><p data-tv-keep data-tv-status="info" data-tv-label="Company identity:">' . $e($seeWhy) . '. The company\'s identity and tax records are open to the CFO\'s lane (Finance) and the Founder.</p>'
        . '<p class="ak-note">To see it, ask the Founder or an Executive to give your login Finance, or to widen <b>' . $e(CompanyIdentity::VIEW[0]) . '</b> in <a class="underline" href="/admin/config/permissions">System Configuration → Permissions</a>.</p></div>';
    $csrf = (string) ($_SESSION['csrf_token'] ?? '');
    $uid = (int) (Auth::currentUserId() ?? 0);
    $who = trim((string) (Access::staff()['name'] ?? ''));
    if ($who === '' && $uid) { try { $st = $pdo->prepare('SELECT display_name FROM users WHERE id = ?'); $st->execute([$uid]); $who = (string) ($st->fetchColumn() ?: ''); } catch (Throwable $x) {} }
    [$maySet, $setWhy] = CompanyIdentity::maySet();
    [$mayFull, $fullWhy] = CompanyIdentity::mayFull();

    // the Founder enters, replaces or puts back the EIN (posted here, answered here)
    $flash = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['ci_do'])) {
        try {
            if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('This page had expired. Try again.');
            $tz = (string) ($_POST['tz'] ?? '');
            if ($_POST['ci_do'] === 'set') $msg = CompanyIdentity::setEin($pdo, (string) ($_POST['ein'] ?? ''), $uid, $who, $tz);
            elseif ($_POST['ci_do'] === 'putback') $msg = CompanyIdentity::putBack($pdo, $uid, $who, $tz);
            else throw new RuntimeException('That isn\'t something this page does.');
            $flash = '<p data-tv-flash="ok">' . $e($msg) . '</p>';
        } catch (Throwable $x) {
            $flash = '<p data-tv-flash="error">' . $e($x instanceof RuntimeException || $x instanceof InvalidArgumentException ? $x->getMessage() : 'That didn\'t save: try again.') . '</p>';
            if (!($x instanceof RuntimeException) && !($x instanceof InvalidArgumentException)) error_log('company identity: ' . $x->getMessage());
        }
        unset($_POST['ein']);
    }

    $ein = CompanyIdentity::ein($pdo);
    $doc = CompanyIdentity::doc($pdo);
    $time = fn (string $at, string $tz) => $at !== '' ? '<time datetime="' . $e(gmdate('c', (int) strtotime($at . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, Y g:i A', (int) strtotime($at . ' UTC'))) . ' UTC</time>' : '';
    $form = function (string $do, string $inner, string $label, string $cls, bool $ok, string $why, string $confirm = '') use ($csrf, $e) {
        return '<form method="post" class="ci-f"' . ($confirm !== '' && $ok ? ' data-confirm="' . $e($confirm) . '"' : '') . '><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="ci_do" value="' . $e($do) . '"><input type="hidden" name="tz" value="" data-tz>'
            . $inner . '<button class="' . $cls . '" type="submit"' . ($ok ? '' : ' disabled title="' . $e($why) . '"') . '>' . $e($label) . '</button></form>';
    };

    $h = '<style>.ci-f{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin:.5rem 0 0}.ci-f .tvpw,.ci-f .ak-in{flex:1 1 12rem;max-width:22rem}'
        . '.ci-dl{display:grid;grid-template-columns:minmax(8rem,max-content) 1fr;gap:.25rem .9rem;margin:.3rem 0;font-size:.92rem}.ci-dl dt{color:var(--tv-meta);font-weight:700}.ci-dl dd{margin:0;overflow-wrap:anywhere}'
        . '.ci-num{font:700 1.25rem/1.2 ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.04em}.ci-shown{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin:.5rem 0 0}.ci-src{font-size:.8rem;color:var(--tv-meta)}.ci-shown [hidden]{display:none!important}'
        . '.ci-log{list-style:none;margin:.3rem 0 0;padding:0;font-size:.86rem}.ci-log li{padding:.3rem 0;border-top:1px solid var(--tv-line)}'
        . '@media (max-width:600px){.ci-dl{grid-template-columns:1fr;gap:0}.ci-dl dd{margin:0 0 .45rem}.ci-f .tvpw,.ci-f .ak-in{max-width:100%;flex-basis:100%}}</style>';
    $h .= $flash;

    // 1. the legal identity, as Settings holds it (0142 §1)
    $v = fn (string $k, string $dflt) => ($x = trim((string) (getenv($k) ?: ''))) !== '' ? $e($x) : $e($dflt) . ' <span class="ci-src">(not set; the default)</span>';
    $h .= '<div class="ak-card tv-bleed"><h3 style="margin:0 0 .2rem">Legal identity</h3><p class="ak-note" style="margin:0">What the Terms, Privacy Policy and Seller Agreement say about us (decisions/0142 §1). It\'s kept in Settings; change it there.</p>'
        . '<dl class="ci-dl"><dt>Legal name</dt><dd>' . $v('LEGAL_NAME', 'Traversence.com') . '</dd><dt>Address</dt><dd>' . $v('LEGAL_ADDRESS', 'PO Box 3570, Saint Johns, AZ 85936') . '</dd>'
        . '<dt>Contact email</dt><dd>' . $v('LEGAL_EMAIL', 'support@traversence.com') . '</dd><dt>Governing law</dt><dd>' . $v('LEGAL_STATE', 'Arizona') . '</dd><dt>Disputes go to</dt><dd>' . $v('LEGAL_COUNTY', 'Apache County') . '</dd></dl>'
        . '<p class="ci-f"><a class="ak-b" href="/admin/config/settings" data-peek-frame>Edit in Settings</a></p></div>';

    // 2. the EIN
    [$tTone, $tWords] = CompanyIdentity::tinLine();
    $h .= '<h2 class="ak-h" id="ci-ein">Employer Identification Number (EIN)</h2><div class="ak-card tv-bleed">';
    $h .= $ein['set']
        ? '<p data-tv-keep data-tv-status="ok" data-tv-label="On record:">The EIN ending ' . $e($ein['last4']) . ' is sealed. Entered by ' . $e($ein['who'] ?: 'the Founder') . ', ' . $time($ein['at'], $ein['tz']) . '.</p>'
          . '<p data-tv-keep data-tv-status="' . $tTone . '" data-tv-label="' . ($tTone === 'ok' ? 'Ready:' : 'Until about Dec 17:') . '">' . $e($tWords) . '</p>'
        : '<p data-tv-keep data-tv-status="info" data-tv-label="Not on record yet:">' . ($maySet ? 'Type it below from the IRS\'s letter (CP 575). It\'s sealed as you save it; after that only its last 4 show.' : 'The Founder enters it here from the IRS\'s letter (CP 575). Until then nothing that needs it (QuickBooks, Stripe, Square, 1099s) can use it.') . '</p>';
    // Show full number: the Founder and the CFO's role; the number comes from the endpoint, never this page
    if ($ein['set']) {
        $h .= '<div class="ci-shown"><button type="button" class="ak-b go" data-ci-show' . ($mayFull ? '' : ' disabled title="' . $e($fullWhy) . '"') . '>Show full number</button>'
            . '<span class="ci-num" data-ci-num hidden aria-live="polite"></span><button type="button" class="ak-b" data-ci-hide hidden>Hide</button><span class="ci-src" data-ci-left></span></div>'
            . '<p class="ak-note">' . ($mayFull ? 'Each time it\'s shown, your name and the time are logged below. It hides itself after ' . CompanyIdentity::SHOW_SECONDS . ' seconds.' : $e($fullWhy) . '. The last 4 are enough to tell which number is on record.') . '</p>';
    }
    // the Founder's box: enter, or replace (only the Founder sees it; everyone else reads whose it is, R26)
    if ($maySet) {
        $box = '<label class="ak-note" for="ci-ein-in" style="flex-basis:100%;margin:0">' . ($ein['set'] ? 'Replace it with' : 'The EIN') . ': 9 digits as on the CP 575 (a dash after the first two is fine, like 12-3456789)</label>'
            . '<input id="ci-ein-in" class="ak-in" type="password" name="ein" autocomplete="off" inputmode="numeric" maxlength="12" placeholder="12-3456789" aria-describedby="ci-ein-help">';
        $h .= $form('set', $box, $ein['set'] ? 'Replace it' : 'Save it sealed', $ein['set'] ? 'ak-b' : 'ak-b go', true, '', $ein['set'] ? 'Replace the EIN ending ' . $ein['last4'] . '? The one now on record is kept, so Put back can undo it.' : '');
        $h .= '<p class="ak-note" id="ci-ein-help">Only you enter or change it. It\'s sealed as you save it and never kept in .env or Settings; scheduled jobs and agents can never open it.</p>';
        if ($ein['prev_last4'] !== '') $h .= $form('putback', '', 'Put back the one ending ' . $ein['prev_last4'], 'ak-b', true, '', 'Put back the EIN ending ' . $ein['prev_last4'] . ' in place of the one ending ' . $ein['last4'] . '?');
    } else {
        $h .= '<p class="ak-note">' . $e($setWhy) . ($ein['set'] ? ', and only the Founder can put back an earlier one.' : '.') . '</p>';
    }
    $h .= '</div>';

    // 3. the CP 575
    $h .= '<h2 class="ak-h" id="ci-doc">The IRS\'s letter (CP 575)</h2><div class="ak-card tv-bleed">';
    $h .= $doc
        ? '<p data-tv-keep data-tv-status="ok" data-tv-label="On record:">' . $e($doc['name']) . ' (' . $e(number_format(max(1, (int) round($doc['bytes'] / 1024))) . ' KB') . '), kept private. Added by ' . $e($doc['who']) . ', ' . $time($doc['at'], $doc['tz']) . '.</p>'
          . '<p class="ci-f">' . ($mayFull ? '<a class="ak-b" href="/admin/api/config/identity?action=doc" download>Download the CP 575</a>' : '<button type="button" class="ak-b" disabled title="Only the Founder and the CFO&#039;s role (an Executive in Finance) add or open the CP 575">Download the CP 575</button>') . '</p>'
        : '<p data-tv-keep data-tv-status="info" data-tv-label="Not on record yet:">The IRS\'s confirmation letter. If you chose to get it online, the IRS never mails it, so keep it here: the PDF from the EIN page, or a photo of the paper letter.</p>';
    $docWhy = 'Only the Founder and the CFO\'s role (an Executive in Finance) add or open the CP 575';
    $h .= '<div class="ci-f">' . ($mayFull
            ? '<label class="ak-b">' . ($doc ? 'Replace the CP 575' : 'Add the CP 575') . '<input type="file" hidden accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-art="upload" data-ci-doc></label>'
            : '<button type="button" class="ak-b" disabled title="' . $e($docWhy) . '">' . ($doc ? 'Replace the CP 575' : 'Add the CP 575') . '</button>') . '</div>'
        . '<p class="ak-note" data-ci-doc-at>' . ($mayFull ? 'A PDF, JPG or PNG, up to 25 MB. It goes to the company\'s private folder, never the Gallery, and each time it\'s opened your name is logged.' : $e($docWhy) . '.') . '</p></div>';

    // 4. the log
    $log = CompanyIdentity::history($pdo);
    $body = '';
    foreach ($log as $x) $body .= '<li>' . $time((string) $x['at'], (string) $x['tz']) . ' · <b>' . $e((string) ($x['who'] ?: 'someone')) . '</b>: ' . $e(CompanyIdentity::WHAT[$x['what']] ?? $x['what'])
        . ($x['last4'] !== '' ? ' ending ' . $e((string) $x['last4']) : '') . ($x['note'] !== '' ? ' <span class="ci-src">(' . $e((string) $x['note']) . ')</span>' : '') . '</li>';
    $h .= tv_admin_fold('Who did what, and who saw it', $log ? count($log) . ' entr' . (count($log) === 1 ? 'y' : 'ies') . ($log ? ', newest first' : '') : 'Nothing yet', 'info', '',
        $log ? '<ul class="ci-log">' . $body . '</ul>' : '<p class="ak-note">Every entry, replace, put-back, full view and opening of the CP 575 shows here with who and when.</p>', false);

    // Show / Hide, and the CP 575 through the one uploader (js/tv-upload.js)
    $h .= '<script>(function(){var z="";try{z=Intl.DateTimeFormat().resolvedOptions().timeZone||""}catch(e){}document.querySelectorAll("input[data-tz]").forEach(function(i){i.value=z});'
        . 'var b=document.querySelector("[data-ci-show]"),n=document.querySelector("[data-ci-num]"),hd=document.querySelector("[data-ci-hide]"),lf=document.querySelector("[data-ci-left]"),t=null;'
        . 'function hide(){if(t){clearInterval(t);t=null}if(n){n.textContent="";n.hidden=true}if(hd)hd.hidden=true;if(lf)lf.textContent="";if(b)b.hidden=false}'
        . 'if(b&&!b.disabled)b.addEventListener("click",function(){if(window.TvAsk)TvAsk.busy(b,true);'
        . 'fetch("/api/auth/session.php",{credentials:"include"}).then(function(r){return r.json()}).then(function(s){return fetch("/admin/api/config/identity",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":s.csrf_token||""},body:JSON.stringify({action:"reveal",tz:z})})})'
        . '.then(function(r){return r.json()}).then(function(j){if(window.TvAsk)TvAsk.busy(b,false);if(!j.ok){if(window.TvAsk)TvAsk.say((j.error&&j.error.message)||"It couldn\'t be shown. Try again.",{anchor:b,bad:true});return}'
        . 'var left=+j.seconds||60;n.textContent=j.ein;n.hidden=false;hd.hidden=false;b.hidden=true;lf.textContent="Hides in "+left+" s";t=setInterval(function(){left--;if(left<=0)return hide();lf.textContent="Hides in "+left+" s"},1000)})'
        . '.catch(function(){if(window.TvAsk){TvAsk.busy(b,false);TvAsk.say("It couldn\'t be shown: the connection dropped. Try again.",{anchor:b,bad:true})}})});'
        . 'if(hd)hd.addEventListener("click",hide);document.addEventListener("visibilitychange",function(){if(document.hidden)hide()});'
        . 'var d=document.querySelector("[data-ci-doc]");if(d&&!d.disabled){var go=function(){if(window.TvUpload)TvUpload.bind(d,{target:"company_doc",ctx:{tz:z},el:document.querySelector("[data-ci-doc-at]")})};if(window.TvUpload)go();else window.addEventListener("load",go)}'
        . '})();</script>';
    return $h;
}
