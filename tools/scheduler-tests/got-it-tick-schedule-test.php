<?php
// #1380: got_it_tick's cron line is held at its hourly pace and put back when missing (Scheduler::CRITICAL). Run: php got-it-tick-schedule-test.php <root>/app
require __DIR__ . '/critical_pace_common.php';
exit(critical_pace_test((string) ($argv[1] ?? ''), 'got_it_tick'));
