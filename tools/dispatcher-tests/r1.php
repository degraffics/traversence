<?php
// decisions/0176 release 1 (Jason, 2026-11-20, approved): the dispatcher presents every thread. One thread per thing,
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
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r1.php <root>/app', ['app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_dir($src . '/lib')) { fwrite(STDERR, "usage: php r1.php <root>/app\n"); exit(2); }
$app = dirname($src, 2) . '/r1test-' . getmypid() . '/app';   // beside its root, so its .env is found the same four folders up
@mkdir(dirname($app), 0777, true); exec('cp -r ' . escapeshellarg($src) . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
file_put_contents($app . '/lib/Mailer.php', "<?php\nfinal class Mailer { public static array \$sent = []; public static bool \$routed = false;\n public static function send(\$to, \$subj, \$text, \$name = null, \$as = ''): void { self::\$sent[] = [\$to, \$subj, \$text]; } }\n");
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

// ---- 1. the shape, per surface (0176 §2) --------------------------------------------------------------------------------
$f = ['title' => 'Common Crawl isn\'t answering', 'level' => 'trip', 'pill' => 'Trip', 'status' => 'Paused by the system (a trip) since {t:2026-11-20T09:12:00Z}.',
      'affects' => ['Re-read websites (W2): also from the crawler reading directly'], 'doing' => 'It asks again at its check.', 'todo' => 'Nothing yet.',
      'buttons' => [['Acknowledge', 'ack', '5']], 'details' => [['Reading', 'HTTP 503 nginx <b>']]];
$board = Thread::html($f, 'board', null, '/admin/api/config/control'); $pulse = Thread::html($f, 'pulse', null, '/admin/api/config/control');
$t('the board: all six parts, in order, the details folded', preg_match('~tv-th-title.*Status:.*What it affects:.*What the system is doing:.*What to do:.*data-msg-act.*<details class="tv-th-details"><summary>Details ▾</summary>~s', $board) === 1, $board);
$t('…the raw evidence escaped, never drawn as markup', str_contains($board, 'HTTP 503 nginx &lt;b&gt;') && !str_contains($board, 'nginx <b>'));
$t('…a time is labelled, in the viewer\'s zone (tv-time)', str_contains($board, '<time datetime="2026-11-20T09:12:00Z" data-tv-time data-tz="UTC">Nov 20, 09:12 UTC</time>'));
$t('Pulse: everything but the details', str_contains($pulse, 'What it affects:') && str_contains($pulse, 'Acknowledge') && !str_contains($pulse, 'Details ▾'));
$p = Thread::push($f);
$t('push: the title and the status only, its time in UTC words', $p === ['title' => 'Common Crawl isn\'t answering', 'body' => 'Paused by the system (a trip) since Nov 20, 09:12 UTC.'], $p);
$lb = Thread::text(['level' => 'closed'] + $f, 'logbook');
$t('the logbook: the finished story (title, status, what it affected), no buttons or what to do', str_starts_with($lb, 'Common Crawl isn\'t answering. Status:') && str_contains($lb, 'What it affects:') && !str_contains($lb, 'What to do'), $lb);
$t('its look uses the palette\'s tokens, no literal red or amber', str_contains(Thread::css(), 'var(--tv-fail)') && str_contains(Thread::css(), 'var(--tv-hold)') && !preg_match('/#(a62b2b|8f5600)/i', Thread::css()));

// ---- 2. a fault: a warning on the board only (0171 §7's note; 0176 §4 step 1) --------------------------------------------
// the fault is classified on what failed (the one engine, P2): second_look's call to our /api/crawl/verify answered 500, so
// its component is that endpoint, its tries the engine's checks of it (P3), and a trip holds the task that calls it (P6)
require_once $app . '/lib/ControlEngine.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS crawl_capture_tasks (task VARCHAR(40) PRIMARY KEY, wf VARCHAR(8), enabled TINYINT NOT NULL DEFAULT 1, name VARCHAR(80) NULL, off_why VARCHAR(255) NULL, sort INT NOT NULL DEFAULT 0)");
$pdo->exec("INSERT IGNORE INTO crawl_capture_tasks (task, wf, enabled) VALUES ('second_look', 'W2', 1)"); require_once $app . '/lib/ControlRegister.php'; ControlRegister::forget();
ControlEngine::$checker = fn (string $c) => in_array($c, ['ep:crawl/verify', 'svc:quickbooks'], true) ? ['pass' => false, 'proof' => $c . ' still failing', 'ms' => 1] : null;
$tryOut = function (int $id) use ($pdo) { foreach (ControlEngine::TRY_AT as $_) { $pdo->exec("UPDATE control_alarms SET next_try_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = $id AND cleared_at IS NULL"); ControlAlarms::expireTries($pdo); } };
$raise = fn () => ControlAlarms::raise($pdo, 'task:failed:second_look', 'wf:W2', 'trip', 'crash', 'W2: its task second_look failed', 'Its work goes back to the queue.', 'Read why on its run.', 'boom: HTTP 500', [], true, true, 'ep:crawl/verify');
$id = $raise(); $a = ControlAlarms::byId($pdo, $id);
$fa = ControlAlarms::facts($pdo, $a);
$t('a first failure: a warning while the system tries (3c)', $a['level'] === 'warning', $a['level']);
$t('…its status says so, from its state: "Warning: the system is trying again by itself → 02 §4.8 row 1: "Trying again (1 of 3)… Next check …". Nothing is held."', str_starts_with($fa['status'], 'Trying again (1 of 3)') && str_contains($fa['status'], 'Next check at {t:') && str_contains($fa['status'], 'Nothing is held.'), $fa['status']);
$t('…the evidence is in the details', in_array(['Reading', 'boom: HTTP 500'], $fa['details'], true));
$t('…and nobody is told: no message, no push', !$msgs() && !WebPush::$sent);

// ---- 3. the tries run out: a trip, Paused by the system, one message (0176 §4 step 2) -----------------------------------
$raise(); $raise(); $t('repeat reports inside its tries are the same fault: still a warning, nobody told', ControlAlarms::byId($pdo, $id)['level'] === 'warning' && !$msgs());
$tryOut($id); $a = ControlAlarms::byId($pdo, $id); $m = $msgs();
$t('its three checks failing: a trip that paused second_look, the task that calls it (0175 §3; P6)', $a['level'] === 'trip' && str_contains((string) $a['stopped'], '"pause","task:second_look"'), $a);
$fa = ControlAlarms::facts($pdo, $a);
$t('…its status: "Paused by the system (second_look (W2))", its checks going on (02 §0a ruling 5)', str_starts_with($fa['status'], 'Paused by the system (second_look (W2)) since {t:') && str_contains($fa['status'], 'next check at {t:'), $fa['status']);
$t('…what it affects: what it paused', in_array('Paused by the system: second_look (W2)', $fa['affects'], true), $fa['affects']);
$t('…what the system is doing: only what uses it waits, and it closes as Recovered when its check passes', str_contains($fa['doing'], 'Only what uses it waits') && str_contains($fa['doing'], 'closes as Recovered when its check passes'), $fa['doing']);
// since item 5 (Jason, 2026-12-09; decisions/0171 §7's note of 2026-12-10) a trip no longer messages, pushes or emails the founder:
// it shows on the board and in Pulse (its own item, below), and one that stays down becomes one Work-queue ticket (SystemTickets)
require_once $app . '/lib/SystemTickets.php';
$t('…the founder isn\'t told by the alarm itself: no message, no push, no email (item 5)', !$m && !WebPush::$sent && !Mailer::$sent, $m);
$t('…a trip the system gave up on stays down: one Work-queue ticket for it', SystemTickets::ticketOf($pdo, 'task:failed:second_look') > 0);
$raise(); $t('the same fault again: still nothing sent, still one ticket', !$msgs() && !WebPush::$sent && !Mailer::$sent && (int) $pdo->query("SELECT COUNT(*) FROM system_tickets WHERE k = 'task:failed:second_look'")->fetchColumn() === 1);

// Pulse's item: the shape's words, everything but the details (0176 §2)
require_once $app . '/lib/Pulse.php';
$src = (string) file_get_contents($app . '/lib/Pulse.php');
$t('Pulse\'s alarm item reads the shape\'s words (Thread::text, surface pulse)', str_contains($src, "Thread::text(ControlAlarms::facts(\$pdo, \$al), 'pulse')"));
$pt = Thread::text(ControlAlarms::facts($pdo, ControlAlarms::byId($pdo, $id)), 'pulse');
$t('…which say its status, what it affects and what to do, and no raw details', str_contains($pt, 'Status: Paused by the system (second_look (W2)) since ') && str_contains($pt, 'What it affects: Paused by the system: second_look (W2)') && str_contains($pt, 'What to do: Read why on its run.') && !str_contains($pt, 'boom'), $pt);
$pb = ControlAlarms::pulseBody($pdo, ['thing' => 'alarm:' . $id], 7);
$t('the message\'s body in Pulse: the shape, Acknowledge posting to the board, no details', str_contains($pb['html'], 'class="tv-th"') && str_contains($pb['html'], 'data-msg-act="/admin/api/config/control"') && str_contains($pb['html'], '&quot;ack&quot;') && !str_contains($pb['html'], 'Details ▾') && $pb['state'] === 'Open', $pb);

// ---- 4. its check passes: Recovered, the same message closing quietly; the logbook's story (§4 steps 4a, 5) ---------------
WebPush::$sent = []; Mailer::$sent = [];
ControlAlarms::clear($pdo, 'task:failed:second_look', 'Its next run finished.');
$m = $msgs(); $a = ControlAlarms::byId($pdo, $id);
$t('its check passes: the trip closes as Recovered (0175\'s note)', $a['cleared_at'] !== null && str_starts_with((string) $a['cleared_how'], 'Recovered:'), $a['cleared_how']);
$t('…no message for its recovery either: logged and counted in the daily report (item 5)', !$m && !WebPush::$sent && !Mailer::$sent, $m);
$t('…its ticket closes by itself', SystemTickets::ticketOf($pdo, 'task:failed:second_look') === 0);
$lg = $pdo->query("SELECT what, why FROM control_log WHERE kind = 'clear' AND what LIKE 'Cleared:%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('the logbook keeps the finished story: title, how it closed, what it affected', $lg && str_starts_with((string) $lg['why'], 'W2: its task second_look failed. Status: Closed ') && str_contains((string) $lg['why'], 'Recovered'), $lg);

// ---- 5. a critical part: tripped at once, its Escalation Notice the same message raised (§4 steps 2, 4b) ---------------
WebPush::$sent = []; Mailer::$sent = [];
$qb = fn () => ControlAlarms::raise($pdo, 'x:qb', 'svc:quickbooks', 'trip', 'crash', 'QuickBooks failed', 'Payments fail.', 'Check its key.');
$q = $qb(); $m = array_values(array_filter($msgs(), fn ($x) => $x['thing'] === 'alarm:' . $q));
$t('a critical part\'s first failure: nobody is messaged while the system tries (item 5); the board and Pulse show it', !$m && !WebPush::$sent, $m);
$fq = ControlAlarms::facts($pdo, ControlAlarms::byId($pdo, $q));
$t('…what it affects: each need that uses QuickBooks, with its backup or "no backup"', (bool) array_filter($fq['affects'], fn ($l) => str_starts_with($l, 'Our orders\' payments: no backup (wire or check)')), $fq['affects']);
$qb(); $qb(); $tryOut($q); $m = array_values(array_filter($msgs(), fn ($x) => $x['thing'] === 'alarm:' . $q));
$tk = SystemTickets::ticketOf($pdo, 'x:qb'); $tr = $tk ? GaugeTasks::task($pdo, $tk) : null;
$t('its tries run out: no Escalation Notice message; one Work-queue ticket, Critical (payments: live harm that stays down)', !$m && $tr && (string) $tr['level'] === 'critical', $tr);
$fm = array_values(array_filter($msgs(), fn ($x) => $x['kind'] === 'founder.critical'));
$t('…the founder told once, by the Critical ticket (FounderMail::critical), not by the alarm', count($fm) === 1 && str_contains((string) $fm[0]['title'], 'stays down'), $fm);
$fq = ControlAlarms::facts($pdo, ControlAlarms::byId($pdo, $q));
$t('…its status says the Escalation Notice went, read from the logbook', str_starts_with($fq['status'], 'Escalation Notice {t:') && str_contains($fq['status'], 'retries unsuccessful, an admin is needed'), $fq['status']);

// ---- 6. the board's row: the shape, keeping everything the row had --------------------------------------------------------
require_once $app . '/admin/widgets.php'; require_once $app . '/ui/app-shell.php'; require_once $app . '/admin/control-console.php';
$btn = fn (string $act, string $label, bool $ok, string $why, string $id = '', array $attr = []) => '<button data-cb="' . $act . '" data-cb-id="' . htmlspecialchars($id) . '"' . ($ok ? '' : ' disabled title="' . htmlspecialchars($why) . '"') . '>' . htmlspecialchars($label) . '</button>';
$all = ControlAlarms::list($pdo);
$html = tv_cb_alarms($all, ControlAlarms::counts($pdo), ['wf:W2' => 'W2 Upkeep', 'svc:quickbooks' => 'QuickBooks'], fn ($x) => 'cb-p-' . str_replace(':', '-', $x), true, '', $btn);
$row = substr($html, (int) strpos($html, 'id="cb-alarm-' . $q . '"'));
$row = substr($row, 0, (int) strpos($row, '</li>'));
$t('the board\'s row keeps its id, level and state for the filter and the redraw', str_contains($html, 'id="cb-alarm-' . $q . '" class="cb-al-trip" data-astate="open" data-alevel="trip"'));
$t('…its pill, title, Holds link to its part', str_contains($row, 'class="cb-pill cb-pill-bad">Trip</span>') && str_contains($row, '<b>QuickBooks failed</b>') && str_contains($row, 'data-cb-go="cb-p-svc-quickbooks"'), $row);
$t('…Status, What it affects, What the system is doing, What to do, in that order', preg_match('~Status:.*What it affects:</b> <b>Holds:</b>.*What the system is doing:.*What to do:~s', $row) === 1, $row);
$t('…its buttons as before: Check and start again, its evidence (Open its card), Acknowledge', str_contains($row, 'data-cb="resolve"') && str_contains($row, 'Open its card') && str_contains($row, 'data-cb="ack"') && str_contains($row, 'class="tv-th-acts cb-acts"'), $row);
$t('…its reading and counts in Details ▾', str_contains($row, '<summary>Details ▾</summary>') && str_contains($row, '<dt>Seen</dt>'), $row);
$cl = substr($html, (int) strpos($html, 'id="cb-alarm-' . $id . '"'));
$t('a cleared alarm\'s row (the filter\'s Cleared): Closed and how, no What to do, Undo-able buttons kept', str_contains($html, 'id="cb-alarm-' . $id . '" class="cb-al-cleared"') && str_contains(substr($cl, 0, (int) strpos($cl, '</li>')), 'Status:</b> Closed ') && !str_contains(substr($cl, 0, (int) strpos($cl, '</li>')), 'What to do:'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
