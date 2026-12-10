<?php
// #284 (2026-12-10): a before look in which a test account couldn't sign in in either pass (#469: ops-staff, a connection
// staging refused) is asked again as a BEFORE look, before the release goes on staging: Thresholds ba_before_looks in all,
// each known by its run, so the last look's verdict still on main isn't read as the new one. Then it goes on as today. A
// before look with every sign-in in goes on at once. The dispatch carries the sign-in tries and wait (Thresholds).
// Run: php before-retake.php <root>/app   (it resets lv_main; its setup is ruling1.php's)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php before-retake.php <root>/app\n"); exit(2); }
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
    $z = new ZipArchive(); $tmp = tempnam(sys_get_temp_dir(), 'p284') . '.zip'; $z->open($tmp, ZipArchive::CREATE);
    $z->addFromString('release.json', json_encode($plan + ['title' => $name])); $z->addFromString('app/lib/P32Test' . md5($name) . '.php', "<?php\n// a test file\n"); $z->close();
    $id = (int) Releases::fromUpload($pdo, 0, $tmp, $name, '')['id']; @unlink($tmp);
    Releases::noteFromCheck($pdo, $id, 'Came from git: releases/inbox/' . $name . ' (git 0123456789).');
    return $id; };
$sha = str_repeat('a', 40);
$rel = fn (int $id) => Releases::get($pdo, $id);
$ba = fn (int $id) => BeforeAfter::state($pdo, $id);
$stagedNow = function (int $id) use ($pdo) { $pdo->prepare("UPDATE site_releases SET state = 'staged', checks_ok = 1, checks = ? WHERE id = ?")->execute([json_encode(['ok' => true, 'items' => [['PHP files parse', true, '1 checked']], 'first_fail' => '']), $id]); };
Switches::set($pdo, 'before_after', 'on', 0, false, 'ruling1 test', 1);
try { $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN lane VARCHAR(40) NULL"); } catch (Throwable $e) {}   // R2's column
$run1 = 'https://github.com/degraffics/traversence/actions/runs/';
$item = fn (int $id) => array_values(array_filter((array) ($rel($id)['checks']['items'] ?? []), fn ($i) => $i[0] === BeforeAfter::ITEM))[0] ?? null;
$toAfter = function (string $name, bool $hold = false) use ($mk, $sha, $stagedNow, $verdict, $pdo) {
    $id = $mk($name); BeforeAfter::begin($pdo, $id, $name, $sha, $hold);
    $verdict($id, ['phase' => 'before-done', 'verdict' => 'waiting', 'seconds' => 0]); $stagedNow($id); BeforeAfter::advance($pdo);
    return $id; };
$look = function (int $id, string $what, string $run, array $more = []) use ($verdict, $pdo) { $verdict($id, ['phase' => 'after-done', 'verdict' => $what, 'first' => '', 'views' => 12, 'seconds' => 60, 'run' => $run] + $more); return BeforeAfter::advance($pdo); };

require_once $app . '/lib/Thresholds.php'; $memo = new ReflectionProperty(Thresholds::class, 'memo'); $memo->setAccessible(true);
$beforeDone = function (int $id, string $run, array $failed) use ($verdict) { $verdict($id, ['phase' => 'before-done', 'verdict' => 'waiting', 'views' => 10, 'seconds' => 30, 'run' => $run, 'signins_failed' => $failed]); };
$notes = fn (int $id) => array_column((array) $rel($id)['log'], 'msg');

// a before look that missed ops-staff's sign-in: asked again as a before look, not staged
$id = $mk('r284-a.zip'); BeforeAfter::begin($pdo, $id, 'r284-a.zip', $sha, false); $n0 = count($asks);
$t('the first ask carries the sign-in tries and wait (Thresholds ba_signin_tries 3, ba_signin_wait_s 20)', ($asks[$n0 - 1][1]['signin_tries'] ?? '') === '3' && ($asks[$n0 - 1][1]['signin_wait_s'] ?? '') === '20', end($asks));
$beforeDone($id, $run1 . '91', ['ops-staff' => 'Error: unreachable: staff sign-in TRV-0005 couldn\'t reach the site in 3 tries (net::ERR_CONNECTION_REFUSED)']);
$out = BeforeAfter::advance($pdo);
$t('missed a sign-in: its before look is asked again', count($asks) === $n0 + 1 && end($asks)[1]['phase'] === 'before' && end($asks)[1]['release'] === (string) $id && (bool) preg_grep('/missed a sign-in \(ops-staff\); asked for its before look again/', $out), $out);
$t('… it waits for its before look, not on staging', $ba($id)['phase'] === 'before' && $ba($id)['before_runs'] === [$run1 . '91'] && $rel($id)['state'] !== 'staged', [$ba($id), $rel($id)['state']]);
$t('… its card says who couldn\'t sign in and which before look it was', (bool) preg_grep('/couldn\'t sign in as ops-staff \(.*ERR_CONNECTION_REFUSED.*\): before look 1 of 2\. Asked for it again/', $notes($id)), $notes($id));
$n0 = count($asks); $out = BeforeAfter::advance($pdo);
$t('the same verdict still on main isn\'t read as the new look: nothing asked, not staged', count($asks) === $n0 && $rel($id)['state'] !== 'staged' && $ba($id)['phase'] === 'before', $out);
// the second before look missed it too: ba_before_looks (2) reached, it goes on as today
$beforeDone($id, $run1 . '92', ['ops-staff' => 'Error: unreachable: again']); $stagedNow($id); $n0 = count($asks);
$out = BeforeAfter::advance($pdo);
$t('the second before look missed it too: it goes on as today (on staging, its after look asked)', $ba($id)['phase'] === 'after' && end($asks)[1]['phase'] === 'after', [$out, $ba($id)]);

// a before look with every sign-in in: on at once
$b = $mk('r284-b.zip'); BeforeAfter::begin($pdo, $b, 'r284-b.zip', $sha, false);
$beforeDone($b, $run1 . '93', []); $stagedNow($b); $out = BeforeAfter::advance($pdo);
$t('every sign-in in: on staging at once, its after look asked', $ba($b)['phase'] === 'after' && empty($ba($b)['before_runs']), [$out, $ba($b)]);
// the second before look signed it in: on
$c = $mk('r284-c.zip'); BeforeAfter::begin($pdo, $c, 'r284-c.zip', $sha, false);
$beforeDone($c, $run1 . '94', ['member' => 'Error: socket hang up']); BeforeAfter::advance($pdo);
$beforeDone($c, $run1 . '95', []); $stagedNow($c); $out = BeforeAfter::advance($pdo);
$t('the retaken before look signed everyone in: on staging, its after look asked', $ba($c)['phase'] === 'after', [$out, $ba($c)]);
// ba_before_looks at 1: no retake, as before #284
$memo->setValue(null, ['ba_before_looks' => ['v' => 1]] + (array) $memo->getValue());
$e = $mk('r284-e.zip'); BeforeAfter::begin($pdo, $e, 'r284-e.zip', $sha, false);
$beforeDone($e, $run1 . '96', ['ops-staff' => 'Error: refused']); $stagedNow($e); $n0 = count($asks); $out = BeforeAfter::advance($pdo);
$t('Thresholds ba_before_looks 1: no second before look; on as today', $ba($e)['phase'] === 'after' && end($asks)[1]['phase'] === 'after', [$out, $ba($e)]);
// the tries and wait as Thresholds hold them
$memo->setValue(null, ['ba_signin_tries' => ['v' => 5], 'ba_signin_wait_s' => ['v' => 0]] + (array) $memo->getValue());
$f = $mk('r284-f.zip'); BeforeAfter::begin($pdo, $f, 'r284-f.zip', $sha, false);
$t('the dispatch sends what Thresholds holds (5 tries, 0 s)', (end($asks)[1]['signin_tries'] ?? '') === '5' && (end($asks)[1]['signin_wait_s'] ?? '') === '0', end($asks));
// a verdict's failed sign-ins are kept to account keys
$verdict($f, ['phase' => 'before-done', 'verdict' => 'waiting', 'run' => $run1 . '97', 'signins_failed' => ['ops-staff' => "a\nb", '<b>x</b>' => 'no', 'member' => str_repeat('z', 400)]]);
$v = BeforeAfter::verdict($f);
$t('a verdict\'s failed sign-ins: account keys only, one line each, 160 characters at most', array_keys($v['signins_failed']) === ['ops-staff', 'member'] && $v['signins_failed']['ops-staff'] === 'a b' && mb_strlen($v['signins_failed']['member']) === 160, $v['signins_failed']);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
