<?php
// tools/corrections-tests/cause_proof.php — #1114 (Corrections review-unverified-cause): a cause named and fixed needs the record proving it.
//   php cause_proof.php <app folder>   (DB_HOST, DB_USERNAME, DB_PASSWORD for the record() cases)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $f = 0;
$ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'TeamRoster', 'Corrections'] as $c) require_once "$app/lib/$c.php";
$ok(Corrections::unverifiedCause('Root cause: the loop never ended. Fixed in the drain.') !== '', 'a cause named and fixed with no proof is refused');
$ok(Corrections::unverifiedCause('Root cause: the loop never ended (proved by record 4412). Fixed in the drain.') === '', 'a record id is proof');
$ok(Corrections::unverifiedCause('The cause was a stale lock; fixed. evidence: https://traversence.com/admin/x') === '', 'a link is proof');
$ok(Corrections::unverifiedCause('Caused by a typo, corrected in 3f9a1c2e.') === '', 'a commit is proof');
$ok(Corrections::unverifiedCause('Caused by a typo, corrected in defaced.') !== '', 'a plain word of hex letters is not a commit');
$ok(Corrections::unverifiedCause('Fixed the button label.') === '', 'a fix with no cause named is not this error');
$ok(Corrections::unverifiedCause('The root cause is unknown; asked the PM.') === '', 'a cause with no fix claimed is not this error');
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS cp_test'); $pdo->exec('CREATE DATABASE cp_test CHARACTER SET utf8mb4'); $pdo->exec('USE cp_test'); $pdo->exec("SET time_zone = '+00:00'");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueTruth::ensure($pdo);
QueueDispatch::ensureRecords($pdo);
$a = GaugeTasks::add($pdo, 'area:records', 'Ticket A', 'test', 'test', 'tester', 0);
$n0 = (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions')->fetchColumn(); $why = '';
try { QueueDispatch::record($pdo, $a, 'CEO (s1)', 'decision', 'Root cause: the queue stalled. Fixed it.', 'CEO'); } catch (RuntimeException $x) { $why = $x->getMessage(); }
$ok(str_contains($why, 'review-unverified-cause') && (int) $pdo->query('SELECT COUNT(*) FROM control_ticket_sessions')->fetchColumn() === $n0, 'record() refuses an unproved cause and records nothing');
$rid = QueueDispatch::record($pdo, $a, 'CEO (s1)', 'decision', 'Root cause: the queue stalled (record 12). Fixed it.', 'CEO');
$ok($rid > 0, 'the same words citing a record are recorded (recovery)');
$rid2 = QueueDispatch::record($pdo, $a, 'CEO (s1)', 'question', 'Root cause fixed?', 'CEO');
$ok($rid2 > 0, 'other kinds are not checked');
$pdo->exec('DROP DATABASE cp_test');
echo $f ? "$f FAILED\n" : "all passed\n"; exit($f ? 1 : 0);
