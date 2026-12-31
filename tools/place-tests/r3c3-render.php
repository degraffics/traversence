<?php
// renders for #326 r3c3 (from r3c2's): a community page with its "Part of" tags (Themes::forCluster), plus r3c2's hub, area and town (sample state; the page's own CSS and code)
declare(strict_types=1);
// php tools/place-tests/r3c2-render.php hub|area|town|community|community-nation <tree with app/ and website/> > page.html (then a 390 and 1280 screenshot)
$which = $argv[1] ?? 'hub'; $root = rtrim($argv[2] ?? '/home/user/tree', '/'); $app = "$root/app";
require_once "$app/lib/Database.php";
if (!class_exists('SupportIntake')) { final class SupportIntake { static function receive($a, $b, $c = null) { return []; } } }
require_once "$app/lib/CrawlerIngest.php"; require_once "$app/lib/PlaceResolver.php"; require_once "$app/lib/Themes.php"; require_once "$app/lib/Guides.php";
require_once "$app/ui/theme-tokens.php";
(function () { $r = new ReflectionProperty(CrawlerIngest::class, 'hasPopulationColumn'); $r->setAccessible(true); $r->setValue(null, true); })();
function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (["CREATE TABLE hubs (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, hub_number INT, status TEXT)", 'CREATE TABLE geo_hubs (id INTEGER PRIMARY KEY, hub_id INT, slug TEXT, name TEXT, description TEXT, status TEXT, sort_order INT)',
  'CREATE TABLE micro_clusters (id INTEGER PRIMARY KEY AUTOINCREMENT, geo_hub_id INT, slug TEXT, name TEXT, primary_zip TEXT)', 'CREATE TABLE zip_coordinates (id INTEGER PRIMARY KEY AUTOINCREMENT, zip TEXT, city TEXT, state TEXT, county TEXT, latitude REAL, longitude REAL, population INT)',
  'CREATE TABLE anchors (id INTEGER PRIMARY KEY, cluster_id INT, slug TEXT, name TEXT, state TEXT)', "CREATE TABLE topics (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, name TEXT, kind TEXT, place_key TEXT DEFAULT '')",
  'CREATE TABLE topic_names (name_key TEXT PRIMARY KEY, topic_id INT, name TEXT)', 'CREATE TABLE nations (id INTEGER PRIMARY KEY, name TEXT, match_names TEXT)',
  'CREATE TABLE nation_shapes (id INTEGER PRIMARY KEY, name TEXT, rings TEXT, min_lat REAL, max_lat REAL, min_lon REAL, max_lon REAL, loaded_at TEXT)', 'CREATE TABLE nation_decision_log (id INTEGER PRIMARY KEY)',
  'CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)'] as $q) $pdo->exec($q);
$pdo->exec("INSERT INTO hubs VALUES (9, 'ancient-america', 'Ancient America', 9, 'active')");
$zones = [['The Ancient Borderlands & Painted Desert','ancient-borderlands','Navajo and Zuni country, the Painted Desert and Route 66 towns from Show Low to Farmington.',412,['AZ','NM','UT']],
 ['Mesa Verde & San Juan Basin','mesa-verde-san-juan','Durango, Cortez and the cliff dwellings of the Four Corners.',188,['CO']],['Rio Grande & Taos/Santa Fe Corridor','rio-grande-taos-santa-fe','Santa Fe, Taos and the Pueblo villages along the river.',236,['NM']],
 ['Albuquerque Metropolitan Core','albuquerque-metro','Albuquerque, Rio Rancho and the towns around the Sandias.',905,['NM']],['Phoenix Metropolitan Core','phoenix-metro','Phoenix, Scottsdale, Mesa and the Valley of the Sun.',1840,['AZ']],
 ['Bradshaw, Prescott & Verde Transition','prescott-verde','Prescott, Sedona, Cottonwood and Jerome.',377,['AZ']],['Flagstaff, Grand Canyon & The Colorado Rim','flagstaff-grand-canyon','Flagstaff, Williams, Tusayan and Page.',291,['AZ']],
 ['Gila Country & Copper Corridor','gila-copper','Globe, Miami, Safford and the copper towns of the Gila.',143,['AZ']],['Southern Desert & Tucson Basin','tucson-basin','Tucson, Oro Valley, Marana and Green Valley.',690,['AZ']],
 ['Historic Old West & Border Frontier','old-west-border','Tombstone, Bisbee, Douglas and the border towns.',158,['AZ']],['Moab & Canyonlands Red-Rock','moab-canyonlands','Moab, Green River, Bluff and Blanding.',201,['UT']],
 ['High Plateaus & Canyon Gateway','high-plateaus','Payson, Torrey, Kanab and Springdale.',264,['AZ','UT']],['Salt Lake Front Core','salt-lake-front','Salt Lake City, Ogden, Provo and Park City.',1210,['UT']],
 ['Denver Front Range Core','denver-front-range','Denver, Boulder, Fort Collins and Colorado Springs.',1630,['CO']],['Wasatch, Pioneer & Dinosaur Heartland','wasatch-dinosaur','Vernal, Roosevelt and Duchesne.',77,['UT']]];
$ins = $pdo->prepare("INSERT INTO geo_hubs VALUES (?, 9, ?, ?, ?, 'active', ?)");
foreach ($zones as $i => $z) $ins->execute([$i + 1, $z[1], $z[0], $z[2], $i + 1]);
$zc = $pdo->prepare('INSERT INTO zip_coordinates (zip, city, state, county, latitude, longitude, population) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([['85901','Show Low','AZ','Navajo',34.2542,-110.0298,11000],['86515','Window Rock','AZ','Apache',35.6803,-109.0526,3000],['84512','Bluff','UT','San Juan',37.2836,-109.5521,300],['84532','Moab','UT','Grand',38.5733,-109.5498,5300],['85501','Globe','AZ','Gila',33.3942,-110.7865,7000]] as $r) $zc->execute($r);
$pdo->exec("INSERT INTO micro_clusters (id, geo_hub_id, slug, name, primary_zip) VALUES (1, 1, 'show-low', 'Greater Show Low', '85901'), (2, 1, 'window-rock', 'Window Rock', '86515'), (3, 11, 'bluff', 'Bluff', '84512'), (4, 11, 'moab', 'Moab', '84532'), (5, 8, 'globe', 'Globe', '85501')");
$pdo->exec("INSERT INTO anchors VALUES (1, 1, 'show-low-az', 'Show Low', 'AZ'), (2, 3, 'bluff-ut', 'Bluff', 'UT'), (3, 2, 'window-rock-az', 'Window Rock', 'AZ'), (4, 4, 'moab-ut', 'Moab', 'UT')");
$pdo->exec("INSERT INTO nations VALUES (1, 'Navajo Nation', 'Navajo Nation Reservation')");
$pdo->exec("INSERT INTO nation_shapes VALUES (1, 'Navajo Nation Reservation', '[[[-109.5,35.3],[-108.6,35.3],[-108.6,36.1],[-109.5,36.1],[-109.5,35.3]]]', 35.3, 36.1, -109.5, -108.6, '2026-12-01')");
Themes::sync($pdo, 'render', true); Themes::reset();
$src = (string) file_get_contents("$root/website/hub/index.php");
preg_match('~<style>.*?</style>~s', $src, $css);
$cut = function (string $from, string $to) use ($src): string { $a = strpos($src, $from); $b = strpos($src, $to, $a); return substr($src, $a, $b - $a); };
$next = $cut('// ---- Next stops', '// ---- Landmarks');
$tagsCode = $cut("<?php // r3c2: the themes this area or town is part of", '<div class="gd-fc"');
$kids = [];
if ($which === 'hub') {
  $p = ['level' => 'hub', 'id' => 9, 'slug' => 'ancient-america', 'name' => 'Ancient America', 'kind' => 'Regional guide', 'state' => ''];
  foreach ($zones as $i => $z) $kids[] = ['geo_hub:' . ($i + 1), $z[0], '/hub/?geo=' . $z[1], $z[2], $z[3], false];
} elseif ($which === 'area') {
  $p = ['level' => 'geo_hub', 'id' => 11, 'slug' => 'moab-canyonlands', 'name' => 'Moab & Canyonlands Red-Rock', 'kind' => 'Area guide', 'state' => ''];
  $kids = [['cluster:4', 'Moab', '/hub/?cluster=4', '', 96, false], ['cluster:3', 'Bluff', '/hub/?cluster=3', '', 21, false]];
} elseif ($which === 'community') {   // The Show Low District: named unlike its anchor town, found by cluster id
  $pdo->exec("UPDATE micro_clusters SET name = 'The Show Low District' WHERE id = 1");
  $p = ['level' => 'cluster', 'id' => 1, 'slug' => '1', 'name' => 'The Show Low District', 'kind' => 'Community guide', 'state' => 'AZ'];
  $kids = [['town:1', 'Show Low', '/hub/?town=show-low-az', '', 96, false], ['town:9', 'Lakeside', '/hub/?town=lakeside-az', '', 40, false]];
} elseif ($which === 'community-nation') {   // Window Rock: a community on the Navajo Nation's land (theme names only; 0066)
  $p = ['level' => 'cluster', 'id' => 2, 'slug' => '2', 'name' => 'Window Rock', 'kind' => 'Community guide', 'state' => 'AZ'];
  $kids = [['town:3', 'Window Rock', '/hub/?town=window-rock-az', '', 12, false]];
} else {
  $p = ['level' => 'town', 'id' => 2, 'slug' => 'bluff-ut', 'name' => 'Bluff', 'kind' => 'City guide', 'state' => 'UT'];
  $kids = [['town:4', 'Moab', '/hub/?town=moab-ut', '', 96, false]];
}
$blocks = [];
eval('?><?php ' . substr($next, 0));
$theme = $p['level'] === 'geo_hub' ? Themes::of($pdo, (int) $p['id']) : null;
ob_start(); eval('?>' . $tagsCode); $tags = ob_get_clean();
$head = $nextHead ?? Guides::TIERS[$p['level']][2];
$title = $p['name'];
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><?= tv_theme_tokens() ?><style>
body{margin:0;background:var(--tv-canvas,#F5EDDD);font-family:Inter,system-ui,sans-serif;color:var(--tv-ink)} .wrap{max-width:1200px;margin:0 auto;padding:1rem}
.hero{height:170px;border-radius:1rem;background:linear-gradient(90deg,#8B5A3C,#C8A06A);display:flex;align-items:flex-end;padding:1rem}.hero h1{color:#fff;font:700 1.9rem Georgia,serif;margin:0}
.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
@media (max-width:767px){.ta-work{--tv-pad:.85rem;padding:.8rem var(--tv-pad) 2rem}.ta-work .tv-bleed:not(.tv-bleed .tv-bleed){margin-left:calc(3px - var(--tv-pad));margin-right:calc(3px - var(--tv-pad));border-radius:.5rem}}
</style><?= str_replace('<style>', '<style>', $css[0]) ?></head><body><div class="wrap ta-work">
<div class="hero tv-bleed"><h1><?= tv_e($title) ?></h1></div>
<div class="gd-bar"><span class="gd-kind"><?= tv_e($theme ? $theme['kind_label'] : $p['kind']) ?></span><?php if ($theme && $theme['states']): ?><span class="gd-span">Spans <?= tv_e(implode(', ', $theme['states'])) ?></span><?php endif; ?></div>
<?= $tags ?>
<div class="gd-cols"><div class="gd"><section class="gd-sec tv-bleed" style="--ov:1;--ol:1"><h2>At a glance</h2><p>(the guide's other sections, unchanged)</p></section></div>
<aside class="gd-side"><section class="gd-sec tv-bleed<?= count($kids) > 8 ? ' gd-compact' : '' ?>" id="g-next" style="--ov:2;--ol:2"><h2><?= tv_e($head) ?></h2><?= $blocks['next'] ?? '' ?></section></aside></div>
</div>
<script><?= preg_match('~\(function \(\) \{   // r3c2: the state filter.*?\}\)\(\);~s', $src, $js) ? $js[0] : '' ?></script></body></html>
