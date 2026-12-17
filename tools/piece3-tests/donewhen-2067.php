<?php
// #2067 (0183 §2; its 2026-12-12 note item 10): the site's side of the staging Done-when gate. The ticket's Done when goes with
// each before-and-after dispatch (BeforeAfter::ask's payload "done_when"); a block whose verdict lists done_misses withdraws the
// release and sends its ticket back to the agent with the misses as the re-take's brief (Releases::agentBack), not an Audit
// ticket. On MariaDB, GitHub stubbed, as pipeline.php. Run: php tools/piece3-tests/donewhen-2067.php <root>/app (resets lv_main)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php pipeline.php <root>/app\n"); exit(2); }
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$run = function (string $f) use ($pdo) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$T = dirname(__DIR__) . '/team-tests'; $H = dirname(__DIR__, 2) . '/handoffs/';
$run($T . '/before-schema.sql');
foreach ([$H . 'task-scope/build/app/migrations/2026-11-24_task_scope.sql', $H . 'task-adrs/build/app/migrations/2026-11-24_task_adrs.sql', $H . 'piece2-build/team-tickets/build/app/migrations/2026-11-25_tickets.sql', $H . 'piece2-build/team-runner/build/app/migrations/2026-11-25_team_flag.sql'] as $f) $run($f);
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, email VARCHAR(190) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'active')");
require_once $app . '/lib/Staging.php'; require_once $app . '/lib/Switches.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/BeforeAfter.php'; require_once $app . '/lib/GaugeTasks.php';
$here = new ReflectionProperty(Staging::class, 'here'); $here->setAccessible(true);
$stage = function (bool $on) use ($here) { putenv('STAGING=' . ($on ? '1' : '0')); $here->setValue(null, null); };
$stage(false);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$asks = []; $askSays = ''; $files = [];
BeforeAfter::$askFn = function ($e, $p) use (&$asks, &$askSays) { $asks[] = [$e, $p]; return $askSays; };
BeforeAfter::$readFn = function ($path) use (&$files) { return $files[$path] ?? null; };
$verdict = function (int $id, array $v) use (&$files) { $files['site-audit/results/beforeafter/' . $id . '.json'] = json_encode(['release' => (string) $id] + $v); };
$mk = function (string $name, array $plan = []) use ($pdo) {
    $z = new ZipArchive(); $tmp = tempnam(sys_get_temp_dir(), 'p32') . '.zip'; $z->open($tmp, ZipArchive::CREATE);
    $z->addFromString('release.json', json_encode($plan + ['title' => $name])); $z->addFromString('app/lib/P32Test' . md5($name) . '.php', "<?php\n// a test file\n"); $z->close();
    $id = (int) Releases::fromUpload($pdo, 0, $tmp, $name, '')['id']; @unlink($tmp);
    Releases::noteFromCheck($pdo, $id, 'Came from git: releases/inbox/' . $name . ' (git 0123456789).');
    return $id; };
$sha = str_repeat('a', 40);
$rel = fn (int $id) => Releases::get($pdo, $id);
$ba = fn (int $id) => BeforeAfter::state($pdo, $id);
$DW = "on live /admin/config/control, an acknowledged trip shows 'Seen by <name>, <time>' as its state line; Undo reopens it";
$pdo->prepare("INSERT INTO control_gauge_tasks (at, gauge, kind, item, what, bucket, value, who, uid, ticket, stage, done_when) VALUES (NOW(), 'area:board', 'fix', 'ack', 'No Undo on an alarm\'s acknowledgement', 'task', '', 'test', 0, 'work', 'implementation', ?)")->execute([$DW]);
$tk = (int) $pdo->lastInsertId();
Switches::set($pdo, 'before_after', 'on', 0, false, 'dw test', 1);
$id = $mk('dw-2067-a.zip', ['ticket' => $tk]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $id, (string) $tk]);
BeforeAfter::begin($pdo, $id, 'dw-2067-a.zip', $sha, false);
$t('the before look is asked with the ticket\'s Done when in its payload', ($asks[0][1]['done_when'] ?? '') === $DW, $asks[0][1] ?? null);
$t('… doneWhen() reads it through wqticket:<id>; a release naming no ticket sends none', BeforeAfter::doneWhen($pdo, $id) === $DW && BeforeAfter::doneWhen($pdo, 999999) === '');
$t('… GaugeTasks::report carries it to build-requests.json (send.py reads it)', (function () use ($pdo, $tk, $DW) { foreach (GaugeTasks::report($pdo)['requests'] as $q) if ($q['id'] === $tk) return $q['done_when'] === $DW; return false; })());
$verdict($id, ['phase' => 'before-done', 'verdict' => 'waiting', 'seconds' => 0]);
$stagedNow = function (int $id) use ($pdo) { $pdo->prepare("UPDATE site_releases SET state = 'staged', checks_ok = 1, checks = ? WHERE id = ?")->execute([json_encode(['ok' => true, 'items' => [['PHP files parse', true, '1 checked']], 'first_fail' => '']), $id]); };
$stagedNow($id); BeforeAfter::advance($pdo);
$t('the after look is asked with it too', end($asks)[1]['phase'] === 'after' && (end($asks)[1]['done_when'] ?? '') === $DW, end($asks)[1]);
$miss = 'on live /admin/config/control, an acknowledged trip shows \'Seen by <name>, <time>\' as its state line: "Seen by" isn\'t on the page (/admin/config/control, desktop)';
$verdict($id, ['phase' => 'after-done', 'verdict' => 'block', 'first' => 'Done when: what the ticket asked for: ' . $miss, 'blocks_total' => 2, 'views' => 6, 'seconds' => 60, 'run' => 'https://github.com/degraffics/traversence/actions/runs/3', 'done_misses' => [$miss]]);
$t('verdict() reads the done_misses', BeforeAfter::verdict($id)['done_misses'] === [$miss]);
$out = BeforeAfter::advance($pdo); $r = $rel($id);
$t('a Done-when miss on staging: withdrawn before publish, nothing live changed', $r['state'] === 'withdrawn' && !$ba($id), [$r['state'], $out]);
$dec = (string) $pdo->query("SELECT body FROM control_ticket_sessions WHERE task_id = $tk AND kind = 'decision' ORDER BY id DESC LIMIT 1")->fetchColumn();
$t('… its ticket gets the miss as the re-take\'s brief ("Release #N withdrawn: … Back to the agent")', str_starts_with($dec, 'Release #' . $id . ' withdrawn: its Done when isn\'t met on staging') && str_contains($dec, 'Seen by') && str_contains($dec, 'Back to the agent'), $dec);
$t('… and no Audit ticket for it (it is said on its own ticket)', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key = 'ba:$id'")->fetchColumn() === 0);
// a block that isn't a Done-when miss withdraws as before
$b = $mk('dw-2067-b.zip'); BeforeAfter::begin($pdo, $b, 'dw-2067-b.zip', $sha, false);
$t('a release naming no ticket: no done_when in its payload', !isset(end($asks)[1]['done_when']), end($asks)[1]);
$verdict($b, ['phase' => 'before-done', 'verdict' => 'waiting', 'seconds' => 0]); $stagedNow($b); BeforeAfter::advance($pdo);
$verdict($b, ['phase' => 'after-done', 'verdict' => 'block', 'first' => 'Layout or phone: Sideways scroll', 'blocks_total' => 1, 'views' => 6, 'seconds' => 1, 'run' => '']);
BeforeAfter::advance($pdo);
$t('… and its other blocks withdraw it as before, on an Audit ticket', $rel($b)['state'] === 'withdrawn' && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key = 'ba:$b'")->fetchColumn() === 1);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
