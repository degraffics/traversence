<?php
// decisions/0176 release 2 part 2, the alarm notice; harness from r1.php (Jason, 2026-11-20, approved): the dispatcher presents every thread. One thread per thing,
// updated in place, never re-sent (A1); the owner supplies facts and buttons and Thread draws the one shape: Title,
// Status, What it affects, What the system is doing, Buttons, Details ▾ (A2); per surface: push the title and status,
// Pulse everything but the details, the board all of it, the logbook the finished story (§2); the trip's walk-through
// (§4): a warning on the board only, a trip reaching a person once, its Escalation Notice the same message raised, Recovered
// the same message closing quietly, the logbook's story.
// Run: mariadb < ../control-board-tests/r2a-schema.sql && php r1.php <root>/app
//   (<root>/app: the mirror's sync-app with the release's app/ laid over it; a .env four folders above its lib/.)
// Email and push are stood in for (a copy of app/ with Mailer.php and WebPush.php replaced), so nothing leaves.
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r2-notice.php <root>/app', ['app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_dir($src . '/lib')) { fwrite(STDERR, "usage: php r1.php <root>/app\n"); exit(2); }
$app = dirname($src, 2) . '/r2ntest-' . getmypid() . '/app';   // beside its root, so its .env is found the same four folders up
@mkdir(dirname($app), 0777, true); exec('cp -r ' . escapeshellarg($src) . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
file_put_contents($app . '/lib/Mailer.php', "<?php\nfinal class Mailer { public static array \$sent = []; public static bool \$routed = false; public static ?array \$thread = null;\n public static function send(\$to, \$subj, \$text, \$name = null, \$as = ''): void { self::\$sent[] = [\$to, \$subj, \$text, self::\$thread]; } }\n");
file_put_contents($app . '/lib/WebPush.php', "<?php\nfinal class WebPush { public static array \$sent = [];\n public static function sendToUser(PDO \$p, int \$u, array \$m): array { self::\$sent[] = ['u' => \$u] + \$m; return ['sent' => 1, 'failed' => 0, 'held' => 0]; } }\n");
require_once $app . '/lib/Database.php'; require_once $app . '/lib/ControlAlarms.php'; require_once $app . '/lib/ControlLog.php';
require_once $app . '/lib/Thread.php'; require_once $app . '/lib/Notify.php'; require_once $app . '/lib/Mailer.php'; require_once $app . '/lib/WebPush.php';
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; } };

// the tables: alarms, logbook, pauses (0175), the dispatcher's own, a founder with a phone
foreach (['control_alarms', 'control_log', 'system_pauses', 'comms_messages', 'comms_route', 'comms_prefs', 'comms_quiet', 'comms_controls', 'push_subs', 'users', 'staff_accounts'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
ControlAlarms::ensure($pdo); ControlLog::ensure($pdo);
$pdo->exec("CREATE TABLE system_pauses (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(10) NOT NULL, ref VARCHAR(60) NOT NULL, alarm_id INT UNSIGNED NULL, why VARCHAR(255) NOT NULL DEFAULT '', at DATETIME NOT NULL, cleared_at DATETIME NULL, cleared_how VARCHAR(255) NULL, KEY open_ref (kind, ref, cleared_at), KEY alarm (alarm_id))");
$pdo->exec("CREATE TABLE comms_messages (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(48) NOT NULL, lvl VARCHAR(12) NOT NULL DEFAULT 'notice', sender_type VARCHAR(10) NOT NULL DEFAULT 'system', sender_id INT UNSIGNED NULL, sender_name VARCHAR(120) NOT NULL DEFAULT '', to_user INT UNSIGNED NOT NULL, to_entity INT UNSIGNED NULL, thing VARCHAR(120) NOT NULL, thread VARCHAR(120) NOT NULL DEFAULT '', title VARCHAR(200) NOT NULL, body VARCHAR(2000) NOT NULL DEFAULT '', url VARCHAR(255) NOT NULL DEFAULT '', pulse_ref VARCHAR(120) NULL, times INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, read_at DATETIME NULL, UNIQUE KEY comms_once (to_user, kind, thing), KEY comms_thread (to_user, kind, thread))");
$pdo->exec("CREATE TABLE comms_route (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, message_id BIGINT UNSIGNED NOT NULL, via VARCHAR(12) NOT NULL, stage VARCHAR(12) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', provider_id VARCHAR(120) NOT NULL DEFAULT '', happened_at DATETIME NOT NULL, sender_key VARCHAR(30) NULL, addr_hash CHAR(64) NULL, subject VARCHAR(200) NULL, mail_kind VARCHAR(30) NULL)");
$pdo->exec("CREATE TABLE comms_prefs (user_id INT UNSIGNED NOT NULL, kind VARCHAR(48) NOT NULL, via VARCHAR(12) NOT NULL, is_on TINYINT(1) NOT NULL DEFAULT 1, changed_at DATETIME NOT NULL, PRIMARY KEY (user_id, kind, via))");
$pdo->exec("CREATE TABLE comms_quiet (user_id INT UNSIGNED NOT NULL PRIMARY KEY, quiet_from SMALLINT UNSIGNED NOT NULL, quiet_to SMALLINT UNSIGNED NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', changed_at DATETIME NOT NULL)");
$pdo->exec("CREATE TABLE push_subs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, endpoint VARCHAR(500) NOT NULL DEFAULT '', failed_at DATETIME NULL)");
$pdo->exec("CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(255), display_name VARCHAR(100), is_suspended TINYINT DEFAULT 0)");
$pdo->exec("CREATE TABLE staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, email VARCHAR(255), name VARCHAR(100), status VARCHAR(20), level VARCHAR(20), department VARCHAR(20), role VARCHAR(20))");
$pdo->exec("INSERT INTO users VALUES (7, 'founder@example.test', 'Founder', 0)");
$pdo->exec("INSERT INTO staff_accounts (user_id, email, name, status, level, department, role) VALUES (7, 'founder@example.test', 'Founder', 'active', 'founder', '', '')");
$pdo->exec("INSERT INTO push_subs (user_id, endpoint) VALUES (7, 'https://push.example.test/x')");
require_once $app . '/lib/SearchIndex.php'; try { SearchIndex::setState($pdo, 'control:duties', '[]'); } catch (Throwable $x) {}
$msgs = fn () => $pdo->query("SELECT * FROM comms_messages ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

// decisions/0176's notes of 2026-11-20 (release 2 part 2): the alarm notice, one thread on every channel.
// ---- a trip: SYSTEM ALARM NOTICE, at once, even in quiet hours ----------------------------------------------------------
$pdo->exec("INSERT INTO comms_quiet (user_id, quiet_from, quiet_to, tz, changed_at) VALUES (7, 0, 1439, 'UTC', NOW())");   // quiet all day
// the one engine (step 4): the fault is on /api/crawl/verify, second_look's endpoint (P2); its tries are checks (P3), and a
// trip holds second_look, the task that calls it (P6), so the notice says "Paused by the system"
require_once $app . '/lib/ControlEngine.php'; require_once $app . '/lib/ControlRegister.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS crawl_capture_tasks (task VARCHAR(40) PRIMARY KEY, wf VARCHAR(8), enabled TINYINT NOT NULL DEFAULT 1, name VARCHAR(80) NULL, off_why VARCHAR(255) NULL, sort INT NOT NULL DEFAULT 0)");
$pdo->exec("INSERT IGNORE INTO crawl_capture_tasks (task, wf, enabled) VALUES ('second_look', 'W2', 1)"); ControlRegister::forget();
ControlEngine::$checker = fn (string $c) => ['pass' => false, 'proof' => $c . ' still failing', 'ms' => 1];
$tryOut = function (int $id) use ($pdo) { foreach (ControlEngine::TRY_AT as $_) { $pdo->exec("UPDATE control_alarms SET next_try_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = $id AND cleared_at IS NULL"); ControlAlarms::expireTries($pdo); } };
$raise = fn () => ControlAlarms::raise($pdo, 'task:failed:second_look', 'wf:W2', 'trip', 'crash', 'W2: its task second_look failed', 'Its work goes back to the queue.', 'Read why on its run.', 'boom: HTTP 500', [], true, true, 'ep:crawl/verify');
$id = $raise(); $raise(); $raise(); $tryOut($id);
// since item 5 (Jason, 2026-12-09; decisions/0171 §7's note of 2026-12-10) an alarm emails and pushes no one: one that stays down is a
// Work-queue ticket (SystemTickets); its notice's words (noticeTitle, noticeBody) stay the board's and Pulse's
require_once $app . '/lib/SystemTickets.php';
$t('a trip, in the founder\'s quiet hours: no email and no push (item 5); one Work-queue ticket instead', !Mailer::$sent && !WebPush::$sent && SystemTickets::ticketOf($pdo, 'task:failed:second_look') > 0, [count(Mailer::$sent), count(WebPush::$sent)]);
$t('…its notice\'s title still names the part and its action, for the board and Pulse: "SYSTEM ALARM NOTICE: <item>: Paused by the system"', ControlAlarms::noticeTitle($pdo, ControlAlarms::byId($pdo, $id)) === 'SYSTEM ALARM NOTICE: /api/crawl/verify: Paused by the system', ControlAlarms::noticeTitle($pdo, ControlAlarms::byId($pdo, $id)));
// ---- the Escalation Notice: a reply in the same email thread ----------------------------------------------------------
$qb = fn () => ControlAlarms::raise($pdo, 'x:qb', 'svc:quickbooks', 'trip', 'crash', 'QuickBooks failed', 'Payments fail.', 'Check its key.');
Mailer::$sent = []; WebPush::$sent = [];
$q = $qb(); $qb(); $qb(); $tryOut($q);
$mails = array_values(array_filter(Mailer::$sent, fn ($x) => str_contains((string) $x[1], 'QuickBooks')));
$t('a critical part: no alarm email, first or escalated (item 5)', !array_filter($mails, fn ($x) => str_contains((string) $x[1], 'SYSTEM ALARM')), array_column($mails, 1));
$crit = array_values(array_filter(Mailer::$sent, fn ($x) => str_starts_with((string) $x[1], 'Critical: Alarm: QuickBooks')));
$t('…it stays down and carries payments (live harm): its ticket is Critical, which emails the founder once', count($crit) === 1, array_column(Mailer::$sent, 1));
$m = array_values(array_filter($msgs(), fn ($x) => $x['thing'] === 'alarm:' . $q));
$t('…no alarm message in Pulse\'s stream (its alarm item is Pulse\'s own row)', !$m, $m);
// ---- Pulse's row, and the real Mailer's headers -----------------------------------------------------------------------
$psrc = (string) file_get_contents($src . '/lib/Pulse.php');
$t('Pulse\'s alarm row is the notice (ControlAlarms::noticeTitle)', str_contains($psrc, "ControlAlarms::noticeTitle(\$pdo, \$al)"));
$a = ControlAlarms::byId($pdo, $q);
$t('…which reads its state now: Retries unsuccessful once escalated', ControlAlarms::noticeTitle($pdo, $a) === 'SYSTEM ALARM NOTICE: QuickBooks (Intuit): Retries unsuccessful, now admin required', ControlAlarms::noticeTitle($pdo, $a));
$mailer = (string) file_get_contents($src . '/lib/Mailer.php');
$t('the site\'s Mailer writes the thread\'s Message-ID, In-Reply-To and References when Notify sets them, else a random Message-ID', str_contains($mailer, 'public static ?array $thread = null;') && str_contains($mailer, "'In-Reply-To: ' . (string) self::\$thread['parent'], 'References: ' . (string) self::\$thread['parent']") && str_contains($mailer, "bin2hex(random_bytes(16))"));
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
