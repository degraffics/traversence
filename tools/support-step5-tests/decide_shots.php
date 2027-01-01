<?php
// #407 r4 sq-decide-407d (0184 §5's note of 2027-01-01; Tier IV move 1961): the pages the design gate reads, from the real code on MariaDB.
// (1) decide-event: a ticket whose Diagnostic gave No-go: its question line names its runner, the Project Manager's decide task under Resolution tasks.
// (2) decide-sweep: a ticket stopped before this release, given its decide task by the catch-up for stopped checks: its line with its Undo.
// (3) faq-0180: the FAQ entry as faq.php draws an entry (its loader and styles read from the site's own faq.php), opened. Like its siblings in
//     app/ui/faq/180-work-queue/ (0170, 0175), it is a staff entry: that folder has no topic.md, so tv_faq_markdown() leaves it off the public page.
// Writes <out dir>/decide-event.html, decide-sweep.html, faq-0180.html for decide_shots.mjs.
//   php tools/support-step5-tests/decide_shots.php <site root>/app <site root>/website <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/'); $out = rtrim($argv[3] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/faq.php') || $out === '') { fwrite(STDERR, "usage: php decide_shots.php <site root>/app <site root>/website <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/SupportSettle.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'support_settle_backup', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf); register_shutdown_function(function () use ($pf, $kept) { if ($kept !== null && !is_file($pf)) file_put_contents($pf, $kept); });
SupportQueue::reset(); $S::ensure($pdo);
$R::$sender = fn (string $ev, array $p): string => '';
$R::$runnerState = fn (string $file): ?string => 'active';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => '', 'line' => ''];   // the ADR check gives no answer: "couldn't check", a No-go
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$mk = function (string $subj) use ($pdo, $S) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'The map on my trip page shows blank tiles since this morning.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = $id"); return $id; };
try {
    $a = $mk('The trip map shows blank tiles'); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = $a"); $S::derive($pdo, $a, 'test');
    echo 'decide-event: ' . $S::ticket($pdo, $a)['status'] . ', decide tasks ' . (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $a AND action = 'decide'")->fetchColumn() . "\n";
    file_put_contents("$out/decide-event.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $a))));
    $b = $mk('Photos upload twice on the guide page'); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = $b");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, tries, next_step) VALUES (?, UTC_TIMESTAMP(), 'ADR and duplicate check (Diagnose steps 1-2)', 'diagnose', 'Project Manager', 'No-go', 1, ?)")->execute([$b, 'No-go: the Diagnostic gave No-go: Diagnostic run 2: ADR check (couldn\'t check): the check gave no answer. Run it again. · Question to Project Manager: task stopped: run it again with what it needs, change it, or withdraw it?']);
    [$made] = SupportSettle::decideBacklog($pdo);
    echo 'decide-sweep: made ' . $made . "\n";
    file_put_contents("$out/decide-sweep.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $b))));
} finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
// (3) the FAQ entry, through faq.php's own loader and styles (the page's functions and <style> block, read from the file, nothing else of it run)
$src = (string) file_get_contents($web . '/faq.php');
preg_match_all('/^function faq_(inline|slug|load)\(.*?^}\n/ms', $src, $fm); preg_match('/<style>.*?<\/style>/s', $src, $st);
if (!function_exists('tv_e')) { function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
if (!defined('TV_SEARCH_LOCK')) define('TV_SEARCH_LOCK', false);
eval(implode("\n", $fm[0]));
$entry = (string) file_get_contents($app . '/ui/faq/180-work-queue/0180-support-diagnostic-no-go-answered.md');
$tp = faq_load('', "## Staff entries (app/ui/faq/180-work-queue, not on the public FAQ)\n" . $entry)[0]; $it = $tp['items'][0];
$faq = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5}article{padding:16px 12px}</style>' . ($st[0] ?? '') . '</head><body><article class="faq"><section class="faq-sec" id="' . tv_e($tp['id']) . '"><h2>' . tv_e($tp['topic']) . '</h2><details open id="' . tv_e($it['id']) . '"><summary>' . faq_inline($it['q']) . '</summary><div class="faq-a"><a class="faq-link" href="#' . tv_e($it['id']) . '">#</a>' . $it['html'] . '</div></details></section></article></body></html>';
file_put_contents("$out/faq-0180.html", $faq);
echo "faq-0180: " . $it['id'] . "\n";
