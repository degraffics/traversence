<?php
// #2534 (move 22459; 0184 §8's note of 2026-12-25 ~15:00 UTC): how much of the work the site does. For each support ticket the moves by
// the site's own code and agents are counted against those by sessions (SiteShare::forTickets, words, summary); a session move on a ticket
// that isn't machinery work opens one machinery ticket by code, naming the step the site didn't take (SiteShare::afterMoves, called from
// SupportRun::fromGit and GaugeTasks::fromGit). Real SupportQueue, SupportIntake, SupportRun and SiteShare on MariaDB.
//   php test_site_share.php <site root copy>/app        (MYSQL_TEST_DSN from the environment or tools/test-db.json)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SiteShare.php')) { fwrite(STDERR, "usage: php test_site_share.php <site root copy>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/SiteShare.php'; require_once $app . '/lib/GaugeTasks.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['control_gauge_tasks', 'control_gauge_task_steps', 'control_gauge_task_moves', 'support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'control_log', 'control_alarms', 'control_gauge_task_git', 'site_share_flags', 'control_ticket_sessions'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
SupportQueue::reset(); SupportQueue::ensure($pdo); SiteShare::reset();
SupportRun::$sender = fn (string $ev, array $p): string => '';
SupportRun::$runnerState = fn (string $file): ?string => 'active';
$pdo->exec("CREATE TABLE control_gauge_task_git (n INT UNSIGNED NOT NULL PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NULL, session VARCHAR(80) NOT NULL DEFAULT '', result VARCHAR(400) NOT NULL DEFAULT '', rescue TINYINT NULL)");

$open = function (string $area, string $channel = 'Staff', ?int $work = null) use ($pdo): int {
    return SupportQueue::open($pdo, ['channel' => $channel, 'category' => 'Request', 'area' => $area, 'subject' => 'Test ' . $area, 'request' => 'x', 'priority' => 3, 'tier' => 1, 'legacy_task_id' => $work], 'the system');
};
$S = fn (int $id): array => SiteShare::forTickets($pdo, [$id])[$id];
$flags = fn (): array => $pdo->query("SELECT * FROM support_tickets WHERE intake_key LIKE 'system:site-share-%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$moveN = 7000; $move = function (array $m) use ($pdo, &$moveN) { $m['n'] = ++$moveN; return [$m['n'], SupportRun::fromGit($pdo, json_encode(['moves' => [$m]]))]; };
$B = 'Builder (session_01AbCdEfGhIjKlMn)';

// 1. counting: the site's lines and sessions' lines, and the queue moves on its Work ticket
$areas = SupportQueue::areas(); $plain = '';
$mach = SiteShare::machineryAreas();
foreach ($areas as $a) if (!in_array($a, $mach, true)) { $plain = $a; break; }
$ok('1a machinery areas come from the intake map (system source), with its provisional area', in_array('dashboard/support', $mach, true) && in_array('config/alarms', $mach, true) && in_array('config/releases', $mach, true), $mach);
$t1 = $open($plain, 'Staff', 501);
foreach (['the system', 'st-98-123456', 'support-live-read (workflow run 99)', 'release-send (workflow)', 'Maria Staff', 'PM task call (pm-run 123456, verify)', 'Project Manager (pm-run 123456)'] as $who) SupportQueue::line($pdo, $t1, 'action', $who, 'a site move');
$base = $S($t1);
$ok('1b lines by the system, a task run, workflows, staff and PM runs are the site\'s', $base['session'] === 0 && $base['site'] === 8, $base);   // 8: the import line too
$ok('1c no session moves reads "Site 8 of 8 moves"', SiteShare::words($base) === 'Site 8 of 8 moves', SiteShare::words($base));
SupportQueue::line($pdo, $t1, 'action', $B, 'a session record');
$pdo->exec("INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (1, UTC_TIMESTAMP(), 501, 'Session (session_01AbCdEfGhIjKlMn)', 'Move 1: stage build'), (2, UTC_TIMESTAMP(), 501, 'release-send (workflow)', 'ok'), (3, UTC_TIMESTAMP(), 999, 'Session (session_01AbCdEfGhIjKlMn)', 'other ticket')");
$s = $S($t1);
$ok('1d a session\'s record and its queue move are sessions\'; the workflow\'s queue move is the site\'s; another ticket\'s isn\'t counted', $s === ['site' => 9, 'session' => 2, 'all' => 11, 'pct' => 81, 'build' => 0], $s);
$ok('1e words', SiteShare::words($s) === 'Site 9 of 11 moves (81%) · 2 by sessions', SiteShare::words($s));
$ok('1f no moves', SiteShare::words(['site' => 0, 'session' => 0, 'all' => 0, 'pct' => null]) === 'No moves yet');
$ok('1g the page\'s span is escaped and carries the percent', strpos(SiteShare::html($s), 'data-site-share="81"') !== false && strpos(SiteShare::html($s), 'Site 9 of 11 moves (81%)') !== false, SiteShare::html($s));
$ok('1h a session id names a session whatever its role; a PM run does not; the count uses the same rule as Rescues::bySession', SiteShare::isSession('SESSION_01ABCDEFGH') === Rescues::bySession('SESSION_01ABCDEFGH') && SiteShare::isSession('xsession_01AbCdEfGh') === Rescues::bySession('xsession_01AbCdEfGh') && SiteShare::isSession('session_01AbCdEfGhIjKlMn (as Project Manager)') && SiteShare::isSession('CTO (subagent of session_01AbCdEfGhIjKlMn)') && !SiteShare::isSession('st-98-1') && !SiteShare::isSession('PM task call (session_01AbCdEfGhIjKlMn)'));

// 2. a session's support move on a non-machinery ticket opens ONE machinery ticket per step kind (the CTO's Tier 4, move 22538), naming the step
// and, in its thread, the ticket; the same step on another ticket adds a line; another step is its own ticket; read twice adds nothing
[$m1] = $move(['event' => 'record', 'ticket' => $t1, 'kind' => 'decision', 'role' => 'Builder', 'note' => 'decided by hand', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$f = $flags();
$ok('2a one System machinery ticket, opened by code', count($f) === 1 && $f[0]['channel'] === 'System', $f);
$tn = (string) $pdo->query("SELECT ticket_no FROM support_tickets WHERE id = $t1")->fetchColumn();
$fid = (int) ($f[0]['id'] ?? 0);
$named = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $fid AND body LIKE " . $pdo->quote('%' . $tn . '%'))->fetchColumn();
$ok('2b it names the step the site didn\'t take, keyed by its kind, and the ticket on its thread', $f && strpos((string) $f[0]['subject'], 'recording the ticket\'s decision by hand') !== false && $f[0]['intake_key'] === 'system:site-share-support-record-decision' && $named > 0, [$f[0]['subject'] ?? null, $f[0]['intake_key'] ?? null, $named]);
$t2 = $open($plain);
$move(['event' => 'record', 'ticket' => $t2, 'kind' => 'decision', 'role' => 'Builder', 'note' => 'again', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$f2 = $flags();
$more = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $fid AND body LIKE 'Another session move:%'")->fetchColumn();
$ok('2c the same step on a second ticket: still one machinery ticket, one more line on it', count($f2) === 1 && $more === 1, [count($f2), $more]);
$move(['event' => 'record', 'ticket' => $t1, 'kind' => 'result', 'role' => 'Release & QA', 'note' => 'other step', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$ok('2c2 another kind of step is its own machinery ticket', count($flags()) === 2, count($flags()));
$ok('2c3 the machinery ticket adds no line to the ticket it counts', $S($t1)['site'] === 9, $S($t1));
$again = SiteShare::afterMoves($pdo, 'support', [['n' => $m1, 'event' => 'record', 'ticket' => $t1, 'kind' => 'decision', 'session' => 'session_01AbCdEfGhIjKlMn']]);
$more2 = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $fid AND body LIKE 'Another session move:%'")->fetchColumn();
$ok('2d the same move read again flags nothing', $again === 0 && $more2 === 1, [$again, $more2]);
$ok('2e the flag is kept with its move', (int) $pdo->query("SELECT COUNT(*) FROM site_share_flags WHERE source = 'support' AND flag_ticket_id = $fid")->fetchColumn() === 2);
$byStep = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE 'system:site-share-%' AND intake_key NOT LIKE 'system:site-share-fault-%'")->fetchColumn();

// 3. machinery tickets and the site's own moves open nothing
$before = count($flags());
$t3 = $open('dashboard/support');
$move(['event' => 'record', 'ticket' => $t3, 'kind' => 'start', 'role' => 'Release & QA', 'note' => 'machinery fix', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$t3b = $open($plain, 'System');
$move(['event' => 'record', 'ticket' => $t3b, 'kind' => 'start', 'role' => 'Release & QA', 'note' => 'machinery fix', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$t3c = $open($plain);
$move(['event' => 'record', 'ticket' => $t3c, 'kind' => 'start', 'role' => 'Verify', 'note' => 'by code', 'evidence' => 'x', 'session' => 'st-98-777777']);
$ok('3a a machinery area, a System ticket, and a task run\'s move open nothing', count($flags()) === $before, count($flags()) - $before);
// a session's own area change never exempts its later moves (ADR condition 2); the Project Manager's does
$t3d = $open($plain);
SupportQueue::line($pdo, $t3d, 'action', $B, 'Area ' . $plain . ' → dashboard/support');
$pdo->prepare('UPDATE support_tickets SET area = ? WHERE id = ?')->execute(['dashboard/support', $t3d]);
$move(['event' => 'record', 'ticket' => $t3d, 'kind' => 'start', 'role' => 'Release & QA', 'note' => 'n', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$fl = fn (int $id): int => (int) $pdo->query('SELECT COUNT(*) FROM site_share_flags WHERE ticket_id = ' . $id)->fetchColumn();
$ok('3b an area a session gave itself doesn\'t exempt it', $fl($t3d) === 1, $fl($t3d));
SupportQueue::line($pdo, $t3d, 'action', 'Project Manager (session_01PmPmPmPmPmPmPm)', 'Area dashboard/support → dashboard/support: a role named in free text');
$move(['event' => 'record', 'ticket' => $t3d, 'kind' => 'end', 'role' => 'Release & QA', 'note' => 'n', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$ok('3c a session naming itself Project Manager doesn\'t exempt it (Tier IV ruling (a), move 22539)', $fl($t3d) === 2, $fl($t3d));
SupportQueue::line($pdo, $t3d, 'action', 'Project Manager (pm-run 4242)', 'Area dashboard/support → dashboard/support: the Project Manager\'s run');
$move(['event' => 'record', 'ticket' => $t3d, 'kind' => 'question', 'role' => 'Builder', 'note' => 'n', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$ok('3c2 the area given by a Project Manager run, as the site records it, exempts later moves', $fl($t3d) === 2, $fl($t3d));
$t3e = $open($plain);
SupportQueue::line($pdo, $t3e, 'action', 'Maria Staff', 'Area ' . $plain . ' → dashboard/supportx');
$pdo->prepare('UPDATE support_tickets SET area = ? WHERE id = ?')->execute(['dashboard/support', $t3e]);
SupportQueue::line($pdo, $t3e, 'action', $B, 'Area dashboard/supportx → dashboard/support');
$move(['event' => 'record', 'ticket' => $t3e, 'kind' => 'start', 'role' => 'Release & QA', 'note' => 'n', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$t3f = $open('dashboard/support');
$pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute(['session:k-3f', $t3f]);   // a session opened it, naming that area (the session door)
$move(['event' => 'record', 'ticket' => $t3f, 'kind' => 'start', 'role' => 'Release & QA', 'note' => 'n', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$ok('3c4 a ticket a session opened in a machinery area isn\'t exempt by that area (QA, move 22540)', $fl($t3f) === 1, $fl($t3f));
$ok('3c3 a longer area starting with the same text is not that area', $fl($t3e) === 1, $fl($t3e));
$move(['event' => 'record', 'ticket' => $t3c, 'kind' => 'start', 'role' => 'Builder', 'note' => 'x', 'evidence' => '', 'session' => 'session_01AbCdEfGhIjKlMn']);   // refused: no evidence
$ok('3d a refused move flags nothing', (int) $pdo->query('SELECT COUNT(*) FROM site_share_flags WHERE ticket_id = ' . $t3c)->fetchColumn() === 0);

// 4. queue moves: a session's move on a Work ticket with a non-machinery support ticket; none for a Work ticket with no support ticket
$t4 = $open($plain, 'Staff', 600);
$pdo->exec("INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (40, UTC_TIMESTAMP(), 600, 'Session (session_01AbCdEfGhIjKlMn)', 'Move 40 (Session), task #600: stage build'), (41, UTC_TIMESTAMP(), 601, 'Session (session_01AbCdEfGhIjKlMn)', 'Move 41, task #601: stage build'), (42, UTC_TIMESTAMP(), 600, 'Session (session_01AbCdEfGhIjKlMn)', 'Move 42 refused: no'), (43, UTC_TIMESTAMP(), 600, 'release-send (workflow)', 'Move 43, task #600: record')");
$q = SiteShare::afterMoves($pdo, 'queue', [
    ['n' => 40, 'id' => 600, 'stage' => 'build', 'session' => 'Session (session_01AbCdEfGhIjKlMn)'],
    ['n' => 41, 'id' => 601, 'stage' => 'build', 'session' => 'Session (session_01AbCdEfGhIjKlMn)'],
    ['n' => 42, 'id' => 600, 'stage' => 'build', 'session' => 'Session (session_01AbCdEfGhIjKlMn)'],
    ['n' => 43, 'id' => 600, 'record' => ['kind' => 'result'], 'session' => 'release-send (workflow)'],
    ['n' => 44, 'new' => ['what' => 'x'], 'session' => 'Session (session_01AbCdEfGhIjKlMn)']]);
$f4 = $pdo->query("SELECT subject FROM support_tickets WHERE intake_key = 'system:site-share-queue-stage'")->fetchAll(PDO::FETCH_COLUMN);
$ok('4a one queue move flagged: the session\'s stage move on #600, naming it; not #601 (no support ticket), the refused one, the workflow\'s or a new ticket', $q === 1 && count($f4) === 1 && strpos($f4[0], 'moving the ticket\'s stage by hand (to build)') !== false, [$q, $f4]);

// 4b. a queue move through the real GaugeTasks::fromGit (its hook, not afterMoves called directly)
GaugeTasks::ensure($pdo);
$pdo->exec("INSERT INTO control_gauge_tasks (kind, gauge, item, at) VALUES ('fix', 'qa', 'Site share test ticket', UTC_TIMESTAMP())");
$w = (int) $pdo->lastInsertId();
$t4b = $open($plain, 'Staff', $w);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 9001, 'id' => $w, 'goal' => 'a goal set by hand', 'session' => 'Session (session_01AbCdEfGhIjKlMn)']]]));
$g = $pdo->query("SELECT COUNT(*) FROM site_share_flags WHERE source = 'queue' AND n = 9001 AND ticket_id = $t4b")->fetchColumn();
$gk = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key = 'system:site-share-queue-goal'")->fetchColumn();
$ok('4b GaugeTasks::fromGit\'s own hook flags a session\'s goal move, under its step', (int) $g === 1 && (int) $gk === 1, [$g, $gk]);
$ok('4c the counts take that queue move as the session\'s', $S($t4b)['session'] === 1, $S($t4b));

// 5. the queue's summary, and the endpoint's guard
$sum = SiteShare::summary($pdo, 24);
$ids = array_column($sum['tickets'], 'id');
$ok('5a summary: the window\'s share and the tickets with session moves', $sum['session'] > 0 && $sum['site'] > 0 && $sum['pct'] === (int) floor(100 * $sum['site'] / $sum['all']) && in_array($t1, $ids, true) && !in_array($t3c, $ids, true), $sum);
$row = array_values(array_filter($sum['tickets'], fn ($r) => $r['id'] === $t3));
$ok('5b a machinery ticket is marked so in the summary', $row && $row[0]['machinery'] === true, $row);
$ep = (string) file_get_contents(dirname($app) . '/' . (is_dir(dirname($app) . '/website') ? 'website' : 'sync-storage') . '/api/site-share.php');
$ok('5c the endpoint is GET, signed-in Back-Office staff only, and read-only', strpos($ep, "Auth::currentUser()") !== false && strpos($ep, "Access::canOpen('backoffice')") !== false && strpos($ep, "requireMethod('GET')") !== false && !preg_match('/\b(INSERT|UPDATE|DELETE)\b|afterMoves/', $ep));

// 7. a builder's own build records (Jason, 2026-12-26 ~19:05 UTC; 0184 §8's note, move 23454): start, result, release and end with a Builder
// role, on the ticket it builds, count apart as 'build' and are never flagged; every other session move still counts
$pdo->exec('DROP TABLE site_share_flags'); SiteShare::reset();
$ok('7a isBuild: a Builder role (any case, any words after) and a build kind only', SiteShare::isBuild('Builder (site share build rule)', 'start') && SiteShare::isBuild('builder', 'end') && SiteShare::isBuild('Builder', 'release') && SiteShare::isBuild('Builder', 'result')
    && !SiteShare::isBuild('Builder', 'decision') && !SiteShare::isBuild('Release & QA', 'start') && !SiteShare::isBuild('Not a Builder', 'start') && !SiteShare::isBuild('', 'start'));
$pdo->exec("INSERT INTO control_gauge_tasks (kind, gauge, item, at) VALUES ('fix', 'qa', 'Build rule test ticket', UTC_TIMESTAMP())");
$w7 = (int) $pdo->lastInsertId();
$t7 = $open($plain, 'Staff', $w7);
SupportQueue::line($pdo, $t7, 'action', 'the system', 'a site move');
SupportQueue::line($pdo, $t7, 'action', 'release-send (workflow)', 'a site move');
$sysBefore = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE 'system:site-share-%'")->fetchColumn();
$BR = 'Builder (site share build rule)';
foreach (['start', 'result', 'release', 'end'] as $k) $move(['event' => 'record', 'ticket' => $t7, 'kind' => $k, 'role' => $BR, 'note' => 'build ' . $k, 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$qn = 9100; $qm = [];
foreach (['start', 'result', 'release', 'end'] as $k) $qm[] = ['n' => ++$qn, 'id' => $w7, 'record' => ['kind' => $k, 'body' => 'Build ' . $k . ': tests 31/0', 'role' => $BR], 'session' => 'Builder (session_01AbCdEfGhIjKlMn)'];
$res7 = GaugeTasks::fromGit($pdo, json_encode(['moves' => $qm]));
$applied = count(array_filter($res7, fn ($l) => strpos($l, 'recorded (') !== false));
$s7 = $S($t7);
$sysAfter = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE 'system:site-share-%'")->fetchColumn();
$ok('7b the build records were applied (4 support records, 4 queue records)', $applied === 4 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $t7 AND agent LIKE 'Builder%'")->fetchColumn() === 4, [$res7]);
$ok('7c a ticket with only a builder\'s records plus site moves reads 100%, the build records counted apart', $s7['session'] === 0 && $s7['pct'] === 100 && $s7['build'] === 8 && $s7['site'] === 3, $s7);
$ok('7d they open no System ticket and flag nothing', $sysAfter === $sysBefore && (int) $pdo->query('SELECT COUNT(*) FROM site_share_flags WHERE ticket_id = ' . $t7)->fetchColumn() === 0, [$sysBefore, $sysAfter]);
$ok('7e the words name the build records', SiteShare::words($s7) === 'Site 3 of 3 moves · 8 build records', SiteShare::words($s7));
$sum7 = SiteShare::summary($pdo, 24);
$ok('7f the summary shows the build count, beside the share, and doesn\'t list the ticket', ($sum7['build'] ?? -1) >= 8 && !in_array($t7, array_column($sum7['tickets'], 'id'), true) && $sum7['all'] === $sum7['site'] + $sum7['session'] && strpos($sum7['words'], 'build record') !== false, array_diff_key($sum7, ['tickets' => 1]));
// everything else still counts: the same session's start recorded as another role, a builder's decision, its stage move
$move(['event' => 'record', 'ticket' => $t7, 'kind' => 'decision', 'role' => $BR, 'note' => 'a decision', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => ++$qn, 'id' => $w7, 'record' => ['kind' => 'start', 'body' => 'Gate work started', 'role' => 'Release & QA'], 'session' => 'Builder (session_01AbCdEfGhIjKlMn)'],
    ['n' => ++$qn, 'id' => $w7, 'goal' => 'a goal set by hand', 'session' => 'Builder (session_01AbCdEfGhIjKlMn)']]]));
$s7b = $S($t7);
$ok('7g a builder\'s decision, a start as another role and a goal move still count as session moves', $s7b['session'] === 3 && $s7b['build'] === 8 && $s7b['pct'] === 50, $s7b);
$ok('7h and they are flagged (one each)', (int) $pdo->query('SELECT COUNT(*) FROM site_share_flags WHERE ticket_id = ' . $t7)->fetchColumn() === 3, $pdo->query('SELECT source, n, step FROM site_share_flags WHERE ticket_id = ' . $t7)->fetchAll(PDO::FETCH_ASSOC));
$ok('7i words with both', SiteShare::words($s7b) === 'Site 3 of 6 moves (50%) · 3 by sessions · 8 build records', SiteShare::words($s7b));

// 6. afterMoves never throws into fromGit: with its table broken, the moves still apply
$pdo->exec('DROP TABLE site_share_flags'); $pdo->exec('CREATE TABLE site_share_flags (x INT)'); SiteShare::reset();
[$m6, $res6] = $move(['event' => 'record', 'ticket' => $t1, 'kind' => 'question', 'role' => 'Builder', 'note' => 'still applies', 'evidence' => 'x', 'session' => 'session_01AbCdEfGhIjKlMn']);
$ok('6a a broken table: the move is still applied', isset($res6[0]) && strpos($res6[0], 'applied') !== false, $res6);
$fault = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE 'system:site-share-fault-%' AND channel = 'System'")->fetchColumn();
$ok('6c the count\'s fault is one System ticket, never only a log line', $fault === 1, $fault);
$hook = (string) file_get_contents($app . '/lib/SupportRun.php') . (string) file_get_contents($app . '/lib/GaugeTasks.php');
$ok('6b both fromGit loops call afterMoves inside a try', substr_count($hook, "try { require_once __DIR__ . '/SiteShare.php'; SiteShare::afterMoves(\$pdo, ") === 2 && substr_count($hook, 'SiteShare::ticketEvent($pdo, ') === 2);

if ($kept !== null) file_put_contents($pf, $kept);
echo ($fails ? "FAIL $fails of $n\n" : "PASS all $n\n");
exit($fails ? 1 : 0);
