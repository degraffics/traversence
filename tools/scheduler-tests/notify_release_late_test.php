<?php
// #614/#1324/#1382: notify_release's cron line is held at its pace and put back when missing (Scheduler::CRITICAL). Run: php notify_release_late_test.php <root>/app
require __DIR__ . '/critical_pace_common.php';
exit(critical_pace_test((string) ($argv[1] ?? ''), 'notify_release'));
