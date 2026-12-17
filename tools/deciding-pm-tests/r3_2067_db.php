<?php
// tools/deciding-pm-tests/r3_2067_db.php — ticket #2067 r3 on a real MariaDB: the live app with this build's files over it.
//   php r3_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The CEO's brief for r3 (Jason's moves 14096, 14097, 14102; the blueprint "A ticket, start to finish", its rules, Steps 9, 12 and 14):
//   (1) events, not timers: every status, condition or obstacle change on a ticket kicks the PM at once, through one path; no time-based kick;
//   (2) one writer for the 5W record (who, what, where, when, why) of every step, with role, cost and stage timing;
//   (3) a runaway path (more than guard_path_calls calls of one kind in guard_path_minutes) trips and pauses only that path: today's 13:26 UTC
//       pattern (88 approve calls in 42 minutes after release #688, r4a's first overdue pass) fails on the live copy and passes here;
//   (4) a release held for its Tier 4 or design review starts that review on the hold whoever holds its ticket (#682, 12:43-13:15 UTC, while
//       a session held #752); the builder's own review never counts;
//   (5) an unchanged re-send of a withdrawn release is checked again, never "already release #N" (#2090's report-2090-4, release #690).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php r3_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'Releases'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$has = fn (string $c, string $m) => method_exists($c, $m);

// ---- (2) pure: the 5W of a record
$now = 1797500000;
if ($has('QueueDispatch', 'fiveW')) {
    $w = QueueDispatch::fiveW('Builder (session_01ABCdefGH)', '', 'decision', 'Chose X per R2 (https://github.com/degraffics/traversence/pull/2522).', [], ['stage' => 'building', 'stage_at' => gmdate('Y-m-d H:i:s', $now - 600)], $now);
    $ok($w['who'] === 'Builder · session_01ABCdefGH' && $w['role'] === '' && $w['stage'] === 'building' && $w['stage_s'] === 600 && $w['link'] === 'https://github.com/degraffics/traversence/pull/2522' && $w['why_ref'] === 'R2' && $w['at'] === gmdate('Y-m-d H:i:s', $now),
        'pure 5W: who (role · session), where (stage, link), when (now, 600 s into Building), why (R2); the role column stays the writer\'s (' . json_encode($w) . ')');
    $ok(QueueDispatch::fiveW('Project Manager (pm-run 50077503863)', 'project-manager', 'result', 'PM delivery run 50077503863 group 000 (#106): partial; cost $0.21', [], [], $now)['who'] === 'project-manager · pm-run 50077503863'
        && QueueDispatch::fiveW('Project Manager (pm-run 50077503863)', 'project-manager', 'result', 'x; cost $0.21', [], [], $now)['cost_usd'] === 0.21, 'pure 5W: a PM run\'s result: its role and run, its cost from its words');
    $ok(QueueDispatch::fiveW('PM task call (2067-261217133054)', '', 'outcome', 'Task call 2067-261217133054: failed · … (cost $0.14)', [], [], $now)['who'] === 'PM task call · call 2067-261217133054'
        && QueueDispatch::fiveW('PM task call (2067-261217133054)', '', 'outcome', '… (cost $0.14)', [], [], $now)['cost_usd'] === 0.14, 'pure 5W: a task call\'s outcome: its call and cost');
    $ok(QueueDispatch::fiveW('Builder (session_x1234567)', '', 'end', 'done; cost $8.76', [], [], $now)['cost_usd'] === null && QueueDispatch::fiveW('Builder (session_x1234567)', '', 'end', 'done', ['cost_usd' => 8.76], [], $now)['cost_usd'] === 8.76,
        'pure 5W: an end\'s cost is what its writer gives (UsageMeter counts it as spend), never read from its words');
    $ok(QueueDispatch::fiveW('system · Guard rails', 'project-manager', 'decision', 'Guard rail tripped (decisions/0183 §5).', [], [], $now)['who'] === 'project-manager · system'
        && QueueDispatch::fiveW('system · Guard rails', '', 'decision', 'decisions/0183 §5 says so', [], [], $now)['why_ref'] === 'decisions/0183 §5', 'pure 5W: the system\'s records; a decision\'s section as why');
    $ok(QueueDispatch::fiveW('Builder (session_x1234567)', '', 'decision', 'x', ['at' => gmdate('Y-m-d\TH:i:s\Z', $now - 3600)], [], $now)['at'] === gmdate('Y-m-d H:i:s', $now - 3600)
        && QueueDispatch::fiveW('Builder (session_x1234567)', '', 'decision', 'x', ['at' => gmdate('Y-m-d H:i:s', $now + 3600)], [], $now)['at'] === gmdate('Y-m-d H:i:s', $now)
        && QueueDispatch::fiveW('Builder (session_x1234567)', '', 'decision', 'x', ['at' => '2026-01-01 00:00:00'], [], $now)['at'] === gmdate('Y-m-d H:i:s', $now), 'pure 5W: when: a real past time the writer gives (within 30 days), else now');
} else $ok(false, 'QueueDispatch::fiveW exists (the live copy has no one 5W writer)');

// ---- (2) one writer: no file but QueueDispatch.php inserts a ticket's record itself
$direct = [];
foreach (glob("$app/lib/*.php") as $p) if (basename($p) !== 'QueueDispatch.php' && preg_match('/\b(?:INSERT(?:\s+IGNORE)?|REPLACE)\s+INTO\s+control_ticket_sessions\b/i', (string) file_get_contents($p))) $direct[] = basename($p);
$ok($direct === [], 'one writer: every record goes through QueueDispatch::insertRecord (direct writers: ' . (implode(', ', $direct) ?: 'none') . ')');

// ---- a real database
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r3_2067_test'); $pdo->exec('CREATE DATABASE r3_2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r3_2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo); Releases::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    GaugeTasks::stepAdd($pdo, $id, 'its Done when on live', 'the verifier reads it', 'a verify that passes', 'tester');
    $set += ['ticket' => 'work', 'stage' => 'planning', 'session' => ''];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$asks = []; $runs = [['id' => 4999000001, 'status' => 'in_progress']]; $sent = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
DecidingPm::$claimsJson = '{"claims":[]}';
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent', ['stage' => 'building']);
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'setup: the deciding PM is on, the stage dispatch off');

// ---- (2) on the database: record() and the quiet writers carry the 5W
$t5 = $mk('A ticket at Building for an hour', ['stage' => 'building']);
$pdo->prepare('UPDATE control_gauge_tasks SET stage_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id = ?')->execute([$t5]);
$rid = QueueDispatch::record($pdo, $t5, 'Builder (session_01ABCdefGH)', 'decision', 'Chose the one writer (decisions/0183 §5): https://github.com/degraffics/traversence/pull/1', 'Builder');
$row = $pdo->query("SELECT * FROM control_ticket_sessions WHERE id = $rid")->fetch(PDO::FETCH_ASSOC);
$ok(($row['who_id'] ?? '') === 'Builder · session_01ABCdefGH' && ($row['stage'] ?? '') === 'building' && abs((int) ($row['stage_s'] ?? 0) - 3600) < 120 && ($row['link'] ?? '') === 'https://github.com/degraffics/traversence/pull/1' && ($row['why_ref'] ?? '') === 'decisions/0183 §5' && $row['role'] === 'Builder',
    'record(): who, what, where (stage, link), when (an hour into Building), why on the row');
$nid = DecidingPm::note($pdo, $t5, 'Project Manager (pm-run 50077503863)', DecidingPm::NOTE . 'Do — group g');
$row = $pdo->query("SELECT * FROM control_ticket_sessions WHERE id = $nid")->fetch(PDO::FETCH_ASSOC);
$ok(($row['who_id'] ?? '') === 'project-manager · pm-run 50077503863' && ($row['stage'] ?? '') === 'building' && $row['role'] === 'project-manager', 'DecidingPm::note (a quiet writer) writes the same 5W through the one writer');
$eid = QueueDispatch::record($pdo, $t5, 'Builder (session_01ABCdefGH)', 'end', 'r3 done', 'Builder', ['cost_usd' => 4.5, 'context_k' => 150]);
$row = $pdo->query("SELECT * FROM control_ticket_sessions WHERE id = $eid")->fetch(PDO::FETCH_ASSOC);
$ok((float) $row['cost_usd'] === 4.5 && (int) $row['context_k'] === 150, 'an end\'s cost and context as given');
$did = QueueDispatch::record($pdo, $t5, 'PM task call (' . $t5 . '-261217140000)', 'decision', 'Tier 4 review …', 'PM task call', ['cost_usd' => 0.3]);
$ok((float) $pdo->query("SELECT cost_usd FROM control_ticket_sessions WHERE id = $did")->fetchColumn() === 0.3, 'a call\'s cost on any of its records (start, decision, question, end), not only an end\'s');

// ---- (1) every change kicks the PM at once, through one path; no time-based kick
$fresh = function () use ($pdo) { SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode(['at' => time() - 900, 'out_at' => time() - 600, 'sig' => 'old', 'why' => 'before']));
    if (method_exists('DecidingPm', 'forgetChanges')) DecidingPm::forgetChanges(); };
$x = $mk('A ticket the PM has not triaged');   // made while a run goes: nothing asked for it yet
$runs = [];
$y = $mk('A ticket a session moves', ['stage' => 'planning', 'goal' => 'g', 'done_when' => 'x-test passes']); GaugeTasks::noDecision($pdo, $y, 'tester');
$fresh(); $n0 = count($pm()); GaugeTasks::move($pdo, $y, 'building', 'Builder (session_mover)', 'built');
$ok(count($pm()) === $n0 + 1 && $recs(2035, DecidingPm::ASKED . '%a stage move%') >= 1, 'a stage move kicks the PM at once (' . (count($pm()) - $n0) . ' run asked)');
$fresh(); $n0 = count($pm()); QueueDispatch::record($pdo, $y, 'Builder (session_mover)', 'decision', 'A condition changed: its files are free.', 'Builder');
$ok(count($pm()) === $n0 + 1, 'a record on a ticket kicks the PM at once');
$fresh(); $n0 = count($pm()); GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (session_mover)', 'id' => $y, 'priority' => 'urgent']]]));
$ok(count($pm()) === $n0 + 1, 'a queue move (its priority) kicks the PM at once (' . (count($pm()) - $n0) . ')');
$fresh(); $n0 = count($pm()); GaugeTasks::withdraw($pdo, $y, 'a duplicate', 'tester');
$ok(count($pm()) === $n0 + 1, 'a withdrawal kicks the PM at once');
$fresh(); $n0 = count($pm()); DecidingPm::resume($pdo); PmCommand::backstop($pdo);
$ok(count($pm()) === $n0, 'no timer: the drain\'s backstop and the 5-minute pass kick nothing on time alone (r4\'s overdue event is the absence\'s)');
// a queue pull applying many moves asks GitHub once (web requests coalesce; the run reads the queue as it starts)
if (property_exists('DecidingPm', 'coalesce')) {
    DecidingPm::$coalesce = true; $fresh(); $n0 = count($pm()); $z = $mk('Another ticket');
    $mv = []; for ($i = 0; $i < 6; $i++) $mv[] = ['n' => 10 + $i, 'session' => 'Builder (session_mover)', 'id' => $z, 'record' => ['kind' => 'decision', 'body' => 'step ' . $i]];
    GaugeTasks::fromGit($pdo, json_encode(['moves' => $mv]));
    $ok(count($pm()) === $n0 + 1, 'a queue pull of 6 records kicks once (' . (count($pm()) - $n0) . ' asked), the later changes riding on that run');
    DecidingPm::$coalesce = null;
} else $ok(false, 'DecidingPm::$coalesce exists (a queue pull\'s changes ride on one kick)');

// ---- (3) the runaway path: today's 13:26 UTC pattern
final class R3Escalate { public static function escalate(PDO $pdo, int $id, int $qid): string { return self::route($pdo, $id, $qid); }
    private static function route(PDO $pdo, int $id, int $qid): string { return TaskCall::start($pdo, $id, 'approve', $qid); } }
final class R3Questions { public static function sweep(PDO $pdo, int $id, int $qid): string { return TaskCall::start($pdo, $id, 'approve', $qid); } }
$ask = function (int $id, string $q) use ($pdo): int { QueueDispatch::record($pdo, $id, 'Builder (pm-run 49969130394, group 000)', 'question', $q, 'Builder');
    return (int) $pdo->query("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question'")->fetchColumn(); };
$t0 = time(); $started = 0; $refused = []; $s0 = count($sent);
for ($i = 0; $i < 88; $i++) {   // 88 answer calls in 42 minutes, one path, one per ticket (r4a's first overdue pass)
    if (property_exists('FlowGuard', 'clock')) FlowGuard::$clock = $t0 + (int) round($i * 42 * 60 / 88);
    $id = $mk('Overdue ticket ' . $i, ['stage' => 'building']); $q = $ask($id, 'COO: #' . $id . ' is overdue: who acts?');
    $w = R3Escalate::escalate($pdo, $id, $q); if ($w === '') $started++; else $refused[] = $w;
}
$lim = defined('FlowGuard::PATH_CALLS') ? FlowGuard::PATH_CALLS : 20;
$ok($started <= $lim + 1 && count($sent) - $s0 === $started, 'the 13:26 pattern: one path\'s 88 approve calls in 42 minutes stop at its limit (' . $started . ' started, the most ' . ($lim + 1) . ')');
$ok($refused && str_starts_with($refused[0], FlowGuard::PAUSED) && str_contains($refused[0], 'runaway path') && str_contains($refused[0], 'R3Escalate::escalate'), 'the rest are refused "paused: guard rail (a runaway path: …)", naming the path: ' . mb_substr((string) ($refused[0] ?? ''), 0, 160));
$cause = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE source LIKE 'The system: a guard rail (guard:p:%' AND cleared_at IS NULL")->fetchColumn();
$ok($cause > 0 && (string) $task($cause)['lane'] === FlowGuard::LANE_FLOW && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE source LIKE 'The system: a guard rail (guard:p:%'")->fetchColumn() === 1,
    'one cause ticket in the COO\'s lane records the trip (#' . $cause . ')');
$o = $mk('A ticket another path routes', ['stage' => 'building']); $q = $ask($o, 'Which name fits?');
$ok(R3Questions::sweep($pdo, $o, $q) === '', 'only the offender is paused: another path\'s approve call starts');
$o2 = $mk('Another ticket', ['stage' => 'confirmation']); $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'building' WHERE id = ?")->execute([$o2]);
// its closing lifts the pause: the path starts again
if ($cause > 0) { $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$cause]); FlowGuard::sweep($pdo, false); }
$id = $mk('After the cause closed', ['stage' => 'building']); $q = $ask($id, 'COO: who acts?');
if (property_exists('FlowGuard', 'clock')) FlowGuard::$clock = $t0 + 43 * 60;
$ok(R3Escalate::escalate($pdo, $id, $q) === '', 'the cause ticket closed: the pause lifts and the path starts calls again (its count starts again)');
// the normal pattern: 19 calls in 86 minutes never trips
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'g%'"); $tr = 0;
for ($i = 0; $i < 19; $i++) { if (property_exists('FlowGuard', 'clock')) FlowGuard::$clock = $t0 + 7200 + (int) round($i * 86 * 60 / 19);
    $id = $mk('Ordinary ' . $i, ['stage' => 'building']); $q = $ask($id, 'Which name fits?'); if (R3Escalate::escalate($pdo, $id, $q) !== '') $tr++; }
$ok($tr === 0 && (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k LIKE 'guard:p:%'")->fetchColumn() === 0, 'the ordinary rate (19 calls in 86 minutes, as before 13:26) never trips');
if (property_exists('FlowGuard', 'clock')) FlowGuard::$clock = null;
$ok(method_exists('FlowGuard', 'pathOf') && FlowGuard::pathOf([['class' => 'TaskCall', 'function' => 'start'], ['class' => 'DecidingPm', 'function' => 'routeQuestion'], ['class' => 'ExpectedTime', 'function' => 'escalate'], ['class' => 'QueueDispatch', 'function' => 'drain']]) === 'ExpectedTime::escalate > DecidingPm::routeQuestion',
    'pure: a path is the two frames above TaskCall::start');

// ---- (4) a held release's review starts whoever holds its ticket; the builder's own review never counts
$t4 = $mk('Parallel PM runs', ['stage' => 'implementation', 'session' => 'Builder (session_01HOLDER1)']);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 30, 'session' => 'Builder (session_01HOLDER1)', 'id' => $t4, 'release' => 'parallel-pm-752.zip']]]));
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'implementation', session = 'Builder (session_01HOLDER1)' WHERE id = ?")->execute([$t4]);
$pdo->exec("INSERT INTO site_releases (id, title, zip_name, state, created_at, updated_at) VALUES (682, 'parallel-pm-752', 'parallel-pm-752.zip', 'staged', NOW(), NOW())");
$s0 = count($sent);
$w = TaskCall::onReviewHold($pdo, ['ticket' => $t4, 'rid' => 682, 'zip' => 'parallel-pm-752.zip', 'area' => 'ticket-tier', 'visitor' => [], 'due' => ['exec' => 'COO'], 'resend' => null]);
$ok($w === '' && count($sent) === $s0 + 1 && $recs($t4, 'Called a task session (release-review, call %') === 1, 'the hold starts its review call while a session holds the ticket (#682 while #752 was held): ' . ($w ?: 'started'));
$ok((string) $task($t4)['session'] === 'Builder (session_01HOLDER1)', 'the review call never takes the holder\'s place: the session keeps the ticket');
$exec = (string) Releases::agentReviews($pdo, 682, $t4, '', [])['who'];   // the executive its ticket's lane names
QueueDispatch::record($pdo, $t4, $exec . ' (session_01HOLDER1)', 'decision', 'Tier 4 review of release #682: pass — Prior Ruling Check: 0183 §5', $exec);
$rv = Releases::agentReviews($pdo, 682, $t4, '', []);
$ok(!$rv['exec'], 'a session never reviews its own release: the builder\'s "pass" (as the ' . $exec . ') does not count');
QueueDispatch::record($pdo, $t4, 'PM task call (' . $t4 . '-261217131500)', 'decision', 'Tier 4 review of release #682: pass — Prior Ruling Check: 0183 §5', $exec);
$ok(Releases::agentReviews($pdo, 682, $t4, '', [])['exec'] === true, 'the review call\'s own "pass" counts');

// ---- (5) a withdrawn release's unchanged re-send is checked again
$pdo->exec("INSERT INTO site_releases (id, title, zip_name, state, created_at, updated_at) VALUES (690, 'report-2090-3', 'report-2090-3.zip', 'withdrawn', NOW(), NOW()), (691, 'live one', 'x.zip', 'live', NOW(), NOW())");
if ($has('Releases', 'recheckOf')) {
    $sha = str_repeat('ab', 20);
    $a1 = Releases::recheckOf($pdo, $sha, 690); $a2 = Releases::recheckOf($pdo, $sha, 690); $a3 = Releases::recheckOf($pdo, $sha, 690);
    $ok(str_contains($a1, 'release #690, which was withdrawn: checked again') && $a2 !== '' && $a3 === '', 'the same build as withdrawn release #690 is checked again (twice at most per build, so it never loops)');
    $ok(Releases::recheckOf($pdo, str_repeat('cd', 20), 691) === '', 'a build whose release stands (live) is still "already release #N"');
} else $ok(false, 'Releases::recheckOf exists (the live copy answers "already release #690" and drops the re-send)');
$src = (string) file_get_contents("$app/lib/Releases.php");
$ok((bool) preg_match('/recheckOf\(\$pdo, \$f\[\'sha\'\], \$had\)[^\n]*\n\s*if \(\$again !== \'\'\) \{ \$had = 0; \}\s*\n\s*if \(\$had\) \{ DocsRepo::takeFromInbox/', $src), 'the inbox read checks a withdrawn release\'s re-send again before "already release #N"');

if (!getenv('KEEP')) $pdo->exec('DROP DATABASE r3_2067_test');
echo $f ? "$f of $n failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
