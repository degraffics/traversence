<?php
// #193 (R0: nothing approved is re-approved): a rules change whose release cites a decision note recording Jason's ruling keeps
// TeamRunner::treeApproval and the ceiling; one without it (or any uncited rules release since the approval) still clears them.
// Run: php tree-ruling.php <root>/app   (it resets lv_main; MariaDB or MySQL, user tv/tv)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php tree-ruling.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
require_once $app . '/lib/TeamRunner.php'; require_once $app . '/lib/Releases.php';
TeamRunner::ensure($pdo); Releases::ensure($pdo);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$tmp = sys_get_temp_dir() . '/tr193_' . getmypid(); @mkdir($tmp);
$release = function (int $id, ?string $ruling, bool $rules = true, string $liveAt = '2099-01-01 00:00:00') use ($pdo, $app) {
    $files = $rules ? ['app/lib/TeamRunner.php' => 'x'] : ['app/lib/Other.php' => 'x'];
    $pdo->prepare("REPLACE INTO site_releases (id, title, state, files, log, checks, live_at, created_at, updated_at) VALUES (?, 't', 'live', ?, '[]', '[]', ?, NOW(), NOW())")->execute([$id, json_encode($files), $liveAt]);
    $d = Releases::dir($id); @mkdir($d, 0777, true); @unlink($d . '/release.zip');
    $z = new ZipArchive(); $z->open($d . '/release.zip', ZipArchive::CREATE); $z->addFromString('release.json', json_encode($ruling === null ? ['ticket' => 1] : ['ticket' => 1, 'ruling' => $ruling])); $z->close();
};
$approve = function () use ($pdo) {
    $pdo->exec("DELETE FROM team_settings WHERE k IN ('tree','ceiling')");
    $pdo->prepare("INSERT INTO team_settings (k, v, who, at, tz) VALUES ('tree', ?, 'Jason', '2020-01-01 00:00:00', '')")->execute([TeamRunner::fingerprint($pdo)]);
    $pdo->exec("INSERT INTO team_settings (k, v, who, at, tz) VALUES ('ceiling', 'building', 'Jason', '2020-01-01 00:00:00', '')");
    $pdo->exec('DELETE FROM site_releases');
};
$change = fn () => $pdo->exec("UPDATE team_settings SET v = 'stale-fingerprint' WHERE k = 'tree'");   // the rules changed since the approval
$hist = fn () => (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%recorded ruling%'")->fetchColumn();
require_once $app . '/lib/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'ready');   // creates control_log
// pure
$t('rulingCited: a decisions note', Releases::rulingCited(['ruling' => 'decisions/0180-x.md']) === 'decisions/0180-x.md');
$t('rulingCited: with a section', Releases::rulingCited(['ruling' => 'decisions/0180-x.md §3']) !== '');
foreach (['', 'Jason said so', 'decisions/abc.md', '../decisions/0180-x.md', 'decisions/0180'] as $bad) $t('rulingCited refuses "' . $bad . '"', Releases::rulingCited(['ruling' => $bad]) === '');
$t('rulingCited: no key', Releases::rulingCited([]) === '');
// unchanged rules
$approve(); $t('unchanged: stays approved', TeamRunner::treeApproval($pdo) !== null); $t('unchanged: ceiling kept', TeamRunner::ceiling($pdo) === 'building');
// carried
$approve(); $change(); $release(1, 'decisions/0180-x.md');
$a = TeamRunner::treeApproval($pdo);
$t('cited: approval kept', $a !== null && $a['v'] === TeamRunner::fingerprint($pdo), $a);
$t('cited: ceiling unchanged', TeamRunner::ceiling($pdo) === 'building');
$t('cited: approver unchanged', ($a['who'] ?? '') === 'Jason');
$t('cited: stays approved on the next read, one History line', TeamRunner::treeApproval($pdo) !== null && $hist() === 1, $hist());
// not cited
$approve(); $change(); $release(2, null);
$t('uncited: approval cleared', TeamRunner::treeApproval($pdo) === null);
$t('uncited: ceiling back to planning', TeamRunner::ceiling($pdo) === 'planning');
$t('uncited: History says no ruling carried it', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%no release citing a recorded ruling%'")->fetchColumn() === 1);
// no release at all
$approve(); $change(); $t('no release: cleared', TeamRunner::treeApproval($pdo) === null);
// one cited, one not: cleared
$approve(); $change(); $release(3, 'decisions/0180-x.md'); $release(4, null);
$t('one cited and one uncited rules release: cleared', TeamRunner::treeApproval($pdo) === null);
// a cited release that doesn't touch the rules, plus nothing else: cleared (nothing to carry)
$approve(); $change(); $release(5, 'decisions/0180-x.md', false);
$t('a cited release that is not a rules change carries nothing', TeamRunner::treeApproval($pdo) === null);
// a release live before the approval doesn't count
$approve(); $change(); $release(6, 'decisions/0180-x.md', true, '2019-01-01 00:00:00');
$t('a release live before the approval: cleared', TeamRunner::treeApproval($pdo) === null);
// recovery: approved again afterwards works
$a2 = TeamRunner::approveTree($pdo, 'Jason'); $t('re-approval after a clear', TeamRunner::treeApproval($pdo) !== null, $a2);
echo "\n$pass of " . ($pass + $fail) . " passing\n"; exit($fail ? 1 : 0);
