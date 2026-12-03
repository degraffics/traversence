<?php
// Each role's own rule text from TeamRunner (CHARTERS + its STEPS rows), verbatim. Usage: php roles.php <TeamRunner.php>
if (!defined('TV')) define('TV', 1);
$src = file_get_contents($argv[1]);
// load the class without its dependencies: eval only the constant block
preg_match('/public const STEPS = \[.*?\n    \];/s', $src, $s); preg_match('/public const PROMPTS = \[.*?\n    \];/s', $src, $pr); preg_match('/public const CHARTERS = \[.*?\n    \];/s', $src, $c);
eval('class TR { ' . $s[0] . ' ' . $c[0] . ' ' . $pr[0] . ' }');
$out = [];
foreach (['project-manager' => [8, 'Project Manager'], 'cognitive-load' => [15, 'Cognitive Load & Simplicity Guardian'], 'ops-policy' => [16, 'Operations & Policy Director']] as $slug => [$n, $name]) {
  $t = "You are $name (role $n, decisions/0180's roster; slug $slug). Your rule text, as TeamRunner holds it (sync-app/lib/TeamRunner.php):\n";
  if (isset(TR::CHARTERS[$slug])) { $ch = TR::CHARTERS[$slug]; foreach (['layer','job','knowledge','escalation'] as $k) $t .= "- $k: {$ch[$k]}\n"; $t .= "- follows: " . implode('; ', $ch['follows']) . "\n- never: " . implode('; ', $ch['never']) . "\n"; }
  foreach (TR::STEPS as $step => [$role, $what, $act, $def]) if ($role === $slug) $t .= "- step '$step': $what (Access action $act)\n";
  foreach (TR::PROMPTS as $step => $tpl) if (isset(TR::STEPS[$step]) && TR::STEPS[$step][0] === $slug) $t .= "- its prompt '$step' (TeamRunner::PROMPTS): " . $tpl . "\n";
  $out[$slug] = $t;
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
