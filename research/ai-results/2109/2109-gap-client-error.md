| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| client-error.php | Request method not POST | NOBODY: `http_response_code(405)`, `exit` | NOBODY | Expected client error, no harm |
| client-error.php | Body over 4096 bytes | NOBODY: skipped by `if (strlen($raw) <= 4096)` | NOBODY | Expected bad input from a browser |
| client-error.php | Malformed JSON or missing/wrong-type `what`/`page` | NOBODY: skipped by the `is_array` / `is_string` check | NOBODY | Expected bad input |
| client-error.php | `Database::connection()` returns null | NOBODY: `if ($pdo)` skips the report silently | TICKET | System fault that stays down; the beacon loses reports with no trace |
| client-error.php | `ControlSensor::browser` throws or fails to write | NOBODY: `catch (Throwable $x) {}` | TICKET | System fault hidden from the board; the reporter must still answer 204 |
| client-error.php | Flood above 60/min (`BROWSER_PER_MIN`) | NOBODY: capped inside `ControlSensor::browser` (not shown) | NOBODY | Designed cap; a cap hit is noise, not a fault |
| client-error.php | Same cause 3+ times in an hour | TICKET: one ticket via `ControlSensor::browser` behind the ticket guard (not shown) | TICKET | Already correct |
| client-error.php | Browser-side harm on a payment or booking page | NOBODY: report row only, no alarm raised | ALARM | Live harm to a visitor or money; should stop the flow if it trips |
| ControlAlarms.php | Trip raised (stopped, crashed, can't run what's switched on) | ALARM: `ControlAlarms::raise`, Founder emailed (`notifyOne`, removed by item 5) | ALARM | Trip stops a flow; Founder told only via Critical when live harm stays down |
| ControlAlarms.php | Warning still open past `control_fix_minutes` or tries exhausted | ALARM: escalates to trip (`ControlAlarms::escalated`) | ALARM | Escalated problem becomes a trip |
| ControlAlarms.php | Warning or notice flaps (raised `control_fix_tries` times in a day) | TICKET: `SystemTickets` one ticket for owning role | TICKET | Already correct |
| ControlAlarms.php | Warning or notice recovers by itself | NOBODY: logged on the board, counted in the daily report | NOBODY | Self-cleared; no action needed |
| ControlAlarms.php | Refusal or budget exhausted | ALARM: trips at once | ALARM | Already correct |
| ControlAlarms.php | Trip stops its holding workflow, task or service (Paused by the system) | ALARM: stop applied, Pulse item to Director's level | ALARM | Already correct; the Pulse item is the Director's step, so PULSE is also right |
| ControlAlarms.php | "Check and start again" fails its check | NOBODY: not specified in header | PULSE | Executive must decide the next step; a person's step |
| ControlAlarms.php | DB unavailable when raising an alarm | NOBODY: not specified; header says heartbeat records site-down cases | ALARM | Board goes blind on a live system; the outside heartbeat must raise it |
| ControlAlarms.php | Alarm self-recovers after trip, closes as Recovered | NOBODY: closes on check pass | NOBODY | Already correct |
| ControlIncidents.php | IR open fails to write (trip has no incident record) | NOBODY: "never throws to a caller" | TICKET | System fault that stays down; the trip is still on the board but unrecorded |
| ControlIncidents.php | Trip joins an open IR (same signature within 15 min) | NOBODY: member appended | NOBODY | Normal correlation |
| ControlIncidents.php | Heartbeat import of records raised while site was down | NOBODY: not specified | ALARM | The outside heartbeat reports the site down; must be visible at once |
| ControlIncidents.php | Root cause left "Unconfirmed" | NOBODY: no signal | PULSE | A person must write the root cause |
| ControlIncidents.php | Retention purge (365 days) fails | NOBODY: not specified | TICKET | System fault that stays down; data grows silently |
| ControlIncidents.php | IR never closes because a member never clears | NOBODY: not specified | TICKET | Stays down; needs an owner |
| SystemTickets.php | Pre-flight red line opens or updates its ticket | TICKET: one ticket per `pf:<line>` alarm | TICKET | Already correct |
| SystemTickets.php | Pre-flight step a person must do | PULSE: `Preflight::pulseSteps`, linked from ticket | PULSE | Already correct |
| SystemTickets.php | Ticket cannot be created (DB or Work queue error) | NOBODY: "never throws"; finding is lost | TICKET (retry), then ALARM if it stays down | Finding must not vanish; the failure to record it is itself a system fault |
| SystemTickets.php | Live-harm ticket stays down | ALARM: made Critical, `QueueTruth::critical` and `FounderMail::critical` tell Jason once | ALARM | Already correct |
| SystemTickets.php | Ticket closes itself when alarm clears | NOBODY: closes by itself | NOBODY | Already correct |
| SystemTickets.php | Ticket close fails | NOBODY: not specified | TICKET | Stale ticket misleads the queue |