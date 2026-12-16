<?php
// #2035 r3f: a run's own call is the route "agent" (a GitHub run on the plan); "session" is only an escalation (DecidingPm::choose).
// tools/deciding-pm-tests/deciding_pm_r3_db.php — ticket #2035 release 3 on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The CEO's order of release 3: (0) route by "should use, because" (Jason, move 13860): DecidingPm::choose (pure) and route (the facts
// now), each step's route in capacity() (health.php?part=claude_capacity), TaskCall::start's lane and its record for a call while the PM
// is on; (2) the plan step routed to the Batch API: plans() gives the ticket its scope call, once; (3) no dropped joins: joins() finds a
// delivered ticket whose verify or review event was lost (or whose call ended with no outcome) and starts it again or says why, once a day.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3_test'); $pdo->exec('CREATE DATABASE dpm3_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_by INT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged')");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok($t2035 === 2035 && DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');

// ---- (0) choose(): pure, each route for what it gives the step now, and waiting as a route with its reason
$held = 'paused: Claude usage limit stopped call 9 at 2026-12-16 17:00 UTC';
$c = DecidingPm::choose(DecidingPm::step('build') + ['session' => '']);
$ok($c['route'] === 'agent' && str_contains($c['because'], 'needs the repo and tools'), 'a build with a session free: session, because it needs the repo and tools');
$c = DecidingPm::choose(DecidingPm::step('build') + ['session' => $held, 'batch' => '']);
$ok($c['route'] === 'wait' && str_contains($c['because'], 'which an agent run has') && str_contains($c['because'], $held), 'a build while sessions are held: wait, because only a session can, naming the hold (never the Batch API)');
$c = DecidingPm::choose(DecidingPm::step('plan') + ['session' => '']);
$ok($c['route'] === 'agent' && str_contains($c['because'], 'costs nothing more'), 'a plan with a session free: session, because it costs nothing more on the plan');
$c = DecidingPm::choose(DecidingPm::step('plan') + ['session' => $held, 'batch' => '', 'priority' => 'routine']);
$ok($c['route'] === 'batch' && str_contains($c['because'], 'half the API price') && str_contains($c['because'], 'routine'), 'a routine plan while held: batch, because half the price and not urgent');
$c = DecidingPm::choose(['can' => ['session', 'batch', 'api'], 'what' => 'x', 'tools' => false, 'session' => $held, 'batch' => '', 'api' => '', 'urgent' => true, 'priority' => 'critical']);
$ok($c['route'] === 'api' && str_contains($c['because'], 'critical'), 'an urgent judging step with a direct API performer while held: api, because it answers in minutes');
$c = DecidingPm::choose(DecidingPm::step('plan') + ['session' => $held, 'batch' => '', 'urgent' => true, 'priority' => 'urgent']);
$ok($c['route'] === 'batch' && str_contains($c['because'], 'no direct API'), 'urgent, but no direct API performer for the plan: batch, saying why not the API');
$c = DecidingPm::choose(DecidingPm::step('plan') + ['session' => $held, 'batch' => 'Not sent: the Batch API\'s month is spent']);
$ok($c['route'] === 'wait' && str_contains($c['because'], 'month is spent') && str_contains($c['because'], 'starts again'), 'both pools short: wait, naming each one\'s reason and what starts it again');
$c = DecidingPm::choose(DecidingPm::step('plan') + ['session' => '', 'code' => 'its goal and Done when are already written on the ticket']);
$ok($c['route'] === 'code' && str_contains($c['because'], 'no AI call'), 'what the records already hold: code, because no AI call is needed');
$c = DecidingPm::choose(DecidingPm::step('triage') + ['session' => $held, 'batch' => '']);
$ok($c['route'] === 'wait' && str_contains($c['because'], 'no Batch performer'), 'triage has no Batch performer yet: wait, saying so (never a lane that can\'t do it)');
$ok(DecidingPm::step('approve')['can'] === ['session', 'batch'] && DecidingPm::step('apply')['tools'] === true, 'a task call kind\'s needs: approve can go by the Batch lane, apply needs tools');
$ok(DecidingPm::line(['route' => 'batch', 'because' => 'x']) === 'route: batch, because x', 'the line recorded on the ticket');

// ---- (0) route() and capacity(): the facts now
UsageMeter::forget(); putenv('ANTHROPIC_API_KEY=sk-test');
$r = DecidingPm::route($pdo, 'plan', ['priority' => 4]);
$ok($r['route'] === 'agent', 'route(): nothing held, a plan goes as a session (' . $r['because'] . ')');
$r = DecidingPm::route($pdo, 'plan', ['priority' => 4, 'goal' => 'g', 'done_when' => 'd']);
$ok($r['route'] === 'code', 'route(): a plan whose goal and Done when are written: code');
$cap = DecidingPm::capacity($pdo);
$ok(isset($cap['routes']['triage']['routine'], $cap['routes']['verify']['urgent']) && count($cap['routes']) === 5 && $cap['routes']['build']['routine']['route'] === 'agent', 'capacity() names each run step\'s route, routine and urgent (health.php?part=claude_capacity)');
UsageMeter::hold($pdo, time() + 3600, 'a test call'); UsageMeter::forget();
$r = DecidingPm::route($pdo, 'plan', ['priority' => 4]);
$ok($r['route'] === 'batch' && str_contains($r['because'], 'agent runs are held'), 'route(): held, a routine plan goes by the Batch API (' . mb_substr($r['because'], 0, 70) . '…)');
$ok(DecidingPm::route($pdo, 'build', ['priority' => 1])['route'] === 'wait', 'route(): held, a build waits even when critical');
$cap = DecidingPm::capacity($pdo);
$ok($cap['ok'] === false && $cap['routes']['plan']['routine']['route'] === 'batch' && $cap['routes']['triage']['routine']['route'] === 'wait', 'capacity() while held: the plan step can still go (batch), triage waits');

// ---- (0) TaskCall::start: a delivered ticket's call while held records its route and because
$v = $mk('Delivered, at Confirmation', ['stage' => 'confirmation', 'done_when' => 'the page shows it']);
DecidingPm::note($pdo, $v, 'Project Manager (pm-run 1)', DecidingPm::DELIVER . 'pm-run 1 delivers it now, group "g", P3, team: builder, verifier');
$w = TaskCall::start($pdo, $v, 'verify');
$d = TaskCall::delayed($pdo, $v);
$ok($d !== null && str_contains($d['why'], 'route: wait, because') && TaskCall::isCapacity($w), 'a verify while held: Delayed, its wait says "route: wait, because …" and still reads as a capacity wait');
TaskCall::undelay($pdo, $v);
$pdo->exec("DELETE FROM search_index_state WHERE k = '" . UsageMeter::HOLD . "'"); UsageMeter::forget();

// ---- (3) no dropped joins: the verify's Live event was lost
$tk0 = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
$ok(DecidingPm::joinDue($pdo, $v, GaugeTasks::task($pdo, $v), '2000-01-01') === 'verify', 'a delivered ticket at Confirmation with no verify call: its verify is due');
$out = DecidingPm::joins($pdo);
$hit = array_values(array_filter($out, fn ($l) => str_starts_with($l, '#' . $v . ': verify')));
$ok($hit !== [], 'joins() takes it up on the drain (' . ($hit[0] ?? 'nothing') . ')');
$ok($recs($v, 'Called a task session (verify%') + $recs($v, 'Verify call not started%') + $recs($v, DecidingPm::JOIN . '%') + $recs($v, 'Verify call waits%') > 0, 'its verify started, or why not is said on the ticket (never silent)');
// a call that ended done: nothing to restart; one that went stale: due again; one still held by its call: left alone
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'pm', 'project-manager', 'decision', ?)")->execute([$v, 'Called a task session (verify, call ' . $v . '-261216170000): repository_dispatch pm-task']);
$ok(DecidingPm::lastCall($pdo, $v, 'verify', '2000-01-01') === 'running' && DecidingPm::joinDue($pdo, $v, GaugeTasks::task($pdo, $v), '2000-01-01') === 'verify', 'a verify call with no outcome and nobody holding the ticket: dropped, due again');
$pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute(['PM task call (' . $v . '-261216170000)', $v]);
$n0 = $recs($v, '%');
DecidingPm::joins($pdo);
$ok($recs($v, '%') === $n0, 'while its call holds the ticket: joins() leaves it alone');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$v]);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'call', 'verifier', 'outcome', ?)")->execute([$v, 'Task call ' . $v . '-261216170000: stale · the mirror moved']);
$ok(DecidingPm::lastCall($pdo, $v, 'verify', '2000-01-01') === 'open', 'a call that went stale: due again');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'pm', 'project-manager', 'decision', ?)")->execute([$v, 'Called a task session (verify, call ' . $v . '-261216180000): repository_dispatch pm-task']);
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'call', 'verifier', 'outcome', ?)")->execute([$v, 'Task call ' . $v . '-261216180000: done · confirmed']);
$ok(DecidingPm::joinDue($pdo, $v, GaugeTasks::task($pdo, $v), '2000-01-01') === '', 'a verify that ended done: nothing to restart');

// the review's hold event was lost: its release is held on staging and no review call ran
$rv = $mk('Delivered, its release held for review', ['stage' => 'implementation']);
DecidingPm::note($pdo, $rv, 'Project Manager (pm-run 1)', DecidingPm::DELIVER . 'pm-run 1 delivers it now, group "h", P3, team: builder, design, verifier');
$pdo->exec('INSERT INTO site_releases (id, state) VALUES (77, \'staged\')');
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['reviewdue:' . $rv, json_encode(['ticket' => $rv, 'rid' => 77, 'zip' => 'x.zip', 'due' => ['design' => 'Design reviewer']])]);
$ok(DecidingPm::joinDue($pdo, $rv, GaugeTasks::task($pdo, $rv), '2000-01-01') === '', 'its reviews stored but the release not held (no agenthold): nothing due');
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['agenthold:77', 'held']);
$ok(DecidingPm::joinDue($pdo, $rv, GaugeTasks::task($pdo, $rv), '2000-01-01') === 'release-review', 'held on staging with no review call: the review is due');
$out = DecidingPm::joins($pdo);
$hit = array_values(array_filter($out, fn ($l) => str_starts_with($l, '#' . $rv . ': release-review')));
$said = $recs($rv, DecidingPm::JOIN . '%') + $recs($rv, 'Called a task session (release-review%');
$ok($hit !== [] && $said > 0, 'joins() starts its review again or says why on the ticket (' . ($hit[0] ?? 'nothing') . ')');
$before = $recs($rv, DecidingPm::JOIN . '%');
DecidingPm::joins($pdo);
$ok($recs($rv, DecidingPm::JOIN . '%') === $before, 'safe twice: the same wait is said once a day');
$pdo->exec("UPDATE site_releases SET state = 'live' WHERE id = 77");
$ok(DecidingPm::joinDue($pdo, $rv, GaugeTasks::task($pdo, $rv), '2000-01-01') === '', 'once the release is no longer on staging: nothing due');
$nd = $mk('Not delivered, at Confirmation', ['stage' => 'confirmation', 'done_when' => 'x']);
$ok(!array_filter(DecidingPm::joins($pdo), fn ($l) => str_starts_with($l, '#' . $nd . ':')), 'a ticket the PM didn\'t deliver: never its join');
$ok((int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $tk0 + 2, 'joins opened no ticket (states on their own tickets)');

// ---- (2) the plan step routed to the Batch API: the site's scope call plans it
$p = $mk('Do, scope missing', ['stage' => 'planning']);
DecidingPm::note($pdo, $p, 'Project Manager (pm-run 2)', DecidingPm::PLAN . 'route: batch, because sessions are held (x) and it is routine: the Batch API answers within hours');
$out = DecidingPm::plans($pdo);
$hit = array_values(array_filter($out, fn ($l) => str_starts_with($l, '#' . $p . ':')));
$ok($hit !== [] && ($recs($p, 'Called a task session (scope%') + $recs($p, DecidingPm::JOIN . '%')) > 0, 'plans(): its scope call started, or why not is said (' . ($hit[0] ?? 'nothing') . ')');
$b2 = $recs($p, '%'); DecidingPm::plans($pdo);
$ok($recs($p, '%') === $b2, 'plans() is safe twice');
$q = $mk('Do, planned since', ['stage' => 'planning', 'goal' => 'g', 'done_when' => 'd']);
DecidingPm::note($pdo, $q, 'Project Manager (pm-run 2)', DecidingPm::PLAN . 'route: batch, because x');
$ok(!array_filter(DecidingPm::plans($pdo), fn ($l) => str_starts_with($l, '#' . $q . ':')), 'a ticket whose goal and Done when are written: planned, no call');
$s = $mk('Do, planned in the run', ['stage' => 'planning']);
DecidingPm::note($pdo, $s, 'Project Manager (pm-run 2)', DecidingPm::PLAN . 'route: session, because a session may start now');
$ok(!array_filter(DecidingPm::plans($pdo), fn ($l) => str_starts_with($l, '#' . $s . ':')), 'a session-route plan is the run\'s own: the site starts no scope call for it');

// ---- resume(): the drain's one call, with the PM undone it does nothing
$ok(is_string(DecidingPm::resume($pdo)), 'resume() runs joins, plans and the waiting run together');
SearchIndex::setState($pdo, DecidingPm::STATE, json_encode(['on' => false]));
$ok(DecidingPm::resume($pdo) === '' && DecidingPm::joins($pdo) !== null, 'with the deciding PM undone: resume() does nothing');

echo $f ? "$f failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
