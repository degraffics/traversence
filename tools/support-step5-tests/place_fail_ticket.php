<?php
// sm-queue-six-tickets Release B (support #644; release-send's failure-no-ticket on head 5edb8ae694e5): the place step (SupportQueue::placeStep),
// a place's release and park (SupportRun::release, parkIfIdle) each open one system ticket when they fail, keyed per kind, so a repeat counts
// on the open ticket and never opens a second (Release A, #974: never a ticket per move). Usage: php place_fail_ticket.php <app folder>
$app = rtrim($argv[1] ?? '', '/');
if ($app === '' || !is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php place_fail_ticket.php <app folder>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fails = 0; $ok = function (string $what, bool $pass) use (&$fails) { echo ($pass ? 'PASS ' : 'FAIL ') . $what . "\n"; if (!$pass) $fails++; };
$fresh = function () use ($pdo) { foreach (['support_tickets', 'support_tasks', 'support_thread', 'site_release_settings'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t"); SupportQueue::reset(); };
$keys = function () use ($pdo) { return $pdo->query("SELECT intake_key FROM support_tickets WHERE intake_key LIKE 'system:support-run-place-%' ORDER BY intake_key")->fetchAll(PDO::FETCH_COLUMN); };

// (1) the place step fails three times (its seam throws inside the transaction): one ticket, no marker, the step never re-enters itself
$fresh(); SupportQueue::$placeSeam = function () { throw new RuntimeException('test: the place step fails'); };
for ($i = 0; $i < 3; $i++) { SupportQueue::reset(); SupportQueue::ensure($pdo); }
SupportQueue::$placeSeam = null;
$ok('(1) the place step failing three times opens one ticket, keyed support-run-place-s8', $keys() === ['system:support-run-place-s8']);
$ok('(1) ...and writes no marker, so the next request runs it', (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'support_run_place_s8'")->fetchColumn() === 0);
$n = (int) $pdo->query("SELECT COUNT(*) FROM support_thread h JOIN support_tickets k ON k.id = h.ticket_id WHERE k.intake_key = 'system:support-run-place-s8'")->fetchColumn();
$ok('(1) ...its repeats are lines on that one ticket', $n >= 2);
SupportQueue::reset(); SupportQueue::ensure($pdo);
$ok('(1) once the cause is gone the step runs and writes its marker', (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'support_run_place_s8'")->fetchColumn() === 1);

// (2) release and park fail (the column is unreadable) for three different tickets: one ticket per kind, not per ticket
$fresh(); SupportQueue::ensure($pdo); $pdo->exec('ALTER TABLE support_tickets DROP COLUMN run_place');
$r = []; for ($i = 0; $i < 3; $i++) { $r[] = SupportRun::release($pdo, 50 + $i, 'Resolved'); $r[] = SupportRun::parkIfIdle($pdo, 50 + $i, 'nothing to run'); }
$ok('(2) a failed release or park says false, never throws', $r === array_fill(0, 6, false));
$ok('(2) three failed releases and three failed parks open two tickets, one per kind', $keys() === ['system:support-run-place-park', 'system:support-run-place-release']);
$fresh();
echo $fails === 0 ? "all checks passed\n" : "$fails failed\n"; exit($fails === 0 ? 0 : 1);
