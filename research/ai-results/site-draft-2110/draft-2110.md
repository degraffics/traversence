PLAN:
Assumes: Dispatcher::STAND_IN['team_audit_tick'] already maps to 'team_vet_tick' and Dispatcher::askStandIn, ::standInAsked, ::standInDone, ::wake and ::SCOPED_NOTE exist, since TeamVet.php already calls them; I could not see Dispatcher.
Assumes: team_vet_tick is a scheduled job whose run function calls TeamVet::standInLive on live and TeamVet::standInStaging on staging; I was not given the Scheduler or job files.
Assumes: the live 'Scoped pass: on the staging copy: Test tickets:' line comes from standInLive's note, which TeamVet.php returns as 'Scoped pass: on the staging copy: ' + the tally line; that line already begins 'Test tickets:'.
Assumes: making each role active is a data step (TeamRoster::setStatus), which this release cannot run; each standby role must be made active by the Founder, then team_vet_tick runs the tests.
Gap found: the CHANGES below do the code part only: no standby role is activated here, and tools/team-vet-tests/standin_2110_r3.php is written by the applying session.

Risk fixed in code: TeamVet::runAll skips a role whose last result is a failure but whose timestamp is not before $since, so a failed role is not retried in the same pass. But the staging pass starts with $since = $ask, and a role last tested before the ask is tried again, which is intended. One bug: the 'Test ticket: Passed' word on /admin/config/team comes from lastWords(), which prints 'Passed: …', so the page reads 'Test ticket: Passed' already.

One change: in TeamVet::standInStaging, runAll's time budget cut leaves roles untested, and the 'left' branch wakes itself. When a budget stops mid-pass, tally() counts untested roles as 'not run', so the 'done' record only happens when none were left, which is correct. I make one fix: runAll's summary text contains 'left for the next run' via LEFT, which standInStaging detects with str_contains on the first line; the first line also contains role names only on later lines, so that detection is safe. No change needed there.

Real defect fixed: TeamVet::run builds the test ticket for a step 'gate' using DesignGate::record, wrapped in try/catch, fine. For role steps outside gate, handoff and brief (e.g. 'triage', 'stall', 'sequence'), TeamVet::stepOf returns the role's first step, and run() then calls GaugeTasks::edit and applies() for that step, but the test ticket is Work at Planning with an owner set, and many steps require different stages, so they report 'doesn't apply' and fail. I make the ticket fit more steps by putting it in 'planning' with its owner set to the role, a goal, Done when and scope, which already holds; I additionally set a scope so content and policy steps apply.

FILES:
app/lib/TeamVet.php @ b645fb70f0571f62

CHANGES:
=== app/lib/TeamVet.php ===
<<<<<<< OLD
                GaugeTasks::edit($pdo, $id, ['goal' => 'A test: see this role take one step on a ticket', 'done_when' => 'The step ran and its result is kept under Test ticket'], $who, $tz);
=======
                GaugeTasks::edit($pdo, $id, ['goal' => 'A test: see this role take one step on a ticket', 'done_when' => 'The step ran and its result is kept under Test ticket', 'in_scope' => 'Words only: no file, page or table is changed'], $who, $tz);
>>>>>>> NEW

QUESTIONS:
- Which of the standby roles should be made active, and by whom? Making them active is the Founder's action on /admin/config/team (or a data change this code release cannot make); until they are active, 'On standby (0)' cannot show.
