<?php
// Ticket #86 (C.7): Get Local's filter at about 10,000 listings. Seeds 10,000 public listings (with city, state, category,
// phone and hours) and times /api/search_listings.php with a category, a place and an open-now filter, each against its limit.
// On MariaDB or MySQL:  php directory-filter-10k.php <root>
//   <root> holds app/ and website/, with a .env two folders above <root> (four above <root>/app/lib) naming a test database
//   that has the live tables' structure (entities, entity_metadata, categories, zip_coordinates…). It empties and fills its
//   own rows in entities, entity_metadata, categories and zip_coordinates there. Never run it on a live database.
// Limits (seconds, the endpoint alone, warm; the live measure at 10,000 rows goes on the ticket): LIMIT_S below.
declare(strict_types=1);
$root = rtrim($argv[1] ?? '', '/');
if ($root === '' || !is_file("$root/website/api/search_listings.php")) { fwrite(STDERR, "usage: php directory-filter-10k.php <root>\n"); exit(2); }

if (($argv[2] ?? '') === '--call') {   // child: one request, JSON out (the endpoint exits, so each call is its own process)
    parse_str($argv[3] ?? '', $_GET);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    chdir("$root/website/api");
    require "$root/website/api/search_listings.php";
    exit;
}

require "$root/app/lib/Database.php";
$pdo = Database::connection();
$name = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if (!preg_match('/^(tvh|lv_main|dir10k|test|tv_test)/i', $name)) { fwrite(STDERR, "refusing: $name doesn't look like a test database\n"); exit(2); }

const LIMIT_S = ['category' => 1.0, 'place' => 1.0, 'open_now' => 1.5, 'category_place_open' => 1.5];
const N = 10000;
$ok = 0; $bad = 0;
function t(string $n, bool $c, string $extra = '') { global $ok, $bad; echo ($c ? 'ok   ' : 'FAIL ') . $n . ($extra !== '' ? "  ($extra)" : '') . "\n"; $c ? $ok++ : $bad++; }

// ---- seed ---------------------------------------------------------------------------------------------------------------
foreach (['entity_metadata', 'entities', 'categories', 'zip_coordinates'] as $tb) $pdo->exec("DELETE FROM $tb");
$pdo->exec("INSERT INTO categories (id, parent_id, slug, name, is_active) VALUES (1, NULL, 'food-and-dining', 'Food and Dining', 1)");
$cats = [];
for ($i = 0; $i < 12; $i++) {
    $id = 10 + $i; $cats[] = $id;
    $pdo->exec("INSERT INTO categories (id, parent_id, slug, name, is_active) VALUES ($id, " . ($i < 4 ? 1 : 'NULL') . ", 'kind-$i', 'Kind $i', 1)");
}
$towns = [['Wausau', 'WI', '54401', 44.9591, -89.6301], ['Stevens Point', 'WI', '54481', 44.5236, -89.5746], ['Rhinelander', 'WI', '54501', 45.6366, -89.4115],
          ['Marshfield', 'WI', '54449', 44.6688, -90.1718], ['Antigo', 'WI', '54409', 45.1405, -89.1488]];
foreach ($towns as [$c, $s, $z, $la, $lo]) $pdo->prepare('INSERT INTO zip_coordinates (country_code, zip, city, state, state_code, latitude, longitude) VALUES ("US", ?, ?, ?, ?, ?, ?)')->execute([$z, $c, $s, $s, $la, $lo]);
$hoursSet = ['Mon-Fri 8am-5pm', 'Daily 7am-9pm', 'Mon-Sat 9am-6pm', 'Open 24 hours', 'Sat 9am-1pm', 'Mon-Fri 6am-3pm'];
$pdo->beginTransaction();
$ie = $pdo->prepare("INSERT INTO entities (id, entity_type, name, category_id, latitude, longitude, status, is_suppressed, primary_zip) VALUES (?, 'merchant', ?, ?, ?, ?, 'verified', 0, ?)");
$im = $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value) VALUES (?, ?, ?)');
for ($i = 1; $i <= N; $i++) {
    $tw = $towns[$i % 5]; $cat = $cats[$i % 12];
    $ie->execute([$i, "Business $i Co", $cat, $tw[3] + (($i % 97) - 48) / 1500, $tw[4] + (($i % 89) - 44) / 1500, $tw[2]]);
    foreach (['city' => $tw[0], 'state' => $tw[1], 'phone' => '715-555-' . str_pad((string) ($i % 10000), 4, '0', STR_PAD_LEFT), 'address' => "$i Main St",
              'description' => "A listing number $i for the filter test."] as $k => $v) $im->execute([$i, $k, json_encode($v)]);
    if ($i % 5 !== 0) $im->execute([$i, 'hours', json_encode($hoursSet[$i % 6])]);
}
$pdo->commit();
$pdo->exec('ANALYZE TABLE entities, entity_metadata, categories');

// ---- time each request ----------------------------------------------------------------------------------------------------
function call(string $root, string $qs): array {
    $t = microtime(true);
    $out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($root) . ' --call ' . escapeshellarg($qs) . ' 2>/dev/null');
    $s = microtime(true) - $t;
    $j = json_decode((string) substr((string) $out, (int) strpos((string) $out, '{')), true);
    return [$j, $s];
}
$wed10 = 'at=3,600';   // Wednesday 10:00
$cases = [
    'category'            => 'category=kind-5&per_page=25',
    'place'               => 'city=Wausau&state=WI&radius=10&per_page=25',
    'open_now'            => "open=now&$wed10&category=food-and-dining&per_page=25",
    'category_place_open' => "category=kind-5&city=Wausau&state=WI&radius=25&open=now&$wed10&per_page=25",
];
call($root, 'category=kind-5&per_page=1');   // warm
$report = [];
foreach ($cases as $k => $qs) {
    $best = 1e9; $j = null;
    for ($r = 0; $r < 3; $r++) { [$j, $s] = call($root, $qs); $best = min($best, $s); }
    $report[$k] = round($best, 3);
    t("$k: answers", is_array($j) && ($j['success'] ?? false) === true && (int) ($j['total'] ?? 0) > 0, 'total ' . ($j['total'] ?? '?'));
    t("$k: under " . LIMIT_S[$k] . ' s at ' . N . ' rows', $best < LIMIT_S[$k], sprintf('%.3f s', $best));
}
// the answers are right, not only quick
[$j] = call($root, 'category=kind-5&per_page=100');
$allKind5 = true; foreach ($j['listings'] ?? [] as $l) if (($l['category'] ?? '') !== 'Kind 5') $allKind5 = false;
t('category: every result is the kind asked for', $allKind5 && count($j['listings'] ?? []) > 0);
[$j] = call($root, "open=now&at=0,600&category=food-and-dining&per_page=100");   // Sunday 10:00: only Daily / 24 hours
$sunOk = true; foreach ($j['listings'] ?? [] as $l) { $h = $hoursSet[((int) $l['id']) % 6]; if (!in_array($h, ['Daily 7am-9pm', 'Open 24 hours'], true)) $sunOk = false; }
t('open now: Sunday morning lists only places open then', $sunOk && count($j['listings'] ?? []) > 0);
[$j] = call($root, 'category=nope-not-a-kind');
t('an unknown kind matches nothing', ($j['success'] ?? false) && (int) ($j['total'] ?? -1) === 0);

echo 'TIMES ' . json_encode($report) . "\n";
echo "\n$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
