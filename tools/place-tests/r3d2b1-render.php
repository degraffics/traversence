<?php
// Renders for #326 r3d2b1 (design on the built zip, move 1124): the fragments the built code makes (zone-visible.php with ZV_RENDER=<json>),
// wrapped in the page's own CSS (website/hub/index.php, admin/cluster-tools.php) and the real hero. Sample state.
// php tools/place-tests/r3d2b1-render.php hub|zone|town|admin <tree with app/ and website/> <fragments .json> > page.html (then 390 and 1280)
declare(strict_types=1);
[$which, $root, $fj] = [$argv[1] ?? 'zone', rtrim($argv[2] ?? '/home/user/tree', '/'), $argv[3] ?? ''];
$f = json_decode((string) file_get_contents($fj), true);
require_once "$root/app/ui/theme-tokens.php";
require_once "$root/app/ui/explore-hero.php";
function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function tv_icon(string $n, string $c = 'ta-svg'): string { return '<svg class="' . $c . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>'; }
function tv_stock_tag(...$a): string { return ''; }
// the Link control as tv-link.js draws it in a §11 card's corner (the script isn't run here)
$links = fn (string $h) => preg_replace('~<span data-link="([^"]+)" data-link-label="([^"]*)"></span>~', '<span class="gd-lk" style="position:absolute;top:.55rem;right:.6rem;font-size:.75rem;border:1px solid var(--tv-line);border-radius:999px;padding:.1rem .5rem;color:var(--tv-link)">Link</span>', $h);
$link = '<span class="xh-link" style="color:#fff;font-size:.8rem;border:1px solid #fff8;border-radius:999px;padding:.2rem .6rem">Link</span>';
$src = (string) file_get_contents("$root/website/hub/index.php");
preg_match('~<style>.*?</style>~s', $src, $css);
$head = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . tv_theme_tokens() . tv_explore_hero_css()
  . '<style>body{margin:0;background:var(--tv-canvas,#F5EDDD);font-family:Inter,system-ui,sans-serif;color:var(--tv-ink)} .wrap{max-width:1200px;margin:0 auto;padding:1rem}.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
@media (max-width:767px){.ta-work{--tv-pad:.85rem;padding:.8rem var(--tv-pad) 2rem}.ta-work .tv-bleed:not(.tv-bleed .tv-bleed){margin-left:calc(3px - var(--tv-pad));margin-right:calc(3px - var(--tv-pad));border-radius:.5rem}}
.gd-card[data-link-host] .gd-cb{padding-right:3rem}</style>' . ($css[0] ?? '') . '</head><body><div class="wrap ta-work">';
$foot = '</div></body></html>';
$sec = fn (string $h, string $body, string $id = 'next') => '<section class="gd-sec tv-bleed" id="g-' . $id . '" style="--ov:1;--ol:1"><h2>' . tv_e($h) . '</h2>' . $body . '</section>';
$glance = $sec('At a glance', '<p>(the guide\'s sections, unchanged)</p>', 'glance');
if ($which === 'hub') {
    echo $head, tv_explore_hero(null, ['name' => 'Ancient America', 'heading' => 'Ancient America', 'link' => $link]), '<div class="gd-bar"><span class="gd-kind">Regional guide</span></div>',
      '<div class="gd-cols"><div class="gd">', $glance, '</div><aside class="gd-side">', $sec('Areas', $links($f['hub'])), '</aside></div>', $foot;
} elseif ($which === 'zone') {
    echo $head, tv_explore_hero(null, ['name' => 'Farmington area', 'heading' => 'Farmington area', 'link' => $link]),
      '<div class="gd-bar"><span class="gd-kind">Area guide</span><span class="gd-span">Spans ', tv_e(implode(', ', $f['zone_states'])), '</span></div>', $f['zone_tags'],
      '<div class="gd-cols"><div class="gd">', $glance, '</div><aside class="gd-side">', $sec('Towns here', $links($f['zone'])), '</aside></div>', $foot;
} elseif ($which === 'town') {
    echo $head, tv_explore_hero(null, ['name' => 'Bluff', 'heading' => 'Bluff, UT', 'link' => $link]), '<div class="gd-bar"><span class="gd-kind">City guide</span></div>', $f['town'],
      '<div class="gd-cols"><div class="gd">', $glance, '</div></div>', $foot;
} else {
    $ct = (string) file_get_contents("$root/website/admin/cluster-tools.php");
    preg_match('~<style>\s*\.ct-card.*?</style>~s', $ct, $cc);
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">', tv_theme_tokens(),
      '<style>body{margin:0;background:#F5EDDD;font-family:Inter,system-ui,sans-serif;color:#3E2B1F;font-size:15px}.wrap{max-width:60rem;margin:0 auto;padding:1rem}.text-sm{font-size:.875rem}.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.font-serif{font-family:Georgia,serif}.font-bold{font-weight:700}.text-lg{font-size:1.125rem}h2,h3{margin:0}.ct-sum{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;cursor:pointer}.ct-inline{display:inline}.ml-2{margin-left:.5rem}.ct-zone{display:none}</style>',
      $cc[0] ?? '', '</head><body><div class="wrap"><p class="text-sm">Taxonomy &amp; clusters</p>';
    foreach ($f['admin'] as $i => $a) echo '<p class="text-sm" style="margin:1.2rem 0 -.6rem;color:#8A7355">', ['Adopted (you can undo)', 'Held after Undo', 'Adopted (you can\'t undo: greyed with the reason)'][$i], '</p>',
      str_replace('<details class="ct-card ct-sec" id="zones"', '<details open class="ct-card ct-sec" id="zones' . $i . '"', $a);
    echo '</div></body></html>';
}
