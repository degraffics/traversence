<?php
// tools/claim-tests/c4-box.php <root> <mode> <entity> <id> <read 0|1> — prints claim.php's own business card box (#322 C4,
// its $cardBox), for tools/claim-tests/c4-render.mjs. The closure and tv_icon are read from the files themselves (the
// live shell needs the database), so the render shows the markup that ships.
declare(strict_types=1);
[$root, $mode, $entity, $id, $read] = array_slice($argv, 1) + ['', 'add', '0', 'cc-add', '0'];
$page = (string) file_get_contents("$root/website/claim.php");
$shell = (string) file_get_contents("$root/app/ui/app-shell.php");
if (!preg_match('/\nfunction tv_icon\(.*?\n}\n/s', $shell, $m)) { fwrite(STDERR, "tv_icon not found\n"); exit(2); }
eval('?><?php ' . $m[0]);
function tv_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
$a = strpos($page, '$cardBox = function'); $b = strpos($page, '$cOut = function', (int) $a);
if ($a === false || $b === false) { fwrite(STDERR, "\$cardBox not found\n"); exit(2); }
$e = 'tv_e'; $cardRead = $read === '1';
eval('?><?php ' . substr($page, $a, $b - $a));
echo $cardBox($mode, (int) $entity, $id);
