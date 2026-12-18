<?php
// #2290: the Sent log lists push routes beside email routes (it showed email only). Run: php sent-push.php <root>/app (SQLite stand-in).
declare(strict_types=1);
$src = rtrim((string) realpath($argv[1] ?? ''), '/'); if (!is_file($src . '/lib/CommsSetup.php')) { fwrite(STDERR, "usage: php sent-push.php <root>/app\n"); exit(2); }
require_once $src . '/lib/CommsSetup.php';
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE comms_route (id INTEGER PRIMARY KEY, message_id INT, via TEXT, stage TEXT, detail TEXT, provider_id TEXT, happened_at TEXT, sender_key TEXT, subject TEXT, mail_kind TEXT)');
$pdo->exec('CREATE TABLE comms_messages (id INTEGER PRIMARY KEY, kind TEXT, title TEXT)');
$pdo->exec("INSERT INTO comms_messages VALUES (5, 'founder.message', 'Test')");
foreach ([['email', 'sent', 'System email'], ['push', 'skipped', 'No device'], ['pulse', 'delivered', 'In Pulse']] as [$v, $s, $d])
    $pdo->prepare('INSERT INTO comms_route (message_id, via, stage, detail, happened_at) VALUES (5, ?, ?, ?, ?)')->execute([$v, $s, $d, '2026-12-18 20:00:00']);
$rows = CommsSetup::sent($pdo, '', '', 100); $vias = array_column($rows, 'via'); sort($vias);
$ok = $vias === ['email', 'push']; echo ($ok ? '  ok  ' : 'FAIL  ') . 'email and push routes listed, pulse not: ' . json_encode($vias) . "\n"; exit($ok ? 0 : 1);
