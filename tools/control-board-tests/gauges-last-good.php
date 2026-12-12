<?php
// #698: the Control Board shows the last good gauges with their age and names a failed read; with no copy it never draws 0%.
// Run: php gauges-last-good.php <root>/app
declare(strict_types=1);
$app = $argv[1];
require_once $app . '/lib/Database.php'; $pdo = Database::connection();
require_once $app . '/admin/widgets.php'; require_once $app . '/ui/app-shell.php'; $_SESSION = ['csrf_token' => 'x'];
require_once $app . '/admin/preflight-console.php'; require_once $app . '/admin/control-console.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 800) : '') . "\n"; } };
$pdo->exec('CREATE TABLE IF NOT EXISTS page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)');
$tmp = sys_get_temp_dir() . '/gauges-lg-' . getmypid(); @mkdir($tmp); ControlGauges::$fileCache = $tmp;
$reset = function () use ($pdo) { $pdo->exec("DELETE FROM page_cache WHERE cache_key LIKE 'gauges:%'"); ControlGauges::forget(); };
$deliver = function () use ($pdo) { return tv_cb_deliver($pdo, [], [], []); };
$file = dirname(__DIR__, 2) . '/site-audit/results/gauges.json';

// 1. a good read, then a failed one: the last good values, their age, the cause
$reset(); ControlGauges::$source = $file; $good = $deliver();
$t('1a. a healthy read draws its gauges and no warning', !str_contains($good, 'data-tv-status="warn"') && !str_contains($good, 'data-tv-status="bad"') && str_contains($good, 'cb-gc'));
$pdo->exec("DELETE FROM page_cache WHERE cache_key='gauges:now'"); ControlGauges::forget(); ControlGauges::$source = $tmp . '/gone.json';
$html = $deliver(); $src = ControlGauges::source($pdo);
$t('1b. the failed read keeps the last good copy with its age', $src['ok'] && $src['kept'] && is_int($src['age_s']), $src);
$t('1c. a warning names the cause and the age', str_contains($html, 'data-tv-status="warn"') && str_contains($html, 'Showing the last good gauges') && str_contains($html, 'isn&#039;t there') || str_contains($html, "isn't there") && str_contains($html, ' ago') || str_contains($html, 'just now'), substr($html, 0, 600));
$t("1d. the cards still carry the last good values", substr_count($html, "cb-gc\"") === substr_count($good, "cb-gc\"") && substr_count($html, "no reading") === substr_count($good, "no reading"), [substr_count($html, "cb-gc\""), substr_count($good, "cb-gc\""), substr_count($html, "no reading"), substr_count($good, "no reading")]);

// 2. a failed read, no copy: a bad notice naming the cause, no "0 percent", "no reading" cards
$reset(); ControlGauges::$source = $tmp . '/gone.json'; $none = $deliver();
$t('2a. a bad notice names the cause', str_contains($none, 'data-tv-status="bad"') && str_contains($none, 'Gauges not read') && (str_contains($none, 'isn&#039;t there') || str_contains($none, "isn't there")), substr($none, 0, 600));
$t('2b. no card says "0 percent"', !str_contains($none, ' 0 percent') && !str_contains($none, ': 0 percent'));
$t('2c. every card says "not read"/"no reading"', str_contains($none, 'not read') && str_contains($none, 'no reading'));
$rt = ControlGauges::runtime($pdo);
$t('2d. no gauge has a score', $rt && count(array_filter($rt, fn ($g) => $g['score'] !== null)) === 0);
echo "$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
