<?php
// Ticket #232: Identity::ownerUse honours the dispute freeze and queues protected facts on an unverified listing. Static. Run: php tools/security-tests/evidence-use-freeze-test.php [mirror root]
$root = $argv[1] ?? __DIR__ . '/../..';
$id = @file_get_contents("$root/sync-app/lib/Identity.php"); $ev = @file_get_contents("$root/sync-storage/listing/api/evidence.php");
if ($id === false || $ev === false) { fwrite(STDERR, "cannot read files\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
$i = strpos($id, 'function ownerUse'); $j = strpos($id, 'function ownerDismiss'); $b = ($i !== false && $j !== false) ? substr($id, $i, $j - $i) : '';
check($b !== '', 'ownerUse found');
$fz = strpos($b, 'Claims::frozen'); $q = strpos($b, 'Claims::queueChange'); $w = strpos($b, 'self::setListing');
check($fz !== false && $q !== false && $w !== false && $fz < $q && $q < $w, 'freeze check, then queue, then the write');
check(str_contains($b, "in_array((string) \$f['fact'], Claims::PROTECTED, true)") && str_contains($b, "!== 'verified'"), 'protected facts queue only while not verified');
check(strpos($b, 'identity_fact_sources') > $q, 'the "used" record is written only on the direct path');
check(str_contains($b, ': ?string') || str_contains($id, 'function ownerUse(PDO $pdo, int $id, int $factId, int $uid): ?string'), 'returns a message when queued');
check(str_contains($ev, '$said = Identity::ownerUse(') && str_contains($ev, "'message' => \$said"), 'endpoint passes the message on');
check(str_contains($ev, "Response::error('Only the owner of this listing can see this.'"), 'owner check kept (R3)');
foreach (["$root/sync-app/lib/Identity.php", "$root/sync-storage/listing/api/evidence.php"] as $p) { exec('php -l ' . escapeshellarg($p) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l ' . basename($p)); }
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
