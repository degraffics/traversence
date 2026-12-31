<?php
// #2263 B2: Verify by code. "Verify now" on the ticket page (app/admin/support-ticket-console.php → website/api/support.php → SupportRun::verifyNow)
// and a linked release's Live (SupportRun::onWork release_live) send the ticket's Done-when items to support-live-read (repository_dispatch
// support-verify, stood in here); its per-item Go, No-go or Unread comes back as a move (verify_ticket) that fromGit applies through the one applier's
// 'verify' action (code only), and code moves the status: all Go → Resolved, any No-go → Resolving with that item a task, Unread → stays.
// It runs while the queue is paused (the copy holds support-paused.json, as live does) and says so. Real classes on MariaDB; then a router for b2_verify.mjs.
//   MYSQL_TEST_DSN=… MYSQL_TEST_USER=… php b2_verify.php <site root>/app [<site root>/website] [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/') ?: dirname($app) . '/website'; $out = rtrim($argv[3] ?? '', '/') ?: sys_get_temp_dir() . '/b2-' . bin2hex(random_bytes(3));   // the release check passes only <root>/app
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php b2_verify.php <site root>/app [<site root>/website] [<out dir>]', ['app' => [$app, 'lib'], 'website' => [$web, '']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php b2_verify.php <site root>/app [<site root>/website] [<out dir>]\n"); exit(2); }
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


$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = [$ev, $p]; return getenv('T_GH_DOWN') === '1' ? 'GitHub said 500.' : ''; };
$moveN = 900;
$back = function (int $id, string $call, array $items) use ($pdo, $R, &$moveN) {   // what support_verify.py ticket --record writes (one move), applied as the push's ping does
    $moveN++;
    return $R::fromGit($pdo, json_encode(['moves' => [['n' => $moveN, 'event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/x/actions/runs/1', 'items' => $items, 'evidence' => 'items', 'session' => 'support-live-read (workflow run 1)']]]));
};
$withDw = function (string $dw, string $status = 'Verifying') use ($mk, $pdo) {
    $id = $mk(); $pdo->exec('UPDATE support_tickets SET done_when = ' . $pdo->quote($dw) . ', status = ' . $pdo->quote($status) . " WHERE id = $id");
    return $id;
};
$lastCall = function () use (&$sent) { $p = end($sent)[1] ?? []; return (string) ($p['call'] ?? ''); };
$tasksOf = fn (int $id) => $pdo->query("SELECT task, action, agent, status, evidence FROM support_tasks WHERE ticket_id = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

// ---- 1. The items and the greyed reason ------------------------------------------------------------------------------------------------------
$ok('items: one a line; a list\'s "-", "*", "1." or "2)" is not the item\'s; blank lines are no item', $R::verifyItems("- One\n\n* Two\n1. Three\n2) Four\nFive") === ['One', 'Two', 'Three', 'Four', 'Five']);
$id0 = $mk();
$ok('greyed: a ticket with no Done-when says so ("It has no Done-when to verify")', strpos($R::verifyWhy($pdo, $tk($id0)), 'It has no Done-when to verify') === 0, $R::verifyWhy($pdo, $tk($id0)));
$h0 = tv_support_ticket_page($pdo, $tk($id0));
$ok('page: Verify now is there, greyed with that reason as its title (R14, R23: never hidden)', preg_match('/<button class="st-b" type="button" data-st="verify" disabled title="It has no Done-when to verify: set it first \(Details, Done-when ✎\)">Verify now<\/button>/', $h0) === 1);
$r = $call(['act' => 'verify', 'id' => $id0]);
$ok('api: verify on a ticket with no Done-when is refused with the same reason; nothing is sent', !($r['ok'] ?? true) && strpos($r['error']['message'], 'It has no Done-when to verify') === 0 && !$sent, $r);

// ---- 2. Verify now: sent by code while the queue is paused --------------------------------------------------------------------------------
$pdo->exec("UPDATE support_tickets SET ticket_no = 'TRV-20261218-00002' WHERE id = $id0");
$id = $withDw("On TRV-20261218-00002, \"Verify now\" records per-item results with evidence and the status follows.\nTests tools/support-step5-tests/b2_verify.php pass at 1280 and 390", 'Verifying');
$S::line($pdo, $id, 'reply', 'Jason', 'We have fixed it.', '', '', '', 1, 'Delivered.');
$h = tv_support_ticket_page($pdo, $tk($id));
$ok('page: with a Done-when, Verify now is live and says what it does', preg_match('/<button title="Read each Done-when item on the live site as the Test Executive at 1280 and 390[^"]*" class="st-b" type="button" data-st="verify">Verify now<\/button>/', $h) === 1);
$msg = $R::verifyNow($pdo, $id, 'Jason', 'checking B2', '');
$p = end($sent);
$it = json_decode((string) $p[1]['items'], true);
$ok('verifyNow: one support-verify dispatch, within GitHub\'s 10 properties: ticket, no, call, items, by, why', $p[0] === 'support-verify' && count($p[1]) <= 10 && (int) $p[1]['ticket'] === $id && preg_match('/^sv-' . $id . '-\d{12}$/', $p[1]['call']) === 1 && $p[1]['by'] === 'Jason' && $p[1]['why'] === 'checking B2', $p);
$ok('verifyNow: the items are the ticket\'s Done-when lines; a ticket number written in one is that ticket\'s page', count($it) === 2 && $it[0]['pages'] === ['/admin/dashboard/support/' . $id0] && $it[1]['pages'] === [] && strpos($it[1]['text'], 'b2_verify.php') !== false, $it);
$ok('verifyNow: its line says it was sent by code, what is read, and that it runs while the queue is paused (code, not a task)', $line($id, 'Verify sent by code (call ' . $p[1]['call'] . '): 2 Done-when items (from the ticket), each read as the Test Executive at 1280 and 390%It runs while the support queue is paused: Jason, 2026-12-23: all task activity stops. No ticket has a turn; a ticket\'s tasks run once a release names it or ends the pause. Verify runs by code, not as a task, so the pause does not hold it. (why: checking B2)') === 1 && strpos($msg, 'Verify sent: 2 items') === 0, [$msg, $lastLine($id)['body']]);
$ok('greyed while one is under way: a second Verify now names the call it waits for', strpos($R::verifyWhy($pdo, $tk($id)), 'A verify is under way (call ' . $p[1]['call'] . ')') === 0);
$call1 = $p[1]['call'];

// ---- 3. The result: all Go in Verifying → Resolved ----------------------------------------------------------------------------------------
$S::addTask($pdo, $id, 'Verify each Done-when item', 'verify', 'Verifier', 'Code');
$r = $R::applyActions($pdo, $id, [['type' => 'verify', 'call' => $call1, 'items' => [['item' => 'x', 'verdict' => 'Go', 'evidence' => 'y']]]], 'Jason', 'page');
$ok('applier: a person (the page) can\'t send a verify\'s results: they come only from the code\'s read', !$r[0]['ok'] && strpos($r[0]['line'], 'only from its code read') !== false, $r);
$res = $back($id, $call1, [['n' => 1, 'item' => $it[0]['text'], 'verdict' => 'Go', 'evidence' => '/admin/dashboard/support/' . $id0 . ' at 1280: read, "Verify now" on it, no sideways scroll; at 390: read, "Verify now" on it'], ['n' => 2, 'item' => $it[1]['text'], 'verdict' => 'Go', 'evidence' => 'test tools/support-step5-tests/b2_verify.php: passed']]);
$t = $tk($id);
$ok('result: the move is applied through the one applier (verify), one line per item with its verdict and evidence', strpos($res[0] ?? '', 'applied: Verify by code (call ' . $call1 . ')') !== false && $line($id, 'Verify item 1 of 2 (call ' . $call1 . '): Go: On TRV-20261218-00002%Evidence: /admin/dashboard/support/%') === 1 && $line($id, 'Verify item 2 of 2 (call ' . $call1 . '): Go: Tests%Evidence: test tools/support-step5-tests/b2_verify.php: passed') === 1, [$res, $S::thread($pdo, $id)]);
$ok('result: every item Go → the status follows to Resolved by code (verify_pass, its items as the evidence); the verify task ends with it', (string) $t['status'] === 'Resolved' && $line($id, 'Verified: every item Go: Verify by code (call ' . $call1 . '): every Done-when item Go') === 1 && $tasksOf($id)[2]['status'] === 'Done' && strpos($tasksOf($id)[2]['evidence'], 'every Done-when item Go (2 of 2)') !== false, [$t['status'], $tasksOf($id)]);
$ok('result: its applied line sums it up and says it ran while the queue is paused', $line($id, 'Applied (code, support-live-read (workflow run 1)): verify: Verify by code (call ' . $call1 . '), run https://github.com/x/actions/runs/1: 2 Go, 0 No-go, 0 Unread; Verifying → Resolved. It ran while the support queue is paused%') === 1, $lastLine($id)['body']);
$res = $back($id, $call1, [['n' => 1, 'item' => 'x', 'verdict' => 'Go', 'evidence' => 'y']]);
$ok('result: the same call\'s results can\'t be applied twice (an alert says so)', strpos($res[0] ?? '', 'refused: verify ' . $call1 . '\'s results are already applied') !== false, $res);
$res = $back($id, 'sv-' . $id . '-000000000000', [['n' => 1, 'item' => 'x', 'verdict' => 'Go', 'evidence' => 'y']]);
$ok('result: a call that was never sent for this ticket is refused', strpos($res[0] ?? '', 'was sent for this ticket') !== false, $res);
// Jason, 2026-12-24 (#2263 move 20666; move 239 was refused "no verify sv-proof-2263-b4 was sent"): a hand-run verify, dispatched by a session, is recorded
$hand = function (int $id, string $call, string $runId, string $sess, string $by) use ($pdo, $R, &$moveN) { $moveN++;
    return $R::fromGit($pdo, json_encode(['moves' => [['n' => $moveN, 'event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/degraffics/traversence/actions/runs/' . $runId, 'items' => [['n' => 1, 'item' => 'The page shows "Verify now"', 'verdict' => 'Unread', 'evidence' => 'not read (the Founder\'s login)']], 'evidence' => 'item 1 Unread', 'session' => $sess] + ($by !== '' ? ['by' => $by] : [])]])); };
$idH = $withDw("The page shows \"Verify now\"", 'Resolving');
$res = $hand($idH, 'sv-proof-hand-1', '55', 'support-live-read (workflow run 55)', 'session_x (as Project Manager)');
$ok('hand-run: a session\'s own support-verify dispatch is applied, its sender and run said first, then its items, and the status follows the code', strpos($res[0] ?? '', 'applied: Verify by code (call sv-proof-hand-1)') !== false && $line($idH, 'Verify sent by hand (call sv-proof-hand-1): dispatched by session_x (as Project Manager), run https://github.com/degraffics/traversence/actions/runs/55; read by code%') === 1 && $line($idH, 'Verify item 1 of 1 (call sv-proof-hand-1): Unread%') === 1 && (string) $tk($idH)['status'] === 'Resolving', [$res, $S::thread($pdo, $idH)]);
$res = $hand($idH, 'sv-proof-hand-1', '55', 'support-live-read (workflow run 55)', 'session_x');
$ok('hand-run: applied once only', strpos($res[0] ?? '', 'already applied') !== false, $res);
$res = $hand($idH, 'sv-proof-hand-2', '56', 'support-live-read (workflow run 99)', '');
$ok('hand-run: a move that is not its run\'s own (another run named) is refused, as is a run of another repository', strpos($res[0] ?? '', 'not a hand-run one') !== false && $line($idH, 'Verify sent by hand (call sv-proof-hand-2)%') === 0, $res);
$res = $hand($idH, 'sv-proof-hand-3', '57', 'support-live-read (workflow run 57)', '');
$ok('hand-run: one that names no sender is still recorded, saying so (move 239 named none)', strpos($res[0] ?? '', 'applied:') !== false && $line($idH, 'Verify sent by hand (call sv-proof-hand-3): dispatched by a session (not named in the move)%') === 1, $res);

// ---- 4. Any No-go → back to Resolving, that one item a task ------------------------------------------------------------------------------
$id2 = $withDw("The page shows \"Verify now\"\nThe thread shows each item", 'Verifying');
$S::addTask($pdo, $id2, 'Verify each Done-when item', 'verify', 'Verifier', 'Code');
$R::verifyNow($pdo, $id2, 'Jason'); $c2 = $lastCall();
$back($id2, $c2, [['n' => 1, 'item' => 'The page shows "Verify now"', 'verdict' => 'Go', 'evidence' => 'read at 1280 and 390'], ['n' => 2, 'item' => 'The thread shows each item', 'verdict' => 'No-go', 'evidence' => '/admin/dashboard/support/9 at 390: read; missing or failed: "each item"']]);
$t = $tk($id2); $ts = $tasksOf($id2);
$ok('No-go: the ticket goes back to Resolving (verify_fail), its reason naming the item and its evidence', (string) $t['status'] === 'Resolving' && $line($id2, 'Verified: an item is No-go: Verify by code (call ' . $c2 . '): item 2 No-go: /admin/dashboard/support/9 at 390%') === 1, [$t['status'], $S::thread($pdo, $id2)]);
$ok('No-go: that one item is a task (the Project Manager\'s), and only that one; it waits Queued under the pause', count(array_filter($ts, fn ($k) => strpos($k['task'], 'Done-when item') === 0)) === 1 && end($ts)['task'] === 'Done-when item 2 (Verify No-go, call ' . $c2 . '): The thread shows each item' && end($ts)['agent'] === 'Project Manager' && end($ts)['status'] === 'Queued', $ts);
$ok('No-go: the verify task ends with the No-go as its result (not a pass)', $ts[2]['status'] === 'Done' && strpos($ts[2]['evidence'], 'No-go: Verify by code') === 0, $ts[2]);

// ---- 5. Resolving: all Go walks Resolving → Verifying → Resolved; open tasks hold it, said why -----------------------------------------
$id3 = $withDw('One item', 'Resolving');
$pdo->exec("UPDATE support_tasks SET status = 'Done', evidence = 'done' WHERE ticket_id = $id3");
$S::line($pdo, $id3, 'reply', 'Jason', 'Fixed.', '', '', '', 1, 'Delivered.');
$R::verifyNow($pdo, $id3, 'Jason'); $c3 = $lastCall();
$back($id3, $c3, [['n' => 1, 'item' => 'One item', 'verdict' => 'Go', 'evidence' => 'read']]);
$ok('Resolving + all Go: every task done, so Resolving → Verifying → Resolved, both moves by code', (string) $tk($id3)['status'] === 'Resolved' && $line($id3, '%verify: Verify by code (call ' . $c3 . ')%: 1 Go, 0 No-go, 0 Unread; Resolving → Verifying, Verifying → Resolved%') === 1, $lastLine($id3)['body']);
$id4 = $withDw('One item', 'Resolving');
$R::verifyNow($pdo, $id4, 'Jason'); $c4 = $lastCall();
$back($id4, $c4, [['n' => 1, 'item' => 'One item', 'verdict' => 'Go', 'evidence' => 'read']]);
$ok('Resolving + all Go with tasks open: the status stays, and the line says why (the engine\'s words)', (string) $tk($id4)['status'] === 'Resolving' && $line($id4, '%1 Go, 0 No-go, 0 Unread; not moved (All tasks done): 2 of 2 tasks not done.%') === 1, $lastLine($id4)['body']);
$id5 = $withDw('No reply yet', 'Verifying');
$R::verifyNow($pdo, $id5, 'Jason'); $c5 = $lastCall();
$back($id5, $c5, [['n' => 1, 'item' => 'No reply yet', 'verdict' => 'Go', 'evidence' => 'read']]);
$ok('Verifying + all Go but no reply delivered: the engine\'s guard holds it, said on the line', (string) $tk($id5)['status'] === 'Verifying' && $line($id5, '%not moved (Verified: every item Go): A reply must be delivered first%') === 1, $lastLine($id5)['body']);

// ---- 6. Unread is the machinery's, never the ticket's ---------------------------------------------------------------------------------------
$id6 = $withDw("A page\nSomething vague", 'Verifying');
$R::verifyNow($pdo, $id6, 'Jason'); $c6 = $lastCall();
$back($id6, $c6, [['n' => 1, 'item' => 'A page', 'verdict' => 'Go', 'evidence' => 'read'], ['n' => 2, 'item' => 'Something vague', 'verdict' => 'Unread', 'evidence' => 'it names no page, ticket number or test the code can read']]);
// #2263 (ticket 2's stall, 2026-12-24): an Unread item is no longer a silent wait: it is one task to the role that reads it as a person (next_step.php has the rest)
$ok('Unread (no No-go): the status stays; the Unread item is one task to its reader and the line names it as the Next', (string) $tk($id6)['status'] === 'Verifying' && $line($id6, '%1 Go, 0 No-go, 1 Unread; the status stays Verifying; code couldn\'t read item 2: task #% to the % (one per Unread item%Next: the %') === 1 && count(array_filter($tasksOf($id6), fn ($k) => strpos($k['task'], 'Read Done-when item 2 (Verify Unread, call ' . $c6 . '): Something vague') === 0 && $k['action'] === 'verify')) === 1 && !array_filter($tasksOf($id6), fn ($k) => strpos($k['task'], 'Done-when item') === 0), $lastLine($id6)['body']);
$res = $back($id6, $c6 . 'x', [['n' => 1, 'item' => 'A page', 'verdict' => 'Maybe', 'evidence' => 'read']]);
$ok('a verdict other than Go, No-go or Unread, or one without evidence, is refused', strpos($res[0] ?? '', 'refused') !== false);

// ---- 7. GitHub refuses: said on the ticket, an alert, the page's error -----------------------------------------------------------------------
$id7 = $withDw('Item', 'Verifying');
putenv('T_GH_DOWN=1'); $err = ''; try { $R::verifyNow($pdo, $id7, 'Jason'); } catch (RuntimeException $x) { $err = $x->getMessage(); } putenv('T_GH_DOWN');
$ok('dispatch refused: the page gets the reason; the thread says it could not start, with its Next; an alert is raised', strpos($err, 'Verify could not start: GitHub said 500.') === 0 && $line($id7, 'Verify could not start (call sv-%GitHub said 500. Next: press Verify now again%') === 1 && $line($id7, 'Alert: verify sv-%') === 1 && $R::verifyWhy($pdo, $tk($id7)) === '', $S::thread($pdo, $id7));

// ---- 8. A release's Live starts it for its linked tickets; the release's own read is evidence only -----------------------------------------
$id8 = $withDw('Its own item', 'Resolving'); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 2263 WHERE id = $id8");
$id9 = $mk(); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 2263, status = 'Verifying' WHERE id = $id9");   // no Done-when of its own, none on the Work ticket here
$before = count($sent);
$res = $R::onWork($pdo, 'release_live', ['work' => 2263, 'evidence' => 'Delivery verify-now-b2-2263 is live and byte-checked (release #835)'], 'the site (ReleaseWatch)');
$new = array_slice($sent, $before);
$ok('release Live: the linked ticket with a Done-when gets its Verify by code at once; the one with none is not sent', count($new) === 1 && (int) $new[0][1]['ticket'] === $id8 && strpos($res, ', Verify by code sent') !== false && $line($id8, 'Verify sent by code (call sv-%(why: its release went live: Delivery verify-now-b2-2263 is live%') === 1, [$res, $new]);
$res = $R::onWork($pdo, 'verify', ['work' => 2263, 'evidence' => 'the release read gave Go', 'go' => true], 'support-live-read');
$ok('the release\'s own read (onWork verify) is kept as evidence on a ticket with its own Done-when; its status is the ticket Verify\'s', (string) $tk($id8)['status'] === 'Resolving' && $line($id8, 'The release\'s own read gave Go (kept as evidence%') === 1 && strpos($res, 'kept as evidence') !== false, $res);

// ---- 9. The endpoint, and the router for b2_verify.mjs ----------------------------------------------------------------------------------------
$idA = $withDw("On this page, \"Verify now\" shows\nA second item", 'Verifying');
$r = $call(['act' => 'verify', 'id' => $idA, 'reason' => 'from the page']);
$ok('api: act verify sends it and answers in plain words (no browser dialog: the page shows it with TvAsk.say)', ($r['ok'] ?? false) && strpos($r['data']['message'], 'Verify sent: 2 items (call sv-' . $idA . '-') === 0 && $line($idA, 'Verify sent by code%(why: from the page)') === 1, $r);
$idB = $withDw("On TRV-20261218-00002, \"Verify now\" records per-item results with evidence and the status follows.\nThe page at 1280 and 390 passes", 'Verifying');
$idC = $withDw("On TRV-20261218-00002, \"Verify now\" records per-item results with evidence and the status follows.\nThe page at 1280 and 390 passes", 'Verifying');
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
@unlink($tmp . '/sent.jsonl');
file_put_contents($out . '/b2.json', json_encode(['root' => $tmp, 'tickets' => [1280 => $idB, 390 => $idC], 'none' => $id0]));
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
