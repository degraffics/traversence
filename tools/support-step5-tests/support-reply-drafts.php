<?php
// #2531 (support queue release 7: replies and drafts; design #2487 v5, x-reply*, x-record*; moves 22268, 22274; ADR manager move 22482).
// The server half of "support-reply-drafts-test": a held reply is answered as held by the endpoint, with nothing sent or written, and goes only once
// its words change (never overridden); Record is its own action, writes exactly one line that says it was sent to nobody, and moves nothing; "They
// replied another way" stays inbound(); the boxes render with who will see them and the draft's limit. Writes the pages support-reply-drafts.mjs presses.
//   php support-reply-drafts.php <site root>/app [<site root>/website] [<out dir for the .mjs>]   (website defaults to the app's sibling)
// The endpoint runs in a child PHP with the site's own Response.php (its real JSON shape: fields at the top, not under "data"); Auth, Access,
// Workspaces and Database are small stand-ins. Real SupportQueue on MariaDB.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/'); $out = rtrim($argv[3] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php support-reply-drafts.php <site root>/app <site root>/website <out dir>', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if ($web === '' && $app !== '') $web = dirname($app) . '/website';   // the release check names only <site root>/app (donewhen.run_tests)
if (!is_file($web . '/api/support.php') || !is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php support-reply-drafts.php <site root>/app <site root>/website [out dir]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$user = getenv('MYSQL_TEST_USER') ?: 'root'; $pass = getenv('MYSQL_TEST_PASS') ?: '';
putenv('TV_TEST=1');
$tmp = sys_get_temp_dir() . '/sq-r7-' . bin2hex(random_bytes(3));
foreach (['/website/api', '/app/lib', '/app/admin', '/app/data'] as $d) mkdir($tmp . $d, 0777, true);
copy($web . '/api/support.php', $tmp . '/website/api/support.php');
foreach (['SupportQueue.php', 'ControlLog.php', 'SupportRun.php', 'FounderMail.php', 'SupportAct.php'] as $f) if (is_file($app . '/lib/' . $f)) copy($app . '/lib/' . $f, $tmp . '/app/lib/' . $f);   // as api.php; Landmarks is left out, so the held-place check is not run here
copy($app . '/admin/manifests.php', $tmp . '/app/admin/manifests.php');
file_put_contents($tmp . '/app/data/support-paused.json', '{"why":"r7 test: no runner starts"}');
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { return new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export($pass, true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } }');
// #2525 is live: a member's ticket is restricted, and the endpoint refuses anyone outside it. The signed-in login is the Project Manager (reads it in full)
// unless T_ROLE names another role (an outside staff login: refused, and nothing is sent or written)
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access { public const RANK = ["vendor" => 0, "assistant" => 1, "creator" => 2, "staff" => 2, "editor" => 3, "manager" => 3, "director" => 4, "executive" => 5, "founder" => 6]; public static function canOpen(string $m): bool { return true; }
  public static function staff(): ?array { return ["status" => "active", "user_id" => 12, "role" => getenv("T_ROLE") ?: "Project Manager", "title" => "", "name" => getenv("T_ROLE") ? "Casey" : "Support"]; }
  public static function isFounder(): bool { return false; } public static function who(): array { return ["staff", "ops"]; } }');
file_put_contents($tmp . '/app/lib/Workspaces.php', '<?php final class Workspaces {}');
// the site's own Response, with only the request's method, token and body stood in (the JSON it writes is live's)
$resp = (string) file_get_contents($app . '/lib/Response.php');
$resp = preg_replace('/public static function requireMethod\(([^)]*)\)[^{]*\{/', 'public static function requireMethod($1): void { return; ', $resp, 1);
$resp = preg_replace('/public static function requireCsrf\(([^)]*)\)[^{]*\{/', 'public static function requireCsrf($1): void { return; ', $resp, 1);
$resp = preg_replace('/public static function jsonBody\(\)[^{]*\{/', 'public static function jsonBody(): array { return json_decode((string) getenv("T_BODY"), true) ?: []; ', $resp, 1);
file_put_contents($tmp . '/app/lib/Response.php', $resp);
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php"; require_once __DIR__ . "/lib/Response.php";
final class Auth { public static function currentUser(): ?array { return ["id" => 12, "display_name" => "Support"]; } }');
$sent = $tmp . '/sent.log';
$call = function (array $body, string $role = '') use ($tmp, $sent) {
    $e = ['PATH' => getenv('PATH') ?: '/usr/bin', 'T_BODY' => json_encode($body), 'TV_TEST' => '1'] + ($role !== '' ? ['T_ROLE' => $role] : []);
    $p = proc_open([PHP_BINARY, '-d', 'auto_prepend_file=' . $tmp . '/prepend.php', $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); $er = stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['raw' => $o . $er];
};
// a reply's real send is Notify's; here it is counted, and answers delivered (the endpoint's own route is reply(); its send is the only stand-in)
file_put_contents($tmp . '/prepend.php', '<?php require_once ' . var_export($tmp . '/app/lib/SupportQueue.php', true) . '; SupportQueue::$follow = false;');
require_once $app . '/lib/SupportQueue.php'; SupportQueue::$follow = false;   // in this process the site's own files (as r4b.php); the endpoint's child uses the temporary tree
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'comms_messages', 'comms_route', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$refuses = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $x) { return $x->getMessage(); } };
$mk = fn (string $subj, array $o = []) => $S::open($pdo, $o + ['channel' => 'Customer', 'category' => 'Question', 'area' => 'backoffice/orders', 'subject' => $subj, 'request' => 'I changed my opening hours twice', 'sent_by' => 'Example member', 'sender_uid' => 7, 'priority' => 3, 'tier' => 1], 'Intake');
$count = fn (int $i, string $k = '') => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $i . ($k !== '' ? " AND kind = '" . $k . "'" : ''))->fetchColumn();
$row = fn (int $i) => $pdo->query('SELECT status, pending_kind, tier, priority FROM support_tickets WHERE id = ' . $i)->fetch(PDO::FETCH_ASSOC);

// ---- the held words: one for each thing the check holds back, each saying what to change ------------------------------------------------------
$ok('held: an email address', $S::replyHeld($pdo, 'Or write to name@example.com.') === 'Not sent yet: it includes an email address. Remove it, then send.', $S::replyHeld($pdo, 'Or write to name@example.com.'));
$ok('held: a phone number', strpos($S::replyHeld($pdo, 'Call 480-555-0199 today'), 'Not sent yet: it includes a phone number.') === 0);
$ok('held: a secret', strpos($S::replyHeld($pdo, 'password: hunter2'), 'Not sent yet: it looks like it holds a password') === 0);
$ok('held: a link into the admin', strpos($S::replyHeld($pdo, 'See /admin/dashboard/support'), 'Not sent yet: it links into the admin') === 0);
$ok('not held: plain words, and our own address', $S::replyHeld($pdo, 'Your new hours are saved. Write to support@traversence.com if not.') === '');
$ok('replyTo: the sender\'s name; never an address', $S::replyTo(['sent_by' => 'Example member']) === 'Example member' && $S::replyTo(['sent_by' => 'jo@example.com']) === 'the requester' && $S::replyTo(['sent_by' => '']) === 'the requester');

// ---- the endpoint: a held reply is answered as held, nothing sent or written; edited, it goes once; the held words never go ------------------------
$a = $mk('New hours don\'t show');
$S::apply($pdo, $a, 'picked_up', ['owner' => 'Support', 'reason' => 'step'], 'Walker');
$before = $count($a); $st0 = $row($a);
$held = 'Your new hours are saved. Or write to name@example.com.';
$r = $call(['act' => 'reply', 'id' => $a, 'body' => $held]);
$ok('api: a held reply answers reply_held with the words', ($r['ok'] ?? true) === false && ($r['error']['code'] ?? '') === 'reply_held' && ($r['error']['message'] ?? '') === 'Not sent yet: it includes an email address. Remove it, then send.', $r);
$ok('api: the held answer carries the words\' hash (the page keeps Send off until they change)', ($r['error']['held'] ?? '') === hash('sha256', $held), $r);
$ok('api: a held reply writes nothing on the thread and moves nothing', $count($a) === $before && $row($a) == $st0, [$count($a), $row($a)]);
$ok('api: no Notify message was made for the held words', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'comms_messages'")->fetchColumn() === 0 || (int) $pdo->query('SELECT COUNT(*) FROM comms_messages')->fetchColumn() === 0);
foreach ([['force' => 1], ['override' => 1], ['skip_check' => 1], ['held' => hash('sha256', $held)]] as $x) {
    $r2 = $call(['act' => 'reply', 'id' => $a, 'body' => $held] + $x);
    $ok('api: no flag gets a held reply past the check (' . key($x) . ')', ($r2['error']['code'] ?? '') === 'reply_held' && $count($a) === $before, $r2);
}
$r3 = $call(['act' => 'reply', 'id' => $a, 'body' => '  ']);
$ok('api: an empty reply is refused with what to do, nothing written', ($r3['ok'] ?? true) === false && strpos((string) ($r3['error']['message'] ?? ''), 'Write the reply first') === 0 && $count($a) === $before, $r3);
$r4 = $call(['act' => 'reply', 'id' => $a, 'body' => str_repeat('a ', 1001)]);
$ok('api: over 2000 characters is refused with its count', strpos((string) ($r4['error']['message'] ?? ''), 'A reply is up to 2000 characters') === 0 && $count($a) === $before, $r4);
// edited: the check passes and reply() is reached (its send has no message tables here, so it is written Not delivered: the thread shows the try)
$r5 = $call(['act' => 'reply', 'id' => $a, 'body' => 'Your new hours are saved. Open your listing, choose Hours, and press Update.']);
$ok('api: edited, the reply goes past the check to the send (one reply line)', ($r5['ok'] ?? false) === true && $count($a, 'reply') === 1, $r5);
$ok('api: its answer is at the top of the JSON, as live writes it (message, delivered)', isset($r5['message']) && array_key_exists('delivered', $r5), $r5);
$ok('api: the held words are nowhere on the thread', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND body LIKE '%name@example.com%'")->fetchColumn() === 0);

// ---- #2549 (CTO ruling 22847): with no access() in SupportQueue, the endpoint refuses every act on a ticket (fails closed) ----------------------
$q = file_get_contents($tmp . '/app/lib/SupportQueue.php');
file_put_contents($tmp . '/app/lib/SupportQueue.php', preg_replace('/public static function access\(/', 'public static function accessGone(', $q, 1));
$c2 = $count($a);
$g1 = $call(['act' => 'reply', 'id' => $a, 'body' => 'With no access check.']);
$g2 = $call(['act' => 'note', 'id' => $a, 'said_by' => 'Jo', 'where' => 'phone', 'body' => 'With no access check.']);
$g3 = $call(['act' => 'move', 'id' => $a, 'event' => 'cause_found', 'reason' => 'x']);
$ok('#2549: with access() missing, Reply, Record and a move are each refused as private, and nothing is written', ($g1['error']['code'] ?? '') === 'private' && ($g2['error']['code'] ?? '') === 'private' && ($g3['error']['code'] ?? '') === 'private' && strpos((string) ($g1['error']['message'] ?? ''), 'This ticket is private') === 0 && $count($a) === $c2, [$g1, $g2, $g3]);
file_put_contents($tmp . '/app/lib/SupportQueue.php', $q);
// … and the ticket page shows nothing of a ticket (a copy of the site's app with access() taken out, rendered in a child PHP)
$app2 = $tmp . '/app2'; exec('cp -r ' . escapeshellarg($app) . ' ' . escapeshellarg($app2));
file_put_contents($app2 . '/lib/SupportQueue.php', preg_replace('/public static function access\(/', 'public static function accessGone(', (string) file_get_contents($app2 . '/lib/SupportQueue.php'), 1));
file_put_contents($tmp . '/render.php', '<?php putenv("TV_TEST=1"); require ' . var_export($app2 . '/admin/widgets.php', true) . '; require ' . var_export($app2 . '/admin/support-ticket-console.php', true) . '; $pdo = new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export($pass, true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); echo tv_support_ticket_page($pdo, SupportQueue::ticket($pdo, ' . (int) $a . '));');
$pg = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp . '/render.php') . ' 2>&1');
$subj = (string) $pdo->query("SELECT subject FROM support_tickets WHERE id = $a")->fetchColumn();
$ok('#2549: with access() missing, the ticket page says it is private and shows nothing of the ticket (no subject, no thread, no Reply)', strpos($pg, 'This ticket is private') !== false && strpos($pg, htmlspecialchars($subj, ENT_QUOTES)) === false && strpos($pg, 'st-reply') === false && strpos($pg, 'Fatal') === false, mb_substr($pg, 0, 300));

// ---- Record: its own action, one line, sent to nobody, moves nothing ------------------------------------------------------------------------------
$b = $mk('Hours again');
$S::apply($pdo, $b, 'picked_up', ['owner' => 'Support', 'reason' => 'step'], 'Walker');
$c0 = $count($b); $s0 = $row($b);
$r = $call(['act' => 'note', 'id' => $b, 'said_by' => 'Example member', 'where' => 'phone', 'body' => 'It still shows the old hours on my phone.']);
$ok('api: Record keeps the note and says nothing was sent', ($r['ok'] ?? false) === true && ($r['message'] ?? '') === 'The note is kept. Nothing was sent to anyone.', $r);
$last = $S::thread($pdo, $b); $last = end($last);
$ok('the ticket from a member is restricted (#2525)', (string) $pdo->query("SELECT visibility FROM support_tickets WHERE id = $b")->fetchColumn() === 'restricted');
$c1 = $count($b);
$o1 = $call(['act' => 'note', 'id' => $b, 'said_by' => 'Jo', 'where' => 'phone', 'body' => 'outside words'], 'Content editor');
$o2 = $call(['act' => 'reply', 'id' => $b, 'body' => 'outside reply'], 'Content editor');
$o3 = $call(['act' => 'reply', 'id' => $b, 'body' => 'held name@example.com'], 'Content editor');
$ok('a login outside a restricted ticket can\'t Record, Reply, or learn that its words would be held', ($o1['error']['code'] ?? '') === 'private' && ($o2['error']['code'] ?? '') === 'private' && ($o3['error']['code'] ?? '') === 'private' && $count($b) === $c1, [$o1, $o2, $o3]);
$ok('… and none of its words are anywhere on the thread', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE body LIKE '%outside%'")->fetchColumn() === 0);
$ok('Record: exactly one line, kind note, by the login', $count($b) === $c0 + 1 && $last['kind'] === 'note' && $last['agent'] === 'Support', $last);
$ok('Record: the line says who, where, their words and "Not sent to the member"', $last['body'] === 'Kept a note: Example member, by phone: "It still shows the old hours on my phone." Not sent to the member.', $last['body']);
$ok('Record: never marked delivered, never a reply', $last['delivered'] === null && $count($b, 'reply') === 0);
$ok('Record: the status, wait, tier and priority are as they were', $row($b) == $s0, $row($b));
$ok('Record: who said it is asked', strpos($refuses(fn () => $S::note($pdo, $b, ' ', 'phone', 'x', 'Support')), 'Say who said it') === 0);
$ok('Record: where is one of the three drawn', strpos($refuses(fn () => $S::note($pdo, $b, 'Jo', 'fax', 'x', 'Support')), 'Say where it was said: By phone, By email, In person') === 0);
$ok('Record: their words are asked', strpos($refuses(fn () => $S::note($pdo, $b, 'Jo', 'phone', '  ', 'Support')), 'Write their words first') === 0);
$ok('Record: over 4000 characters is refused', strpos($refuses(fn () => $S::note($pdo, $b, 'Jo', 'phone', str_repeat('a', 4001), 'Support')), 'A note is up to 4000') === 0);
// on a ticket waiting for the member, Record still moves nothing (that is "They replied another way", inbound())
$S::apply($pdo, $b, 'cause_found', ['reason' => 'step'], 'Walker');
$p = $mk('Waiting on the member'); $S::apply($pdo, $p, 'picked_up', ['owner' => 'Support', 'reason' => 'step'], 'Walker');
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'requester' WHERE id = $p");
$S::note($pdo, $p, 'Example member', 'email', 'Thanks, I will check tonight.', 'Support');
$ok('Record on a ticket waiting for the member leaves it waiting', $row($p)['status'] === 'Pending' && $row($p)['pending_kind'] === 'requester', $row($p));
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'founder' WHERE id = $p");
$S::note($pdo, $p, 'Jason', 'phone', 'Yes, go ahead.', 'Support');
$ok('Record never ends a wait on Jason (words passed on approve nothing)', $row($p)['status'] === 'Pending' && $row($p)['pending_kind'] === 'founder', $row($p));
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'requester' WHERE id = $p");
$r = $call(['act' => 'inbound', 'id' => $p, 'body' => 'They called: it works now.', 'from' => 'The requester']);
$ok('"They replied another way" is inbound(), unchanged: the ticket goes on', ($r['ok'] ?? false) === true && $row($p)['status'] !== 'Pending', [$r, $row($p)]);
$cl = $mk('Closed one'); $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = $cl");
$ok('Record on a Closed ticket is refused with the way on', strpos($refuses(fn () => $S::note($pdo, $cl, 'Jo', 'phone', 'x', 'Support')), 'It is closed: reopen it first') === 0);
$ok('a note\'s words go to no log (note() writes no error_log)', strpos((string) file_get_contents($app . '/lib/SupportQueue.php'), "error_log(") === false || !preg_match('/function note\(.*?error_log\(/s', substr((string) file_get_contents($app . '/lib/SupportQueue.php'), (int) strpos((string) file_get_contents($app . '/lib/SupportQueue.php'), 'function note('), 2000)));

// ---- the boxes as rendered ------------------------------------------------------------------------------------------------------------------------
require_once $app . '/admin/widgets.php';
require_once $app . '/admin/support-ticket-console.php';
$ta = $S::ticket($pdo, $a);
$rb = tv_support_reply_box($pdo, $ta, 12); $rc = tv_support_record_box($pdo, $ta, 12, true);
$ok('Reply opens by saying who will see it, and how', strpos($rb, '<b>Example member will see this</b>, by email and in their account inbox.') !== false);
$ok('Reply\'s draft is kept until the tab closes (replies go to members)', strpos($rb, 'data-tab="1"') !== false && strpos($rb, 'Kept until you close this tab.') !== false);
$ok('Reply: Send to <name>, Cancel, ×, Throw it away', strpos($rb, '>Send to Example member</button>') !== false && strpos($rb, '>Cancel</button>') !== false && strpos($rb, 'aria-label="Close"') !== false && strpos($rb, '>Throw it away</button>') !== false);
$ok('Record opens by saying only the people who can see the ticket will see it, and sends nothing', strpos($rc, '<b>Only the people who can see this ticket will see this.</b> Nothing is sent to anyone.') !== false);
$ok('Record on a member\'s ticket is kept only until the tab closes', strpos($rc, 'data-draft-box="record" data-id="' . $a . '" data-login="12" data-ticket="' . $ta['ticket_no'] . '" data-tab="1"') !== false, $rc);
$rs = tv_support_record_box($pdo, $ta, 12, false);
$ok('Record on a staff ticket is kept on the device', strpos($rs, 'data-tab="0"') !== false && strpos($rs, 'Draft kept on this device.') !== false);
$ok('Record: Who said it, Where (the three), Their words, Keep this note', strpos($rc, '<b>Who said it</b>') !== false && substr_count($rc, '<option value="') === 4 && strpos($rc, '<b>Their words</b>') !== false && strpos($rc, '>Keep this note</button>') !== false);
$ok('"They replied another way" shows only on a ticket waiting for the member', strpos($rc, 'st-replied') === false && strpos(tv_support_record_box($pdo, $S::ticket($pdo, $p), 12, true), 'st-replied') === false);
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'requester' WHERE id = $p");
$rp = tv_support_record_box($pdo, $S::ticket($pdo, $p), 12, true);
$ok('… and there it is its own box, "Go on with the ticket"', strpos($rp, 'id="st-replied"') !== false && strpos($rp, '>Go on with the ticket</button>') !== false);
$ok('the boxes never use a browser dialog', !preg_match('/\b(alert|confirm|prompt)\s*\(/', $rb . $rc . $rp));
$ok('no password, secret or payment field in either box', !preg_match('/<input[^>]*(type="(password|hidden)"|card|cvc|secret)/i', $rb . $rc));
$ok('a Closed ticket\'s page drops its drafts on load', strpos(tv_support_box_script(true, 12, 'TRV-X'), 'CL=true') !== false && strpos(tv_support_box_script(true, 12, 'TRV-X'), 'TvDraft.closed(L,T)') !== false);
$ok('no PHP 8.1+ syntax in the new code (live is PHP 8.0)', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)|never\s*\{/', substr((string) file_get_contents($app . '/admin/support-ticket-console.php'), (int) strpos((string) file_get_contents($app . '/admin/support-ticket-console.php'), 'function tv_support_reply_box'), 12000)));

if ($out !== '') {
    @mkdir($out, 0777, true);
    $page = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><script src="/js/tv-ask.js"></script><style>:root{--st-card:#F7F1E6;--st-edge:#D8CDB8;--st-sec:#EDE4D3;--st-ink:#2B2118;--st-meta:#5E5244}body{font-family:Inter,system-ui,sans-serif;background:#E6DCC8;color:var(--st-ink);margin:0;padding:12px}.st-b{border:1px solid #8A3A0E;border-radius:999px;padding:.45rem 1rem;background:none;color:#8A3A0E;font:inherit;font-weight:600;min-height:40px}.st-b.fill{background:#8A3A0E;color:#fff}.ak-note{color:#8A1E1E}</style></head><body><div class="st-acts"><button class="st-b" type="button" data-bx-open="reply">Reply</button> <button class="st-b" type="button" data-bx-open="record">Record what someone said</button> <button class="st-b" type="button" data-bx-open="replied">They replied another way</button></div>' . $body . '</body></html>';
    file_put_contents($out . '/r7-member.html', $page(tv_support_reply_box($pdo, $ta, 12) . tv_support_record_box($pdo, $ta, 12, true)));
    file_put_contents($out . '/r7-member-other.html', $page(tv_support_reply_box($pdo, $ta, 13) . tv_support_record_box($pdo, $ta, 13, true)));
    file_put_contents($out . '/r7-staff.html', $page(tv_support_reply_box($pdo, $ta, 12) . tv_support_record_box($pdo, $ta, 12, false)));
    file_put_contents($out . '/r7-staff-other.html', $page(tv_support_reply_box($pdo, $ta, 13) . tv_support_record_box($pdo, $ta, 13, false)));
    file_put_contents($out . '/r7-waiting.html', $page(tv_support_reply_box($pdo, $S::ticket($pdo, $p), 12) . tv_support_record_box($pdo, $S::ticket($pdo, $p), 12, true)));
    $tc = $ta; $tc['status'] = 'Closed';
    file_put_contents($out . '/r7-closed.html', $page(tv_support_reply_box($pdo, $tc, 12) . tv_support_record_box($pdo, $tc, 12, false)));
    echo "pages written to $out\n";
}
echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
