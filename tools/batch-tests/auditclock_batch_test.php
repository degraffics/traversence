<?php
declare(strict_types=1);
require_once $argv[1] ?? __DIR__ . '/../../sync-app/lib/AuditClock.php';
$fail = 0; $t = function (bool $ok, string $what) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };
[$p, $w] = AuditClock::batchPayload('research/batch/a.jsonl', 286, 10.0, 'system · Project Manager');
$t($w === '' && $p === ['jobs' => 'research/batch/a.jsonl', 'ticket' => '286', 'max_usd' => '10.00', 'by' => 'system · Project Manager'], 'payload');
$t(AuditClock::batchPayload('../a.jsonl', 286, 1.0)[1] !== '', 'no ..');
$t(AuditClock::batchPayload('a.json', 286, 1.0)[1] !== '', '.jsonl only');
$t(AuditClock::batchPayload('a.jsonl', 0, 1.0)[1] !== '', 'a ticket');
$t(AuditClock::batchPayload('a.jsonl', 286, 0.0)[1] !== '', 'above $0');
$t(AuditClock::batchPayload('a.jsonl', 286, 50.01)[1] !== '', 'at most $50');
exit($fail ? 1 : 0);
