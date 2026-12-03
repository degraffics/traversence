<?php
// tools/queue-tests/queue-moves.php: the sessions' moves from git (GaugeTasks::fromGit) on a real MariaDB:
// php queue-moves.php <live app/lib> <the build's app/lib/GaugeTasks.php>. Each move applied once, in order, through the queue's
// own steps (History), a gate still holding a stage, a refused move kept with its reason, a second read applying nothing.
declare(strict_types=1);
[$lib, $gt] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!is_file($lib . '/ControlLog.php') || !is_file($gt)) { fwrite(STDERR, "usage: php queue-moves.php <live app/lib> <build GaugeTasks.php>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/qm-' . getmypid(); @mkdir($tmp);
foreach (glob($lib . '/*.php') as $f) @symlink($f, $tmp . '/' . basename($f));
@unlink($tmp . '/GaugeTasks.php'); copy($gt, $tmp . '/GaugeTasks.php');
require_once $tmp . '/ControlLog.php'; require_once $tmp . '/GaugeTasks.php';
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS qm'); $root->exec('CREATE DATABASE qm CHARACTER SET utf8mb4'); $root->exec('USE qm'); $pdo = $root;
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
$goal = GaugeTasks::add($pdo, 'area:goals', 'Goals and records', 'a goal', '', 'tester', 1);
$old = GaugeTasks::add($pdo, 'area:records', 'An old ticket', 'old', '', 'tester', 1);
$me = 'Builder (session_test)';
$file = fn (array $moves) => json_encode(['moves' => $moves]);
$m = [
  ['n' => 1, 'session' => $me, 'new' => ['gauge' => 'area:records', 'goal' => 'Goals and records', 'what' => 'New work', 'why' => 'asked', 'priority' => '1', 'due_on' => '2026-12-05', 'done_when' => 'it shows'], 'take' => true],
  ['n' => 2, 'session' => $me, 'id' => $old, 'take' => true],
  ['n' => 3, 'session' => $me, 'id' => $old, 'stage' => 'building'],             // its gate: no goal, no decision: refused
  ['n' => 4, 'session' => $me, 'what' => 'An old ticket', 'release' => 'x.zip'],  // by title: being fixed
  ['n' => 5, 'session' => '', 'id' => $old, 'take' => true],                      // nobody named: refused
  ['n' => 6, 'session' => $me, 'id' => 99999, 'take' => true],                    // no such ticket: refused
  ['n' => 7, 'session' => $me, 'id' => $old, 'free' => true, 'note' => 'back to the queue'],
];
$lines = GaugeTasks::fromGit($pdo, $file(array_reverse($m)));
echo '  ' . implode("\n  ", $lines) . "\n";
$t('seven moves, applied in their order', count($lines) === 7 && str_starts_with($lines[0], 'Move 1 ') && str_starts_with($lines[6], 'Move 7 '));
$new = $pdo->query("SELECT * FROM control_gauge_tasks WHERE item = 'New work'")->fetch(PDO::FETCH_ASSOC);
$t('new work is a ticket under its goal, its priority, due and Done when, taken by the session', $new && (int) $new['parent_id'] === $goal && (int) $new['priority'] === 1 && $new['due_on'] === '2026-12-05' && $new['done_when'] === 'it shows' && $new['owner'] === $me);
$t('a stage whose gate isn\'t met is refused, with why', str_contains($lines[2], 'refused: It needs'));
$o = GaugeTasks::task($pdo, $old);
$t('found by title, its release named: being fixed', $o['rel'] === 'x.zip');
$t('a move with no session is refused', str_contains($lines[4], 'refused: no session named'));
$t('a move on no ticket is refused', str_contains($lines[5], 'refused: no open ticket'));
$t('given back: nobody has it, the note in its History', $o['owner'] === '' && (bool) array_filter(GaugeTasks::history($pdo, $old), fn ($h) => str_contains($h['what'], 'given back to the queue by Builder (session_test): back to the queue')));
$st = array_column(GaugeTasks::queue($pdo), 'state', 'id');
$t('the queue shows it: the new one taken, the old one being fixed', $st[(int) $new['id']] === 'taken' && $st[$old] === 'fixing');
$t('each move\'s result kept', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_git WHERE result <> ''")->fetchColumn() === 7);
$t('read again: nothing applied twice', GaugeTasks::fromGit($pdo, $file($m)) === [] && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE item = 'New work'")->fetchColumn() === 1);
$l2 = GaugeTasks::fromGit($pdo, $file(array_merge($m, [['n' => 8, 'session' => $me, 'id' => $old, 'take' => true]])));
$t('a new move after them: only it', count($l2) === 1 && str_starts_with($l2[0], 'Move 8 '));
$l3 = GaugeTasks::fromGit($pdo, $file([['n' => 9, 'session' => $me, 'id' => $old, 'due' => '2026-12-05', 'adrs' => ['none']], ['n' => 10, 'session' => $me, 'id' => $old, 'due' => '2026-02-30']]));
$o = GaugeTasks::task($pdo, $old);
$t('its due date and "No decision applies" set by a move, each in its History', $o['due_on'] === '2026-12-05' && count(GaugeTasks::adrs($pdo, $old)) === 1 && (bool) array_filter(GaugeTasks::history($pdo, $old), fn ($h) => str_contains($h['what'], 'due ')));
$t('a day that doesn\'t exist is refused, the date left as it was', str_contains($l3[1], 'refused: Give the due date as a day') && GaugeTasks::task($pdo, $old)['due_on'] === '2026-12-05');
$l4 = GaugeTasks::fromGit($pdo, $file([['n' => 11, 'session' => $me, 'id' => $old, 'withdraw' => 'not needed']]));
$t('withdrawn with its reason', str_contains($l4[0], 'Withdrawn') && GaugeTasks::task($pdo, $old)['undone_at'] !== null && str_contains(GaugeTasks::task($pdo, $old)['done_how'], 'not needed'));
$l5 = GaugeTasks::fromGit($pdo, $file([['n' => 12, 'session' => $me, 'new' => ['gauge' => 'area:records', 'goal' => 'Goals and records', 'what' => 'New  work', 'why' => 'asked again'], 'take' => true]]));
$t('a new ticket whose title is already open (a seed made it first, 2026-12-03): that one, never a second', str_contains($l5[0], 'already task #' . $new['id']) && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE item = 'New work'")->fetchColumn() === 1, $l5);
$t('no file or a broken one: nothing, no error', GaugeTasks::fromGit($pdo, '{oops') === [] && GaugeTasks::fromGit($pdo, '{}') === []);
$root->exec('DROP DATABASE qm'); array_map('unlink', glob($tmp . '/*')); @rmdir($tmp);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
