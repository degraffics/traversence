<?php
// Wave 1's Permissions levels (the Founder's ruling of 2026-11-28): the migration gives roles 22, 16, 11 and 3 exactly the listed
// level and department, once, with a line in the logbook each, "given under the Founder's ruling", never as his press; the
// Project Manager and every other role stay as they were; a role a person gave a level is left alone; run twice it changes nothing.
// Run: php wave1-levels.php <root>/app <the migration>   (it runs test-ticket.php's bench first, which resets lv_main)
declare(strict_types=1);
[$app, $mig] = [rtrim($argv[1] ?? '', '/'), $argv[2] ?? '']; if (!is_dir($app . '/lib') || !is_file($mig)) { fwrite(STDERR, "usage: php wave1-levels.php <root>/app <migration>\n"); exit(2); }
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-ticket.php') . ' ' . escapeshellarg($app) . ' 2>&1', $o1, $c1);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/run-migration.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($app . '/migrations/2026-11-26_0180_tiers_roster.sql') . ' 2>&1', $o2, $c2);
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php'; require_once $app . '/lib/TeamRoster.php'; require_once $app . '/lib/TeamRunner.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? '  ok  ' : 'FAIL  ') . $w . (!$p && $got !== null ? ' — ' . json_encode($got) : '') . "\n"; };
$run = function () use ($pdo, $mig) { foreach (DbUpdates::statements((string) file_get_contents($mig)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$all = fn () => $pdo->query("SELECT slug, acts_level, acts_dept FROM team_roster ORDER BY slug")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$logs = fn () => (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%given under the Founder''s ruling of 2026-11-28%'")->fetchColumn();
$want = ['staging-release' => ['staff', 'eng'], 'ops-policy' => ['staff', 'ops'], 'it-manager' => ['manager', 'eng'], 'coo' => ['executive', 'ops']];
$before = $all();
$t('the bench: the four roles are on the roster with no level, the Project Manager a Manager in Operations', !array_filter(array_keys($want), fn ($s) => ($before[$s]['acts_level'] ?? 'x') !== '') && $before['project-manager'] == ['acts_level' => 'manager', 'acts_dept' => 'ops'], array_intersect_key($before, $want));
$pdo->exec("UPDATE team_roster SET acts_level = 'staff', acts_dept = 'ops' WHERE slug = 'it-manager'");   // a person gave one its level first
$run(); $after = $all();
$t('22, 16 and 3 get exactly the listed level and department', $after['staging-release'] == ['acts_level' => 'staff', 'acts_dept' => 'eng'] && $after['ops-policy'] == ['acts_level' => 'staff', 'acts_dept' => 'ops'] && $after['coo'] == ['acts_level' => 'executive', 'acts_dept' => 'ops'], array_intersect_key($after, $want));
$t('a role a person gave a level is left as it is, with no line written for it', $after['it-manager'] == ['acts_level' => 'staff', 'acts_dept' => 'ops'] && $logs() === 3, [$after['it-manager'], $logs()]);
$pdo->exec("UPDATE team_roster SET acts_level = '', acts_dept = '' WHERE slug = 'it-manager'");   // the way back, then again
$run(); $after = $all();
$t('the way back (clear its level) and the migration again: 11 gets Manager in Engineering', $after['it-manager'] == ['acts_level' => 'manager', 'acts_dept' => 'eng'] && $logs() === 4);
$t('every other role is as it was, the Project Manager too', !array_filter(array_keys($before), fn ($s) => !isset($want[$s]) && $after[$s] != $before[$s]));
$run(); $run();
$t('run twice more: nothing changes and no line is added', $all() == $after && $logs() === 4);
$l = $pdo->query("SELECT what, who, why FROM control_log WHERE what LIKE 'Team role coo edited:%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('each line says what was given, under the Founder\'s ruling, by the system and never as his press, with the way back', is_array($l) && str_contains($l['what'], '"No permissions yet" → "Executive · Operations", given under the Founder\'s ruling of 2026-11-28') && str_starts_with($l['who'], 'the system') && str_contains($l['why'], 'Not his press') && str_contains($l['why'], 'Way back') && str_contains($l['why'], 'Ive set the rules for agents'), $l);
$r = fn ($s) => TeamRoster::get($pdo, (int) $pdo->query("SELECT id FROM team_roster WHERE slug = " . $pdo->quote($s))->fetchColumn());
$t('the Team page\'s words: Acts as reads the level and department', TeamRoster::actsAs($r('staging-release')) === 'Staff · Engineering' && TeamRoster::actsAs($r('ops-policy')) === 'Staff · Operations' && TeamRoster::actsAs($r('it-manager')) === 'Manager · Engineering' && TeamRoster::actsAs($r('coo')) === 'Executive · Operations');
$steps = ['staging-release' => 'release-watch', 'ops-policy' => 'policy', 'it-manager' => 'triage', 'coo' => 'tier4-ops'];
$t('each level is what its approved step asks for: the role may take its own listed step', !array_filter(array_keys($steps), fn ($s) => !TeamRoster::can($r($s), TeamRunner::STEPS[$steps[$s]][2], TeamRunner::STEPS[$steps[$s]][3])[0]), array_map(fn ($s) => TeamRoster::can($r($s), TeamRunner::STEPS[$steps[$s]][2], TeamRunner::STEPS[$steps[$s]][3]), array_keys($steps)));
$t('and no rule of the decision tree changes: none of the four steps is built by this', !array_filter($steps, fn ($s) => TeamRunner::built($s)));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
