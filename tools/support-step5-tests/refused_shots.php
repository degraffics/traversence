<?php
// #407 r5 sq-refused-407e (the CTO's diagnosis, support move 2779 (1)): the staff words this release adds, from the real code on MariaDB.
// decide-refused: a ticket whose Project Manager's decision was refused twice (two answers, then a close with nothing named): its two
// "decision was refused" lines on the thread, and the ticket escalated with no further hand-off. Writes <out dir>/decide-refused.html for refused_shots.mjs.
//   php tools/support-step5-tests/refused_shots.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '') { fwrite(STDERR, "usage: php refused_shots.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/lib/SupportRun.php';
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
try {
    $a = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => 'The trip map shows blank tiles', 'request' => 'The map on my trip page shows blank tiles since this morning.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test');
    $pdo->exec("UPDATE support_tickets SET visibility = 'staff', status = 'Diagnosing' WHERE id = $a"); $S::derive($pdo, $a, 'test');
    $d = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $a AND action = 'decide' ORDER BY id LIMIT 1")->fetchColumn();
    $res = fn (array $acts) => $R::applyResult($pdo, ['task' => $d, 'outcome' => 'done', 'evidence' => 'Read the two lines on the thread', 'actions' => $acts], 'Project Manager (st-pm)');
    $pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE id = $d"); echo 'first: ' . $res([['type' => 'move', 'event' => 'cause_found', 'reason' => 'the cache'], ['type' => 'reply', 'text' => 'Found it.']]) . "\n";
    $pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE id = $d"); echo 'second: ' . $res([['type' => 'move', 'event' => 'closed_duplicate', 'reason' => 'the same as the other one']]) . "\n";
    echo 'decide-refused: ' . $S::ticket($pdo, $a)['status'] . "\n";
    file_put_contents("$out/decide-refused.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $a))));
} finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
