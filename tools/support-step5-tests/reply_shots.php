<?php
// #2393: the ticket page with the Reply step's drafted reply, from the real code (app/admin/support-ticket-console.php) on MariaDB, for the
// design gate's mockups and reply_shots.mjs: (1) a requester with an account (delivered to their Pulse and email), (2) no requester account
// (Founder, as ticket 2: recorded on the thread). Writes <out dir>/reply-account.html and reply-founder.html.
//   php tools/support-step5-tests/reply_shots.php <site root>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '') { fwrite(STDERR, "usage: php reply_shots.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf); register_shutdown_function(function () use ($pf, $kept) { if ($kept !== null && !is_file($pf)) file_put_contents($pf, $kept); });   // put back even if the test dies (a fatal on an older copy)
SupportQueue::reset(); $S::ensure($pdo);
$sent = [];
$R::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };
$R::$runnerState = fn (string $file): ?string => 'active';
$R::$replySender = fn ($p, $t, $title, $body, $thing) => ['pulse' => 'delivered', 'email' => 'sent', 'detail' => ''];
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px 90px}@media(max-width:767px){.wrap{padding:6px 3px 90px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$DW = "/admin/config/directupload?ticket=<qualifying> · Founder · 1280, 390 · #du-ticket shows the ticket number as text (no input) (tools/support-step3-tests/page.php: the ticket number is text)\n/admin/config/directupload · #du-claims row shows tag bad (tools/support-step3-tests/page.mjs: tag bad)\ntools/support-step3-tests/gate.php passes on the release";
$mk = function (string $subj, int $uid, string $channel) use ($pdo, $S, $DW, &$sent) {
    $id = $S::open($pdo, ['channel' => $channel, 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => $uid, 'sent_by' => $uid ? 'Maria' : '', 'priority' => 2, 'tier' => 1], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), 'release live, byte-checked')")->execute([$id]);
    $pdo->prepare("UPDATE support_tickets SET status = 'Resolving', done_when = ?, sender_uid = ? WHERE id = ?")->execute([$DW, $uid, $id]);
    $S::apply($pdo, $id, 'all_tasks_done', ['reason' => 'Every task is done'], 'the system (test)');
    $call = ''; foreach ($sent as $x) if ($x[0] === 'support-verify' && (int) ($x[1]['ticket'] ?? 0) === $id) $call = (string) $x[1]['call'];
    $its = []; foreach (array_values(SupportRun::verifyItems($DW)) as $k => $it) $its[] = ['n' => $k + 1, 'item' => $it, 'verdict' => 'Go', 'evidence' => ['PASS ready: ticket number is text with a copy button', 'PASS blocked: #du-claims row shows tag bad', 'gate.php: 102 checks, 0 failed'][$k]];
    SupportRun::fromGit($pdo, json_encode(['moves' => [['n' => 9300 + $id, 'event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/degraffics/traversence/actions/runs/51664057076', 'items' => $its, 'evidence' => 'items', 'session' => 'support-live-read (workflow run 51664057076)']]]));
    return $id;
};
try {
    foreach ([['reply-account', 'The upload page shows the ticket number as text', 7, 'Customer'], ['reply-founder', 'Direct upload: the ticket number is text, not an input', 0, 'Founder']] as [$f, $subj, $uid, $ch]) {
        $id = $mk($subj, $uid, $ch);
        echo $f . ': ' . $S::ticket($pdo, $id)['status'] . "\n";
        file_put_contents("$out/$f.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $id))));
    }
} finally { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); }
