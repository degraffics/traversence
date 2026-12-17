<?php
// #614/#1324/#1382: work_orders_tick's cron line is held at its pace and put back when missing (Scheduler::CRITICAL). Run: php work_orders_tick_late_test.php <root>/app
require __DIR__ . '/critical_pace_common.php';
exit(critical_pace_test((string) ($argv[1] ?? ''), 'work_orders_tick'));
