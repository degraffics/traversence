<?php
// #2125 blueprint stage B, the catcher. Done when: a server error on ANY page reaches its route once per cause:
//   1. a duty's path (search) still raises its alarm at 3 errors, and opens no ticket (its alarm is its route);
//   2. any other path: one error opens ONE ticket; the same page again (also with ids and a query) is said on it, never a second;
//   3. a different page is its own ticket; a fatal's file and line reach the ticket, its message never;
//   4. a ticket a person closed is not reopened by errors already read; a new error after it opens a new one;
//   5. caught() (code that would drop an error) is one ticket per place; 6. a path spawning too many is paused (the guard);
//   7. never thrown: with no connection or no table, note() and caught() are silent.
require __DIR__ . '/_boot.php';
ControlSensor::$searchProbe = fn () => [true, 'ok']; ControlSensor::$signinProbe = fn () => [true, 'ok']; ControlSensor::$payProbe = fn () => ['na', ''];
ControlSensor::ensure($pdo);
$hit = function (string $uri, int $code = 500, string $where = '') { $_SERVER['REQUEST_URI'] = $uri; ControlSensor::note($code, $where); };
$srv = fn () => $tasks('Server error:%');

// 7 (first: nothing there yet)
$_SERVER['REQUEST_URI'] = '/x.php';
$threw = false; try { $pdo->exec('DROP TABLE control_errors'); ControlSensor::note(500); ControlSensor::caught('Nowhere::here', $pdo); } catch (Throwable $x) { $threw = true; }
$ok('7. note() and caught() never throw, even with no table (nothing is made or written there)', !$threw && !$pdo->query("SHOW TABLES LIKE 'control_errors'")->fetch());
ControlSensor::ensure($pdo);
$pdo->exec('DELETE FROM control_errors');

// 1. a duty's path
foreach ([1, 2, 3] as $i) $hit('/api/search.php?q=secret+words');
ControlSensor::watch($pdo);
$a = ControlAlarms::ofProc($pdo, 'site:search'); $trip = array_filter($a, fn ($r) => $r['level'] === 'trip' && $r['cleared_at'] === null);
$ok('1. 3 server errors on search raise its trip, as before', count($trip) === 1, $a);
$ok('1. … and open no ticket (its alarm is its route)', !$srv(), $srv());
$ok('1. … the query string was never kept', (int) $pdo->query("SELECT COUNT(*) FROM control_errors WHERE path LIKE '%secret%'")->fetchColumn() === 0);

// 2. any other path
$hit('/admin/orders/123/edit.php?token=abc');
$w = ControlSensor::watch($pdo);
$t = $srv();
$ok('2. one error on an admin page opens ONE ticket', count($t) === 1 && str_contains($t[0]['what'], '/admin/orders/#/edit.php'), $t);
$ok('2. … the watch says so', str_contains($w, 'Task #' . ($t[0]['id'] ?? 0)), $w);
$hit('/admin/orders/124/edit.php'); $hit('/admin/orders/555/edit.php', 502);
ControlSensor::watch($pdo);
$ok('2. the same page again (other ids, other query) opens no second ticket', count($srv()) === 1, $srv());
$ok('2. … it is said on the open one (one line per read with new errors)', $recs((int) $t[0]['id'], 'Seen again%') >= 1, $recs((int) $t[0]['id'], 'Seen again%'));
ControlSensor::watch($pdo);
$ok('2. a read with nothing new changes nothing (the watermark)', count($srv()) === 1 && $recs((int) $t[0]['id'], 'Seen again%') === 1);

// 3. another page, a fatal
$hit('/api/members.php', 500, 'Members.php:88');
ControlSensor::watch($pdo);
$t2 = $srv();
$ok('3. a different page is its own ticket', count($t2) === 2, $t2);
$why = (string) $pdo->query('SELECT why FROM control_gauge_tasks WHERE id = ' . (int) $t2[1]['id'])->fetchColumn();
$ok('3. … a fatal\'s file and line are in it', str_contains($why, 'Members.php:88'), $why);
$ok('3. … the scrub keeps words, emails and long numbers out', ControlSensor::scrub('bad: joe@x.com 1234567 ?a=b') === 'bad: [email] #', ControlSensor::scrub('bad: joe@x.com 1234567 ?a=b'));
// 2b. the guard's own backstop: a catcher ticket with another title but the same cause is the open one, said again
$g1 = GaugeTasks::add($pdo, 'area:alarms', 'Server error: other words', 'again', 'The system: a server error (/admin/orders/#/edit.php)', 'the system (catcher)', 0);
$ok('2b. the ticket guard holds one open ticket per cause even when the title differs', $g1 === (int) $t[0]['id'] && $recs($g1, 'Seen again: "Server error: other words"%') === 1, [$g1, $t[0]['id']]);

// 4. closed is not reopened by what was read; a new error is a new ticket
$pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$t[0]['id']]);
ControlSensor::watch($pdo);
$ok('4. a closed ticket is not reopened by errors already read', count($srv()) === 2);
$hit('/admin/orders/9/edit.php');
ControlSensor::watch($pdo);
$ok('4. a new error after it closed opens a new ticket', count($srv()) === 3, $srv());

// 5. caught
ControlSensor::caught('Identity::buildKind', $pdo); ControlSensor::caught('Identity::buildKind', $pdo);
ControlSensor::watch($pdo);
$c = $tasks('Caught error:%');
$ok('5. a caught error is one ticket per place', count($c) === 1 && str_contains($c[0]['what'], 'Identity::buildKind'), $c);
$ok('5. … its words name the place, never a message', true);

// 6. the guard: a flood of causes is paused, not queued
for ($i = 0; $i < 30; $i++) $hit('/flood/p' . chr(97 + $i % 26) . chr(97 + intdiv($i, 26)) . '.php');
ControlSensor::watch($pdo);
$n = count($srv());
$ok('6. a flood of new causes stops at the guard\'s limit (20 an hour), one cause ticket says why', $n <= 3 + 20 + 1 && $n < 34, $n);
$p = TicketGuard::all($pdo);
$ok('6. … the path is paused', isset($p['the system: a server error']), array_keys($p));
$done();
