<?php
// Renders for #326 r3d2b2 (design on the built zip, move 1152 (6)): Admin Zones' own section code at each step of zone-guard.php
// (ZG_RENDER=<json>), wrapped in the page's own CSS (website/admin/cluster-tools.php). Test data (zone-guard.php's SQLite).
// ZG_RENDER=f.json php tools/place-tests/zone-guard.php <tree>; php tools/place-tests/r3d2b2-render.php <tree> f.json > page.html (then 390 and 1280)
declare(strict_types=1);
[$root, $fj] = [rtrim($argv[1] ?? '/home/user/tree', '/'), $argv[2] ?? ''];
$f = json_decode((string) file_get_contents($fj), true);
require_once "$root/app/ui/theme-tokens.php";
$ct = (string) file_get_contents("$root/website/admin/cluster-tools.php");
preg_match('~<style>\s*\.ct-card.*?</style>~s', $ct, $cc);
echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">', tv_theme_tokens(),
  '<style>body{margin:0;background:#F5EDDD;font-family:Inter,system-ui,sans-serif;color:#3E2B1F;font-size:15px}.wrap{max-width:60rem;margin:0 auto;padding:1rem}.text-sm{font-size:.875rem}.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.font-serif{font-family:Georgia,serif}.font-bold{font-weight:700}.text-lg{font-size:1.125rem}h2,h3{margin:0}.ct-sum{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;cursor:pointer}.ml-2{margin-left:.5rem}</style>',
  $cc[0] ?? '', '</head><body><div class="wrap"><p class="text-sm">Taxonomy &amp; clusters</p>';
foreach ($f['admin'] as $i => [$label, $html]) echo '<p class="text-sm" style="margin:1.2rem 0 -.6rem;color:#8A7355">', htmlspecialchars($label), '</p>',
  str_replace('<details class="ct-card ct-sec" id="zones"', '<details open class="ct-card ct-sec" id="zones' . $i . '"', $html);
echo '</div></body></html>';
