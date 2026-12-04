<?php
// app/scripts/batch_tick.php — looks at each Message Batch the site sent (BatchRun::tick; decisions/0182 release 1, ticket #286):
// every minute on the live site; it exits on staging (Scheduler::NOT_ON_STAGING), where nothing is sent.
//   * * * * * php /path/to/app/scripts/batch_tick.php   (Scheduler::JOBS 'batch_tick', added by Scheduler::sync())
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Staging.php';
if (Staging::here()) exit(0);
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
Scheduler::run('batch_tick');
require_once __DIR__ . '/../lib/BatchRun.php';
try { echo implode("\n", BatchRun::tick(Database::connection())), "\n"; }
catch (Throwable $e) { error_log('batch_tick: ' . $e->getMessage()); echo "batch_tick stopped: the ledger isn't ready.\n"; }
