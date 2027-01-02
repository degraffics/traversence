<?php
// tools/listing-crm-tests/r1-flow.php <app> — Listing CRM R1 (#661; research/2027-01-02-listing-crm-prospects.md §10 R1), end to end on
// MariaDB (MYSQL_TEST_DSN): the tables made twice, topics (starter set, rename, retire, never reused, bring back), the signup page's
// form check and bot limits, double opt-in by the email's link, the settings link (a way stopped at once, topics, pause, stop
// everything), Stop calling by staff, the call list and mailing labels, and every consent event recorded and never edited.
// Email is caught by a stand-in SesMail in a copy of app/lib (the real one is never called). Exit 0 is a pass.
declare(strict_types=1);

$app = rtrim($argv[1] ?? '', '/');
if ($app === '' || !is_file("$app/lib/Subscribers.php")) { fwrite(STDERR, "usage: r1-flow.php <app dir with lib/Subscribers.php>\n"); exit(2); }
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db = 'tv_r1_' . getmypid();
$pdo->exec("CREATE DATABASE $db"); $pdo->exec("USE $db");
register_shutdown_function(function () use ($pdo, $db) { try { $pdo->exec("DROP DATABASE $db"); } catch (Throwable) {} });

// a copy of app/lib with SesMail caught
$tmp = sys_get_temp_dir() . '/r1-' . getmypid(); @mkdir("$tmp/lib", 0777, true);
foreach (glob("$app/lib/*.php") as $f) copy($f, "$tmp/lib/" . basename($f));
file_put_contents("$tmp/lib/SesMail.php", '<?php final class SesMail { public static function send(PDO $p, array $m): array { $GLOBALS["mails"][] = $m; return ["status" => "sent", "id" => count($GLOBALS["mails"])]; } }');
register_shutdown_function(function () use ($tmp) { foreach (glob("$tmp/lib/*") as $f) @unlink($f); @rmdir("$tmp/lib"); @rmdir($tmp); });

$fail = 0; $n = 0;
function ok(bool $c, string $what): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "FAIL $what\n"; } }
function refused(callable $f, string $what, string $like = ''): void { try { $f(); ok(false, "$what (not refused)"); } catch (InvalidArgumentException $x) { ok($like === '' || stripos($x->getMessage(), $like) !== false, "$what: " . $x->getMessage()); } }

$_SESSION = []; $_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $_COOKIE['tv_gd'] = str_repeat('a', 32);
$pdo->exec('CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), category_id INT NULL)');
$pdo->exec('CREATE TABLE categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec('CREATE TABLE listing_access (entity_id INT, user_id INT)');
$pdo->exec('CREATE TABLE guest_devices (device_hash CHAR(64) PRIMARY KEY, blocked_at DATETIME NULL)');
$pdo->exec("INSERT INTO categories VALUES (1, 'Movie Theaters', NULL), (2, 'Bakeries', NULL)");
$pdo->exec("INSERT INTO entities VALUES (10, 'Hometown Theater', 1), (11, 'Pine Bakery', 2)");
require "$tmp/lib/Subscribers.php";

// tables: made twice without harm (R11, R34)
foreach (Subscribers::DDL as $sql) { $pdo->exec($sql); $pdo->exec($sql); }
ok(Subscribers::ready($pdo), 'ready');
$mig = dirname($app) . '/app/migrations/2027-01-02_biz_subscribers.sql';
if (is_file($mig)) { $pdo->exec(file_get_contents($mig)); $pdo->exec(file_get_contents($mig)); ok(true, 'migration twice'); }

// opening the page: someone manages the listing, and it has an open topic
ok(Subscribers::open($pdo, 10) === [false, 'unmanaged'], 'unmanaged listing is closed');
$pdo->exec('INSERT INTO listing_access VALUES (10, 7), (11, 8)');
ok(Subscribers::open($pdo, 10) === [false, 'no_topics'], 'no topics: closed');
ok(Subscribers::starterKind($pdo, 10) === 'theater' && Subscribers::starterKind($pdo, 11) === '', 'starter kind from the category');
ok(Subscribers::startWith($pdo, 10, 'theater') === 4, 'theater starter set');
refused(fn () => Subscribers::startWith($pdo, 10, 'theater'), 'starter set only once', 'already');
ok(Subscribers::open($pdo, 10) === [true, ''], 'open with topics');
$T = array_column(Subscribers::topics($pdo, 10), 'id', 'name');
ok(array_keys($T) === Subscribers::STARTER['theater'], 'starter topics in order');

// topics: rename, retire, never reused, bring back
$x = Subscribers::addTopic($pdo, 10, 'Summer Camp');
refused(fn () => Subscribers::addTopic($pdo, 10, 'summer camp'), 'duplicate topic', 'already');
Subscribers::renameTopic($pdo, 10, $x, 'Summer Camps');
Subscribers::retireTopic($pdo, 10, $x, true);
ok(!in_array($x, array_map('intval', array_column(Subscribers::topics($pdo, 10), 'id')), true), 'retired topic leaves the page');
refused(fn () => Subscribers::addTopic($pdo, 10, 'Summer Camps'), 'retired name not reused', 'retired');
refused(fn () => Subscribers::renameTopic($pdo, 10, $x, 'Gift Cards'), 'retired topic keeps its name', 'retired');
refused(fn () => Subscribers::renameTopic($pdo, 11, (int) $T['Special Events'], 'x y'), 'another listing\'s topic', 'isn\'t here');
Subscribers::retireTopic($pdo, 10, $x, false);
ok(in_array($x, array_map('intval', array_column(Subscribers::topics($pdo, 10), 'id')), true), 'brought back as itself');
Subscribers::retireTopic($pdo, 10, $x, true);

$form = function (array $in) { $c = GuestInquiries::challenge(); $_SESSION['gq'][$c['nonce']]['t'] -= 10; preg_match('/(\d+) \+ (\d+)/', $c['question'], $m); return $in + ['nonce' => $c['nonce'], 'answer' => (string) ($m[1] + $m[2]), 'website' => '', 'tz' => 'America/Phoenix']; };
$mails = &$GLOBALS['mails']; $mails = [];
$link = function (string $what) use (&$mails) { $m = end($mails); preg_match('/news\.php\?' . $what . '=([a-f0-9]{48})/', (string) ($m['text'] ?? ''), $x); return $x[1] ?? ''; };

// the form's check (the question form's own): honeypot, too fast, wrong sum, no nonce
refused(fn () => Subscribers::signup($pdo, 10, ['name' => 'A B', 'ways' => ['mail'], 'postal' => '1 Main St, Flagstaff AZ 86001', 'topics' => [$T['Special Events']]]), 'no nonce');
refused(function () use ($pdo, $T) { $c = GuestInquiries::challenge(); Subscribers::signup($pdo, 10, ['nonce' => $c['nonce'], 'answer' => '99', 'website' => '', 'name' => 'A B', 'ways' => ['mail'], 'postal' => '1 Main St, Flagstaff AZ 86001', 'topics' => [$T['Special Events']]]); }, 'too fast');
refused(fn () => Subscribers::signup($pdo, 10, $form(['website' => 'http://spam', 'name' => 'A B', 'ways' => ['mail'], 'postal' => '1 Main St, Flagstaff AZ 86001', 'topics' => [$T['Special Events']]])), 'honeypot');
refused(fn () => Subscribers::signup($pdo, 10, $form(['name' => 'A B', 'ways' => [], 'topics' => [$T['Special Events']]])), 'no way ticked', 'at least one way');
refused(fn () => Subscribers::signup($pdo, 10, $form(['name' => 'A B', 'ways' => ['email'], 'email' => 'a@example.com', 'topics' => [$x]])), 'a retired topic can\'t be ticked', 'topic');
refused(fn () => Subscribers::signup($pdo, 11, $form(['name' => 'A B', 'ways' => ['email'], 'email' => 'a@example.com', 'topics' => [$T['Special Events']]])), 'a listing with no topics', 'isn\'t open');
refused(fn () => Subscribers::signup($pdo, 10, $form(['name' => 'A B', 'ways' => ['call'], 'phone' => '555', 'topics' => [$T['Special Events']]])), 'a short phone', 'area code');

// email and calls: email waits for its link, calls with it
$r = Subscribers::signup($pdo, 10, $form(['name' => 'Dana Reyes', 'ways' => ['email', 'call'], 'email' => 'Dana@Example.com', 'phone' => '(602) 555-0142', 'topics' => [$T['Movie Schedule'], $T['Special Events']]]));
ok($r['sent'] === 'sent' && $r['email'] === 'dana@example.com' && $r['calls_mail'] === 'after_email' && strlen($r['key']) === 48, 'signup answer');
ok(count($mails) === 1 && $mails[0]['account'] === 'personal' && $mails[0]['sender'] === 'traversence' && str_contains($mails[0]['text'], 'Hometown Theater'), 'confirmation is system mail, personal account');
$ck = $link('confirm'); $sk = $link('s');
ok($ck !== '' && $sk === $r['key'], 'the email carries the confirm link and the settings link');
$row = $pdo->query("SELECT * FROM biz_subscribers WHERE email = 'dana@example.com'")->fetch(PDO::FETCH_ASSOC);
ok($row['email_state'] === 'waiting' && $row['call_state'] === 'waiting' && $row['text_state'] === '' && $row['tz'] === 'America/Phoenix', 'states before confirming');
ok(!str_contains(json_encode($row), $sk) && $row['key_hash'] === hash('sha256', $sk), 'keys kept only as hashes');
ok(Subscribers::callList($pdo, 10) === [], 'no calls before the email is confirmed');
$ev = $pdo->query("SELECT event, way, topic_id, disclosure, tz FROM biz_sub_consent WHERE subscriber_id = {$row['id']} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
ok(count($ev) === 4 && $ev[0]['event'] === 'signup' && $ev[0]['way'] === 'email' && preg_match('/^[\w.]+#[0-9a-f]{10}$/', $ev[0]['disclosure']) && $ev[2]['event'] === 'topic_on' && $ev[0]['tz'] === 'America/Phoenix', 'signup consent events with the words\' version');
ok(Subscribers::pending($pdo, $ck)['waits'] === true, 'the confirm page says calls wait on it');
$c = Subscribers::confirm($pdo, $ck, 'America/Phoenix');
ok($c['email_state'] === 'confirmed' && $c['call_state'] === 'confirmed' && $c['confirm_hash'] === null, 'confirmed by the link, calls with it');
refused(fn () => Subscribers::confirm($pdo, $ck, ''), 'a used confirm link', 'used already');
ok(count(Subscribers::callList($pdo, 10)) === 1 && Subscribers::mailList($pdo, 10) === [], 'call list after confirming; no labels');

// the same email again: nothing changes, it gets its own link
$before = (int) $pdo->query('SELECT COUNT(*) FROM biz_subscribers')->fetchColumn();
$r2 = Subscribers::signup($pdo, 10, $form(['name' => 'Someone Else', 'ways' => ['email', 'mail'], 'email' => 'dana@example.com', 'postal' => '9 Elm Ct, Sedona AZ 86336', 'topics' => [$T['Special Offers']]]));
ok($r2['again'] === true && $r2['key'] === '' && (int) $pdo->query('SELECT COUNT(*) FROM biz_subscribers')->fetchColumn() === $before, 'a second signup for the email changes nothing');
$sk2 = $link('s'); ok($sk2 !== '' && $sk2 !== $sk, 'it emails that address a fresh settings link');
refused(fn () => Subscribers::byKey($pdo, $sk), 'the older settings link is replaced', 'newer');
$sk = $sk2;

// the settings link: untick calls, stopped at once; topics saved
$said = Subscribers::save($pdo, $sk, ['ways' => ['email'], 'topics' => [$T['Movie Schedule']], 'tz' => 'America/Denver']);
ok(str_contains($said, 'Phone calls stopped'), 'save says what stopped: ' . $said);
ok(Subscribers::callList($pdo, 10) === [], 'a stopped way is off the call list at once');
$s = Subscribers::settings($pdo, $sk);
ok($s['row']['call_state'] === 'stopped' && $s['mine'] === [(int) $T['Movie Schedule']] && !isset($s['row']['key_hash']), 'settings read back, no hashes');
refused(fn () => Subscribers::save($pdo, $sk, ['ways' => ['email'], 'topics' => []]), 'a way with no topic', 'topic');
$said = Subscribers::save($pdo, $sk, ['ways' => ['email', 'call'], 'topics' => [$T['Movie Schedule']], 'tz' => 'America/Denver']);
ok(str_contains($said, 'Phone calls on') && count(Subscribers::callList($pdo, 10)) === 1, 'calls ticked again from the link: a new consent');
Subscribers::pause($pdo, $sk, true, 'America/Denver');
ok(Subscribers::callList($pdo, 10) === [], 'paused: off the call list');
Subscribers::pause($pdo, $sk, false, 'America/Denver');

// phone only (no email): calls on at once, staff Stop calling
$p = Subscribers::signup($pdo, 10, $form(['name' => 'Sam Okafor', 'ways' => ['call', 'text'], 'phone' => '480-555-0199', 'topics' => [$T['Special Offers']]]));
ok($p['calls_mail'] === 'now' && $p['email'] === '', 'phone only: calls now');
$sid = (int) $pdo->query("SELECT id FROM biz_subscribers WHERE name = 'Sam Okafor'")->fetchColumn();
$sr = $pdo->query("SELECT call_state, text_state FROM biz_subscribers WHERE id = $sid")->fetch(PDO::FETCH_ASSOC);
ok($sr['call_state'] === 'confirmed' && $sr['text_state'] === 'waiting', 'texts wait for their YES');
Subscribers::stopCalling($pdo, 10, $sid, 7);
ok((string) $pdo->query("SELECT call_state FROM biz_subscribers WHERE id = $sid")->fetchColumn() === 'stopped', 'Stop calling');
ok((string) $pdo->query("SELECT by_who FROM biz_sub_consent WHERE subscriber_id = $sid AND event = 'stop'")->fetchColumn() === 'staff:7', 'the staff stop is recorded as theirs');
refused(fn () => Subscribers::stopCalling($pdo, 11, $sid, 8), 'another business can\'t stop it', 'isn\'t here');

// mail only: labels
Subscribers::signup($pdo, 10, $form(['name' => 'Lee Park', 'ways' => ['mail'], 'postal' => "418 W Birch St\nFlagstaff, AZ 86001", 'topics' => [$T['Donation Info & Mission Programs']]]));
$ml = Subscribers::mailList($pdo, 10);
ok(count($ml) === 1 && $ml[0]['name'] === 'Lee Park', 'mailing labels: mail only');
$g = Subscribers::byTopicWay($pdo, 10);
ok(($g[(int) $T['Special Offers']]['text'] ?? null) === [0, 1] && ($g[(int) $T['Donation Info & Mission Programs']]['mail'] ?? null) === [1, 0], 'counts by topic and way');
$cn = Subscribers::counts($pdo, 10);
ok($cn['total'] === 3 && $cn['email_confirmed'] === 1 && $cn['waiting'] === 1 && $cn['stopped'] === 1, 'counts: ' . json_encode($cn));

// the bot limits: a 4th signup from this device today is refused (the question form's 3)
refused(fn () => Subscribers::signup($pdo, 10, $form(['name' => 'Fourth One', 'ways' => ['mail'], 'postal' => '1 Main St, Flagstaff AZ 86001', 'topics' => [$T['Special Events']]])), 'a 4th signup from one device', 'this device');
$_COOKIE['tv_gd'] = str_repeat('b', 32);
$pdo->prepare('INSERT INTO guest_devices VALUES (?, NOW())')->execute([GuestInquiries::deviceHash()]);
refused(fn () => Subscribers::signup($pdo, 10, $form(['name' => 'Blocked One', 'ways' => ['mail'], 'postal' => '1 Main St, Flagstaff AZ 86001', 'topics' => [$T['Special Events']]])), 'a device the question form turned off', 'turned off');

// stop everything
Subscribers::stopAll($pdo, $sk, 'America/Denver');
$d = $pdo->query("SELECT email_state, call_state FROM biz_subscribers WHERE email = 'dana@example.com'")->fetch(PDO::FETCH_ASSOC);
ok($d === ['email_state' => 'stopped', 'call_state' => 'stopped'], 'stop everything');

// the consent record is never edited or deleted, and only inserted by the code
$src = file_get_contents("$app/lib/Subscribers.php");
ok(!preg_match('/(UPDATE|DELETE\s+FROM)\s+biz_sub_consent/i', $src), 'no code edits or deletes a consent event');
$k = (int) $pdo->query('SELECT COUNT(*) FROM biz_sub_consent')->fetchColumn();
ok($k >= 15, "consent events recorded ($k)");

echo ($fail ? "FAILED $fail of $n\n" : "PASS $n checks\n");
exit($fail ? 1 : 0);
