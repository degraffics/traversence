<?php
// #2538 (site share, part 2; #2534's SiteShare; Jason's ruling of 2026-12-25 ~15:00 UTC, 0184 §8's note): the share of each support ticket's moves the
// site made, shown on the queue's list (a chip on each row, the queue's last 24 hours on its own line above the sections) and at the top of the ticket
// (a fact in tv_support_top_line). A private row's counts follow access(): never drawn for a reader who doesn't see it in full (fails closed). Real
// SupportQueue, SiteShare and both consoles on MariaDB; reads the words a person sees; writes pages to <out dir> for site_share_display.mjs.
//   php site_share_display.php <site root>/app <out dir>        (MYSQL_TEST_DSN from the environment or tools/test-db.json)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php site_share_display.php <site root>/app <out dir>', ['app' => [$app, 'lib']], ['out' => $out]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($app . '/admin/support-console.php') || !is_file($app . '/lib/SiteShare.php') || $out === '') { fwrite(STDERR, "usage: php site_share_display.php <site root>/app <out dir>\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
register_shutdown_function(function () use ($pf, $kept) { if ($kept !== null) file_put_contents($pf, $kept); });
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/admin/support-console.php';
require_once $app . '/lib/SiteShare.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets_x', 'support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings', 'control_gauge_task_git', 'site_share_flags'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SiteShare::reset();
$fails = 0; $n = 0; $S = 'SupportQueue';
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; if (!$c) $fails++; };
$list = function (array $get = [], string $as = '') use ($pdo) { $_GET = $get; return tv_support_status_list($pdo, $as); };
$txt = fn (string $h) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES)));
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:1rem}@media (max-width:767px){.wrap{padding:.5rem 3px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$mk = function (string $status, int $pri, string $subject) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subject, 'request' => 'What happened', 'sent_by' => 'T', 'priority' => $pri, 'tier' => 2], 'Tester');
    $pdo->prepare('UPDATE support_tickets SET status = ?, assigned = ? WHERE id = ?')->execute([$status, 'Project Manager', $id]);
    return $id;
};
$line = function (int $tid, string $who, int $k = 1) use ($pdo) { for ($i = 0; $i < $k; $i++) $pdo->prepare("INSERT INTO support_thread (ticket_id, at, agent, kind, body) VALUES (?, UTC_TIMESTAMP(), ?, 'note', 'A step')")->execute([$tid, $who]); };
$base = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id")->fetchColumn();
$row = fn (string $h, int $id) => preg_match('~<tr class="sq-row[^"]*" data-sq="' . $id . '".*?</tr>~s', $h, $m) ? $m[0] : '';
$chip = fn (string $r) => preg_match('~<span class="sq-ss ([a-z]+)" data-site-share="(-?\d+)" title="([^"]*)"[^>]*>([^<]*)</span>~', $r, $m) ? ['cls' => $m[1], 'pct' => (int) $m[2], 'title' => html_entity_decode($m[3], ENT_QUOTES), 'text' => $m[4]] : null;

// ---- 1. the list: each row's chip --------------------------------------------------------------------------------------------------------------
$a = $mk('Resolving', 2, 'Fix the export button. It fails on Mondays');            // site moves only
$b = $mk('Resolving', 3, 'Check the integration map by code');                     // one session move among the site's
$c = $mk('Diagnosing', 4, 'Read the crawler log for the overnight gap');           // sessions did most of it
$line($a, 'the system', 2); $line($b, 'Code', 2); $line($b, 'Builder (session_01ABCDEFGHijklmnop)');
$line($c, 'Session (session_01QRSTUVWXyz123456)', 3);
$want = fn (int $id) => SiteShare::forTickets($pdo, [$id])[$id];
$h = $list(); file_put_contents("$out/list.html", $shell($h));
$ca = $chip($row($h, $a)); $wa = $want($a);
$ok('1a a row the site did alone: "Site 100%", green, its full words on its title', $ca !== null && $ca['text'] === 'Site 100%' && $ca['cls'] === 'all' && $ca['title'] === 'Site ' . $wa['all'] . ' of ' . $wa['all'] . ' moves', [$ca, $wa]);
$cb = $chip($row($h, $b)); $wb = $want($b);
$ok('1b one session move: "Site N%", copper, and "· 1 by session" on its title', $cb !== null && $cb['cls'] === 'ses' && $cb['text'] === 'Site ' . $wb['pct'] . '%' && $cb['title'] === SiteShare::words($wb) && substr($cb['title'], -15) === '· 1 by session' && $wb['session'] === 1, [$cb, $wb]);
$cc = $chip($row($h, $c)); $wc = $want($c);
$ok('1c sessions made most moves: the lower share, "3 by sessions"', $cc !== null && $cc['pct'] === $wc['pct'] && $wc['pct'] < 50 && strpos($cc['title'], '· 3 by sessions') !== false, [$cc, $wc]);
$ok('1d the chip sits under the row\'s line, in the subject cell (shown at both widths)', preg_match('~<td class="c-s">.*data-sq-line="' . $b . '".*class="sq-ss ses".*?</td>~s', $row($h, $b)) === 1);
$ok('1e a screen reader hears the full words (role img, aria-label)', strpos($row($h, $b), 'role="img" aria-label="' . tv_w_e(SiteShare::words($wb)) . '"') !== false);

// ---- 2. the queue's last 24 hours, on its own line above the sections ------------------------------------------------------------------------
$sum = SiteShare::summary($pdo, 24);
$ok('2a the line reads "Last 24 hours: " and the queue\'s words', preg_match('~<p class="sq-share"[^>]*>.*?</p>~s', $h, $m) === 1 && $txt($m[0]) === 'Last 24 hours: ' . $sum['words'], [$txt($m[0] ?? ''), $sum['words']]);
$ok('2b it sits above the sections (before the table), under the bar', strpos($h, 'class="sq-share"') > strpos($h, 'class="sq-bar"') && strpos($h, 'class="sq-share"') < strpos($h, '<table class="sq-t"'));
$ok('2c its total counts every move of the day: the three tickets\' moves are in it', (int) $sum['all'] >= $wa['all'] + $wb['all'] + $wc['all'] && (int) $sum['session'] === 4, $sum);

// ---- 3. a private row: no counts for a reader who doesn't see it in full (access(), failing closed) -------------------------------------------
$pdo->exec("UPDATE support_tickets SET visibility = 'restricted', category = 'Billing' WHERE id = $c");
$S::$viewerTest = ['uid' => 77, 'dept' => 'Operations', 'level' => 'staff', 'names' => ['Tester']];
$h = $list(); file_put_contents("$out/list-private.html", $shell($h)); $rc = $row($h, $c);
$ok('3a the private row is masked (its number for its title) and carries no chip, no share and no count', strpos($rc, 'data-private="1"') !== false && strpos($rc, 'sq-ss') === false && strpos($rc, 'data-site-share') === false && strpos($rc, 'Site ') === false, $txt($rc));
$ok('3b the other rows keep theirs', $chip($row($h, $a)) !== null && $chip($row($h, $b)) !== null);
$S::$viewerTest = ['uid' => 1, 'pm' => true, 'names' => ['Project Manager']];
$ok('3c a reader who sees it in full (the Project Manager) gets its chip', $chip($row($list([], 'pm'), $c)) !== null);
$S::$viewerTest = null;
$ok('3d no staff login at all: the private row has no chip (fails closed)', strpos($row($list(), $c), 'sq-ss') === false);
$ok('3e a row given no counts draws nothing (null), and a ticket with no moves draws nothing', tv_support_site_share(null) === '' && tv_support_site_share(['site' => 0, 'session' => 0, 'all' => 0, 'pct' => null]) === '');

// ---- 4. the ticket page's top line: a fact beside the task count -------------------------------------------------------------------------------
$S::$viewerTest = ['uid' => 1, 'pm' => true, 'names' => ['Project Manager']];
$top = fn (int $id) => tv_support_top_line($pdo, $S::ticket($pdo, $id), $S::standing($pdo, $S::ticket($pdo, $id), 'pm'));
$tb = $top($b); file_put_contents("$out/top.html", $shell($tb));
$ok('4a the top line\'s facts read the ticket\'s words: "Site N of M moves (P%) · 1 by session"', preg_match('~<div class="sq-f">(.*?)</div>~s', $tb, $m) === 1 && strpos($txt($m[1]), SiteShare::words($wb)) !== false, $txt($m[1] ?? ''));
$ok('4b as SiteShare::html draws it (its own span, the share in data-site-share)', strpos($tb, SiteShare::html($wb)) !== false);
$ta = $top($a); $ok('4c the site alone: "Site N of N moves"', strpos($txt($ta), 'Site ' . $wa['all'] . ' of ' . $wa['all'] . ' moves') !== false && strpos($txt($ta), 'by session') === false);
$S::$viewerTest = ['uid' => 77, 'dept' => 'Operations', 'level' => 'staff', 'names' => ['Tester']];
$tc = $top($c);
$ok('4d the private ticket, read by staff outside it: no count in its top line (access() is not full)', strpos($tc, 'tv-site-share') === false && strpos($txt($tc), 'moves') === false, $txt($tc));
$ok('4e and the page itself is the private page, as before (no top line at all)', strpos(tv_support_ticket_page($pdo, $S::ticket($pdo, $c)), 'tv-site-share') === false);
$S::$viewerTest = ['uid' => 1, 'pm' => true, 'names' => ['Project Manager']];
$ok('4f the same ticket for the Project Manager: its count shows', strpos($top($c), SiteShare::html($want($c))) !== false);
$pg = tv_support_ticket_page($pdo, $S::ticket($pdo, $b)); file_put_contents("$out/ticket.html", $shell($pg));
$ok('4g the whole ticket page draws it once, inside the top line (.st-one .sq-f)', substr_count($pg, 'class="tv-site-share"') === 1 && preg_match('~<div class="st-one".*?<div class="sq-f">.*?class="tv-site-share".*?</div>~s', $pg) === 1);

// ---- 5. a fault in the count draws nothing rather than a wrong one, and the page still draws ----------------------------------------------------
// the count's own read fails (the queue's applied-moves table there but unreadable): the list and the page still draw, without it
$pdo->exec('CREATE TABLE control_gauge_task_git (n INT PRIMARY KEY, task_id INT, at DATETIME)');   // no session column: SiteShare's read of it fails
try { $h5 = $list([], 'pm'); $threw = false; } catch (Throwable $x) { $h5 = (string) $x->getMessage(); $threw = true; }
$t5 = ''; try { $t5 = $top($b); } catch (Throwable $x) { $t5 = 'threw: ' . $x->getMessage(); }
$ok('5a the list still draws its rows, with no chip and no 24-hour line rather than a wrong one', !$threw && substr_count($h5, 'class="sq-row') >= 3 && strpos($h5, 'class="sq-ss') === false && strpos($h5, 'class="sq-share"') === false, $threw ? $h5 : $txt($h5));
$ok('5b the top line still draws, without the count (never "No moves yet" or a count from the thread alone)', strpos($t5, 'class="st-one"') !== false && strpos($t5, 'tv-site-share') === false, mb_substr($txt($t5), 0, 300));
$ok('5c the fault is a System ticket (SiteShare::ticketEvent), never only a log line', (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE channel = 'System'")->fetchColumn() >= 1, $pdo->query("SELECT channel, subject FROM support_tickets ORDER BY id DESC LIMIT 2")->fetchAll(PDO::FETCH_ASSOC));
$thrown = false; try { SiteShare::forTickets($pdo, [$b]); } catch (Throwable $x) { $thrown = true; }
$ok('5d SiteShare::forTickets throws on a failed read, never a partial count (move 23052)', $thrown);
$thrown = false; try { SiteShare::summary($pdo, 24); } catch (Throwable $x) { $thrown = true; }
$ok('5e SiteShare::summary throws on it too', $thrown);
$pdo->exec('DROP TABLE control_gauge_task_git');
$ok('5f with no applied-moves table at all there is nothing to count from it, which is no fault: the counts are back', $chip($row($list([], 'pm'), $b)) !== null);
$pdo->exec("DELETE FROM support_tickets WHERE channel = 'System'");
$S::$viewerTest = null;

// ---- 6. live code: the display is the one SiteShare (no copy of the rule or the words) ----------------------------------------------------------
$src = (string) file_get_contents($app . '/admin/support-console.php') . (string) file_get_contents($app . '/admin/support-ticket-console.php');
$ok('6a the consoles call SiteShare::forTickets, words, html and summary, and never test a session id themselves', strpos($src, 'SiteShare::forTickets') !== false && strpos($src, 'SiteShare::summary') !== false && strpos($src, 'SiteShare::html') !== false && strpos($src, 'bySession') === false && strpos($src, 'session_[') === false);
$ok('6b both reads are guarded (is_file, try) so a missing SiteShare never stops the page', substr_count($src, "is_file(__DIR__ . '/../lib/SiteShare.php')") === 2);

// ---- 7. /api/site-share.php follows access() (move 23051): a private ticket's counts only for a login that reads it in full --------------------------
$api = function (array $get, ?array $viewer) use ($app, $dsn) {
    $root = sys_get_temp_dir() . '/ssd-api-' . bin2hex(random_bytes(3)); @mkdir("$root/website/api", 0777, true); @mkdir("$root/app/admin", 0777, true);
    shell_exec('cp -r ' . escapeshellarg($app . '/lib') . ' ' . escapeshellarg("$root/app/lib")); symlink($app . '/data', "$root/app/data");
    file_put_contents("$root/app/lib/Database.php", '<?php final class Database { public static function connection() { return new PDO(getenv("MYSQL_TEST_DSN"), getenv("MYSQL_TEST_USER") ?: "root", getenv("MYSQL_TEST_PASS") ?: "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } }');
    copy($app . '/../website/api/site-share.php', "$root/website/api/site-share.php");
    file_put_contents("$root/app/bootstrap.php", '<?php
final class Auth { public static function currentUser() { return ["id" => 1]; } }
final class Access { const RANK = ["staff" => 2, "manager" => 3, "executive" => 4]; public static function canOpen($m) { return true; } public static function staff() { return null; } }
require_once __DIR__ . "/lib/Database.php";
final class Response { public static function requireMethod($m) {} public static function json($d) { echo json_encode($d); exit(0); } public static function error($m, $c = 400, $k = "") { echo json_encode(["ok" => false, "error" => $k]); exit(0); } }
require_once __DIR__ . "/lib/SupportQueue.php"; SupportQueue::$viewerTest = json_decode((string) getenv("SSD_VIEWER"), true) ?: null; $_GET = json_decode((string) getenv("SSD_GET"), true);');
    $env = 'SSD_VIEWER=' . escapeshellarg(json_encode($viewer)) . ' SSD_GET=' . escapeshellarg(json_encode($get)) . ' MYSQL_TEST_DSN=' . escapeshellarg($dsn) . ' MYSQL_TEST_USER=' . escapeshellarg((string) (getenv('MYSQL_TEST_USER') ?: 'root')) . ' MYSQL_TEST_PASS=' . escapeshellarg((string) (getenv('MYSQL_TEST_PASS') ?: ''));
    $o = (string) shell_exec($env . ' php ' . escapeshellarg("$root/website/api/site-share.php") . ' 2>&1');
    shell_exec('rm -rf ' . escapeshellarg($root));
    return json_decode(substr($o, (int) strpos($o, '{')), true) ?? ['raw' => $o];
};
if (is_file($app . '/../website/api/site-share.php')) {
    $outside = ['uid' => 77, 'dept' => 'Operations', 'level' => 'staff', 'names' => ['Tester']]; $pm = ['uid' => 1, 'pm' => true, 'names' => ['Project Manager']];
    $r = $api(['ids' => "$a,$b,$c"], $outside);
    $ok('7a ?ids= for staff outside the private ticket: its counts are left out, the others come back', isset($r['tickets'][$a], $r['tickets'][$b]) && !isset($r['tickets'][$c]), $r);
    $r = $api(['ids' => "$a,$b,$c"], $pm);
    $ok('7b ?ids= for the Project Manager: all three', isset($r['tickets'][$a], $r['tickets'][$b], $r['tickets'][$c]), $r);
    $r = $api(['hours' => 24], $outside); $pc = array_values(array_filter($r['tickets'] ?? [], fn ($t) => (int) $t['id'] === $c))[0] ?? null;
    $ok('7c ?hours= for staff outside it: the private ticket by its number and status alone, no counts; private_held says one', $pc !== null && !isset($pc['site']) && !isset($pc['session']) && !empty($pc['private']) && ($r['private_held'] ?? -1) === 1 && (int) $r['all'] > 0, $r);
    $r = $api(['hours' => 24], $pm); $pc = array_values(array_filter($r['tickets'] ?? [], fn ($t) => (int) $t['id'] === $c))[0] ?? null;
    $ok('7d ?hours= for the Project Manager: its counts', $pc !== null && (int) ($pc['session'] ?? 0) === 3 && ($r['private_held'] ?? -1) === 0, $r);
    $r = $api(['ids' => "$a,$c"], null);
    $ok('7e no staff login read: the private ticket is left out (fails closed)', isset($r['tickets'][$a]) && !isset($r['tickets'][$c]), $r);
} else $ok('7 the endpoint is beside the app (<site root>/website/api/site-share.php)', false);

echo $fails ? "$fails of $n FAILED\n" : "ALL $n PASSED (site-share-display-test passes)\n"; exit($fails ? 1 : 0);
