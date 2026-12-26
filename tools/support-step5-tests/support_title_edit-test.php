<?php
// #2563's Done-when ("support_title_edit-test passes"): the ticket title's pencil, with a reason and Undo (design #2487 B15). Runs
// support_title_edit.php on <site root>/app (the stored title, safe twice; the applier and its Undo; the endpoint with a private ticket; the page and
// the tab), then, where Chromium and Playwright are installed, support_title_edit.mjs on the same copy (1280 and 390, through the real endpoint).
// release-send's runner has no Chromium: there the browser half is skipped and says so; the builder and Release & QA run it.
//   MYSQL_TEST_DSN=… php support_title_edit-test.php <site root>/app [<site root>/website] [<shots dir>]
declare(strict_types=1);
$app = (string) ($argv[1] ?? ''); $web = (string) ($argv[2] ?? '') ?: dirname(rtrim($app, '/')) . '/website';
$out = sys_get_temp_dir() . '/sq-title-edit-' . getmypid(); @mkdir($out, 0777, true);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/support_title_edit.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($web) . ' ' . escapeshellarg($out), $code);
if ($code !== 0) exit($code);
exec('node -e ' . escapeshellarg("require(require('module').createRequire(process.cwd() + '/x').resolve('playwright'))") . ' 2>/dev/null', $o, $pw);
if ($pw !== 0) { echo "SKIP the browser half (support_title_edit.mjs): no Playwright here\n"; exit(0); }
passthru('node ' . escapeshellarg(__DIR__ . '/support_title_edit.mjs') . ' ' . escapeshellarg($out) . (isset($argv[3]) ? ' ' . escapeshellarg((string) $argv[3]) : ''), $code);
exit($code);
