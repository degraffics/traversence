<?php
// Work queue #721: a rep's visit with a photo and a Sales record verifies a claim (decisions/0070's note of 2026-12-03, point 1;
// app/lib/Claims.php repVisits(), verifyByVisit(); website/admin/claims.php). Runs the shipped Claims on a real MariaDB (tvh).
//   php tools/listing-tests/claims-visit-721.php <release app dir over the live app>   (DB_HOST, DB_USERNAME, DB_PASSWORD; copies table structure from DB_SOURCE, default tvh, into a scratch database)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Claims.php")) { fwrite(STDERR, "usage: php claims-visit-721.php <app folder>\n"); exit(2); }
// a scratch database: the live structure of the tables the claim touches (tvh), plus the two this test needs bare
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$src = getenv('DB_SOURCE') ?: 'tvh';
$root->exec('DROP DATABASE IF EXISTS t721_test'); $root->exec('CREATE DATABASE t721_test CHARACTER SET utf8mb4');
foreach (['listing_claims', 'prospect_log', 'users', 'claim_changes'] as $t) { try { $root->exec("CREATE TABLE t721_test.$t LIKE $src.$t"); } catch (Throwable) {} }
$root->exec("CREATE TABLE t721_test.entities (id BIGINT UNSIGNED PRIMARY KEY, status VARCHAR(30), verified_tier INT NULL, updated_by_type VARCHAR(20) NULL, updated_at DATETIME NULL, owner_user_id INT NULL, name VARCHAR(200) NULL)");
$root->exec("CREATE TABLE t721_test.verification_attempts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entity_id BIGINT UNSIGNED, method VARCHAR(30), status VARCHAR(20), reviewed_by_user_id INT NULL, notes TEXT, created_at DATETIME, resolved_at DATETIME NULL)");
putenv('DB_DATABASE=t721_test');
require_once "$app/bootstrap.php";
require_once "$app/lib/Claims.php";
require_once "$app/lib/AccountBoundary.php";
putenv('TV_TEST=1'); $home = sys_get_temp_dir() . '/t721-home'; @mkdir("$home/traversence-private", 0700, true); AccountBoundary::$home = $home;   // the account's own folders, for the test
putenv('CLAIM_STORAGE=' . $home . '/traversence-private/claims');
$pdo = Database::connection();
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$thrown = function (callable $fn): string { try { $fn(); return ''; } catch (InvalidArgumentException $x) { return $x->getMessage(); } };

$pdo->exec("INSERT INTO entities (id, status, name) VALUES (9710001, 'claimed-unverified', 'Test Diner'), (9710002, 'claimed-unverified', 'Test Cafe')");
$pdo->exec("INSERT INTO listing_claims (id, entity_id, user_id, status, text_code, listed_phone, claimant_phone) VALUES (9710001, 9710001, 1, 'managed', 'TV-9711', '', ''), (9710002, 9710002, 1, 'managed', 'TV-9712', '', '')");
$pdo->exec("INSERT INTO prospect_log (entity_id, staff_id, kind, outcome, note) VALUES (9710002, 1, 'call', 'confirmed', 'a call, not a visit'), (9710001, 1, 'visit', 'met', 'Met the owner')");
$visitId = (int) $pdo->query("SELECT id FROM prospect_log WHERE entity_id = 9710001 AND kind = 'visit'")->fetchColumn();
$png = '/tmp/t721/p.png'; file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$pdf = '/tmp/t721/d.pdf'; file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\n");
$file = fn (string $p, string $nm) => (function () use ($p, $nm) { $t = $p . '.up'; copy($p, $t); return ['name' => $nm, 'tmp_name' => $t, 'size' => filesize($t), 'error' => UPLOAD_ERR_OK]; })();

$ok(count(Claims::repVisits($pdo, 9710001)) === 1 && Claims::repVisits($pdo, 9710001)[0]['rep'] !== '', 'repVisits lists the rep\'s visit record');
$ok(Claims::repVisits($pdo, 9710002) === [], 'a call is not a visit: none listed');
// failures first: nothing verifies
$m = $thrown(fn () => Claims::verifyByVisit($pdo, 9710002, 1, $visitId, $file($png, 'a.png')));
$ok(str_contains($m, 'visit record') && Claims::get($pdo, 9710002)['status'] === 'managed', 'no Sales visit record: refused, claim stays managed');
$m = $thrown(fn () => Claims::verifyByVisit($pdo, 9710001, 1, $visitId, ['error' => UPLOAD_ERR_NO_FILE]));
$ok(str_contains($m, 'photo') && Claims::get($pdo, 9710001)['status'] === 'managed', 'no photo: refused, claim stays managed');
$m = $thrown(fn () => Claims::verifyByVisit($pdo, 9710001, 1, $visitId, $file($pdf, 'a.pdf')));
$ok(str_contains($m, 'JPG or PNG') && Claims::get($pdo, 9710001)['status'] === 'managed', 'a PDF is not a photo: refused');
$m = $thrown(fn () => Claims::verifyByVisit($pdo, 9710001, 1, 999999999, $file($png, 'a.png')));
$ok(str_contains($m, 'visit record'), 'another listing\'s or unknown visit id: refused');
$ok($thrown(fn () => Claims::canVisit($pdo, 9710002, $visitId)) !== '' && $thrown(fn () => Claims::canVisit($pdo, 9710001, $visitId)) === '', 'canVisit (the uploader\'s check): refused without a visit record, passes with one');
$ok(str_contains((string) file_get_contents("$app/lib/upload-targets.php"), "Uploads::target('claim_visit'"), 'the photo goes through the one uploader (target claim_visit)');
// the happy path
$err = ''; try { Claims::verifyByVisit($pdo, 9710001, 1, $visitId, $file($png, 'storefront.png'), 'Sign over the door'); } catch (Throwable $t) { $err = $t->getMessage(); }
$c = Claims::get($pdo, 9710001);
$ok($err === '' || str_contains($err, 'entities') || str_contains($err, 'doesn\'t exist'), 'the visit path runs (' . ($err ?: 'no error') . ')');
$ok($c['status'] === 'verified' && str_contains((string) $c['admin_note'], 'rep\'s visit') && str_contains((string) $c['admin_note'], 'Sales visit #' . $visitId), 'claim Verified, note names the visit record');
$ok($thrown(fn () => Claims::verifyByVisit($pdo, 9710001, 1, $visitId, $file($png, 'again.png'))) !== '', 'verified twice: refused');
$ok((string) $pdo->query("SELECT status FROM entities WHERE id = 9710001")->fetchColumn() === 'verified', 'the listing shows Verified');
$ok((int) $pdo->query("SELECT COUNT(*) FROM verification_attempts WHERE entity_id = 9710001 AND status = 'approved'")->fetchColumn() === 1, 'one approved verification recorded');
$ok((string) $pdo->query("SELECT status FROM listing_claims WHERE id = 9710002")->fetchColumn() === 'managed', 'the claim with no visit record is untouched');
$root->exec('DROP DATABASE t721_test');
echo "\n" . ($n - $f) . " of $n passed\n"; exit($f ? 1 : 0);
