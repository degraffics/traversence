<?php
// #232: ownerUse honours the dispute freeze and queues protected facts on unverified listings. Static: no database.
declare(strict_types=1);
$root = dirname(__DIR__, 2);
$id = file_get_contents($root . '/sync-app/lib/Identity.php');
$ev = file_get_contents($root . '/sync-storage/listing/api/evidence.php');
$fail = 0;
$ck = function (string $n, bool $ok) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; };
preg_match('/function ownerUse\(.*?\n    \}\n/s', $id, $m);
$f = $m[0] ?? '';
$ck('ownerUse found', $f !== '');
$ck('returns ?string', str_contains($f, '): ?string'));
$ck('freeze checked with fixed message', str_contains($f, 'Claims::frozen') && str_contains($f, 'Editing is paused while an admin looks into a question about this listing.'));
$ck('protected facts queued', str_contains($f, 'Claims::PROTECTED') && str_contains($f, 'Claims::queueChange'));
$ck('only when not verified', str_contains($f, "!== 'verified'"));
$p = strpos($f, 'Claims::frozen'); $q = strpos($f, 'queueChange'); $s = strpos($f, 'self::setListing'); $o = strpos($f, "'owner', '', '', 'The owner'");
$ck('freeze before any write', $p !== false && $s !== false && $o !== false && $p < $o && $p < $s);
$ck('queue before the owner source row and setListing', $q !== false && $q < $o && $q < $s);
$ck('direct path returns null', str_contains($f, 'return null;'));
$ck('evidence.php passes message on', str_contains($ev, '$msg = Identity::ownerUse') && str_contains($ev, "'message'"));
$ck('owner check kept', str_contains($ev, 'Only the owner of this listing can see this.'));
$ck('no readonly/enum', !preg_match('/\b(readonly|enum)\b\s/', $f));
exit($fail ? 1 : 0);
