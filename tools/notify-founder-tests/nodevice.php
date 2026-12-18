<?php
// #2283: a push that would go by default but has no device writes a 'skipped' push route (the Sent log says why); with a device, none.
// Run: php nodevice.php <root>/app   (SQLite stand-in for comms_route and push_subs; needs php-sqlite)
declare(strict_types=1);
$src = rtrim((string) realpath($argv[1] ?? ''), '/'); if (!is_file($src . '/lib/Notify.php')) { fwrite(STDERR, "usage: php nodevice.php <root>/app\n"); exit(2); }
require_once $src . '/lib/Notify.php';
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE comms_route (id INTEGER PRIMARY KEY, message_id INT, via TEXT, stage TEXT, detail TEXT, provider_id TEXT, happened_at TEXT)');
$pdo->exec('CREATE TABLE push_subs (id INTEGER PRIMARY KEY, user_id INT, failed_at TEXT)');
$m = new ReflectionMethod('Notify', 'noDevice'); $m->setAccessible(true);
$rows = fn () => $pdo->query("SELECT stage, detail FROM comms_route WHERE via='push'")->fetchAll(PDO::FETCH_ASSOC);
$fail = 0; $t = function (string $n, bool $ok) use (&$fail) { echo ($ok ? '  ok  ' : 'FAIL  ') . $n . "\n"; if (!$ok) $fail++; };
$m->invoke(null, $pdo, 1, 7, 'founder.message');
$r = $rows(); $t('no device, founder.message: one skipped push route naming the page', count($r) === 1 && $r[0]['stage'] === 'skipped' && str_contains($r[0]['detail'], '/user/dashboard.php'));
$pdo->exec("INSERT INTO push_subs (user_id, failed_at) VALUES (8, NULL)");
$m->invoke(null, $pdo, 2, 8, 'founder.message'); $t('with a device: no route written', count($rows()) === 1);
$m->invoke(null, $pdo, 3, 7, 'sitehealth.finding'); $t('a no-push kind: nothing written', count($rows()) === 1);
echo $fail ? "FAILED $fail\n" : "all ok\n"; exit($fail ? 1 : 0);
