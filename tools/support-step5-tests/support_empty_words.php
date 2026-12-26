<?php
// #2587: a ticket with no tasks reads "No tasks yet" in its one line (SupportQueue::standing(), #2527), never "No task is open: it has no tasks",
// and the ticket page's Tasks fold says "No tasks yet. The playbook adds them as the ticket moves on, or add one with ⋯". A ticket whose
// tasks are all done keeps its own words. Real classes on MariaDB; reads the words a person sees.
//   MYSQL_TEST_DSN=… php support_empty_words.php <site root>/app [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php')) { fwrite(STDERR, "usage: php support_empty_words.php <site root>/app [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); if ($out !== '' && !is_dir($out . '/api')) @mkdir($out, 0777, true); else $out = '';
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue'; $S::reset(); $S::$follow = false;
if (property_exists('SupportQueue', 'viewerTest')) SupportQueue::$viewerTest = ['pm' => true];
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$text = fn (string $h) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8')));

$id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'The export button fails', 'request' => 'It fails on Mondays', 'sent_by' => 'T', 'priority' => 3, 'tier' => 2], 'Tester');
$pdo->prepare("UPDATE support_tickets SET status = 'Diagnosing' WHERE id = ?")->execute([$id]);
$s = $S::standing($pdo, $S::ticket($pdo, $id));
$ok('standing(): no tasks reads "No tasks yet"', $s['line'] === 'No tasks yet', $s);
$h = tv_support_ticket_page($pdo, $S::ticket($pdo, $id)); $t = $text($h);
if ($out !== '') file_put_contents("$out/empty.html", $shell($h));
$ok('the ticket page never says "No task is open: it has no tasks"', strpos($t, 'No task is open') === false && strpos($t, 'it has no tasks') === false, $t);
$ok('the top line reads "No tasks yet", before the Tasks fold', ($a = strpos($t, 'No tasks yet')) !== false && strpos($h, 'id="st-tasks"') !== false && strpos($h, 'No tasks yet') < strpos($h, 'id="st-tasks"'), $t);
$ok('Tasks: "No tasks yet. The playbook adds them as the ticket moves on, or add one with ⋯"', strpos($t, 'No tasks yet. The playbook adds them as the ticket moves on, or add one with ⋯') !== false, $t);
$ok('the top card says "No tasks yet" once: no count repeating it (the PM\'s design condition 1)', preg_match('~<span data-sq-count="' . $id . '"~', $h) !== 1 && substr_count($t, 'No tasks yet') === 2, $t);
$ok('the Tasks heading has no "0 of 0 done" (the PM\'s design condition 2)', strpos($t, '0 of 0') === false && strpos($h, 'id="st-tcount"') === false, $t);
$ok('the old empty words are gone', strpos($t, 'Add a task adds one it does not') === false, $t);

$k = $S::addTask($pdo, $id, 'Find the cause', 'reply', 'Builder', 'Builder'); $S::taskDone($pdo, $k, 'seen', 'Builder');
$s = $S::standing($pdo, $S::ticket($pdo, $id));
$ok('a ticket whose tasks are done keeps its own line, not "No tasks yet"', $s['line'] !== 'No tasks yet' && strpos((string) $s['line'], 'it has no tasks') === false, $s['line']);
$h = tv_support_ticket_page($pdo, $S::ticket($pdo, $id));
$ok('and its Tasks fold has no empty words', strpos($h, 'The playbook adds them') === false);
$ok('with a task, the heading counts again ("1 of 1 done") and the top card shows its count', strpos($h, 'id="st-tcount">1 of 1 done') !== false && preg_match('~<span data-sq-count="' . $id . '"[^>]*>1 of 1 task done</span>~', $h) === 1, $text($h));

echo "\n" . ($n - $fails) . " of $n passed\n"; exit($fails ? 1 : 0);
