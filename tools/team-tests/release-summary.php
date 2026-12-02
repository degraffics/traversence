<?php
// tools/team-tests/release-summary.php — live's read-only release summary for staging's Team (Releases::summarize; the fix of
// agent 02's inert release-watch; Tier 4 in the IT lane, 2026-12-02). ON A BENCH ONLY: it writes release rows.
// As live (no STAGING): a save writes the summary: number, zip, state, each check's name and verdict and never its detail,
// each migration's file name and data-changing verbs and never its SQL. As staging (STAGING=1): a save writes nothing.
// Run both ways: php tools/team-tests/release-summary.php <root>  and  STAGING=1 php tools/team-tests/release-summary.php <root>
declare(strict_types=1);

$root = rtrim($argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2)), '/');
require_once $root . '/app/lib/Releases.php';
require_once $root . '/app/lib/Staging.php';
require_once $root . '/app/lib/staging-tables.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

check('register: release_summaries follows live (copied to staging, never carried by Publish)', StagingTables::classOf('release_summaries') === 'follows' && in_array('release_summaries', StagingTables::FOLLOWS, true));
check('register: site_releases and its settings stay Never copied', StagingTables::classOf('site_releases') === 'never' && StagingTables::classOf('site_release_settings') === 'never');
$r0 = ['checks' => ['ok' => false, 'items' => [['Zip check', true, 'private detail a@b.example'], ['Before and after (advocates)', false, 'page /admin/x said…'], ['A look', null, 'waiting'], ['', true, 'no name'], ['Odd', 'yes', '']]]];
check('checks: names and verdicts only, never a detail', Releases::summaryChecks($r0) === [['Zip check', true], ['Before and after (advocates)', false], ['A look', null], ['Odd', null]]);
check('checks: none recorded is an empty list', Releases::summaryChecks(['checks' => []]) === []);

$pdo = Database::connection();
try { $pdo->query('SELECT checks, updated_at FROM site_releases LIMIT 1'); } catch (Throwable $x) { $pdo->exec('DROP TABLE IF EXISTS site_releases'); }
Releases::ensure($pdo);
check('ensure: the summary table is there', (bool) $pdo->query("SHOW TABLES LIKE 'release_summaries'")->fetchColumn());
$cols = $pdo->query('SHOW COLUMNS FROM release_summaries')->fetchAll(PDO::FETCH_COLUMN);
check('ensure: it has no column for a title, a why, files, a log or a person', $cols === ['id', 'zip_name', 'state', 'checks', 'migrations', 'live_at', 'updated_at']);

$save = new ReflectionMethod('Releases', 'save'); $save->setAccessible(true);
$dirOf = new ReflectionMethod('Releases', 'dir'); $dirOf->setAccessible(true);
$zip = 'rs-bench-' . uniqid() . '.zip';
$pdo->prepare("INSERT INTO site_releases (title, why, zip_name, state, files, checks, log, created_at, updated_at) VALUES ('A title', 'A why naming a person', ?, 'planned', ?, '', '', NOW(), NOW())")
    ->execute([$zip, json_encode(['app/lib/X.php' => ['sha' => 'x'], 'app/migrations/2026-12-02_rs_a.sql' => ['sha' => 'a'], 'app/migrations/2026-12-02_rs_b.sql' => ['sha' => 'b']])]);
$id = (int) $pdo->lastInsertId();
$sum = fn () => $pdo->query('SELECT * FROM release_summaries WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$r = Releases::get($pdo, $id);
$r['checks'] = $r0['checks']; $r['checks_ok'] = false; $r['state'] = 'staged';
$r['log'][] = ['at' => 'now', 'msg' => 'A log line naming a person'];

if (Staging::here()) {
    $save->invoke(null, $pdo, $r);
    check('staging: a save writes no summary (only live writes it)', $sum() === false);
} else {
    $save->invoke(null, $pdo, $r);
    $s = $sum();
    check('live: a save writes the summary: number, zip, state', is_array($s) && $s['zip_name'] === $zip && $s['state'] === 'staged' && $s['live_at'] === null);
    check('live: its clock is the release\'s own updated_at', $s['updated_at'] === $pdo->query('SELECT updated_at FROM site_releases WHERE id = ' . $id)->fetchColumn());
    check('live: checks as names and verdicts, as release-watch reads them', json_decode((string) $s['checks'], true) === ['items' => [['Zip check', true], ['Before and after (advocates)', false], ['A look', null], ['Odd', null]]]);
    $all = implode(' ', array_map('strval', $s));
    check('live: no detail, title, why or log line in it', !str_contains($all, 'private detail') && !str_contains($all, 'A title') && !str_contains($all, 'naming a person') && !str_contains($all, '/admin/x'));
    check('live: migrations not readable yet: left empty, asked again at the next save', $s['migrations'] === null);
    $d = $dirOf->invoke(null, $id) . '/new/app/migrations'; @mkdir($d, 0750, true);
    file_put_contents($d . '/2026-12-02_rs_a.sql', "CREATE TABLE IF NOT EXISTS rs_t (id INT, at DATETIME ON UPDATE CURRENT_TIMESTAMP);\nINSERT INTO rs_t (id) VALUES (1); -- DELETE in a comment\n");
    file_put_contents($d . '/2026-12-02_rs_b.sql', "UPDATE users SET email = 'someone@private.example' WHERE id = 7;\nALTER TABLE rs_t DROP COLUMN at;\n");
    $r['state'] = 'live'; $r['live_at'] = '2026-12-02 03:00:00';
    $save->invoke(null, $pdo, $r);
    $s = $sum();
    check('live: the next save has each migration\'s file name and its data-changing verbs', json_decode((string) $s['migrations'], true) === [['2026-12-02_rs_a.sql', []], ['2026-12-02_rs_b.sql', ['UPDATE', 'DROP']]]);
    check('live: never a migration\'s SQL', !str_contains((string) $s['migrations'], 'private.example') && !str_contains((string) $s['migrations'], 'users'));
    check('live: state and live_at follow the release', $s['state'] === 'live' && $s['live_at'] === '2026-12-02 03:00:00');
    @unlink($d . '/2026-12-02_rs_a.sql'); @unlink($d . '/2026-12-02_rs_b.sql');
    $save->invoke(null, $pdo, $r);
    check('live: once read, the migrations stay after their files are gone', json_decode((string) $sum()['migrations'], true) === [['2026-12-02_rs_a.sql', []], ['2026-12-02_rs_b.sql', ['UPDATE', 'DROP']]]);
    check('live: one row per release', (int) $pdo->query('SELECT COUNT(*) FROM release_summaries WHERE id = ' . $id)->fetchColumn() === 1);
    // a summary that can't be written never stops a release
    $pdo->exec('RENAME TABLE release_summaries TO release_summaries_away');
    $threw = false; try { $r['state'] = 'off'; $save->invoke(null, $pdo, $r); } catch (Throwable $x) { $threw = true; }
    check('live: no summary table: the release still saves, nothing thrown', !$threw && $pdo->query('SELECT state FROM site_releases WHERE id = ' . $id)->fetchColumn() === 'off');
    $pdo->exec('RENAME TABLE release_summaries_away TO release_summaries');
    // a release with no migration says so at once
    $pdo->prepare("INSERT INTO site_releases (zip_name, state, files, checks, log, created_at, updated_at) VALUES (?, 'planned', ?, '', '', NOW(), NOW())")->execute(['rs-bench-nomig-' . uniqid() . '.zip', json_encode(['app/lib/X.php' => ['sha' => 'x']])]);
    $id2 = (int) $pdo->lastInsertId(); $save->invoke(null, $pdo, Releases::get($pdo, $id2));
    check('live: a release with no migration: an empty list', $pdo->query('SELECT migrations FROM release_summaries WHERE id = ' . $id2)->fetchColumn() === '[]');
    $pdo->exec('DELETE FROM site_releases WHERE id = ' . $id2); $pdo->exec('DELETE FROM release_summaries WHERE id = ' . $id2);
    @rmdir($d); @rmdir(dirname($d)); @rmdir(dirname($d, 2)); @rmdir(dirname($d, 3));
}
$pdo->exec('DELETE FROM site_releases WHERE id = ' . $id); $pdo->exec('DELETE FROM release_summaries WHERE id = ' . $id);
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
