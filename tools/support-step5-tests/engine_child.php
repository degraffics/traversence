<?php
// engine.php's child: takes 8 ticket numbers at once with the other children (the number's lock).
declare(strict_types=1);
[$self, $app, $dsn, $user] = $argv; putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; SupportQueue::$follow = false;   // r5t: this test walks one engine move at a time; r5t.php tests the status following the work
$pdo = new PDO($dsn, $user, '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
for ($i = 0; $i < 8; $i++) { $id = SupportQueue::open($pdo, ['channel' => 'System', 'category' => 'Alert', 'area' => 'backoffice/orders', 'subject' => 's', 'request' => 'r'], 'child'); echo $pdo->query("SELECT ticket_no FROM support_tickets WHERE id = $id")->fetchColumn() . "\n"; }
