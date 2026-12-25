<?php
// Support queue step 5, r3: /api/support.php (website/api/support.php) end to end on MariaDB, with the site's Auth, Response, Access, Workspaces and Database
// stood in by small stubs in a temporary tree (the real SupportQueue and manifests laid under it). Each request runs the endpoint file in a child PHP.
//   MYSQL_TEST_DSN=… php api.php <site root>/app <site root>/website
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/');
if (!is_file($web . '/api/support.php') || !is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php api.php <site root>/app <site root>/website\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$user = getenv('MYSQL_TEST_USER') ?: 'root';
$tmp = sys_get_temp_dir() . '/sq-api-' . bin2hex(random_bytes(3)); mkdir($tmp . '/website/api', 0777, true); mkdir($tmp . '/app/lib', 0777, true); mkdir($tmp . '/app/admin', 0777, true); mkdir($tmp . '/app/migrations', 0777, true);
copy($web . '/api/support.php', $tmp . '/website/api/support.php');
foreach (['SupportQueue.php', 'ControlLog.php', 'SupportRun.php'] as $f) copy($app . '/lib/' . $f, $tmp . '/app/lib/' . $f);
if (is_file($app . '/lib/SupportAct.php')) copy($app . '/lib/SupportAct.php', $tmp . '/app/lib/SupportAct.php');   // #2528: the endpoint's one-time keys   // SupportRun: the page's buttons go through its one applier (#2263 Release A)
@mkdir($tmp . '/app/data', 0777, true); file_put_contents($tmp . '/app/data/support-paused.json', '{"why":"api test: no runner starts"}');   // tasks stay Open: this test reads the endpoint, not the runners
if (is_file($app . '/migrations/2026-12-18_support_queue.sql')) copy($app . '/migrations/2026-12-18_support_queue.sql', $tmp . '/app/migrations/2026-12-18_support_queue.sql'); copy($app . '/admin/manifests.php', $tmp . '/app/admin/manifests.php');
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { return new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } }');
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access { public static function canOpen(string $m): bool { return getenv("T_CAN") === "1"; }'
    . ' public static function staff(): ?array { return ["user_id" => 1, "status" => "active", "role" => "Project Manager", "title" => "", "name" => "Sample PM"]; }'   // #2525: the test signs in as the Project Manager, who reads every ticket (its Customer tickets are private)
    . ' public static function isFounder(): bool { return false; } public static function who(): array { return ["manager", "ops"]; } }');
file_put_contents($tmp . '/app/lib/Workspaces.php', '<?php final class Workspaces {}');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php";
final class Auth { public static function currentUser(): ?array { return getenv("T_USER") === "-" ? null : ["id" => 7, "display_name" => getenv("T_USER")]; } }
final class Response {
  public static function requireMethod(string $m): void {}
  public static function requireCsrf(): void { if (getenv("T_CSRF") !== "1") self::error("Bad token", 403, "csrf"); }
  public static function jsonBody(): array { return json_decode((string) getenv("T_BODY"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true, "data" => $d]); exit; }
  public static function error(string $m, int $c = 400, string $k = "") { echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k], "http" => $c]); exit; }
}');
$call = function (array $body, array $env = []) use ($tmp) {
    $e = array_merge(['PATH' => getenv('PATH') ?: '/usr/bin'], ['T_CAN' => '1', 'T_CSRF' => '1', 'T_USER' => 'Jason', 'T_BODY' => json_encode($body)], $env);
    foreach ($e as $k => $v) if ($v === '') $e[$k] = '-';   // proc_open drops an empty value
    $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['raw' => $o];
};
require_once $tmp . '/app/bootstrap.php'; require_once $tmp . '/app/lib/SupportQueue.php'; SupportQueue::$follow = false;   // r5t: one engine move at a time in this test
$pdo = Database::connection();
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'S', 'request' => 'R', 'priority' => 3], 'Code');
$status = fn () => (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $id")->fetchColumn();
$th = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id")->fetchColumn();

$r = $call(['act' => 'move', 'id' => $id, 'event' => 'picked_up', 'reason' => 'mine', 'owner' => 'Jason']);
$ok('api: a move goes through the engine: Incoming → Diagnosing, who is the signed-in name, the thread says so', ($r['ok'] ?? false) && $status() === 'Diagnosing' && strpos($r['data']['message'], 'Incoming → Diagnosing') !== false && $S::thread($pdo, $id)[1]['agent'] === 'Jason', $r);
$n0 = $th(); $r = $call(['act' => 'move', 'id' => $id, 'event' => 'verify_pass', 'reason' => 'x']);
$ok('api: an event not offered by the Status control is refused with the engine\'s place, nothing changes', !($r['ok'] ?? true) && $status() === 'Diagnosing' && $th() === $n0, $r);
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'cause_found', 'reason' => '']);
$ok('api: a move with no reason is refused ("Say why")', !($r['ok'] ?? true) && stripos($r['error']['message'], 'why') !== false && $status() === 'Diagnosing');
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'closed_set', 'reason' => 'r']);
$ok('api: the engine\'s own guard message reaches the page (closed_set needs what it is set by)', !($r['ok'] ?? true) && stripos($r['error']['message'], 'already set') !== false && $status() === 'Diagnosing', $r);
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'pend', 'reason' => 'cannot reproduce', 'kind' => 'requester', 'detail' => 'Asked how it happened']);
$ok('api: Diagnosing → Pending · Requester reply (cannot reproduce), through the page', ($r['ok'] ?? false) && $status() === 'Pending', $r);
$r = $call(['act' => 'move', 'id' => $id, 'event' => 'action_done', 'reason' => 'they replied']);
$ok('api: and back to Diagnosing when they reply', ($r['ok'] ?? false) && $status() === 'Diagnosing', $r);
$r = $call(['act' => 'save', 'id' => $id, 'priority' => 1, 'subject' => 'New', 'reason' => 'urgent now']);
$last = $S::thread($pdo, $id); $last = end($last);
$ok('api: save changes priority and subject with one thread line naming who and why', ($r['ok'] ?? false) && strpos($r['data']['message'], 'Priority Due → Critical') !== false && strpos($last['body'], 'urgent now') !== false && $last['agent'] === 'Jason', $r);
$r = $call(['act' => 'save', 'id' => $id, 'status' => 'Closed', 'tier' => 5]);
$ok('api: save never writes status or tier', ($r['ok'] ?? false) && $status() === 'Diagnosing' && (int) $pdo->query("SELECT tier FROM support_tickets WHERE id = $id")->fetchColumn() === 1);
$r = $call(['act' => 'save', 'id' => $id, 'category' => 'Nope']);
$ok('api: save with a bad category is refused in words', !($r['ok'] ?? true) && $r['error']['message'] !== '');
$r = $call(['act' => 'save', 'id' => 99999, 'subject' => 'x']); $ok('api: an unknown ticket is a 404 message', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 404);
$r = $call(['act' => 'dance', 'id' => $id]); $ok('api: an unknown act is refused', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 422);
$r = $call(['act' => 'save', 'id' => $id, 'subject' => 'Z'], ['T_USER' => '-']); $ok('api: not signed in is 401, nothing changes', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 401 && (string) $pdo->query("SELECT subject FROM support_tickets WHERE id = $id")->fetchColumn() === 'New');
$r = $call(['act' => 'save', 'id' => $id, 'subject' => 'Z'], ['T_CAN' => '0']); $ok('api: a login without Back-Office is 403, nothing changes', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 403 && (string) $pdo->query("SELECT subject FROM support_tickets WHERE id = $id")->fetchColumn() === 'New');
$r = $call(['act' => 'save', 'id' => $id, 'subject' => 'Z'], ['T_CSRF' => '0']); $ok('api: no CSRF token is refused, nothing changes', !($r['ok'] ?? true) && (string) $pdo->query("SELECT subject FROM support_tickets WHERE id = $id")->fetchColumn() === 'New');
// r3b: merge, unmerge, link, task_all
$m1 = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'Dup 1', 'request' => 'R'], 'Code'); $m2 = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'Dup 2', 'request' => 'R'], 'Code');
$mi = fn (int $i) => $pdo->query("SELECT merged_into FROM support_tickets WHERE id = $i")->fetchColumn();
$r = $call(['act' => 'merge', 'id' => $id, 'others' => [$m1, $m2]]); $ok('api: merge puts each other ticket into this one and says how many', ($r['ok'] ?? false) && (int) $mi($m1) === $id && (int) $mi($m2) === $id && strpos($r['data']['message'], 'Merged 2 into') === 0, $r);
$r = $call(['act' => 'merge', 'id' => $m1, 'others' => [$id]]); $ok('api: merging into a merged ticket is refused with the Work queue\'s wording and nothing changes', !($r['ok'] ?? true) && strpos($r['error']['message'], 'is itself merged into') !== false && $mi($id) === null, $r);
$r = $call(['act' => 'merge', 'id' => $id, 'others' => []]); $ok('api: merge with nothing ticked is refused', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 422);
$r = $call(['act' => 'unmerge', 'id' => $id, 'others' => [$m1, $m2], 'reason' => 'merged by mistake']); $ok('api: unmerge restores them', ($r['ok'] ?? false) && $mi($m1) === null && $mi($m2) === null && strpos($r['data']['message'], 'Restored 2') === 0, $r);
$r = $call(['act' => 'link', 'id' => $id, 'others' => [$m1], 'how' => 'group', 'reason' => 'same listing']); $ok('api: link as a group', ($r['ok'] ?? false) && $r['data']['message'] === 'Linked 1 as a group.', $r);
$r = $call(['act' => 'link', 'id' => $id, 'others' => [$m1], 'how' => 'wait', 'reason' => 'needs its fix first']); $ok('api: link to wait goes through apply(): Diagnosing → Pending · Other ticket', ($r['ok'] ?? false) && $status() === 'Pending' && (string) $pdo->query("SELECT pending_kind FROM support_tickets WHERE id = $id")->fetchColumn() === 'ticket', $r);
$r = $call(['act' => 'link', 'id' => $id, 'others' => [$m2], 'how' => 'wait', 'reason' => 'needs its fix first']); $ok('api: a second wait while Pending is refused by the engine, nothing written', !($r['ok'] ?? true) && $status() === 'Pending', $r);
$t0 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn();
$r = $call(['act' => 'task_all', 'id' => $id, 'others' => [$m1, $m2], 'task' => 'Check the hours']); $ok('api: task_all adds the same task to each ticked ticket', ($r['ok'] ?? false) && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $t0 + 2 && $r['data']['message'] === 'Task added to 2 tickets.', $r);
$r = $call(['act' => 'task_all', 'id' => $id, 'others' => [$m1, 99999], 'task' => 'x']); $ok('api: task_all with an unknown ticket writes none', !($r['ok'] ?? true) && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $t0 + 2, $r);
$r = $call(['act' => 'merge', 'id' => $id, 'others' => [$m1]], ['T_CAN' => '0']); $ok('api: merge without Back-Office is 403', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 403 && $mi($m1) === null);
$r = $call(['act' => 'merge', 'id' => $id, 'others' => [$m1]], ['T_CSRF' => '0']); $ok('api: merge without the CSRF token is refused', !($r['ok'] ?? true) && $mi($m1) === null);
// r4a: unmerge and link need a reason; task_all reports its skips; diagnose, escalate, task_add, task_done, mark_done
$u1 = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'U1', 'request' => 'R'], 'Code'); $u2 = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'U2', 'request' => 'R'], 'Code');
$call(['act' => 'merge', 'id' => $u1, 'others' => [$u2]]);
$r = $call(['act' => 'unmerge', 'id' => $u1, 'others' => [$u2]]); $ok('api: unmerge with no reason is refused ("Say why") and stays merged', !($r['ok'] ?? true) && stripos($r['error']['message'], 'why') !== false && (int) $pdo->query("SELECT merged_into FROM support_tickets WHERE id = $u2")->fetchColumn() === $u1, $r);
$r = $call(['act' => 'unmerge', 'id' => $u1, 'others' => [$u2], 'reason' => 'by mistake']); $ok('api: unmerge with a reason restores it and the reason is on the thread', ($r['ok'] ?? false) && $pdo->query("SELECT merged_into FROM support_tickets WHERE id = $u2")->fetchColumn() === null && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $u2 AND body LIKE '%by mistake%'")->fetchColumn() === 1, $r);
$r = $call(['act' => 'link', 'id' => $u1, 'others' => [$u2], 'how' => 'group']); $ok('api: link with no reason is refused', !($r['ok'] ?? true) && stripos($r['error']['message'], 'why') !== false, $r);
$call(['act' => 'merge', 'id' => $u1, 'others' => [$u2]]);
$r = $call(['act' => 'task_all', 'id' => $u1, 'others' => [$u1, $u2], 'task' => 'Check']); $ok('api: task_all skips the merged ticket and says so (added 1, skipped named), not an error', ($r['ok'] ?? false) && $r['data']['added'] === 1 && strpos($r['data']['message'], 'Skipped: ') !== false && count($r['data']['skipped']) === 1, $r);
$call(['act' => 'unmerge', 'id' => $u1, 'others' => [$u2], 'reason' => 'again']);
$d1 = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'Diag one', 'request' => 'R', 'priority' => 1, 'tier' => 3], 'Code'); $dn = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d1")->fetchColumn();
$r = $call(['act' => 'diagnose', 'id' => $d1]); $ok('api: diagnose adds the two Diagnostic lines (here the ADR check isn\'t installed in the stub tree: "couldn\'t check", still 200) and moves nothing', ($r['ok'] ?? false) && $r['data']['run'] === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d1")->fetchColumn() === $dn + 2 && (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $d1")->fetchColumn() === 'Incoming', $r);
$r = $call(['act' => 'escalate', 'id' => $d1, 'reason' => 'x']); $ok('api: escalate from Incoming is refused with the engine\'s place, tier unchanged', !($r['ok'] ?? true) && (int) $pdo->query("SELECT tier FROM support_tickets WHERE id = $d1")->fetchColumn() === 3, $r);
$call(['act' => 'move', 'id' => $d1, 'event' => 'picked_up', 'reason' => 'mine', 'owner' => 'Jason']);
$r = $call(['act' => 'escalate', 'id' => $d1, 'reason' => '']); $ok('api: escalate with no reason is refused', !($r['ok'] ?? true) && stripos($r['error']['message'], 'why') !== false);
$r = $call(['act' => 'escalate', 'id' => $d1, 'reason' => 'money is touched']); $ok('api: escalate raises Critical III to IV, status Escalated, says so', ($r['ok'] ?? false) && $r['data']['message'] === 'Escalated to Critical IV.' && (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $d1")->fetchColumn() === 'Escalated', $r);
$call(['act' => 'move', 'id' => $d1, 'event' => 'higher_tier_acted', 'reason' => 'cleared']); $call(['act' => 'move', 'id' => $d1, 'event' => 'cause_found', 'reason' => 'found']);
$r = $call(['act' => 'task_add', 'id' => $d1, 'task' => 'Fix it']); $ok('api: task_add adds a task and a thread line', ($r['ok'] ?? false) && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $d1")->fetchColumn() === 1, $r);
$r = $call(['act' => 'task_add', 'id' => $d1, 'task' => '  ']); $ok('api: an empty task is refused', !($r['ok'] ?? true));
$call(['act' => 'move', 'id' => $d1, 'event' => 'tasks_set', 'reason' => 'set']);
$tid = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $d1")->fetchColumn();
$r = $call(['act' => 'mark_done', 'id' => $d1]); $ok('api: mark_done with an open task is refused ("1 of 1 task not done"), status unchanged', !($r['ok'] ?? true) && strpos($r['error']['message'], 'not done') !== false && (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $d1")->fetchColumn() === 'Resolving', $r);
$r = $call(['act' => 'task_done', 'id' => $id, 'task_id' => $tid, 'evidence' => 'seen']); $ok('api: task_done for a task on another ticket is refused', !($r['ok'] ?? true) && strpos($r['error']['message'], 'isn\'t on this ticket') !== false, $r);
$r = $call(['act' => 'task_done', 'id' => $d1, 'task_id' => $tid, 'evidence' => '']); $ok('api: task_done with no evidence is refused', !($r['ok'] ?? true));
$r = $call(['act' => 'task_done', 'id' => $d1, 'task_id' => $tid, 'evidence' => 'read /admin/x']); $ok('api: task_done with evidence marks it Done', ($r['ok'] ?? false) && (string) $pdo->query("SELECT status FROM support_tasks WHERE id = $tid")->fetchColumn() === 'Done', $r);
// #2263 Release A: the page's typed actions go through the one applier, each applied or refused with a thread line
$r = $call(['act' => 'actions', 'id' => $d1, 'actions' => [['type' => 'ruling', 'text' => 'Go on as asked', 'cite' => '0184', 'by' => 'Jason', 'said_at' => '2026-12-23T16:50:00Z', 'reason' => 'his words on the plan'], ['type' => 'set_field', 'field' => 'done_when', 'value' => 'x', 'reason' => 'no cite named']]]);
$ok('api: actions: each applied or refused, a thread line each', ($r['ok'] ?? false) && strpos((string) ($r['data']['message'] ?? $r['message'] ?? json_encode($r)), '1 of 2 applied') !== false && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d1 AND (body LIKE 'Applied (page, %): ruling:%' OR body LIKE 'Refused (page, %): set_field: a field is set with its cite%')")->fetchColumn() === 2, $r);
$r = $call(['act' => 'mark_done', 'id' => $d1]); $ok('api: mark_done with every task done moves Resolving → Verifying, by the signed-in name', ($r['ok'] ?? false) && $r['data']['message'] === 'Moved: Resolving → Verifying.' && (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $d1")->fetchColumn() === 'Verifying', $r);
foreach (['diagnose', 'escalate', 'task_add', 'task_done', 'mark_done'] as $act) { $r = $call(['act' => $act, 'id' => $d1, 'reason' => 'x', 'task' => 'x', 'task_id' => $tid, 'evidence' => 'x'], ['T_CAN' => '0']); if (!(!($r['ok'] ?? true) && ($r['http'] ?? 0) === 403)) { $ok('api: ' . $act . ' without Back-Office is 403', false, $r); } }
$ok('api: every r4a act is 403 without Back-Office', true);
// r4b: reply and inbound. A reply's send needs Notify, which this tree doesn't carry: the refusals before the send, and inbound, are the endpoint's to test here (r4b.php tests the send)
$nr = SupportQueue::open($pdo, ['channel' => 'System', 'category' => 'Request', 'area' => 'backoffice/orders', 'subject' => 'No account ticket', 'request' => 'x'], 'T');
$wr = SupportQueue::open($pdo, ['channel' => 'Customer', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 'Has account', 'request' => 'x', 'sender_uid' => 7, 'sent_by' => 'Maria'], 'T');
$tl = fn (int $i) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $i")->fetchColumn();
$r = $call(['act' => 'reply', 'id' => $wr, 'body' => '  ']); $ok('api: reply with nothing written is refused in words', !($r['ok'] ?? true) && $r['error']['message'] === 'Write the reply first.', $r);
$r = $call(['act' => 'reply', 'id' => $nr, 'body' => 'Hello']); $ok('api: reply on a ticket with no account says so and what to do instead', !($r['ok'] ?? true) && strpos($r['error']['message'], 'no account to write to') !== false && $tl($nr) === 1, $r);
$t0 = $tl($wr); $r = $call(['act' => 'reply', 'id' => $wr, 'body' => 'Write to jo@gmail.com about it']);
$ok('api: a reply with another person\'s email is refused by the privacy check, nothing written', !($r['ok'] ?? true) && strpos($r['error']['message'], 'email address') !== false && $tl($wr) === $t0, $r);
$r = $call(['act' => 'inbound', 'id' => $wr, 'body' => '  ']); $ok('api: inbound with nothing written is refused', !($r['ok'] ?? true));
SupportQueue::apply($pdo, $wr, 'picked_up', ['owner' => 'Maria', 'reason' => 'mine'], 'Maria'); SupportQueue::apply($pdo, $wr, 'pend', ['kind' => 'requester', 'detail' => 'Which listing?'], 'Maria');
$r = $call(['act' => 'inbound', 'id' => $wr, 'body' => 'The Sunrise Cafe one.', 'from' => 'Maria']);
$ok('api: inbound on a ticket Pending · Requester reply records the line and puts it back where it was', ($r['ok'] ?? false) && strpos($r['data']['message'], 'back in Diagnosing') !== false && (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $wr")->fetchColumn() === 'Diagnosing' && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $wr AND kind = 'inbound'")->fetchColumn() === 1, $r);
foreach (['reply', 'inbound'] as $act) { $r = $call(['act' => $act, 'id' => $wr, 'body' => 'x'], ['T_CAN' => '0']); $ok('api: ' . $act . ' without Back-Office is 403', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 403, $r); }
$ok('api: the endpoint file names no SQL and writes no status itself', !preg_match('/UPDATE|INSERT|DELETE/', (string) file_get_contents($web . '/api/support.php')));
foreach (glob($tmp . '/{*,*/*,*/*/*}', GLOB_BRACE) as $f) if (is_file($f)) unlink($f);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
