<?php
// sm-system-ticket-key (#516; the CTO's diagnosis, support move 2779 (3); section 6: sm-system-key-2, #524): System tickets are keyed by what they are about (the release job's
// ticket), never by the call, so repeats fold into one open ticket with a count and the latest call; today's per-call tickets fold once into the
// oldest of each family through SupportQueue::merge, with its Undo. Real classes on MariaDB.
//   MYSQL_TEST_DSN=… php system_ticket_key.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportIntake.php')) { fwrite(STDERR, "usage: php system_ticket_key.php <site root>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/ReleaseJob.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'control_log', 'control_gauge_tasks'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::ensure($pdo); require_once $app . '/lib/ControlLog.php'; ControlLog::ensure($pdo);
SupportRun::$sender = fn (string $ev, array $p): string => '';   // no real call leaves the test
ReleaseJob::$save = fn (string $p, string $b): array => ['ok' => true];
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$sys = fn () => $pdo->query("SELECT id, ticket_no, intake_key, merged_into FROM support_tickets WHERE channel = 'System' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$open = fn () => array_values(array_filter($sys(), fn ($r) => $r['merged_into'] === null && str_starts_with((string) $r['intake_key'], 'system:release-job') || $r['merged_into'] === null && str_starts_with((string) $r['intake_key'], 'system:build-job')));
$seen = function (int $id) use ($pdo): array { $q = $pdo->prepare("SELECT body, evidence FROM support_thread WHERE ticket_id = ? AND body LIKE 'Seen again: %' ORDER BY id"); $q->execute([$id]); return $q->fetchAll(PDO::FETCH_ASSOC); };

// ---- 1. ten failures of one release job make one ticket, with a count and the latest call ------------------------------------------------
for ($i = 1; $i <= 10; $i++) ReleaseJob::send($pdo, 5, 'rel-c' . $i, 'no blocks here');
$o = $open();
$ok('1: 10 failures of one job (ticket #5, ten calls) make 1 ticket', count($o) === 1, $o);
$ok('1: it is keyed by the ticket it is about, release-job-5, not by a call', ($o[0]['intake_key'] ?? '') === 'system:release-job-5', $o);
$s = $o ? $seen((int) $o[0]['id']) : [];
$ev = $s ? json_decode((string) $s[count($s) - 1]['evidence'], true) : [];
$ok('1: one count line, 9 repeats after it opened, naming the latest call rel-c10', count($s) === 1 && ($ev['repeat'] ?? 0) === 9 && ($ev['call'] ?? '') === 'rel-c10' && str_contains((string) $s[0]['body'], 'call rel-c10'), $s);
$ok('1: the count line says 9 times', $s && str_starts_with((string) $s[0]['body'], 'Seen again: 9 times'), $s);

// ---- 2. different releases get separate tickets; a CANNOT is its own finding ---------------------------------------------------------------
ReleaseJob::send($pdo, 6, 'rel-d1', 'no blocks here'); ReleaseJob::send($pdo, 6, 'rel-d2', 'no blocks here');
ReleaseJob::send($pdo, 5, 'rel-e1', "CANNOT: the task names no file"); ReleaseJob::send($pdo, 5, 'rel-e2', "CANNOT: the task names no file");
$keys = array_map(fn ($r) => $r['intake_key'], $open());
sort($keys);
$ok('2: ticket #6\'s job is its own ticket, and #5\'s CANNOT its own: three tickets in all', $keys === ['system:release-job-5', 'system:release-job-6', 'system:release-job-cannot-5'], $keys);

// ---- 3. the callers' keys, by their source (BatchRun's end needs the whole Batch service to run) -------------------------------------------
$bat = (string) file_get_contents($app . '/lib/BatchRun.php'); $rj = (string) file_get_contents($app . '/lib/ReleaseJob.php');
$ok('3: BatchRun keys a build job\'s end by its ticket, the call carried apart', str_contains($bat, "'id' => 'build-job-end-' . \$ticket, 'call' => \$call") && !str_contains($bat, "'build-job-end-' . \$call"));
$ok('3: ReleaseJob keys both its events by the ticket, the call carried apart', str_contains($rj, "'id' => 'release-job-' . \$ticket, 'call' => \$cid") && str_contains($rj, "'id' => 'release-job-cannot-' . \$ticket, 'call' => \$cid") && !str_contains($rj, "\$ticket . '-' . \$cid"));
if (!method_exists('SupportIntake', 'familyKey') || !method_exists('SupportIntake', 'foldSystemDuplicates')) { $ok('3-5: SupportIntake has familyKey and foldSystemDuplicates', false); echo "\n" . ($n - $fails) . ' of ' . $n . " pass\n"; exit(1); }
$fk = fn (string $k, string $s = '') => SupportIntake::familyKey($k, $s);
$ok('3: familyKey: per-call keys name their family, a new key is itself, anything else none',
    $fk('system:release-job-7-rel-st12-a') === 'system:release-job-7' && $fk('system:release-job-cannot-7-rel-x') === 'system:release-job-cannot-7'
    && $fk('system:build-job-end-rel-st3-b', 'A build job\'s end could not be told to its task (#44)') === 'system:build-job-end-44' && $fk('system:build-job-end-44') === 'system:build-job-end-44'
    && $fk('system:build-job-end-rel-st3-b', 'no number') === '' && $fk('system:support-batch') === '' && $fk('session:release-job-7') === '');

// ---- 4. today's per-call tickets fold once into the oldest, backed up, with Undo ---------------------------------------------------------
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::ensure($pdo); ControlLog::ensure($pdo);
$old = fn (string $id, string $what) => SupportIntake::receive('system', ['id' => $id, 'what' => $what, 'detail' => 'x', 'component' => 'releases'], $pdo)['id'];   // the old per-call keys, as live has them
$a = [];
foreach (['rel-a1', 'rel-a2', 'rel-a3', 'rel-a4'] as $c) $a[] = $old('release-job-9-' . $c, 'A Batch release job was not sent (ticket #9)');
$b = [$old('build-job-end-rel-st1-x', 'A build job\'s end could not be told to its task (#12)'), $old('build-job-end-rel-st2-y', 'A build job\'s end could not be told to its task (#12)')];
$c1 = $old('release-job-10-rel-b1', 'A Batch release job was not sent (ticket #10)');
$other = $old('support-batch', 'Another alarm'); $other2 = $old('support-batch-2', 'Another alarm');
$pdo->exec("UPDATE support_tasks SET call_id = '', next_step = 'in line for a free place' WHERE status = 'Queued'");   // as live holds them: in line, not sent (the test's sender would have sent each)
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, status) VALUES (?, ?, 'busy', 'Running')")->execute([$a[3], gmdate('Y-m-d H:i:s')]);   // a Running task: never folded
$sentNotStarted = $old('release-job-9-rel-a5', 'A Batch release job was not sent (ticket #9)');
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, status, call_id) VALUES (?, ?, 'sent', 'Queued', 'st-1-x')")->execute([$sentNotStarted, gmdate('Y-m-d H:i:s')]);   // sent, not yet started: busy too
$midway = $old('release-job-9-rel-a6', 'A Batch release job was not sent (ticket #9)');
$pdo->prepare("UPDATE support_tasks SET call_id = '', next_step = 'in line for a free place' WHERE ticket_id = ? AND status = 'Queued'")->execute([$midway]);   // free when read
SupportIntake::$foldHook = function (PDO $pdo, array $r) use ($midway) { if ((int) $r['id'] === $midway) $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = 'st-2-y' WHERE ticket_id = ?")->execute([$midway]); };   // it starts after the read, before the merge
$r = SupportIntake::foldSystemDuplicates($pdo);
$row = function (int $id) use ($pdo): array { $q = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ?'); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC); };
$ok('4: the fold merges 3 (two of #9\'s, one of #12\'s) into the oldest of each family', $r['merged'] === 3 && (int) $row($a[1])['merged_into'] === $a[0] && (int) $row($a[2])['merged_into'] === $a[0] && (int) $row($b[1])['merged_into'] === $b[0], $r);
$ok('4: the kept ones take the family key', $row($a[0])['intake_key'] === 'system:release-job-9' && $row($b[0])['intake_key'] === 'system:build-job-end-12' && $row($c1)['intake_key'] === 'system:release-job-10');
$ok('4: a sent-but-not-started task (Queued with its call) keeps its ticket out of the fold', $row($sentNotStarted)['merged_into'] === null && ($r['skipped'][$row($sentNotStarted)['ticket_no']] ?? '') === 'busy', $r);
$q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE ?"); $q->execute([$a[0], '%' . $row($midway)['ticket_no'] . '%']);
$ok('4: a task that starts between the read and the merge rolls the merge back: not merged, no backup or merge line on the kept ticket', $row($midway)['merged_into'] === null && (int) $q->fetchColumn() === 0 && ($r['skipped'][$row($midway)['ticket_no']] ?? '') === 'busy (a task started)', $r);
SupportIntake::$foldHook = null;
$ok('4: a ticket with a Running task is not folded; other alarms are untouched', $row($a[3])['merged_into'] === null && $row($other)['merged_into'] === null && $row($other2)['merged_into'] === null && $row($other)['intake_key'] === 'system:support-batch');
$q = $pdo->prepare("SELECT evidence FROM support_thread WHERE ticket_id = ? AND body LIKE 'One ticket per finding:%' ORDER BY id"); $q->execute([$a[0]]); $bks = array_map(fn ($e) => json_decode((string) $e, true), $q->fetchAll(PDO::FETCH_COLUMN));
$ok('4: backed up with each merge: one line per merged member, its id, key and status, and the kept ticket\'s key before', count($bks) === 2 && ($bks[0]['kept']['intake_key'] ?? '') === 'system:release-job-9-rel-a1' && ($bks[0]['member']['intake_key'] ?? '') === 'system:release-job-9-rel-a2' && ($bks[0]['member']['status'] ?? '') !== '' && ($bks[1]['kept']['intake_key'] ?? '') === 'system:release-job-9', $bks);
$s = $seen($a[0]); $ev = $s ? json_decode((string) $s[0]['evidence'], true) : [];
$ok('4: the kept ticket counts the folded ones, the latest call named', ($ev['repeat'] ?? 0) === 2 && ($ev['call'] ?? '') === 'rel-a3', $s);
$q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND body LIKE 'Merged into %'"); $q->execute([$a[1]]);
$ok('4: each merged one has its reason on its thread', str_contains((string) $q->fetchColumn(), 'one ticket per finding'));
$q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ?'); $q->execute([$a[0]]); $lines = (int) $q->fetchColumn();
$r2 = SupportIntake::foldSystemDuplicates($pdo); $q->execute([$a[0]]);
$ok('4: safe twice: another fold merges nothing and adds no line', $r2['merged'] === 0 && $r2['kept'] === [] && (int) $q->fetchColumn() === $lines, $r2);
$id = SupportIntake::receive('system', ['id' => 'release-job-9', 'call' => 'rel-a9', 'what' => 'A Batch release job was not sent (ticket #9)', 'detail' => 'y', 'component' => 'releases'], $pdo)['id'];
$ok('4: after the fold, the next failure of #9\'s job finds the kept ticket and counts 3', $id === $a[0] && (json_decode((string) ($seen($a[0])[0]['evidence'] ?? ''), true)['repeat'] ?? 0) === 3);
// Undo
$w = SupportQueue::unmerge($pdo, $a[1], 'Release & QA', '', 'not the same finding after all');
$ok('4: Undo (unmerge) restores a folded ticket to the queue', $w === 'Restored.' && $row($a[1])['merged_into'] === null);
$r3 = SupportIntake::foldSystemDuplicates($pdo);
$ok('4: an Undo is final for it: the next fold leaves it restored', $row($a[1])['merged_into'] === null && $r3['merged'] === 0, $r3);
foreach ([$a[3], $sentNotStarted, $midway] as $x) $pdo->prepare("UPDATE support_tasks SET status = 'Done' WHERE ticket_id = ?")->execute([$x]);
$r4 = SupportIntake::foldSystemDuplicates($pdo);
$ok('4: once their tasks are done, the busy ones fold on the next clock', (int) $row($a[3])['merged_into'] === $a[0] && (int) $row($sentNotStarted)['merged_into'] === $a[0] && (int) $row($midway)['merged_into'] === $a[0] && $r4['merged'] === 3, $r4);

// ---- 5. the count line is one per window, then a new one ----------------------------------------------------------------------------------
$was = (int) (json_decode((string) ($seen($a[0])[0]['evidence'] ?? ''), true)['repeat'] ?? 0);
$pdo->prepare("UPDATE support_thread SET at = ? WHERE ticket_id = ? AND body LIKE 'Seen again: %'")->execute([gmdate('Y-m-d H:i:s', time() - 2 * 3600), $a[0]]);
SupportIntake::repeat($pdo, $a[0], ['call' => 'rel-late'], '');
$s = $seen($a[0]);
$ok('5: past the window a new count line carries the running count', count($s) === 2 && (json_decode((string) $s[1]['evidence'], true)['repeat'] ?? 0) === $was + 1 && $was > 0, $s);
$tick = (string) file_get_contents($app . '/scripts/support_tick.php');
$ok('5: the support clock runs the fold', str_contains($tick, 'SupportIntake::foldSystemDuplicates($pdo)'));

// ---- 6. sm-system-key-2 (the CTO's 2888, R&Q's 2893): BUSY_SQL inside the lock, the fold's name, an always-refused merge backs off -------------
$src = (string) file_get_contents($app . '/lib/SupportIntake.php');
$fold = (string) substr($src, (int) strpos($src, 'function foldSystemDuplicates'), 6000);
$ok('6 (1): the re-check inside the merge locks the member\'s tasks and reads each by SupportSettle::BUSY_SQL itself, not a copy of its test',
    (bool) preg_match('/\'SELECT \' \. \$busySql \. \' AS busy FROM support_tasks t WHERE t\.ticket_id = \? FOR UPDATE\'/', $fold) && !str_contains($fold, "=== 'Running'") && !preg_match("/status\s*=\s*'Running'/", $fold));
$ok('6 (2): the fold is named for what it does (a sweep, safe twice): no foldSystemOnce, and the clock calls foldSystemDuplicates',
    !method_exists('SupportIntake', 'foldSystemOnce') && !str_contains($src, 'foldSystemOnce') && !str_contains($tick, 'foldSystemOnce') && str_contains($tick, 'foldSystemDuplicates'));
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::ensure($pdo); ControlLog::ensure($pdo); $pdo->exec("DELETE FROM control_log WHERE proc = 'support intake'");
$k1 = $old('release-job-21-rel-k1', 'A Batch release job was not sent (ticket #21)');
$m1 = $old('release-job-21-rel-k2', 'A Batch release job was not sent (ticket #21)');
$child = $old('support-batch-21', 'Another alarm');
$pdo->exec("UPDATE support_tasks SET status = 'Done'");   // nothing busy: only the merge's own rule refuses
SupportQueue::merge($pdo, $child, $m1, 'Release & QA', '', 'a person merged it here');   // the member now has a ticket merged into it: merge refuses it, every time
$tries = 0; SupportIntake::$foldHook = function () use (&$tries) { $tries++; };
$lines = fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM support_thread')->fetchColumn();
$logs = fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE proc = 'support intake'")->fetchColumn();
$said = function (int $id) use ($pdo): array { $q = $pdo->prepare("SELECT body, evidence FROM support_thread WHERE ticket_id = ? AND body LIKE 'Not folded into %' ORDER BY id"); $q->execute([$id]); return $q->fetchAll(PDO::FETCH_ASSOC); };
$r6 = SupportIntake::foldSystemDuplicates($pdo);
$s6 = $said($m1);
$ok('6 (3): a refused merge is said once on the refused ticket, in plain words: the reason, the kept ticket, and that the clock waits for a change',
    $row($m1)['merged_into'] === null && count($s6) === 1 && str_contains((string) $s6[0]['body'], $row($k1)['ticket_no']) && str_contains((string) $s6[0]['body'], 'has tickets merged into it')
    && str_contains((string) $s6[0]['body'], 'won\'t try again until') && (json_decode((string) $s6[0]['evidence'], true)['state'] ?? '') !== '' && isset($r6['failed'][$row($m1)['ticket_no']]), [$r6, $s6]);
$ok('6 (3): and one No-go for it', $logs() === 1, $logs());
$l0 = $lines(); $g0 = $logs(); $t0 = $tries; $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ?'); $q->execute([$k1]); $kl0 = (int) $q->fetchColumn();
for ($i = 0; $i < 3; $i++) $r7 = SupportIntake::foldSystemDuplicates($pdo);
$q->execute([$k1]);
$ok('6 (3): three more clock runs with nothing changed: no merge tried, no line on either ticket, no No-go; reported as backed off',
    $tries === $t0 && $lines() === $l0 && $logs() === $g0 && (int) $q->fetchColumn() === $kl0 && ($r7['skipped'][$row($m1)['ticket_no']] ?? '') === 'refused before, nothing changed since' && $r7['failed'] === [], [$tries - $t0, $lines() - $l0, $logs() - $g0, $r7]);
SupportQueue::unmerge($pdo, $child, 'Release & QA', '', 'it belongs on its own');   // something changes: the ticket merged into the member is restored
$r8 = SupportIntake::foldSystemDuplicates($pdo);
$ok('6 (3): once something changes, the next run tries again and the merge goes through', (int) $row($m1)['merged_into'] === $k1 && $r8['merged'] === 1 && $tries === $t0 + 1 && count($said($m1)) === 1, $r8);
// a one-off database fault (R&Q's 3346): a deadlock inside the merge is not merge's refusal: no back-off line, and the next run merges it
$k2 = $old('release-job-22-rel-f1', 'A Batch release job was not sent (ticket #22)');
$m2 = $old('release-job-22-rel-f2', 'A Batch release job was not sent (ticket #22)');
$pdo->exec("UPDATE support_tasks SET status = 'Done'");
$pdo->exec('DROP TABLE IF EXISTS fold_fault'); $pdo->exec('CREATE TABLE fold_fault (id INT)'); $pdo->exec('INSERT INTO fold_fault VALUES (1)');
$pdo->exec('DROP TRIGGER IF EXISTS fold_fault_t');
$pdo->exec("CREATE TRIGGER fold_fault_t BEFORE UPDATE ON support_tickets FOR EACH ROW BEGIN IF NEW.merged_into IS NOT NULL AND OLD.merged_into IS NULL AND (SELECT COUNT(*) FROM fold_fault) > 0 THEN SIGNAL SQLSTATE '40001' SET MESSAGE_TEXT = 'Deadlock found when trying to get lock'; END IF; END");
$tries = 0; $g9 = $logs();
$r9 = SupportIntake::foldSystemDuplicates($pdo);
$pdo->exec('DELETE FROM fold_fault');   // the fault was once
$ok('6 (3): a one-off database fault in the merge is reported failed with its No-go, but with no back-off line', $row($m2)['merged_into'] === null && isset($r9['failed'][$row($m2)['ticket_no']]) && count($said($m2)) === 0 && $logs() === $g9 + 1, [$r9, $said($m2)]);
$r10 = SupportIntake::foldSystemDuplicates($pdo);
$ok('6 (3): the next run tries it again and merges it', (int) $row($m2)['merged_into'] === $k2 && $r10['merged'] === 1 && $tries === 2, [$r10, $tries]);
$pdo->exec('DROP TRIGGER IF EXISTS fold_fault_t'); $pdo->exec('DROP TABLE IF EXISTS fold_fault');
SupportIntake::$foldHook = null;

echo "\n" . ($n - $fails) . ' of ' . $n . " pass\n";
exit($fails ? 1 : 0);
