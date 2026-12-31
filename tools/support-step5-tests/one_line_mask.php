<?php
// #2527 (support queue release 3a): the one line's mask against release 1's real SupportQueue::access() (#2525; Release & QA's re-review, findings 1, 2, 4).
// Staff outside a restricted ticket, its maker and a signed-out reader get "<status> · <owner>" and the wheel only, from SupportQueue::standing and from
// /api/support.php {act: standing}; the Project Manager, the category's department and the task's holder get the whole line; junk ids are refused.
// Real classes on MariaDB, logins set through the real Access (as test_support_visibility.php does). Release & QA's probe, made a test.
//   php one_line_mask.php <site root copy>/app <site root copy>/website
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname(rtrim($argv[1] ?? '', '/')) . '/website';   // the release check passes the app only: the website sits beside it
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php one_line_mask.php <site root>/app [<site root>/website]', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/lib/SupportQueue.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php one_line_mask.php <site root copy>/app <site root copy>/website\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; $user = getenv('MYSQL_TEST_USER') ?: 'root'; $pass = getenv('MYSQL_TEST_PASS') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
if (!method_exists('SupportQueue', 'access') && !is_file($app . '/lib/SupportQueue.php')) exit(2);
putenv('TV_TEST=1');
foreach (['/admin/widgets.php', '/admin/support-ticket-console.php', '/admin/Access.php', '/lib/SupportQueue.php', '/lib/SupportRun.php', '/lib/SupportIntake.php', '/admin/support-console.php'] as $f) require_once $app . $f;
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'control_log', 'admin_permissions'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S::reset(); $S::ensure($pdo); $S::$follow = false; $R::$staging = false; $R::$sender = fn () => '';
@mkdir($app . '/data', 0777, true); $pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; file_put_contents($pf, '{"why":"one_line_mask: no runner starts"}');
register_shutdown_function(function () use ($pf, $kept) { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); });
if (!method_exists($S, 'access')) { echo "FAIL release 1's SupportQueue::access() is missing: this test needs it live\n"; exit(1); }
$L = [
 'outside' => ['user_id' => 602, 'status' => 'active', 'level' => 'executive', 'department' => 'con', 'role' => 'Content editor', 'title' => '', 'name' => 'Sample outside', 'email' => ''],
 'maker'   => ['user_id' => 603, 'status' => 'active', 'level' => 'staff', 'department' => 'sal', 'role' => 'Sales rep', 'title' => '', 'name' => 'Sample maker', 'email' => ''],
 'pm'      => ['user_id' => 604, 'status' => 'active', 'level' => 'manager', 'department' => 'ops', 'role' => 'Project Manager', 'title' => '', 'name' => 'Sample PM', 'email' => ''],
 'service' => ['user_id' => 606, 'status' => 'active', 'level' => 'staff', 'department' => 'svc', 'role' => 'Service desk', 'title' => '', 'name' => 'Sample service', 'email' => ''],
 'holder'  => ['user_id' => 607, 'status' => 'active', 'level' => 'staff', 'department' => 'ops', 'role' => 'Support agent', 'title' => '', 'name' => 'Sample agent', 'email' => ''],
];
$as = function (?string $w) use ($L) { foreach (['loaded' => true, 'staff' => $w === null ? null : $L[$w]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
$open = fn (array $in) => $S::open($pdo, $in + ['area' => 'dashboard/support', 'sent_by' => 'Sample', 'priority' => 3], 'Code');
$cases = [];
// restricted, various states
$A = $open(['channel' => 'Customer', 'category' => 'Account', 'subject' => 'SECRET-A', 'request' => 'SECRET-REQ-A']);
$pdo->exec("UPDATE support_tickets SET assigned='Support agent', status='Resolving', due_at=UTC_TIMESTAMP() - INTERVAL 5 DAY, status_at=UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id=$A");
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id) VALUES (?, UTC_TIMESTAMP(), 'SECRET-TASK run', 'build', 'Builder', 'Running', ?)")->execute([$A, 'st-1-' . gmdate('ymdHis')]);
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'SECRET-TASK done', 'task', 'Support agent', 'Done')")->execute([$A]);
$cases['running'] = $A;
$E = $open(['channel' => 'Customer', 'category' => 'Account', 'subject' => 'SECRET-E', 'request' => 'SECRET-REQ-E']);
$pdo->exec("UPDATE support_tickets SET assigned='', status='Pending', pending_kind='requester', pending_detail='SECRET-PENDING words', due_at=UTC_TIMESTAMP() + INTERVAL 2 DAY, status_at=UTC_TIMESTAMP() - INTERVAL 9 DAY WHERE id=$E");
$cases['pending'] = $E;
$G = $open(['channel' => 'Customer', 'category' => 'Account', 'subject' => 'SECRET-G', 'request' => 'SECRET-REQ-G']);
$pdo->exec("UPDATE support_tickets SET assigned='Support agent', status='Escalated', tier=3, due_at=UTC_TIMESTAMP() - INTERVAL 1 DAY, status_at=UTC_TIMESTAMP() - INTERVAL 4 DAY WHERE id=$G");
$cases['escalated'] = $G;
$M = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'SECRET-M', 'request' => 'SECRET-REQ-M', 'about_member' => true, 'made_by_uid' => 603]);
$pdo->exec("UPDATE support_tickets SET status='Diagnosing', due_at=UTC_TIMESTAMP() - INTERVAL 2 DAY WHERE id=$M");
$cases['maker'] = $M;
$P = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'Open one', 'request' => 'Open']);
$pdo->exec("UPDATE support_tickets SET status='Diagnosing', due_at=UTC_TIMESTAMP() - INTERVAL 2 DAY WHERE id=$P");
$bad = 0; $n = 0; $chk = function ($name, $c, $g = null) use (&$bad) { $GLOBALS['n']++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c ? '' : ' — ' . json_encode($g)) . "\n"; if (!$c) $bad++; };
$maskedOk = function (array $s, array $t) { return $s['kind'] === 'private' && $s['line'] === $t['status'] . ' · ' . ($t['assigned'] !== '' ? $t['assigned'] : 'Unassigned') && $s['late'] === '' && $s['since'] === '' && $s['tasks'] === null && $s['who'] === '' && $s['next'] === '' && $s['over'] === '' && strpos(json_encode($s), 'SECRET') === false; };
foreach (['outside', null] as $w) { $as($w); foreach ($cases as $k => $id) { $t = $S::ticket($pdo, $id); $s = $S::standing($pdo, $t, tv_support_viewer()); $chk("standing as " . ($w ?? 'nobody') . " on $k is masked (" . $S::access($pdo, $t) . ")", $maskedOk($s, $t), $s); } }
$as('maker'); $t = $S::ticket($pdo, $M); $s = $S::standing($pdo, $t); $chk('maker is masked', $maskedOk($s, $t), $s);
$as('pm'); foreach ($cases as $k => $id) { $t = $S::ticket($pdo, $id); $s = $S::standing($pdo, $t, tv_support_viewer()); $chk("pm full on $k", $s['kind'] !== 'private' && $s['late'] !== '', $s); }
$as('service'); $t = $S::ticket($pdo, $A); $s = $S::standing($pdo, $t); $chk('service dept (Account → svc) reads A in full', $s['kind'] === 'running', $s);
$as('outside'); $t = $S::ticket($pdo, $P); $s = $S::standing($pdo, $t); $chk('outside reads an open-to-staff ticket in full', $s['kind'] !== 'private' && $s['late'] !== '', $s);
// the page for pm on restricted: top line and count present
$as('pm'); $h = tv_support_ticket_page($pdo, $S::ticket($pdo, $A)); $chk('pm page has top line', strpos($h, 'data-sq-id="' . $A . '"') !== false && strpos($h, 'Late by 5 days') !== false);
$as('outside'); $h = tv_support_ticket_page($pdo, $S::ticket($pdo, $A)); $chk('outside page has no line and no SECRET', strpos($h, 'data-sq-line') === false && strpos($h, 'SECRET') === false && strpos($h, 'Late by') === false);
// ---- the API with the real access(): full copy of app
$tmp = sys_get_temp_dir() . '/probe-api-' . bin2hex(random_bytes(3)); @mkdir($tmp . '/website/api', 0777, true);
exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($tmp . '/app'));
copy($web . '/api/support.php', $tmp . '/website/api/support.php');
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { return new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export($pass, true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } public static function t(string $t): string { return $t; } }');
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access { public const RANK = ' . var_export(Access::RANK, true) . '; public const DEPT_NAMES = ' . var_export(Access::DEPT_NAMES, true) . ';
  public static function canOpen(string $m): bool { return true; } public static function staff(): ?array { $s = json_decode((string) getenv("T_STAFF"), true); return is_array($s) ? $s : null; }
  public static function isFounder(): bool { return false; } public static function who(): array { $s = self::staff(); return $s ? [$s["level"], $s["department"]] : ["", ""]; }
  public static function rule(string $a, array $d) { return $d; } public static function can(string $a, array $d = []): array { return [self::staff() !== null, "Sign in"]; } }');
file_put_contents($tmp . '/app/lib/Workspaces.php', '<?php final class Workspaces {}');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php"; if (!function_exists("tv_w_e")) { function tv_w_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES); } }
final class Auth { public static function currentUser(): ?array { return getenv("T_USER") === "-" ? null : ["id" => 7, "display_name" => getenv("T_USER")]; } }
final class Response { public static function requireMethod(string $m): void {} public static function requireCsrf(): void {}
  public static function jsonBody(): array { return json_decode((string) getenv("T_BODY"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true, "data" => $d]); exit; }
  public static function error(string $m, int $c = 400, string $k = "") { echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k], "http" => $c]); exit; } }');
$call = function (array $body, ?string $who) use ($tmp, $L) {
  $e = ['PATH' => getenv('PATH') ?: '/usr/bin', 'TV_TEST' => '1', 'T_USER' => $who === null ? '-' : $L[$who]['name'], 'T_STAFF' => $who === null ? '-' : json_encode($L[$who]), 'T_BODY' => json_encode($body)];
  $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
  $o = stream_get_contents($pipes[1]); $er = stream_get_contents($pipes[2]); proc_close($p); return (json_decode($o, true) ?: ['raw' => $o . $er]) + ['raw' => $o . $er];
};
$ids = array_values($cases); $ids[] = $P;
$r = $call(['act' => 'standing', 'ids' => $ids], 'outside');
$st = $r['data']['standing'] ?? [];
$okm = true; foreach ($cases as $k => $id) { $g = $st[(string) $id] ?? null; $t = $S::ticket($pdo, $id); if (!$g || $g['kind'] !== 'private' || $g['over'] !== '' || $g['late'] !== '' || $g['line'] !== $t['status'] . ' · ' . ($t['assigned'] !== '' ? $t['assigned'] : 'Unassigned')) $okm = false; }
$chk('API outside: every restricted one masked (kind, line, over, late)', $okm && strpos($r['raw'], 'SECRET') === false, $st);
$chk('API outside: a masked ticket has no count, never a false "No tasks yet"', array_reduce(array_values($cases), fn ($c, $id) => $c && ($st[(string) $id]['count'] ?? 'x') === '', true), array_map(fn ($x) => $x['count'] ?? null, $st));
$chk('API outside: the open ticket is full', ($st[(string) $P]['late'] ?? '') !== '' && ($st[(string) $P]['kind'] ?? '') !== 'private', $st[(string) $P] ?? null);
$r = $call(['act' => 'standing', 'ids' => $ids], 'pm');
$st = $r['data']['standing'] ?? []; $okf = true; foreach ($ids as $id) if (($st[(string) $id]['kind'] ?? 'private') === 'private' || ($st[(string) $id]['late'] ?? '') === '') $okf = false;
$chk('API pm: every ticket full (line, late)', $okf, $st);
$r = $call(['act' => 'standing', 'ids' => [$M]], 'maker'); $chk('API maker: masked', ($r['data']['standing'][(string) $M]['kind'] ?? '') === 'private', $r['raw']);
$r = $call(['act' => 'standing', 'ids' => [$A]], 'holder'); $chk('API task holder (names its owner): full', ($r['data']['standing'][(string) $A]['kind'] ?? '') === 'running', $r['raw']);
$r = $call(['act' => 'standing', 'ids' => [$A]], null); $chk('API signed out: refused', ($r['ok'] ?? true) === false, $r['raw']);
foreach ([['1 OR 1=1'], [$A . 'x'], 'abc', [[1]], range(1, 101), []] as $junk) { $r = $call(['act' => 'standing', 'ids' => $junk], 'outside'); $chk('API: junk ids are refused with the reason, never read as another ticket (' . substr(json_encode($junk), 0, 30) . ')', ($r['error']['code'] ?? '') === 'ids', $r['raw']); }
exec('rm -rf ' . escapeshellarg($tmp));
echo "\n$n checks, $bad failed\n"; exit($bad ? 1 : 0);
