<?php
// Design mockups for #326 r3d2b1 (the PM's condition 8, move 1123): the hub's Areas list once zones are adopted, a zone page, a town page in
// a computed zone with its THEME tag, and Admin Zones. Sample data; the page's own CSS (website/hub/index.php, admin/cluster-tools.php) and hero.
// php tools/place-tests/r3d2b1-mock.php hub|zone|town|admin <tree with app/ and website/> > page.html (then a 390 and 1280 screenshot)
declare(strict_types=1);
$which = $argv[1] ?? 'zone'; $root = rtrim($argv[2] ?? '/home/user/tree', '/'); $app = "$root/app";
require_once "$app/ui/theme-tokens.php";
require_once "$app/ui/explore-hero.php";
function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function tv_icon(string $n, string $c = 'ta-svg'): string { return '<svg class="' . $c . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/></svg>'; }
function tv_stock_tag(...$a): string { return ''; }
$link = '<span class="xh-link" style="color:#fff;font-size:.8rem;border:1px solid #fff8;border-radius:999px;padding:.2rem .6rem">Link</span>';
$src = (string) file_get_contents("$root/website/hub/index.php");
preg_match('~<style>.*?</style>~s', $src, $css);
$head = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . tv_theme_tokens() . tv_explore_hero_css()
  . '<style>body{margin:0;background:var(--tv-canvas,#F5EDDD);font-family:Inter,system-ui,sans-serif;color:var(--tv-ink)} .wrap{max-width:1200px;margin:0 auto;padding:1rem}
@media (max-width:767px){.ta-work{--tv-pad:.85rem;padding:.8rem var(--tv-pad) 2rem}.ta-work .tv-bleed:not(.tv-bleed .tv-bleed){margin-left:calc(3px - var(--tv-pad));margin-right:calc(3px - var(--tv-pad));border-radius:.5rem}}
.gd-tc{display:flex;justify-content:space-between;gap:.5rem}.gd-tc .gd-lk{flex:none;align-self:flex-start;font-size:.75rem;border:1px solid var(--tv-line);border-radius:999px;padding:.1rem .5rem;color:var(--tv-link)}
</style>' . ($css[0] ?? '') . '</head><body><div class="wrap ta-work">';
$foot = '</div></body></html>';
$sel = fn (array $st, string $aria) => '<div class="gd-by"><label class="gd-byf"><span class="sr-only">State</span><select data-by-state aria-label="' . tv_e($aria) . '"><option value="">All states</option>'
  . implode('', array_map(fn ($s) => '<option>' . tv_e($s) . '</option>', $st)) . '</select></label></div>';
$zones = [['White Mountains & Show Low', 'AZ', 'Show Low, Pinetop-Lakeside, Springerville', 412], ['Navajo & Hopi Country', 'AZ · NM', 'Window Rock, Chinle, Gallup', 230],
  ['Four Corners & San Juan', 'CO · NM · UT', 'Farmington, Cortez, Bluff', 318], ['Moab & Canyonlands', 'UT', 'Moab, Green River, Monticello', 296],
  ['Santa Fe & Taos', 'NM', 'Santa Fe, Taos, Española', 702], ['Albuquerque & the Sandias', 'NM', 'Albuquerque, Rio Rancho, Bernalillo', 905],
  ['Flagstaff & the Rim', 'AZ', 'Flagstaff, Williams, Winslow', 488], ['Phoenix Valley', 'AZ', 'Phoenix, Mesa, Scottsdale', 2140]];
$card = fn (string $url, string $name, string $line, string $meta, string $states) => '<a class="gd-stop tv-bleed" href="' . $url . '" data-states="' . tv_e($states) . '"><b>' . tv_e($name) . '</b><small>' . tv_e($line) . '</small><span>' . tv_e($meta) . '</span></a>';
$sec = fn (string $h, string $body, string $id = 'next') => '<section class="gd-sec tv-bleed" id="g-' . $id . '" style="--ov:1;--ol:1"><h2>' . tv_e($h) . '</h2>' . $body . '</section>';
$glance = $sec('At a glance', '<p>(the guide\'s sections, unchanged)</p>', 'glance');

if ($which === 'hub') {   // the hub's Areas: the adopted zones only (no themes, no retired), one state filter
  $h = $sel(['AZ', 'CO', 'NM', 'UT'], 'Show the areas in a state') . '<div class="gd-next" data-by-list>';
  foreach ($zones as [$n, $st, $towns, $c]) $h .= $card('#', $n, $towns, number_format($c) . ' listings', str_replace(' · ', ' ', $st));
  $h .= '</div><p class="gd-note" data-by-none hidden>None in that state. <button type="button" data-by-all>Show all states</button></p>';
  echo $head, tv_explore_hero(null, ['name' => 'Ancient America', 'heading' => 'Ancient America', 'link' => $link]),
    '<div class="gd-bar"><span class="gd-kind">Hub guide</span></div>',
    '<div class="gd-cols"><div class="gd">', $glance, '</div><aside class="gd-side">', $sec('Areas', $h), '</aside></div>', $foot;
} elseif ($which === 'zone') {   // a computed zone's page: Area guide, Spans, Themes here, its towns with counts and one state filter
  $towns = [['Farmington', 'NM', 640, ''], ['Shiprock', 'NM', 38, 'Navajo Nation'], ['Aztec', 'NM', 112, ''], ['Bloomfield', 'NM', 74, ''], ['Cortez', 'CO', 215, ''],
    ['Mancos', 'CO', 41, ''], ['Dolores', 'CO', 29, ''], ['Towaoc', 'CO', 9, 'Ute Mountain Ute Tribe'], ['Bluff', 'UT', 22, ''], ['Blanding', 'UT', 47, ''], ['Montezuma Creek', 'UT', 6, 'Navajo Nation']];
  $h = $sel(['CO', 'NM', 'UT'], 'Show the towns in a state') . '<div class="gd-next" data-by-list>';
  foreach ($towns as [$n, $st, $c, $nat]) $h .= '<div class="gd-card gd-tc tv-bleed" data-states="' . $st . '"><div class="gd-cb"><a class="gd-n" href="#">' . tv_e($n) . '</a><small>' . $st . ' · ' . number_format($c) . ' listing' . ($c === 1 ? '' : 's') . '</small>'
    . ($nat !== '' ? '<small>' . tv_e($nat) . ' land</small>' : '') . '</div><span class="gd-lk">Link</span></div>';
  $h .= '</div><p class="gd-note" data-by-none hidden>None in that state. <button type="button" data-by-all>Show all states</button></p>'
    . '<p class="gd-src">A town on a nation\'s land is shown with the nation\'s own name for it. Visit by the nation\'s own rules.</p>';
  echo $head, tv_explore_hero(null, ['name' => 'Four Corners & San Juan', 'heading' => 'Four Corners & San Juan', 'link' => $link]),
    '<div class="gd-bar"><span class="gd-kind">Area guide</span><span class="gd-span">Spans CO, NM, UT</span></div>',
    '<p class="gd-part"><span class="gd-pg"><span class="gd-pf"><span>Themes here:</span><a href="#">Mesa Verde &amp; San Juan Basin <small>Theme</small></a></span><a href="#">The Ancient Borderlands &amp; Painted Desert <small>Theme</small></a><a href="#">Trail of the Ancients <small>Corridor</small></a></span></p>',
    '<div class="gd-cols"><div class="gd">', $glance, '</div><aside class="gd-side">', $sec('Towns here', $h), '</aside></div>', $foot;
} elseif ($which === 'town') {   // Bluff, filed under a computed zone: its "In <zone> Area" chip, and its THEME tags back (r3d1's code)
  echo $head, tv_explore_hero(null, ['name' => 'Bluff', 'heading' => 'Bluff, UT', 'link' => $link]),
    '<div class="gd-bar"><span class="gd-kind">City guide</span></div>',
    '<p class="gd-part"><a class="gd-in" href="#">In Four Corners &amp; San Juan <small>Area</small></a><span class="gd-pg"><span class="gd-pf"><span>Part of:</span><a href="#">Mesa Verde &amp; San Juan Basin <small>Theme</small></a></span><a href="#">Moab &amp; Canyonlands Red-Rock <small>Theme</small></a></span></p>',
    '<div class="gd-cols"><div class="gd">', $glance, '</div></div>', $foot;
} else {   // Admin: Taxonomy & clusters → Zones, the adoption's state per hub
  $ct = (string) file_get_contents("$root/website/admin/cluster-tools.php");
  preg_match('~<style>\s*\.ct-card.*?</style>~s', $ct, $cc);
  $t = '<time datetime="2026-12-31T05:10:00Z" data-tv-time>Dec 30, 10:10 PM MST</time>';
  echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">', tv_theme_tokens(),
    '<style>body{margin:0;background:#F5EDDD;font-family:Inter,system-ui,sans-serif;color:#3E2B1F;font-size:15px}.wrap{max-width:60rem;margin:0 auto;padding:1rem}.text-sm{font-size:.875rem}.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.font-serif{font-family:Georgia,serif}.font-bold{font-weight:700}.text-lg{font-size:1.125rem}h2,h3{margin:0}
    .ct-sum{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;cursor:pointer}.ct-zst{display:flex;flex-wrap:wrap;gap:.4rem .6rem;align-items:center;background:#FFFBF2;border:1px solid #CBB98D;border-radius:.75rem;padding:.6rem .8rem}
    .ct-zst .ct-acts{margin-left:auto;display:flex;gap:.4rem}.ct-btn2[disabled]{opacity:.5;cursor:not-allowed}.ct-ok{background:#ECFDF5;border-color:#6EE7B7;color:#065F46}
    .ct-ed,.ct-more{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:999px;border:1px solid #CBB98D;background:#FFFBF2;color:#3E2B1F}
    @media (max-width:767px){.ct-zst .ct-acts{margin-left:0;width:100%}.ct-zst .ct-acts .ct-btn2{flex:1}}</style>', $cc[0] ?? '', '</head><body><div class="wrap">',
    '<p class="text-sm"><a href="#">Taxonomy &amp; clusters</a></p>',
    '<details class="ct-card ct-sec" id="zones" open><summary class="ct-sum"><h2 class="font-serif font-bold text-lg">Zones</h2><span class="ct-tag ct-ok">adopted, version 3</span></summary>',
    '<p class="text-sm mt-2">The zones code works out for Ancient America (decisions/0170 §5). They are adopted by code once the Privacy &amp; 0066 Guard has checked the version\'s names and land. Undo puts today\'s geography back and holds this hub until Adopt again.</p>',
    '<div class="ct-zst mt-2" data-tv-status><span><strong>Adopted:</strong> version 3, 8 zones, by the site, by itself, ', $t, '. 1,204 towns placed; old addresses forward.</span>',
    '<span class="ct-acts"><form class="ct-inline" data-confirm="Undo the adoption of version 3? Every town goes back to the zone it was in before, the 8 zones are retired (kept) and Ancient America is held: nothing is adopted again until Adopt again." data-yes="Undo"><button class="ct-btn2" type="submit">Undo</button></form>',
    '<button class="ct-btn2" type="button" disabled aria-disabled="true" title="Nothing is held: Adopt again is for a hub held after Undo">Adopt again</button><a class="ct-ed" href="#" title="Edit the zones\' working names (the naming task)">✎</a><button class="ct-more" type="button" title="More">⋯</button></span></div>',
    '<p class="text-sm mt-2">Guard task: <a href="#">#326 task 1131, Privacy &amp; 0066 Guard: version 3</a> <span class="ct-tag ct-ok">done</span> · Names: working names until the Editorial Director and the CMO name them.</p>',
    '<h3 class="font-serif font-bold mt-3">Held, the other states (how each reads)</h3>',
    '<div class="ct-zst mt-2"><span><strong>Held after Undo:</strong> version 3 was undone by Dana (IT Manager), ', $t, '. Today\'s geography is back; nothing adopts until Adopt again.</span><span class="ct-acts"><button class="ct-btn2" type="button" disabled aria-disabled="true" title="Nothing is adopted to undo">Undo</button><form class="ct-inline" data-confirm="Adopt version 3 again? The towns move to its 8 zones and old addresses forward again." data-yes="Adopt again"><button class="ct-btn2" type="submit">Adopt again</button></form></span></div>',
    '<div class="ct-zst mt-2"><span><strong>Suggested:</strong> version 3, waiting on its Guard task (<a href="#">not opened yet</a>). Today\'s 15 zones stay the geography until it\'s done.</span><span class="ct-acts"><button class="ct-btn2" type="button" disabled aria-disabled="true" title="Nothing is adopted to undo">Undo</button><button class="ct-btn2" type="button" disabled aria-disabled="true" title="Not held: the site adopts by itself once the Guard task is done">Adopt again</button></span></div>',
    '<div class="ct-zst mt-2"><span><strong>Adopted:</strong> version 3 (you can\'t undo it)</span><span class="ct-acts"><button class="ct-btn2" type="button" disabled aria-disabled="true" title="Only the IT Manager or a manager in Engineering or Operations can undo an adoption (local/taxonomy.zones)">Undo</button></span></div>',
    '<p class="text-sm mt-3">(the suggested zones and "Compared with today", unchanged, follow here)</p></details></div></body></html>';
}
