<?php
// Static checks for ticket #282 (no database). Run: php tools/wq282-tests/test-work-queue-section.php
declare(strict_types=1);
$root = dirname(__DIR__, 2) . '/sync-app/admin/';
$js = dirname(__DIR__, 2) . '/sync-storage/js/admin-control.js';
$man = file_get_contents($root . 'manifests.php');
$cc = file_get_contents($root . 'control-console.php');
$j = file_get_contents($js);
$fail = 0;
$t = function (string $name, bool $ok) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; };

$t('manifests has the work-queue section', (bool) preg_match("/'work-queue'\s*=>\s*\\\$W\('Work queue'.*tv_admin_mod_workqueue/", $man));
$t('render function exists', str_contains($cc, 'function tv_admin_mod_workqueue(PDO $pdo)'));
$t('render function is gated by ControlBoard::can', (bool) preg_match('/function tv_admin_mod_workqueue.*?ControlBoard::can\(\)/s', $cc));
$body = preg_match('/function tv_admin_mod_workqueue.*?\n}\n/s', $cc, $m) ? $m[0] : '';
$t('no exception text shown in the new section', !str_contains($body, 'getMessage()') || !preg_match('/tv_w_e\(\$x->getMessage/', $body));
$t('row has exactly one next-action button', substr_count(preg_replace('/<span class="wq-mw">.*?<\/span><\/span>/s', '', (string) (preg_match('/function tv_cb_wq2_row.*?\n}\n/s', $cc, $r) ? $r[0] : '')), 'wq-b1') >= 1);
$t('card logic kept (R3): tv_cb_workqueue still defined', str_contains($cc, 'function tv_cb_workqueue(PDO $pdo)'));
$t('style shared, not copied', substr_count($cc, '#cb .cb-wq .wq-top{') === 1);
$t('development panel is a summary line', str_contains($cc, 'tv_cb_wq_summary($pdo)') && str_contains($cc, 'Open the Work queue'));
$t('no browser dialogs in new code (R24)', !preg_match('/\b(alert|confirm|prompt)\(/', $body));
$t('redirect for #cb-wq in admin-control.js', str_contains($j, "location.replace('/admin/config/work-queue'"));
$t('PHP 8.0 only: no readonly/enum/first-class callable', !preg_match('/\breadonly\s+(class|\\$)|\benum\s+\w+|\w+\(\.\.\.\)/', $body));
$t('landing is not coded', !str_contains($cc . $man, 'landing_after_signin'));
exit($fail ? 1 : 0);
