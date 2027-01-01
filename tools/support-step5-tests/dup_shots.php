<?php
// #407 r6 sq-dup-407f (the CTO's Tier IV Go, support move 2787): the staff words this release adds, from the real code on MariaDB.
// dup-kept: the kept ticket after code answered a pure duplicate's decision (its "Settled by code" line, with its Undo).
// dup-back: the ticket that came back after a person's Undo (its "Back on its own" line, and the Undo's words on the kept ticket).
// dup-related (sm-dup-cross-family, #571): a System ticket whose duplicate check named only another intake family's tickets (its Related line).
// Writes <out dir>/dup-kept.html, dup-back.html, dup-undone.html and dup-related.html for dup_shots.mjs.
//   php tools/support-step5-tests/dup_shots.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '') { fwrite(STDERR, "usage: php dup_shots.php <site root>/app <out dir>\n"); exit(2); }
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
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'code', 'src' => []];
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$sys = function (string $call) use ($S, $pdo) {
    $subj = 'A Batch release job was not sent (ticket #407)';
    $id = $S::open($pdo, ['channel' => 'System', 'category' => 'Alert', 'area' => 'config/releases', 'subject' => $subj, 'request' => $subj . ' Detail: ' . $call . ': the job was refused.', 'sent_by' => 'releases', 'priority' => 3, 'tier' => 1], 'Intake (system)');
    $pdo->prepare("UPDATE support_tickets SET intake_key = ?, visibility = 'staff', status = 'Diagnosing', capacity_wait = 0 WHERE id = ?")->execute(['system:release-job-407-' . $call, $id]);
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); return $id; };
try {
    $o = $sys('rel-st88-270101070000'); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating' WHERE id = $o");
    $d = $sys('rel-st91-270101071500'); $S::addTask($pdo, $d, 'ADR and duplicate check (the Diagnostic)', 'diagnose', 'Project Manager', 'the system');
    echo 'dup-kept: ' . ($S::ticket($pdo, $d)['merged_into'] !== null ? 'merged' : 'not merged') . "\n";
    file_put_contents("$out/dup-kept.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $o))));
    $l = (int) $pdo->query("SELECT id FROM support_thread WHERE ticket_id = $o AND undo_data LIKE '%\"rule\":\"family\"%' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $r = $R::applyActions($pdo, $o, [['type' => 'undo', 'line_id' => $l, 'reason' => 'not the same job: another call failed for another reason']], 'Project Manager', 'page');
    echo 'dup-back: ' . (!empty($r[0]['ok']) ? 'undone' : 'refused: ' . ($r[0]['line'] ?? '')) . "\n";
    file_put_contents("$out/dup-back.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $d))));
    file_put_contents("$out/dup-undone.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $o))));
    // sm-dup-cross-family (#571, the CTO's ruling, support move 3508): another release job's alert, the same words, another intake family: its Related line
    $x = $sys('rel-st95-270101073000'); $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute(['system:release-job-412-rel-st95-270101073000', $x]);
    $S::addTask($pdo, $x, 'ADR and duplicate check (the Diagnostic)', 'diagnose', 'Project Manager', 'the system');
    echo 'dup-related: ' . ((int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $x AND body LIKE 'Related (another finding): %'")->fetchColumn() > 0 ? 'related' : 'no related line') . "\n";
    file_put_contents("$out/dup-related.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $x))));
} finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
