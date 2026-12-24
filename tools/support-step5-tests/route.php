<?php
// Support queue step 5 (the blank Support page, 2026-12-18): Back-Office → Support drawn through the admin's own section path (tv_w_section, as
// website/admin/router.php does), on a site root laid exactly like the live mirror: NO app/migrations folder. Real classes on MariaDB.
//   MYSQL_TEST_DSN=… php route.php <site root>/app     (the root must have no app/migrations; the test says so if it has)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $mig = $argv[2] ?? ''; $out = rtrim($argv[3] ?? '', '/');   // $out: where to write the section's HTML for route.mjs's screenshots
if (!is_file($app . '/admin/sections.php')) { fwrite(STDERR, "usage: php route.php <site root>/app [path of the migration file to compare]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/admin/sections.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$ok('the site root is laid like the live mirror: no app/migrations folder', !is_dir($app . '/migrations'));
$m = Modules::module('dashboard'); $ok('the Dashboard has the Support queue section drawn by an html widget', isset($m['sections']['support']) && ($m['sections']['support']['widgets'][0][0] ?? '') === 'html');
$_GET = [];
$h = ''; $err = '';
try { $h = tv_w_section($pdo, $m, 'support'); } catch (Throwable $x) { $err = $x->getMessage(); }
$ok('the section draws with no tables yet (the first visit makes them): no exception', $err === '', $err);
$shell = fn (string $b) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#F6F1E4;color:#2A1D14}</style></head><body>' . $b . '</body></html>';
if ($out !== '') { @mkdir($out, 0777, true); file_put_contents($out . '/route-empty.html', $shell($h)); }
$ok('an empty queue says "Nothing here yet" and how a ticket is made (never a blank body)', strpos($h, 'Nothing here yet') !== false && strlen(strip_tags($h)) > 200, substr(strip_tags($h), 0, 200));
$ok('the five tables exist after the first visit', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('support_tickets','support_ticket_seq','support_tasks','support_thread','support_ticket_links')")->fetchColumn() === 5);
$id = SupportQueue::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'A route check', 'request' => 'x', 'sent_by' => 'T', 'priority' => 1, 'tier' => 3], 'Test');
$h = tv_w_section($pdo, $m, 'support');
if ($out !== '') file_put_contents($out . '/route-ticket.html', $shell($h));
$ok('with a ticket, the section lists it (its number and subject, a count)', strpos($h, 'A route check') !== false && strpos($h, 'TRV-') !== false && preg_match('/1\s*(–|-|of)/u', strip_tags($h)) === 1, substr(strip_tags($h), 300, 300));
// the migration file and the code's statements are one text
if ($mig !== '' && is_file($mig)) {
    $norm = fn (string $x) => preg_replace('/\s+/', ' ', trim((string) preg_replace('/^\s*--.*$/m', '', $x)));
    $c = new ReflectionClassConstant('SupportQueue', 'DDL');
    $ok('SupportQueue::DDL is the migration file\'s text (comments aside)', $norm($c->getValue()) === $norm((string) file_get_contents($mig)));
} else $ok('(migration file not given: pass its path as the second argument)', false);
// the tables failing is told, not a blank
$pdo->exec('DROP TABLE support_thread'); $pdo->exec('RENAME TABLE support_tickets TO support_tickets_x'); SupportQueue::reset(); $pdo->exec('CREATE TABLE support_tickets (id INT)');
$h2 = tv_w_section($pdo, $m, 'support'); $pdo->exec('DROP TABLE support_tickets'); $pdo->exec('RENAME TABLE support_tickets_x TO support_tickets'); SupportQueue::reset();
$ok('a table that can\'t be read is told in words, never a blank section', strpos($h2, 'couldn\'t be read') !== false, substr(strip_tags($h2), 0, 200));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
