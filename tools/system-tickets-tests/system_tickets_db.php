<?php
// tools/system-tickets-tests/system_tickets_db.php — item 5 (ticket #743, replacing #607 and #653): a red pre-flight line and
// an alarm that stays down or keeps flapping each become one Work-queue ticket, closed by itself; one that recovers by itself
// is only counted in the daily report; no alarm emails the Founder; live harm that stays down makes its ticket Critical.
// On a real MariaDB:
//   php system_tickets_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// No email leaves: the bench has no Founder login, and alarms no longer call the dispatcher at all (checked below).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/SystemTickets.php")) { fwrite(STDERR, "usage: php system_tickets_db.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'SearchIndex', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'ControlAlarms', 'SystemTickets', 'Preflight', 'DailyReport'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS st_test'); $pdo->exec('CREATE DATABASE st_test CHARACTER SET utf8mb4'); $pdo->exec('USE st_test');
$pdo->exec("SET time_zone = '+00:00'");
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueTruth::ensure($pdo); ControlAlarms::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');

// the migration, twice (add-only)
$sql = (string) file_get_contents("$app/migrations/2026-12-10_system_tickets.sql");
$stmts = array_filter(array_map('trim', explode(';', preg_replace('/--[^\n]*/', '', $sql))));
foreach ([1, 2] as $_) foreach ($stmts as $s) $pdo->exec($s);
$ok((bool) $pdo->query("SHOW TABLES LIKE 'system_tickets'")->fetchColumn() && !preg_match('/\b(UPDATE|DELETE|DROP|ALTER)\b/i', $sql), 'the migration runs twice, add-only');

$tk = fn (string $k) => $pdo->query('SELECT * FROM system_tickets WHERE k = ' . $pdo->quote($k))->fetch(PDO::FETCH_ASSOC) ?: null;
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$back = function (string $k, int $mins) use ($pdo) { $pdo->prepare('UPDATE control_alarms SET first_at = first_at - INTERVAL ? MINUTE, last_at = last_at - INTERVAL ? MINUTE WHERE akey = ?')->execute([$mins, $mins, $k]); };
[$tries, $mins] = SystemTickets::limits($pdo);
$ok($tries === 3 && $mins === 60, 'the limits are what\'s set: control_fix_tries ' . $tries . ', control_fix_minutes ' . $mins . ' (no new bound)');

// 1. a red pre-flight line: one ticket at once, updated while red, closed by itself when it passes
$key = 'pf:site:php';
ControlAlarms::raise($pdo, $key, 'site:php', 'warning', 'check', 'The server\'s PHP: too old', 'means', 'todo', 'PHP 7.4');
$r = $tk($key); $id = (int) ($r['task_id'] ?? 0); $t = $id ? $task($id) : null;
$ok($t && $t['gauge'] === 'area:preflight' && str_starts_with((string) $t['what'], 'Pre-flight: ') && $t['cleared_at'] === null, 'a red pre-flight line opens one ticket at once (#' . $id . ': ' . ($t['what'] ?? '') . ')');
$ok($t && trim((string) $t['goal']) !== '' && trim((string) $t['done_when']) !== '' && (string) $t['level'] !== '', 'its goal, Done when and the PM\'s priority are set (' . ($t['level'] ?? '') . ')');
ControlAlarms::raise($pdo, $key, 'site:php', 'warning', 'check', 'The server\'s PHP: still too old', 'means', 'todo', 'PHP 7.4');
SystemTickets::sweep($pdo);
$n = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:preflight' AND cleared_at IS NULL")->fetchColumn();
$ok($n === 1 && (int) $tk($key)['task_id'] === $id, 'raised again and swept: still one ticket');
ControlAlarms::clear($pdo, $key, 'Its check passed.');
$t = $task($id);
$ok($t['cleared_at'] !== null && str_starts_with((string) $t['done_how'], 'Done by itself: its pre-flight line passes') && $tk($key)['closed_at'] !== null, 'the line passes: its ticket closes by itself (' . $t['done_how'] . ')');
ControlAlarms::raise($pdo, 'pf:svc:x', 'svc:x', 'notice', 'check', 'On a backup', 'm', 't', 'r');
$ok($tk('pf:svc:x') === null, 'an amber line (a notice, on a backup) opens no ticket');

// 2. an alarm that recovers by itself: no ticket, counted in the daily report
ControlAlarms::raise($pdo, 'job:x:late', 'job:x', 'warning', 'retry', 'Something (job) is late', 'm', 't', 'r');
$ok($tk('job:x:late') === null, 'a fresh alarm inside the system\'s own tries: no ticket');
ControlAlarms::clear($pdo, 'job:x:late', 'It ran.');
$d = SystemTickets::digest($pdo);
$ok($tk('job:x:late') === null && $d['recovered'] === 1 && !$d['open'], 'it recovered by itself: no ticket, counted once in the daily report (' . implode(', ', $d['parts']) . ')');

// 3. an alarm that keeps flapping: one ticket on its third time in a day, never a stream; closed once it stops for a day
foreach ([1, 2, 3, 4] as $i) { ControlAlarms::raise($pdo, 'job:releases_tick:late', 'job:flap', 'warning', 'retry', 'Releases (job) is late', 'm', 't', 'r' . $i); if ($i === 2) $ok($tk('job:releases_tick:late') === null, 'raised twice in a day: not flapping yet'); ControlAlarms::clear($pdo, 'job:releases_tick:late', 'It ran.'); }
$r = $tk('job:releases_tick:late'); $fid = (int) ($r['task_id'] ?? 0); $ft = $fid ? $task($fid) : null;
$ok($ft && $r['why'] === 'flap' && $ft['gauge'] === 'area:alarms' && str_contains((string) $ft['what'], 'keeps flapping') && $ft['cleared_at'] === null, 'raised 3 times in a day: one ticket, "keeps flapping" (#' . $fid . ')');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:alarms'")->fetchColumn() === 1, 'four times: still one ticket (a count, never a stream)');
$ok(str_contains((string) $ft['why'], 'raised 4 times'), 'its words carry the count (' . mb_substr((string) $ft['why'], 0, 80) . '…)');
$back('job:releases_tick:late', 25 * 60);
SystemTickets::sweep($pdo);
$ok($task($fid)['cleared_at'] !== null && $tk('job:releases_tick:late')['closed_at'] !== null, 'a day without it: the watch closes its ticket by itself');

// 4. an alarm that stays down: a ticket past control_fix_minutes; its tries running out does it at once
ControlAlarms::raise($pdo, 'job:y:late', 'job:y', 'warning', 'retry', 'Another (job) is late', 'm', 't', 'r');
$back('job:y:late', $mins + 1);
SystemTickets::sweep($pdo);
$r = $tk('job:y:late'); $did = (int) ($r['task_id'] ?? 0);
$ok($did > 0 && $r['why'] === 'down' && str_contains((string) $task($did)['what'], 'stays down') && (string) $task($did)['level'] !== 'critical', 'open past ' . $mins . ' minutes: one ticket, "stays down", not Critical (no live harm)');
ControlAlarms::raise($pdo, 'job:z:crash', 'job:z', 'warning', 'crash', 'Z crashed', 'm', 't', 'r');
SystemTickets::onAlarm($pdo, 'job:z:crash', true);
$ok(($tk('job:z:crash')['why'] ?? '') === 'down', 'its tries ran out (the escalation event): a ticket at once');
ControlAlarms::clear($pdo, 'job:y:late', 'It ran.');
$ok($task($did)['cleared_at'] !== null, 'the alarm clears (not flapping): its ticket closes by itself');

// 5. live harm that stays down: the ticket is Critical (Critical tells the Founder once; no Founder here, so nothing is sent)
ControlAlarms::raise($pdo, 'svc:bluehost:down', 'svc:bluehost', 'warning', 'retry', 'Bluehost is down', 'm', 't', 'r');
$back('svc:bluehost:down', $mins + 1);
SystemTickets::sweep($pdo); SystemTickets::sweep($pdo);
$hid = (int) ($tk('svc:bluehost:down')['task_id'] ?? 0);
$ok($hid > 0 && (string) $task($hid)['level'] === 'critical' && str_contains((string) $task($hid)['why'], 'Live harm'), 'a page-load part stays down: its ticket is Critical (live harm)');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #$hid priority % → Critical%'")->fetchColumn() === 1, 'made Critical once, never again on the next sweep');
$ok(SystemTickets::liveHarm($pdo, 'svc:quickbooks') && !SystemTickets::liveHarm($pdo, 'job:releases_tick') && !SystemTickets::liveHarm($pdo, 'svc:github'), 'live harm: pages, search, payments, the database; never releases or GitHub');

// 6. a ticket a person withdrew stays withdrawn while its alarm stands
GaugeTasks::withdraw($pdo, $did2 = (int) $tk('job:z:crash')['task_id'], 'known, waiting on the host', 'tester');
SystemTickets::sweep($pdo);
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE what LIKE 'Alarm: %z%' OR (gauge = 'area:alarms' AND id > $did2 AND what LIKE '%Z%')")->fetchColumn() <= 1 && (int) $tk('job:z:crash')['task_id'] === $did2, 'withdrawn by a person: not opened again while the alarm stands');

// 7. no alarm emails or pushes the Founder; the digest shows the open alarm tickets
$src = (string) file_get_contents("$app/lib/ControlAlarms.php");
$ok(!str_contains($src, 'Notify::send') && !str_contains($src, "'alarm.trip', ['staff'"), 'ControlAlarms calls the dispatcher nowhere: no alarm email or push');
$hasComms = (bool) $pdo->query("SHOW TABLES LIKE 'comms_messages'")->fetchColumn();
$ok(!$hasComms || (int) $pdo->query("SELECT COUNT(*) FROM comms_messages WHERE kind LIKE 'alarm.%'")->fetchColumn() === 0, 'no alarm message was written for anyone');
$d = SystemTickets::digest($pdo);
$ok(count($d['open']) === 1 && $d['open'][0]['id'] === $hid && $d['open'][0]['level'] === 'critical' && $d['unhandled'] === 1, 'the digest: the open alarm tickets (Critical first), the unhandled counted');
$rep = ['subject' => 's', 'date' => 'd', 'sections' => ['now' => ['Needs you now', []]], 'status' => [], 'bad' => [], 'control' => [], 'alarms' => $d, 'yesterday' => [], 'clear' => false, 'hour' => 5, 'base' => 'https://traversence.com'];
$txt = DailyReport::text($rep); $html = DailyReport::html($rep);
$ok(str_contains($txt, 'ALARMS (1 ticket open, 1 not picked up · ') && str_contains($txt, '#' . $hid . ' ') && str_contains($txt, 'recovered by themselves') && str_contains($html, '#wq-' . $hid), 'the daily report shows them, with each ticket\'s link');

// 8. Pulse keeps only a person's step, linked from its ticket
$ok(SystemTickets::personStep(['fix' => [['do', 'x', 'Do it']]]) === '' && str_starts_with(SystemTickets::personStep(['fix' => [['url', 'Add KEY in .env (cPanel → File Manager)', 'https://my.bluehost.com/']]]), 'Add KEY in .env'), 'a person\'s step: a key in .env or an outside page; a button the system presses isn\'t one');

// 9. a trip the system can't try (a refusal: held) stays down at once: its ticket through the trip's own notice
ControlAlarms::raise($pdo, 'job:w:held', 'job:w', 'trip', 'held', 'W was refused', 'm', 't', 'r');
$ok((($tk('job:w:held')['why'] ?? '') === 'down'), 'a trip with nothing to try (a refusal) is a ticket at once, not an email');

// 10. Pulse's Pre-flight case: only the red lines a person must act on, each with its ticket's link
$store = new ReflectionMethod('Preflight', 'store'); $store->setAccessible(true);
$store->invoke(null, $pdo, 'site:php', ['s' => 'bad', 'said' => 'PHP is too old.', 'tested' => 't', 'fix' => [['url', 'Add PHP_X in .env (cPanel → File Manager)', 'https://my.bluehost.com/hosting/app#/cpanel']], 'at' => time(), 'ms' => 1, 'by' => 't', 'hist' => []]);
$store->invoke(null, $pdo, 'site:jobs', ['s' => 'bad', 'said' => 'A job stopped.', 'tested' => 't', 'fix' => [['do', 'jobs', 'Start it']], 'at' => time(), 'ms' => 1, 'by' => 't', 'hist' => []]);
ControlAlarms::raise($pdo, 'pf:site:php', 'site:php', 'warning', 'check', 'PHP too old', 'm', 't', 'r');
$pid = SystemTickets::ticketOf($pdo, 'pf:site:php');
$items = Preflight::pulseItems($pdo);
$steps = Preflight::pulseSteps($pdo, fn ($t, $h, $a, $x = false, $e = '') => ['t' => $t, 'h' => $h]);
$ok(count($items) === 1 && str_contains((string) $items[0][2], '1 step for a person'), 'Pulse\'s case counts only the person\'s step (' . ($items[0][2] ?? '') . ')');
$ok(count(array_filter($steps, fn ($x) => str_contains($x['t'], 'PHP'))) === 1 && !array_filter($steps, fn ($x) => str_contains($x['t'], 'Scheduled jobs')) && (bool) array_filter($steps, fn ($x) => str_contains($x['h'], '#wq-' . $pid)), 'its steps: the .env line with its ticket (#' . $pid . '), not the line a button fixes');

// 11. two alarms on one part share its ticket: it closes only when the last of them clears
foreach (['job:v:a', 'job:v:b'] as $k) { ControlAlarms::raise($pdo, $k, 'job:v', 'warning', 'retry', 'V is late', 'm', 't', 'r'); $back($k, $mins + 1); }
SystemTickets::sweep($pdo);
$va = (int) ($tk('job:v:a')['task_id'] ?? 0);
$ok($va > 0 && $va === (int) ($tk('job:v:b')['task_id'] ?? -1), 'two alarms on one part: one ticket (#' . $va . ')');
ControlAlarms::clear($pdo, 'job:v:a', 'ok'); SystemTickets::sweep($pdo);
$ok($task($va)['cleared_at'] === null, '…the first clears: the ticket stays open for the other');
ControlAlarms::clear($pdo, 'job:v:b', 'ok');
$ok($task($va)['cleared_at'] !== null, '…the last clears: it closes by itself');

echo $f ? "\n$f failed\n" : "\nall passed\n";
$pdo->exec('DROP DATABASE IF EXISTS st_test');
exit($f ? 1 : 0);
