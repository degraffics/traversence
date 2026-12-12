<?php
// Ticket #51: a scheduled job (the command line, no staff session) is no longer the Founder. Access::who() is nobody; a job
// names its level once (Access::actAs, never above executive) and can() runs as canAs; the four Releases perms and
// SystemStart/Preflight/ClientOrders/StagingSite each give a named level on the CLI. Needs the test MariaDB (DB_* env).
// Run: php cron.php <app root> (e.g. traverse-3way-sync/sync-app)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/admin/Access.php')) { fwrite(STDERR, "usage: php cron.php <app>\n"); exit(2); }
require_once $app . '/lib/Database.php'; require_once $app . '/admin/Access.php';
foreach (['SystemStart', 'Preflight', 'ClientOrders', 'StagingSite', 'Releases'] as $c) require_once $app . '/lib/' . $c . '.php';
$pdo = Database::connection(); $pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE staff_accounts (id INT PRIMARY KEY, user_id INT, status VARCHAR(12), role VARCHAR(12), level VARCHAR(12), department VARCHAR(8), assists INT NULL, name VARCHAR(60))");
Access::$cliTest = true; unset($_SESSION);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
$t('no session on the CLI: who() is nobody', Access::who() === ['', '']);
$t('… can() refuses an ordinary action', Access::can('config.preflight', ['min' => 'staff', 'depts' => []])[0] === false);
$t('actAs refuses the Founder', Access::actAs('founder') === false && Access::acting() === null);
$t('Releases::can with no named level: the job\'s own executive level passes', Releases::can('releases.publish')[0] === true);
$t('… and nobody passes as the Founder: isFounder() false', Access::isFounder() === false);
$t('SystemStart::can: executive passes', SystemStart::can()[0] === true);
$t('Preflight::can: executive passes', Preflight::can()[0] === true);
$t('ClientOrders::canRelease: named level, executive-min rule refuses staff-fin', ClientOrders::canRelease()[0] === false);
$t('StagingSite::canManage: a job is refused', StagingSite::canManage()[0] === false);
$t('Access::can for staging stays refused', Access::can('config.staging', ['min' => 'founder', 'depts' => []])[0] === false);
$t('actAs(executive) passes config.preflight', Access::actAs('executive', '') && Access::can('config.preflight', ['min' => 'executive', 'depts' => []])[0] === true);
$t('… but refuses config.staging (founder-only)', Access::can('config.staging', ['min' => 'founder', 'depts' => []])[0] === false);
$t('… and Releases::can with a named level follows it: a Founder-only perm stays refused', Releases::can('releases.publish')[0] === false);
Access::actAs(null);
$t('cleared: nobody again', Access::who() === ['', ''] && Access::acting() === null);
Access::actAs('staff', 'fin');
$t('actAs(staff,fin): passes a staff-fin rule, refuses an executive one', Access::can('x.y', ['min' => 'staff', 'depts' => ['fin']])[0] === true && Access::can('config.preflight', ['min' => 'executive', 'depts' => []])[0] === false);
$pdo->exec('DROP DATABASE IF EXISTS lv_main');
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
