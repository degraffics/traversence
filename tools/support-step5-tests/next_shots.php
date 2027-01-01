<?php
// sm-start-closed-ticket (#418, move 1789) and the CTO's advisory on #407 (move 2170): the ticket page's new staff words, from the real code on MariaDB.
// (1) undo-decide: a person's Undo of the catch-up's decide task: its line says nothing runs the Diagnostic's question now, with Run and Escalate.
// (2) undo-escalate: the same Undo when no task of the ticket's own is stopped: Escalate only.
// (3) stood-down: a task whose ticket was closed just before its send: the thread's "Stood down" line.
// Writes <out dir>/undo-decide.html, undo-escalate.html, stood-down.html for next_shots.mjs.
//   php tools/support-step5-tests/next_shots.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '') { fwrite(STDERR, "usage: php next_shots.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/SupportSettle.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'support_settle_backup', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
SupportQueue::reset(); $S::ensure($pdo);
$R::$sender = fn (string $ev, array $p): string => '';
$R::$runnerState = fn (string $file): ?string => 'active';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => '', 'line' => ''];
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$mk = function (string $subj) use ($pdo, $S) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'The map on my trip page shows blank tiles since this morning.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff', status = 'Diagnosing' WHERE id = $id"); $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); return $id; };
$stopped = function (int $id) use ($pdo) { $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, tries, next_step) VALUES (?, UTC_TIMESTAMP(), 'ADR and duplicate check (Diagnose steps 1-2)', 'diagnose', 'Project Manager', 'No-go', 1, ?)")->execute([$id, 'No-go: the Diagnostic gave No-go: Diagnostic run 2: ADR check (couldn\'t check): the check gave no answer. Run it again. · Question to Project Manager: task stopped: run it again with what it needs, change it, or withdraw it?']); return (int) $pdo->lastInsertId(); };
$undoCatchUp = function (int $id) use ($pdo, $R) { $l = (int) $pdo->query("SELECT id FROM support_thread WHERE ticket_id = $id AND undo_data LIKE '%settle_decide%' ORDER BY id DESC LIMIT 1")->fetchColumn(); return $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $l, 'reason' => 'It was made for the wrong check']], 'Dana (Support)', 'page'); };
try {
    $a = $mk('Photos upload twice on the guide page'); $da = $stopped($a); SupportSettle::decideBacklog($pdo); $ua = $undoCatchUp($a);
    echo 'undo-decide: ' . ($ua[0]['ok'] ? 'undone' : 'refused') . ', next ' . json_encode($R::nextOf((array) $pdo->query('SELECT * FROM support_thread WHERE id = ' . (int) ($ua[0]['line_id'] ?? 0))->fetch(PDO::FETCH_ASSOC))) . "\n";
    file_put_contents("$out/undo-decide.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $a))));
    $b = $mk('The trip map shows blank tiles'); $db = $stopped($b); SupportSettle::decideBacklog($pdo);
    $pdo->exec("UPDATE support_tasks SET status = 'Done', next_step = '', evidence = 'Checked by code (the Diagnostic): run again by hand' WHERE id = $db"); $ub = $undoCatchUp($b);
    echo 'undo-escalate: ' . ($ub[0]['ok'] ? 'undone' : 'refused') . "\n";
    file_put_contents("$out/undo-escalate.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $b))));
    $c = $mk('The guide page loads slowly'); $tc = $S::addTask($pdo, $c, 'Read the guide page code', 'task', 'Project Manager', 'test');
    $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '' WHERE id = ?")->execute([$tc]);
    $R::$beforeClaim = function (PDO $p, int $tid) use ($tc, $c) { if ($tid === $tc) $p->prepare("UPDATE support_tickets SET status = 'Closed', closed_reason = 'closed by a person a moment before' WHERE id = ?")->execute([$c]); };
    echo 'stood-down: ' . $R::onTask($pdo, $tc) . "\n"; $R::$beforeClaim = null;
    file_put_contents("$out/stood-down.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $c))));
} finally { if ($kept !== null) file_put_contents($pf, $kept); }
