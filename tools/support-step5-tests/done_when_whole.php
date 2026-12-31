<?php
// #21221 (queue move 21221; machinery, Jason's rule move 20950): a support ticket's Done-when is never cut silently. set_field done_when keeps it
// whole up to SupportRun::DONE_WHEN_MAX (8,000 characters) and refuses past it, or past what Verify reads (20 items of up to 1,000 characters), with
// the limit named; a Done-when over Verify's read that came from elsewhere greys Verify (never a partial read); the thread line's preview says it
// is one; the packet carries it whole; the page's form takes it whole. Scenario: TRV-20261218-00002's case, a 9-item, ~3,000-character Done-when
// read whole. Real classes on MariaDB, the site copied as b2_verify.php copies it.
//   MYSQL_TEST_DSN=… MYSQL_TEST_USER=… php done_when_whole.php <site root>/app [<site root>/website] [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname($app) . '/website'; $out = rtrim($argv[3] ?? '', '/') ?: sys_get_temp_dir() . '/dww-' . bin2hex(random_bytes(3));   // the release check passes only <root>/app
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php done_when_whole.php <site root>/app [<site root>/website] [<out dir>]', ['app' => [$app, 'lib'], 'website' => [$web, '']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php done_when_whole.php <site root>/app [<site root>/website] [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$user = getenv('MYSQL_TEST_USER') ?: 'root';
@mkdir($out, 0777, true); $tmp = $out . '/site'; exec('rm -rf ' . escapeshellarg($tmp)); mkdir($tmp, 0777, true);
exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($tmp . '/app') . ' && cp -r ' . escapeshellarg($web) . ' ' . escapeshellarg($tmp . '/website'));
file_put_contents($tmp . '/app/data/support-paused.json', '{"why":"Jason, 2026-12-23: all task activity stops"}');   // as live: the queue is paused (Verify is code, not a task, so it still runs)
// the stand-ins: who is signed in comes from the T_ROLE cookie or environment (founder, or staff: a Back-Office person who is not the PM)
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { static $p = null; return $p ?: ($p = new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])); } public static function t(string $x): string { return $x; } }');
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access {
  public static function role(): string { return (string) ($_COOKIE["T_ROLE"] ?? (getenv("T_ROLE") ?: "founder")); }
  public static function canOpen(string $m): bool { return true; }
  public static function isFounder(): bool { return self::role() === "founder"; }
  public static function staff(): ?array { return ["role" => "general", "title" => self::role() === "pm" ? "Project Manager" : "Support agent", "status" => "active"]; }
  public static function can(string $a, array $d = []): array { return getenv("T_DENY") === "1" ? [false, "Needs a Manager or above"] : [true, ""]; }
}');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php";
final class Auth { public static function currentUser(): ?array { return ["id" => 7, "display_name" => Access::role() === "founder" ? "Jason" : "Sam"]; } }
final class Response {
  public static function requireMethod(string $m): void {}
  public static function requireCsrf(): void {}
  public static function jsonBody(): array { $b = getenv("T_BODY"); return json_decode($b !== false && $b !== "" ? $b : (string) file_get_contents("php://input"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true, "data" => $d]); exit; }
  public static function error(string $m, int $c = 400, string $k = "") { if (PHP_SAPI !== "cli") http_response_code($c); echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k]]); exit; }
}
require_once __DIR__ . "/admin/Access.php"; require_once __DIR__ . "/lib/Workspaces.php";');
// B2: GitHub stood in for every process (the endpoint and the router too): each dispatch is kept in <copy>/sent.jsonl; T_GH_DOWN=1 refuses it
file_put_contents($tmp . '/app/bootstrap.php', "\n" . 'require_once __DIR__ . "/lib/AuditClock.php"; AuditClock::$askFor = function (string $e, array $p) { file_put_contents(dirname(__DIR__) . "/sent.jsonl", json_encode([$e, $p]) . "\n", FILE_APPEND); return getenv("T_GH_DOWN") === "1" ? "GitHub said 500." : ""; };', FILE_APPEND);

require_once $tmp . '/app/bootstrap.php'; require_once $tmp . '/app/admin/widgets.php'; require_once $tmp . '/app/admin/support-ticket-console.php';
$pdo = Database::connection();
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::$follow = false;
$S = 'SupportQueue'; $R = 'SupportRun';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$mk = function (string $status = 'Verifying') use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'dashboard/support', 'subject' => 'A long Done-when', 'request' => 'The Done-when is read whole.', 'sent_by' => 'Senior CEO', 'priority' => 3, 'tier' => 2], 'Code');
    $pdo->exec('UPDATE support_tickets SET status = ' . $pdo->quote($status) . " WHERE id = $id");
    return $id;
};
$tk = fn (int $id) => $S::ticket($pdo, $id);
$lastLine = fn (int $id) => (string) $pdo->query('SELECT body FROM support_thread WHERE ticket_id = ' . $id . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
$lines = fn (int $id, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $id . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = [$ev, $p]; return ''; };
$set = fn (int $id, string $v, string $src = 'page') => $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'done_when', 'value' => $v, 'cite' => '#2263 support move 243', 'reason' => 'its full Done-when']], 'Jason', $src);

// TRV-20261218-00002's shape: 9 items, each a defined check, ~3,000 characters (its 2,000-character cut kept 5)
$items9 = [];
for ($i = 1; $i <= 9; $i++) $items9[] = rtrim($i . '. Item ' . $i . ': on /admin/dashboard/support the ticket shows "check ' . $i . '" at 1280 and 390, and tools/support-step5-tests/done_when_whole.php passes; ' . str_repeat('the evidence names the page, the account and the width it was read at. ', 4));
$dw9 = implode("\n", $items9);
$ok('scenario: the Done-when is 9 items and over 3,000 characters (over the old 2,000 cut)', count($items9) === 9 && mb_strlen($dw9) >= 3000 && mb_strlen($dw9) <= 4000, mb_strlen($dw9));

// ---- 1. set_field keeps it whole ----------------------------------------------------------------------------------------------------------
$id = $mk();
$r = $set($id, $dw9);
$ok('set_field: applied', ($r[0]['ok'] ?? false) === true, $r);
$ok('set_field: stored byte for byte (no 2,000 cut)', (string) $tk($id)['done_when'] === $dw9, mb_strlen((string) $tk($id)['done_when']));
$v = $R::verifyItems((string) $tk($id)['done_when']);
$ok('verifyItems: 9 items, each its whole line', count($v) === 9 && $v[8] === preg_replace('/^9\. /', '', $items9[8]), count($v));
$ok('doneWhenProblem: none for it', $R::doneWhenProblem($dw9) === '');
$al = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $id AND body LIKE 'Applied (%set done_when:%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$ok('thread line: its preview says it is one, with the whole size ("characters, 9 items in all")', strpos($al, 'characters, 9 items in all: the whole Done-when is in Details') !== false && mb_strlen($al) <= 2000, $al);
$ok('thread line: the cite and the why are kept (not cut off the end)', strpos($al, '(cite: #2263 support move 243)') !== false && strpos($al, '(why: its full Done-when)') !== false, $al);
$sent = [];
$pdo->exec("DELETE FROM support_thread WHERE ticket_id = $id AND body LIKE 'Verify sent by code%'");
$R::verifyNow($pdo, $id, 'Jason', 'read it whole', '');
$p = end($sent); $it = json_decode((string) ($p[1]['items'] ?? '[]'), true) ?: [];
$ok('verifyNow: sends 9 items, their texts the whole Done-when', count($it) === 9 && implode("\n", array_map(fn ($x) => $x['text'], $it)) === implode("\n", array_map(fn ($l) => preg_replace('/^\d\. /', '', $l), $items9)), count($it));
$ok('verifyNow: its line says "9 Done-when items"', $lines($id, 'Verify sent by code (call %): 9 Done-when items%') === 1);
$pk = $R::packet($pdo, ['id' => 0, 'ticket_id' => $id, 'task' => 'Verify each Done-when item', 'action' => 'verify', 'agent' => 'Verifier', 'status' => 'Queued', 'evidence' => '', 'next_step' => '']);
$ok('packet: carries the Done-when whole', (($pk['ticket']['done_when'] ?? null) === $dw9), mb_strlen((string) ($pk['ticket']['done_when'] ?? '')));
$pj = json_decode($R::packetJson($pk, 6000), true);
$ok('packetJson at a small limit: the Done-when is still whole (only files and old thread lines are shortened)', ($pj['ticket']['done_when'] ?? null) === $dw9);
// Undo keeps the old value whole
$dw2 = "1. A second Done-when\n2. Its second item";
$r2 = $set($id, $dw2); $lid = (int) ($r2[0]['line_id'] ?? 0);
$u = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => $lid, 'reason' => 'back to the whole one']], 'Jason', 'page');
$ok('Undo: the 3,000-character Done-when comes back whole', ($u[0]['ok'] ?? false) === true && (string) $tk($id)['done_when'] === $dw9, $u);

$ul = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $id AND body LIKE 'Applied (%): undo: line #%: Done-when back to%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$ok('Undo line: its preview says it is one ("9 items in all")', strpos($ul, 'characters, 9 items in all: the whole Done-when is in Details') !== false, $ul);
// a result with 5 of the 9 items it was sent: the other 4 are Unread, never all Go
$pdo->exec("DELETE FROM support_thread WHERE ticket_id = $id AND body LIKE 'Verify sent by code%'"); $sent = []; $R::verifyNow($pdo, $id, 'Jason', 'short result', ''); $c5 = (string) (end($sent)[1]['call'] ?? '');
$five = []; for ($i = 0; $i < 5; $i++) $five[] = ['n' => $i + 1, 'item' => preg_replace('/^\d\. /', '', $items9[$i]), 'verdict' => 'Go', 'evidence' => 'read at 1280 and 390'];
$r = $R::applyActions($pdo, $id, [['type' => 'verify', 'call' => $c5, 'run' => 'https://github.com/x/actions/runs/2', 'items' => $five]], 'support-live-read (workflow run 2)', 'code');
$unr = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id AND body LIKE 'Verify item % of 9 (call $c5): Unread: item % (not in the result)%not in this result: the read returned 5 of the 9 items%'")->fetchColumn();
$ok('short result: items 6 to 9 are Unread "of 9", naming 5 of 9', $unr === 4, [$unr, $r]);
$ok('short result: the ticket is not Resolved', (string) $tk($id)['status'] !== 'Resolved', $tk($id)['status']);

// ---- 2. Over a limit: refused with the limit named, nothing cut ---------------------------------------------------------------------------
$id2 = $mk(); $before = (string) $tk($id2)['done_when'];
$r = $set($id2, str_repeat('word ', 1601));
$ok('8,005 characters: refused, naming 8,000', ($r[0]['ok'] ?? true) === false && strpos($lastLine($id2), 'the limit is 8,000') !== false && strpos($lastLine($id2), 'Refused (') === 0, $lastLine($id2));
$ok('8,005 characters: the ticket\'s Done-when unchanged', (string) $tk($id2)['done_when'] === $before);
$r = $set($id2, implode("\n", array_map(fn ($i) => $i . '. check ' . $i, range(1, 21))));
$ok('21 items: refused, naming 20', ($r[0]['ok'] ?? true) === false && strpos($lastLine($id2), 'has 21 items; Verify reads up to 20') !== false, $lastLine($id2));
$r = $set($id2, "1. short\n2. " . str_repeat('y', 1001));
$ok('an item of 1,001 characters: refused, naming item 2 and 1,000', ($r[0]['ok'] ?? true) === false && strpos($lastLine($id2), 'the Done-when\'s item 2 is 1,001 characters; Verify reads up to 1,000 characters an item') !== false, $lastLine($id2));
$ok('exactly at the limits (20 items, 1,000 characters an item, under 8,000): applied whole', ($set($id2, implode("\n", array_fill(0, 7, str_repeat('z', 1000))))[0]['ok'] ?? false) === true && mb_strlen((string) $tk($id2)['done_when']) === 7006);
$r = $set($id2, str_repeat('é', 1000) . "\n" . str_repeat('ü', 1000) . "\n" . str_repeat('ß', 1000), 'code');
$ok('multibyte: counted in characters, stored whole', ($r[0]['ok'] ?? false) === true && mb_strlen((string) $tk($id2)['done_when']) === 3002, $r);

// the Undo keeps old and new whole: a pair over TEXT's 65,535 bytes (less undo()'s own 512) is refused, naming it, never stored half
// (8,000 characters twice fit, so only an old value written past the limit by other code can meet it: 16,000 four-byte characters, ~64 KB)
$idU = $mk(); $big = implode("\n", array_fill(0, 16, str_repeat('😀', 999)));
$pdo->exec('UPDATE support_tickets SET done_when = ' . $pdo->quote($big) . " WHERE id = $idU");
$r = $set($idU, implode("\n", array_fill(0, 8, str_repeat('🙂', 999))));
$ok('Undo bytes: old + new over 65,535 bytes: refused, naming it; the Done-when unchanged', ($r[0]['ok'] ?? true) === false && strpos($lastLine($idU), 'over the 65,535 bytes its Undo keeps') !== false && (string) $tk($idU)['done_when'] === $big, $lastLine($idU));

// ---- 3. Over Verify's read from elsewhere: Verify is greyed, never a partial read ------------------------------------------------------------
$id3 = $mk(); $pdo->exec('UPDATE support_tickets SET done_when = ' . $pdo->quote(implode("\n", array_map(fn ($i) => 'check ' . $i, range(1, 23)))) . " WHERE id = $id3");
$why = $R::verifyWhy($pdo, $tk($id3));
$ok('verifyWhy: names it ("has 23 items; Verify reads up to 20")', strpos($why, 'Verify is held: this Done-when has 23 items and Verify reads up to 20. Join some items or split the ticket (nothing was cut). Details, Done-when ✎ fixes it.') === 0, $why);
$sent = []; $thrown = '';
try { $R::verifyNow($pdo, $id3, 'Jason', '', ''); } catch (Throwable $x) { $thrown = $x->getMessage(); }
$ok('verifyNow: refused with that reason, nothing sent', strpos($thrown, 'Verify is held: this Done-when has 23 items') === 0 && !$sent, $thrown);
$held = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id AND body LIKE 'Question to the Project Manager: Verify is held: this Done-when has 23 items and Verify reads up to 20. Join some items or split the ticket (nothing was cut). Will you shorten or split the Done-when%'")->fetchColumn();
$ok('held: one question to the Project Manager on the thread, naming the limit (never a silent wait)', $held($id3) === 1, $held($id3));
$R::verifyWhy($pdo, $tk($id3)); $S::verifyOnEntry($pdo, $id3, '');
$ok('held: said once for that Done-when (the page, a second look and the Verifying tick add none)', $held($id3) === 1, $held($id3));
$al = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE '%Done-when is over what Verify reads%'")->fetchColumn();
$ok('held: one system ticket for the Project Manager (failure is a ticket)', $al === 1, $al);
$pdo->exec('UPDATE support_tickets SET done_when = ' . $pdo->quote(implode("\n", array_map(fn ($i) => 'check ' . $i, range(1, 24)))) . " WHERE id = $id3");
$R::verifyWhy($pdo, $tk($id3));
$ok('held: a different over-limit Done-when is said again (once)', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id3 AND body LIKE 'Question to the Project Manager: Verify is held: this Done-when has 24 items%'")->fetchColumn() === 1);
$pdo->exec('UPDATE support_tickets SET done_when = ' . $pdo->quote(implode("\n", array_map(fn ($i) => 'check ' . $i, range(1, 23)))) . " WHERE id = $id3");
// CTO Build must-fix: a hand-run result of 20 Go on a held 23-item Done-when never resolves it: items 21 to 23 are Unread
$g20 = []; for ($i = 1; $i <= 20; $i++) $g20[] = ['n' => $i, 'item' => 'check ' . $i, 'verdict' => 'Go', 'evidence' => 'read'];
$R::applyActions($pdo, $id3, [['type' => 'verify', 'call' => 'sv-hand-2387-1', 'run' => 'https://github.com/' . $R::VERIFY_REPO . '/actions/runs/77', 'by' => 'session_x', 'items' => $g20]], 'support-live-read (workflow run 77)', 'code');
$u3 = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id3 AND body LIKE 'Verify item % of 23 (call sv-hand-2387-1): Unread: item % (not in the result)%'")->fetchColumn();
$ok('hand-run on a held Done-when: 20 Go of 23 lines: items 21-23 Unread "of 23", not Resolved', $u3 === 3 && (string) $tk($id3)['status'] !== 'Resolved', [$u3, $tk($id3)['status']]);
$h = tv_support_ticket_page($pdo, $tk($id3));
$ok('page: "Done-when now" lists all 23 lines (no 20-item cap on the page)', preg_match('/<b>Done-when now<\/b> <span class="ts">\(23 items, from the ticket\)<\/span>/', $h) === 1 && substr_count($h, ' <b>· not read by Verify</b></li>') === 3 && strpos($h, '<li class="st-dwov">check 21 <b>· not read by Verify</b></li>') !== false);
$idR = $mk('Resolved'); $pdo->exec('UPDATE support_tickets SET done_when = ' . $pdo->quote(implode("\n", array_map(fn ($i) => 'check ' . $i, range(1, 22)))) . " WHERE id = $idR");
tv_support_ticket_page($pdo, $tk($idR)); $R::verifyWhy($pdo, $tk($idR));
$ok('held: a Resolved ticket\'s page view writes no question and opens no ticket (only Resolving and Verifying)', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $idR AND body LIKE 'Question to the Project Manager: Verify is held%'")->fetchColumn() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE '%Done-when is over what Verify reads%'")->fetchColumn() === 2);
$ok('page: "Done-when now" says it is held and why', strpos($h, 'data-st-dwover>Verify is held: this Done-when has 23 items and Verify reads up to 20. Join some items or split the ticket (nothing was cut). <button class="st-ic" type="button" data-st="dwfix"') !== false);

// ---- 4. The page's form takes it whole ------------------------------------------------------------------------------------------------------
$h = tv_support_ticket_page($pdo, $tk($id));
$ok('page: the Done-when box has no browser cut (no maxlength: the server refuses past 8,000, naming it)', strpos($h, '<textarea id="dw-text" rows="5" data-spell') !== false && strpos($h, 'maxlength="2000" data-spell>') === false);
$ok('page: the box says its limits', strpos($h, 'Up to 8,000 characters; Verify reads up to 20 items of up to 1,000 characters each.') !== false);
$ok('page: "Done-when now" lists all 9 items', preg_match('/<b>Done-when now<\/b> <span class="ts">\(9 items, from the ticket\)<\/span>/', $h) === 1 && strpos($h, 'data-st-dwover') === false);

// ---- 5. The router for done_when_whole.mjs (the page at 1280 and 390, b2_verify.php's) --------------------------------------------------------
$id4 = $mk(); $set($id4, $dw9); $id5 = $mk(); $set($id5, $dw9);
file_put_contents($tmp . '/router.php', '<?php
$u = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); putenv("TV_TEST=1");
if (preg_match("#^/js/[a-z0-9-]+\\.js$#", $u)) { header("Content-Type: text/javascript"); readfile(__DIR__ . "/website" . $u); return true; }
if ($u === "/api/auth/session.php") { header("Content-Type: application/json"); echo "{\"csrf_token\":\"t\"}"; return true; }
require_once __DIR__ . "/app/bootstrap.php"; require_once __DIR__ . "/app/lib/SupportRun.php";
if ($u === "/api/support.php") { header("Content-Type: application/json"); require __DIR__ . "/website/api/support.php"; return true; }
if ($u === "/back") { $d = json_decode((string) file_get_contents("php://input"), true); header("Content-Type: application/json"); echo json_encode(SupportRun::fromGit(Database::connection(), json_encode(["moves" => [$d]]))); return true; }
if (preg_match("#^/ticket/(\\d+)$#", $u, $m)) {
  require_once __DIR__ . "/app/admin/widgets.php"; require_once __DIR__ . "/app/admin/support-ticket-console.php";
  $pdo = Database::connection(); $t = SupportQueue::ticket($pdo, (int) $m[1]);
  echo "<!doctype html><html><head><meta charset=utf-8><meta name=viewport content=\"width=device-width,initial-scale=1\"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style><script src=\"/js/tv-ask.js\"></script><script src=\"/js/tv-time.js\"></script></head><body><div class=wrap>" . tv_support_ticket_page($pdo, $t) . "</div></body></html>";
  return true;
}
http_response_code(404); echo "not here"; return true;');
file_put_contents($out . '/dww.json', json_encode(['root' => $tmp, 'tickets' => [1280 => $id4, 390 => $id5], 'held' => $id3, 'dw9' => $dw9]));
echo "\n" . $n . ' checks, ' . $fails . " failed\n";
exit($fails ? 1 : 0);
