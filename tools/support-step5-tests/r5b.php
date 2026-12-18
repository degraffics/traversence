<?php
// Support queue step 5, r5b (#2263): SupportQueue::proof() finds the test member by its real address (check+member@traversence.com, TestAccounts::MEMBERS;
// r5 looked for check@traversence.com, the shared mailbox, which is never a user, so the proof never opened on live) and is never silent when the
// member is missing or suspended (0184 §5's note, R26): a Control log line with the next step, once, and a word in the clock's output.
// Real SupportQueue on MariaDB.   MYSQL_TEST_DSN=… php r5b.php <site root>/app
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php r5b.php <site root>/app\n"); exit(2); }
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'comms_messages', 'comms_route', 'comms_prefs', 'comms_quiet', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE comms_messages (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(60), lvl VARCHAR(12), sender_type VARCHAR(12), sender_id INT NULL, sender_name VARCHAR(120), to_user INT, to_entity INT NULL, thing VARCHAR(120), thread VARCHAR(120), title VARCHAR(200), body TEXT, url VARCHAR(255), pulse_ref VARCHAR(120) NULL, times INT NOT NULL DEFAULT 1, read_at DATETIME NULL, created_at DATETIME, updated_at DATETIME, UNIQUE KEY u (to_user, kind, thing))');
$pdo->exec('CREATE TABLE comms_route (id INT AUTO_INCREMENT PRIMARY KEY, message_id INT, via VARCHAR(12), stage VARCHAR(12), detail VARCHAR(255), provider_id VARCHAR(120) NOT NULL DEFAULT \'\', happened_at DATETIME)');
$pdo->exec('CREATE TABLE comms_prefs (user_id INT, kind VARCHAR(60), via VARCHAR(12), is_on TINYINT)');
$pdo->exec('CREATE TABLE comms_quiet (user_id INT, quiet_from INT, quiet_to INT, tz VARCHAR(60))');
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$pdo->exec('DROP TABLE IF EXISTS control_log');
$logs = fn () => $pdo->query("SELECT what FROM control_log WHERE proc = 'support proof'")->fetchAll(PDO::FETCH_COLUMN);
$count = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject = '" . SupportQueue::PROOF_SUBJECT . "'")->fetchColumn();

$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (8, 'check@traversence.com', 'Shared mailbox')");
$d = $S::proof($pdo);
$ok('only the shared mailbox check@ exists (not a user\'s address): no proof ticket, and it says so', $count() === 0 && in_array('no proof: no test member', $d, true), $d);
$l = $logs(); $ok('... a Control log line names the missing member and the next step (the Founder creates the test accounts, with its URL)', count($l) === 1 && strpos($l[0], 'check+member@traversence.com') !== false && strpos($l[0], 'Create test accounts') !== false && strpos($l[0], 'https://traversence.com/admin/config/testaccounts') !== false, $l);
$S::proof($pdo); $S::proof($pdo); $ok('... said once, not every 5 minutes', count($logs()) === 1, $logs());

$pdo->exec("INSERT INTO users (id, email, display_name, is_suspended) VALUES (9, 'check+member@traversence.com', 'Test Member', 1)");
$d = $S::proof($pdo);
$ok('the test member is suspended: no proof ticket, and it says so', $count() === 0 && in_array('no proof: test member suspended', $d, true), $d);
$l = $logs(); $ok('... a second line names the suspension and the next step', count($l) === 2 && strpos($l[1], 'suspended') !== false && strpos($l[1], 'Next step') !== false, $l);

$pdo->exec("UPDATE users SET is_suspended = 0 WHERE id = 9");
$d = $S::proof($pdo);
$ok('the test member check+member@ is found: the proof ticket opens', $count() === 1 && in_array('opened', $d, true), $d);
$t = $pdo->query("SELECT sender_uid, channel, category FROM support_tickets WHERE subject = '" . SupportQueue::PROOF_SUBJECT . "'")->fetch(PDO::FETCH_ASSOC);
$ok('... from that member, a Founder request', (int) $t['sender_uid'] === 9 && $t['channel'] === 'Founder' && $t['category'] === 'Request', $t);
$S::proof($pdo); $ok('... and only one, however often the clock calls it', $count() === 1);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
