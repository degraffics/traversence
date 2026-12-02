<?php
// tools/team-tests/team-release-watch-db.php — the Staging & Release Workers' release-watch step (agent 02), ON STAGING ONLY.
// Its rule entry as approved, its rule on release rows held in memory, and its reading against the database with its own
// tickets on gauge area:rw-test, withdrawn at the end. It writes no release row, never switches the runner, never touches the
// ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-release-watch-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule entry stays as the Founder approved it (a difference is a new press)
$rd = TeamRunner::ruleData();
check('rule: release-watch entry as approved', ($rd['steps']['release-watch'] ?? null) === ['staging-release', 'team.release-watch', ['min' => 'staff', 'depts' => []]]);
check('rule: proposes at every ceiling', array_values(array_unique(array_values(TeamRunner::STEP_AT['release-watch']))) === ['propose']
    && array_keys(TeamRunner::STEP_AT['release-watch']) === array_keys(TeamRunner::CEILINGS));
check('rule: costs $0', (TeamRunner::STEP_COST_MICROS['release-watch'] ?? -1) === 0);
check('rule: code only, no paid AI', !isset(TeamRunner::STEP_AI['release-watch']) && TeamRunner::route('release-watch', true) === 'code');
check('rule: the agents\' API stays off', TeamRunner::AGENTS_API_LIVE === false);
check('built: named in BUILT', TeamRunner::built('release-watch'));

// its rule, without the database
$now = time(); $old = gmdate('Y-m-d H:i:s', $now - 3 * 3600); $fresh = gmdate('Y-m-d H:i:s', $now - 60);
$ck = fn (array $items): string => json_encode(['items' => $items]);
$base = ['id' => 7, 'zip_name' => 'rw-test.zip', 'state' => 'checking', 'live_at' => null, 'updated_at' => $old];
$bad = $ck([['Zip check', true], ['Before and after (advocates)', false]]);
$w = TeamRunner::releaseFrom(['checks' => $bad] + $base, $now);
check('a failed check on staging → Withdraw', ($w['next'] ?? '') === 'withdraw' && str_contains((string) ($w['why'] ?? ''), 'Before and after'));
check('it carries the release and its state', ($w['release'] ?? 0) === 7 && ($w['seen_at'] ?? '') === $old && ($w['zip'] ?? '') === 'rw-test.zip');
$w = TeamRunner::releaseFrom(['checks' => $bad, 'live_at' => $old] + $base, $now);
check('failed after reaching live → Roll back', ($w['next'] ?? '') === 'rollback');
$w = TeamRunner::releaseFrom(['checks' => $ck([['Zip check', true], ['Before and after (advocates)', null]])] + $base, $now);
check('a look unfinished for hours → Send again', ($w['next'] ?? '') === 'resend');
check('a look still going → nothing', TeamRunner::releaseFrom(['checks' => $ck([['Before and after (advocates)', null]]), 'updated_at' => $fresh] + $base, $now) === null);
check('every check passed → nothing', TeamRunner::releaseFrom(['checks' => $ck([['Zip check', true], ['Before and after (advocates)', true]])] + $base, $now) === null);
check('rolled back already → nothing', TeamRunner::releaseFrom(['checks' => $bad, 'state' => 'rolled_back'] + $base, $now) === null);
check('no checks recorded → nothing', TeamRunner::releaseFrom(['checks' => ''] + $base, $now) === null);
check('unreadable checks → nothing', TeamRunner::releaseFrom(['checks' => '{not json'] + $base, $now) === null);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'rw-tests'; $made = [];

$tk = GaugeTasks::add($pdo, 'area:rw-test', 'RW test ticket ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $tk;
$t = GaugeTasks::task($pdo, $tk);
check('db: a ticket naming no release has no work', !TeamRunner::applies($pdo, 'release-watch', ['rel' => ''] + $t));
check('db: a release that isn\'t there has no work (by name)', TeamRunner::releaseFor($pdo, ['rel' => 'no-such-release-' . uniqid() . '.zip'] + $t) === null);
check('db: a release that isn\'t there has no work (by id)', !TeamRunner::applies($pdo, 'release-watch', ['rel' => '999999999'] + $t));
check('db: a resolution ticket is never its work', !TeamRunner::applies($pdo, 'release-watch', ['rel' => '999999999', 'ticket' => 'resolution'] + $t));

// a person's ticket is never worked, whatever its release
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $tk]);
check('db: mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $tk)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$tk]);

// its role takes the step only through Permissions
$role = TeamRoster::bySlug($pdo, 'staging-release');
if ($role) {
    [$ok] = TeamRoster::can($role, 'team.release-watch', ['min' => 'staff', 'depts' => []]);
    check('db: its role is asked through Access (' . TeamRoster::actsAs($role) . ')', is_bool($ok));
    check('db: it\'s listed as a built step of its role', in_array('release-watch', TeamRoster::steps('staging-release'), true));
} else echo "SKIP: no staging-release role on this roster\n";

// accepting something that isn't a proposal is refused
$threw = false; try { TeamRunner::accept($pdo, 0, $who); } catch (RuntimeException $x) { $threw = true; }
check('db: accept refuses a run that isn\'t a proposal', $threw);

// the whole step, end to end, ON A BENCH ONLY (TV_BENCH=1: it writes summary rows, which staging's test never does). As on
// staging: NO site_releases table at all (it is never copied there, decisions/0165), only release_summaries, live's read-only
// summary (Releases::summarize) as the nightly copy leaves it. One proposal, once per release state; Accept records the
// choice and changes neither the summary nor the ticket (the release line, 2026-12-02; the fix of agent 02's inert step)
if (getenv('TV_BENCH') === '1' && $role) {
    $pdo->exec('DROP TABLE IF EXISTS site_releases');
    $pdo->exec('DROP TABLE IF EXISTS release_summaries');
    $tk2 = GaugeTasks::add($pdo, 'area:rw-test', 'RW bench ticket ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $tk2;
    $zip = 'rw-bench-' . uniqid() . '.zip';
    $pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute([$zip, $tk2]);
    $t2 = GaugeTasks::task($pdo, $tk2);
    $threw = false; try { $a = TeamRunner::applies($pdo, 'release-watch', $t2); } catch (Throwable $x) { $threw = true; $a = true; }
    check('bench: no site_releases and no summary table: no work, nothing thrown', !$threw && !$a);
    $pdo->exec("CREATE TABLE release_summaries (id INT UNSIGNED NOT NULL PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '',
        checks TEXT NULL, migrations TEXT NULL, live_at DATETIME NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    check('bench: an empty summary: no work', !TeamRunner::applies($pdo, 'release-watch', $t2));
    $rid0 = 900000 + random_int(1, 90000);
    $put = fn (int $id, string $z, array $items, string $ago) => $pdo->prepare("REPLACE INTO release_summaries (id, zip_name, state, checks, updated_at) VALUES (?, ?, 'staged', ?, UTC_TIMESTAMP() - INTERVAL $ago)")->execute([$id, $z, json_encode(['items' => $items])]);
    $put($rid0, $zip, [['Zip check', true], ['Before and after (advocates)', false]], '3 HOUR');
    $rowOf = fn () => $pdo->query('SELECT state, checks, updated_at FROM release_summaries WHERE id = ' . $rid0)->fetch(PDO::FETCH_ASSOC); $rel0 = $rowOf();
    check('bench: with no site_releases table, a Work ticket whose release failed a check on staging is its work', TeamRunner::applies($pdo, 'release-watch', $t2));
    check('bench: the ticket may name the zip without ".zip"', TeamRunner::releaseFor($pdo, ['rel' => substr($zip, 0, -4)] + $t2) !== null);
    check('bench: or the release\'s number', TeamRunner::releaseFor($pdo, ['rel' => (string) $rid0] + $t2) !== null);
    $said = TeamRunner::run($pdo, $t2, 'release-watch', $role);
    $run = $pdo->query("SELECT * FROM team_runs WHERE task_id = $tk2 AND step = 'release-watch' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    check('bench: one run, a proposal to Withdraw, naming the release and its failed check', is_array($run) && $run['state'] === 'proposed' && str_contains((string) $run['did'], 'Proposed: Withdraw ' . $zip) && str_contains((string) $run['did'], 'Before and after'));
    check('bench: while it is open, and after, nothing more for this release as it stands', !TeamRunner::applies($pdo, 'release-watch', GaugeTasks::task($pdo, $tk2)));
    $msg = TeamRunner::accept($pdo, (int) $run['id'], 'A Person');
    check('bench: Accept says where the person does it, the real Releases page', str_contains($msg, 'Withdraw ' . $zip) && str_contains($msg, '/admin/config/releases'));
    check('bench: Accept changed neither the summary nor the ticket\'s stage', $rowOf() == $rel0 && GaugeTasks::task($pdo, $tk2)['stage'] === $t2['stage']);
    check('bench: accepted, still nothing more until the release changes', !TeamRunner::applies($pdo, 'release-watch', GaugeTasks::task($pdo, $tk2)));
    $pdo->exec('UPDATE release_summaries SET updated_at = UTC_TIMESTAMP() WHERE id = ' . $rid0);
    check('bench: the release changed: it is its work again', TeamRunner::applies($pdo, 'release-watch', GaugeTasks::task($pdo, $tk2)));
    $n = (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%proposal to withdraw release " . $zip . " accepted%'")->fetchColumn();
    check('bench: the logbook has the person\'s choice, once', $n === 1);

    // the summary's own clock: a look still open in the copy is stuck only if the copy itself shows an hour went by
    $pdo->exec('DELETE FROM release_summaries');
    $zip3 = 'rw-bench-open-' . uniqid() . '.zip';
    $tk3 = GaugeTasks::add($pdo, 'area:rw-test', 'RW bench ticket ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $tk3;
    $pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute([$zip3, $tk3]);
    $t3 = GaugeTasks::task($pdo, $tk3);
    $put($rid0 + 1, $zip3, [['Zip check', true], ['Before and after (advocates)', null]], '9 HOUR');
    check('bench: a look open in a copy made as it began is not called stuck, however old the copy', TeamRunner::releaseFor($pdo, $t3) === null);
    $put($rid0 + 2, 'rw-bench-later.zip', [['Zip check', true]], '7 HOUR');
    $w3 = TeamRunner::releaseFor($pdo, $t3);
    check('bench: the copy shows two hours went by with the look open: Send again', ($w3['next'] ?? '') === 'resend');
    $pdo->exec('DROP TABLE release_summaries');   // the bench's own table
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'rw-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
