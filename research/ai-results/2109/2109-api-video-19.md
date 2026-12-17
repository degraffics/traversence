| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| _auth.php | `Database::connection()` throws (DB down) | NOBODY: uncaught exception, PHP error log only (`$pdo = Database::connection()`) | ALARM (trip) | Stops all video worker traffic; Database.php's handler isn't shown, so unconfirmed |
| _auth.php | `VIDEO_WORKER_TOKEN` not set | NOBODY: `error_log` + 503 (`not_configured`) | TICKET | System misconfiguration that stays down until someone sets it |
| _auth.php | Bearer token wrong or missing | NOBODY: 401 (`Response::error`) | NOBODY | Expected auth refusal |
| _auth.php | `ControlLedger::begin` fails | NOBODY: no handling shown in this file | TICKET | Board loses its reading; system fault |
| _auth.php | `VideoJobs::ready` returns false (tables missing) | NOBODY: 503 (`not_configured`) | TICKET | Migration not run; stays down until fixed |
| _auth.php | `VideoJobs::ready` throws (DB error) | NOBODY: uncaught exception | ALARM (trip) | Every worker endpoint fails; stops video flow |
| _auth.php | Required file missing (bootstrap, VideoJobs, Store, ControlLedger) | NOBODY: fatal error, logged by PHP | TICKET | Deploy fault that stays down |
| jobs.php | `VideoJobs::paused()` throws | NOBODY: uncaught exception | TICKET | System fault that stays down |
| jobs.php | `Store::on()` false (returns paused) | NOBODY: silent `paused: true` reply | TICKET | Store down stays down; the board should see it |
| jobs.php | `VideoJobs::lease()` throws (DB error) | NOBODY: uncaught exception | ALARM (trip) | Worker gets no jobs; member videos stop processing |
| jobs.php | Wrong HTTP method | NOBODY: `Response::requireMethod('GET')` → 405 | NOBODY | Expected user/client error |
| jobs.php | `limit` non-numeric or out of range | NOBODY: `(int)` cast, no error | NOBODY | Expected bad input; handled by cast |
| results.php | Redundant token recheck | NOBODY: unreachable (`_auth.php` already exits on failure) | NOBODY | No failure path; dead check |
| results.php | Wrong HTTP method | NOBODY: `Response::requireMethod('POST')` → 405 | NOBODY | Expected user/client error |
| results.php | Body not JSON or not an array | NOBODY: 400 (`Response::error`) | NOBODY | Expected bad input |
| results.php | Unknown job id (`InvalidArgumentException`) | NOBODY: 404 (`not_found`) | NOBODY | Expected bad input |
| results.php | `VideoJobs::result` throws (DB or storage error) | NOBODY: `error_log` + 500 (`server_error`) | ALARM (trip) | Finished video not recorded, so it never reaches members; stops flow |
| results.php | Worker reports `ok: false` with an error | NOBODY: handled as a valid result in `VideoJobs::result` | NOBODY | Expected job outcome, not a fault |