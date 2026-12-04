<?php
declare(strict_types=1);
// The fingerprinted stall rule (TeamRunner::STALL_HOURS) and PmCommand's mirror agree, and the charter says the new spending line.
require __DIR__ . '/../lib/TeamRunner.php';
require_once __DIR__ . '/../lib/PmCommand.php';
$f = 0;
foreach ([1, 2, 3, 0] as $p) if (TeamRunner::stallHours($p) * 60 !== PmCommand::stallMinutes($p ?: null)) { echo "FAIL priority $p\n"; $f++; }
$c = TeamRunner::CHARTERS['project-manager'];
if (!str_starts_with($c['spends'] ?? '', 'spends only inside the set limits, every call counted') || in_array('spends: every step is $0', $c['never'], true)) { echo "FAIL charter\n"; $f++; }
if (array_key_exists('stall_days', TeamRunner::ruleData())) { echo "FAIL ruleData\n"; $f++; }
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
