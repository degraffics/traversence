<?php
// #1053: pay_wait_tick's cron line is held at its 15-minute pace and put back when missing (Scheduler::CRITICAL). Run: php pay-wait-tick-schedule-test.php <root>/app
require __DIR__ . '/critical_pace_common.php';
exit(critical_pace_test((string) ($argv[1] ?? ''), 'pay_wait_tick'));
