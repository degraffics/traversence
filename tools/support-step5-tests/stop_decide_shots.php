<?php
// #566 sm-stopped-question-runner (move 3454; the CTO's No-go 3500 reworked): the pages the design gate reads, from the real code on MariaDB,
// on decide_shots.php's bench (#407 r4). Every staff line the release changes:
//   sd-event: a task stopped twice in Resolving: its question line names its runner, the Project Manager's decide task under Resolution tasks
//   sd-none: its decide task answered with no action: the stopped task runs once more (its line)
//   sd-escalate: its decide task answered Escalate: the ticket escalates and the stopped task is withdrawn by it (its line)
//   sd-refused: an answer that is none of its choices: refused, nothing changed (its line)
//   sd-sweep: a task stopped before this release, given its decide task by the catch-up for stopped tasks: its line with its Undo
//   sd-undone: that Undo applied: its line, pointing to Run or Escalate
//   sd-standdown: the stopped task answered another way before its decide task started: the stand-down line
//   faq-0181: the FAQ entry as faq.php draws an entry, opened (a staff entry: 180-work-queue has no topic.md, so it is off the public page)
// Writes <out dir>/<name>.html for stop_decide_shots.mjs.
//   php tools/support-step5-tests/stop_decide_shots.php <site root>/app <site root>/website <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/'); $out = rtrim($argv[3] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/faq.php') || $out === '') { fwrite(STDERR, "usage: php stop_decide_shots.php <site root>/app <site root>/website <out dir>\n"); exit(2); }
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
if (property_exists('SupportRun', 'capSeam')) $R::$capSeam = 1000;
$R::$sender = fn (string $ev, array $p): string => '';
$R::$runnerState = fn (string $file): ?string => 'active';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$mk = function (string $subj, string $st) use ($pdo, $S) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'The map on my trip page shows blank tiles since this morning.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); $pdo->prepare("UPDATE support_tickets SET visibility = 'staff', status = ?, capacity_wait = 0 WHERE id = ?")->execute([$st, $id]); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$stop = function (int $id) use ($pdo, $task, $S) { $t = $task($id); $r = new ReflectionMethod('SupportRun', 'block'); $r->setAccessible(true); return $r->invoke(null, $pdo, $t, $S::ticket($pdo, (int) $t['ticket_id']), 'the build check failed twice on the map tiles', 'its next owner rules on it', ''); };
$dec = function (int $tid) use ($pdo) { $q = $pdo->prepare("SELECT * FROM support_tasks WHERE action = 'decide' AND task LIKE ? ORDER BY id DESC LIMIT 1"); $q->execute([SupportRun::DECIDE_STOP_PREFIX . $tid . ':%']); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
$result = fn (int $tid, array $acts, string $ev) => SupportRun::applyResult($pdo, ['task' => $tid, 'outcome' => 'done', 'evidence' => $ev, 'actions' => $acts], 'Project Manager (st-pm)');
$page = fn (string $name, int $k) => file_put_contents("$out/$name.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $k))));
$stopped = function (string $subj, string $st, string $words) use ($mk, $S, $pdo, $stop) { $k = $mk($subj, $st); $t = $S::addTask($pdo, $k, $words, 'task', 'Build & QA Sessions', 'test'); $stop($t); $stop($t); return [$k, $t]; };
try {
    [$a, $ta] = $stopped('The trip map shows blank tiles', 'Resolving', 'Build the map tile fix');
    echo 'sd-event: decide ' . (($d = $dec($ta)) ? $d['status'] : 'none') . "\n"; $page('sd-event', $a);
    [$b, $tb] = $stopped('Photos upload twice on the guide page', 'Resolving', 'Build the upload fix');
    echo 'sd-none: ' . $result((int) $dec($tb)['id'], [], 'Read the thread: the second failure was the CDN, now back; nothing to change') . "\n"; $page('sd-none', $b);
    [$c, $tc] = $stopped('The events list skips Sundays', 'Verifying', 'Verify each Done-when item');
    echo 'sd-escalate: ' . $result((int) $dec($tc)['id'], [['type' => 'move', 'event' => 'escalate', 'reason' => 'the fix needs the CTO: it changes the calendar rules']], 'Read the thread and the two stops') . "\n"; $page('sd-escalate', $c);
    [$e, $te] = $stopped('A guide page loads slowly', 'Resolving', 'Build the image resize');
    echo 'sd-refused: ' . $result((int) $dec($te)['id'], [['type' => 'task_add', 'task' => 'Try a smaller image']], 'Read the thread') . "\n"; $page('sd-refused', $e);
    // a task stopped before this release: No-go, its question asked, no runner; the catch-up gives it one, with its Undo
    $f = $mk('Search misses towns with a hyphen', 'Evaluating');
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, tries) VALUES (?, UTC_TIMESTAMP() - INTERVAL 3 HOUR, 'Plan the search fix', 'plan', 'Build & QA Sessions', 'No-go', 1)")->execute([$f]); $tf = (int) $pdo->lastInsertId();
    $ns = 'No-go: the plan check failed twice · Question to Project Manager: task #' . $tf . ' (Plan the search fix, Build & QA Sessions) stopped: run it again with what it needs, change it, or withdraw it?';
    $pdo->prepare('UPDATE support_tasks SET next_step = ? WHERE id = ?')->execute([$ns, $tf]);
    $pdo->prepare("INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL 3 HOUR, 'UTC', 'action', 'the system', ?)")->execute([$f, 'Applied (code, the system): question: task #' . $tf . ' stops: ' . $ns]);
    echo 'sd-sweep: made ' . SupportRun::stopDecideBacklog($pdo) . "\n"; $page('sd-sweep', $f);
    $ul = $pdo->query("SELECT id FROM support_thread WHERE ticket_id = $f AND undo_data LIKE '%\"type\":\"" . SupportRun::STOP_DECIDE_UNDO . "\"%' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $pdo->exec("UPDATE support_tasks SET call_id = '' WHERE id = " . (int) $dec($tf)['id']);
    $ru = SupportRun::applyActions($pdo, $f, [['type' => 'undo', 'line_id' => (int) $ul, 'reason' => 'the plan is being rewritten by hand']], 'Project Manager', 'page');
    echo 'sd-undone: ' . (!empty($ru[0]['ok']) ? 'ok' : json_encode($ru)) . "\n"; $page('sd-undone', $f);
    // the stopped task answered another way (its owner withdrew it) before its decide task started: it stands down on derive
    [$g, $tg] = $stopped('The share link opens the wrong trip', 'Resolving', 'Build the share link fix');
    $pdo->exec("UPDATE support_tasks SET call_id = '' WHERE id = " . (int) $dec($tg)['id']);
    $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn', done_at = UTC_TIMESTAMP(), next_step = 'Withdrawn by its owner: the fix moved to another ticket' WHERE id = ?")->execute([$tg]);
    $S::derive($pdo, $g, 'test');
    echo 'sd-standdown: decide ' . (($d = $dec($tg)) ? $d['status'] : 'none') . "\n"; $page('sd-standdown', $g);
} finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
// the FAQ entry, through faq.php's own loader and styles (the page's functions and <style> block, read from the file, nothing else of it run)
$src = (string) file_get_contents($web . '/faq.php');
preg_match_all('/^function faq_(inline|slug|load)\(.*?^}\n/ms', $src, $fm); preg_match('/<style>.*?<\/style>/s', $src, $st);
if (!function_exists('tv_e')) { function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
if (!defined('TV_SEARCH_LOCK')) define('TV_SEARCH_LOCK', false);
eval(implode("\n", $fm[0]));
$entry = (string) file_get_contents($app . '/ui/faq/180-work-queue/0181-support-stopped-task-question-answered.md');
$tp = faq_load('', "## Staff entries (app/ui/faq/180-work-queue, not on the public FAQ)\n" . $entry)[0]; $it = $tp['items'][0];
$faq = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5}article{padding:16px 12px}</style>' . ($st[0] ?? '') . '</head><body><article class="faq"><section class="faq-sec" id="' . tv_e($tp['id']) . '"><h2>' . tv_e($tp['topic']) . '</h2><details open id="' . tv_e($it['id']) . '"><summary>' . faq_inline($it['q']) . '</summary><div class="faq-a"><a class="faq-link" href="#' . tv_e($it['id']) . '">#</a>' . $it['html'] . '</div></details></section></article></body></html>';
file_put_contents("$out/faq-0181.html", $faq);
echo "faq-0181: " . $it['id'] . "\n";
