<?php
// tools/queue-table-tests/groups.php: the Work queue's phase groups and sorting (#370; decisions/0182).
// Groups: needs, planning, building, implementation, confirmation, stuck, done (done last). Completed and withdrawn tickets
// leave the working list for Done; every group returns a count (Done included); every sortable column sorts asc and desc
// (stable); a bad sort key is ignored; the page's fold summaries carry their counts and the script's headers sort.
//   php groups.php <bench root /tmp/qd-<pid>> <live sync-app> <live sync-storage>   (run tools/queue-dispatch-tests/dispatch.php first)
declare(strict_types=1);
[$S, $app, $web] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/'), rtrim($argv[3] ?? '', '/')];
if (!is_file("$S/app/lib/GaugeTasks.php") || !is_file("$app/admin/control-console.php") || !is_file("$web/js/admin-control.js")) { fwrite(STDERR, "usage: php groups.php <bench root> <live sync-app> <live sync-storage>\n"); exit(2); }
exec('cp -r ' . escapeshellarg("$app") . '/. ' . escapeshellarg("$S/app"));
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; require "$S/app/lib/TicketIntake.php";
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = [];
require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo = Database::connection(); require_once "$S/app/lib/QueueDispatch.php";
$mk = function (string $what, array $set = []) use ($pdo) {
    $id = GaugeTasks::add($pdo, 'area:issues', $what, 'groups test', 'groups test', 'Jason', 7);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET $k = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
$stg = array_keys(GaugeTasks::STAGES['work']);
$p = $mk('Zeta planning', ['stage' => $stg[0]]); $b = $mk('Alpha building', ['stage' => $stg[1]]);
$i = $mk('Mid implementation', ['stage' => $stg[2]]); $c = $mk('Beta confirmation', ['stage' => $stg[3]]);
$h = $mk('Held thing', ['stage' => GaugeTasks::HOLD]);
$f = GaugeTasks::add($pdo, 'area:decisions', 'Rule on a thing', 'x', 'test', 'Jason', 7, '', 'resolution'); $pdo->exec("UPDATE control_gauge_tasks SET stage = 'waiting' WHERE id = $f");
$d = $mk('Finished work', ['state' => 'done', 'done_how' => 'shipped']); $w = $mk('Withdrawn work', ['state' => 'withdrawn', 'done_how' => 'no']);

$keys = array_keys(TV_WQ_SECTIONS);
$t('groups are needs, planning, building, implementation, confirmation, stuck, done (done last)', $keys === ['needs', 'planning', 'building', 'implementation', 'confirmation', 'stuck', 'done']);
$secs = tv_cb_wq_sections($pdo); $where = function (int $id) use ($secs) { foreach ($secs as $k => $rows) foreach ($rows as $r) if ($r['id'] === $id) return $k; return ''; };
$t('sections follow the groups', array_keys($secs) === $keys);
foreach (['planning' => $p, 'building' => $b, 'implementation' => $i, 'confirmation' => $c, 'stuck' => $h, 'needs' => $f, 'done' => $d] as $g => $id) $t("#$id sits in $g", $where($id) === $g);
$t('a withdrawn ticket is in Done', $where($w) === 'done');
$work = 0; foreach ($secs as $k => $rows) if ($k !== 'done') foreach ($rows as $r) if (in_array($r['_state'], ['done', 'withdrawn'], true)) $work++;
$t('no closed ticket stays in a working group', $work === 0);
$cnt = tv_cb_wq_list($pdo, ['sec' => 'counts'])[2];
$t('every group returns a count, Done included', !array_diff($keys, array_keys($cnt)) && $cnt['done'] >= 2 && $cnt['planning'] >= 1);
$t('the match total leaves Done out', $cnt['_total'] === array_sum(array_map('count', array_diff_key($secs, ['done' => 1]))));
// sorting
foreach (['id', 'title', 'stage', 'role', 'area', 'age'] as $k) {
    foreach (['asc', 'desc'] as $dir) {
        $rows = tv_cb_wq_list($pdo, ['sec' => 'planning', 'sort' => $k, 'dir' => $dir])[0]; $v = array_map(fn ($r) => $r['sort'][$k], $rows); $s = $v; $dir === 'asc' ? sort($s) : rsort($s);
        $t("planning sorts by $k $dir", count($rows) >= 1 && $v === $s);
    }
}
$a = array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'id', 'dir' => 'asc'])[0], 'id'); $z = array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'id', 'dir' => 'desc'])[0], 'id');
$t('Done sorts too, desc the reverse of asc', $a && $a === array_reverse($z));
$base = array_column(tv_cb_wq_list($pdo, ['sec' => 'done'])[0], 'id');
$t('a bad sort key is ignored (default order)', array_column(tv_cb_wq_list($pdo, ['sec' => 'done', 'sort' => 'DROP TABLE', 'dir' => 'sideways'])[0], 'id') === $base);
// the page and the script
[$top, $page] = tv_cb_wq_tables($pdo, '');
foreach ($keys as $k) $t("fold $k with its count", preg_match('/data-wq-sec="' . $k . '".*?data-wq-sn="' . $k . '"[^>]*>\d+</s', $page) === 1);
$js = file_get_contents("$web/js/admin-control.js");
$t('script: headers are sort buttons with aria-sort, a sort select for cards, sort sent to the server, a count per group', str_contains($js, 'aria-sort') && str_contains($js, 'data-wqt-sort') && str_contains($js, 'data-wqt-sort-sel') && str_contains($js, 'q.sort = so.k') && str_contains($js, 'wqtCounts'));
$t('script: every group has an empty message', (bool) array_filter([1], fn () => preg_match('/WQ_EMPTY = \{[^}]*needs:[^}]*planning:[^}]*building:[^}]*implementation:[^}]*confirmation:[^}]*stuck:[^}]*done:/s', $js)));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
