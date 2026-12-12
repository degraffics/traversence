<?php
// #708: the byte check marks a release's delivery record (deliveries/<zip stem>.json) live (ReleaseWatch::markDelivery),
// against a fake GitHub. No database needed.   php tools/delivery-live-tests/mark.php <app folder>
$app = rtrim($argv[1] ?? '', '/');
putenv('TV_TEST=1'); putenv('GITHUB_DOCS_TOKEN=test-not-real'); putenv('STAGING=0');
require_once $app . '/lib/ReleaseWatch.php'; require_once $app . '/lib/DocsRepo.php';
$fails = 0;
function ok(bool $c, string $w): void { global $fails; echo ($c ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$c) $fails++; }
$root = sys_get_temp_dir() . '/dl-live-' . getmypid(); @mkdir($root . '/app/lib', 0777, true);
file_put_contents($root . '/app/lib/X.php', "<?php // x\n");
$good = hash('sha256', "<?php // x\n");
$store = []; $puts = [];
ReleaseWatch::$fake = fn ($m, $u, $j) => [500, ''];
DocsRepo::$fake = function ($m, $u, $j) use (&$store, &$puts) {
    if (!preg_match('#/contents/([^?]+)#', $u, $x)) return [500, ''];
    $p = $x[1];
    if ($m === 'GET') return isset($store[$p]) ? [200, json_encode(['encoding' => 'base64', 'content' => base64_encode($store[$p]), 'sha' => 's1'])] : [404, '{}'];
    $puts[] = $p; $store[$p] = base64_decode($j['content']); return [200, json_encode(['commit' => ['html_url' => 'u']])];
};
$m = new ReflectionMethod('ReleaseWatch', 'markDelivery'); $m->setAccessible(true);
$rec = fn ($files, $status = 'pending') => json_encode(['zip' => '0175-paused.zip', 'built_on' => 'x', 'recorded' => 'y', 'note' => '', 'status' => $status, 'live_in' => '', 'files' => $files]);
$r = ['id' => 77, 'zip_name' => '0175-paused.zip'];
$run = function (string $text, array $rel = null) use ($m, $r, $root, &$store, &$puts) {
    $store = ['deliveries/0175-paused.json' => $text]; $puts = []; $m->invoke(null, $rel ?? $r, 'abcdef1234', $root); return json_decode($store['deliveries/0175-paused.json'], true);
};
$d = $run($rec(['app/lib/X.php' => ['sha256' => $good, 'live' => false]]));
ok($d['status'] === 'live' && $d['files']['app/lib/X.php']['live'] === true && str_contains($d['live_in'], 'Release #77') && str_contains($d['live_in'], 'abcdef1'), 'all files match: record is live');
ok(is_array($d['files']) && array_keys($d['files']) === ['app/lib/X.php'], 'files stay a map');
$d = $run($rec(['app/lib/X.php' => ['sha256' => str_repeat('0', 64), 'live' => false]])); ok($d['status'] === 'pending' && !$puts, 'sha mismatch: unchanged');
$d = $run($rec(['app/lib/X.php' => ['sha256' => $good, 'live' => false], 'app/lib/Z.php' => ['sha256' => $good, 'live' => false]])); ok($d['status'] === 'pending' && !$puts, 'a file the live copy lacks: unchanged');
$d = $run($rec(['app/lib/X.php' => ['sha256' => $good, 'live' => false], 'app/migrations/1.sql' => ['sha256' => $good, 'live' => false]])); ok($d['status'] === 'pending' && !$puts, 'a file not compared (migration): unchanged');
$d = $run($rec(['app/lib/X.php' => ['sha256' => $good, 'live' => true]], 'live')); ok(!$puts, 'already live: nothing written');
$store = []; $puts = []; $m->invoke(null, $r, 'abcdef1', $root); ok(!$puts, 'missing record: no-op');
putenv('STAGING=1'); $d = $run($rec(['app/lib/X.php' => ['sha256' => $good, 'live' => false]])); ok($d['status'] === 'pending' && !$puts, 'staging: unchanged'); putenv('STAGING=0');
$d = $run($rec(['app/lib/X.php' => ['sha256' => $good, 'live' => false]]), ['id' => 78, 'zip_name' => '../x/0175-paused.zip']); ok($puts === ['deliveries/0175-paused.json'], 'a path in the zip name is reduced to its stem, never a subfolder');
ok(!DocsRepo::saveDelivery('deliveries/sub/a.json', '{}', 'm')['ok'] && !DocsRepo::saveDelivery('deliveries/../a.json', '{}', 'm')['ok'] && !DocsRepo::saveDelivery('deliveries/a..b.json', '{}', 'm')['ok'] && !DocsRepo::saveDelivery('x/a.json', '{}', 'm')['ok'], 'saveDelivery rejects subfolders, .. and other folders');
ok(DocsRepo::saveDelivery('deliveries/0175-paused.json', '{}', 'm')['ok'], 'saveDelivery accepts deliveries/<stem>.json');
echo $fails ? "$fails FAILED\n" : "all passed\n"; exit($fails ? 1 : 0);
