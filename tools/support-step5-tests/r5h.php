<?php
// #2263 r5h: tickets leave Diagnosing by themselves (the ADR check, the imported ticket's confirm task, SupportRun::reclaim). Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php r5h.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'comms_messages', 'comms_route', 'comms_prefs', 'comms_quiet', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); $S = 'SupportQueue';
$area = SupportQueue::areas()[0];
$calls = []; SupportRun::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
// #2525: a Customer ticket is private, and a private ticket's task is held from the public job (22519); this test's tickets are staff ones
$mk = fn (string $subj, string $cat, array $o = []) => $S::open($pdo, $o + ['channel' => 'Staff', 'category' => $cat, 'area' => $area, 'subject' => $subj, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 1], 'test');
$row = fn (int $i) => $S::ticket($pdo, $i);
$st = fn (int $i) => (string) $row($i)['status'];
$tasks = fn (int $i) => $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $i ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$tk = fn (int $i, string $like) => (function () use ($pdo, $i, $like) { $q = $pdo->prepare('SELECT * FROM support_tasks WHERE ticket_id = ? AND task LIKE ? ORDER BY id LIMIT 1'); $q->execute([$i, $like]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; })();
$done = function (int $i, string $like, string $ev = 'checked: proof') use ($pdo, $S, $tk) { $t = $tk($i, $like); if (!$t) throw new RuntimeException('no task ' . $like); $S::taskDone($pdo, (int) $t['id'], $ev, 'a session'); };
$thread = fn (int $i) => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $i ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$hdr = "<?php\n"; 
$text = "// #2263 r5h: tickets leave Diagnosing by themselves. A decision the register says is replaced by itself stands (the ADR check no longer asks the ADR manager about it); an imported ticket's flagged 'Confirm category and area' is settled by code with the provisional values on its evidence; a stopped Diagnosing task is run again by code once (SupportRun::reclaim).\n";
$sub = '<?php class GaugeTasks { public static function decisions(): array { return ["0184" => ["title" => "The support queue", "file" => "decisions/0184-the-support-queue.md", "status" => "Accepted", "replaced_by" => "0184"]]; } } require ' . var_export($app . '/lib/AdrCheck.php', true) . '; $r = AdrCheck::run(new PDO("sqlite::memory:"), ["what" => "Support queue step 5", "why" => "decisions/0184 order of work", "id" => 0], "Support queue step 5 decisions/0184 order of work", [], 1, "", []); echo json_encode($r);';
$f = tempnam(sys_get_temp_dir(), 'adr') . '.php'; file_put_contents($f, $sub); $r = json_decode((string) shell_exec('php ' . escapeshellarg($f) . ' 2>&1'), true); unlink($f);
$ok('AdrCheck reads a decision the register says is replaced by itself as standing (answer set, no conflict)', is_array($r) && ($r['answer'] ?? '') === 'set' && strpos((string) $r['line'], 'replaced') === false, $r);

// an imported ticket (legacy_task_id) with flagged values, in the state the 12 live tickets are in: the Diagnostic gave No-go, the confirm task is Running on a call that never returned (#2263 A2: Working before)
$ask = fn (array $t) => ['answer' => 'ask', 'line' => 'for the ADR manager: 0184 is replaced by 0184.', 'by' => 'test', 'src' => []];
$S::$adrSeam = $ask;
$a = $mk('Imported build ticket', 'Request', ['legacy_task_id' => 4242]);
$ta = $S::addTask($pdo, $a, 'Confirm category and area (needs mapping: area, tier)', 'diagnose', 'Project Manager', 'test');
$tb = (int) ($tk($a, 'ADR%')['id'] ?? 0);   // the playbook's own first Diagnosing step, pulled when the ticket entered Diagnosing
$pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'st-old', done_at = NULL, evidence = NULL, next_step = '' WHERE id = $ta");
$ok('an "ask" no longer blocks: the ADR task is Done after its first Diagnostic, open for Planning (Jason, 2026-12-19)', (string) $pdo->query("SELECT status FROM support_tasks WHERE id = $tb")->fetchColumn() === 'Done');
$S::$adrSeam = fn (array $t) => ['answer' => 'set', 'line' => 'already set: 0184 (The support queue), decisions/0184-the-support-queue.md', 'by' => 'test', 'src' => []];
$calls = [];
$moved = SupportRun::reclaim($pdo);
$t1 = $pdo->query("SELECT * FROM support_tasks WHERE id = $ta")->fetch(PDO::FETCH_ASSOC);
$ok('the stuck confirm task is done by code, its evidence names the provisional values', $t1['status'] === 'Done' && strpos((string) $t1['evidence'], 'Provisional, kept as mapped by that rule: area, tier') !== false, $t1);
$t2 = $pdo->query("SELECT * FROM support_tasks WHERE id = $tb")->fetch(PDO::FETCH_ASSOC);
$ok('its Diagnostic ran once and said Go: open, for the ADR manager at Planning', $t2['status'] === 'Done' && count(array_filter($thread($a), fn ($l) => strpos((string) $l['body'], 'Diagnostic run 1: ADR check (Go: open, for the ADR manager at Planning)') === 0)) === 1, $t2);
$ok('no session was called for the two tasks', array_filter($calls, fn ($p) => in_array((int) $p['task'], [$ta, $tb], true)) === []);
$ok('a second reclaim finds nothing more for them', (function () use ($pdo, $ta, $tb) { SupportRun::reclaim($pdo); return (string) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE id IN ($ta, $tb) AND status <> 'Done'")->fetchColumn() === '0'; })());

// a genuine No-go is read twice at most, then it waits for the Project Manager (no loop)
$S::$adrSeam = $ask;
$b = $mk('Stays blocked', 'Request');
$S::addTask($pdo, $b, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');   // a task event picks the ticket up and pulls its playbook steps
$tbb = (int) ($tk($b, 'ADR%')['id'] ?? 0);
$cnt = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $b AND body LIKE 'Diagnostic run %: ADR check%'")->fetchColumn();
$r1 = $cnt(); SupportRun::reclaim($pdo); SupportRun::reclaim($pdo); SupportRun::reclaim($pdo); $r2 = $cnt();
$ok('read once at creation and done; reclaim reads it no more', $r1 === 1 && $r2 === 1 && (string) $pdo->query("SELECT status FROM support_tasks WHERE id = $tbb")->fetchColumn() === 'Done', [$r1, $r2]);

// a new (not imported) ticket with flags still goes to a session
$calls = [];
$c = $mk('New flagged', 'Request');
$tc = $S::addTask($pdo, $c, 'Confirm category and area (needs mapping: area)', 'diagnose', 'Project Manager', 'test');
$ok('a new ticket with flags is still a session call', count(array_filter($calls, fn ($p) => (int) $p['task'] === $tc)) === 1 && (string) $pdo->query("SELECT status FROM support_tasks WHERE id = $tc")->fetchColumn() === 'Queued', $calls);
$ok('SupportRun.php and AdrCheck.php are clean PHP 8.0', (function () use ($app) { foreach (['SupportRun', 'AdrCheck'] as $f) if (strpos((string) shell_exec('php -l ' . escapeshellarg($app . '/lib/' . $f . '.php') . ' 2>&1'), 'No syntax errors') === false) return false; return true; })());
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
