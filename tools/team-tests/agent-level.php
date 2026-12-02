<?php
// An agent's own Permissions level (waves 2 to 4; handoffs/team-agents-rules.md's last table; the Founder's ruling of 2026-11-28): the
// agent's migration gives its role exactly the listed level, once, with one line in the logbook "given under the Founder's ruling",
// never as his press; every other role stays as it was; a level a person gave is left alone; run twice it changes nothing.
// Run: php agent-level.php <root>/app <the migration> <role slug> <level> <dept or ''> <its step>   (it resets the bench's lv_main)
declare(strict_types=1);
[$app, $mig, $slug, $lvl, $dept, $step] = [rtrim($argv[1] ?? '', '/'), $argv[2] ?? '', $argv[3] ?? '', $argv[4] ?? '', $argv[5] ?? '', $argv[6] ?? ''];
if (!is_dir($app . '/lib') || !is_file($mig) || $slug === '' || $lvl === '' || $step === '') { fwrite(STDERR, "usage: php agent-level.php <root>/app <migration> <slug> <level> <dept> <step>\n"); exit(2); }
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/test-ticket.php') . ' ' . escapeshellarg($app) . ' 2>&1', $o1, $c1);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/run-migration.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($app . '/migrations/2026-11-26_0180_tiers_roster.sql') . ' 2>&1', $o2, $c2);
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php'; require_once $app . '/lib/TeamRoster.php'; require_once $app . '/lib/TeamRunner.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? '  ok  ' : 'FAIL  ') . $w . (!$p && $got !== null ? ' — ' . json_encode($got) : '') . "\n"; };
$run = function () use ($pdo, $mig) { foreach (DbUpdates::statements((string) file_get_contents($mig)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$all = fn () => $pdo->query("SELECT slug, acts_level, acts_dept FROM team_roster ORDER BY slug")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$logs = fn () => (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE " . $pdo->quote('Team role ' . $slug . ' edited:%given under the Founder\'s ruling of 2026-11-28%'))->fetchColumn();
$before = $all();
$t('the bench: the role is on the roster with no level', ($before[$slug]['acts_level'] ?? 'x') === '', $before[$slug] ?? null);
$pdo->prepare("UPDATE team_roster SET acts_level = 'manager', acts_dept = 'ops' WHERE slug = ?")->execute([$slug]);   // a person gave it a level first
$run();
$t('a level a person gave is left as it is, with no line written', $all()[$slug] == ['acts_level' => 'manager', 'acts_dept' => 'ops'] && $logs() === 0, [$all()[$slug], $logs()]);
$pdo->prepare("UPDATE team_roster SET acts_level = '', acts_dept = '' WHERE slug = ?")->execute([$slug]);   // the way back, then the migration
$run(); $after = $all();
$t('with no level, it gets exactly the listed one, with one line in the logbook', $after[$slug] == ['acts_level' => $lvl, 'acts_dept' => $dept] && $logs() === 1, [$after[$slug], $logs()]);
$t('every other role is as it was', !array_filter(array_keys($before), fn ($s) => $s !== $slug && $after[$s] != $before[$s]));
$run(); $run();
$t('run twice more: nothing changes and no line is added', $all() == $after && $logs() === 1);
$l = $pdo->query("SELECT what, who, why FROM control_log WHERE what LIKE " . $pdo->quote('Team role ' . $slug . ' edited:%') . " ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$r = TeamRoster::bySlug($pdo, $slug);
$t('the line says what was given, under the Founder\'s ruling, by the system and never as his press, with the way back', is_array($l) && str_contains($l['what'], '"No permissions yet" → "' . TeamRoster::actsAs($r) . '", given under the Founder\'s ruling of 2026-11-28')
    && str_contains($l['who'], 'the system') && str_contains($l['why'], 'Not his press') && str_contains($l['why'], 'Way back'), $l);
$t('the level is what its approved step asks for: the role may take its own step', TeamRunner::STEPS[$step][0] === $slug && TeamRoster::can($r, TeamRunner::STEPS[$step][2], TeamRunner::STEPS[$step][3])[0]);
$def = TeamRunner::STEPS[$step][3];
$t('and no higher than the step asks: the level is the step\'s own minimum', ($def['min'] ?? '') === $lvl && ($dept === '' ? ($def['depts'] ?? []) === [] : in_array($dept, (array) ($def['depts'] ?? []), true)), $def);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
