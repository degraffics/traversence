<?php
// tools/queue-review-tests/queue_review_db.php — ticket #618 (item 10: one organized queue) on a real MariaDB: the live app with
// this build's files over it.
//   php queue_review_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The migration twice; Under review pauses only what isn't exempt (a release in flight, a Resolution waiting for Jason,
// Critical, the live draft loop); a paused ticket isn't dispatched or drained, and shows as Under review; Consolidated into #N
// closes the old ticket and keeps its History; Undo of each; retire when the new ticket is done (hidden, never deleted); the moves.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/QueueReview.php")) { fwrite(STDERR, "usage: php queue_review_db.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'PmCommand', 'DraftCheck'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qr_test'); $pdo->exec('CREATE DATABASE qr_test CHARACTER SET utf8mb4'); $pdo->exec('USE qr_test');
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
// the migration, twice, before anything reads the columns
$sql = (string) file_get_contents("$app/migrations/2026-12-10_queue_review.sql");
$stmts = array_filter(array_map('trim', explode(';', preg_replace('/--[^\n]*/', '', $sql))));
foreach ([1, 2] as $_) foreach ($stmts as $s) $pdo->exec($s);
$cols = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
$ok(!array_diff(['review_at', 'review_why', 'merged_into', 'merged_at', 'retired_at'], $cols), 'the migration, run twice: its five columns, once each');
$rows0 = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();

$mk = function (string $what, array $set = []) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); }
    return $id;
};
$plain = $mk('A plain planning ticket');
$rel = $mk('Has a release', ['stage' => 'building', 'rel' => 'x.zip']);
$impl = $mk('At Implementation', ['stage' => 'implementation']);
$res = $mk('A Resolution for Jason', ['ticket' => 'resolution', 'stage' => 'waiting']);
$crit = $mk('Site down', ['level' => 'critical', 'priority' => 1]);
$out = $mk('A draft out');   $pdo->prepare("INSERT INTO ai_batches (ticket, status, created_at) VALUES (?, 'sent', UTC_TIMESTAMP())")->execute([$out]);
$rev = $mk('Waiting for the CEO');  QueueDispatch::record($pdo, $rev, 'PM', 'decision', DraftCheck::PREFIX . 'pass: all checks');
$plan = $mk('Planned with files', ['in_scope' => 'app/lib/X.php']); QueueDispatch::record($pdo, $plan, 'PM', 'decision', DraftCheck::PLAN . 'scope app/lib/X.php');
$done = $mk('Reviewed already');  QueueDispatch::record($pdo, $done, 'PM', 'decision', DraftCheck::PREFIX . 'pass: ok'); QueueDispatch::record($pdo, $done, 'CEO', 'decision', DraftCheck::REVIEW . 'returned: no');

$p = QueueReview::pause($pdo, [$plain, $rel, $impl, $res, $crit, $out, $rev, $plan, $done, 99999], 'the queue review, #618', 'Builder (test)');
$ok($p['paused'] === [$plain, $done], 'paused: only the plain ticket and the one whose draft was already reviewed (' . json_encode($p['paused']) . ')');
$ok(($p['exempt'][$rel] ?? '') === 'a release in flight' && ($p['exempt'][$impl] ?? '') === 'a release in flight', 'a release in flight keeps running (named, or at Implementation)');
$ok(($p['exempt'][$res] ?? '') === 'a Resolution waiting for Jason' && ($p['exempt'][$crit] ?? '') === 'Critical', 'a Resolution waiting for Jason, and Critical, keep running');
$ok(str_contains($p['exempt'][$out] ?? '', 'a draft out') && str_contains($p['exempt'][$rev] ?? '', 'CEO\'s review') && str_contains($p['exempt'][$plan] ?? '', 'planned with its files'), 'the live draft loop keeps running: a draft out, waiting for the CEO, planned with files');
$ok(($p['skipped'][99999] ?? '') === 'no such ticket', 'a ticket that isn\'t there is named, not an error');
$again = QueueReview::pause($pdo, [$plain], 'again', 'Builder (test)'); $ok($again['skipped'][$plain] === 'already under review', 'pausing twice: once');
$e = ''; try { QueueReview::pause($pdo, [$plain], ' ', 'x'); } catch (RuntimeException $x) { $e = $x->getMessage(); } $ok($e !== '', 'a pause needs its reason');

$q = []; foreach (GaugeTasks::queue($pdo) as $t) $q[(int) $t['id']] = $t;
$ok($q[$plain]['state'] === 'review' && $q[$rel]['state'] === 'fixing' && $q[$out]['state'] !== 'review', 'the queue: Under review is a state; exempt ones keep theirs');
$ok((GaugeTasks::counts(array_values($q))['review'] ?? -1) === 2, 'the counts carry Under review');
$own0 = (string) $pdo->query("SELECT CONCAT(owner, '|', stage) FROM control_gauge_tasks WHERE id = $plain")->fetchColumn();
$d = QueueDispatch::dispatch($pdo, $plain, 'tester');
$ok($d['state'] === 'review' && str_contains($d['message'], 'under review'), 'a paused ticket isn\'t dispatched (it says why)');
$own = (string) $pdo->query("SELECT CONCAT(owner, '|', stage) FROM control_gauge_tasks WHERE id = $plain")->fetchColumn(); $ok($own === $own0, 'and nothing about it moved (owner, stage)');
$pdo->exec("UPDATE control_gauge_tasks SET level = 'critical' WHERE id = $done");
$ok(!QueueReview::paused(GaugeTasks::task($pdo, $done)), 'a paused ticket that becomes Critical runs (paused reads the row now)');
$pdo->exec("UPDATE control_gauge_tasks SET level = 'routine' WHERE id = $done");
$ok(QueueReview::resume($pdo, $done, 'tester', 'not needed') === 'Back from review.' && GaugeTasks::task($pdo, $done)['review_at'] === null, 'Undo of the pause: back to work');

// Consolidated into #N
$new = $mk('One consolidated ticket'); $old2 = $mk('A like action');
$e = ''; try { QueueReview::consolidate($pdo, $rel, $new, 'x'); } catch (RuntimeException $x) { $e = $x->getMessage(); } $ok(str_contains($e, 'release in flight'), 'a ticket with a release in flight isn\'t consolidated');
$e = ''; try { QueueReview::consolidate($pdo, $new, $new, 'x'); } catch (RuntimeException $x) { $e = $x->getMessage(); } $ok($e !== '', 'never into itself');
$ok(QueueReview::consolidate($pdo, $plain, $new, 'Builder (test)') === 'Consolidated into #' . $new . '.', 'consolidated (a paused one)');
QueueReview::consolidate($pdo, $old2, $new, 'Builder (test)');
$e = ''; try { QueueReview::consolidate($pdo, $new, $plain, 'x'); } catch (RuntimeException $x) { $e = $x->getMessage(); } $ok($e !== '', 'never into a ticket that is itself consolidated or closed');
$r = GaugeTasks::task($pdo, $plain);
$ok((int) $r['merged_into'] === $new && $r['undone_at'] !== null && $r['review_at'] === null && $r['done_how'] === 'Consolidated into #' . $new, 'the old ticket reads "Consolidated into #N", closed, no longer under review');
$q = []; foreach (GaugeTasks::queue($pdo) as $t) $q[(int) $t['id']] = $t;
$ok($q[$plain]['state'] === 'withdrawn' && $q[$new]['state'] !== 'withdrawn', 'it leaves the active queue (closed); the new ticket stays');
$h = array_column(GaugeTasks::history($pdo, $plain), 'what'); $ok((bool) preg_grep('/under review/', $h) && (bool) preg_grep('/consolidated into #' . $new . '/', $h), 'its History is kept: under review, then consolidated');
$ok((bool) preg_grep('/replaces #' . $plain . '/', array_column(GaugeTasks::history($pdo, $new), 'what')), 'the new ticket\'s History names what it replaces');
$ok(QueueReview::unconsolidate($pdo, $old2, 'tester') === 'Back open.' && GaugeTasks::task($pdo, $old2)['undone_at'] === null, 'Undo of consolidate: back open');
QueueReview::consolidate($pdo, $old2, $new, 'Builder (test)');

// Retire when the new ticket is done
$ok(QueueReview::retireDone($pdo) === 0, 'nothing retires while the new ticket is open');
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = 'Done' WHERE id = $new");
$ids = array_map(fn ($t) => (int) $t['id'], GaugeTasks::queue($pdo));
$ok(!in_array($plain, $ids, true) && !in_array($old2, $ids, true) && in_array($new, $ids, true), 'the new ticket done: its old tickets retire at once, in no list');
$r = GaugeTasks::task($pdo, $plain); $ok($r !== null && $r['retired_at'] !== null && count(GaugeTasks::history($pdo, $plain)) >= 3, 'retired, never deleted: the row and its History are kept');
$e = ''; try { QueueReview::unconsolidate($pdo, $plain, 'x'); } catch (RuntimeException $x) { $e = $x->getMessage(); } $ok(str_contains($e, 'unretire'), 'a retired one is unretired first');
$ok(QueueReview::unretire($pdo, $old2, 'tester') === 'Back open.', 'Undo of retire: back open');
$q = []; foreach (GaugeTasks::queue($pdo) as $t) $q[(int) $t['id']] = $t;
$ok(isset($q[$old2]) && !in_array($q[$old2]['state'], ['done', 'withdrawn'], true) && GaugeTasks::task($pdo, $old2)['merged_into'] === null, 'and it stays in the active queue (no longer consolidated, so not retired again)');
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = NULL WHERE id = $new");

// the moves (queue.py → releases/queue-moves.json → GaugeTasks::fromGit)
$a = $mk('Move target A'); $b = $mk('Move target B'); $c = $mk('Move into');
$mv = ['moves' => [
    ['n' => 1, 'session' => 'Builder (test)', 'id' => $a, 'review' => 'the queue review, #618'],
    ['n' => 2, 'session' => 'Builder (test)', 'id' => $b, 'consolidate' => $c],
    ['n' => 3, 'session' => 'Builder (test)', 'id' => $a, 'unreview' => 'reviewed: keep'],
    ['n' => 4, 'session' => 'PM task call (9-1)', 'id' => $a, 'consolidate' => $c],
    ['n' => 5, 'session' => 'Builder (test)', 'id' => $b, 'unconsolidate' => true],
]];
$lines = GaugeTasks::fromGit($pdo, json_encode($mv));
$ok(str_contains($lines[0], 'under review') && str_contains($lines[1], 'Consolidated into #' . $c) && str_contains($lines[2], 'Back from review'), 'the moves apply: review, consolidate, unreview');
$ok(str_contains($lines[3], 'refused') && str_contains($lines[3], 'task call'), 'a PM task call can\'t consolidate (R0)');
$ok(str_contains($lines[4], 'Back open') && GaugeTasks::task($pdo, $b)['merged_into'] === null, 'unconsolidate by move');
$ok((int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() >= $rows0 && (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks WHERE retired_at IS NOT NULL')->fetchColumn() >= 1, 'nothing is ever deleted');
$pdo->exec('DROP DATABASE qr_test');
echo $f ? "\n$f failed\n" : "\nall passed\n"; exit($f ? 1 : 0);
