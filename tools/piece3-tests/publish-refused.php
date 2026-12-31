<?php
// #218 P1 (2026-12-04): a release that passed but whose publish was refused (#410: its review unfinished; #426: a file changed
// on live since it was built) never sits Vetted in silence: Releases::refusedAtPublish puts it back On staging, says why on its
// record and raises one Work-queue ticket under its own ticket. Real MariaDB (database pr_test), the release's lib over the mirror's.
//   php publish-refused.php <sync-app> <build folder>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php publish-refused.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
$S = sys_get_temp_dir() . '/pr-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost'), getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS pr_test'); $root->exec('CREATE DATABASE pr_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=pr_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/Releases.php"; require_once "$S/app/lib/GaugeTasks.php";
$pdo = Database::connection(); Releases::ensure($pdo); GaugeTasks::ensure($pdo);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo->exec("INSERT INTO site_releases (title, why, zip_name, state, created_at, updated_at) VALUES ('t', 'w', 'x-2.zip', 'vetted', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$id = (int) $pdo->lastInsertId();
$parent = GaugeTasks::add($pdo, 'area:test', 'Its ticket', 'why', 'src', 'test', 1);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $id, (string) $parent]);
$line = Releases::refusedAtPublish($pdo, $id, 'Changed on the live site since this release was built: app/lib/Switches.php.');
$r = Releases::get($pdo, $id);
$t('it goes back On staging, never left Vetted', $r['state'] === 'staged' && $r['vetted_at'] === null);
$t('the refusal is said on its record', str_contains(json_encode($r['log']), 'its publish was refused'));
$n = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key = 'pub-refused:$id'")->fetchColumn();
$t('one Work-queue ticket is raised', $n === 1 && str_contains($line, 'Task #'));
$k = (int) $pdo->query("SELECT parent_id FROM control_gauge_tasks WHERE audit_key = 'pub-refused:$id'")->fetchColumn();
$t('… under its own ticket', $k === $parent);
$pdo->exec("UPDATE site_releases SET state = 'vetted' WHERE id = $id"); Releases::refusedAtPublish($pdo, $id, 'again');
$t('a second refusal raises no second ticket', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key = 'pub-refused:$id'")->fetchColumn() === 1);
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE audit_key = 'pub-refused:$id'"); $pdo->exec("UPDATE site_releases SET state = 'vetted' WHERE id = $id"); Releases::refusedAtPublish($pdo, $id, 'a new refusal after its ticket was closed');
$t('a refusal after its ticket was closed raises a new one (a new event, never silent)', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key = 'pub-refused:$id' AND cleared_at IS NULL")->fetchColumn() === 1);
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE audit_key = 'pub-refused:$id'"); $pdo->exec("UPDATE site_releases SET state = 'vetted' WHERE id = $id");
Releases::refusedAtPublish($pdo, $id, "Its review isn't finished: UI, UX and Functional each need Approve (site manager → Review).");
$w = (string) $pdo->query("SELECT why FROM control_gauge_tasks WHERE audit_key = 'pub-refused:$id' AND cleared_at IS NULL")->fetchColumn();
$t('a review refusal says to finish its review, not to rebuild', str_contains($w, 'finish its review') && !str_contains($w, 'replaces'));
$t('nothing but intake, a verdict and a paused autopub: calls autoPublish (no re-vet loop)', substr_count($src = (string) file_get_contents("$S/app/lib/Releases.php"), 'self::autoPublish(') === 3);
$pdo->exec("UPDATE site_releases SET state = 'vetted', paused = 1 WHERE id = $id"); Releases::refusedAtPublish($pdo, $id, 'its migrations stopped');
$t('one its migrations paused stays Vetted (Paused), as before', Releases::get($pdo, $id)['state'] === 'vetted');
$src = (string) file_get_contents("$S/app/lib/Releases.php");
$t('autoPublish calls it on a refused publish', str_contains($src, 'catch (RuntimeException $e) { return self::refusedAtPublish($pdo, $id, $e->getMessage()); }'));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
