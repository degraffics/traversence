<?php
// r1-harness: the test database for r1-render.mjs: a managed theater with its starter topics, three subscribers (email and calls
// confirmed, texts waiting, mail), one retired topic; a suppressed theater (12) with a topic, which reads as not found. Mail is caught (SesMail stand-in) into R1_MAILS.
require_once __DIR__ . '/../../app/bootstrap.php';
$pdo = Database::connection();
$pdo->exec("CREATE TABLE IF NOT EXISTS entities (id INT PRIMARY KEY, name VARCHAR(120), category_id INT NULL, status VARCHAR(30) NOT NULL DEFAULT 'unclaimed', is_suppressed TINYINT(1) NOT NULL DEFAULT 0)");
$pdo->exec('CREATE TABLE IF NOT EXISTS categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec('CREATE TABLE IF NOT EXISTS listing_access (entity_id INT, user_id INT)');
$pdo->exec('CREATE TABLE IF NOT EXISTS guest_devices (device_hash CHAR(64) PRIMARY KEY, blocked_at DATETIME NULL)');
$pdo->exec("INSERT INTO categories VALUES (1, 'Movie Theaters', NULL)"); $pdo->exec("INSERT INTO entities VALUES (10, 'Hometown Theater', 1, 'verified', 0), (12, 'Hidden Theater', 1, 'verified', 1)"); $pdo->exec('INSERT INTO listing_access VALUES (10, 7), (12, 7)');
require_once __DIR__ . '/../../app/lib/Subscribers.php';
Subscribers::startWith($pdo, 10, 'theater'); $x = Subscribers::addTopic($pdo, 10, 'Summer Camp'); Subscribers::retireTopic($pdo, 10, $x, true);
$T = array_column(Subscribers::topics($pdo, 10), 'id', 'name'); Subscribers::addTopic($pdo, 12, 'News');
$f = function (array $in) { $c = GuestInquiries::challenge(); $_SESSION['gq'][$c['nonce']]['t'] -= 10; preg_match('/(\d+) \+ (\d+)/', $c['question'], $m); $_SERVER['REMOTE_ADDR'] = '198.51.100.' . random_int(1, 250); $_COOKIE['tv_gd'] = bin2hex(random_bytes(16)); return $in + ['nonce' => $c['nonce'], 'answer' => (string) ($m[1] + $m[2]), 'website' => '', 'tz' => 'America/Phoenix']; };
$a = Subscribers::signup($pdo, 10, $f(['name' => 'Dana Reyes', 'ways' => ['email', 'call'], 'email' => 'dana@example.com', 'phone' => '(602) 555-0142', 'topics' => [$T['Movie Schedule'], $T['Special Events']]]));
preg_match('/confirm=([a-f0-9]{48})/', (string) end($GLOBALS['mails'])['text'], $m); Subscribers::confirm($pdo, $m[1], 'America/Phoenix');
Subscribers::signup($pdo, 10, $f(['name' => 'Sam Okafor', 'ways' => ['email', 'text'], 'email' => 'sam@example.com', 'phone' => '480-555-0199', 'topics' => [$T['Special Offers']]]));
Subscribers::signup($pdo, 10, $f(['name' => 'Lee Park', 'ways' => ['mail'], 'postal' => "418 W Birch St\nFlagstaff, AZ 86001", 'topics' => [$T['Donation Info & Mission Programs']]]));
echo json_encode(['key' => $a['key']]);
