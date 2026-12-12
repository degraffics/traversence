<?php
// Ticket #51 / #379: a scheduled job's caller of Access::can() is named (Access::cron) and never reachable from the web.
// No database needed: the staff lookup is stood in through reflection. Run: php cron.php <app dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/admin/Access.php')) { fwrite(STDERR, "usage: php cron.php <app dir>\n"); exit(2); }
require_once $app . '/admin/Access.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
$set = function (string $p, $v) { $r = new ReflectionProperty(Access::class, $p); $r->setAccessible(true); $r->setValue(null, $v); };
$set('loaded', true); $set('staff', null); $set('failed', false);

Access::$cliTest = false;
$t('web, no staff session: cron() refuses', Access::cron('x.job')[0] === false);
$t('web: can() still refuses with no staff session', Access::can('releases.publish')[0] ?? false ? false : true);
$t('web: nothing recorded', Access::cronCalls() === []);

Access::$cliTest = true;
$t('cli, no staff, named: cron() passes', Access::cron('releases.publish') === [true, '']);
$t('cli: an empty name is refused', Access::cron('  ')[0] === false);
$t('cli: the name is recorded', Access::cronCalls() === ['releases.publish'], Access::cronCalls());

$set('failed', true);
$t('cli: a failed staff lookup is refused', Access::cron('y')[0] === false);
$set('failed', false); $set('staff', ['id' => 7]);
$t('cli with a staff session: cron() refuses', Access::cron('z')[0] === false);
echo "$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
