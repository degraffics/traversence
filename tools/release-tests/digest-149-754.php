<?php
// #754: the daily digest's releases section (what went live, per day, median inbox to Live); #149: tick publishes a passed agent release.
// Run: DB_DATABASE=lv_main php digest-149-754.php <root>/app   (resets lv_main)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage\n"); exit(2); }
foreach (["DB_HOST" => "127.0.0.1", "DB_USERNAME" => "tv", "DB_PASSWORD" => "tv", "DB_DATABASE" => "lv_main"] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/DailyReport.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4'); $pdo->exec('USE lv_main');
$n = 0; $bad = 0; $ok = function (bool $c, string $m) use (&$n, &$bad) { $n++; if (!$c) $bad++; echo ($c ? '  ok  ' : '  FAIL ') . $m . "\n"; };
$ok(Releases::medianOf([]) === null, 'median of none is null');
$ok(Releases::medianOf([5, 1, 9]) === 5, 'median of three');
$ok(Releases::medianOf([4, 10]) === 7, 'median of two is the mean');
Releases::ensure($pdo);
$ins = $pdo->prepare("INSERT INTO site_releases (title, zip_name, state, created_at, updated_at, live_at) VALUES (?, ?, 'live', ?, NOW(), ?)");
$t = fn (int $minAgo) => gmdate('Y-m-d H:i:s', time() - $minAgo * 60);
$ins->execute(['A', 'a.zip', $t(130), $t(120)]);   // 10 min, 2 h ago
$ins->execute(['B', 'b.zip', $t(70), $t(30)]);     // 40 min, 30 min ago
$ins->execute(['Old', 'o.zip', $t(3 * 1440 + 60), $t(3 * 1440)]);   // 60 min, 3 days ago: counted in the median, not listed
$d = Releases::digest($pdo);
$ok(count($d['live']) === 2, 'two in the last 24 hours are listed');
$ok($d['n'] === 3 && $d['median_min'] === 40, 'median of 10, 40, 60 is 40: ' . json_encode($d));
$ok($d['per_day'] === 0.4, 'releases per day over 7 days: ' . $d['per_day']);
$line = DailyReport::releaseLine($d);
$ok(str_contains($line, 'median inbox to Live: 40 min'), $line);
$r = ['subject' => 's', 'date' => 'd', 'clear' => true, 'sections' => [], 'status' => [], 'bad' => [], 'control' => [], 'alarms' => [], 'yesterday' => [], 'hour' => 5, 'base' => 'https://x', 'releases' => $d];
$ok(str_contains(DailyReport::text($r), 'WENT LIVE (2)') && str_contains(DailyReport::html($r), 'Went live'), 'the digest text and html carry the section');
$ok(!str_contains(file_get_contents($app . '/lib/Releases.php'), "'is live'"), 'no per-release Live email in Releases');
$src = file_get_contents($app . '/lib/Releases.php');
$ok(str_contains($src, "elseif (\$why === '' && !str_starts_with(self::lastWord(\$r), 'Passed on staging, but its publish was refused'))"), 'tick publishes an agent release whose gate says publish alone (#149)');
echo "\n$n checks, $bad failed\n"; exit($bad ? 1 : 0);
