<?php
// tools/claim-tests/c5-box.php <root> <mode> <entity> <card id> <site id> — prints claim.php's own business card box and its
// website box (#322 C5, $cardBox and $siteBox), for tools/claim-tests/c5-render.mjs. The closures and tv_icon are read from
// the files themselves (the live shell needs the database), so the render shows the markup that ships.
declare(strict_types=1);
[$root, $mode, $entity, $cid, $sid] = array_slice($argv, 1) + ['', 'add', '0', 'cc-add', 'cs-add'];
$page = (string) file_get_contents("$root/website/claim.php");
$shell = (string) file_get_contents("$root/app/ui/app-shell.php");
if (!preg_match('/\nfunction tv_icon\(.*?\n}\n/s', $shell, $m)) { fwrite(STDERR, "tv_icon not found\n"); exit(2); }
eval('?><?php ' . $m[0]);
function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
final class ClaimSite { public static function reading(): bool { return true; } }   // curl is on the server
$a = strpos($page, '$cardBox = function'); $b = strpos($page, '$cOut = function', (int) $a);
if ($a === false || $b === false || strpos($page, '$siteBox = function') === false) { fwrite(STDERR, "\$cardBox or \$siteBox not found\n"); exit(2); }
$e = 'tv_e'; $cardRead = false;
eval('?><?php ' . substr($page, $a, $b - $a));
echo $cardBox($mode, (int) $entity, $cid), "\n", $siteBox($mode, (int) $entity, $sid);
