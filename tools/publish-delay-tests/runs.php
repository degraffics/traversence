<?php
// tools/publish-delay-tests/runs.php: the before-and-after look's run read back (Jason's FRD §2B, 2026-12-02). Setup: piece3-tests/tickwait.php's.
// Run: php runs.php <root>/app   (it resets lv_main; GitHub stubbed: BeforeAfter::$askFn, $readFn, $runsFn)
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
require_once $app . '/lib/StagingSite.php'; StagingSite::ensure($pdo);
Switches::set($pdo, 'before_after', 'test', 0, false, 'tickwait test', 1);
// GitHub's runs, stubbed: id => run|null; false = GitHub unreadable
$runs = []; BeforeAfter::$runsFn = function (int $id, string $phase, int $since) use (&$runs) { return array_key_exists($id, $runs) ? $runs[$id] : null; };
$ago = fn (int $id, int $min) => (function () use ($pdo, $id, $min) { $d = BeforeAfter::state($pdo, $id); $d['asked_at'] = time() - $min * 60; $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba:' . $id, json_encode($d)]); })();
$msgs = fn (int $id, int $from) => array_column(array_slice($rel($id)['log'], $from), 'msg');
// 1. asked 2 minutes ago, no run yet: nothing done, nothing said (NOSTART_MINUTES 3 since 2026-12-03)
$a = $mk('rd-a.zip'); BeforeAfter::begin($pdo, $a, 'rd-a.zip', $sha, false); $ago($a, 2); $n0 = count($asks); $l0 = count($rel($a)['log']);
BeforeAfter::advance($pdo);
$t('no run 2 minutes after asking: not asked again yet', count($asks) === $n0 && ($ba($a)['tries'] ?? 1) === 1);
$t('… its state is "none" for the card', ($ba($a)['run_state'] ?? '') === 'none' && str_contains(BeforeAfter::words($pdo, $a), 'no run started on GitHub yet'), BeforeAfter::words($pdo, $a));
// 2. 4 minutes on, still no run: asked again now (not after 60, nor 10), said on its card, once
$ago($a, 4); BeforeAfter::advance($pdo);
$t('no run 4 minutes after asking: asked again at once', count($asks) === $n0 + 1 && end($asks)[1]['phase'] === 'before' && (int) $ba($a)['tries'] === 2);
$t('… its card says why', (bool) preg_grep('/no run had started on GitHub 4 minutes after/', $msgs($a, $l0)), $msgs($a, $l0));
$ago($a, 25); BeforeAfter::advance($pdo);
$t('… and never a third time before the give-up ticket (the rule: asked again once)', count($asks) === $n0 + 1);
// 3. a run going: its card says it started, once; nothing asked
$b = $mk('rd-b.zip'); BeforeAfter::begin($pdo, $b, 'rd-b.zip', $sha, false); $ago($b, 3); $l0 = count($rel($b)['log']); $n0 = count($asks);
$runs[$b] = ['status' => 'in_progress', 'conclusion' => '', 'url' => 'https://github.com/degraffics/traversence/actions/runs/9', 'started' => time() - 120, 'ended' => 0];
BeforeAfter::advance($pdo); BeforeAfter::advance($pdo);
$t('a run going: its card says it is running, with its link, once', count(preg_grep('/look is running on GitHub, since .* UTC: https:\/\/github.com/', $msgs($b, $l0))) === 1, $msgs($b, $l0));
$ago($b, 30); BeforeAfter::advance($pdo);
$t('… 30 minutes and still running: not asked again (the look is slow, not lost)', count($asks) === $n0);
$t('… words() says it is going', str_contains(BeforeAfter::words($pdo, $b), 'its run is going, since'), BeforeAfter::words($pdo, $b));
// 4. its run finished 2 minutes ago, no verdict: wait; 6 minutes: lost, asked again
$runs[$b] = ['status' => 'completed', 'conclusion' => 'success', 'url' => 'https://github.com/degraffics/traversence/actions/runs/9', 'started' => time() - 1500, 'ended' => time() - 120];
BeforeAfter::advance($pdo);
$t('finished 2 minutes ago, no verdict yet: not asked again (its ping may still come)', count($asks) === $n0);
$runs[$b]['ended'] = time() - 360; $l0 = count($rel($b)['log']); BeforeAfter::advance($pdo);
$t('finished 6 minutes ago with no verdict on main: asked again at once', count($asks) === $n0 + 1 && (int) $ba($b)['tries'] === 2);
$t('… its card says the verdict didn\'t reach main', (bool) preg_grep('/but no verdict reached main\. Asked for it again now/', $msgs($b, $l0)), $msgs($b, $l0));
// 5. GitHub unreadable: as before (LATE_MINUTES is the fallback)
$c = $mk('rd-c.zip'); BeforeAfter::begin($pdo, $c, 'rd-c.zip', $sha, false); $runs[$c] = false; $ago($c, 30); $n0 = count($asks);
BeforeAfter::advance($pdo);
$t('GitHub unreadable, 30 minutes: nothing decided from it', count($asks) === $n0 && !isset($ba($c)['run_state']));
$ago($c, 61); BeforeAfter::advance($pdo);
$t('… 61 minutes: the old late rule asks again', count($asks) === $n0 + 1);
// 6. the verdict in: it moves on as always, whatever the run says
$runs[$b] = ['status' => 'completed', 'conclusion' => 'success', 'url' => '', 'started' => time() - 900, 'ended' => time() - 600];
$verdict($b, ['phase' => 'before-done', 'verdict' => 'waiting', 'seconds' => 60, 'run' => 'https://github.com/degraffics/traversence/actions/runs/9']);
BeforeAfter::advance($pdo);
$t('its before verdict in: it moves on (staging or its after look), not asked again', ($ba($b)['phase'] ?? 'gone') !== 'before' || $rel($b)['state'] !== 'planned');
// 7. runFrom: picks the newest run named for this release and phase
$r = BeforeAfter::runFrom([['display_title' => 'before-after #5 before', 'status' => 'completed', 'conclusion' => 'success', 'run_started_at' => '2026-12-02T10:00:00Z', 'updated_at' => '2026-12-02T10:10:00Z', 'html_url' => 'https://github.com/degraffics/traversence/actions/runs/1'],
    ['display_title' => 'before-after #5 before', 'status' => 'in_progress', 'run_started_at' => '2026-12-02T11:00:00Z', 'html_url' => 'https://github.com/degraffics/traversence/actions/runs/2'],
    ['display_title' => 'before-after #5 after', 'status' => 'queued', 'run_started_at' => '2026-12-02T12:00:00Z'], ['display_title' => 'before-after #55 before', 'status' => 'queued', 'run_started_at' => '2026-12-02T13:00:00Z']], 5, 'before');
$t('runFrom: the newest run of #5 before, not #55 or its after', $r && $r['status'] === 'in_progress' && str_ends_with($r['url'], '/2'), $r);
$t('runFrom: none named for it is null', BeforeAfter::runFrom([['display_title' => 'before-after #6 before']], 5, 'before') === null);
// 8. (2026-12-03, #388) a run asked for through repository_dispatch is named "before-after" only: GitHub doesn't apply run-name
$asked = (int) strtotime('2026-12-03T00:08:24Z');
$disp = ['display_title' => 'before-after', 'event' => 'repository_dispatch', 'status' => 'in_progress', 'created_at' => '2026-12-03T00:08:26Z', 'run_started_at' => '2026-12-03T00:08:30Z', 'html_url' => 'https://github.com/degraffics/traversence/actions/runs/47000757595'];
$r = BeforeAfter::runFrom([$disp], 388, 'before', $asked, true);
$t('runFrom: #388\'s own run, named "before-after", is found when it is the only release waiting', $r && $r['status'] === 'in_progress' && str_ends_with($r['url'], '/47000757595'), $r);
$t('runFrom: … with several waiting it can\'t be told whose: undecided (false), so nothing is asked again from it', BeforeAfter::runFrom([$disp], 388, 'before', $asked, false) === false);
$t('runFrom: … a "before-after" run created over 2 minutes before the ask isn\'t this look\'s', BeforeAfter::runFrom([$disp], 388, 'before', $asked + 600, true) === null);
$t('runFrom: … a named run still wins with several waiting', ($r = BeforeAfter::runFrom([$disp, ['display_title' => 'before-after #388 before', 'status' => 'queued', 'created_at' => '2026-12-03T00:09:00Z']], 388, 'before', $asked, false)) && $r['status'] === 'queued', $r);
$t('runFrom: … another workflow event named "before-after" (a push) isn\'t counted', BeforeAfter::runFrom([['event' => 'push'] + $disp], 388, 'before', $asked, true) === null);
// 9. the step passes "alone": two releases waiting for their before look, an unnamed run: nothing decided, nothing asked again
$seen = []; BeforeAfter::$runsFn = function (int $id, string $phase, int $since, bool $alone = true) use (&$seen, $disp) { $seen[$id] = $alone; return BeforeAfter::runFrom([['created_at' => gmdate('c', $since + 5)] + $disp], $id, $phase, $since, $alone); };
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'ba:%'");
$e = $mk('rd-e.zip'); BeforeAfter::begin($pdo, $e, 'rd-e.zip', $sha, false); $ago($e, 5); $n0 = count($asks);
BeforeAfter::advance($pdo);
$t('one release waiting, its unnamed run going 5 minutes on: found, not asked again', $seen[$e] === true && count($asks) === $n0 && str_starts_with((string) ($ba($e)['run_state'] ?? ''), 'in_progress'), [$seen, $ba($e)]);
$f = $mk('rd-f.zip'); BeforeAfter::begin($pdo, $f, 'rd-f.zip', $sha, false); $ago($f, 5); $n0 = count($asks); $seen = [];
BeforeAfter::advance($pdo);
$t('two waiting for their before look: each read as not alone, and neither asked again from an unnamed run', $seen === [$e => false, $f => false] && count($asks) === $n0, [$seen, count($asks) - $n0]);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
