<?php
// tools/deciding-pm-tests/r6_2067_db.php — #2067 r6 on a real MariaDB: the live app with this build's files over it.
//   php r6_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// (1) The terms lock at the Plan gate (decisions/0183 §2, §1.4): past Planning a git move that rewrites a written goal, Done when or scope
//     is refused unless it says why, and then it is recorded as the ticket's new plan (pm-run 50129027963 rewrote #2067's Done when at
//     Building, move 17660). Filling an empty one, and any change at Planning, applies as before.
// (3) The Confirmation-return gap (move 17500): a counted "already done" on an Audit ticket opens its Work ticket and is verified there,
//     never moving the Audit ticket to Confirmation (#215, #274, #1121); one already stuck there is healed on its next read; a Work ticket at
//     Confirmation whose new release was stopped returns to Planning by itself; --replaces consolidates a ticket with nothing in flight.
// (4) The plan pool on the site (decisions/0183 note 8): releases/plan-pool.json out holds new task calls (capacityWhy), scope and approve
//     take the Batch lane, and it clears when the file says the pool answers again; an unread file changes nothing.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php r6_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'DraftCheck'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r6x2067_test'); $pdo->exec('CREATE DATABASE r6x2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r6x2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
foreach (['due_on' => 'DATE NULL', 'build_brief' => 'TEXT NULL', 'owner_at' => 'DATETIME NULL', 'session_at' => 'DATETIME NULL', 'level_at' => 'DATETIME NULL', 'audit_key' => "VARCHAR(120) NOT NULL DEFAULT ''", 'tier' => 'TINYINT NULL'] as $c => $d) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
try { $pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', log MEDIUMTEXT NULL, live_at DATETIME NULL) ENGINE=InnoDB"); } catch (Throwable $x) {}
$pdo->exec('CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)');   // UsageMeter's states (SearchIndex::setState)
GaugeTasks::$exportFn = function () {};
$mk = function (string $what, array $set) use ($pdo): int { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; };
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$nn = 900000; $git = function (array ...$moves) use ($pdo, &$nn): array { foreach ($moves as &$m) $m['n'] = ++$nn; return GaugeTasks::fromGit($pdo, json_encode(['moves' => $moves])); };
// on the live copy (no r6) the missing steps read as nothing done, so every item's checks run and fail there rather than stop the test
$call = fn (string $c, string $m, ...$a) => method_exists($c, $m) ? $c::$m(...$a) : '';
$PM = 'Project Manager (pm-run 50129027963, plan 000)';

// ---- (1) the terms lock ---------------------------------------------------------------------------------------------------------
$DW = 'r2e_b_2067_db-test passes; r3_2067_db-test passes';
$t1 = $mk('The deciding PM', ['ticket' => 'work', 'stage' => 'building', 'goal' => 'Jason\'s tickets move to live on their own', 'done_when' => $DW, 'in_scope' => 'app/lib/DecidingPm.php']);
$l = $git(['session' => $PM, 'id' => $t1, 'done_when' => 'r2e_2067_db-test passes; a test nobody wrote passes']);
$ok((string) $row($t1)['done_when'] === $DW, 'a PM run can\'t rewrite a Building ticket\'s Done when in flight (move 17660): it stays as planned');
$ok(str_contains(implode(' ', $l), 'locked past the Plan gate') && str_contains(implode(' ', $l), '--why'), 'the refusal says the terms are locked and how a change is made (' . mb_substr(implode(' ', $l), 0, 160) . ')');
$git(['session' => $PM, 'id' => $t1, 'goal' => 'something else']); $ok(str_starts_with((string) $row($t1)['goal'], 'Jason'), 'nor its goal');
$git(['session' => 'Builder (session_x)', 'id' => $t1, 'scope' => 'app/lib/Other.php']); $ok((string) $row($t1)['in_scope'] === 'app/lib/DecidingPm.php', 'nor a builder its scope');
$git(['session' => $PM, 'id' => $t1, 'done_when' => 'r6_2067_db-test passes; ' . $DW, 'terms_why' => 'the Plan gate missed r6\'s test; the CEO widened it']);
$ok(str_starts_with((string) $row($t1)['done_when'], 'r6_2067_db-test passes'), 'with its why the change applies');
$ok($recs($t1, 'Terms changed after the Plan gate (#2067 r6; decisions/0183 §2): %Why: the Plan gate missed%') === 1, 'and is recorded on the ticket as its new plan, with the old terms and why');
$t2 = $mk('Built, goal empty', ['ticket' => 'work', 'stage' => 'implementation', 'goal' => '', 'done_when' => $DW]);
$git(['session' => $PM, 'id' => $t2, 'goal' => 'a goal at last']); $ok((string) $row($t2)['goal'] === 'a goal at last', 'filling an empty goal past Planning is no rewrite: it applies');
$t3 = $mk('At Planning', ['ticket' => 'work', 'stage' => 'planning', 'done_when' => $DW]);
$git(['session' => $PM, 'id' => $t3, 'done_when' => 'x-test passes']); $ok((string) $row($t3)['done_when'] === 'x-test passes', 'at Planning the PM writes its terms as before');

// ---- (3) the Confirmation-return gap ---------------------------------------------------------------------------------------------
$a1 = $mk('Release #405 was stopped by the before-and-after check', ['ticket' => 'audit', 'stage' => 'found', 'goal' => 'the row drop is intended', 'done_when' => 'control-row-count-test passes', 'in_scope' => 'app/admin/control-console.php']);
DecidingPm::alreadyDone($pdo, $a1, 'release #406 (needs-founder-2.zip) is live: deliveries/README.md:314', $PM);
$a = $row($a1); $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE parent_id = ? AND ticket = 'work'"); $st->execute([$a1]); $c1 = (int) $st->fetchColumn();
$ok((string) $a['stage'] !== 'confirmation', '#215\'s pattern: a counted claim never puts an Audit ticket at Confirmation (it is at ' . $a['stage'] . ')');
$ok($c1 > 0 && (string) $row($c1)['stage'] === 'confirmation' && (string) $row($c1)['done_when'] === 'control-row-count-test passes', 'its Work ticket opened with its terms and carries the claim to Confirmation, where its verify proves it');
$ok((string) $a['stage'] === 'confirmed', 'the Audit ticket waits at Confirmed for that Work ticket');
$a2 = $mk('Release #528 was stopped by the Design check', ['ticket' => 'audit', 'stage' => 'confirmation', 'done_when' => 'palette-3f6212-test passes', 'in_scope' => 'website/admin/guide-edit.php']);
GaugeTasks::advanceOne($pdo, $a2);
$st->execute([$a2]); $c2 = (int) $st->fetchColumn();
$ok((string) $row($a2)['stage'] === 'confirmed' && $c2 > 0 && (string) $row($c2)['stage'] === 'planning', '#1121, already stuck at Confirmation, is healed on its next read: its Work ticket opens at Planning');
$ok((string) $row($c2)['in_scope'] === 'website/admin/guide-edit.php' && $recs($a2, 'Its Work ticket opened (#2067 r6): %') === 1, 'with its scope, and the Audit ticket says where its work went');
GaugeTasks::advanceOne($pdo, $a2); $st->execute([$a2]); $ok(count($st->fetchAll()) === 1, 'read again: no second Work ticket');
$w1 = $mk('A fix whose rework release was stopped', ['ticket' => 'work', 'stage' => 'confirmation', 'rel' => 'fix-1.zip', 'done_when' => $DW]);
$say = $call('GaugeTasks', 'onReleaseStopped', $pdo, $w1, 612, 'release #612 was stopped by the before-and-after check: 406 /api/stg-csp.php');
$ok((string) $row($w1)['stage'] === 'planning' && (string) $row($w1)['rel'] === '', 'a Work ticket at Confirmation whose release was stopped returns to Planning by itself, its earlier release no longer named (' . $say . ')');
$w2 = $mk('At Building', ['ticket' => 'work', 'stage' => 'building']); $call('GaugeTasks', 'onReleaseStopped', $pdo, $w2, 613, 'stopped'); $ok((string) $row($w2)['stage'] === 'building', 'at Building it stays (relGone\'s)');
$old = $mk('Stuck at Confirmation, nothing in flight', ['ticket' => 'work', 'stage' => 'confirmation', 'rel' => '', 'done_when' => $DW]);
$busy = $mk('At Confirmation, its verify running', ['ticket' => 'work', 'stage' => 'confirmation', 'rel' => '', 'done_when' => $DW, 'session' => 'PM task call (9-1)']);
$new = $mk('Its replacement', ['ticket' => 'work', 'stage' => 'planning']);
$res = QueueReview::replaceInto($pdo, $new, [$old, $busy], 'Session (s)');
$ok($row($old) === null || GaugeTasks::task($pdo, $old)['undone_at'] !== null, '--replaces consolidates a Confirmation ticket with nothing in flight (' . implode('; ', $res) . ')');
$ok(GaugeTasks::task($pdo, $busy)['undone_at'] === null, 'and keeps one whose verify call is running');

// ---- (4) the plan pool on the site -------------------------------------------------------------------------------------------------
$now = time(); UsageMeter::$now = $now; UsageMeter::forget();
$ok(UsageMeter::capacityWhy($pdo, 'verify') === '', 'before: the site says free');
$out = json_encode(['out' => true, 'since' => gmdate('Y-m-d\TH:i:s\Z', $now - 60), 'until' => gmdate('Y-m-d\TH:i:s\Z', $now + 3600), 'why' => 'its plan call ended in error having used no model (empty modelUsage)', 'run' => '50082144872', 'step' => 'plan']);
$line = $call('UsageMeter', 'readPlanPool', $pdo, $out); UsageMeter::forget();
$w = UsageMeter::capacityWhy($pdo, 'verify');
$ok(preg_match(UsageMeter::CAPACITY, $w) === 1 && str_contains($w, 'plan pool is out') && str_contains($w, '50082144872'), 'the 14:49 pattern: with the pool out, a verify call waits on capacity (' . mb_substr($w, 0, 120) . '…)');
$ok(UsageMeter::batchLane($pdo, 'scope') && UsageMeter::batchLane($pdo, 'approve') && !UsageMeter::batchLane($pdo, 'verify'), 'scope and approve take the Batch lane; verify waits');
$ok(str_starts_with($line, 'Plan pool out (#2067 r6)') && $call('UsageMeter', 'readPlanPool', $pdo, $out) === '', 'the pull says it once');
$call('UsageMeter', 'readPlanPool', $pdo, null, false); UsageMeter::forget(); $ok(UsageMeter::capacityWhy($pdo, 'verify') !== '', 'an unread file changes nothing');
$back = $call('UsageMeter', 'readPlanPool', $pdo, json_encode(['out' => false, 'since' => gmdate('Y-m-d\TH:i:s\Z', $now), 'why' => 'run 2 plan used a model'])); UsageMeter::forget();
$ok(UsageMeter::capacityWhy($pdo, 'verify') === '' && str_starts_with($back, 'Plan pool answers again'), 'the pool answers again: the site is free and the Delayed calls start (' . $back . ')');
$call('UsageMeter', 'readPlanPool', $pdo, json_encode(['out' => true, 'until' => gmdate('Y-m-d\TH:i:s\Z', $now - 5)])); UsageMeter::forget(); $ok(UsageMeter::capacityWhy($pdo, 'verify') === '', 'a state past its until is no hold');

$pdo->exec('DROP DATABASE r6x2067_test');
echo $f ? "FAILED $f of $n\n" : "all $n passed\n"; exit($f ? 1 : 0);
