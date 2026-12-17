| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| api/video/_auth.php | VIDEO_WORKER_TOKEN unset | NOBODY: `error_log` then `Response::error(...503)` | TICKET | system config fault that stays down until fixed |
| api/video/_auth.php | Missing or wrong token | NOBODY: `Response::error(...401)` | NOBODY | expected refusal |
| api/video/_auth.php | `Database::connection()` throws | NOBODY: uncaught exception, no handler in this file | ALARM | DB down hits the site's databases duty (trip) |
| api/video/_auth.php | `VideoJobs::ready()` false (tables missing) | NOBODY: `Response::error(...503)` | TICKET | system fault that stays down until the migration runs |
| api/video/_auth.php | `ControlLedger::begin()` throws | NOBODY: uncaught, no handler in this file | TICKET | board's own fault, can't self-alarm; needs a person |
| api/video/_auth.php | Required file missing (bootstrap, VideoJobs, Store, ControlLedger) | NOBODY: fatal error, no handler in this file | TICKET | deploy fault that stays down |
| api/video/jobs.php | Non-GET method | NOBODY: `Response::requireMethod('GET')` | NOBODY | expected user error |
| api/video/jobs.php | `Store::on()` false or `VideoJobs::paused()` true | NOBODY: returns `paused: true`, no log | NOBODY | intentional pause, not a fault |
| api/video/jobs.php | `VideoJobs::lease()` throws | NOBODY: uncaught, no handler in this file | TICKET | jobs not leasing and staying down; DB root cause is in _auth.php row |
| api/video/jobs.php | `limit` non-numeric | NOBODY: `(int)` cast, silent | NOBODY | bad input, harmless default |
| api/video/results.php | Non-POST method | NOBODY: `Response::requireMethod('POST')` | NOBODY | expected user error |
| api/video/results.php | Body not JSON or not array | NOBODY: `Response::error(...400)` | NOBODY | expected user error |
| api/video/results.php | `InvalidArgumentException` (unknown video id) | NOBODY: `Response::error(...404)` | NOBODY | expected user error |
| api/video/results.php | `Response::jsonBody()` or `VideoJobs::result()` throws other Throwable | NOBODY: `error_log` then 500 in catch (line `error_log('api/video/results.php: ...')`) | TICKET | worker's result lost and not retried by the system; repeats mean a fault |
| api/video/results.php | Bad values (e.g. non-numeric `w`) raise InvalidArgumentException | NOBODY: returns 404 `not_found` (wrong code) | NOBODY | expected user error; code 404 should be 400 |