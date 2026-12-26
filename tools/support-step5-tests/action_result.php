<?php
// #2528 (support queue release 4 of 7): every action ends in a result. The endpoint's one-time keys (app/lib/SupportAct.php through
// website/api/support.php): a press is done once however often it is sent; Look now reads what became of it; a failure is kept as failed and
// changed nothing; a Save meeting someone else's change is a conflict with theirs and yours; the stamp is the newest thread line; a late step is
// read from the engine's own question marks, and Restart it is the move act's higher_tier_acted. Real classes on MariaDB, in b1_actions.php's
// copy of the site (its stand-ins for Auth, Response, Access and Database). Then it writes ar.json for action_result.mjs (Chromium, 1280 and 390).
//   MYSQL_TEST_DSN=… MYSQL_TEST_USER=… php action_result.php <site root>/app [<site root>/website] [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname($app) . '/website'; $out = rtrim($argv[3] ?? '', '/') ?: sys_get_temp_dir() . '/ar-' . bin2hex(random_bytes(3));
if (!is_file($app . '/lib/SupportAct.php') || !is_file($web . '/js/tv-act.js')) { fwrite(STDERR, "usage: php action_result.php <site root>/app [<site root>/website] [<out dir>] (a tree with app/lib/SupportAct.php)\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
// b1_actions.php lays out the copy, its stand-ins and its router; its own checks are its own test's
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/b1_actions.php') . ' ' . escapeshellarg($app) . ' ' . escapeshellarg($web) . ' ' . escapeshellarg($out) . ' 2>&1', $o1, $rc1);
$tmp = $out . '/site';
if (!is_file($tmp . '/router.php')) { fwrite(STDERR, "b1_actions.php didn't lay out the site:\n" . implode("\n", array_slice($o1, -5)) . "\n"); exit(2); }
require_once $tmp . '/app/bootstrap.php'; require_once $tmp . '/app/admin/widgets.php'; require_once $tmp . '/app/admin/support-ticket-console.php';
// the stand-in Response keeps an error's extra fields, as app/lib/Response.php does (a conflict's theirs and yours)
file_put_contents($tmp . '/app/bootstrap.php', str_replace(['public static function error(string $m, int $c = 400, string $k = "") {', 'echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k]]); exit; }'],
    ['public static function error(string $m, int $c = 400, string $k = "", array $x = []) {', 'echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k] + $x]); exit; }'], (string) file_get_contents($tmp . '/app/bootstrap.php')));
$pdo = Database::connection(); SupportQueue::$follow = false;
$pdo->exec('DROP TABLE IF EXISTS support_action_keys');
$S = 'SupportQueue'; $A = 'SupportAct';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$call = function (array $body, string $role = 'pm') use ($tmp) {
    $e = ['PATH' => getenv('PATH') ?: '/usr/bin', 'T_ROLE' => $role, 'T_BODY' => json_encode($body), 'T_DENY' => '0', 'T_FOUNDER_STAFF' => (string) getenv('T_FOUNDER_STAFF')];
    $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); $er = stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['raw' => $o . $er];
};
$mk = fn (array $o = []) => $S::open($pdo, $o + ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'A subject', 'request' => 'What happened', 'priority' => 3], 'Code');
$th = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id")->fetchColumn();
$tk = fn (int $id) => $S::ticket($pdo, $id);
$key = fn () => bin2hex(random_bytes(16));
$msg = fn (array $r) => (string) (($r['message'] ?? '') ?: ($r['error']['message'] ?? ''));

// ---- 1. one press, one action ---------------------------------------------------------------------------------------------------------------
$id = $mk(); $k = $key(); $n0 = $th($id);
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'picked_up', 'reason' => 'mine', 'owner' => 'Sam', 'key' => $k]);
$n1 = $th($id);
$ok('key: a move sent with its key is done once: Incoming → Diagnosing, its thread line', ($r['ok'] ?? false) && $tk($id)['status'] === 'Diagnosing' && $n1 > $n0, $r);
$r2 = $call(['act' => 'move', 'id' => $id, 'event' => 'picked_up', 'reason' => 'mine', 'owner' => 'Sam', 'key' => $k]);
$ok('key: the same key again returns the same answer and does nothing (no second line, no refusal for the new status)', ($r2['ok'] ?? false) && $msg($r2) === $msg($r) && !empty($r2['replayed']) && $th($id) === $n1, $r2);
$l = $call(['act' => 'look', 'id' => $id, 'key' => $k]);
$ok('look: Look now finds it done, with the words the page was told', ($l['state'] ?? '') === 'done' && $l['found'] === true && $l['message'] === $msg($r), $l);
$l = $call(['act' => 'look', 'id' => $id, 'key' => $key()]);
$ok('look: a key that never arrived: "It isn\'t there", so the page offers Try again with the same key', ($l['state'] ?? '') === 'none' && $l['found'] === false && strpos($l['message'], 'It isn\'t there') === 0, $l);
$ok('look: and reading writes nothing (no key is kept for look or stamp)', (int) $pdo->query('SELECT COUNT(*) FROM support_action_keys')->fetchColumn() === 1);
$l = $call(['act' => 'look', 'id' => $mk(), 'key' => $k]);
$ok('look: a key is read only on its own ticket', ($l['state'] ?? '') === 'none', $l);
$k5 = $key(); $r = $call(['act' => 'diagnose', 'id' => $id, 'key' => $k5]);
$ok('keep: a kept answer keeps the message and its number and true/false fields', ($a5 = json_decode((string) $pdo->query("SELECT answer FROM support_action_keys WHERE k = '$k5'")->fetchColumn(), true)) && $a5['ok'] === true && isset($a5['message'], $a5['run']), $a5 ?? null); $n1 = $th($id); $r2 = $call(['act' => 'diagnose', 'id' => $id, 'key' => $k5]);
$ok('key: the Diagnostic sent twice with one key runs once (its two lines, not four)', ($r['ok'] ?? false) && ($r2['ok'] ?? false) && $th($id) === $n1 && $msg($r2) === $msg($r), [$r, $r2]);
$r = $call(['act' => 'diagnose', 'id' => $id]);
$ok('key: a press with no key (an old page) works as before', ($r['ok'] ?? false) && $th($id) === $n1 + 2, $r);

// ---- 2. failed and still running ------------------------------------------------------------------------------------------------------------
$k2 = $key(); $n0 = $th($id); $before = $tk($id);
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'cause_found', 'reason' => '', 'key' => $k2]);
$ok('failed: a refusal changes nothing and says why', !($r['ok'] ?? true) && $th($id) === $n0 && $tk($id) == $before && stripos($msg($r), 'why') !== false, $r);
$l = $call(['act' => 'look', 'id' => $id, 'key' => $k2]);
$ok('failed: Look now reads it as failed, with the same reason', ($l['state'] ?? '') === 'failed' && $l['message'] === $msg($r), $l);
$r2 = $call(['act' => 'move', 'id' => $id, 'event' => 'cause_found', 'reason' => 'found it', 'key' => $k2]);
$ok('failed: the same key is not run again (the page sends Try again with a new key)', !($r2['ok'] ?? true) && $tk($id)['status'] === 'Diagnosing' && !empty($r2['error']), $r2);
$k3 = $key(); $pdo->prepare("INSERT INTO support_action_keys (k, uid, ticket_id, act, state, at) VALUES (?, 7, ?, 'move', 'running', UTC_TIMESTAMP())")->execute([$k3, $id]);
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'cause_found', 'reason' => 'x', 'key' => $k3]);
$ok('running: a key still running answers "still running" (409) and runs nothing', !($r['ok'] ?? true) && ($r['error']['code'] ?? '') === 'running' && $tk($id)['status'] === 'Diagnosing', $r);
$l = $call(['act' => 'look', 'id' => $id, 'key' => $k3]);
$ok('running: Look now says it is still running', ($l['state'] ?? '') === 'running', $l);
$k4 = $key(); $r = $call(['act' => 'nonsense', 'id' => $id, 'key' => $k4]); $l = $call(['act' => 'look', 'id' => $id, 'key' => $k4]);
$ok('failed: an unknown act is kept as failed under its key', ($l['state'] ?? '') === 'failed', $l);
$pdo->exec("UPDATE support_action_keys SET at = UTC_TIMESTAMP() - INTERVAL 8 DAY WHERE k = '$k4'"); $call(['act' => 'diagnose', 'id' => $id, 'key' => $key()]);
$ok('keep: a key older than 7 days is removed by the next press', (int) $pdo->query("SELECT COUNT(*) FROM support_action_keys WHERE k = '$k4'")->fetchColumn() === 0);
$bad = $call(['act' => 'move', 'id' => $id, 'event' => 'cause_found', 'reason' => 'x', 'key' => 'not-a-key']);
$ok('key: a malformed key is ignored, not kept (the act runs as before)', ($bad['ok'] ?? false) && $tk($id)['status'] === 'Evaluating' && (int) $pdo->query("SELECT COUNT(*) FROM support_action_keys WHERE k = 'not-a-key'")->fetchColumn() === 0, $bad);

// ---- 3. Save: someone else's change is a choice, never overwritten ------------------------------------------------------------------------
$c = $mk(['priority' => 3]);
$call(['act' => 'save', 'id' => $c, 'priority' => 2, 'reason' => 'the other login']);
$n0 = $th($c);
$r = $call(['act' => 'save', 'id' => $c, 'priority' => 1, 'was' => ['priority' => '3'], 'key' => $key()]);
$ok('conflict: a Save of a field someone else changed since the page loaded is refused, with theirs and yours', !($r['ok'] ?? true) && ($r['error']['code'] ?? '') === 'conflict' && (int) $tk($c)['priority'] === 2 && $th($c) === $n0 && strpos($msg($r), 'Priority') !== false, $r);
$kc = (string) $pdo->query("SELECT answer FROM support_action_keys WHERE answer LIKE '%\"conflict\"%' ORDER BY at DESC LIMIT 1")->fetchColumn();
$ok('keep: a kept answer holds no typed words (the CTO, move 22947): the conflict\'s code and message, never theirs or yours', $kc !== '' && strpos($kc, '"fields"') === false && strpos($kc, '"theirs"') === false && strpos($kc, '"yours"') === false, $kc);
$f = $call(['act' => 'save', 'id' => $c, 'priority' => 1, 'was' => ['priority' => '3']]);
$ok('conflict: the answer names each field\'s theirs and yours', ($f['error']['fields']['priority']['theirs'] ?? '') === '2' && ($f['error']['fields']['priority']['yours'] ?? '') === '1', $f);
$r = $call(['act' => 'save', 'id' => $c, 'subject' => 'New words', 'was' => ['subject' => 'A subject']]);
$ok('conflict: a field nobody else changed saves', ($r['ok'] ?? false) && $tk($c)['subject'] === 'New words', $r);
$r = $call(['act' => 'save', 'id' => $c, 'priority' => 1, 'was' => ['priority' => '2']]);
$ok('conflict: Keep mine (sent again with theirs as what it was) saves mine', ($r['ok'] ?? false) && (int) $tk($c)['priority'] === 1, $r);
$r = $call(['act' => 'save', 'id' => $c, 'priority' => 1, 'was' => ['priority' => '4']]);
$ok('conflict: the same value both ways is no conflict ("Nothing had changed")', ($r['ok'] ?? false) && strpos($msg($r), 'Nothing had changed') !== false, $r);

// ---- 4. the stamp ---------------------------------------------------------------------------------------------------------------------------
$s = $call(['act' => 'stamp', 'id' => $c]); $max = (int) $pdo->query("SELECT MAX(id) FROM support_thread WHERE ticket_id = $c")->fetchColumn();
$ok('stamp: the ticket\'s newest thread line, when (ISO, UTC) and who', ($s['line'] ?? 0) === $max && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', (string) ($s['at'] ?? '')) && ($s['by'] ?? '') !== '', $s);

// ---- 5. a late step and Restart it ----------------------------------------------------------------------------------------------------------
// a late step as #2527's one line reads it (SupportQueue::standing, ADR A of move 22470): Escalated with no question open (as one_line.php makes it)
$late = function () use ($pdo, $mk, $S): int { $i = $mk(); $S::apply($pdo, $i, 'picked_up', ['owner' => 'Sam', 'reason' => 'test'], 'Code');
    $pdo->prepare("UPDATE support_tickets SET status = 'Escalated', resume_status = 'Diagnosing', status_at = ? WHERE id = ?")->execute([gmdate('Y-m-d H:i:s', time() - 30 * 3600), $i]); return $i; };
$L = $late();
$ok('late: an escalation with no question open is a late step (standing()[\'kind\'] = late_step)', $tk($L)['status'] === 'Escalated' && $A::lateStep($pdo, $tk($L)) && $A::restartWhy($pdo, $tk($L)) === '', $tk($L)['status']);
$P = $mk(); $S::apply($pdo, $P, 'picked_up', ['owner' => 'Sam', 'reason' => 'x'], 'Code'); $S::escalate($pdo, $P, 'Needs the CTO', 'Sam');
$ok('late: a person\'s Escalate is a question, not a late step; Restart it says why', $tk($P)['status'] === 'Escalated' && !$A::lateStep($pdo, $tk($P)) && strpos($A::restartWhy($pdo, $tk($P)), 'late step') !== false);
$ok('late: a ticket that isn\'t escalated has no Restart it', strpos($A::restartWhy($pdo, $tk($c)), 'escalated') !== false);
$page = tv_support_ticket_page($pdo, $tk($L));
$ok('page: a late ticket\'s page offers Restart it, back to Diagnosing; tv-act.js is loaded', strpos($page, 'LATE="Diagnosing"') !== false && strpos($page, '/js/tv-act.js') !== false && strpos($page, 'Restart it') !== false);
$pg2 = tv_support_ticket_page($pdo, $tk($P));
$ok('page: a person\'s escalation offers no Restart it', strpos($pg2, 'LATE=""') !== false);
$ok('page: greyed buttons become focusable with their reason (aria-disabled, data-why), by the script', strpos($page, '$$("button[disabled]").forEach') !== false && strpos($page, 'setAttribute("aria-disabled","true")') !== false);
$k6 = $key(); $r = $call(['act' => 'move', 'id' => $L, 'event' => 'higher_tier_acted', 'reason' => 'Restart it: the late step goes back to Diagnosing', 'key' => $k6]);
$r2 = $call(['act' => 'move', 'id' => $L, 'event' => 'higher_tier_acted', 'reason' => 'Restart it: the late step goes back to Diagnosing', 'key' => $k6]);
$ok('restart: Restart it sends it back to Diagnosing at once; sent twice, once', ($r['ok'] ?? false) && ($r2['ok'] ?? false) && $tk($L)['status'] === 'Diagnosing' && !$A::lateStep($pdo, $tk($L)), [$r, $r2]);

// ---- 6. the router for action_result.mjs ----------------------------------------------------------------------------------------------------
$B = $mk(); $lates = [];
foreach (['1280', '390'] as $w) $lates[$w] = $late();
file_put_contents($out . '/ar.json', json_encode(['root' => $tmp, 'ticket' => $B, 'late' => $lates, 'b1' => json_decode((string) @file_get_contents($out . '/b1.json'), true)]));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
