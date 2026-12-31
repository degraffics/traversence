<?php
// Design mockups for #326 r3d2b2 (planning Go with conditions, move 1152 (6)): Admin Zones with the Guard task the site opens, the naming
// task once adopted, and the Guard task on the new names. Sample data; the page's own CSS (website/admin/cluster-tools.php).
// php tools/place-tests/r3d2b2-mock.php <tree with app/ and website/> > page.html (then a 390 and 1280 screenshot)
declare(strict_types=1);
$root = rtrim($argv[1] ?? '/home/user/tree', '/'); $app = "$root/app";
require_once "$app/ui/theme-tokens.php";
function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
$ct = (string) file_get_contents("$root/website/admin/cluster-tools.php");
  preg_match('~<style>\s*\.ct-card.*?</style>~s', $ct, $cc);
  $t = '<time datetime="2026-12-31T05:10:00Z" data-tv-time>Dec 30, 10:10 PM MST</time>';
  echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">', tv_theme_tokens(),
    '<style>body{margin:0;background:#F5EDDD;font-family:Inter,system-ui,sans-serif;color:#3E2B1F;font-size:15px}.wrap{max-width:60rem;margin:0 auto;padding:1rem}.text-sm{font-size:.875rem}.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.font-serif{font-family:Georgia,serif}.font-bold{font-weight:700}.text-lg{font-size:1.125rem}h2,h3{margin:0}
    .ct-sum{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;cursor:pointer}.ct-zst{display:flex;flex-wrap:wrap;gap:.4rem .6rem;align-items:center;background:#FFFBF2;border:1px solid #CBB98D;border-radius:.75rem;padding:.6rem .8rem}
    .ct-zst .ct-acts{margin-left:auto;display:flex;gap:.4rem}.ct-btn2[disabled]{opacity:.5;cursor:not-allowed}.ct-ok{background:#ECFDF5;border-color:#6EE7B7;color:#065F46}
    .ct-ed,.ct-more{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:999px;border:1px solid #CBB98D;background:#FFFBF2;color:#3E2B1F}
    @media (max-width:767px){.ct-zst .ct-acts{margin-left:0;width:100%}.ct-zst .ct-acts .ct-btn2{flex:1}}</style>', $cc[0] ?? '', '</head><body><div class="wrap">',
        '<p class="text-sm"><a href="#">Taxonomy &amp; clusters</a></p>';
$dis = fn (string $l, string $why) => '<button class="ct-btn2" type="button" disabled aria-disabled="true" title="' . tv_e($why) . '">' . tv_e($l) . '</button>';
$more = '<a class="ct-more" href="#replace" title="The places job\'s runs and their Undo">⋯</a>';
$state = fn (string $words, string $acts) => '<div class="ct-zst mt-2" data-tv-status><span>' . $words . '</span><span class="ct-acts">' . $acts . $more . '</span></div>';
$undo = '<form class="ct-inline" data-confirm="Undo the adoption of version 3? Every town goes back to the zone it was in before, these zones are retired (kept), and Ancient America is held: nothing is adopted again until Adopt again." data-yes="Undo"><button class="ct-btn2" type="submit">Undo</button></form>';
$tag = fn (bool $done) => ' <span class="ct-tag' . ($done ? ' ct-ok' : '') . '">' . ($done ? 'done' : 'open') . '</span>';
$card = fn (string $title, string $tagTxt, string $inner) => '<details class="ct-card ct-sec mt-3" open><summary class="ct-sum"><h2 class="font-serif font-bold text-lg">Zones</h2><span class="ct-tag">' . $tagTxt . '</span><small>' . $title . '</small></summary>' . $inner . '</details>';
echo
  $card('1. Suggested: the site has opened its Guard task', 'suggested, version 3',
    $state('<strong>Suggested:</strong> version 3, waiting on its Guard task (open). Today\'s zones stay the geography until it is done.', $dis('Undo', 'Nothing is adopted to undo') . $dis('Adopt again', 'Not held: the site adopts by itself once the Guard task is done'))
    . '<p class="text-sm mt-2">Guard task: <a href="#">Privacy &amp; 0066 Guard: version 3</a>' . $tag(false) . ', opened ' . $t . '. It checks all 8 zone names and addresses (2 on a nation\'s land); the site adopts version 3 the moment it is done.</p>'
    . '<h3 class="font-serif font-bold mt-3">Compared with today</h3><p class="text-sm mt-1">(unchanged: today\'s zones and where their towns would go)</p>')
  . $card('2. The Guard task\'s ticket can\'t be found (CTO move 1140)', 'suggested, version 3',
    $state('<strong>Suggested:</strong> version 3, waiting on its Guard task (open). Today\'s zones stay the geography until it is done.', $dis('Undo', 'Nothing is adopted to undo') . $dis('Adopt again', 'Not held: the site adopts by itself once the Guard task is done'))
    . '<p class="text-sm mt-2">Guard task: Privacy &amp; 0066 Guard: version 3' . $tag(false) . ', opened ' . $t . '. <span class="ct-gap">!</span> Its ticket wasn\'t found; <a href="#">open the support queue</a> or ask the Project Manager.</p>')
  . $card('3. Adopted: the naming task is open', 'adopted, version 3',
    $state('<strong>Adopted:</strong> version 3, 8 zones, by the site, by itself, ' . $t . '. Its towns are placed; old addresses forward.', $undo . $dis('Adopt again', 'Nothing is held: Adopt again is for a hub held after Undo'))
    . '<p class="text-sm mt-2">Guard task: <a href="#">Privacy &amp; 0066 Guard: version 3</a>' . $tag(true) . ', opened ' . $t . '.</p>'
    . '<p class="text-sm mt-2">Names: <a href="#">the Editorial Director and the CMO: names for version 3</a>' . $tag(false) . ', opened ' . $t . '. Until it is done the zones keep their working names ("Show Low area").</p>'
    . '<p class="text-sm mt-3">Version 3 is the geography in use: each zone\'s towns are its towns. A newer version is compared with it here when one is suggested.</p>')
  . $card('4. Names given: the Guard checks them first', 'adopted, version 3',
    $state('<strong>Adopted:</strong> version 3, 8 zones, by the site, by itself, ' . $t . '. Its towns are placed; old addresses forward.', $undo . $dis('Adopt again', 'Nothing is held: Adopt again is for a hub held after Undo'))
    . '<p class="text-sm mt-2">Names: <a href="#">the Editorial Director and the CMO: names for version 3</a>' . $tag(true) . ': 7 names given, 1 refused (<b>white-mountains-area</b>: "Apache Country" is a nation\'s name; its working name stays; the reason is on the naming ticket).</p>'
    . '<p class="text-sm mt-2">Guard task on the names: <a href="#">Privacy &amp; 0066 Guard: names for version 3</a>' . $tag(false) . ', opened ' . $t . '. The names are written the moment it is done; addresses never change.</p>')
  . $card('5. Names in use', 'adopted, version 3',
    $state('<strong>Adopted:</strong> version 3, 8 zones, by the site, by itself, ' . $t . '. Its towns are placed; old addresses forward.', $undo . $dis('Adopt again', 'Nothing is held: Adopt again is for a hub held after Undo'))
    . '<p class="text-sm mt-2">Names: 7 written ' . $t . ' after <a href="#">the Guard task on the names</a>' . $tag(true) . '; addresses unchanged. '
    . '<form class="ct-inline" data-confirm="Put back the 7 working names? The zones\' addresses don\'t change." data-yes="Undo the names" style="display:inline"><button class="ct-btn2" type="submit">Undo the names</button></form></p>'),
  '</div></body></html>';
