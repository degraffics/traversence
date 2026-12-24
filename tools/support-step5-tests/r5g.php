<?php
// #2263 r5g: a close made by a ruling says so ("Closed by ruling: <reason>"), never "The requester confirmed"; the proof ticket's old label gets one
// correcting line (the old one stays), once. MYSQL_TEST_DSN=… php r5g.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' ' . json_encode($i)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$mk = function (string $subj) use ($pdo) { $id = SupportQueue::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'x', 'priority' => 3, 'tier' => 1], 'test'); $pdo->exec("UPDATE support_tickets SET status = 'Resolved' WHERE id = $id"); return $id; };
$body = fn (int $i) => $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $i AND kind = 'status' ORDER BY id DESC LIMIT 1")->fetchColumn();
$p = $mk('Test ticket: new support queue'); $no = SupportIntake::closeProofOnce($pdo);
$ok('the proof ticket closes by ruling and its number is returned', $no !== '' && $pdo->query("SELECT status FROM support_tickets WHERE id = $p")->fetchColumn() === 'Closed', $no);
$ok('its status line reads "Closed by ruling: …", not "requester confirmed"', strpos((string) $body($p), 'Closed by ruling: test ticket, proof done') === 0 && stripos((string) $body($p), 'requester') === false, $body($p));
$ok('a ruling needs its reason', (function () use ($pdo, $mk) { $o = $mk('Other'); try { SupportQueue::apply($pdo, $o, 'closed_by_ruling', [], 'x'); return false; } catch (RuntimeException $x) { return true; } })());
$ok('the engine\'s "confirmed" is still the requester\'s words', SupportQueue::EVENT_WORDS['confirmed'] === 'The requester confirmed' && SupportQueue::EVENT_WORDS['closed_by_ruling'] === 'Closed by ruling');
// the 00013 case: closed earlier with the false label
$old = $mk('Test ticket: new support queue (earlier)'); $pdo->exec("UPDATE support_tickets SET subject = 'Test ticket: new support queue' WHERE id = $old"); $pdo->exec("UPDATE support_tickets SET subject = 'Closed earlier' WHERE id = $p");
SupportQueue::apply($pdo, $old, 'confirmed', ['reason' => 'test ticket, proof done'], 'the Senior CEO');
$before = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $old")->fetchColumn();
SupportIntake::closeProofOnce($pdo); SupportIntake::closeProofOnce($pdo);
$after = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $old")->fetchColumn();
$ok('one correcting line is added, twice-run adds no second', $after === $before + 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $old AND body LIKE 'Correction:%'")->fetchColumn() === 1);
$ok('the old line is untouched', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $old AND kind = 'status' AND body LIKE 'The requester confirmed%'")->fetchColumn() === 1);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
