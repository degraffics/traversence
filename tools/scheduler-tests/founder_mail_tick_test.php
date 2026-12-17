<?php
// #614/#1324/#1382: founder_mail_tick's cron line is held at its pace and put back when missing (Scheduler::CRITICAL). Run: php founder_mail_tick_test.php <root>/app
require __DIR__ . '/critical_pace_common.php';
exit(critical_pace_test((string) ($argv[1] ?? ''), 'founder_mail_tick'));
