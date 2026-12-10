<?php
// tools/queue-truth-tests/queue_truth_page.php — #609 release 2 (the ticket "Queue truth, part 1, release 2: the page's level
// and flag chips and filters"): the Work queue table's rows carry their level, Late, Stalled and a special request as chips
// (never in the status word); Filters has Priority and the Status values (Under review, Special request, Consolidated); every
// count matches the rows it filters to; the toolbar's Stalled count; the dead tv_cb_wq_row is gone; release 1's
// Design-review minors (the editor's meanings, the special request's helper text, the Due ✎).
//   php queue_truth_page.php <app folder: the live sync-app with the build's app/ over it> <the build's website/js/admin-control.js>
//   (DB_HOST, DB_USERNAME, DB_PASSWORD: a MariaDB the test may create and drop qt_page in)
declare(strict_types=1);
[$app, $js] = [rtrim($argv[1] ?? '', '/'), $argv[2] ?? ''];
if (!is_file("$app/admin/control-console.php") || !is_file($js)) { fwrite(STDERR, "usage: php queue_truth_page.php <app folder> <admin-control.js>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'QueueReview', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
if (!function_exists('tv_icon')) { function tv_icon(string $n, string $c = ''): string { return '<svg class="' . $c . '" data-i="' . $n . '"></svg>'; } }
require_once "$app/admin/control-console.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// the source: what the page draws
$cc = (string) file_get_contents("$app/admin/control-console.php"); $jc = (string) file_get_contents($js);
$ok(!str_contains($cc, 'function tv_cb_wq_row('), 'the dead tv_cb_wq_row is deleted (R11: nothing called it)');
$ok(!str_contains($cc, "\$status['word'] .= ' · '"), 'flags are never added to the status word');
$ok(str_contains($jc, "'<span class=\"wq-chip ' + E(c.k) + '\" title=\"' + E(c.t || c.w) + '\">' + E(c.w) + '</span>'"), 'the table draws each row\'s chips (its words, its detail as the title)');
$ok(str_contains($jc, "hasAttribute('data-wqt-stalled')") && str_contains($jc, "c['status:stalled']"), 'the toolbar\'s Stalled count reads the counts and filters in one tap');
$ok(str_contains($jc, 'wqp-ch wqp-lv') && str_contains($jc, 'class="wqp-help"') && str_contains($jc, 'aria-describedby="wqp-abh-'), 'the priority editor: meanings under their names; the special request\'s helper text outside its label');
$ok(str_contains($cc, '#cb .wqp-pr,#cb .wqp-du{display:flex') && str_contains($cc, 'label small{grid-column:2;font-size:12.5px'), 'the Due ✎ right-aligned as Priority\'s; the meanings at 12.5px (brand.md 4.5:1 with #6b5d49 on #F6F1E4: 5.6:1)');
$ok(!preg_match('/alert\(|confirm\(|prompt\(/', substr($jc, (int) strpos($jc, 'function wqtRow'), 4000)), 'no browser dialogs in the row (R24)');

// the database: a queue with each kind of row
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qt_page'); $pdo->exec('CREATE DATABASE qt_page CHARACTER SET utf8mb4'); $pdo->exec('USE qt_page');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo);
$pdo->exec('ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 900001');   // clear of the ids gauges.json's pickups name on the bench
$mk = function (string $what, array $set = []) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:records', $what, 'a test row', '', 'tester', 1);
    if ($set) { $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?')->execute([...array_values($set), $id]); }
    return $id;
};
$ago = fn (int $s) => gmdate('Y-m-d H:i:s', time() - $s);
$old = fn (int $id, int $s) => $pdo->exec("UPDATE control_gauge_task_moves SET at = '" . $ago($s) . "' WHERE task_id = $id");
$u = $mk('Urgent, set two days ago and quiet', ['level' => 'urgent', 'priority' => 2, 'level_at' => $ago(2 * 86400), 'at' => $ago(2 * 86400), 'owner_at' => $ago(2 * 86400), 'stage_at' => $ago(2 * 86400)]); $old($u, 2 * 86400);
$r = $mk('Routine, a special request', ['level' => 'routine', 'priority' => 4, 'asked_by' => 'Jason']);
$d = $mk('Due yesterday', ['level' => 'due', 'priority' => 3, 'due_on' => gmdate('Y-m-d', time() - 86400)]);
$v = $mk('Under review', ['level' => 'routine', 'priority' => 4]); QueueReview::pause($pdo, [$v], 'the queue review, #618', 'tester');
$m = $mk('Consolidated away', ['level' => 'urgent', 'priority' => 2]); QueueReview::consolidate($pdo, $m, $d, 'tester');

$rowOf = function (int $id) use ($pdo): array { foreach (tv_cb_wq_sections($pdo) as $sec => $rows) foreach ($rows as $x) if ($x['id'] === $id) return [$sec, $x]; return ['', []]; };
[, $ru] = $rowOf($u); $ck = array_column($ru['chips'], 'k');
$ok($ck === ['urgent', 'late', 'stalled'], 'an Urgent ticket set two days ago and quiet: chips Urgent, Late, Stalled, in that order (' . implode(', ', $ck) . ')');
$ok($ru['status']['word'] === 'Waiting on its scope' && $rowOf($u)[0] === 'backlog', 'quiet and unscoped: Waiting on its scope, in Backlog ("' . $ru['status']['word'] . '")');
$ok(!str_contains($ru['status']['word'], 'Late') && !str_contains($ru['status']['word'], 'Stalled'), 'its status word carries no flag ("' . $ru['status']['word'] . '")');
$ok(str_starts_with($ru['sub'], 'Late: ') && str_contains($ru['sub'], 'Stalled: no activity for'), 'the sub-line gives the flags\' detail (a phone has no title): "' . $ru['sub'] . '"');
$ok(!preg_match('/^(Critical|Urgent|Due|Routine)\b/', $ru['sub']), 'the level isn\'t repeated in the sub-line');
[, $rr] = $rowOf($r); $ask = array_values(array_filter($rr['chips'], fn ($c) => $c['k'] === 'ask'));
$ok($ask && $ask[0]['w'] === 'Asked by Jason' && str_contains($ask[0]['t'], 'special request of Jason'), 'a special request shows on the row: "Asked by Jason"');
[, $rd] = $rowOf($d); $ok(in_array('late', array_column($rd['chips'], 'k'), true) && ($rd['chips'][0]['w'] ?? '') === 'Due', 'Due past its date: Due and Late');
[, $rv] = $rowOf($v); $ok($rv['status']['word'] === 'Under review' && $rv['_state'] === 'review', 'Under review shows as its status');
$ok(str_starts_with($rv['sub'], 'Paused for the queue review, #618: ') && !str_contains($rv['sub'], 'scope'), 'its sub-line says what the review waits on, never its scope (Design review): "' . $rv['sub'] . '"');
[$sm, $rm] = $rowOf($m); $ok($sm === 'done' && $rm['status']['word'] === 'Consolidated into #' . $d && $rm['chips'] === [] && $rm['sub'] === '', 'a consolidated ticket: in Done and withdrawn, "Consolidated into #' . $d . '", once (no sub-line repeating it), no chips');
$pdo->exec("UPDATE control_gauge_tasks SET retired_at = UTC_TIMESTAMP() WHERE id = $m");
[$sx] = $rowOf($m); $ok($sx === '', 'a retired ticket (History) is in no list');
$pdo->exec("UPDATE control_gauge_tasks SET retired_at = NULL WHERE id = $m");

// the counts match the rows
$c = tv_cb_wq_list($pdo, ['sec' => 'counts'])[2];
$rows = function (array $in) use ($pdo): array { $n = 0; foreach (array_keys(TV_WQ_SECTIONS) as $s) $n += count(tv_cb_wq_list($pdo, $in + ['sec' => $s])[0]); return [$n]; };
foreach (['level:urgent', 'level:due', 'level:routine', 'level:critical', 'status:late', 'status:stalled', 'status:review', 'status:ask', 'status:merged'] as $k) {
    [$g, $val] = explode(':', $k); [$n] = $rows([$g => $val]);
    $ok($n === (int) ($c[$k] ?? -1), "Filters $k: its count ($c[$k]) is the rows it shows ($n)");
}
$ok((int) $c['level:urgent'] === 1 && (int) $c['status:merged'] === 1 && (int) $c['status:review'] === 1 && (int) $c['status:ask'] === 1 && (int) $c['status:stalled'] === 1, 'the counts: 1 Urgent open (the consolidated one is closed), 1 Consolidated, 1 Under review, 1 special request, 1 stalled');
$ok((int) $c['_total'] === 4 && (int) $c['_match'] === 4, 'N of M tickets: the four open ones');
$c2 = tv_cb_wq_list($pdo, ['sec' => 'counts', 'status' => 'stalled'])[2];
$ok((int) $c2['_match'] === 1 && (int) $c2['status:stalled'] === 1, 'Stalled picked: 1 of 4, its own count unchanged');
[$top] = tv_cb_wq_tables($pdo, '');
$ok(str_contains($top, 'data-wqt-stalled title=') && str_contains($top, 'aria-pressed="false"') && str_contains($top, '<b data-wq-nst>1</b> stalled'), 'the toolbar shows "1 stalled" as a button');
$fl = array_column(array_map(fn ($g) => [$g[0], $g], json_decode(html_entity_decode((string) (preg_match('/data-wq-filters="([^"]*)"/', tv_cb_wq_tables($pdo, '')[1], $mm) ? $mm[1] : ''), ENT_QUOTES), true) ?: []), 1, 0);
$ok(isset($fl['level']) && array_column($fl['level'][2], 1) === ['Critical', 'Urgent', 'Due', 'Routine'] && in_array('Consolidated', array_column($fl['status'][2], 1), true), 'Filters: Priority (Critical, Urgent, Due, Routine) and Status with Under review, Special request, Consolidated');
$pdo->exec('DROP DATABASE qt_page');
exit($f ? 1 : 0);
