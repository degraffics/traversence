<?php
// sm-thread-words (#518, support move 2828): the design gate's renders. The real code on MariaDB writes the stop rule's No-go and Retry lines
// (2828's own example: a decision that sent two actions), then an Undo, a refused Undo and a line by an agent call ("Project Manager (st-pm)");
// the page shows each in plain words; a Queued line as run() stores it, and a person's reply, shown as written (move 4239). Writes <out dir>/thread-words.html for thread_words_shots.mjs.
//   php tools/support-words-tests/thread_words_shots.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '') { fwrite(STDERR, "usage: php thread_words_shots.php <site root>/app <out dir>\n"); exit(2); }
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
    $pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE id = $d");
    echo 'first: ' . $R::applyResult($pdo, ['task' => $d, 'outcome' => 'done', 'evidence' => 'Read the two lines on the thread', 'actions' => [['type' => 'move', 'event' => 'cause_found', 'reason' => 'the cache'], ['type' => 'reply', 'text' => 'Found it.']]], 'Project Manager (st-pm)') . "\n";
    $S::line($pdo, $a, 'action', 'Ann Lee (TRV-0012)', 'Applied (page, Ann Lee (TRV-0012)): undo: line #15: the Editor pick is undone (was: Ann Lee (TRV-0012)) (why: picked the wrong person)');
    $S::line($pdo, $a, 'action', 'Project Manager', 'Refused (page, Project Manager): undo: line #15 was already undone (line #22)');
    $S::line($pdo, $a, 'note', 'Project Manager (st-pm)', 'The cache was cleared on the map server; the tiles load again.');
    // move 4239 (3): a person's reply stays as written; (1): the Queued line in the shape run() stores; (2): a No-go whose reason leads with "<Role> could not do it"
    $S::line($pdo, $a, 'action', 'the system', 'No-go: Project Manager could not do it: HTTP 500 (task #' . $d . ': ' . (string) $pdo->query("SELECT task FROM support_tasks WHERE id = $d")->fetchColumn() . ')');
    $S::line($pdo, $a, 'action', 'the system', 'Queued: ' . (string) $pdo->query("SELECT task FROM support_tasks WHERE id = $d")->fetchColumn() . ' sent to Project Manager\'s session (call st-' . $d . '-270101181500); it shows Running once the run confirms its start.');
    $S::line($pdo, $a, 'reply', 'Ann Lee (TRV-0012)', "Thanks. See line #12 (TRV-0012) for what I tried first.\n", '', '', '', 1);
    file_put_contents("$out/thread-words.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $a))));
    echo "wrote $out/thread-words.html\n";
} finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
