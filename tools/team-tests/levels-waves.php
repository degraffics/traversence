<?php
// Waves 2 to 4's Permissions levels in one release (the session manager's call (b), 2026-12-02; the Founder's ruling of 2026-11-28,
// decisions/0180 §2's note): the migration gives each listed role exactly its listed level, no department, once, with a line in the
// logbook each; every other role stays; a level a person gave is left alone; run again it changes nothing; each level is the minimum
// its role's approved step asks for and lets it take that step; no step is built by this.
// Run: php levels-waves.php <root>/app <the migration> <levels.json>   (it resets the bench's lv_main)
declare(strict_types=1);
[$app, $mig, $lj] = [rtrim($argv[1] ?? '', '/'), $argv[2] ?? '', $argv[3] ?? ''];
if (!is_dir($app . '/lib') || !is_file($mig) || !is_file($lj)) { fwrite(STDERR, "usage: php levels-waves.php <root>/app <migration> <levels.json>\n"); exit(2); }
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-ticket.php') . ' ' . escapeshellarg($app) . ' 2>&1', $o1, $c1);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/run-migration.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($app . '/migrations/2026-11-26_0180_tiers_roster.sql') . ' 2>&1', $o2, $c2);
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php'; require_once $app . '/lib/TeamRoster.php'; require_once $app . '/lib/TeamRunner.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? '  ok  ' : 'FAIL  ') . $w . (!$p && $got !== null ? ' — ' . json_encode($got) : '') . "\n"; };
$want = []; $steps = []; foreach (json_decode((string) file_get_contents($lj), true) as [$s, $st, $l]) { $want[$s] = $l; $steps[$s] = $st; }
$run = function () use ($pdo, $mig) { foreach (DbUpdates::statements((string) file_get_contents($mig)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$all = fn () => $pdo->query("SELECT slug, acts_level, acts_dept FROM team_roster ORDER BY slug")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$logs = fn () => (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Team role % edited:%given under the Founder''s ruling of 2026-11-28%'")->fetchColumn();
$before = $all(); $l0 = $logs();
$t('the list: 21 roles, each a role on the roster', count($want) === 21 && !array_diff(array_keys($want), array_keys($before)), array_values(array_diff(array_keys($want), array_keys($before))));
$held = array_values(array_filter(array_keys($want), fn ($s) => ($before[$s]['acts_level'] ?? '') !== ''));   // on the list and already holding a level (the rule list: such a role keeps it)
$t('the bench: at most one listed role already holds a level (the Front-End Content Writers), and it is at least its listed one', $held === [] || ($held === ['content-editor'] && TeamRoster::can(TeamRoster::bySlug($pdo, 'content-editor'), TeamRunner::STEPS['content'][2], TeamRunner::STEPS['content'][3])[0]), $held);
$n = count($want) - count($held);
$pdo->exec("UPDATE team_roster SET acts_level = 'manager', acts_dept = 'ops' WHERE slug = 'orders'");   // a person gave one its level first
$run(); $after = $all();
$t('the rest get exactly the listed level, no department', !array_filter(array_keys($want), fn ($s) => $s !== 'orders' && !in_array($s, $held, true) && $after[$s] != ['acts_level' => $want[$s], 'acts_dept' => '']));
$t('a level a person gave is left as it is, with no line written for it', $after['orders'] == ['acts_level' => 'manager', 'acts_dept' => 'ops'] && $logs() - $l0 === $n - 1, [$after['orders'], $logs() - $l0]);
$pdo->exec("UPDATE team_roster SET acts_level = '', acts_dept = '' WHERE slug = 'orders'");   // the way back, then again
$run(); $after = $all();
$t('the way back (clear its level) and the migration again: it gets its listed level', $after['orders'] == ['acts_level' => $want['orders'], 'acts_dept' => ''] && $logs() - $l0 === $n);
$t('every other role is as it was (those holding a level, the advocates, the Founder)', !array_filter(array_keys($before), fn ($s) => (!isset($want[$s]) || in_array($s, $held, true)) && $after[$s] != $before[$s]));
$run(); $run();
$t('run twice more: nothing changes and no line is added', $all() == $after && $logs() - $l0 === $n);
$l = $pdo->query("SELECT what, who, why FROM control_log WHERE what LIKE 'Team role cfo edited:%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('each line says what was given, under the Founder\'s ruling, by the system and never as his press, with the way back', is_array($l) && str_contains($l['what'], '"No permissions yet" → "Executive", given under the Founder\'s ruling of 2026-11-28') && str_contains($l['who'], 'the system') && str_contains($l['why'], 'Not his press') && str_contains($l['why'], 'Way back') && str_contains($l['why'], '0180'), $l);
$r = fn ($s) => TeamRoster::bySlug($pdo, $s);
$t('the Team page\'s words: Acts as reads the level', TeamRoster::actsAs($r('cfo')) === 'Executive' && TeamRoster::actsAs($r('orders')) === 'Staff' && TeamRoster::actsAs($r('sales-director')) === 'Manager', [TeamRoster::actsAs($r('cfo')), TeamRoster::actsAs($r('orders'))]);
$t('each role is the one its step names', !array_filter(array_keys($steps), fn ($s) => (TeamRunner::STEPS[$steps[$s]][0] ?? '') !== $s), array_values(array_filter(array_keys($steps), fn ($s) => (TeamRunner::STEPS[$steps[$s]][0] ?? '') !== $s)));
$t('each level lets the role take its own listed step', !array_filter(array_keys($steps), fn ($s) => !TeamRoster::can($r($s), TeamRunner::STEPS[$steps[$s]][2], TeamRunner::STEPS[$steps[$s]][3])[0]));
$t('and none is higher than its step asks: each is the step\'s own minimum, no department', !array_filter(array_keys($steps), fn ($s) => !in_array($s, $held, true) && (TeamRunner::STEPS[$steps[$s]][3]['min'] ?? '') !== $want[$s] || (TeamRunner::STEPS[$steps[$s]][3]['depts'] ?? []) !== []), array_values(array_filter(array_keys($steps), fn ($s) => (TeamRunner::STEPS[$steps[$s]][3]['min'] ?? '') !== $want[$s])));
$t('no rule of the decision tree changes: none of these steps is built by this', !array_filter($steps, fn ($s) => TeamRunner::built($s)), array_values(array_filter($steps, fn ($s) => TeamRunner::built($s))));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
