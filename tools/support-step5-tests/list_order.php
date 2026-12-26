<?php
// #2570: one order for the queue's lists (#2526's ADR condition 5; move 22985 (c); the Done-when: one order function used by listByStatus,
// listPage and nextInOrder). Real classes on MariaDB: for every status, sort key and direction, listPage (filtered to the status) and
// listByStatus (that status's section) list the same tickets in the same order, for a login outside the private rows and for one that reads
// them; private rows run last and among themselves by ticket number alone, either way (the CTO, handoffs/2526-build.md; 22386); nextInOrder
// takes the first of that order (0184 §1: Critical first, then the highest tier, then due, then oldest).
//   MYSQL_TEST_DSN=… php list_order.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php list_order.php <site root>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets_x', 'support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';

// ---- the source: one order, and each list uses it -----------------------------------------------------------------------------------------
$src = (string) file_get_contents($app . '/lib/SupportQueue.php');
$body = function (string $fn) use ($src): string { $p = strpos($src, "public static function $fn("); if ($p === false) return ''; $e = strpos($src, "\n    }\n", $p); return substr($src, $p, $e === false ? 4000 : $e - $p); };
$ok('listOrder is there', method_exists($S, 'listOrder'));
foreach (['listByStatus', 'listPage', 'nextInOrder'] as $fn) { $b = $body($fn); $ok("$fn orders by listOrder alone (no ORDER BY of its own)", $b !== '' && strpos($b, 'self::listOrder(') !== false && strpos($b, 'self::orderBy(') === false && strpos($b, 'hidden_row ASC') === false, $fn); }

// ---- a queue: every open status, priorities and tiers mixed, due dates, and private rows whose badge runs against their number ----------
$mk = function (string $status, int $pri, int $tier, string $subject, array $o = []) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => $o['category'] ?? 'Issue', 'area' => 'backoffice/orders', 'subject' => $subject, 'request' => 'What happened', 'sent_by' => 'T', 'priority' => $pri, 'tier' => $tier], 'Tester');
    $pdo->prepare('UPDATE support_tickets SET status = ?, assigned = ?, due_at = COALESCE(?, due_at) WHERE id = ?')->execute([$status, $o['assigned'] ?? '', $o['due'] ?? null, $id]);
    if (!empty($o['private'])) $pdo->prepare("UPDATE support_tickets SET visibility = 'restricted' WHERE id = ?")->execute([$id]);
    return $id;
};
$k = 0; $priv = [];
foreach ($S::LIST_OPEN as $st) for ($i = 0; $i < 7; $i++) { $k++;
    $mk($st, [4, 1, 3, 2][$k % 4], [1, 4, 2, 3, 5][$k % 5], "$st item $k " . chr(65 + ($k * 7) % 26), ['category' => $S::CATEGORIES[$k % 4], 'assigned' => ['Project Manager', '', 'Support agent'][$k % 3], 'due' => $k % 2 ? gmdate('Y-m-d H:i:s', time() + 86400 * ($k % 5)) : null]); }
// three private rows in Resolving, opened Routine I first and Critical V last: by badge they'd run backwards; by number they run in the order opened
foreach ([[4, 1], [2, 3], [1, 5]] as [$p, $t]) $priv[] = $mk('Resolving', $p, $t, "Private matter $p$t", ['category' => 'Account', 'assigned' => 'Support agent', 'private' => true]);
$mk('Resolved', 1, 5, 'A done one'); $mk('Closed', 1, 5, 'A closed one');

$OUT = ['uid' => 602, 'names' => ['content editor'], 'dept' => 'con', 'level' => 'executive'];
$PM = ['uid' => 604, 'pm' => true, 'names' => ['project manager'], 'dept' => 'ops', 'level' => 'manager'];
$ids = fn (array $rows) => array_map(fn ($r) => (int) $r['id'], $rows);

// ---- the two lists agree, status by status, every sort both ways, for both logins ----------------------------------------------------------
foreach (['outside' => $OUT, 'the PM' => $PM] as $who => $v) {
    $S::$viewerTest = $v; $bad = [];
    foreach (array_merge($S::LIST_OPEN, ['Resolved', 'Closed']) as $st) foreach (['badge', 'ticket', 'subject', 'category', 'assigned', 'date', 'due'] as $so) foreach (['asc', 'desc'] as $dir) {
        $a = $ids($S::listPage($pdo, ['status' => $st, 'sort' => $so, 'dir' => $dir, 'viewer' => $v], 100, 0)['rows']);
        $l = $S::listByStatus($pdo, ['status' => $st, 'sort' => $so, 'dir' => $dir], 100, 0, 5, $v);
        $b = $ids($l['sections'][0]['rows'] ?? []);
        if ($a !== $b || !$a) $bad[] = "$st $so $dir: " . json_encode([$a, $b]);
    }
    $ok("($who) listPage and listByStatus list each status in the same order, every sort key both ways", !$bad, array_slice($bad, 0, 3));
}

// ---- private rows: last, among themselves by ticket number alone, either way, in both lists ---------------------------------------------
$S::$viewerTest = $OUT; $bad = [];
foreach (['badge', 'ticket', 'subject', 'category', 'assigned', 'date', 'due'] as $so) foreach (['asc', 'desc'] as $dir) {
    $rows = $S::listPage($pdo, ['status' => 'Resolving', 'sort' => $so, 'dir' => $dir, 'viewer' => $OUT], 100, 0)['rows'];
    $tail = array_slice($ids($rows), -3); $pv = array_map(fn ($r) => (int) ($r['private'] ?? 0), $rows);
    if ($tail !== $priv || array_sum($pv) !== 3 || array_slice($pv, -3) !== [1, 1, 1]) $bad[] = "$so $dir: " . json_encode([$tail, $pv]);
}
$ok('(outside) the three private rows sit last in Resolving, by ticket number (the order opened), whatever the sort and direction', !$bad, $bad);
$S::$viewerTest = $PM;
$r = $ids($S::listPage($pdo, ['status' => 'Resolving', 'viewer' => $PM], 100, 0)['rows']);
$ok('(the PM reads them) the private rows sort by their badge: the Critical V one leads Resolving', ($r[0] ?? 0) === $priv[2] && array_search($priv[0], $r, true) > array_search($priv[1], $r, true), $r);

// ---- the order itself: the badge (0184 §1) --------------------------------------------------------------------------------------------------
$S::$viewerTest = $PM; $P = []; $badOrder = [];
foreach ($S::LIST_OPEN as $st) { $rows = $S::listPage($pdo, ['status' => $st, 'viewer' => $PM], 100, 0)['rows'];
    for ($i = 1; $i < count($rows); $i++) { $x = $rows[$i - 1]; $y = $rows[$i];
        $kx = [(int) $x['priority'], -(int) $x['tier'], $x['due_at'] === null ? '' : (string) $x['due_at'], (int) $x['id']]; $ky = [(int) $y['priority'], -(int) $y['tier'], $y['due_at'] === null ? '' : (string) $y['due_at'], (int) $y['id']];
        if (($kx <=> $ky) > 0) $badOrder[] = "$st: {$x['id']} before {$y['id']}"; } }
$ok('the default order inside a status: priority (Critical first), then the highest tier, then due, then oldest', !$badOrder, $badOrder);
$lo = method_exists($S, 'listOrder');
$ok('listOrder for the system (no login) is the badge with no private clause; with a login it starts with the private clause', $lo && $S::listOrder() === 'priority ASC, tier DESC, due_at ASC, id ASC' && $lo && strpos($S::listOrder('badge', 'ASC', '(x)'), "(x) ASC, CASE WHEN (x) THEN ticket_no ELSE '' END ASC, priority ASC") === 0, $lo ? $S::listOrder() : 'none');
$ok('listOrder: an unknown key is the badge; desc turns the tier with it', $lo && $S::listOrder('nope', 'DESC') === 'priority DESC, tier ASC, due_at DESC, id DESC', $lo ? $S::listOrder('nope', 'DESC') : 'none');

// ---- nextInOrder takes the first of that order (open, not Pending) ------------------------------------------------------------------------
$want = $pdo->query("SELECT id FROM support_tickets WHERE merged_into IS NULL AND status NOT IN ('Resolved', 'Closed', 'Pending') ORDER BY " . ($lo ? $S::listOrder() : 'priority ASC, tier DESC, due_at ASC, id ASC') . ' LIMIT 1')->fetchColumn();
$got = $S::nextInOrder($pdo);
$ok('nextInOrder is the first open, not Pending, ticket in listOrder', $got !== null && (int) $got['id'] === (int) $want && (int) $got['priority'] === 1, [$got['id'] ?? null, $want]);
$got2 = $S::nextInOrder($pdo, [(int) $want]);
$all = $ids(array_filter($S::listPage($pdo, ['status' => 'open', 'viewer' => $PM], 500, 0)['rows'], fn ($r) => $r['status'] !== 'Pending'));
$ok('nextInOrder past the first is the second of the PM\'s whole open list (one order, the same as listPage\'s)', $got2 !== null && (int) $got2['id'] === ($all[1] ?? 0) && (int) $want === ($all[0] ?? 0), [$got2['id'] ?? null, array_slice($all, 0, 3)]);

$S::$viewerTest = null;
echo ($fails ? "FAILED $fails of $n" : "ALL $n PASSED") . "\n"; exit($fails ? 1 : 0);
