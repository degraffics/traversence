<?php
// Ticket #57: the two 6:13 jobs (Plans and renewals = billing_tick, Earned storage = earned_storage_tick) never started on live.
// billing_tick had no class and no AUTO line (only a hand-made cron line ran it); earned_storage_tick was Heavy, which runs only 1-5 am.
// Both are Routine now: due when a moment of their schedule has passed since their last start (a missed 6:13 is made up).
// Run: DB_HOST=127.0.0.1 DB_DATABASE=tvh DB_USERNAME=tv DB_PASSWORD=tv php r57-613.php <root>/app
declare(strict_types=1);
$app = $argv[1]; $pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/Dispatcher.php';
$az = fn (string $s) => (new DateTimeImmutable($s, new DateTimeZone('America/Phoenix')))->getTimestamp();
$t('billing_tick is a Routine job', (Dispatcher::CLASS_OF['billing_tick'] ?? '') === 'routine');
$t('earned_storage_tick is a Routine job, not Heavy (Heavy runs 1-5 am only)', (Dispatcher::CLASS_OF['earned_storage_tick'] ?? '') === 'routine');
$t('billing_tick is in AUTO (its line put back if missing)', in_array('billing_tick', Scheduler::AUTO, true));
$t('billing_tick never gets a staging copy (money)', in_array('billing_tick', Scheduler::NOT_ON_STAGING, true));
$t('both run daily at 6:13', Dispatcher::cronOf('billing_tick') === Dispatcher::cronOf('earned_storage_tick') && Dispatcher::cronOf('billing_tick')[0] === '13' && Dispatcher::cronOf('billing_tick')[1] === '6');
foreach (['billing_tick', 'earned_storage_tick'] as $j) {
    $last = $az('2026-12-17 06:14');
    $t("$j: not due before 6:13 the next day", Dispatcher::dueAt($j, $last, $az('2026-12-18 06:12')) === null);
    $t("$j: due at 6:13", Dispatcher::dueAt($j, $last, $az('2026-12-18 06:15')) === $az('2026-12-18 06:13'));
    $t("$j: a missed 6:13 is still due at 9:00 (made up)", Dispatcher::dueAt($j, $last, $az('2026-12-18 09:00')) === $az('2026-12-18 06:13'));
    $t("$j: once run that morning, not due again", Dispatcher::dueAt($j, $az('2026-12-18 06:15'), $az('2026-12-18 09:00')) === null);
}
$t('no automatic job lacks a class', count(array_diff(array_diff(Scheduler::AUTO, Dispatcher::SELF), array_keys(Dispatcher::CLASS_OF))) === 0);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
