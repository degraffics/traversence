<?php
// #51: a scheduled job is never the Founder. With no staff session on the command line, Access::who() is nobody unless the job
// named its level (Access::actAs, or its script's Access::CRON_LEVELS entry); a named level is never above executive.
// Run: php cron.php <the build's app/ folder>   (no database needed: a failed rules read falls to each action's default)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/admin/Access.php')) { fwrite(STDERR, "usage: php cron.php <app>\n"); exit(2); }
require_once $app . '/lib/Database.php'; require_once $app . '/admin/Access.php'; require_once $app . '/lib/Workspaces.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
$r = new ReflectionClass('Access');
foreach (['staff' => null, 'loaded' => true, 'failed' => false, 'rules' => []] as $k => $v) { $p = $r->getProperty($k); $p->setAccessible(true); $p->setValue(null, $v); }
Access::$cliTest = true; $_SERVER['argv'][0] = 'unlisted_tick.php';
$exec = ['min' => 'executive', 'depts' => []]; $fnd = ['min' => 'founder', 'depts' => []];
$t('no session, no named level: who() is nobody', Access::who() === ['', ''], Access::who());
$t('… can() refuses', Access::can('config.preflight', $exec)[0] === false);
$t('… even an action anyone may take', Access::can('x.y')[0] === false);
$t('actAs above executive is refused', Access::actAs('founder', '') === false && Access::who() === ['', '']);
$t('actAs(executive) passes config.preflight', Access::actAs('executive', '') && Access::can('config.preflight', $exec)[0] === true);
$t('… as executive, never the Founder', Access::who() === ['executive', '']);
Access::actAs(null);
$t('cleared: refused again', Access::can('config.preflight', $exec)[0] === false);
Access::actAs('staff', 'fin');
$t('staff-fin passes a staff-fin rule', Access::can('backoffice.x', ['min' => 'staff', 'depts' => ['fin']])[0] === true);
$t('staff-fin refuses release_unpaid (executive)', Access::can('backoffice.release_unpaid', $exec)[0] === false);
Access::actAs(null);
$_SERVER['argv'][0] = '/x/app/scripts/qb_orders_tick.php';
$t('qb_orders_tick names staff-fin: refused release_unpaid', Access::can('backoffice.release_unpaid', $exec)[0] === false && Access::who() === ['staff', 'fin']);
$_SERVER['argv'][0] = '/x/app/scripts/system_start_tick.php';
$t('system_start_tick names executive: passes config.automation', Access::can('config.automation', $exec)[0] === true);
foreach (['dispatch_fast', 'team_tick', 'staging_push_tick', 'work_orders_tick'] as $s) { $_SERVER['argv'][0] = "$s.php"; $t("$s names no level: nothing passes", Access::can('config.preflight', $exec)[0] === false); }
foreach (Access::CRON_LEVELS as $s => [$lv]) $t("$s never above executive", (Access::RANK[$lv] ?? 99) <= Access::RANK['executive']);
// Releases::can: no named level is refused (the old cli shortcut said yes)
$_SERVER['argv'][0] = 'unlisted_tick.php';
require_once $app . '/lib/Releases.php';
$t('Releases::can refuses a job with no named level', Releases::can('releases.publish')[0] === false);
$_SERVER['argv'][0] = 'releases_tick.php';
$t('Releases::can passes releases_tick as executive only', Releases::can('releases.publish')[0] === true && Access::who() === ['executive', '']);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
