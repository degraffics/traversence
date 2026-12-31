<?php
// tools/queue-table-tests/groups.php: the Work queue's phase groups and sorting (#370), run against the live mirror's code:
// seven groups (needs, planning, building, implementation, confirmation, stuck, done), a closed ticket leaves the working
// list into Done, every group has a count, every column sorts asc/desc, a bad sort key is ignored. Own database qd_groups.
//   php groups.php <live sync-app>     (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD: a bench login)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php groups.php <live sync-app>', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php groups.php <live sync-app>\n"); exit(2); }
$S = sys_get_temp_dir() . '/qg-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
$root = new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';charset=utf8mb4', getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS qd_groups'); $root->exec('CREATE DATABASE qd_groups CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_groups');
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
DocsRepo::$fake = fn ($m, $url, $json) => str_ends_with($url, '/releases/checkouts.json') ? [200, '{"claims":[]}'] : [404, '{"message":"Not Found"}'];
$pdo = Database::connection();
require_once "$S/app/lib/GaugeTasks.php"; require_once "$S/app/lib/TicketIntake.php"; require_once "$S/app/lib/QueueDispatch.php";
TicketIntake::ensure($pdo); GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN lane VARCHAR(40) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$mk = function (string $what, array $set = []) use ($pdo) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, 'groups test', 'groups test', 'Jason', 7);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET $k = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
$ago = fn (int $d) => gmdate('Y-m-d H:i:s', time() - $d * 86400);
$p = $mk('Zeta planning', ['stage' => 'planning', 'stage_at' => $ago(1)]);
$b = $mk('Alpha building', ['stage' => 'building', 'stage_at' => $ago(3), 'due_on' => gmdate('Y-m-d', time() + 5 * 86400)]);
$i = $mk('Mid implementing', ['stage' => 'implementation', 'stage_at' => $ago(2), 'due_on' => gmdate('Y-m-d', time() + 2 * 86400)]);
$p2 = $mk('Alpha planning two', ['stage' => 'planning', 'stage_at' => $ago(6), 'due_on' => gmdate('Y-m-d', time() + 9 * 86400)]);
$b2 = $mk('Zulu building two', ['stage' => 'building', 'stage_at' => $ago(1)]);
$h = $mk('Parked one', ['stage' => GaugeTasks::HOLD]);
$d = $mk('Finished one', ['cleared_at' => $ago(1), 'done_how' => 'Done: live']);
$d2 = $mk('Withdrawn one', ['undone_at' => $ago(5), 'done_how' => 'Withdrawn: test']);
$f = GaugeTasks::add($pdo, 'area:decisions', 'Rule on pricing', 'pricing', 'test', 'Jason', 7, '', 'resolution'); $pdo->exec("UPDATE control_gauge_tasks SET stage = 'waiting' WHERE id = $f");

$keys = ['needs', 'planning', 'building', 'implementation', 'confirmation', 'stuck', 'done'];
$secs = tv_cb_wq_sections($pdo);
$ids = fn (string $s) => array_map(fn ($r) => $r['id'], $secs[$s] ?? []);
$t('groups: needs, planning, building, implementation, confirmation, stuck, done (done last)', array_keys($secs) === $keys && array_keys(TV_WQ_SECTIONS) === $keys);
$t('each stage lands in its own group', in_array($p, $ids('planning'), true) && in_array($p2, $ids('planning'), true) && in_array($b2, $ids('building'), true) && in_array($b, $ids('building'), true) && in_array($i, $ids('implementation'), true));   // a confirmation ticket with its release live is closed by the queue itself, so it is not seeded here
$t('a parked ticket is Stuck; a Tier 5 ruling waiting is Needs Founder', in_array($h, $ids('stuck'), true) && in_array($f, $ids('needs'), true));
$t('completed and withdrawn tickets are in Done and in no working group', in_array($d, $ids('done'), true) && in_array($d2, $ids('done'), true) && !array_intersect([$d, $d2], array_merge(...array_map($ids, array_diff($keys, ['done'])))));
$t('Done is newest-closed first', array_search($d, $ids('done'), true) < array_search($d2, $ids('done'), true));
$cnt = tv_cb_wq_list($pdo, ['sec' => 'counts'])[2];
$t('sec=counts returns a count for every group, done included', !array_diff($keys, array_keys($cnt)) && $cnt['done'] >= 2 && $cnt['planning'] >= 2 && $cnt['stuck'] >= 1 && $cnt['needs'] >= 1);
$t('a group\'s count equals its rows', array_sum(array_map(fn ($k) => $cnt[$k] === count($secs[$k]) ? 0 : 1, $keys)) === 0);
$t('the working total leaves Done out', $cnt['_total'] === array_sum(array_map('count', array_diff_key($secs, ['done' => 1]))));
$cols = ['id', 'title', 'stage', 'role', 'area', 'age', 'due'];
// every column sorts asc and desc, on a group holding every working ticket of the same stage: use the confirmation/planning rows together via each group; here the sort's order is checked on the sort values themselves
$all = []; foreach (['planning', 'building', 'implementation', 'confirmation'] as $k) foreach ($secs[$k] as $r) $all[] = $r;
foreach ($cols as $col) {
    // put all rows in one group's list by moving them to planning for the test: list a group and compare with its own sort values
    foreach (['planning', 'building', 'implementation', 'confirmation', 'stuck', 'done'] as $k) {
        $a = tv_cb_wq_list($pdo, ['sec' => $k, 'sort' => $col, 'dir' => 'asc'])[0]; $z = tv_cb_wq_list($pdo, ['sec' => $k, 'sort' => $col, 'dir' => 'desc'])[0];
        $va = array_map(fn ($r) => $r['sort'][$col], $a); $vz = array_map(fn ($r) => $r['sort'][$col], $z);
        $sa = $va; sort($sa); $sz = $vz; rsort($sz);
        if ($va !== $sa || $vz !== $sz || count($a) !== count($secs[$k])) { $t("$col sorts asc/desc in $k", false); continue 2; }
    }
    $t("$col sorts asc/desc in every group", true);
}
$mix = tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'title', 'dir' => 'asc'])[0];
$t('title ascending is alphabetical (Finished before Withdrawn), descending reverses', array_column($mix, 'id') === [$d, $d2] && array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'title', 'dir' => 'desc'])[0], 'id') === [$d2, $d]);
$t('a bad sort key is ignored: the default order', array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'nope; DROP', 'dir' => 'desc'])[0], 'id') === array_column($secs['done'], 'id'));
$t('a bad direction means ascending', array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'title', 'dir' => 'sideways'])[0], 'id') === [$d, $d2]);
$t('search still applies to a group', array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'q' => 'withdrawn'])[0], 'id') === [$d2]);
$js = (string) @file_get_contents(is_file("$app/../sync-storage/js/admin-control.js") ? "$app/../sync-storage/js/admin-control.js" : '/dev/null');
$t('the page script sends sort/dir and marks headers aria-sort', $js !== '' && str_contains($js, 'aria-sort') && str_contains($js, 'dir'));
$root->exec('DROP DATABASE IF EXISTS qd_groups');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
