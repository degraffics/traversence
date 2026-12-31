<?php
// #2263 Release B1: the ticket page's own actions (app/admin/support-ticket-console.php → website/api/support.php → SupportRun::applyActions):
// ✎ Done-when (with its citation), Tier (the Project Manager and the Founder only), Withdraw task, Record ruling (quoted words, who, when); each
// with its reason, a thread line holding the old value, and Undo. Real classes on MariaDB, in a copy of the site with Auth, Response, Access and
// Database stood in. Part 1 checks the applier and the endpoint here; then it writes a router for b1_actions.mjs (Chromium at 1280 and 390).
//   MYSQL_TEST_DSN=… MYSQL_TEST_USER=… php b1_actions.php <site root>/app [<site root>/website] [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname($app) . '/website'; $out = rtrim($argv[3] ?? '', '/') ?: sys_get_temp_dir() . '/b1-' . bin2hex(random_bytes(3));   // the release check passes only <root>/app
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php b1_actions.php <site root>/app [<site root>/website] [<out dir>]', ['app' => [$app, 'lib'], 'website' => [$web, '']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php b1_actions.php <site root>/app [<site root>/website] [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$user = getenv('MYSQL_TEST_USER') ?: 'root';
@mkdir($out, 0777, true); $tmp = $out . '/site'; exec('rm -rf ' . escapeshellarg($tmp)); mkdir($tmp, 0777, true);
exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($tmp . '/app') . ' && cp -r ' . escapeshellarg($web) . ' ' . escapeshellarg($tmp . '/website'));
file_put_contents($tmp . '/app/data/support-paused.json', '{"why":"b1 test: no runner starts"}');   // the page's own actions only: no runner starts here (tasks stay Queued)
// the stand-ins: who is signed in comes from the T_ROLE cookie or environment (founder, or staff: a Back-Office person who is not the PM)
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { static $p = null; return $p ?: ($p = new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export((string) (getenv('MYSQL_TEST_PASS') ?: ''), true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])); } public static function t(string $x): string { return $x; } }');
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access {
  public static function role(): string { return (string) ($_COOKIE["T_ROLE"] ?? (getenv("T_ROLE") ?: "founder")); }
  public static function canOpen(string $m): bool { return true; }
  public static function isFounder(): bool { return self::role() === "founder"; }
  public static function staff(): ?array { return (self::role() === "founder" ? ["id" => (int) getenv("T_FOUNDER_STAFF"), "user_id" => 7] : []) + ["role" => "general", "title" => self::role() === "pm" ? "Project Manager" : "Support agent", "status" => "active"]; }
  public static function can(string $a, array $d = []): array { return getenv("T_DENY") === "1" ? [false, "Needs a Manager or above"] : [true, ""]; }
}');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php";
final class Auth { public static function currentUser(): ?array { return ["id" => 7, "display_name" => Access::role() === "founder" ? "Jason" : "Sam"]; } public static function currentUserId(): ?int { return 7; } }   // currentUserId: asked by the page of #2531 (its drafts)
final class Response {
  public static function requireMethod(string $m): void {}
  public static function requireCsrf(): void {}
  public static function jsonBody(): array { $b = getenv("T_BODY"); return json_decode($b !== false && $b !== "" ? $b : (string) file_get_contents("php://input"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true] + $d); exit; }   // #2528: the real shape (app/lib/Response.php: data at the top level)
  public static function error(string $m, int $c = 400, string $k = "") { if (PHP_SAPI !== "cli") http_response_code($c); echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k]]); exit; }
}
require_once __DIR__ . "/admin/Access.php"; require_once __DIR__ . "/lib/Workspaces.php";');

require_once $tmp . '/app/bootstrap.php'; require_once $tmp . '/app/admin/widgets.php'; require_once $tmp . '/app/admin/support-ticket-console.php';
$pdo = Database::connection();
require_once __DIR__ . '/founder_login.php'; putenv('T_FOUNDER_STAFF=' . (int) tv_founder_account($pdo, 7)['id']);   // #2481: the Founder is signed in on his own account, found by its id
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::$follow = false;
$S = 'SupportQueue'; $R = 'SupportRun';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$call = function (array $body, string $role = 'founder') use ($tmp) {
    $e = ['PATH' => getenv('PATH') ?: '/usr/bin', 'T_ROLE' => $role, 'T_BODY' => json_encode($body), 'T_DENY' => getenv('T_DENY') === '1' ? '1' : '0'];
    $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['raw' => $o . $err];
};
$mk = function () use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'dashboard/support', 'subject' => 'The ticket page\'s own actions', 'request' => 'The Founder acts on a ticket from its page.', 'sent_by' => 'Senior CEO', 'priority' => 3, 'tier' => 2], 'Code');
    $S::addTask($pdo, $id, 'Check the page at 1280 and 390', 'task', 'Design reviewer', 'Code'); $S::addTask($pdo, $id, 'A task no longer needed', 'task', 'Support agent', 'Code');
    return $id;
};
$line = fn (int $id, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $id . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$lastLine = fn (int $id) => $pdo->query('SELECT * FROM support_thread WHERE ticket_id = ' . $id . ' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$tk = fn (int $id) => $S::ticket($pdo, $id);
$taskRow = fn (int $id) => $pdo->query('SELECT * FROM support_tasks WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);

// ---- 1. The applier, as a person on the page (source page) ---------------------------------------------------------------------------------
$id = $mk(); [$t1, $t2] = array_map('intval', $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $id ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
$col = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_thread' AND COLUMN_NAME = 'undo_data'")->fetchColumn();
SupportQueue::ensureTaskColumns($pdo);
$ok('schema: support_thread.undo_data is added once, guarded (safe twice, R34)', $col === 1 && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_thread' AND COLUMN_NAME = 'undo_data'")->fetchColumn() === 1);
foreach ([['set_field', ['field' => 'done_when', 'value' => 'x', 'cite' => 'c']], ['ruling', ['text' => 'Go on', 'by' => 'Jason', 'said_at' => '2026-12-23T16:50:00Z']], ['task_withdraw', ['task_id' => $t2]], ['undo', ['line_id' => 1]]] as [$ty, $a]) {
    $r = $R::applyActions($pdo, $id, [['type' => $ty] + $a], 'Jason', 'page');
    $ok("page: $ty with no reason is refused (\"Say why\") with its thread line", !$r[0]['ok'] && strpos($r[0]['line'], 'Say why') !== false && $line($id, 'Refused (page, Jason): ' . $ty . ': Say why%') === 1, $r);
}
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'done_when', 'value' => "One\nTwo", 'reason' => 'the plan']], 'Jason', 'page');
$ok('Done-when: no citation is refused (a Done-when names the ruling or approval it carries out)', !$r[0]['ok'] && strpos($r[0]['line'], 'ruling or approval') !== false && trim((string) $tk($id)['done_when']) === '', $r);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'done_when', 'value' => "Item one\nItem two", 'cite' => '#2263 move 20636', 'reason' => 'the approved plan']], 'Jason', 'page');
$l = $lastLine($id); $u = $R::undoOf($l);
$ok('Done-when: set with its citation and reason; the line holds the old value ("was: none set") and an undo record', $r[0]['ok'] && (string) $tk($id)['done_when'] === "Item one\nItem two" && strpos($l['body'], '(was: none set on the ticket) (cite: #2263 move 20636) (why: the approved plan)') !== false && $u && $u['field'] === 'done_when' && $u['old'] === null && (int) $r[0]['line_id'] === (int) $l['id'], [$r, $l]);
$dwLine = (int) $l['id'];
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'done_when', 'value' => 'Item three', 'cite' => 'move 20640', 'reason' => 'narrowed']], 'Jason', 'page'); $dw2 = (int) $r[0]['line_id'];
$ok('Done-when: a second change\'s line holds the first value as its old one', $r[0]['ok'] && strpos($lastLine($id)['body'], '(was: Item one Item two)') === false && strpos($lastLine($id)['body'], "(was: Item one\nItem two)") !== false, $lastLine($id)['body']);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $dwLine, 'reason' => 'wrong order']], 'Jason', 'page');
$ok('Undo: refused when the value has changed since ("undo the later change first"), nothing changes', !$r[0]['ok'] && strpos($r[0]['line'], 'later change first') !== false && (string) $tk($id)['done_when'] === 'Item three', $r);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $dw2, 'reason' => 'too narrow']], 'Jason', 'page');
$ok('Undo: the later change undone first: the Done-when is back, its own thread line says so', $r[0]['ok'] && (string) $tk($id)['done_when'] === "Item one\nItem two" && $line($id, 'Applied (page, Jason): undo: line #' . $dw2 . ': Done-when back to Item one%(why: too narrow)') === 1, $r);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $dw2, 'reason' => 'again']], 'Jason', 'page');
$ok('Undo: a line undone once can\'t be undone again', !$r[0]['ok'] && strpos($r[0]['line'], 'already undone') !== false, $r);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $dwLine, 'reason' => 'start again']], 'Jason', 'page');
$ok('Undo: then the first: the ticket\'s own Done-when is empty again (NULL), as before', $r[0]['ok'] && $tk($id)['done_when'] === null, $tk($id)['done_when']);
// Tier
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'tier', 'value' => 4, 'reason' => 'a high-risk area']], 'Jason', 'page');
$l = $lastLine($id);
$ok('Tier: a person sets it with a reason (no cite needed); the line says II → IV (was: II)', $r[0]['ok'] && (int) $tk($id)['tier'] === 4 && strpos($l['body'], 'set tier II → IV (was: II) (why: a high-risk area)') !== false && $R::undoOf($l)['old'] === 2, $l['body']);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'tier', 'value' => 4, 'reason' => 'same']], 'Jason', 'page');
$ok('Tier: setting the tier it already has is refused (no empty line of change)', !$r[0]['ok'] && strpos($r[0]['line'], 'already IV') !== false);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $l['id'], 'reason' => 'not high-risk after all']], 'Jason', 'page');
$ok('Tier: Undo puts it back to II, with its line', $r[0]['ok'] && (int) $tk($id)['tier'] === 2 && $line($id, '%undo: line #' . $l['id'] . ': tier back to II (was: IV)%') === 1, $r);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'tier', 'value' => 3]], 'the Project Manager', 'agent');
$ok('Tier: the Project Manager\'s agent (code, source agent) still needs its cite, as A1 had it', !$r[0]['ok'] && strpos($r[0]['line'], 'a field is set with its cite') !== false && (int) $tk($id)['tier'] === 2);
// Withdraw
$before = $taskRow($t2);
$r = $R::applyActions($pdo, $id, [['type' => 'task_withdraw', 'task_id' => $t2, 'reason' => 'the first task covers it']], 'Jason', 'page'); $wl = (int) $r[0]['line_id'];
$ok('Withdraw: the task is Withdrawn with its reason; the line names its status before ("was: Queued")', $r[0]['ok'] && $taskRow($t2)['status'] === 'Withdrawn' && strpos($lastLine($id)['body'], '(was: ' . $before['status'] . ')') !== false && $R::undoOf($lastLine($id))['old']['status'] === $before['status'], [$r, $before['status']]);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $wl, 'reason' => 'it is needed']], 'Jason', 'page');
$a = $taskRow($t2);
$ok('Withdraw: Undo gives the task back its status, next step and call as they were', $r[0]['ok'] && $a['status'] === $before['status'] && (string) $a['next_step'] === (string) $before['next_step'] && (string) $a['call_id'] === (string) $before['call_id'] && $a['done_at'] === $before['done_at'], [$r, $a]);
// Ruling
$r = $R::applyActions($pdo, $id, [['type' => 'ruling', 'text' => 'Yes it matches. So go, push to live asap.', 'reason' => 'his approval of the plan']], 'Jason', 'page');
$ok('Ruling: from the page it names who said it and when', !$r[0]['ok'] && strpos($r[0]['line'], 'who said it and when') !== false);
$r = $R::applyActions($pdo, $id, [['type' => 'ruling', 'text' => 'Go on with it', 'by' => 'Jason', 'said_at' => gmdate('c', time() + 7200), 'reason' => 'x']], 'Jason', 'page');
$ok('Ruling: a "when" ahead of now is refused', !$r[0]['ok'] && strpos($r[0]['line'], 'not ahead of time') !== false);
$r = $R::applyActions($pdo, $id, [['type' => 'ruling', 'text' => 'Yes it matches. So go, push to live asap.', 'by' => 'Jason (the Founder)', 'said_at' => '2026-12-23T16:50:00Z', 'cite' => '#2263 move 20636', 'reason' => 'his approval of the plan']], 'Jason', 'page'); $rl = (int) $r[0]['line_id'];
$ok('Ruling: the quoted words, who and when (ISO, shown in the viewer\'s zone), the cite and why', $r[0]['ok'] && strpos($lastLine($id)['body'], 'ruling: by Jason (the Founder), 2026-12-23T16:50:00Z: "Yes it matches. So go, push to live asap." (cite: #2263 move 20636) (why: his approval of the plan)') !== false, $lastLine($id)['body']);
$pk = $R::packet($pdo, ['id' => $t1, 'ticket_id' => $id, 'action' => 'task', 'task' => 'x', 'next_step' => '', 'agent' => 'Support agent']);
$ok('Ruling: it reaches the packet\'s rulings', count(array_filter($pk['ticket']['rulings'] ?? [], fn ($x) => strpos($x, 'push to live asap') !== false)) === 1, $pk['ticket']['rulings'] ?? $pk);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $rl, 'reason' => 'recorded on the wrong ticket']], 'Jason', 'page');
$pk = $R::packet($pdo, ['id' => $t1, 'ticket_id' => $id, 'action' => 'task', 'task' => 'x', 'next_step' => '', 'agent' => 'Support agent']);
$ok('Ruling: Undo withdraws it: its line stays (marked undone), the packet no longer carries it', $r[0]['ok'] && count(array_filter($pk['ticket']['rulings'] ?? [], fn ($x) => strpos($x, 'push to live asap') !== false)) === 0 && !empty($R::undoOf($pdo->query("SELECT * FROM support_thread WHERE id = $rl")->fetch(PDO::FETCH_ASSOC))['undone']));
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $pdo->query("SELECT MIN(id) FROM support_thread WHERE ticket_id = $id")->fetchColumn(), 'reason' => 'x']], 'Jason', 'page');
$ok('Undo: a line with nothing to undo (Received) is refused', !$r[0]['ok'] && strpos($r[0]['line'], 'nothing to undo') !== false);

// ---- 2. The endpoint: the tier is the Project Manager's and the Founder's --------------------------------------------------------------------
$id2 = $mk();
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'tier', 'value' => 3, 'reason' => 'x']]], 'staff');
$ok('api: a Back-Office person who is not the PM or the Founder is refused the tier, with the reason; nothing changes', !($r['ok'] ?? true) && strpos($r['error']['message'], 'Only the Project Manager or the Founder') !== false && (int) $tk($id2)['tier'] === 2, $r);
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'tier', 'value' => 3, 'reason' => 'its area']]], 'pm');
$ok('api: the Project Manager sets it', ($r['ok'] ?? false) && (int) $tk($id2)['tier'] === 3 && strpos($r['message'], 'Undo is on its thread line') !== false, $r);
$tl = (int) $r['results'][0]['line_id'];
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'undo', 'line_id' => $tl, 'reason' => 'x']]], 'staff');
$ok('api: the Undo of a tier change is gated the same way', !($r['ok'] ?? true) && (int) $tk($id2)['tier'] === 3, $r);
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'done_when', 'value' => 'It shows', 'cite' => 'move 1', 'reason' => 'asked']]], 'staff');
$ok('api: anyone on the page may set the Done-when with its citation and reason', ($r['ok'] ?? false) && (string) $tk($id2)['done_when'] === 'It shows', $r);
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'done_when', 'value' => 'It shows', 'cite' => 'move 1', 'reason' => 'again']]], 'founder');
$ok('api: one page action\'s refusal is the page\'s error, in plain words', !($r['ok'] ?? true) && $r['error']['message'] === 'the Done-when is already that', $r);
putenv('T_DENY=1'); $r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'tier', 'value' => 4, 'reason' => 'x']]], 'founder'); putenv('T_DENY');
$ok('api: a saved permission (Access::can(\'support.tier\')) that refuses is the reason given', !($r['ok'] ?? true) && strpos($r['error']['message'], 'Needs a Manager') !== false && (int) $tk($id2)['tier'] === 3, $r);

$R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'done_when', 'value' => "Item one\nItem two", 'cite' => '#2263 move 20636', 'reason' => 'set again for the page']], 'Jason', 'page');
// ---- 3. The page --------------------------------------------------------------------------------------------------------------------------
$h = tv_support_ticket_page($pdo, $tk($id)); file_put_contents($out . '/page.html', $h);
$ok('page: DETAILS has Tier with ✎ and Done-when as one line ("2 items · from the ticket") with its ▾ fold and ✎', strpos($h, '<th>Tier</th><td class="tr"><span class="tv" id="st-tierv">II</span><button class="st-ic" type="button" data-st="tieredit" title="Change the tier"') !== false && strpos($h, '<span class="dwl">2 items · from the ticket</span>') !== false && strpos($h, 'id="st-dwf" hidden') !== false && strpos($h, 'data-st="dwedit"') !== false);
$ok('page: the Done-when\'s full text is in its fold, never cut', strpos($h, '<p>Item one<br />' . "\n" . 'Item two</p>') !== false);
$ok('page: Record ruling (desktop row and the phone\'s ⋯), Withdraw on an open task\'s fold, Undo on undoable lines, "Undone" on undone ones', substr_count($h, 'data-st="ruling"') === 2 && substr_count($h, 'data-st="twd"') === 2 && strpos($h, 'data-st="undo"') !== false && strpos($h, '<span class="chip">Undone</span>') !== false);
$ok('page: a ruling\'s "when" is a <time> in the viewer\'s zone, no fixed UTC (R27)', strpos($h, '<time datetime="2026-12-23T16:50:00Z" data-tv-time data-tv-short>') !== false && stripos(strip_tags($h), '16:50:00Z') === false);
putenv('T_ROLE=staff'); $_COOKIE = []; $h2 = tv_support_ticket_page($pdo, $tk($id2)); putenv('T_ROLE');
$ok('page: for anyone else the tier\'s ✎ (and a tier line\'s Undo) is greyed with the reason, never hidden (R14, R23)', strpos($h2, 'data-st="tieredit" disabled title="Only the Project Manager or the Founder sets the tier"') !== false && strpos($h2, 'id="st-tierform"') === false && preg_match('/data-st="undo" data-lid="' . $tl . '" disabled title="Only the Project Manager/', $h2) === 1);

// ---- 4. The router for b1_actions.mjs: the page and the endpoint on one PHP server ------------------------------------------------------------
$id3 = $mk(); $pdo->exec("UPDATE support_tickets SET done_when = 'The Founder can do all four actions at 1280 and 390' WHERE id = $id3");
file_put_contents($tmp . '/router.php', '<?php
$u = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); putenv("TV_TEST=1");
if (preg_match("#^/js/[a-z0-9-]+\\.js$#", $u)) { header("Content-Type: text/javascript"); readfile(__DIR__ . "/website" . $u); return true; }
if ($u === "/api/auth/session.php") { header("Content-Type: application/json"); echo "{\"csrf_token\":\"t\"}"; return true; }
if ($u === "/api/support.php") { header("Content-Type: application/json"); require __DIR__ . "/website/api/support.php"; return true; }
if (preg_match("#^/ticket/(\\d+)$#", $u, $m)) {
  require_once __DIR__ . "/app/bootstrap.php"; require_once __DIR__ . "/app/admin/widgets.php"; require_once __DIR__ . "/app/admin/support-ticket-console.php";
  $pdo = Database::connection(); $t = SupportQueue::ticket($pdo, (int) $m[1]);
  echo "<!doctype html><html><head><meta charset=utf-8><meta name=viewport content=\"width=device-width,initial-scale=1\"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style><script src=\"/js/tv-ask.js\"></script><script src=\"/js/tv-time.js\"></script></head><body><div class=wrap>" . tv_support_ticket_page($pdo, $t) . "</div></body></html>";
  return true;
}
http_response_code(404); echo "not here"; return true;');
file_put_contents($out . '/b1.json', json_encode(['root' => $tmp, 'ticket' => $id3, 'other' => $id2]));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
