<?php
// Support queue step 5, r5d (#2263; the Senior CEO's Tier IV ruling): the proof ticket is closed once (SupportIntake::closeProofOnce, through SupportQueue::apply, safe twice) so the
// Founder's open list shows his 12; and the live proof ticket's code is gone once the Senior CEO saw it Resolved on live (TRV-20261218-00013, run 50363659877):
// SupportQueue::proof() and its constant, and its call in the clock's script. The ticket stays; the import and the clock still run. No database.
//   MYSQL_TEST_DSN=… php r5d.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php r5d.php <site root>/app\n"); exit(2); }
$fails = 0; $n = 0;
$ok = function (string $name, bool $c) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$c) $fails++; };
$q = (string) file_get_contents($app . '/lib/SupportQueue.php'); $sc = (string) file_get_contents($app . '/scripts/support_tick.php');
$ok('SupportQueue has no proof() and no PROOF_SUBJECT', strpos($q, 'function proof(') === false && strpos($q, 'PROOF_SUBJECT') === false);
$ok('the clock\'s script does not call it and prints no proof line', strpos($sc, '::proof(') === false && strpos($sc, 'Proof ticket') === false);
$ok('the clock still runs: the import, then SupportQueue::tick, each recorded on failure (r5t added the catch-up, the fourth)', strpos($sc, 'SupportIntake::runApproved') !== false && strpos($sc, 'SupportQueue::tick') !== false && substr_count($sc, 'SupportIntake::noGo(') === 4);
$ok('the rest of SupportQueue is intact (tick, open, apply, reply)', strpos($q, 'public static function tick(') !== false && strpos($q, 'public static function open(') !== false && strpos($q, 'public static function apply(') !== false && strpos($q, 'public static function reply(') !== false);
foreach (['lib/SupportQueue.php', 'lib/SupportIntake.php', 'scripts/support_tick.php'] as $f) $ok($f . ' is clean PHP', strpos((string) shell_exec('php -l ' . escapeshellarg($app . '/' . $f) . ' 2>&1'), 'No syntax errors') === 0);

$ok('the script closes the proof ticket once, in its own try, as a recorded No-go on failure', strpos($sc, 'SupportIntake::closeProofOnce') !== false && strpos($sc, 'SupportIntake::closeProofOnce') < strpos($sc, '$r = SupportQueue::tick'));
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$mk = fn (string $subj, string $status) => (function () use ($pdo, $subj, $status) { $id = SupportQueue::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => $subj, 'request' => 'x', 'priority' => 4, 'tier' => 1], 't'); $pdo->exec("UPDATE support_tickets SET status = '$status' WHERE id = $id"); return $id; })();
$other = $mk('Some other Resolved ticket', 'Resolved'); $proof = $mk('Test ticket: new support queue', 'Resolved'); $count = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();
$no = SupportIntake::closeProofOnce($pdo);
$st = fn (int $i) => (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $i")->fetchColumn();
$ok('the Resolved proof ticket is Closed through apply, and its number is returned', $st($proof) === 'Closed' && $no !== '', [$st($proof), $no]);
$l = $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $proof ORDER BY id DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
$ok('... a thread line carries the reason "test ticket, proof done"', count(array_filter($l, fn ($b) => strpos((string) $b, 'test ticket, proof done') !== false)) > 0, $l);
$ok('... another Resolved ticket is untouched, and nothing is deleted', $st($other) === 'Resolved' && $count() === 2);
$lines = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $proof")->fetchColumn();
$ok('safe twice: a second run closes nothing and adds no line', SupportIntake::closeProofOnce($pdo) === '' && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $proof")->fetchColumn() === $lines);
$pdo->exec("UPDATE support_tickets SET status = 'Escalated' WHERE id = $proof");
$ok('a proof ticket that is not Resolved is left alone', SupportIntake::closeProofOnce($pdo) === '' && $st($proof) === 'Escalated');
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
