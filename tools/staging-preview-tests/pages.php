<?php
// tools/staging-preview-tests/pages.php: a staged release's own pages (Jason's FRD §2C, 2026-12-02). Setup: piece3-tests/tickwait.php's.
// Run: php pages.php <root>/app   (it resets lv_main)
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
$mk = function (string $name, array $plan, array $files) use ($pdo) {
    $z = new ZipArchive(); $tmp = tempnam(sys_get_temp_dir(), 'sp') . '.zip'; $z->open($tmp, ZipArchive::CREATE);
    $z->addFromString('release.json', json_encode($plan + ['title' => $name])); foreach ($files as $f) $z->addFromString($f, "<?php\n// $name\n"); $z->close();
    $id = (int) Releases::fromUpload($pdo, 0, $tmp, $name, '')['id']; @unlink($tmp); return Releases::get($pdo, $id); };
$r1 = $mk('sp-1.zip', ['changes' => [['what' => 'a', 'where' => 'https://traversence.com/admin/config/control#cb-wq'], ['what' => 'b', 'where' => 'https://traversence.com/faq.php'], ['what' => 'c', 'where' => 'https://github.com/x/y'], ['what' => 'd', 'where' => '/listing/view.php?id=4']]], ['website/market/index.php', 'website/api/x.php', 'app/lib/X.php']);
$p = Releases::pages($r1);
$t('its own pages first: the page file, then each "where" on this site', array_slice($p, 0, 3) === ['/market/', '/admin/config/control', '/faq.php'] || array_slice($p, 0, 4) === ['/market/', '/admin/config/control', '/faq.php', '/listing/view.php?id=4'], $p);
$t('endpoints and other sites left out', !in_array('/api/x.php', $p, true) && !preg_grep('/github/', $p), $p);
$t('home is still offered, after its own', in_array('/', $p, true) && array_search('/', $p, true) > 0, $p);
$t('it opens on the first page it changes', Releases::landing($r1) === '/market/');
$r2 = $mk('sp-2.zip', [], ['app/lib/Y.php']);
$t('a release with no page of its own opens on the home page', Releases::landing($r2) === '/' && Releases::pages($r2) === ['/', '/faq.php'], Releases::pages($r2));
$t('pathOf: a hash dropped, //host refused, a bad character refused', Releases::pathOf('/a/b#c') === '/a/b' && Releases::pathOf('//evil.com/x') === '' && Releases::pathOf('/a b') === '' && Releases::pathOf('https://www.traversence.com') === '/');
$t('the bar\'s pages are the same list', (Releases::barState($pdo, (int) $r1['id'], ['releases.publish'])['release']['pages'] ?? null) === $p);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
