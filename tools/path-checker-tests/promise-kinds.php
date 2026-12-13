<?php
// The promise check's test (ticket #81; decisions/0181 §1 gate 1 "The promise check"). On the bench, against the live
// mirror's Notify.php and api/message-paths.php (PHP's server, its own throwaway database):
//   1. the register: 503 with HEALTH_TOKEN unset, 401 without the token, and with it every Notify::kinds() key (notices
//      included) is listed with its link (null only where the sender gives it), audience and channels; the latest
//      messages' links come with it; no person data (no email address, no recipient) is in it; nothing is sent by reading.
//   2. the path checker (tools/page-audit/promise.mjs) opens every link as guest, member and business owner on a stand-in
//      site: all green (the Pulse link lands on /user/dashboard.php#pulse signed in; a guest is sent to sign in, not a
//      dead end); a message whose link is gone (404) blocks, as each of guest, member and owner; a member link that sends
//      its signed-in member to sign in blocks; and --merge turns a release's passing verdict to "block", as a page drift does.
// Run: php tools/path-checker-tests/promise-kinds.php <mirror> (the live mirror: traverse-3way-sync). Needs DB_HOST,
// DB_USERNAME, DB_PASSWORD (a login that may create a database) and node.
declare(strict_types=1);
$mirror = rtrim($argv[1] ?? 'traverse-3way-sync', '/');
$repo = dirname(__DIR__, 2);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n — " . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 500) . "\n"; } };

// ---- the bench: the mirror's app/lib and the endpoint, plus a stand-in site for the links -----------------------------
$root = sys_get_temp_dir() . '/promise-bench-' . getmypid();
$rr = fn ($d) => is_dir($d) ? exec('rm -rf ' . escapeshellarg($d)) : null;
$rr($root);
mkdir($root . '/website/api/auth', 0777, true); mkdir($root . '/app', 0777, true); mkdir($root . '/website/user', 0777, true); mkdir($root . '/website/places', 0777, true);
exec('cp -r ' . escapeshellarg($mirror . '/sync-app/lib') . ' ' . escapeshellarg($root . '/app/lib'));
if (is_dir($mirror . '/sync-app/data')) exec('cp -r ' . escapeshellarg($mirror . '/sync-app/data') . ' ' . escapeshellarg($root . '/app/'));
copy($mirror . '/sync-storage/api/message-paths.php', $root . '/website/api/message-paths.php');
$stub = [   // a stand-in for the site's sign-in and the pages the messages point at (only what the check reads)
  'api/auth/session.php' => '<?php session_start(); header("Content-Type: application/json"); echo json_encode(["csrf_token" => "c1"]);',
  'api/auth/login.php' => '<?php session_start(); $d = json_decode(file_get_contents("php://input"), true); if (($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "") !== "c1" || !in_array($d["email"] ?? "", ["member@example.test", "owner@example.test"], true)) { http_response_code(401); exit; } $_SESSION["u"] = $d["email"]; echo "{}";',
  'login.php' => '<?php echo "<title>Sign in</title><form><input name=email></form>";',
  'user/dashboard.php' => '<?php session_start(); if (empty($_SESSION["u"]) || is_file(__DIR__ . "/../../signout")) { header("Location: /login.php"); exit; } echo "<title>Dashboard</title><section id=\"pulse\">Your Pulse</section>";',
  'places/ok.php' => '<?php echo "<title>Show Low Grill</title><h1>Show Low Grill</h1>";',
  'places/biz.php' => '<?php session_start(); if (empty($_SESSION["u"])) { header("Location: /login.php"); exit; } echo "<title>Your booking</title><h1>Booking</h1>";',
];
foreach ($stub as $p => $code) file_put_contents($root . '/website/' . $p, $code);

$db = 'promise_bench_' . getmypid();
$admin = new PDO('mysql:host=' . getenv('DB_HOST'), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec("CREATE DATABASE `$db`");
putenv("DB_DATABASE=$db");
require $root . '/app/lib/Database.php'; require $root . '/app/lib/Notify.php';
$pdo = Database::connection();
$pdo->exec('CREATE TABLE comms_messages (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(60), lvl VARCHAR(12), sender_type VARCHAR(20), sender_id INT NULL, sender_name VARCHAR(120), to_user INT, to_entity INT NULL, thing VARCHAR(120), thread VARCHAR(120), title VARCHAR(200), body TEXT, url VARCHAR(255), pulse_ref VARCHAR(120) NULL, times INT DEFAULT 1, read_at DATETIME NULL, created_at DATETIME, updated_at DATETIME)');
foreach (['comms_route', 'comms_prefs', 'comms_quiet'] as $x) $pdo->exec("CREATE TABLE $x (id INT AUTO_INCREMENT PRIMARY KEY)");
$add = function (string $kind, string $title, string $url) use ($pdo) {
    $pdo->prepare("INSERT INTO comms_messages (kind, lvl, sender_type, to_user, thing, thread, title, body, url, created_at, updated_at) VALUES (?, 'general', 'system', 42, ?, '', ?, 'private words for person 42', ?, NOW(), NOW())")
        ->execute([$kind, bin2hex(random_bytes(4)), $title, $url]);
};
$kinds = Notify::kinds();
$caller = array_values(array_filter(Notify::promiseKinds(), fn ($k) => $k['link'] === null && $k['audience'] !== 'staff'));
$memberKind = array_values(array_filter($caller, fn ($k) => $k['audience'] === 'member'))[0]['kind'] ?? null;
$ownerKind = array_values(array_filter($caller, fn ($k) => $k['audience'] === 'owner'))[0]['kind'] ?? null;
if ($memberKind) $add($memberKind, 'A reply on your post', '/places/ok.php');
if ($ownerKind) $add($ownerKind, 'A booking for tomorrow', '/places/biz.php');

$serve = function (array $env) use ($root): array {
    $port = 8850 + random_int(0, 60);
    $p = proc_open(['php', '-S', '127.0.0.1:' . $port, '-t', $root . '/website'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pp, null, array_merge(getenv(), $env));
    usleep(600000);
    return [$p, 'http://127.0.0.1:' . $port];
};
$get = function (string $site, string $tok): array {
    $ch = curl_init($site . '/api/message-paths.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => $tok !== '' ? ['Authorization: Bearer ' . $tok] : []]);
    $b = (string) curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$c, json_decode($b, true), $b];
};
$node = function (string $site, array $env, array $args = []) use ($repo): array {
    $cmd = array_merge(['node', $repo . '/tools/page-audit/promise.mjs'], $args);
    $p = proc_open($cmd, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pp, $repo, array_merge(getenv(), ['SITE' => $site, 'HEALTH_TOKEN' => 'promise-test-token', 'CHECK_ACCOUNTS' => json_encode(['members' => ['member' => ['email' => 'member@example.test', 'password' => 'x'], 'owner' => ['email' => 'owner@example.test', 'password' => 'x']]])], $env));
    $o = stream_get_contents($pp[1]) . stream_get_contents($pp[2]);
    return [proc_close($p), $o];
};

$srv = null;
try {
    // ---- 1. the register -----------------------------------------------------------------------------------------------
    [$s0, $site0] = $serve(['HEALTH_TOKEN' => '']);
    [$c] = $get($site0, 'anything');
    $t('register: 503 while HEALTH_TOKEN is unset', $c === 503, $c);
    proc_terminate($s0);
    [$srv, $site] = $serve(['HEALTH_TOKEN' => 'promise-test-token']);
    [$c] = $get($site, '');
    $t('register: 401 without the token', $c === 401, $c);
    [$c] = $get($site, 'wrong');
    $t('register: 401 with a wrong token', $c === 401, $c);
    $n0 = (int) $pdo->query('SELECT COUNT(*) FROM comms_messages')->fetchColumn();
    [$c, $d, $raw] = $get($site, 'promise-test-token');
    $t('register: answers with the token', $c === 200 && ($d['ok'] ?? false) === true, [$c, mb_substr($raw, 0, 300)]);
    $listed = array_column((array) ($d['kinds'] ?? []), null, 'kind');
    $missing = array_values(array_diff(array_keys($kinds), array_keys($listed)));
    $t('register: every Notify::kinds() key is listed (' . count($kinds) . ', notices included)', $missing === [] && count($kinds) > 10, $missing);
    $t('register: …notices are among them', (bool) array_filter(array_keys($listed), fn ($k) => str_starts_with($k, 'notice.')), array_slice(array_keys($listed), -3));
    $noLink = array_keys(array_filter($listed, fn ($k) => !array_key_exists('link', $k)));
    $t('register: every kind carries its link field (never skipped)', $noLink === [], $noLink);
    $bad = array_keys(array_filter($listed, fn ($k) => $k['link'] === null ? $k['link_source'] !== 'caller' : !str_starts_with((string) $k['link'], 'https://traversence.com/')));
    $t('register: a link is absolute against the site, or null where the sender gives it', $bad === [], $bad);
    $aud = array_keys(array_filter($listed, fn ($k) => !in_array($k['audience'], ['member', 'owner', 'staff'], true) || !in_array('pulse', $k['channels'], true)));
    $t('register: each kind has its audience and channels (Pulse always)', $aud === [], $aud);
    $t('register: the latest messages come with their links', count($d['messages'] ?? []) === ($memberKind ? 1 : 0) + ($ownerKind ? 1 : 0) && in_array('/places/ok.php', array_column($d['messages'], 'url'), true), $d['messages'] ?? null);
    $t('register: no person data (no recipient, no body)', !str_contains($raw, 'private words') && !str_contains($raw, '"to_user"') && !str_contains($raw, '@'), mb_substr($raw, 0, 200));
    $t('register: reading it sends nothing', (int) $pdo->query('SELECT COUNT(*) FROM comms_messages')->fetchColumn() === $n0);

    // ---- 2. the path checker as guest, member and owner ----------------------------------------------------------------
    $out = $root . '/promise.json';
    [$rc, $o] = $node($site, [], ['--out', $out]);
    $r = json_decode((string) @file_get_contents($out), true) ?: [];
    $t('checker: every link green as guest, member and owner (exit 0)', $rc === 0 && ($r['verdict'] ?? '') === 'pass', [$rc, $o]);
    $regLinks = count(array_filter($listed, fn ($k) => $k['link'] !== null && $k['audience'] !== 'staff'));
    $t('checker: each link opened by all three (' . $regLinks . ' register links + the messages, × 3)', ($r['checked'] ?? 0) === 3 * ($regLinks + count($d['messages'] ?? [])), [$r['checked'] ?? null, $regLinks]);
    $t('checker: a kind whose sender gives the link, with none sent yet, is noted, not skipped silently', (bool) array_filter($r['notes'] ?? [], fn ($n) => str_contains($n, 'none was sent yet')), array_slice($r['notes'] ?? [], 0, 3));

    $add($memberKind ?? 'comment.reply', 'Your post got a reply', '/places/gone.php');
    [$rc, $o] = $node($site, [], ['--out', $out]);
    $r = json_decode((string) @file_get_contents($out), true) ?: [];
    $whoBlocked = array_values(array_unique(array_column(array_filter($r['blocks'] ?? [], fn ($b) => $b['page'] === '/places/gone.php'), 'who')));
    sort($whoBlocked);
    $t('checker: a message whose link is gone (404) blocks, as guest, member and owner (exit 1)', $rc === 1 && ($r['verdict'] ?? '') === 'block' && $whoBlocked === ['guest', 'member', 'owner'], [$rc, $whoBlocked, $o]);
    $t('checker: …the block names the kind and its words', (bool) array_filter($r['blocks'] ?? [], fn ($b) => str_contains($b['what'], 'Your post got a reply') && str_contains($b['what'], '404')), $r['blocks'][0] ?? null);
    $pdo->exec("DELETE FROM comms_messages WHERE url = '/places/gone.php'");

    touch($root . '/signout');   // the dashboard now sends even a signed-in member to sign in: its promise is broken
    [$rc, $o] = $node($site, ['PROMISE_WHO' => 'member']);
    $t('checker: a member link that sends its signed-in member to sign in blocks', $rc === 1 && str_contains($o, 'still sent member to sign in'), [$rc, $o]);
    [$rc, $o] = $node($site, ['PROMISE_WHO' => 'guest']);
    $t('checker: …while a guest sent to sign in is a way forward, not a block', $rc === 0, [$rc, $o]);
    unlink($root . '/signout');

    $v = $root . '/verdict.json';
    file_put_contents($v, json_encode(['release' => '9999', 'verdict' => 'pass', 'blocks' => [], 'notes' => []]));
    [$rc] = $node($site, [], ['--merge', $v]);
    $vv = json_decode((string) file_get_contents($v), true);
    $t('release: a green promise check leaves the release\'s verdict "pass"', $rc === 0 && $vv['verdict'] === 'pass' && ($vv['promise']['verdict'] ?? '') === 'pass', $vv);
    $add($ownerKind ?? 'biz.booking', 'A booking for tomorrow', '/places/gone-booking.php');
    [$rc] = $node($site, [], ['--merge', $v]);
    $vv = json_decode((string) file_get_contents($v), true);
    $t('release: a failing message turns the release\'s verdict to "block", its blocks added like a page drift\'s', $rc === 1 && $vv['verdict'] === 'block' && ($vv['blocks'][0]['rule'] ?? '') === 'promise' && str_contains((string) ($vv['first'] ?? ''), 'gone-booking') === false && str_contains((string) ($vv['first'] ?? ''), 'A booking for tomorrow'), $vv);

    [$rc, $o] = $node($site, ['HEALTH_TOKEN' => 'wrong']);
    $t('checker: the register unread is "incomplete" (exit 2), never a pass', $rc === 2 && str_contains($o, 'incomplete'), [$rc, $o]);
} finally {
    if ($srv) proc_terminate($srv);
    $admin->exec("DROP DATABASE IF EXISTS `$db`");
    $rr($root);
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
