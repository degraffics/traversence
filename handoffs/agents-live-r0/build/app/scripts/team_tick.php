<?php
// app/scripts/team_tick.php — the Team's runner (decisions/0179's Piece 2, P2-3; TeamRunner): while the switch team_runner is on,
// one ticket and one step a run, on the live site against the live Work queue and on staging (decisions/0182 release 0). It is
// the 5-minute backstop: each ticket's own events (QueueDispatch::dispatch, ::record) run its step at once (TeamRunner::onEvent).
//   */5 * * * * php /path/to/app/scripts/team_tick.php   (Scheduler::JOBS 'team_tick', added by Scheduler::sync())
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
Scheduler::run('team_tick');   // its runs show in System Configuration → Scheduled tasks
require_once __DIR__ . '/../lib/TeamRunner.php';
echo TeamRunner::tick(Database::connection()) . "\n";
