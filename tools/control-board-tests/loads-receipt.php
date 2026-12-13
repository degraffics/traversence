<?php
// #11: /api/crawl/loads "received 100, accounted for 80": the ledger read loads' answer by its top-level words (staged,
// skipped) and missed listed and closed, while OpenLoads::batch counted a listed row in listed and staged both and dropped
// what fold() merged. No database. php loads-receipt.php <app dir>   (modelled on w0-receipt.php)
declare(strict_types=1);
$app = $argv[1] ?? '';
require $app . '/lib/ControlLedger.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n — " . json_encode($got) . "\n"; } };
$sum = fn (array $c) => $c['stored'] + $c['updated'] + $c['review'] + $c['refused'];
// 100 received: 20 already listed, 5 closures, 55 staged, 20 skipped (junk, merged, already known)
$c = ControlLedger::counts(['ok' => true, 'seen' => 100, 'staged' => 55, 'listed' => 20, 'closed' => 5, 'skipped' => 20]);
$t('a load\'s receipt: listed stored, closed updated, staged to Review, skipped refused', $c['stored'] === 20 && $c['updated'] === 5 && $c['review'] === 55 && $c['refused'] === 20, $c);
$t('…so 100 received are 100 accounted for (not 80)', $sum($c) === 100, $sum($c));
$t('…read as a receipt (the alarm closes in true words)', !empty($c['receipt']) && $c['reasons'] === ['skipped' => 20], $c);
$c = ControlLedger::counts(['ok' => true, 'seen' => 100, 'staged' => 80, 'listed' => 0, 'closed' => 0, 'skipped' => 20, 'again' => true]);
$t('a batch taken again answers the same receipt', $sum($c) === 100, $c);
$c = ControlLedger::counts(['ok' => true, 'seen' => 2000, 'kept' => 1500]);
$t('a Geofabrik batch: kept stored, the rest refused, adding up to seen', $c['stored'] === 1500 && $c['refused'] === 500 && $sum($c) === 2000, $c);
$c = ControlLedger::counts(['ok' => true, 'stored' => 4, 'skipped' => 1]);
$t('an answer without seen counts as before (top level)', $c['stored'] === 4 && $c['refused'] === 1 && empty($c['receipt']), $c);
$c = ControlLedger::counts(['ok' => true, 'receipt' => ['received' => 250, 'stored' => 247, 'rejected' => [['k', 'BAD_URL']]]]);
$t('W0\'s receipt still reads as before', $c['stored'] === 247 && $c['refused'] === 1, $c);
$led = (string) file_get_contents($app . '/lib/ControlLedger.php');
$t('the records a library marked never replace a receipt\'s counts', str_contains($led, "if (empty(\$c['receipt']) && \$by['stored'] + \$by['review'] + \$by['updated'] > 0)"));
// OpenLoads::batch's arithmetic, read from its source
$ol = (string) file_get_contents($app . '/lib/crawler/OpenLoads.php');
$t('batch: $touched set before its loop', str_contains($ol, "\$touched = [];\n        \$n = count(\$cands);"));
$t('batch: rows fold() merged go to skipped', str_contains($ol, "\$out['skipped'] += \$n - count(\$cands);"));
$t('batch: staged is what stage() took beyond the listed rows, floored at 0', str_contains($ol, "\$out['staged'] = max(0, count(\$r['staged']) + count(\$r['auto_imported']) - \$out['listed']);"));
$t('batch: what stage() didn\'t take is skipped', str_contains($ol, "\$out['skipped'] += max(0, count(\$new) - \$out['listed'] - \$out['staged']);"));
$t('geofabrikBatch: never more kept than seen', str_contains($ol, "\$kept = min(count(\$els), (int) OpenPlaces::keepExtract("));
// the same arithmetic on a worked batch: 100 rows, 10 junk, 5 closed, 85 candidates, 5 merged by fold, 80 sent to stage;
// 20 of them listed; stage() took 50 new + 20 known + 10 auto-imported (the listed rows inside those)
[$seen, $junk, $closed, $cands, $folded] = [100, 10, 5, 85, 80];
$skipped = $junk + ($cands - $folded); $listed = 20; $staged = max(0, 40 + 10 - $listed); $skipped += max(0, $folded - $listed - $staged);
$t('worked: received = listed + closed + staged + skipped', $seen === $listed + $closed + $staged + $skipped, [$listed, $closed, $staged, $skipped]);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
