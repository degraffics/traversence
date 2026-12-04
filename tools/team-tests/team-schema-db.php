<?php
// tools/team-tests/team-schema-db.php — the Schema & Migration Guards' schema step (agent 07). Its rule entry as approved, its
// rule on summaries held in memory, and, ON A BENCH ONLY (TV_BENCH=1 STAGING=1: it writes summary rows), the whole step with
// no site_releases table, as on staging: one proposal per release and migrations, Accept sets the tier and never lowers one.
// Run: TV_BENCH=1 STAGING=1 php tools/team-tests/team-schema-db.php <root>
declare(strict_types=1);

$root = rtrim($argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2)), '/');
require_once $root . '/app/lib/TeamRunner.php';
require_once $root . '/app/lib/Staging.php';
$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

$rd = TeamRunner::ruleData();
check('rule: schema entry as approved', ($rd['steps']['schema'] ?? null) === ['schema-guards', 'team.schema', ['min' => 'staff', 'depts' => []]]);
check('rule: acts within its tier at every ceiling (decisions/0182 release 0)', array_values(array_unique(array_values(TeamRunner::STEP_AT['schema']))) === ['act']);
check('rule: costs $0, code only', (TeamRunner::STEP_COST_MICROS['schema'] ?? -1) === 0 && !isset(TeamRunner::STEP_AI['schema']));
check('built: named in BUILT', TeamRunner::built('schema'));

$s = TeamRunner::schemaFrom([['a.sql', []], ['b.sql', []]]);
check('only adds → Tier 2, no territory', $s !== null && $s['tier'] === 2 && $s['territory'] === '' && $s['does'] === ['only adds'] && $s['files'] === ['a.sql', 'b.sql']);
$s = TeamRunner::schemaFrom([['a.sql', []], ['b.sql', ['UPDATE', 'DROP']]]);
check('updates and drops → Tier 5, the data territory, named', $s !== null && $s['tier'] === 5 && $s['territory'] === 'data' && $s['does'] === ['updates rows', 'drops'] && str_contains($s['why'], 'high-risk territory'));
foreach (['DELETE' => 'deletes rows', 'RENAME' => 'renames', 'TRUNCATE' => 'truncates', 'MODIFY' => 'alters a column', 'CHANGE' => 'alters a column'] as $v => $w) {
    $s = TeamRunner::schemaFrom([['a.sql', [$v]]]);
    check($v . ' → Tier 5: ' . $w, $s !== null && $s['tier'] === 5 && $s['does'] === [$w]);
}
check('MODIFY and CHANGE together say it once', TeamRunner::schemaFrom([['a.sql', ['MODIFY', 'CHANGE']]])['does'] === ['alters a column']);
$s = TeamRunner::schemaFrom([['a.sql', []], ['b.sql', ['DELETE']]], ['a.sql']);
check('the ticket named one file: only that one is judged', $s !== null && $s['tier'] === 2 && $s['files'] === ['a.sql']);
check('no migration → nothing', TeamRunner::schemaFrom([]) === null && TeamRunner::schemaFrom([['a.sql', []]], ['z.sql']) === null);
check('a verb the territory doesn\'t name → nothing (no guesswork)', TeamRunner::schemaFrom([['a.sql', ['GRANT']]]) === null);
check('an unreadable summary → nothing', TeamRunner::schemaFrom(['a.sql']) === null && TeamRunner::schemaFrom([[1, 2]]) === null);

if (getenv('TV_BENCH') !== '1' || !Staging::here()) { echo "SKIP: the database part is for a bench in staging mode (TV_BENCH=1 STAGING=1)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'schema-tests'; $made = [];
$role = TeamRoster::bySlug($pdo, 'schema-guards');
check('db: its role is on the roster', is_array($role));
$pdo->exec('DROP TABLE IF EXISTS site_releases'); $pdo->exec('DROP TABLE IF EXISTS release_summaries');
$mk = function (string $rel = '', string $what = '') use ($pdo, $who, &$made): array {
    $id = GaugeTasks::add($pdo, 'area:schema-test', ($what !== '' ? $what : 'Schema test ticket') . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id;
    if ($rel !== '') $pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute([$rel, $id]);
    return GaugeTasks::task($pdo, $id);
};
$t = $mk('schema-bench.zip');
$threw = false; try { $a = TeamRunner::applies($pdo, 'schema', $t); } catch (Throwable $x) { $threw = true; $a = true; }
check('db: no site_releases and no summary table: no work, nothing thrown', !$threw && !$a);
$pdo->exec("CREATE TABLE release_summaries (id INT UNSIGNED NOT NULL PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '',
    checks TEXT NULL, migrations TEXT NULL, live_at DATETIME NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$put = fn (int $id, string $z, ?string $m) => $pdo->prepare("REPLACE INTO release_summaries (id, zip_name, state, checks, migrations, updated_at) VALUES (?, ?, 'live', '{\"items\":[]}', ?, UTC_TIMESTAMP())")->execute([$id, $z, $m]);
$put(910001, 'schema-bench.zip', null);
check('db: its migrations not summarized yet: no work', !TeamRunner::applies($pdo, 'schema', $t));
$put(910001, 'schema-bench.zip', '[]');
check('db: a release with no migration: no work', !TeamRunner::applies($pdo, 'schema', $t));
$put(910001, 'schema-bench.zip', json_encode([['2026-12-02_sb_a.sql', []], ['2026-12-02_sb_b.sql', ['UPDATE', 'DELETE']]]));
check('db: a Work ticket naming a release with a migration is its work', TeamRunner::applies($pdo, 'schema', $t));
check('db: by the zip\'s name without ".zip", or the release\'s number', TeamRunner::schemaFor($pdo, ['rel' => 'schema-bench'] + $t) !== null && TeamRunner::schemaFor($pdo, ['rel' => '910001'] + $t) !== null);
check('db: a resolution ticket is never its work', !TeamRunner::applies($pdo, 'schema', ['ticket' => 'resolution'] + $t));
if ($role) {
    $pdo->prepare("UPDATE team_roster SET acts_level = 'staff', acts_dept = '' WHERE slug = 'schema-guards' AND acts_level = ''")->execute(); $role = TeamRoster::bySlug($pdo, 'schema-guards');
    TeamRunner::run($pdo, $t, 'schema', $role);
    $run = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $t['id'] . " AND step = 'schema' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    check('db: one run, a proposal of Tier 5 naming what it does and its files', is_array($run) && $run['state'] === 'proposed' && str_contains((string) $run['did'], 'Proposed: Tier 5 (it updates rows, deletes rows') && str_contains((string) $run['seen'], '2026-12-02_sb_b.sql'));
    check('db: the proposal changed nothing on the ticket', GaugeTasks::task($pdo, (int) $t['id'])['tier'] === $t['tier']);
    check('db: while it is open, nothing more for this reading', !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, (int) $t['id'])));
    $msg = TeamRunner::accept($pdo, (int) $run['id'], 'A Person');
    check('db: Accept sets Tier 5 on the ticket and says so', str_contains($msg, 'Tier 5') && GaugeTasks::task($pdo, (int) $t['id'])['tier'] === 5);
    $n = (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #" . (int) $t['id'] . " edited: tier % → 5%' AND who LIKE 'A Person (accepting%'")->fetchColumn();
    check('db: the logbook has it as the person\'s, once', $n === 1);
    check('db: accepted: nothing more for this reading', !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, (int) $t['id'])));
    $put(910001, 'schema-bench.zip', json_encode([['2026-12-02_sb_a.sql', []]]));
    check('db: the release\'s migrations read differently: its work again', TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, (int) $t['id'])));
    TeamRunner::run($pdo, GaugeTasks::task($pdo, (int) $t['id']), 'schema', $role);
    $run2 = $pdo->query('SELECT * FROM team_runs WHERE task_id = ' . (int) $t['id'] . " AND step = 'schema' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $msg = TeamRunner::accept($pdo, (int) $run2['id'], 'A Person');
    check('db: a Tier 2 proposal never lowers a Tier 5', str_contains((string) $run2['did'], 'Tier 2 (it only adds)') && str_contains($msg, 'left as it stands') && GaugeTasks::task($pdo, (int) $t['id'])['tier'] === 5);
    // a ticket naming the migration's file, no release
    $put(910002, 'schema-bench-2.zip', json_encode([['2026-12-02_sb_c.sql', ['DROP']], ['2026-12-02_sb_d.sql', []]]));
    $t2 = $mk('', 'Check app/migrations/2026-12-02_sb_d.sql before it runs');
    $s2 = TeamRunner::schemaFor($pdo, $t2);
    check('db: a ticket naming a migration\'s file: found in the release that carried it, only that file judged', $s2 !== null && $s2['release'] === 910002 && $s2['tier'] === 2 && $s2['files'] === ['2026-12-02_sb_d.sql']);
    check('db: a ticket naming a migration no release carried: no work', !TeamRunner::applies($pdo, 'schema', $mk('', 'Check app/migrations/2026-12-02_sb_zz.sql')));
    check('db: a ticket naming nothing: no work', !TeamRunner::applies($pdo, 'schema', $mk()));
    $pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', (int) $t2['id']]);
    check('db: a person\'s ticket is never worked', !TeamRunner::mayWork(GaugeTasks::task($pdo, (int) $t2['id'])));
    $run3 = null; TeamRunner::run($pdo, $mk('910002'), 'schema', $role);
    $run3 = $pdo->query("SELECT * FROM team_runs WHERE step = 'schema' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    TeamRunner::dismiss($pdo, (int) $run3['id'], 'A Person');
    check('db: Dismiss changes nothing on the ticket, and nothing more for this reading', GaugeTasks::task($pdo, (int) $run3['task_id'])['tier'] === null && !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, (int) $run3['task_id'])));
}
$pdo->exec('DROP TABLE release_summaries');
foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'schema-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
