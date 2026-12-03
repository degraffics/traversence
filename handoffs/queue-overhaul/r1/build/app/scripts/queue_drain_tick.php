<?php
// app/scripts/queue_drain_tick.php — the Work queue's drain (QueueDispatch::drain; Jason, 2026-12-03 §1): every 10 minutes on
// the live site, $0 (no AI), each ticket at most once an hour. Live only: it exits on staging (Scheduler::NOT_ON_STAGING), where
// the Team's runner works instead.
//   */10 * * * * php /path/to/app/scripts/queue_drain_tick.php   (Scheduler::JOBS 'queue_drain_tick', added by Scheduler::sync())
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Staging.php';
if (Staging::here()) exit(0);
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
Scheduler::run('queue_drain_tick');
require_once __DIR__ . '/../lib/QueueDispatch.php';
echo implode("\n", QueueDispatch::drain(Database::connection())), "\n";
