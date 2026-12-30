<?php
// Support #58 (release cart-sweep-58): cart_hold_tick's cron line is held at its every-minute pace and put back when missing (Scheduler::CRITICAL),
// so a left cart order's card hold ends within a minute of its window (the CTO's 22613). Run: php cart-hold-tick-schedule-test.php <root>/app
require __DIR__ . '/critical_pace_common.php';
exit(critical_pace_test((string) ($argv[1] ?? ''), 'cart_hold_tick'));
