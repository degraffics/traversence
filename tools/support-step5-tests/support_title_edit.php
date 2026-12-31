<?php
// #2563 (support queue release 3c; design #2487 B15): the ticket title's pencil, with a reason and Undo. Real classes on MariaDB, in a copy of the
// site with Auth, Response, Access and Database stood in (as b1_actions.php). Part 1: the stored title column, safe twice (R34); the applier
// (set_field title, from the page only, with its reason; its thread line keeps the old and the new title; Undo, and Undo's order). Part 2: the
// endpoint, including a private ticket for staff outside it (refused, nothing changes) and Find a ticket by the new title. Part 3: the page
// (the pencil at both widths, its form, greyed on a merged ticket) and the tab (the title only for a login that reads it in full). Then it
// writes a router for support_title_edit.mjs (Chromium at 1280 and 390).
//   MYSQL_TEST_DSN=… php support_title_edit.php <site root>/app [<site root>/website] [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname($app) . '/website'; $out = rtrim($argv[3] ?? '', '/') ?: sys_get_temp_dir() . '/ttl-' . bin2hex(random_bytes(3));
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php support_title_edit.php <site root>/app [<site root>/website] [<out dir>]', ['app' => [$app, 'lib'], 'website' => [$web, '']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php support_title_edit.php <site root>/app [<site root>/website] [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$user = getenv('MYSQL_TEST_USER') ?: 'root';
@mkdir($out, 0777, true); $tmp = $out . '/site'; exec('rm -rf ' . escapeshellarg($tmp)); mkdir($tmp, 0777, true);
exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($tmp . '/app') . ' && cp -r ' . escapeshellarg($web) . ' ' . escapeshellarg($tmp . '/website'));
file_put_contents($tmp . '/app/data/support-paused.json', '{"why":"title test: no runner starts"}');
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { static $p = null; return $p ?: ($p = new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export((string) (getenv('MYSQL_TEST_PASS') ?: ''), true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])); } public static function t(string $x): string { return $x; } }');
// who is signed in: the T_ROLE cookie or environment (founder; pm; staff: a Support agent who is not the PM)
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access {
  public static function role(): string { return (string) ($_COOKIE["T_ROLE"] ?? (getenv("T_ROLE") ?: "founder")); }
  public static function canOpen(string $m): bool { return true; }
  public static function isFounder(): bool { return self::role() === "founder"; }
  public static function staff(): ?array { return (self::role() === "founder" ? ["id" => (int) getenv("T_FOUNDER_STAFF"), "user_id" => 7] : []) + ["role" => "general", "title" => self::role() === "pm" ? "Project Manager" : "Support agent", "status" => "active"]; }
  public static function can(string $a, array $d = []): array { return [true, ""]; }
}');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php";
final class Auth { public static function currentUser(): ?array { return ["id" => 7, "display_name" => Access::role() === "founder" ? "Jason" : "Sam"]; } public static function currentUserId(): ?int { return 7; } }
final class Response {
  public static function requireMethod(string $m): void {}
  public static function requireCsrf(): void {}
  public static function jsonBody(): array { $b = getenv("T_BODY"); return json_decode($b !== false && $b !== "" ? $b : (string) file_get_contents("php://input"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true] + $d); exit; }
  public static function error(string $m, int $c = 400, string $k = "") { if (PHP_SAPI !== "cli") http_response_code($c); echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k]]); exit; }
}
require_once __DIR__ . "/admin/Access.php"; require_once __DIR__ . "/lib/Workspaces.php";');

require_once $tmp . '/app/bootstrap.php'; require_once $tmp . '/app/admin/widgets.php'; require_once $tmp . '/app/admin/support-ticket-console.php';
$pdo = Database::connection();
require_once __DIR__ . '/founder_login.php'; putenv('T_FOUNDER_STAFF=' . (int) tv_founder_account($pdo, 7)['id']);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::$follow = false;
$S = 'SupportQueue'; $R = 'SupportRun';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$call = function (array $body, string $role = 'founder') use ($tmp) {
    $e = ['PATH' => getenv('PATH') ?: '/usr/bin', 'T_ROLE' => $role, 'T_BODY' => json_encode($body)];
    $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['raw' => $o . $err];
};
$tk = fn (int $id) => $S::ticket($pdo, $id);
$lastLine = fn (int $id) => $pdo->query('SELECT * FROM support_thread WHERE ticket_id = ' . $id . ' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$count = fn (int $id, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $id . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$col = fn () => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'title'")->fetchColumn();
$mk = fn (string $subject = 'Hours. The member changed their opening hours twice and the page still shows the old ones.') => $S::open($pdo, ['channel' => 'Staff', 'category' => 'Question', 'area' => 'dashboard/support', 'subject' => $subject, 'request' => 'The new opening hours don\'t show on the member\'s page.', 'sent_by' => 'Support', 'priority' => 3, 'tier' => 1], 'Code');

// ---- 1. the stored title (R34, R11) ------------------------------------------------------------------------------------------------------
$id = $mk();
$ok('schema: support_tickets.title is added by ensure (it runs itself), NULL for every ticket until a person sets one', $col() === 1 && $tk($id)['title'] === null);
SupportQueue::reset(); SupportQueue::ensure($pdo); SupportQueue::ensureTaskColumns($pdo);
$ok('schema: run again, it is still one column and nothing is changed (guarded by information_schema, safe twice)', $col() === 1 && $tk($id)['title'] === null);
$pdo->exec('ALTER TABLE support_tickets DROP COLUMN title'); SupportQueue::reset(); SupportQueue::ensure($pdo);
$ok('schema: on a table made before the release (no title column), the next request adds it', $col() === 1 && array_key_exists('title', $tk($id)));
$ok('before any change, the shown title is read from the subject, as on live (shortTitle with no title stored)', $S::shortTitle($tk($id)) !== '' && strpos($S::shortTitle($tk($id)), 'Hours.') === 0, $S::shortTitle($tk($id)));
$was0 = $S::shortTitle($tk($id));

// ---- 2. the applier ----------------------------------------------------------------------------------------------------------------------
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => 'New hours don\'t show']], 'Project Manager', 'page');
$ok('page: a title with no reason is refused ("Say why"), with its thread line; nothing changes', !$r[0]['ok'] && strpos($r[0]['line'], 'Say why') !== false && $tk($id)['title'] === null, $r);
foreach (['code', 'agent'] as $src) {
    $r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => 'New hours don\'t show', 'reason' => 'x', 'cite' => 'move 1']], 'Project Manager', $src);
    $ok("$src: a title from code or an agent is refused (a person's, from the page); nothing changes", !$r[0]['ok'] && strpos($r[0]['line'], 'only a person renames a ticket') !== false && $tk($id)['title'] === null, $r);
}
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => '  ab ', 'reason' => 'short']], 'Project Manager', 'page');
$ok('page: a title under 4 characters is refused with what to write', !$r[0]['ok'] && strpos($r[0]['line'], 'write the new title') !== false && $tk($id)['title'] === null, $r);
$long = str_repeat('Long words ', 10);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => $long, 'reason' => 'long']], 'Project Manager', 'page');
$ok('page: a title over 90 characters is refused with its length, never cut', !$r[0]['ok'] && strpos($r[0]['line'], 'at most 90 characters') !== false && strpos($r[0]['line'], 'nothing was cut') !== false && $tk($id)['title'] === null, $r);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => $was0, 'reason' => 'same']], 'Project Manager', 'page');
$ok('page: the title it already shows is refused ("already that")', !$r[0]['ok'] && strpos($r[0]['line'], 'the title is already that') !== false, $r);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => "New hours\n don't   show", 'reason' => 'the first one didn\'t say what is wrong']], 'Project Manager', 'page');
$l1 = $lastLine($id); $u1 = $R::undoOf($l1);
$ok('page: set with its reason, on one line; the heading reads the new title; the subject is kept as sent', $r[0]['ok'] && $tk($id)['title'] === 'New hours don\'t show' && $S::shortTitle($tk($id)) === 'New hours don\'t show' && strpos((string) $tk($id)['subject'], 'Hours.') === 0, $r);
$ok('thread (B15): the line keeps the old title, the new one and the reason', (string) $l1['body'] === 'Applied (page, Project Manager): set_field: Title: "' . $was0 . '" to "New hours don\'t show" (why: the first one didn\'t say what is wrong)', $l1['body']);
$ok('thread: its undo record holds the stored old value (none: NULL) and the new one', $u1 && $u1['field'] === 'title' && $u1['old'] === null && $u1['new'] === 'New hours don\'t show' && $u1['old_shown'] === $was0, $u1);
$r = $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'title', 'value' => 'New opening hours don\'t show', 'reason' => 'say which hours']], 'Project Manager', 'page');
$l2 = $lastLine($id); $u2 = $R::undoOf($l2);
$ok('a second change keeps the first title as its old value', $r[0]['ok'] && $u2['old'] === 'New hours don\'t show' && strpos($l2['body'], 'Title: "New hours don\'t show" to "New opening hours don\'t show"') !== false, $l2['body']);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $l1['id'], 'reason' => 'wrong order']], 'Project Manager', 'page');
$ok('Undo: refused while the title has changed since ("undo the later change first"); nothing changes', !$r[0]['ok'] && strpos($r[0]['line'], 'the title has changed since: undo the later change first') !== false && $tk($id)['title'] === 'New opening hours don\'t show', $r);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $l2['id']]], 'Project Manager', 'page');
$ok('Undo: with no reason it is refused ("Say why")', !$r[0]['ok'] && strpos($r[0]['line'], 'Say why') !== false && $tk($id)['title'] === 'New opening hours don\'t show', $r);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $l2['id'], 'reason' => 'too long']], 'Project Manager', 'page');
$ok('Undo: the later change first: the title is back, and the Undo is its own line', $r[0]['ok'] && $tk($id)['title'] === 'New hours don\'t show' && $count($id, 'Applied (page, Project Manager): undo: line #' . (int) $l2['id'] . ': title back to "New hours don\'t show" (was: "New opening hours don\'t show") (why: too long)') === 1, $r);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $l1['id'], 'reason' => 'back to the subject']], 'Project Manager', 'page');
$ok('Undo: the first change: no title is stored again, and the heading reads the subject\'s first sentence again', $r[0]['ok'] && $tk($id)['title'] === null && $S::shortTitle($tk($id)) === $was0, [$r, $tk($id)['title']]);
$r = $R::applyActions($pdo, $id, [['type' => 'undo', 'line_id' => (int) $l1['id'], 'reason' => 'twice']], 'Project Manager', 'page');
$ok('Undo: a line already undone is refused with the line that undid it', !$r[0]['ok'] && strpos($r[0]['line'], 'was already undone') !== false, $r);

// a card number typed in a title (the CFO's condition 1, 22517; planning 23124, Tier 4 23125): stored masked, in the column, its Undo and the thread
$idc = $mk('Card number in a title');
$r = $R::applyActions($pdo, $idc, [['type' => 'set_field', 'field' => 'title', 'value' => 'Charge on 4111 1111 1111 1111 twice', 'reason' => 'the member asked']], 'Project Manager', 'page');
$lc = $lastLine($idc); $raw = (string) $tk($idc)['title'] . ' ' . (string) $lc['body'] . ' ' . (string) $lc['undo_data'];
$ok('a card number typed in a title is stored masked: in the column, the thread line and its Undo record; never the digits', $r[0]['ok'] && (string) $tk($idc)['title'] === 'Charge on ' . sprintf($S::CARD_MASK, '1111') . ' twice' && strpos($raw, '4111') === false && strpos($raw, '1111 1111') === false && substr_count($raw, 'card ending 1111') === 3, [$tk($idc)['title'], $lc['body'], $lc['undo_data']]);
$pdo->prepare('UPDATE support_tickets SET title = ? WHERE id = ?')->execute(['Old 5500 0000 0000 0004 title', $idc]); $pdo->exec("DELETE FROM support_mask_backup WHERE tbl = '_done'");
$S::maskStored($pdo);
$ok('maskStored\'s pass covers the title column (a title stored before the masking)', (string) $tk($idc)['title'] === 'Old ' . sprintf($S::CARD_MASK, '0004') . ' title', $tk($idc)['title']);

// ---- 3. the endpoint ---------------------------------------------------------------------------------------------------------------------
$id2 = $mk('A staff ticket about the hours');
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'title', 'value' => 'Hours on the member page', 'reason' => 'clearer']]], 'staff');
$ok('api: anyone on the team who reads the ticket in full renames it, with its reason; the answer offers Undo', ($r['ok'] ?? false) && $tk($id2)['title'] === 'Hours on the member page' && strpos((string) $r['message'], 'Undo is on its thread line') !== false, $r);
$ttlLine = (int) ($r['results'][0]['line_id'] ?? 0);
$r = $call(['act' => 'actions', 'id' => $id2, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'title', 'value' => 'Hours on the member page', 'reason' => 'again']]], 'staff');
$ok('api: a refusal is the page\'s error in plain words; nothing changes', !($r['ok'] ?? true) && $r['error']['message'] === 'the title is already that', $r);
$lst = $S::listByStatus($pdo, ['q' => 'member page']); $found = [];
foreach ($lst['sections'] as $sec) foreach ($sec['rows'] as $row) $found[] = (int) $row['id'];
$ok('Find a ticket finds it by its new title (and the list row reads it)', in_array($id2, $found, true), $lst['total']);
// a private ticket (a member's), assigned to Billing: the Support agent here reads only its number
$X = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Account', 'area' => 'dashboard/support', 'subject' => 'SECRET-T the member\'s charge. More words.', 'request' => 'SECRET-REQ', 'sent_by' => 'Sample', 'priority' => 3], 'Code');
$pdo->prepare('UPDATE support_tickets SET assigned = ? WHERE id = ?')->execute(['Billing', $X]);
putenv('T_ROLE=staff'); $accStaff = $S::access($pdo, $tk($X)); putenv('T_ROLE');
$ok('private: the ticket is restricted, and the Support agent here reads it from outside', (string) $tk($X)['visibility'] === 'restricted' && $accStaff === 'outside', [$tk($X)['visibility'], $accStaff]);
$before = (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $X)->fetchColumn();
$r = $call(['act' => 'actions', 'id' => $X, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'title', 'value' => 'A new title from outside', 'reason' => 'x']]], 'staff');
$ok('private: staff outside it are refused (the private line); the title and the thread are unchanged', !($r['ok'] ?? true) && ($r['error']['code'] ?? '') === 'private' && $tk($X)['title'] === null && (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $X)->fetchColumn() === $before, $r);
$r = $call(['act' => 'actions', 'id' => $X, 'one' => 1, 'actions' => [['type' => 'set_field', 'field' => 'title', 'value' => 'The member\'s charge', 'reason' => 'shorter']]], 'pm');
$ok('private: the Project Manager (who reads it in full) renames it', ($r['ok'] ?? false) && $tk($X)['title'] === 'The member\'s charge', $r);
$xLine = (int) ($r['results'][0]['line_id'] ?? 0);
$r = $call(['act' => 'actions', 'id' => $X, 'one' => 1, 'actions' => [['type' => 'undo', 'line_id' => $xLine, 'reason' => 'x']]], 'staff');
$ok('private: its Undo from outside is refused too; the title stays', !($r['ok'] ?? true) && ($r['error']['code'] ?? '') === 'private' && $tk($X)['title'] === 'The member\'s charge', $r);
putenv('T_ROLE=staff'); $lst = $S::listByStatus($pdo, ['q' => 'charge']); $lstAll = $S::listByStatus($pdo, []); putenv('T_ROLE');
$rowsX = []; foreach ($lstAll['sections'] as $sec) foreach ($sec['rows'] as $row) if ((int) $row['id'] === $X) $rowsX[] = $row;
$foundX = false; foreach ($lst['sections'] as $sec) foreach ($sec['rows'] as $row) if ((int) $row['id'] === $X) $foundX = true;
$ok('private: for staff outside it, search never matches its title, and its list row has no title (its number stands in)', !$foundX && $rowsX && (string) ($rowsX[0]['title'] ?? '') === '' && $S::shortTitle($rowsX[0]) === '', $rowsX[0] ?? null);
putenv('T_ROLE=staff'); $hx = tv_support_ticket_page($pdo, $tk($X)); putenv('T_ROLE');
$ok('private: the page for staff outside it has no pencil, no form and none of its titles', strpos($hx, 'data-st="ttledit"') === false && strpos($hx, 'st-ttlform') === false && strpos($hx, 'member\'s charge') === false && strpos($hx, 'SECRET') === false);
$r = $call(['act' => 'actions', 'id' => $X, 'one' => 1, 'actions' => [['type' => 'undo', 'line_id' => $xLine, 'reason' => 'as sent']]], 'pm');
$ok('private: the Project Manager\'s Undo brings the subject\'s first sentence back', ($r['ok'] ?? false) && $tk($X)['title'] === null, $r);

// ---- 4. the page and the tab -------------------------------------------------------------------------------------------------------------
$h = tv_support_ticket_page($pdo, $tk($id2));
$ok('page: the heading is the title, with its pencil beside it at 1280 ("Change the title")', preg_match('~<h1 id="st-h1">Hours on the member page</h1><button class="st-ic st-tpen" type="button" data-st="ttledit" aria-controls="st-ttlform" title="Change the title" aria-label="Change the title">~', $h) === 1);
$ok('page: the phone shows the same title above the number, with the same pencil', preg_match('~<div class="st-mtw"><div class="st-mtt" role="heading" aria-level="1">Hours on the member page</div><button class="st-ic st-tpen" type="button" data-st="ttledit"~', $h) === 1);
$ok('page: the form asks the title (filled in, at most 90, spell-checked) and why, kept on the thread; Save title and Cancel', strpos($h, 'id="st-ttlform" role="group" aria-label="Change the title" hidden>') !== false && preg_match('~<input id="ttl-v" maxlength="90" value="Hours on the member page" autocomplete="off" data-spell>~', $h) === 1
    && strpos($h, '<label for="ttl-why">Why (kept on the thread)</label><input id="ttl-why" autocomplete="off" data-spell>') !== false && strpos($h, 'data-st="ttlapply">Save title</button>') !== false && strpos($h, 'data-st="ttlcancel">Cancel</button>') !== false);
$ok('page: the title\'s line in What has happened says it in people\'s words (PM\'s design condition), with its Undo; the raw line in its fold', strpos($h, 'Applied (page, Sam): set_field: Title:') !== false && preg_match('~<td>Sam changed the title from &quot;A staff ticket about the hours&quot; to &quot;Hours on the member page&quot; \(why: clearer\) <button class="st-b sm" type="button" data-st="undo" data-lid="' . $ttlLine . '" title="Undo this~', $h) === 1);
$ok('page: Esc closes the title\'s form like the others', strpos($h, '["#st-dwform","#st-tierform","#st-rl","#st-ttlform"]') !== false);
$M = $mk('A ticket merged away'); $pdo->prepare('UPDATE support_tickets SET merged_into = ? WHERE id = ?')->execute([$id2, $M]);
$hm = tv_support_ticket_page($pdo, $tk($M));
$ok('page: on a merged ticket the pencil is greyed with its reason, never hidden, and there is no form (R14, R23)', substr_count($hm, 'data-st="ttledit" aria-controls="st-ttlform" disabled title="It is merged into another ticket: rename that one"') === 2 && strpos($hm, 'id="st-ttlform"') === false);
$r = $R::applyActions($pdo, $M, [['type' => 'set_field', 'field' => 'title', 'value' => 'Renamed anyway', 'reason' => 'x']], 'Project Manager', 'page');
$ok('applier: a merged ticket is refused (act on the one it is merged into)', !$r[0]['ok'] && strpos($r[0]['line'], 'merged into another ticket') !== false && $tk($M)['title'] === null, $r);
// the tab: website/admin/support-ticket.php in its own process, with the admin shell stood in (it records the title it is given)
$tabRun = function (int $tid, string $role) use ($tmp, $dsn, $user) {
    $d = $tmp . '/tabtest'; @mkdir($d . '/app/ui', 0777, true); @mkdir($d . '/app/admin', 0777, true); @mkdir($d . '/website/admin', 0777, true);
    copy($tmp . '/website/admin/support-ticket.php', $d . '/website/admin/support-ticket.php');
    file_put_contents($d . '/app/ui/admin-hub.php', '<?php require_once ' . var_export($tmp . '/app/bootstrap.php', true) . '; require_once ' . var_export($tmp . '/app/lib/SupportQueue.php', true) . '; function tv_admin_require(PDO $p): array { return [["id" => 7]]; } function tv_admin_start(string $a, string $title, string $i = "", $p = null, array $c = []): void { echo "TAB[" . $title . "]"; } function tv_admin_end(): void {} final class Modules { public static function canSection(string $m, string $s): array { return [true, ""]; } }');
    file_put_contents($d . '/app/admin/sections.php', '<?php');
    file_put_contents($d . '/app/admin/support-ticket-visibility.php', '<?php function tv_support_ticket_page_1b(PDO $p, array $t): string { return ""; }');
    $code = '$tvItemRoute = 1; $_GET["id"] = ' . $tid . '; $_SERVER["REQUEST_METHOD"] = "GET"; require ' . var_export($d . '/website/admin/support-ticket.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $d, ['PATH' => getenv('PATH') ?: '/usr/bin', 'T_ROLE' => $role]);
    $o = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]); proc_close($p);
    return preg_match('/TAB\[(.*?)\]/s', $o, $m) ? $m[1] : $o;
};
$no2 = (string) $tk($id2)['ticket_no']; $noX = (string) $tk($X)['ticket_no'];
$pdo->prepare('UPDATE support_tickets SET title = ? WHERE id = ?')->execute(['The member\'s charge', $X]);
$ok('tab (C4): the browser tab reads the title and the number for a login that reads it in full', $tabRun($id2, 'staff') === 'Hours on the member page · ' . $no2, $tabRun($id2, 'staff'));
$ok('tab: a private ticket\'s tab is its number alone for staff outside it, its title for the Project Manager', $tabRun($X, 'staff') === 'Support ticket ' . $noX && $tabRun($X, 'pm') === 'The member\'s charge · ' . $noX, [$tabRun($X, 'staff'), $tabRun($X, 'pm')]);
$pdo->prepare('UPDATE support_tickets SET title = NULL WHERE id = ?')->execute([$X]);
$src = (string) file_get_contents($tmp . '/website/admin/support-ticket.php');
$ok('tab: without the access check the tab fails closed (method_exists, else its number)', strpos($src, "method_exists('SupportQueue', 'access') && SupportQueue::access(\$pdo, \$t) === 'full'") !== false);
$ok('PHP 8.0 (R37): no readonly, enum or first-class callable in the changed files', !preg_match('/\breadonly\b|\benum\s+\w+|\w+\(\.\.\.\)/', implode("\n", array_map(fn ($f) => (string) file_get_contents($tmp . '/' . $f), ['app/lib/SupportRun.php', 'app/lib/SupportQueue.php', 'website/admin/support-ticket.php']))));

// ---- 5. the router for support_title_edit.mjs --------------------------------------------------------------------------------------------
$id3 = $mk();
file_put_contents($tmp . '/router.php', '<?php
$u = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); putenv("TV_TEST=1");
if (preg_match("#^/js/[a-z0-9-]+\\.js$#", $u)) { header("Content-Type: text/javascript"); readfile(__DIR__ . "/website" . $u); return true; }
if ($u === "/api/auth/session.php") { header("Content-Type: application/json"); echo "{\"csrf_token\":\"t\"}"; return true; }
if ($u === "/api/support.php") { header("Content-Type: application/json"); require __DIR__ . "/website/api/support.php"; return true; }
if (preg_match("#^/ticket/(\\d+)$#", $u, $m)) {
  require_once __DIR__ . "/app/bootstrap.php"; require_once __DIR__ . "/app/admin/widgets.php"; require_once __DIR__ . "/app/admin/support-ticket-console.php";
  $pdo = Database::connection(); $t = SupportQueue::ticket($pdo, (int) $m[1]);
  $tab = SupportQueue::access($pdo, $t) === "full" && SupportQueue::shortTitle($t) !== "" ? SupportQueue::shortTitle($t) . " · " . $t["ticket_no"] : "Support ticket " . $t["ticket_no"];
  echo "<!doctype html><html><head><meta charset=utf-8><title>" . tv_w_e($tab) . "</title><meta name=viewport content=\"width=device-width,initial-scale=1\"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style><script src=\"/js/tv-ask.js\"></script><script src=\"/js/tv-time.js\"></script></head><body><div class=wrap>" . tv_support_ticket_page($pdo, $t) . "</div></body></html>";
  return true;
}
http_response_code(404); echo "not here"; return true;');
file_put_contents($out . '/ttl.json', json_encode(['root' => $tmp, 'ticket' => $id3, 'private' => $X, 'was' => $S::shortTitle($tk($id3))]));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
