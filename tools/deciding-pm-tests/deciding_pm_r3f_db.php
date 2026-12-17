<?php
// tools/deciding-pm-tests/deciding_pm_r3f_db.php — ticket #2035 release 3f on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3f_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// 3f (the CEO's brief, Jason's moves 13497, 13860, 14087: "Have the PM agent always on so it always moves the queue along"): the PM's runs
// start on events (a run's outcome, a new ticket, Critical, expedite, "Escalation done"), the drain's backstop, capacity waits resumed,
// a run that changes nothing trips the spinning guard (no count), a release's Live and byte check starts its verify for ANY ticket it names
// (#2033's miss), a step routed to a session opens one help request (never a ticket), the drain has Fast's first slot, and the queue's
// truth (#2033 "going live" while Live; #22 "In progress" and "Stalled" together).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3f_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3f_test'); $pdo->exec('CREATE DATABASE dpm3f_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3f_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);

// GitHub stands in: every ask is kept; the run list is what $runs holds
$asks = []; $runs = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
$old = $mk('A ticket from before the PM was on');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$old]);   // its scope call (the stage dispatch was on) is out of this test
$ok(count($pm()) === 0, 'nothing asked while the deciding PM is off (' . count($asks) . ' asks)');
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');   // #752: these are the one-run cases (N=1, the fallback); parallel_752_db.php covers N > 1
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');
$triage = fn (int $id, string $v = 'Do — group g, P2, scope ok, done_when ok, team: builder, verifier') => DecidingPm::note($pdo, $id, 'Project Manager (pm-run 1)', DecidingPm::NOTE . $v);
$triage($old);

// ---- (1) events start the run: a new ticket (triage first), one at a time, the outcome asks the next
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'deliver' && $w['ids'] === [$old], 'work: the Do ticket waits for delivery (' . json_encode($w) . ')');
$a = $mk('A new ticket the PM has not triaged');
$p = $pm(); $ok(count($p) === 1 && $p[0][1]['mode'] === 'triage' && $p[0][1]['batches'] === '0', 'a new ticket asks a triage run at once (untriaged first): ' . json_encode($p[0][1] ?? null));
$ok($recs(2035, DecidingPm::ASKED . 'mode triage%') === 1, 'the ask is recorded quietly on #2035');
$runs = [['id' => 4993000111, 'status' => 'in_progress']];
$b = $mk('Another new ticket while the run is going');
$ok(count($pm()) === 1, 'a run is going (GitHub lists it): a second new ticket asks nothing');
$runs = [];
$ok(count($pm()) === 1 && DecidingPm::kick($pdo, 'test') === '', 'the run was asked seconds ago and GitHub doesn\'t list it yet: still nothing (the ask\'s grace)');
// the triage run applies its verdicts, then posts its outcome while it still runs (GitHub lists 111): the outcome asks the next at once
$triage($a); $triage($b, 'Close — a duplicate of #' . $a);
$runs = [['id' => 4993000111, 'status' => 'in_progress']];
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4993000111)', 'result', 'PM triage run 4993000111 sent to the site as triage-2035-4993000111: 2 tickets; cost $0.12 (the PM\'s and the executives\' calls).', 'project-manager');
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4993000111)', 'result', 'PM run 4993000111 ended (#2035): mode triage.', 'project-manager');   // r3g: the run's end is its end job's record
$p = $pm(); $ok(count($p) === 2 && $p[1][1]['mode'] === 'deliver' && $p[1][1]['groups'] === '1', 'the run\'s outcome asks the next run at once: deliver, the next group (' . json_encode($p[1][1] ?? null) . ')');
$ok((int) (DecidingPm::runState($pdo)['at'] ?? 0) > 0 && DecidingPm::runState($pdo)['mode'] === 'deliver', 'the run state holds the deliver ask');

// ---- (2) a run that changes nothing trips the spinning guard; a change of the work lifts it and asks again
$runs = [];
$tickets0 = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4993000222)', 'result', 'PM delivery run 4993000222 group 0 (#' . $old . ', #' . $a . '): failed · no RESULT line; cost $0.40', 'project-manager');
QueueDispatch::record($pdo, 2035, 'Project Manager (pm-run 4993000222)', 'result', 'PM run 4993000222 ended (#2035): mode deliver.', 'project-manager');   // r3g: the run's end is its end job's record
$ok(count($pm()) === 2, 'the deliver run ended and the same work waits unchanged: no run is asked again');
$g = FlowGuard::get($pdo, DecidingPm::SPIN_KEY);
$ok($g !== null && (int) ($g['cause'] ?? 0) > 0, 'the spinning guard tripped to its lane, one cause ticket (#' . (int) ($g['cause'] ?? 0) . ')');
$cause = (int) ($g['cause'] ?? 0); $ct = $task($cause);
$ok($ct && (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $tickets0 + 1, 'one ticket for the cause, no more');
DecidingPm::resume($pdo); DecidingPm::kick($pdo, 'another event'); DecidingPm::kick($pdo, 'and another');
$ok(count($pm()) === 2 && (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $tickets0 + 1, 'more events and the backstop: still nothing asked, no second guard ticket (no count, the work is unchanged)');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Project Manager (pm-run 4993000333)', 'project-manager', 'decision', ?)")->execute([$old, DecidingPm::DELIVER . 'pm-run 4993000333 delivers it now']);
QueueDispatch::record($pdo, $a, 'Builder', 'decision', 'Escalation done: the stuck step was fixed by hand.', 'builder');
$p = $pm(); $ok(count($p) === 3 && $p[2][1]['mode'] === 'deliver', '"Escalation done" with the work changed: asked again');
$ok(FlowGuard::get($pdo, DecidingPm::SPIN_KEY) === null && $task($cause)['cleared_at'] !== null, 'the guard settled by itself, its cause ticket closed');

// ---- (3) a capacity wait: recorded as a state on #2035 and resumed on the event that frees capacity
$runs = []; $s = DecidingPm::runState($pdo); $s['out_at'] = time(); $s['at'] = time() - 600; SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode($s));
UsageMeter::hold($pdo, time() + 3600, 'a test call'); UsageMeter::forget();
$c = $mk('A Critical ticket while capacity is short');
$ok(count($pm()) === 3 && DecidingPm::waiting($pdo) !== null, 'capacity short: nothing asked, the wait is a state on #2035');
$ok((string) (DecidingPm::waiting($pdo)['mode'] ?? '') === 'triage', 'the wait keeps its mode (triage: #' . $c . ' is untriaged)');
DecidingPm::resume($pdo); $ok(count($pm()) === 3, 'still held: resume asks nothing');
SearchIndex::setState($pdo, UsageMeter::HOLD, json_encode(['until' => time() - 1, 'why' => 'x', 'at' => 'y'])); UsageMeter::forget();
DecidingPm::resume($pdo); $p = $pm();
$ok(count($p) === 4 && $p[3][1]['mode'] === 'triage' && DecidingPm::waiting($pdo) === null, 'capacity back: the drain resumes the waiting run, and the wait ends (' . json_encode($p[3][1] ?? null) . ')');

// ---- (4) the backstop (#2067 r3: retired for time; the change or the overdue event asks): a fresh outcome holds it
$triage($c);
$s = DecidingPm::runState($pdo); $s['out_at'] = time() - 60; $s['at'] = time() - 120; $s['sig'] = 'old'; SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode($s));
DecidingPm::resume($pdo); $ok(count($pm()) === 4, 'backstop: an outcome a minute ago, so it waits for the event');
$s['out_at'] = time() - PmCommand::BACKSTOP_MINUTES * 60 - 5; $s['at'] = $s['out_at'] - 60; SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode($s));
// #2067 r3 (Jason, move 14102; the blueprint's "Events, not timers"): no time-based kick: the drain asks nothing on time alone; a change
// (every one kicks, DecidingPm::onChange) or r4's overdue event (ExpectedTime::check) asks the run
DecidingPm::resume($pdo); $ok(count($pm()) === 4, 'no timer (#2067 r3): nothing for ' . PmCommand::BACKSTOP_MINUTES . ' minutes while work waits asks nothing by itself');
DecidingPm::kick($pdo, 'a change on #' . $c); $ok(count($pm()) === 5, 'the next change asks the run at once');
$runs = [['id' => 4993000555, 'status' => 'queued']]; $s = DecidingPm::runState($pdo); $s['at'] = time() - 900; SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode($s));
DecidingPm::resume($pdo); $ok(count($pm()) === 5, 'backstop: a run is queued on GitHub, nothing asked');

// ---- (5) Live starts its verify for any ticket its release names (#2033: a session's build, Live 15:05, no verify for 8 h)
$runs = [];
$h = fn (int $s) => gmdate('Y-m-d H:i:s', time() - $s);
$pdo->prepare("INSERT INTO site_releases (id, state, zip_name, live_at) VALUES (602, 'live', 'batch-limit-2033.zip', ?), (603, 'staged', 'next-one.zip', NULL)")->execute([$h(600)]);
$d = $mk('BatchRun::CAP_USD is a hard-coded 50.0', ['stage' => 'confirmation', 'stage_at' => $h(600), 'rel' => 'batch-limit-2033.zip', 'session' => 'Builder (session_01CXLi5iyqNyyJHSSjbKBzR9)', 'done_when' => 'BatchRun reads the cap from Thresholds on live']);
$pdo->prepare("INSERT INTO site_release_settings (k, v) VALUES ('wqticket:602', ?)")->execute([(string) $d]);
$before = count($asks);
QueueDispatch::record($pdo, $d, 'system · ReleaseWatch', 'outcome', 'Release #602 (batch-limit-2033.zip) synced and byte-checked by the site (https://github.com/x/y/commit/abc): this task can close.', 'release-watch');
$t = $task($d); $vc = array_values(array_filter(array_slice($asks, $before), fn ($x) => $x[0] !== 'pm-run'));
$ok(str_starts_with((string) $t['session'], 'PM task call (') || count($vc) === 1, 'the byte check started its verify call (' . json_encode($vc[0] ?? null) . '; session ' . $t['session'] . ')');
$ok($recs($d, DecidingPm::VERIFY . '%') === 1 && $recs($d, DecidingPm::VERIFY . '%Builder (session_01CXLi5iyqNyyJHSSjbKBzR9)\'s name cleared%') === 1, 'said on the ticket: the session\'s name cleared, the verify started, with its Undo');
QueueDispatch::record($pdo, $d, 'system · ReleaseWatch', 'outcome', 'Release #602 (batch-limit-2033.zip) synced and byte-checked by the site (again): this task can close.', 'release-watch');
$ok($recs($d, DecidingPm::VERIFY . '%') === 1, 'a second byte-check record starts nothing more (its call is running)');
// a session's build left at Planning, Live before 3f (its event long gone): the drain's backstop starts it, one at a time
$pdo->prepare("INSERT INTO site_releases (id, state, zip_name, live_at) VALUES (604, 'live', 'runs-line-2029.zip', ?)")->execute([$h(7200)]);
$e = $mk('A session shipped it and never moved it', ['stage' => 'planning', 'stage_at' => $h(9000), 'rel' => 'runs-line-2029.zip', 'done_when' => 'the runs line reads on live']);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, 'system · ReleaseWatch', 'release-watch', 'outcome', 'Release #604 (runs-line-2029.zip) synced and byte-checked by the site (x): this task can close.')")->execute([$e, $h(7000)]);
$pdo->prepare("INSERT INTO site_release_settings (k, v) VALUES ('wqticket:604', ?)")->execute([(string) $e]);
$l = DecidingPm::liveVerifies($pdo);
$ok($l === [] && $task($e)['stage'] === 'planning', 'backstop: a verify call is out (#' . $d . '\'s): the next waits for its outcome (no count)');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$d]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Verifier', 'verifier', 'result', 'Verify: pass: the cap reads from Thresholds.')")->execute([$d]);
$l = DecidingPm::liveVerifies($pdo); $t = $task($e);
$ok(count($l) === 1 && $t['stage'] === 'confirmation' && $recs($e, DecidingPm::VERIFY . 'its release runs-line-2029.zip%moved from Planning to Confirmation%') === 1, 'backstop: the next Live, un-verified ticket moves to Confirmation and its verify starts (' . implode(' | ', $l) . ')');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$e]);
$ok(str_contains(DecidingPm::unconfirm($pdo, $e, 'tester'), 'at Planning again') && $task($e)['stage'] === 'planning', 'Undo: queue.py pm ' . $e . ' unconfirm puts it back at Planning');
$ok(DecidingPm::liveVerify($pdo, $e) === '' && $task($e)['stage'] === 'planning', 'and it is never moved again on that release');
$ok(str_contains(DecidingPm::unconfirm($pdo, $d, 'tester'), 'at Confirmation again') && str_contains((string) $task($d)['session'], 'session_01CXLi5iyqNyyJHSSjbKBzR9'), 'Undo on #2033\'s move: its session\'s name back as it stood');

// ---- (6) a step routed to a session: one help request on the ticket, never a ticket; QueueTruth says "Waiting on a session"
$tickets0 = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
$body = 'PM delivery (#2035) step: route: session, because it needs a login to the Console that no agent run has.';
QueueDispatch::record($pdo, $a, 'Project Manager (pm-run 49919170511)', 'decision', $body, 'project-manager');
QueueDispatch::record($pdo, $a, 'Project Manager (pm-run 49919170511)', 'decision', $body, 'project-manager');
$ok($recs($a, DecidingPm::HELP . '%') === 1 && (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $tickets0, 'one help request on the ticket (asked twice), no new ticket');
$ctx = QueueTruth::context($pdo); $row = $task($a) + ['state' => 'waiting', 'waiting_on' => ['help', 'Help request: ' . ($ctx['help'][$a][0] ?? '')]];
$cd = QueueTruth::condition($row, ['on' => true, 'delivered' => [], 'wait' => null]);
$ok($cd['word'] === 'Waiting on a session' && str_contains($cd['why'], 'Console'), 'the queue shows "Waiting on a session" (' . $cd['why'] . ')');
$ok(DecidingPm::choose(['tools' => true, 'session' => '', 'what' => 'a build'])['route'] === 'agent' && DecidingPm::choose(['tools' => true, 'session' => '', 'escalate' => 'it needs a phone'])['route'] === 'session', 'routes: an agent run for in-run steps; session only as an escalation');

// ---- (7) queue truth: a Live release is never "going live"; never "In progress" and "Stalled" together
$q = ['id' => 2033, 'state' => 'fixing', 'stage' => 'confirmation', 'ticket' => 'work', 'session' => 'Builder (session_x)', 'rel_now' => 'batch-limit-2033.zip'];
$ok(QueueTruth::condition($q, [])['word'] === 'In progress' && str_contains(QueueTruth::condition($q, [])['why'], 'going live'), 'a named release not Live yet: In progress, going live');
$c1 = QueueTruth::condition($q + ['rel_live' => 'batch-limit-2033.zip', 'rel_checked' => true], []);
$ok($c1['word'] === 'Waiting on its verify' && str_contains($c1['why'], 'is Live and byte-checked'), '#2033: Live and byte-checked reads "Waiting on its verify", never "going live" (' . $c1['why'] . ')');
$q22 = ['id' => 22, 'state' => 'open', 'stage' => 'confirmation', 'ticket' => 'work', 'session' => 'Builder (session_x)', 'rel_now' => '', 'flags' => ['late' => '', 'stalled' => 'no activity for 6 days (Urgent stalls after 4 h)']];
$c2 = QueueTruth::condition($q22, []);
$ok($c2['word'] === 'Stalled' && $c2['k'] !== 'progress' && str_contains($c2['why'], 'no activity'), '#22: stalled is never shown as In progress (' . $c2['word'] . ': ' . $c2['why'] . ')');
$ok(QueueTruth::condition(['flags' => ['stalled' => '']] + $q22, [])['word'] === 'In progress', 'not stalled: In progress stays');

// ---- (8) the drain has Fast's first slot: team_tick and batch_tick can't starve it
$o = Dispatcher::order(['team_tick' => ['avg' => 40, 'due' => time() - 900, 'woken' => time() - 30, 'deferred' => 3], 'batch_tick' => ['avg' => 45, 'due' => time() - 900, 'woken' => null, 'deferred' => 5], 'queue_drain_tick' => ['avg' => 20, 'due' => time() - 60, 'woken' => null, 'deferred' => 0]], time());
$ok($o[0] === 'queue_drain_tick', 'the drain goes first in a Fast run, ahead of a woken job and the most put-off (' . implode(', ', $o) . ')');

$pdo->exec('DROP DATABASE dpm3f_test');
echo "\n" . ($n - $f) . "/$n passed\n"; exit($f ? 1 : 0);
